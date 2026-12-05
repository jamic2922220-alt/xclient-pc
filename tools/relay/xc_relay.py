#!/usr/bin/env python3
"""X CLIENT relay: o'yinchining kompyuterida ochilgan server (LAN / botlar bilan) internetdagi do'stlarga ko'rinsin.

Uy kompyuteri router (NAT) orqasida - tashqaridan unga ulanib bo'lmaydi. Launcher shu relay'ga o'zi ulanadi (chiquvchi UDP),
relay unga ochiq port beradi (masalan 51.89.39.107:27105). Do'stlar shu portga ulanadi, relay paketlarni launcherga,
launcher o'yinga (127.0.0.1:27015) uzatadi va javobini qaytaradi.

Protokol (UDP, boshqaruv porti CTRL_PORT):
  launcher -> relay  b'XCRH' + token            ro'yxatdan o'tish (token: "muddat.qurilma.imzo", xc_api.php?a=relay_tok beradi)
  relay -> launcher  b'XCRO' + port(2) + sid(4)  ochiq port va sessiya raqami     | b'XCRE' + sabab - rad etildi
  launcher -> relay  b'XCRK' + sid(4)            "tirikman" (5 s da bir)           -> b'XCRk' + sid(4)
  ikki tomonga       b'XCRD' + sid(4) + cid(2) + paket   cid - do'stning (mijozning) raqami
  launcher -> relay  b'XCRX' + sid(4)            sessiyani yopish

Faqat standart kutubxona. Ishga tushirish: python3 xc_relay.py --key /path/xc_data/relay.php
"""
import argparse, hashlib, hmac, json, os, random, select, socket, struct, sys, time

CTRL_PORT = 27100
POOL = range(27101, 27161)          # 60 ta ochiq port
MAX_PER_IP = 3                      # bitta IP dan nechta sessiya
MAX_CLIENTS = 32                    # bitta serverga nechta do'st
SESS_IDLE = 30.0                    # launcherdan shuncha vaqt xabar bo'lmasa - sessiya yopiladi
CLIENT_IDLE = 90.0
CLIENT_BPS = 256 * 1024             # relay -> bitta mijoz: sekundiga ko'pi bilan (spoof qilingan manzilga "kuchaytirish" bo'lmasin)
SESS_BPS = 4 * 1024 * 1024          # bitta sessiya umumiy


def log(*a):
    sys.stdout.write(time.strftime('%Y-%m-%d %H:%M:%S ') + ' '.join(str(x) for x in a) + '\n')
    sys.stdout.flush()


def load_key(path):
    s = open(path, 'rb').read().decode('utf-8', 'replace')
    i = s.find('{')
    if i < 0:
        raise SystemExit('kalit fayli noto\'g\'ri: ' + path)
    j = json.loads(s[i:])
    k = str(j.get('key', ''))
    if len(k) < 32:
        raise SystemExit('kalit qisqa: ' + path)
    return k.encode()


class Bucket:
    __slots__ = ('rate', 'tok', 't')

    def __init__(self, rate):
        self.rate = rate; self.tok = rate; self.t = time.monotonic()

    def take(self, n):
        now = time.monotonic()
        self.tok = min(self.rate, self.tok + (now - self.t) * self.rate); self.t = now
        if self.tok < n:
            return False
        self.tok -= n
        return True


class Session:
    def __init__(self, sid, dev, host, port, sock):
        self.sid = sid; self.dev = dev; self.host = host; self.port = port; self.sock = sock
        self.seen = time.monotonic(); self.t0 = time.time()
        self.by_addr = {}; self.by_cid = {}; self.next_cid = 1
        self.bucket = Bucket(SESS_BPS); self.pk = 0; self.bytes = 0


