<?php
/* boost-top: TOP joy auksioni (o'zimizniki).
   Qoidalar: 15 daqiqa, har taklif +2 daqiqa qo'shadi, eng kami 250 ₽, qadam +50/+100/+150/+200/+250,
   eng katta taklif yutadi, g'olib TOP joyni 1 kunga oladi (admin panelda qo'lda beriladi).
   Pul: taklif summasi balansdan darrov yechiladi; taklifi oshirib yuborilgan odamga to'liq qaytariladi.

   GET  ?state=1            -> faol/yaqin auksionlar + joriy foydalanuvchi (lenta va oyna uchun)
   GET  ?hist=1             -> 30 kunlik tarix, statistika, TOP joylar kalendari, shon-sharaf zali
   GET  ?srv=IP:port        -> shu serverning auksion yutuqlari (server sahifasidagi nishon uchun)
   GET  ?my=1               -> joriy foydalanuvchining takliflari va pul hisobi (kabinet + auksion sahifasi)
   POST action=remind       -> "Eslatib qo'y": boshlanishidan 10 daqiqa oldin Telegram'ga xabar (auc, on, csrf)
   Avto: TOP joy muddati tugashiga 2 soat qolganda auksion o'zi yaratiladi (o'chirish: xauth/auc_auto_off.txt)
   POST action=bid          -> taklif (auc, step, srv, csrf)
   CLI  php auc.php setup   -> jadvallarni yaratadi (bir marta)                                    */
declare(strict_types=1);
require __DIR__ . '/lib.php';

const AUC_MIN   = 250;                       /* eng kam narx */
const AUC_DUR   = 900;                       /* birinchi taklifdan keyin 15 daqiqa (taklif bo'lmasa auksion tugamaydi) */
const AUC_EXT   = 120;                       /* har taklif +2 daqiqa */
const AUC_STEPS = [50, 100, 150, 200, 250];
const AUC_DAYS  = 1;

