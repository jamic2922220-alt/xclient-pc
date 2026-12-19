#!/usr/bin/env python3
"""Saytdagi xc_api.php ga lag aniqlagichni qo'shadi (launcher 1.0.230+, menyu 10216000+):
  - vcmd ro'yxatiga 'nsrv' (menyu launcherga serverni aytadi) va uning manzil tekshiruvi
  - nmon (launcher natijani yozadi) va nmget (menyu o'qiydi) so'rovlari
  - prob ro'yxatiga 'netmon'
Ishlatish (serverda):  python3 patch_xc_api_nmon.py /yo'l/xc_api.php
Zaxira: xc_api.php.bak_nmon. Qayta ishga tushirilsa - qo'shilganlarni o'tkazib yuboradi. php -l xato bersa - zaxiradan qaytaradi."""
import shutil, subprocess, sys

BLOCK = '/* Lag aniqlagich (launcher 1.0.230+): o\'yin paytida launcher router, internet va serverga pingni o\'lchaydi, qisqa natijani shu yerga\n * yuboradi (holat o\'zgarsa yoki 30 s da bir). Menyu ESC bosilganda nmget bilan o\'qib "lag qayerda" ni ko\'rsatadi */\nif ($a === \'nmon\') {\n    header(\'Content-Type: text/plain\'); header(\'Cache-Control: no-store\');\n    $d = strtolower(p(\'d\')); $s = p(\'s\');\n    if (!preg_match(\'/^[a-z0-9]{8,40}$/\', $d) || !is_file(XC_DIR . \'/dev/\' . $d . \'.php\') || !preg_match(\'/^[a-z0-9=;,._\\-]{1,400}$/i\', $s) || rl_count(\'nmon\' . $d, 3600) >= 200) exit;\n    rl_add(\'nmon\' . $d, 3600);\n    if (!is_dir(XC_DIR . \'/nm\')) @mkdir(XC_DIR . \'/nm\', 0755, true);\n    wr(\'nm/\' . $d, array(\'t\' => time(), \'s\' => $s));\n    echo \'ok\'; exit;\n}\nif ($a === \'nmget\') {\n    header(\'Content-Type: application/json; charset=utf-8\'); header(\'Cache-Control: no-store\');\n    $d = strtolower(p(\'d\'));\n    if (!preg_match(\'/^[a-z0-9]{8,40}$/\', $d) || !is_file(XC_DIR . \'/dev/\' . $d . \'.php\')) out(array(\'ok\' => false));\n    if (!dev_ok($d, rd(\'dev/\' . $d, array()))) out(array(\'ok\' => false));\n    $x = rd(\'nm/\' . $d, array());\n    out(array(\'ok\' => true, \'age\' => isset($x[\'t\']) ? time() - (int)$x[\'t\'] : -1, \'s\' => isset($x[\'s\']) ? $x[\'s\'] : \'\'));\n}\n'
NSRV = "    if ($c === 'nsrv') $n = preg_match('/^[a-z0-9.\\-]{1,64}:\\d{1,5}$/i', p('n')) ? strtolower(p('n')) : '';   // o'yinchi ulangan server (launcher lagni o'lchaydi); '' - chiqdi\n"

def main():
    f = sys.argv[1]
    s = open(f, encoding='utf-8').read()
    orig = s
    done = []
    def rep(name, old, new, marker):
        nonlocal s
        if marker in s:
            done.append(name + ': allaqachon bor'); return
        if s.count(old) != 1:
            sys.exit('XATO: %s uchun joy topilmadi (%d marta) - hech narsa o\'zgartirilmadi' % (name, s.count(old)))
        s = s.replace(old, new); done.append(name + ': qo\'shildi')
    rep('vcmd nsrv', "'dbar', 'relay', 'classic'), true)", "'dbar', 'relay', 'classic', 'nsrv'), true)", "'classic', 'nsrv'), true)")
    a = "    $c = p('c'); $n = in_array($c, array('sopen', 'sdel'), true) ? shot_name(p('n')) : vid_name(p('n'));\n"
    rep('nsrv manzil', a, a + NSRV, "if ($c === 'nsrv')")
    b = "/* Yiqilish dampi (launcher 1.0.139+)"
    rep('nmon/nmget', b, BLOCK + b, "if ($a === 'nmon')")
    rep('prob netmon', "'classic', 'classic_back', 'pman_fix'", "'classic', 'classic_back', 'pman_fix', 'netmon'", "'pman_fix', 'netmon'")
    if s == orig:
        print('\n'.join(done)); print('O\'ZGARISH YO\'Q'); return
    shutil.copy2(f, f + '.bak_nmon')
    open(f, 'w', encoding='utf-8').write(s)
    r = subprocess.run(['php', '-l', f], capture_output=True, text=True)
    if r.returncode != 0:
        shutil.copy2(f + '.bak_nmon', f)
        sys.exit('XATO: php -l: ' + r.stdout + r.stderr + '\nzaxiradan qaytarildi')
    print('\n'.join(done)); print(r.stdout.strip()); print('TAYYOR')

main()