class Relay:
    def __init__(self, key, bind):
        self.key = key
        self.ctrl = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        self.ctrl.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        self.ctrl.bind((bind, CTRL_PORT))
        self.ctrl.setblocking(False)
        self.bind = bind
        self.sess = {}        # sid -> Session
        self.by_dev = {}      # qurilma -> sid
        self.by_sock = {}     # socket -> Session
        self.free = list(POOL); random.shuffle(self.free)

    # ---------- token ----------
    def check(self, tok):
        try:
            exp, dev, sig = tok.split('.')
            if int(exp) < time.time() or not (8 <= len(dev) <= 40) or not dev.isalnum():
                return None
            want = hmac.new(self.key, (exp + '.' + dev).encode(), hashlib.sha256).hexdigest()[:32]
            return dev if hmac.compare_digest(want, sig) else None
        except Exception:
            return None

    # ---------- sessiyalar ----------
    def open_port(self):
        for _ in range(len(self.free)):
            p = self.free.pop(0)
            s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
            try:
                s.bind((self.bind, p))
                s.setblocking(False)
                return p, s
            except OSError:
                s.close(); self.free.append(p)
        return None, None

    def close(self, ss, why):
        log('yopildi', ss.dev, ss.port, why, 'mijoz=%d paket=%d MB=%.1f' % (len(ss.by_cid), ss.pk, ss.bytes / 1e6))
        self.sess.pop(ss.sid, None); self.by_sock.pop(ss.sock, None)
        if self.by_dev.get(ss.dev) == ss.sid:
            self.by_dev.pop(ss.dev, None)
        try:
            ss.sock.close()
        except OSError:
            pass
        self.free.append(ss.port)

    def hello(self, data, addr):
        dev = self.check(data[4:200].decode('ascii', 'replace').strip())
        if not dev:
            return b'XCREtoken'
        old = self.sess.get(self.by_dev.get(dev, -1))
        if old:                                   # qayta ulandi (IP/port o'zgargan bo'lishi mumkin) - o'sha port qoladi
            old.host = addr; old.seen = time.monotonic()
            return b'XCRO' + struct.pack('>HI', old.port, old.sid)
        if sum(1 for x in self.sess.values() if x.host[0] == addr[0]) >= MAX_PER_IP:
            return b'XCREbusy'
        port, sock = self.open_port()
        if not sock:
            return b'XCREfull'
        sid = random.getrandbits(32) or 1
        while sid in self.sess:
            sid = random.getrandbits(32) or 1
        ss = Session(sid, dev, addr, port, sock)
        self.sess[sid] = ss; self.by_dev[dev] = sid; self.by_sock[sock] = ss
        log('ochildi', dev, addr[0], 'port', port)
        return b'XCRO' + struct.pack('>HI', port, sid)

    def on_ctrl(self):
        try:
            data, addr = self.ctrl.recvfrom(2048)
        except (BlockingIOError, InterruptedError):
            return False
        except OSError:
            return True
        if len(data) < 8 or data[:3] != b'XCR':
            return True
        t = data[3:4]
        try:
            if t == b'H':
                self.ctrl.sendto(self.hello(data, addr), addr)
                return True
            sid = struct.unpack('>I', data[4:8])[0]
            ss = self.sess.get(sid)
            if not ss or ss.host[0] != addr[0]:
                if t == b'K':
                    self.ctrl.sendto(b'XCRE' + b'nosess', addr)
                return True
        except OSError:
            return True
        ss.host = addr; ss.seen = time.monotonic()
        if t == b'K':
            try:
                self.ctrl.sendto(b'XCRk' + data[4:8], addr)
            except OSError:
                pass
        elif t == b'D' and len(data) >= 10:
            cid = struct.unpack('>H', data[8:10])[0]
            c = ss.by_cid.get(cid)
            if not c:
                return
            pl = data[10:]
            if not c['b'].take(len(pl)) or not ss.bucket.take(len(pl)):
                return
            try:
                ss.sock.sendto(pl, c['a'])
            except OSError:
                pass
        elif t == b'X':
            self.close(ss, 'launcher')
        return True

    def on_client(self, ss):
        for _ in range(64):
            try:
                data, addr = ss.sock.recvfrom(2048)
            except (BlockingIOError, InterruptedError):
                return
            except OSError:
                return
            c = ss.by_addr.get(addr)
            if not c:
                if len(ss.by_cid) >= MAX_CLIENTS:
                    continue
                cid = ss.next_cid; ss.next_cid = ss.next_cid % 65535 + 1
                while cid in ss.by_cid:
                    cid = ss.next_cid; ss.next_cid = ss.next_cid % 65535 + 1
                c = {'cid': cid, 'a': addr, 'seen': 0.0, 'b': Bucket(CLIENT_BPS)}
                ss.by_addr[addr] = c; ss.by_cid[cid] = c
            c['seen'] = time.monotonic()
            if not ss.bucket.take(len(data)):
                continue
            ss.pk += 1; ss.bytes += len(data)
            try:
                self.ctrl.sendto(b'XCRD' + struct.pack('>IH', ss.sid, c['cid']) + data, ss.host)
            except OSError:
                pass

    def sweep(self):
        now = time.monotonic()
        for ss in list(self.sess.values()):
            if now - ss.seen > SESS_IDLE:
                self.close(ss, 'jim')
                continue
            for a, c in list(ss.by_addr.items()):
                if now - c['seen'] > CLIENT_IDLE:
                    ss.by_addr.pop(a, None); ss.by_cid.pop(c['cid'], None)

    def run(self):
        log('relay ishga tushdi: boshqaruv porti', CTRL_PORT, 'ochiq portlar', POOL.start, '-', POOL.stop - 1)
        last = time.monotonic()
        while True:
            socks = [self.ctrl] + list(self.by_sock.keys())
            try:
                r, _, _ = select.select(socks, [], [], 1.0)
            except (OSError, ValueError):
                r = []
            for s in r:
                if s is self.ctrl:
                    for _ in range(256):
                        if not self.on_ctrl():
                            break
                else:
                    ss = self.by_sock.get(s)
                    if ss:
                        self.on_client(ss)
            if time.monotonic() - last > 2:
                last = time.monotonic(); self.sweep()


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--key', required=True, help="xc_data/relay.php (sayt yaratadi)")
    ap.add_argument('--bind', default='0.0.0.0')
    a = ap.parse_args()
    Relay(load_key(a.key), a.bind).run()


if __name__ == '__main__':
    main()