function auc_setup() {
    $db = xa_db();
    $db->exec("CREATE TABLE IF NOT EXISTS bt_auc (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        pos TINYINT UNSIGNED NOT NULL,
        start_at INT UNSIGNED NOT NULL,
        end_at INT UNSIGNED NOT NULL,
        min_sum DECIMAL(9,2) NOT NULL DEFAULT 250,
        status TINYINT NOT NULL DEFAULT 0,            /* 0 faol/kutilmoqda, 1 tugadi, 2 bekor */
        test TINYINT NOT NULL DEFAULT 0,              /* 1 = faqat adminlarga ko'rinadi */
        lead_uid INT UNSIGNED NOT NULL DEFAULT 0,
        lead_srv VARCHAR(64) NOT NULL DEFAULT '',
        lead_name VARCHAR(160) NOT NULL DEFAULT '',
        lead_sum DECIMAL(9,2) NOT NULL DEFAULT 0,
        nbids INT UNSIGNED NOT NULL DEFAULT 0,
        given TINYINT NOT NULL DEFAULT 0,             /* admin TOP joyni berdi */
        created_by INT UNSIGNED NOT NULL DEFAULT 0,
        created INT UNSIGNED NOT NULL DEFAULT 0,
        KEY st (status, end_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS bt_auc_bid (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        auc_id INT UNSIGNED NOT NULL,
        uid INT UNSIGNED NOT NULL,
        srv VARCHAR(64) NOT NULL,
        srv_name VARCHAR(160) NOT NULL DEFAULT '',
        sum DECIMAL(9,2) NOT NULL,
        charged DECIMAL(9,2) NOT NULL,                /* shu taklifda balansdan yechilgan summa */
        refunded TINYINT NOT NULL DEFAULT 0,          /* 1 qaytarildi, 2 o'zining keyingi taklifiga qo'shildi */
        t INT UNSIGNED NOT NULL,
        ip VARCHAR(45) NOT NULL DEFAULT '',
        KEY a (auc_id), KEY u (uid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS bt_auc_remind (
        auc_id INT UNSIGNED NOT NULL,
        uid INT UNSIGNED NOT NULL,
        lang CHAR(2) NOT NULL DEFAULT 'ru',
        sent TINYINT NOT NULL DEFAULT 0,
        created INT UNSIGNED NOT NULL,
        PRIMARY KEY (auc_id, uid), KEY s (sent)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS bt_auc_ban (
        kind CHAR(1) NOT NULL,                        /* u = akkaunt (val = user id), s = server (val = IP:port) */
        val VARCHAR(64) NOT NULL,
        note VARCHAR(190) NOT NULL DEFAULT '',
        by_uid INT UNSIGNED NOT NULL DEFAULT 0,
        created INT UNSIGNED NOT NULL,
        PRIMARY KEY (kind, val)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/* --- qora ro'yxat (root yaratgan bt_auc_ban jadvali bo'lmasa - hech kim bloklanmaydi) --- */
function auc_ban_ok() {
    static $ok = null;
    if ($ok === null) { try { xa_db()->query('SELECT 1 FROM bt_auc_ban LIMIT 1'); $ok = true; } catch (Throwable $e) { $ok = false; } }
    return $ok;
}
function auc_banned(int $uid, string $srv = '') {
    if (!auc_ban_ok()) return false;
    $s = xa_db()->prepare("SELECT COUNT(*) FROM bt_auc_ban WHERE (kind = 'u' AND val = ?) OR (kind = 's' AND val = ?)");
    $s->execute([(string)$uid, $srv !== '' ? $srv : '-']);
    return (int)$s->fetchColumn() > 0;
}

/* Admin: taklifni bekor qilish (faqat faol auksionda).
   - yetakchi taklif: yetakchiga butun summa qaytadi; oldingi eng katta taklif (boshqa akkaunt, balansi yetsa) qayta yetakchi bo'ladi
     va undan o'sha summa yechiladi; hech kim qolmasa auksion yana birinchi taklifni kutadi;
   - oshirib ketilgan (puli allaqachon qaytgan) taklif: faqat tarixdan olib tashlanadi.
   O'chirilgan taklif refunded = 3. Natija: matn. */
function auc_bid_remove(int $bid) {
    $db = xa_db(); $now = time();
    $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT * FROM bt_auc_bid WHERE id = ?'); $s->execute([$bid]); $b = $s->fetch();
        if (!$b) { $db->rollBack(); return 'Taklif topilmadi.'; }
        $aid = (int)$b['auc_id'];
        $s = $db->prepare('SELECT * FROM bt_auc WHERE id = ? FOR UPDATE'); $s->execute([$aid]); $a = $s->fetch();
        if (!$a || (int)$a['status'] !== 0) { $db->rollBack(); return 'Faqat faol auksiondagi taklifni bekor qilish mumkin.'; }
        $s = $db->prepare('SELECT * FROM bt_auc_bid WHERE id = ? FOR UPDATE'); $s->execute([$bid]); $b = $s->fetch();
        $r = (int)$b['refunded']; $buid = (int)$b['uid'];
        if ($r === 3) { $db->rollBack(); return 'Bu taklif allaqachon bekor qilingan.'; }
        if ($r === 1) {
            $db->prepare('UPDATE bt_auc_bid SET refunded = 3 WHERE id = ?')->execute([$bid]);
            $db->prepare('UPDATE bt_auc SET nbids = (SELECT COUNT(*) FROM bt_auc_bid WHERE auc_id = ? AND refunded <> 3) WHERE id = ?')->execute([$aid, $aid]);
            $db->commit(); return "Taklif tarixdan olib tashlandi (puli avval qaytgan edi).";
        }
        if ($buid !== (int)$a['lead_uid']) { $db->rollBack(); return 'Bu taklif yetakchining oldingi taklifi - yetakchi taklifni bekor qiling.'; }
        /* yetakchi: butun ushlab turilgan summa qaytadi, uning shu auksiondagi barcha qolgan takliflari bekor */
        $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$buid]);
        $db->prepare('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?')->execute([(float)$a['lead_sum'], $buid]);
        $db->prepare('UPDATE bt_auc_bid SET refunded = 3 WHERE auc_id = ? AND uid = ? AND refunded IN (0, 2)')->execute([$aid, $buid]);
        $msg = "Yetakchi taklif bekor qilindi, {$a['lead_sum']} ₽ egasiga qaytarildi.";
        /* oldingi eng katta taklif */
        $s = $db->prepare('SELECT * FROM bt_auc_bid WHERE auc_id = ? AND refunded = 1 AND uid <> ? ORDER BY sum DESC, id DESC'); $s->execute([$aid, $buid]);
        $new = null;
        foreach ($s->fetchAll() as $c) {
            if (auc_banned((int)$c['uid'], (string)$c['srv'])) continue;
            $q = $db->prepare('SELECT COUNT(*) FROM bt_auc WHERE status = 0 AND id <> ? AND lead_srv = ?'); $q->execute([$aid, $c['srv']]);
            if ((int)$q->fetchColumn() > 0) continue;
            $q = $db->prepare('SELECT balance FROM users WHERE id = ? FOR UPDATE'); $q->execute([(int)$c['uid']]);
            if ((float)$q->fetchColumn() + 0.001 < (float)$c['sum']) continue;
            $new = $c; break;
        }
        if ($new) {
            $db->prepare('UPDATE users SET balance = ROUND(balance - ?, 2) WHERE id = ?')->execute([(float)$new['sum'], (int)$new['uid']]);
            $db->prepare('UPDATE bt_auc_bid SET refunded = 0 WHERE id = ?')->execute([(int)$new['id']]);
            $db->prepare('UPDATE bt_auc SET lead_uid = ?, lead_srv = ?, lead_name = ?, lead_sum = ?, end_at = GREATEST(end_at, ?) WHERE id = ?')
               ->execute([(int)$new['uid'], $new['srv'], $new['srv_name'], (float)$new['sum'], $now + AUC_EXT, $aid]);
            $msg .= " Yangi yetakchi: {$new['srv_name']} ({$new['sum']} ₽, balansidan qayta yechildi).";
        } else {
            $db->prepare('UPDATE bt_auc SET lead_uid = 0, lead_srv = \'\', lead_name = \'\', lead_sum = 0, end_at = start_at + ? WHERE id = ?')->execute([AUC_DUR, $aid]);
            $msg .= ' Boshqa yetakchi yo\'q - auksion yana birinchi taklifni kutadi.';
        }
        $db->prepare('UPDATE bt_auc SET nbids = (SELECT COUNT(*) FROM bt_auc_bid WHERE auc_id = ? AND refunded <> 3) WHERE id = ?')->execute([$aid, $aid]);
        $db->commit();
        return $msg;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('bt auc remove: ' . $e->getMessage());
        return 'Xato: ' . $e->getMessage();
    }
}

function auc_user(int $uid) {
    if (!$uid) return null;
    $s = xa_db()->prepare('SELECT id, login, balance, is_admin FROM users WHERE id = ?');
    $s->execute([$uid]);
    return $s->fetch() ?: null;
}

/* auksion admini: sayt admini (is_admin=1) yoki xauth/auc_admins.txt dagi akkaunt ID lari (har qatorda bitta) */
function auc_is_admin($me) {
    if (!$me) return false;
    if ((int)$me['is_admin'] === 1) return true;
    $f = __DIR__ . '/auc_admins.txt';
    if (!is_file($f)) return false;
    foreach (preg_split('/\s+/', (string)file_get_contents($f)) as $id) if ($id !== '' && ctype_digit($id) && (int)$id === (int)$me['id']) return true;
    return false;
}

function auc_csrf() {
    xa_session();
    if (empty($_SESSION['bt_auc_csrf'])) $_SESSION['bt_auc_csrf'] = bin2hex(random_bytes(16));
    return (string)$_SESSION['bt_auc_csrf'];
}

function auc_notify(string $text) {
    $c = xa_cfg();
    $tok = (string)($c['tg_token'] ?? ''); $chat = (string)($c['auc_chat'] ?? '');
    if (strpos($tok, ':') === false || $chat === '') return;
    $ch = curl_init('https://api.telegram.org/bot' . $tok . '/sendMessage');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['chat_id' => $chat, 'text' => $text]),
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    curl_exec($ch); curl_close($ch);
}

/* Vaqti tugagan auksionlarni yopadi (har so'rovda chaqiriladi - cron kerak emas) */
function auc_finalize() {
    $db = xa_db(); $now = time();
    $ids = $db->query('SELECT id FROM bt_auc WHERE status = 0 AND nbids > 0 AND end_at <= ' . $now)->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $db->beginTransaction();
        $s = $db->prepare('SELECT * FROM bt_auc WHERE id = ? FOR UPDATE'); $s->execute([$id]); $a = $s->fetch();
        if (!$a || (int)$a['status'] !== 0 || (int)$a['nbids'] === 0 || (int)$a['end_at'] > time()) { $db->rollBack(); continue; }
        $db->prepare('UPDATE bt_auc SET status = 1 WHERE id = ?')->execute([$id]);
        $db->commit();
        if ((int)$a['lead_uid']) {
            $u = auc_user((int)$a['lead_uid']);
            auc_notify(($a['test'] ? '[TEST] ' : '') . "🏆 Auksion tugadi: TOP-{$a['pos']}\nG'olib: {$a['lead_name']} ({$a['lead_srv']})\nNarx: {$a['lead_sum']} ₽\nAkkaunt: " . ($u['login'] ?? '?') .
                "\n\nAdmin panelda shu serverga TOP-{$a['pos']} ni " . AUC_DAYS . " kunga bering.");
        } else {
            auc_notify(($a['test'] ? '[TEST] ' : '') . "Auksion tugadi: TOP-{$a['pos']} - taklif bo'lmadi, joy oddiy narxda sotiladi.");
        }
    }
}

/* Server boost-top'da bormi va nomi qanday */
function auc_srv_name(string $addr) {
    $url = (getenv('BT_AUC_SITE') ?: 'https://boost-top.com') . '/servers/' . $addr . '/info/';
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'bt-auc']);
    $h = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) return '';
    if (preg_match('~<h1 id="name_\d+"[^>]*>(.*?)</h1>~is', $h, $m) || preg_match('~<title>(.*?)\s*\|\s*Информация~isu', $h, $m))
        return mb_substr(trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')), 0, 150);
    return $addr;
}

/* --- sayt sahifalaridan ma'lumot (TOP joylar, server xaritasi/online). Natija vaqtinchalik papkada keshlanadi --- */
function auc_site() { return getenv('BT_AUC_SITE') ?: 'https://boost-top.com'; }
function auc_fetch(string $path, int $to = 5) {
    $ch = curl_init(auc_site() . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $to, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'bt-auc']);
    $h = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $code === 200 ? $h : '';
}
function auc_cdir() {   /* kesh papkasi yozib bo'lmasa '' - unda sayt sahifalari umuman o'qilmaydi (sekinlashmasin) */
    static $d = null; if ($d !== null) return $d;
    foreach ([sys_get_temp_dir() . '/bt_auc_cache', __DIR__ . '/.auc_cache'] as $x) { if (!is_dir($x)) @mkdir($x, 0700, true); if (is_dir($x) && is_writable($x)) return $d = $x; }
    return $d = '';
}
function auc_cget(string $k, int $ttl) {
    if (auc_cdir() === '') return null;
    $f = auc_cdir() . '/' . md5($k) . '.json';
    if (!is_file($f) || ($ttl > 0 && filemtime($f) < time() - $ttl)) return null;
    $v = json_decode((string)@file_get_contents($f), true); return is_array($v) ? $v : null;
}
function auc_cput(string $k, array $v) { if (auc_cdir() === '') return; $f = auc_cdir() . '/' . md5($k) . '.json'; @file_put_contents($f . '.tmp', json_encode($v, JSON_UNESCAPED_UNICODE)); @rename($f . '.tmp', $f); }
function auc_txt(string $h) { return trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES, 'UTF-8'))); }

/* server sahifasidan: nomi, xarita, online, bayroq, TOP joyi va tugash vaqti */
function auc_srv_info(string $addr, bool $fetch = true) {
    if (!preg_match('~^(\d{1,3}\.){3}\d{1,3}:\d{2,5}$~', $addr)) return null;
    $c = auc_cget('srv:' . $addr, 180); if ($c !== null || !$fetch || auc_cdir() === '') return $c;
    $h = auc_fetch('/servers/' . $addr . '/info/', 4);
    $i = ['ok' => 0];
    if ($h !== '') {
        $i['ok'] = 1;
        if (preg_match('~<h1 id="name_\d+"[^>]*>(.*?)</h1>~is', $h, $m)) $i['name'] = mb_substr(auc_txt($m[1]), 0, 150);
        if (preg_match('~boost-server-map-name">([^<]*)<~', $h, $m)) $i['map'] = auc_txt($m[1]);
        if (preg_match('~players_online_title">[^<]*</span>\s*<strong>(\d+)</strong>~', $h, $m)) $i['pl'] = (int)$m[1];
        $i['on'] = strpos($h, 'data-i18n="status_online"') !== false ? 1 : 0;
        if (preg_match('~boost-server-detail-address">\s*<img src="/?media/flags/([a-z]{2})\.gif~', $h, $m)) $i['flag'] = $m[1];
        if (preg_match('~<strong>\s*TOP[^<]*</strong>\s*<span class="boost-server-service-detail">[^<]*?(\d+)\s*</span>(?:(?!</div>).)*?data-expires="(\d+)"~s', $h, $m)) $i['top'] = ['pos' => (int)$m[1], 'exp' => (int)$m[2]];
    }
    auc_cput('srv:' . $addr, $i);
    return $i;
}

/* bosh sahifadagi 5 ta TOP joy: kim turibdi, qachon bo'shaydi */
function auc_slots(bool $fetch = true) {
    $c = auc_cget('slots', 300); if ($c !== null || !$fetch || auc_cdir() === '') return $c ?? auc_cget('slots', 0);
    $h = auc_fetch('/', 6); if ($h === '') return auc_cget('slots', 0);
    $parts = preg_split('~class="uk-panel uk-panel-box uk-panel-box-secondary top-box"~', $h); array_shift($parts);
    $out = []; $pos = 0;
    foreach ($parts as $p) {
        $p = substr($p, 0, 3000); $pos++; if ($pos > 5) break;
        $sl = ['pos' => $pos, 'free' => 1];
        if (strpos($p, 'top-free-hostname') === false && preg_match('~href="/servers/([\d.]+:\d+)/info/"~', $p, $m)) {
            $sl = ['pos' => $pos, 'free' => 0, 'srv' => $m[1]];
            if (preg_match('~top-long-hostname[^>]*>(.*?)</span>~s', $p, $m)) $sl['name'] = mb_substr(auc_txt($m[1]), 0, 150);
            if (preg_match('~class="map-name">([^<]*)<~', $p, $m)) $sl['map'] = auc_txt($m[1]);
            if (preg_match('~</span>:\s*(\d+)/(\d+)~', $p, $m)) { $sl['pl'] = (int)$m[1]; $sl['max'] = (int)$m[2]; }
            $inf = auc_srv_info($sl['srv']);
            if ($inf && !empty($inf['top'])) { $sl['exp'] = (int)$inf['top']['exp']; if ((int)$inf['top']['pos'] >= 1 && (int)$inf['top']['pos'] <= 5) $sl['pos'] = (int)$inf['top']['pos']; }
        }
        $out[] = $sl;
    }
    usort($out, function ($a, $b) { return $a['pos'] <=> $b['pos']; });
    $r = ['t' => time(), 'list' => $out];
    if ($out) auc_cput('slots', $r);
    return $r;
}

/* Avto-auksion: band TOP joyning muddati tugashiga 2 soat qolganda auksion yaratiladi (boshlanishi = tugash vaqti).
   Egasi muddatni uzaytirsa va hali taklif bo'lmasa - boshlanish vaqti ham suriladi. 5 daqiqada bir marta ishlaydi. */
function auc_auto() {
    if (is_file(__DIR__ . '/auc_auto_off.txt') || auc_cdir() === '') return;
    $lk = @fopen(auc_cdir() . '/auto.lock', 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return;
    $st = auc_cget('auto', 300); if ($st !== null) { flock($lk, LOCK_UN); return; }
    auc_cput('auto', ['t' => time()]);
    $sl = auc_slots(true); $db = xa_db(); $now = time();
    foreach (($sl['list'] ?? []) as $x) {
        if (!empty($x['free']) || empty($x['exp'])) continue;
        $exp = (int)$x['exp']; $pos = (int)$x['pos'];
        $s = $db->prepare('SELECT * FROM bt_auc WHERE status = 0 AND pos = ? ORDER BY id DESC LIMIT 1'); $s->execute([$pos]); $a = $s->fetch();
        if ($a) {
            if ((int)$a['created_by'] === 0 && (int)$a['nbids'] === 0 && $exp > (int)$a['start_at'] + 300)
                $db->prepare('UPDATE bt_auc SET start_at = ?, end_at = ? WHERE id = ? AND nbids = 0')->execute([$exp, $exp + AUC_DUR, (int)$a['id']]);
            continue;
        }
        if ($exp - $now > 7200 || $exp < $now - 1800) continue;
        $db->prepare('INSERT INTO bt_auc (pos, start_at, end_at, min_sum, status, test, created_by, created) VALUES (?, ?, ?, ?, 0, 0, 0, ?)')
           ->execute([$pos, $exp, $exp + AUC_DUR, AUC_MIN, $now]);
        auc_notify("🔔 TOP-$pos auksioni e'lon qilindi: " . date('d.m H:i', $exp) . " da boshlanadi.");
    }
    flock($lk, LOCK_UN);
}
function auc_after() {   /* javob yuborilgandan keyin (foydalanuvchi kutmaydi) */
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { auc_auto(); } catch (Throwable $e) { error_log('bt auc auto: ' . $e->getMessage()); }
        try { auc_remind_send(); } catch (Throwable $e) { error_log('bt auc remind: ' . $e->getMessage()); }
    });
}

/* --- "Eslatib qo'y": Telegram orqali kirgan foydalanuvchiga boshlanishidan 10 daqiqa oldin xabar --- */
function auc_rem_ok() {   /* jadval bormi (root yaratadi) */
    static $ok = null; if ($ok !== null) return $ok;
    try { xa_db()->query('SELECT 1 FROM bt_auc_remind LIMIT 1'); return $ok = true; } catch (Throwable $e) { return $ok = false; }
}
function auc_tg_id(int $uid) {
    $s = xa_db()->prepare("SELECT puid FROM xauth_links WHERE provider = 'tg' AND user_id = ? LIMIT 1"); $s->execute([$uid]);
    $v = (string)($s->fetchColumn() ?: ''); return ctype_digit($v) ? $v : '';
}
function auc_tg_send(string $chat, string $text, string $btn, string $url) {
    $tok = (string)(xa_cfg()['tg_token'] ?? ''); if (strpos($tok, ':') === false) return false;
    $ch = curl_init((getenv('BT_AUC_TGAPI') ?: 'https://api.telegram.org') . '/bot' . $tok . '/sendMessage');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['chat_id' => $chat, 'text' => $text, 'reply_markup' => ['inline_keyboard' => [[['text' => $btn, 'url' => $url]]]]])]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
    return !empty($r['ok']);
}
function auc_remind() {
    $o = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($o !== '' && !preg_match('~^https://(www\.)?boost-top\.com$~', $o) && $o !== getenv('BT_AUC_ORIGIN')) auc_out(['ok' => 0, 'e' => 'origin'], 403);
    $uid = xa_current_user(); if (!$uid) auc_out(['ok' => 0, 'e' => 'auth']);
    xa_session(); $tok = (string)($_SESSION['bt_auc_csrf'] ?? '');
    if (strlen($tok) !== 32 || !hash_equals($tok, (string)($_POST['csrf'] ?? ''))) auc_out(['ok' => 0, 'e' => 'csrf']);
    session_write_close();
    if (!auc_rem_ok()) auc_out(['ok' => 0, 'e' => 'err']);
    $aid = (int)($_POST['auc'] ?? 0); $on = (int)($_POST['on'] ?? 1);
    if (!$on) { xa_db()->prepare('DELETE FROM bt_auc_remind WHERE auc_id = ? AND uid = ? AND sent = 0')->execute([$aid, $uid]); auc_out(['ok' => 1, 'on' => 0]); }
    if (auc_tg_id($uid) === '') auc_out(['ok' => 0, 'e' => 'notg']);
    $s = xa_db()->prepare('SELECT start_at, status, test FROM bt_auc WHERE id = ?'); $s->execute([$aid]); $a = $s->fetch();
    if (!$a || (int)$a['status'] !== 0 || (int)$a['start_at'] <= time()) auc_out(['ok' => 0, 'e' => 'closed']);
    $l = (string)($_POST['l'] ?? 'ru'); if (!in_array($l, ['ru', 'uz', 'en'], true)) $l = 'ru';
    xa_db()->prepare('INSERT INTO bt_auc_remind (auc_id, uid, lang, sent, created) VALUES (?, ?, ?, 0, ?) ON DUPLICATE KEY UPDATE lang = VALUES(lang)')->execute([$aid, $uid, $l, time()]);
    auc_out(['ok' => 1, 'on' => 1]);
}
function auc_remind_send() {
    if (!auc_rem_ok()) return;
    if (auc_cdir() !== '') { if (auc_cget('remsend', 50) !== null) return; auc_cput('remsend', ['t' => time()]); }
    $db = xa_db(); $now = time();
    $rows = $db->query('SELECT r.auc_id, r.uid, r.lang, a.pos, a.start_at FROM bt_auc_remind r JOIN bt_auc a ON a.id = r.auc_id WHERE r.sent = 0 AND a.status = 0 AND a.start_at <= ' . ($now + 600) . ' LIMIT 50')->fetchAll();
    $T = ['uz' => ["🔔 TOP-%d auksioni %s boshlanadi!\nServeringizni TOP'ga chiqarish imkoniyatini qo'ldan boy bermang.", "🔔 TOP-%d auksioni boshlandi!\nBirinchi taklif 15 daqiqalik taymerni ishga tushiradi.", 'Auksionga o\'tish'],
          'ru' => ["🔔 Аукцион ТОП-%d начнётся %s!\nНе упустите шанс вывести сервер в ТОП.", "🔔 Аукцион ТОП-%d начался!\nПервая ставка запускает 15-минутный таймер.", 'Перейти к аукциону'],
          'en' => ["🔔 The TOP-%d auction starts %s!\nDon't miss your chance to put your server in the TOP.", "🔔 The TOP-%d auction has started!\nThe first bid starts the 15-minute timer.", 'Go to the auction']];
    $in = ['uz' => '%d daqiqadan keyin', 'ru' => 'через %d мин', 'en' => 'in %d min'];
    foreach ($rows as $r) {
        $db->prepare('UPDATE bt_auc_remind SET sent = 1 WHERE auc_id = ? AND uid = ? AND sent = 0')->execute([(int)$r['auc_id'], (int)$r['uid']]);
        $chat = auc_tg_id((int)$r['uid']); if ($chat === '') continue;
        $t = $T[$r['lang']] ?? $T['ru']; $left = (int)$r['start_at'] - $now;
        $txt = $left > 60 ? sprintf($t[0], (int)$r['pos'], sprintf($in[$r['lang']] ?? $in['ru'], (int)ceil($left / 60))) : sprintf($t[1], (int)$r['pos']);
        $ok = auc_tg_send($chat, $txt, $t[2], auc_site() . '/#auksion');
        if (!$ok) $db->prepare('UPDATE bt_auc_remind SET sent = 2 WHERE auc_id = ? AND uid = ?')->execute([(int)$r['auc_id'], (int)$r['uid']]);
    }
}

/* --- "Mening takliflarim": har auksion bo'yicha takliflar va pul hisobi --- */
function auc_my() {
    $me = auc_user(xa_current_user()); if (!$me) auc_out(['ok' => 0, 'e' => 'auth']);
    $uid = (int)$me['id']; $db = xa_db();
    $s = $db->prepare('SELECT b.auc_id, b.srv, b.srv_name, b.sum, b.charged, b.refunded, b.t FROM bt_auc_bid b WHERE b.uid = ? ORDER BY b.id DESC LIMIT 500'); $s->execute([$uid]);
    $by = []; foreach ($s as $b) $by[(int)$b['auc_id']][] = $b;
    $out = []; $tot = ['n' => 0, 'bids' => 0, 'wins' => 0, 'spent' => 0.0, 'held' => 0.0, 'back' => 0.0, 'lead' => 0];
    if ($by) {
        $q = $db->query('SELECT * FROM bt_auc WHERE id IN (' . implode(',', array_keys($by)) . ') ORDER BY id DESC');
        foreach ($q as $a) {
            $id = (int)$a['id']; $bs = $by[$id]; $st = (int)$a['status']; $lead = (int)$a['lead_uid'] === $uid;
            $charged = 0.0; foreach ($bs as $b) $charged += (float)$b['charged'];
            $kept = ($lead && $st !== 2) ? (float)$a['lead_sum'] : 0.0;
            $me_st = $st === 2 ? 'cancel' : ($st === 1 ? ($lead ? 'won' : 'lost') : ($lead ? 'lead' : 'outbid'));
            $out[] = ['id' => $id, 'pos' => (int)$a['pos'], 'st' => $me_st, 'test' => (int)$a['test'], 'start' => (int)$a['start_at'], 'end' => (int)$a['end_at'],
                'cur' => (float)$a['lead_sum'], 'n' => (int)$a['nbids'], 'max' => max(array_map(function ($b) { return (float)$b['sum']; }, $bs)),
                'charged' => round($charged, 2), 'kept' => round($kept, 2), 'back' => round($charged - $kept, 2), 'given' => (int)$a['given'],
                'bids' => array_map(function ($b) { return ['sum' => (float)$b['sum'], 'charged' => (float)$b['charged'], 'r' => (int)$b['refunded'], 't' => (int)$b['t'], 'srv' => $b['srv'], 'name' => $b['srv_name']]; }, $bs)];
            if ($a['test']) continue;
            $tot['n']++; $tot['bids'] += count(array_filter($bs, function ($b) { return (int)$b['refunded'] !== 3; })); $tot['back'] += $charged - $kept;
            if ($me_st === 'won') { $tot['wins']++; $tot['spent'] += $kept; }
            if ($me_st === 'lead') { $tot['lead']++; $tot['held'] += $kept; }
        }
    }
    foreach (['spent', 'held', 'back'] as $k) $tot[$k] = round($tot[$k], 2);
    auc_out(['ok' => 1, 'list' => $out, 'tot' => $tot, 'balance' => (float)$me['balance']]);
}

/* server sahifasidagi nishon uchun: yutgan auksionlari va hozir yetakchimi */
function auc_srvwins() {
    $srv = trim((string)$_GET['srv']);
    if (!preg_match('~^(\d{1,3}\.){3}\d{1,3}:\d{2,5}$~', $srv)) auc_out(['ok' => 0]);
    $s = xa_db()->prepare('SELECT pos, lead_sum, end_at FROM bt_auc WHERE status = 1 AND test = 0 AND nbids > 0 AND lead_srv = ? ORDER BY end_at DESC LIMIT 20'); $s->execute([$srv]);
    $w = array_map(function ($r) { return ['pos' => (int)$r['pos'], 'sum' => (float)$r['lead_sum'], 't' => (int)$r['end_at']]; }, $s->fetchAll());
    $s = xa_db()->prepare('SELECT pos, lead_sum FROM bt_auc WHERE status = 0 AND test = 0 AND nbids > 0 AND lead_srv = ? AND start_at <= ? LIMIT 1'); $s->execute([$srv, time()]);
    $l = $s->fetch();
    auc_out(['ok' => 1, 'wins' => $w, 'lead' => $l ? ['pos' => (int)$l['pos'], 'sum' => (float)$l['lead_sum']] : null]);
}

/* auksion sahifasini hozir ochib turganlar soni (sahifa har 4 s so'raydi; 35 s ichida kelganlar sanaladi) */
function auc_watch(string $w) {
    if (auc_cdir() === '' || !preg_match('~^[a-z0-9]{8,16}$~', $w)) return 0;
    $f = auc_cdir() . '/watch.json'; $now = time();
    $h = @fopen($f, 'c+'); if (!$h) return 0;
    flock($h, LOCK_EX);
    $d = json_decode((string)stream_get_contents($h), true); if (!is_array($d)) $d = [];
    $d[$w] = $now;
    foreach ($d as $k => $t) if ($t < $now - 35) unset($d[$k]);
    if (count($d) > 5000) $d = array_slice($d, -5000, null, true);
    ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d)); fflush($h);
    flock($h, LOCK_UN); fclose($h);
    return count($d);
}

function auc_out(array $d, int $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

function auc_state() {
    $me = auc_user(xa_current_user());
    $adm = auc_is_admin($me);
    $now = time();
    $rows = xa_db()->query('SELECT * FROM bt_auc WHERE (status = 0 AND start_at <= ' . ($now + 7200) . ')   /* boshlanishiga 2 soat qolganda lenta chiqadi */ OR (status = 1 AND end_at > ' . ($now - 600) . ') ORDER BY end_at')->fetchAll();
    $list = [];
    foreach ($rows as $a) {
        if ($a['test'] && !$adm) continue;
        $list[] = [
            'id' => (int)$a['id'], 'pos' => (int)$a['pos'], 'test' => (int)$a['test'],
            'st' => (int)$a['status'] === 1 ? 'done' : ((int)$a['start_at'] > $now ? 'soon' : 'live'),
            'wait' => ((int)$a['status'] === 0 && (int)$a['nbids'] === 0) ? 1 : 0,                     /* birinchi taklif kutilmoqda - taymer yurmaydi */
            'dur' => (int)$a['nbids'] === 0 ? max(60, (int)$a['end_at'] - (int)$a['start_at']) : AUC_DUR,
            'start_in' => max(0, (int)$a['start_at'] - $now),
            'left' => (int)$a['nbids'] === 0 ? max(60, (int)$a['end_at'] - (int)$a['start_at']) : max(0, (int)$a['end_at'] - $now),
            'sum' => (float)$a['lead_sum'], 'min' => (float)$a['min_sum'], 'n' => (int)$a['nbids'],
            'leader' => $a['lead_name'], 'lsrv' => $a['lead_srv'], 'me' => $me && (int)$a['lead_uid'] === (int)$me['id'] ? 1 : 0,
            'lmap' => $a['lead_srv'] !== '' ? (string)((auc_cget('srv:' . $a['lead_srv'], 86400) ?? [])['map'] ?? '') : '',
        ];
    }
    $out = ['ok' => 1, 'list' => $list, 'steps' => AUC_STEPS, 'days' => AUC_DAYS, 'ext' => AUC_EXT,
        'me' => $me ? ['logged' => 1, 'balance' => (float)$me['balance'], 'csrf' => auc_csrf(), 'admin' => $adm ? 1 : 0] : ['logged' => 0]];
    if ($me) {   /* oxirgi taklif qilgan serveri - qayta yozmasligi uchun */
        $s = xa_db()->prepare('SELECT srv FROM bt_auc_bid WHERE uid = ? ORDER BY id DESC LIMIT 1'); $s->execute([(int)$me['id']]);
        $out['me']['srv'] = (string)($s->fetchColumn() ?: '');
        $out['me']['tg'] = auc_tg_id((int)$me['id']) !== '' ? 1 : 0;
        if (auc_banned((int)$me['id'])) $out['me']['ban'] = 1;
        $out['me']['rem'] = [];
        if (auc_rem_ok()) { $s = xa_db()->prepare('SELECT auc_id FROM bt_auc_remind WHERE uid = ? AND sent = 0'); $s->execute([(int)$me['id']]); $out['me']['rem'] = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
    }
    $out['remind'] = auc_rem_ok() ? 1 : 0;
    if (isset($_GET['w'])) $out['watch'] = auc_watch((string)$_GET['w']);
    auc_after();
    auc_out($out);
}

/* Ochiq tarix: oxirgi 30 kun auksionlari, har birining takliflari, statistika (?hist=1) */
function auc_mask(string $l) {
    $n = mb_strlen($l);
    if ($n <= 2) return mb_substr($l, 0, 1) . '***';
    return mb_substr($l, 0, 2) . '***' . mb_substr($l, -1);
}
function auc_hist() {
    $me = auc_user(xa_current_user());
    $adm = auc_is_admin($me);
    $since = time() - 30 * 86400;
    $s = xa_db()->prepare('SELECT * FROM bt_auc WHERE status IN (0, 1) AND (start_at >= ? OR status = 0)' . ($adm ? '' : ' AND test = 0') . ' ORDER BY (status = 0) DESC, end_at DESC LIMIT 200');
    $s->execute([$since]);
    $rows = $s->fetchAll();
    $ids = array_map(function ($a) { return (int)$a['id']; }, $rows);
    $bids = [];
    if ($ids) {
        $q = xa_db()->query('SELECT b.auc_id, b.uid, b.srv, b.srv_name, b.sum, b.t, u.login FROM bt_auc_bid b LEFT JOIN users u ON u.id = b.uid WHERE b.auc_id IN (' . implode(',', $ids) . ') AND b.refunded <> 3 ORDER BY b.id DESC');
        foreach ($q as $b) $bids[(int)$b['auc_id']][] = ['srv' => $b['srv'], 'name' => $b['srv_name'], 'sum' => (float)$b['sum'], 't' => (int)$b['t'],
            'who' => auc_mask((string)$b['login']), 'me' => $me && (int)$b['uid'] === (int)$me['id'] ? 1 : 0];
    }
    $list = []; $st = ['sold' => 0, 'total' => 0.0, 'max' => 0.0, 'bids' => 0, 'users' => 0, 'auctions' => 0]; $users = [];
    foreach ($rows as $a) {
        $id = (int)$a['id']; $done = (int)$a['status'] === 1;
        $list[] = ['id' => $id, 'pos' => (int)$a['pos'], 'st' => $done ? 'done' : ((int)$a['start_at'] > time() ? 'soon' : 'live'), 'test' => (int)$a['test'],
            'start' => (int)$a['start_at'], 'end' => (int)$a['nbids'] ? (int)$a['end_at'] : 0, 'sum' => (float)$a['lead_sum'], 'min' => (float)$a['min_sum'],
            'n' => (int)$a['nbids'], 'leader' => $a['lead_name'], 'lsrv' => $a['lead_srv'], 'given' => (int)$a['given'], 'bids' => $bids[$id] ?? []];
        if ($done && !$a['test']) {
            $st['auctions']++;
            if ((int)$a['nbids'] > 0) { $st['sold']++; $st['total'] += (float)$a['lead_sum']; $st['max'] = max($st['max'], (float)$a['lead_sum']); }
            $st['bids'] += (int)$a['nbids'];
        }
    }
    $q = xa_db()->prepare('SELECT COUNT(DISTINCT b.uid) FROM bt_auc_bid b JOIN bt_auc a ON a.id = b.auc_id WHERE a.test = 0 AND b.refunded <> 3 AND b.t >= ?');
    $q->execute([$since]); $st['users'] = (int)$q->fetchColumn();
    $st['avg'] = $st['sold'] ? round($st['total'] / $st['sold'], 2) : 0;
    $db = xa_db();
    /* shon-sharaf zali (butun davr) */
    $fame = ['srv' => [], 'users' => [], 'rec' => null, 'hot' => null];
    foreach ($db->query('SELECT lead_srv, MAX(lead_name) nm, COUNT(*) w, SUM(lead_sum) total, MAX(lead_sum) mx FROM bt_auc WHERE status = 1 AND test = 0 AND nbids > 0 GROUP BY lead_srv ORDER BY w DESC, total DESC LIMIT 5') as $r)
        $fame['srv'][] = ['srv' => $r['lead_srv'], 'name' => $r['nm'], 'w' => (int)$r['w'], 'total' => (float)$r['total'], 'max' => (float)$r['mx']];
    $wins = []; foreach ($db->query('SELECT lead_uid, COUNT(*) c FROM bt_auc WHERE status = 1 AND test = 0 AND nbids > 0 GROUP BY lead_uid') as $r) $wins[(int)$r['lead_uid']] = (int)$r['c'];
    foreach ($db->query('SELECT b.uid, u.login, COUNT(*) c, MAX(b.sum) mx FROM bt_auc_bid b JOIN bt_auc a ON a.id = b.auc_id LEFT JOIN users u ON u.id = b.uid WHERE a.test = 0 AND b.refunded <> 3 GROUP BY b.uid, u.login ORDER BY c DESC LIMIT 5') as $r)
        $fame['users'][] = ['who' => auc_mask((string)$r['login']), 'bids' => (int)$r['c'], 'max' => (float)$r['mx'], 'w' => $wins[(int)$r['uid']] ?? 0, 'me' => $me && (int)$r['uid'] === (int)$me['id'] ? 1 : 0];
    $r = $db->query('SELECT pos, lead_name, lead_srv, lead_sum, end_at FROM bt_auc WHERE status = 1 AND test = 0 AND nbids > 0 ORDER BY lead_sum DESC, end_at LIMIT 1')->fetch();
    if ($r) $fame['rec'] = ['pos' => (int)$r['pos'], 'name' => $r['lead_name'], 'srv' => $r['lead_srv'], 'sum' => (float)$r['lead_sum'], 't' => (int)$r['end_at']];
    $r = $db->query('SELECT pos, nbids, lead_name, end_at FROM bt_auc WHERE status = 1 AND test = 0 ORDER BY nbids DESC, end_at LIMIT 1')->fetch();
    if ($r && (int)$r['nbids'] > 0) $fame['hot'] = ['pos' => (int)$r['pos'], 'n' => (int)$r['nbids'], 'name' => $r['lead_name'], 't' => (int)$r['end_at']];
    /* TOP joylar kalendari (keshdan; yangilash javobdan keyin) */
    $sl = auc_slots(false); $slots = [];
    foreach (($sl['list'] ?? []) as $x) {
        foreach ($list as $a) if ($a['pos'] === (int)$x['pos'] && $a['st'] !== 'done') { $x['auc'] = ['id' => $a['id'], 'st' => $a['st'], 'start' => $a['start']]; break; }
        $slots[] = $x;
    }
    /* takliflar lentasidagi serverlar: xarita, online, bayroq (faqat faol auksionlar, keshdan) */
    $cards = [];
    foreach ($list as $a) { if ($a['st'] === 'done') continue; foreach ($a['bids'] as $b) {
        if (isset($cards[$b['srv']]) || count($cards) >= 8) continue;
        $i = auc_srv_info($b['srv'], count($cards) < 4);
        if ($i && !empty($i['ok'])) $cards[$b['srv']] = ['map' => $i['map'] ?? '', 'pl' => $i['pl'] ?? null, 'on' => $i['on'] ?? 0, 'flag' => $i['flag'] ?? ''];
    } }
    auc_after();
    auc_out(['ok' => 1, 'now' => time(), 'list' => $list, 'stats' => $st, 'fame' => $fame, 'slots' => $slots, 'cards' => (object)$cards]);
}

function auc_bid() {
    $o = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($o !== '' && !preg_match('~^https://(www\.)?boost-top\.com$~', $o) && $o !== getenv('BT_AUC_ORIGIN')) auc_out(['ok' => 0, 'e' => 'origin'], 403);
    $uid = xa_current_user();
    if (!$uid) auc_out(['ok' => 0, 'e' => 'auth']);
    xa_session();
    $tok = (string)($_SESSION['bt_auc_csrf'] ?? '');
    if (strlen($tok) !== 32 || !hash_equals($tok, (string)($_POST['csrf'] ?? ''))) auc_out(['ok' => 0, 'e' => 'csrf']);
    session_write_close();
    $aid = (int)($_POST['auc'] ?? 0); $step = (int)($_POST['step'] ?? -1);
    $srv = trim((string)($_POST['srv'] ?? ''));
    if (!preg_match('~^(\d{1,3}\.){3}\d{1,3}:\d{2,5}$~', $srv)) auc_out(['ok' => 0, 'e' => 'srv']);
    if (auc_banned($uid, $srv)) auc_out(['ok' => 0, 'e' => 'ban']);
    $name = auc_srv_name($srv);
    if ($name === '') auc_out(['ok' => 0, 'e' => 'srv404']);
    $db = xa_db(); $now = time();
    try {
        $db->beginTransaction();
        $s = $db->prepare('SELECT * FROM bt_auc WHERE id = ? FOR UPDATE'); $s->execute([$aid]); $a = $s->fetch();
        if (!$a || (int)$a['status'] !== 0 || (int)$a['start_at'] > $now || ((int)$a['nbids'] > 0 && (int)$a['end_at'] <= $now)) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'closed']); }
        $me = auc_user($uid);
        if ($a['test'] && !auc_is_admin($me)) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'closed']); }
        $lead = (int)$a['lead_uid'];
        /* foydalanuvchi ko'rgan narx o'zgargan bo'lsa (shu orada boshqa odam taklif qildi) - qayta tanlasin */
        if (isset($_POST['base']) && abs((float)$_POST['base'] - (float)($lead ? $a['lead_sum'] : $a['min_sum'])) > 0.001) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'step']); }
        if ($lead) { if (!in_array($step, AUC_STEPS, true)) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'step']); } $total = (float)$a['lead_sum'] + $step; }
        else { if ($step !== 0 && !in_array($step, AUC_STEPS, true)) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'step']); } $total = (float)$a['min_sum'] + $step; }
        /* 1 server = 1 joy: boshqa faol auksionda yetakchi bo'lsa ruxsat yo'q */
        $s = $db->prepare('SELECT COUNT(*) FROM bt_auc WHERE status = 0 AND id <> ? AND lead_srv = ?'); $s->execute([$aid, $srv]);
        if ((int)$s->fetchColumn() > 0) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'srvbusy']); }
        $s = $db->prepare('SELECT balance FROM users WHERE id = ? FOR UPDATE'); $s->execute([$uid]); $bal = (float)$s->fetchColumn();
        $need = $lead === $uid ? round($total - (float)$a['lead_sum'], 2) : $total;
        if ($bal + 0.001 < $need) { $db->rollBack(); auc_out(['ok' => 0, 'e' => 'money', 'need' => $need, 'balance' => $bal]); }
        $db->prepare('UPDATE users SET balance = ROUND(balance - ?, 2) WHERE id = ?')->execute([$need, $uid]);
        if ($lead && $lead !== $uid) {
            $s = $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE'); $s->execute([$lead]);
            $db->prepare('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?')->execute([(float)$a['lead_sum'], $lead]);
            $db->prepare('UPDATE bt_auc_bid SET refunded = 1 WHERE auc_id = ? AND uid = ? AND refunded = 0')->execute([$aid, $lead]);
        } elseif ($lead === $uid) {
            $db->prepare('UPDATE bt_auc_bid SET refunded = 2 WHERE auc_id = ? AND uid = ? AND refunded = 0')->execute([$aid, $uid]);
        }
        $db->prepare('INSERT INTO bt_auc_bid (auc_id, uid, srv, srv_name, sum, charged, t, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$aid, $uid, $srv, $name, $total, $need, $now, xa_ip()]);
        /* birinchi taklif: taymer endi boshlanadi (admin bergan davomiylik, odatda 15 daqiqa); keyingilari +2 daqiqa */
        $newEnd = (int)$a['nbids'] === 0 ? $now + max(60, (int)$a['end_at'] - (int)$a['start_at']) : (int)$a['end_at'] + AUC_EXT;
        $db->prepare('UPDATE bt_auc SET lead_uid = ?, lead_srv = ?, lead_name = ?, lead_sum = ?, nbids = nbids + 1, end_at = ? WHERE id = ?')
           ->execute([$uid, $srv, $name, $total, $newEnd, $aid]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('bt auc bid: ' . $e->getMessage());
        auc_out(['ok' => 0, 'e' => 'err'], 500);
    }
    auc_out(['ok' => 1, 'sum' => $total, 'balance' => round($bal - $need, 2)]);
}

if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') === 'setup') { auc_setup(); echo "OK: bt_auc, bt_auc_bid, bt_auc_remind, bt_auc_ban tayyor\n"; }
    if (($argv[1] ?? '') === 'slots') { echo json_encode(auc_slots(true), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n"; }
    return;
}
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'auc.php') return;   /* auc_admin.php ichidan ulanganda */
try { auc_finalize(); } catch (Throwable $e) { error_log('bt auc fin: ' . $e->getMessage()); auc_out(['ok' => 0, 'list' => []]); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bid') auc_bid();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remind') auc_remind();
if (isset($_GET['my'])) auc_my();
if (isset($_GET['hist'])) auc_hist();
if (isset($_GET['srv'])) auc_srvwins();
auc_state();
