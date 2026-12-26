<?php
/* =====================================================================
 *  X CLIENT — admin panel (mmb.boost-top.com/admin.php)
 *  NextClient (o'yin menyusini ochganlar) va X CLIENT (XClient.exe orqali kirganlar) alohida hisoblanadi.
 *  Bo'limlar: Infopanel, O'yinchilar, O'rnatishlar, Akkauntlar, E'lonlar, Xatolar, Yangilanishlar, Paketlar, Telegram, API, Sozlamalar.
 *  Birinchi kirishda parol o'rnatiladi: kod xc_data/ADMIN_KOD.php faylida (FastPanel'da oching).
 *  PHP 5.6+ / 7 / 8. Ma'lumotlar: xc_data/*.php (brauzerdan o'qib bo'lmaydi).
 * ===================================================================== */
@date_default_timezone_set('Asia/Tashkent');
define('XC_DIR', __DIR__ . '/xc_data');
define('XC_GUARD', "<?php exit; ?>\n");
define('PACKS_DIR', __DIR__ . '/packs');
define('NDIRECT', 'http://nextcs.boost-top.com/admin');
if (!defined('ND_API')) define('ND_API', 'https://nextcs.boost-top.com/api/v1/');
define('PER_PAGE', 25);
require_once __DIR__ . '/xclient/release_lib.php';

function rd($name, $def) {
    $f = XC_DIR . '/' . $name . '.php';
    if (!is_file($f)) return $def;
    $j = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true);
    return is_array($j) ? $j : $def;
}
function wr($name, $data) {                            // vaqtinchalik fayl + nomini almashtirish: o'qiyotgan so'rov yarim yozilgan faylni ko'rmasin
    @mkdir(dirname(XC_DIR . '/' . $name), 0755, true);
    $f = XC_DIR . '/' . $name . '.php'; $tmp = $f . '.' . mt_rand() . '.tmp';
    $j = json_encode($data); if ($j === false) return;   // noto'g'ri UTF-8 - eski faylni bo'sh bilan almashtirmaymiz
    if (@file_put_contents($tmp, XC_GUARD . $j, LOCK_EX) !== false) @rename($tmp, $f);
}
/* Antivirus/sandbox tekshiruv mashinasi: haqiqiy videokartasiz (Basic Display) va kichik RAM yoki chet eldan, yoki Windows Server/LTSB obrazi.
 * Ular launcherni 1-2 marta ochib ketadi - statistikada "bir marta ochib ketgan o'yinchi" bo'lib ko'rinmasin */
function dev_sandbox($o) {
    $g = isset($o['hw']['gpu']) ? strtolower($o['hw']['gpu']) : ''; $ram = isset($o['hw']['ram']) ? (int)$o['hw']['ram'] : 0;
    $cc = isset($o['cc']) ? $o['cc'] : ''; $os = isset($o['os']) ? $o['os'] : '';
    if (strpos($os, 'LTSB') !== false) return true;
    if (strpos($g, 'basic display') === false && strpos($g, 'basic render') === false) return false;
    return ($ram > 0 && $ram <= 2100) || ($cc !== '' && !in_array($cc, array('uz', 'kz', 'tj', 'kg', 'tm', 'af'), true));
}
/* Voronka: oxirgi $days kunda birinchi marta ochgan kompyuterlar (kun bo'yicha) - qaysi bosqichgacha yetdi */
function funnel_cohorts($days) {
    @date_default_timezone_set('Asia/Tashkent'); $c = array();
    for ($i = 0; $i < $days; $i++) $c[date('Y-m-d', strtotime("-$i day"))] = array('n' => 0, 'inst' => 0, 'game' => 0, 'p10' => 0, 'ret' => 0, 'sb' => 0, 'old' => 0);
    foreach ((array)glob(XC_DIR . '/dev/*.php') as $f) { $o = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true);
        if (!$o || empty($o['first'])) continue; $k = date('Y-m-d', (int)$o['first']); if (!isset($c[$k])) continue;
        if (dev_sandbox($o)) { $c[$k]['sb']++; continue; }            // sandbox - hisobga kirmaydi (alohida soni)
        if (!empty($o['ver']) && preg_match('/^1\.0\.(\d+)$/', $o['ver'], $vm) && (int)$vm[1] < 135 && empty($o['fn'])) $c[$k]['old']++;   // bosqichlarni sanamaydigan eski launcher
        $c[$k]['n']++; foreach (array('inst', 'game', 'p10') as $st) if (!empty($o['fn'][$st])) $c[$k][$st]++;
        if (!empty($o['seen']) && date('Y-m-d', (int)$o['seen']) !== $k) $c[$k]['ret']++; }
    return $c;
}
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function g($k, $d = '') { return isset($_GET[$k]) ? (string)$_GET[$k] : $d; }
function pp($k, $d = '') { return isset($_POST[$k]) ? (is_array($_POST[$k]) ? $_POST[$k] : trim((string)$_POST[$k])) : $d; }
function rnd($n) { return bin2hex(function_exists('random_bytes') ? random_bytes($n) : openssl_random_pseudo_bytes($n)); }
function dt($t) { return $t ? date('d.m.Y H:i', $t) : '—'; }
function ago($t) {
    if (!$t) return '—';
    $d = time() - $t;
    if ($d < 120) return 'hozir';
    if ($d < 3600) return floor($d / 60) . ' daq oldin';
    if ($d < 86400) return floor($d / 3600) . ' soat oldin';
    if ($d < 7 * 86400) return floor($d / 86400) . ' kun oldin';
    return date('d.m.Y', $t);
}
function flag($cc) { return preg_match('/^[a-z]{2}$/', (string)$cc) ? '<img class="flg" src="geo.php?flag=' . $cc . '" alt="" title="' . strtoupper($cc) . '">' : ''; }
function size_h($b) { return $b > 1048576 ? round($b / 1048576, 1) . ' MB' : ($b > 1024 ? round($b / 1024) . ' KB' : $b . ' B'); }
function day($date) { return rd('daily/' . $date, array('d' => array(), 'n' => array(), 'm' => array(), 'mn' => array())); }
function cnt($a) { return is_array($a) ? count($a) : 0; }
function hw_class($o) {
    if (empty($o['hw'])) return "noma'lum";
    $hw = $o['hw']; $weak = preg_match('/intel.*(hd|gma|uhd)|sis |via /i', $hw['gpu']);
    if ($hw['ram'] < 3500 || $hw['cpu'] <= 2 || ($weak && $hw['ram'] < 6000)) return 'kuchsiz';
    if ($hw['ram'] >= 8000 && $hw['cpu'] >= 4 && !$weak) return 'kuchli';
    return "o'rtacha";
}
function all_of($dir) {
    $out = array();
    foreach ((array)glob(XC_DIR . '/' . $dir . '/*.php') as $f) { $id = basename($f, '.php'); $o = rd($dir . '/' . $id, null); if ($o) { if (!isset($o['id'])) $o['id'] = $id; $out[] = $o; } }
    return $out;
}
$CFG = rd('config', array());
function cfg_save() { global $CFG; wr('config', $CFG); }
/* nDirect API - NextClient'ning rasmiy statistikasi (HWID bo'yicha). Kalit: Sozlamalar → nDirect API.
 * Limit 30 so'rov/daqiqa, shuning uchun javob xc_data/ndcache da keshlanadi. Xato bo'lsa eski kesh (yoki null) qaytadi */
$ND_ERR = '';
function nd_api($path, $q, $ttl) {
    global $CFG, $ND_ERR;
    if (empty($CFG['nd_key'])) return null;
    $ck = 'ndcache/' . md5($path . json_encode($q));
    $c = rd($ck, null);
    if ($c && time() - $c['t'] < $ttl) return $c['d'];
    $ctx = stream_context_create(array('http' => array('method' => 'GET', 'timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0,
        'header' => "X-API-Key: " . $CFG['nd_key'] . "\r\nAccept: application/json\r\n")));
    $raw = @file_get_contents(nd_base() . 'api/v1/' . $path . '?' . http_build_query($q), false, $ctx);
    $code = isset($http_response_header[0]) && preg_match('/\s(\d{3})/', $http_response_header[0], $m) ? (int)$m[1] : 0;
    $d = json_decode((string)$raw, true);
    if ($code !== 200 || !is_array($d)) { $ND_ERR = $code ? 'HTTP ' . $code . ($code === 401 || $code === 403 ? ' (kalit noto\'g\'ri)' : ($code === 429 ? ' (limit)' : '')) : 'ulanib bo\'lmadi'; return $c ? $c['d'] : null; }
    wr($ck, array('t' => time(), 'd' => $d));
    return $d;
}
/* nDirect manzili: Sozlamalarda yoziladi (masalan ndirect.cssborka.com), bo'lmasa eski standart */
function nd_base() {
    global $CFG;
    $h = isset($CFG['nd_url']) ? $CFG['nd_url'] : '';
    if ($h === '') return preg_replace('#api/v1/$#', '', ND_API);
    return 'https://' . $h . '/';
}
function nd_days($path, $from) {                       // {Y-m-d: count}
    $d = nd_api($path, array('from' => $from, 'to' => date('Y-m-d'), 'tz' => 'Asia/Tashkent'), 600);
    if (!is_array($d)) return null;
    $m = array(); foreach ($d as $r) if (is_array($r) && isset($r['date'])) $m[$r['date']] = (int)$r['count'];
    return $m;
}

/* ---------- API (kalit bilan, sessiyasiz): admin.php?api=stats&key=... ---------- */
if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $ok = false;
    foreach ((array)(isset($CFG['api']) ? $CFG['api'] : array()) as $k) if (hash_equals($k['k'], g('key'))) $ok = true;
    if (!$ok) { http_response_code(403); echo json_encode(array('ok' => false, 'err' => 'key')); exit; }
    $days = max(1, min(90, (int)g('days', 7))); $ser = array();
    for ($i = $days - 1; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $x = day($d); $ser[] = array('date' => $d, 'xclient' => cnt($x['d']), 'xclient_new' => cnt($x['n']), 'nextclient' => cnt($x['m']), 'nextclient_new' => cnt($x['mn'])); }
    echo json_encode(array('ok' => true, 'installs' => count(glob(XC_DIR . '/dev/*.php')), 'nextclient_devices' => count((array)glob(XC_DIR . '/nc/*.php')), 'accounts' => count((array)glob(XC_DIR . '/users/*.php')), 'days' => $ser));
    exit;
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
/* parol va sessiya ochiq internetda ochiq matnda ketmasin: admin panel faqat https orqali (?nohttps=1 - favqulodda) */
if (!$https && !isset($_GET['nohttps']) && !empty($_SERVER['HTTP_HOST']) && !preg_match('/^(localhost|127\.)/', $_SERVER['HTTP_HOST'])) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 302); exit;
}
if (PHP_VERSION_ID >= 70300) session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'));
else session_set_cookie_params(0, '/; samesite=Lax', '', $https, true);
session_start();
/* xc_data brauzerdan ko'rinmasin: .htaccess va har papkada bo'sh index.html */
if (!is_file(XC_DIR . '/.htaccess')) @file_put_contents(XC_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
foreach (array_merge(array(XC_DIR), (array)glob(XC_DIR . '/*', GLOB_ONLYDIR)) as $dd) if (!is_file($dd . '/index.html')) @file_put_contents($dd . '/index.html', '');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
@mkdir(XC_DIR, 0755, true);
function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = rnd(16); return $_SESSION['csrf']; }
function csrf_in() { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_ok() { return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']); }
function flash($m) { $_SESSION['flash'] = $m; }
function go($q) { header('Location: admin.php' . $q); exit; }
$adm = rd('admin', null);
$msg = '';

/* ---------- birinchi sozlash ---------- */
if (!$adm) {
    $kf = XC_DIR . '/ADMIN_KOD.php';
    if (!is_file($kf)) @file_put_contents($kf, XC_GUARD . "Admin panel kodi: " . str_pad((string)(function_exists('random_int') ? random_int(0, 99999999) : mt_rand(0, 99999999)), 8, '0', STR_PAD_LEFT) . "\n");
    preg_match('/(\d{8})/', (string)@file_get_contents($kf), $km);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // kodni terib topib bo'lmasin: IP bo'yicha 10 daqiqada 5 urinish (kirish formasi kabi)
        $lkk = 'admin_lock_' . substr(sha1(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''), 0, 16);
        $lk = rd($lkk, array('n' => 0, 't' => 0));
        if ($lk['n'] >= 5 && time() - $lk['t'] < 600) { $msg = 'Ko\'p urinish. 10 daqiqadan keyin qayta urinib ko\'ring'; usleep(700000); }
        elseif (!$km || !hash_equals($km[1], pp('code'))) { wr($lkk, array('n' => ($lk['n'] >= 5 ? 0 : $lk['n']) + 1, 't' => time())); $msg = 'Kod noto\'g\'ri'; usleep(700000); }
        elseif (strlen(pp('pass')) < 8) $msg = 'Parol kamida 8 belgi bo\'lsin';
        else { wr('admin', array('pass' => password_hash(pp('pass'), PASSWORD_DEFAULT))); @unlink($kf); session_regenerate_id(true); $_SESSION['adm'] = 1; go(''); }
    }
    head('Sozlash');
    echo '<div class="login"><h1><span>X</span> CLIENT</h1><p class="mut">Birinchi kirish. FastPanel\'da <b>mmb/xc_data/ADMIN_KOD.php</b> faylini oching, undagi 8 xonali kodni yozing va panel parolini o\'ylab toping.</p>'
        . ($msg ? '<div class="err">' . h($msg) . '</div>' : '')
        . '<form method="post"><input name="code" placeholder="8 xonali kod" autocomplete="off"><input name="pass" type="password" placeholder="Yangi parol (8+ belgi)"><button class="btn red">Saqlash va kirish</button></form></div>';
    foot(); exit;
}
/* ---------- kirish ---------- */
if (g('logout')) { $_SESSION = array(); session_destroy(); go(''); }
if (empty($_SESSION['adm'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pass'])) {   // sessiya tugagan eski oynadan yuborilgan forma - urinish emas
        // urinishlar IP bo'yicha sanaladi (begona odam adminni bloklay olmaydi), sanash qulf ostida (parallel so'rovlar chetlab o'tolmaydi)
        $lkk = 'admin_lock_' . substr(sha1(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''), 0, 16);
        $fh = fopen(XC_DIR . '/.alock', 'c'); if ($fh) flock($fh, LOCK_EX);
        $lk = rd($lkk, array('n' => 0, 't' => 0)); $ok = false;
        if ($lk['n'] >= 5 && time() - $lk['t'] < 600) $msg = 'Ko\'p urinish. 10 daqiqadan keyin qayta urinib ko\'ring';
        elseif (password_verify(pp('pass'), $adm['pass'])) { wr($lkk, array('n' => 0, 't' => 0)); $ok = true; }
        else { wr($lkk, array('n' => ($lk['n'] >= 5 ? 0 : $lk['n']) + 1, 't' => time())); $msg = 'Parol noto\'g\'ri'; }
        if ($fh) { flock($fh, LOCK_UN); fclose($fh); }
        if ($ok) { session_regenerate_id(true); $_SESSION['adm'] = 1; go(''); }
        usleep(700000);
    }
    head('Kirish');
    echo '<div class="login"><h1><span>X</span> CLIENT</h1><p class="mut">Admin panel</p>' . ($msg ? '<div class="err">' . h($msg) . '</div>' : '')
        . '<form method="post"><input name="pass" type="password" placeholder="Parol" autofocus><button class="btn red">Kirish</button></form></div>';
    foot(); exit;
}

/* ---------- amallar (POST) ---------- */
$P = g('p', 'dash');
if ($P === 'crash' && isset($_GET['dmp'])) {             // yiqilish dampini yuklab olish (o'yin ishlab chiqaruvchisiga yuborish uchun)
    $id = (string)$_GET['dmp']; $f = XC_DIR . '/dumps/' . $id . '.dmp';
    if (preg_match('/^[a-z0-9]{8,40}_\d{9,11}$/', $id) && is_file($f)) { while (ob_get_level()) ob_end_clean(); header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $id . '.dmp"'); header('Content-Length: ' . filesize($f)); readfile($f); exit; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) go('?p=' . urlencode($P));
    $act = pp('act');
    $safeId = function ($s) { return preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$s); };
    if ($act === 'dev_del') {
        foreach ((array)pp('ids', array()) as $id) { $id = $safeId($id); if ($id !== '') @unlink(XC_DIR . '/dev/' . $id . '.php'); }
        flash("O'chirildi"); go('?p=installs');
    }
    if ($act === 'player_del') {
        $src = pp('src') === 'nc' ? 'nc' : 'dev'; @unlink(XC_DIR . '/' . $src . '/' . $safeId(pp('id')) . '.php');
        flash("O'yinchi o'chirildi"); go('?p=players&src=' . ($src === 'nc' ? 'nc' : 'xc'));
    }
    if ($act === 'acc_vip' || $act === 'acc_pass' || $act === 'acc_del') {
        $l = strtolower($safeId(pp('login'))); $u = rd('users/' . $l, null);
        if ($u && $act === 'acc_vip') { $u['vip'] = empty($u['vip']); wr('users/' . $l, $u); flash($l . ': VIP ' . ($u['vip'] ? 'berildi' : 'olindi')); }
        if ($u && $act === 'acc_pass') { $np = substr(rnd(6), 0, 10); $u['pass'] = password_hash($np, PASSWORD_DEFAULT); $u['pwchanged'] = time(); wr('users/' . $l, $u); flash($l . ' uchun yangi parol: ' . $np . '  (o\'yinchiga yuboring)'); }
        if ($u && $act === 'acc_del') { @unlink(XC_DIR . '/users/' . $l . '.php'); flash($l . " o'chirildi"); }
        go('?p=accounts&q=' . urlencode(g('q')));
    }
    if ($act === 'ios_key') {                                // iPhone imzosi: maxfiy kalit faqat shu serverda (xc_data/ios/key.php) yaratiladi
        if (!function_exists('openssl_pkey_new')) { flash('PHP da openssl yo\'q'); go('?p=ios'); }
        $old = rd('ios/key', array());
        if (!empty($old['pem']) && pp('sure') !== '1') { flash('Kalit allaqachon bor'); go('?p=ios'); }
        $pk = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
        $csr = $pk ? openssl_csr_new(array('commonName' => 'X CLIENT', 'emailAddress' => 'ios@boost-top.com', 'countryName' => 'UZ'), $pk, array('digest_alg' => 'sha256')) : false;
        if (!$pk || !$csr || !openssl_pkey_export($pk, $pem) || !openssl_csr_export($csr, $cs)) { flash('Kalit yaratib bo\'lmadi: ' . openssl_error_string()); go('?p=ios'); }
        wr('ios/key', array('pem' => $pem, 'csr' => $cs, 't' => time())); @unlink(XC_DIR . '/ios/cert.php');
        flash('Kalit yaratildi. Endi CSR faylni yuklab oling va Apple ga yuklang.'); go('?p=ios');
    }
    if ($act === 'ios_cer' || $act === 'ios_prov') {         // Apple dan olingan .cer / .mobileprovision (maxfiy emas, lekin UDID lar bor - xc_data da)
        $f = isset($_FILES['f']['tmp_name']) && is_uploaded_file($_FILES['f']['tmp_name']) ? (string)file_get_contents($_FILES['f']['tmp_name'], false, null, 0, 2000000) : '';
        if ($f === '') { flash('Fayl tanlanmadi'); go('?p=ios'); }
        if ($act === 'ios_cer') {
            $pem = strpos($f, '-----BEGIN CERTIFICATE-----') !== false ? $f : "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($f), 64, "\n") . "-----END CERTIFICATE-----\n";
            $x = @openssl_x509_read($pem); $k = rd('ios/key', array());
            if (!$x) { flash('Bu Apple sertifikati (.cer) emas'); go('?p=ios'); }
            if (empty($k['pem']) || !openssl_x509_check_private_key($x, $k['pem'])) { flash('Sertifikat shu serverdagi kalitga mos emas - Apple ga aynan shu sahifadagi CSR ni yuklang'); go('?p=ios'); }
            $i = openssl_x509_parse($x);
            wr('ios/cert', array('pem' => $pem, 'cn' => isset($i['subject']['CN']) ? $i['subject']['CN'] : '', 'to' => isset($i['validTo_time_t']) ? $i['validTo_time_t'] : 0, 't' => time()));
            flash('Sertifikat saqlandi'); go('?p=ios');
        }
        $a = strpos($f, '<?xml'); $b = strpos($f, '</plist>');
        if ($a === false || $b === false) { flash('Bu .mobileprovision fayl emas'); go('?p=ios'); }
        $xml = substr($f, $a, $b - $a + 8);
        preg_match('#<key>Name</key>\s*<string>([^<]*)</string>#', $xml, $nm); preg_match('#<key>ExpirationDate</key>\s*<date>([^<]*)</date>#', $xml, $ex);
        preg_match('#<key>application-identifier</key>\s*<string>([^<]*)</string>#', $xml, $ap);
        $ud = array(); if (preg_match('#<key>ProvisionedDevices</key>\s*<array>(.*?)</array>#s', $xml, $pd)) { preg_match_all('#<string>([^<]+)</string>#', $pd[1], $mm); $ud = array_map('strtoupper', $mm[1]); }
        if (!$ud) { flash('Profilda iPhone lar yo\'q - Apple da «Ad Hoc» profil yarating va iPhone larni belgilang'); go('?p=ios'); }
        wr('ios/prov', array('b64' => base64_encode($f), 'name' => isset($nm[1]) ? $nm[1] : '', 'exp' => isset($ex[1]) ? strtotime($ex[1]) : 0, 'app' => isset($ap[1]) ? $ap[1] : '', 'n' => count($ud), 't' => time()));
        $db = rd('ios/devices', array()); foreach ($db as $u => $o) $db[$u]['ok'] = in_array($u, $ud, true) ? 1 : 0; wr('ios/devices', $db);
        flash('Profil saqlandi: ' . count($ud) . ' ta iPhone. Endi serverda imzolash buyrug\'ini ishga tushiring.'); go('?p=ios');
    }
    if ($act === 'ios_ok' || $act === 'ios_del') {           // iPhone: Apple ga qo'shildi / o'chirish
        $db = rd('ios/devices', array()); $u = strtoupper(pp('u'));
        if ($act === 'ios_del') unset($db[$u]); elseif ($u === 'ALL') { foreach ($db as $k => $o) $db[$k]['ok'] = 1; } elseif (isset($db[$u])) $db[$u]['ok'] = empty($db[$u]['ok']) ? 1 : 0;
        wr('ios/devices', $db); flash('Saqlandi'); go('?p=ios');
    }
    if ($act === 'repkey_new') { $k = rnd(20); wr('repkey', array('h' => hash('sha256', $k), 't' => time())); flash('Yangi o\'qish kaliti (faqat hozir ko\'rinadi, nusxa oling): ' . $k); go('?p=prob'); }
    if ($act === 'repkey_del') { @unlink(XC_DIR . '/repkey.php'); flash('O\'qish kaliti o\'chirildi'); go('?p=prob'); }
    if ($act === 'ann_add' && pp('text') !== '') {
        $a = rd('announce', array());
        array_unshift($a, array('id' => substr(rnd(4), 0, 8), 'text' => mb_substr(pp('text'), 0, 400, 'UTF-8'), 'type' => in_array(pp('type'), array('info', 'warn', 'promo')) ? pp('type') : 'info',
            't' => time(), 'until' => (int)pp('days') > 0 ? time() + 86400 * (int)pp('days') : 0,
            'ip' => preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', trim(pp('ip'))) ? trim(pp('ip')) : ''));
        wr('announce', array_slice($a, 0, 30)); flash("E'lon qo'shildi - o'yinchilar menyusida 5 daqiqa ichida chiqadi"); go('?p=ann');
    }
    if ($act === 'ann_del') { $a = array(); foreach (rd('announce', array()) as $x) if ($x['id'] !== pp('id')) $a[] = $x; wr('announce', $a); flash("E'lon o'chirildi"); go('?p=ann'); }
    if ($act === 'rep_del') { @unlink(XC_DIR . '/reports/' . basename($safeId(pp('id'))) . '.php'); flash("O'chirildi"); go('?p=reports'); }
    if ($act === 'pack_new') {
        $id = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', pp('id')));
        if ($id === '') { flash('Paket nomi: lotin harflar, raqam, _ yoki -'); go('?p=packs'); }
        @mkdir(PACKS_DIR . '/' . $id . '/files', 0755, true);
        @file_put_contents(PACKS_DIR . '/' . $id . '/pack.json', json_encode(array('name' => pp('name') !== '' ? pp('name') : $id, 'desc' => pp('desc'), 'type' => pp('type'))));
        flash("Paket yaratildi: " . $id); go('?p=packs&id=' . $id);
    }
    if ($act === 'pack_up') {
        $id = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', pp('id')));
        $rel = trim(str_replace('\\', '/', pp('path')), '/');
        if ($rel === '' && isset($_FILES['f']['name'])) $rel = 'cstrike/' . basename($_FILES['f']['name']);
        if ($id === '' || !is_dir(PACKS_DIR . '/' . $id) || strpos($rel, '..') !== false || !preg_match('#^[A-Za-z0-9_\-./ ]+$#', $rel) || empty($_FILES['f']['tmp_name']) || !is_uploaded_file($_FILES['f']['tmp_name'])) { flash('Fayl yuklanmadi (yo\'l yoki fayl noto\'g\'ri)'); go('?p=packs&id=' . $id); }
        // faqat o'yin fayllari (ruxsat etilganlar ro'yxati): .php, .html, .svg va boshqalar saytda kod sifatida ishlashi mumkin
        if (!preg_match('/\.(wav|mp3|mdl|spr|bmp|tga|wad|cfg|txt|res|dll|exe|bsp|nav|ini|lst|gam|jpg|jpeg|png|ttf|otf|vtf|fgd|scr|vgui|json|dat|zip)$/i', $rel) || preg_match('/\.(php\d?|phtml|phar|html?|svg|shtml|cgi|pl|sh)\./i', $rel) || basename($rel)[0] === '.') { flash('Bu turdagi faylni yuklab bo\'lmaydi (faqat o\'yin fayllari: wav, mdl, spr, cfg, txt, wad, bsp ...)'); go('?p=packs&id=' . $id); }
        $dst = PACKS_DIR . '/' . $id . '/files/' . $rel;
        @mkdir(dirname($dst), 0755, true);
        move_uploaded_file($_FILES['f']['tmp_name'], $dst);
        flash('Yuklandi: ' . $rel); go('?p=packs&id=' . $id);
    }
    if ($act === 'pack_rm') {
        $id = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', pp('id'))); $rel = pp('path');
        if ($id !== '' && $rel !== '' && strpos($rel, '..') === false) @unlink(PACKS_DIR . '/' . $id . '/files/' . $rel);
        go('?p=packs&id=' . $id);
    }
    if ($act === 'pack_del') {
        $id = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', pp('id')));
        if ($id !== '' && is_dir(PACKS_DIR . '/' . $id)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PACKS_DIR . '/' . $id, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); } @rmdir(PACKS_DIR . '/' . $id); }
        flash("Paket o'chirildi"); go('?p=packs');
    }
    if ($act === 'rel_save') {
        $ch = pp('ch') === 'beta' ? 'beta' : 'stable'; $cfg = rel_rd('release', array()); $r = isset($cfg[$ch]) ? $cfg[$ch] : array();
        $r['mode'] = in_array(pp('mode'), array('auto', 'manual', 'pause')) ? pp('mode') : 'auto';
        $r['min'] = max(0, (int)pp('min')); $r['msg'] = mb_substr(str_replace(array("\r", "\n"), ' ', pp('msg')), 0, 200, 'UTF-8');
        if ($r['mode'] === 'manual' && empty($r['base'])) { $l = rel_latest($ch); if ($l) { $r['build'] = $l['build']; $r['version'] = $l['version']; $r['base'] = $l['base']; } }
        $cfg[$ch] = $r; rel_wr('release', $cfg); flash($ch . ': saqlandi ✓'); go('?p=upd');
    }
    if ($act === 'rel_pin') {
        $ch = pp('ch') === 'beta' ? 'beta' : 'stable'; $h = rel_rd('rel_hist', array()); $b = (int)pp('build');
        if (isset($h[$b])) { $cfg = rel_rd('release', array()); $r = isset($cfg[$ch]) ? $cfg[$ch] : array();
            $r['mode'] = 'manual'; $r['build'] = $b; $r['version'] = $h[$b]['version']; $r['base'] = $h[$b]['base']; $cfg[$ch] = $r; rel_wr('release', $cfg);
            flash($ch . ': hamma o\'yinchilarga build ' . $b . ' beriladi ✓'); }
        go('?p=upd');
    }
    /* Fikrlar: shikoyat/taklifga javob - akkaunti bor o'yinchi menyuni ochganda ko'radi (admin xabari oynasi) */
    if ($act === 'fb_reply' && pp('text') !== '') {
        $fid = preg_replace('/[^0-9\-]/', '', pp('id')); $fb = $fid !== '' ? rd('feedback/' . $fid, null) : null;
        if ($fb) {
            $ans = mb_substr(trim(pp('text')), 0, 800, 'UTF-8');
            $fb['reply'] = $ans; $fb['rt'] = time(); wr('feedback/' . $fid, $fb);
            $l = strtolower($safeId(isset($fb['who']) ? $fb['who'] : '')); $u = $l !== '' ? rd('users/' . $l, null) : null;
            if ($u) {
                if (empty($u['msgs'])) $u['msgs'] = array();
                $q = mb_substr($fb['text'], 0, 120, 'UTF-8') . (mb_strlen($fb['text'], 'UTF-8') > 120 ? '…' : '');
                $u['msgs'][] = array('t' => time(), 'text' => "Sizning xabaringiz: «" . $q . "»\n\nX CLIENT javobi: " . $ans);
                $u['msgs'] = array_slice($u['msgs'], -10); wr('users/' . $l, $u);
                flash('Javob yuborildi - ' . $l . ' menyuni ochganda ko\'radi');
            } else flash('Javob saqlandi, lekin bu o\'yinchi akkauntsiz yozgan - unga yetkazib bo\'lmaydi');
        }
        go('?p=fb');
    }
    if ($act === 'acc_msg' && pp('text') !== '') {
        $l = strtolower($safeId(pp('login'))); $u = rd('users/' . $l, null);
        if ($u) { if (empty($u['msgs'])) $u['msgs'] = array(); $u['msgs'][] = array('t' => time(), 'text' => mb_substr(pp('text'), 0, 500, 'UTF-8')); $u['msgs'] = array_slice($u['msgs'], -10); wr('users/' . $l, $u);
            flash($l . ' ga xabar yuborildi - menyuni ochganda (1 daqiqa ichida) ko\'radi'); }
        go(pp('back') === 'online' ? '?p=online' : '?p=accounts&q=' . urlencode(g('q')));
    }
    if ($act === 'gift') {                                // sovg'a: XP + xabar (bitta o'yinchiga yoki hammaga)
        $xp = max(0, min(100000, (int)pp('xp'))); $txt = mb_substr(trim(pp('text')), 0, 300, 'UTF-8'); $who = strtolower($safeId(pp('login'))); $n = 0;
        $msg = 'Sovg\'a: +' . $xp . ' XP' . ($txt !== '' ? ' - ' . $txt : '');
        $list = pp('all') === '1' ? array_map(function ($f) { return basename($f, '.php'); }, (array)glob(XC_DIR . '/users/*.php')) : array($who);
        foreach ($list as $l) { $u = rd('users/' . $l, null); if (!$u || $xp <= 0) continue;
            $u['xp'] = (int)$u['xp'] + $xp; if (empty($u['msgs'])) $u['msgs'] = array(); $u['msgs'][] = array('t' => time(), 'text' => $msg); $u['msgs'] = array_slice($u['msgs'], -10); wr('users/' . $l, $u); $n++; }
        flash($n . ' ta o\'yinchiga +' . $xp . ' XP sovg\'a yuborildi'); go(pp('all') === '1' ? '?p=ann' : '?p=accounts&q=' . urlencode(g('q')));
    }
    if ($act === 'music_save') { $CFG['music'] = mb_substr((string)pp('music'), 0, 3000, 'UTF-8'); cfg_save(); flash('Menyu musiqalari saqlandi'); go('?p=settings'); }
    /* ---- menyu versiyalari: rel/<versiya>/ papkalari ---- */
    $relv = preg_replace('/[^0-9]/', '', (string)pp('v')); $relDir = __DIR__ . '/rel/' . $relv;
    if ($act === 'rel_stable' && $relv !== '' && is_file($relDir . '/index.html')) {   // hammaga: asosiy sahifa shu versiyaga almashadi
        $html = file_get_contents($relDir . '/index.html');
        foreach (array('xc.html', 'index.html') as $f) @file_put_contents(__DIR__ . '/' . $f, $html, LOCK_EX);
        @file_put_contents(__DIR__ . '/ver.txt', $relv . "\n", LOCK_EX);
        if (!isset($CFG['menu_hist'])) $CFG['menu_hist'] = array(); $CFG['menu_hist'][] = array('v' => $relv, 't' => time()); $CFG['menu_hist'] = array_slice($CFG['menu_hist'], -20);
        if (!empty($CFG['menu_beta']) && $CFG['menu_beta'] === $relv) $CFG['menu_beta'] = '';
        cfg_save(); flash('v' . $relv . ' hamma o\'yinchilarga chiqarildi (menyuni qayta ochganda ko\'rishadi)'); go('?p=menuver');
    }
    if ($act === 'rel_beta' && $relv !== '' && is_file($relDir . '/index.html')) { $CFG['menu_beta'] = $relv; cfg_save(); flash('v' . $relv . ' faqat beta testerlarga berildi'); go('?p=menuver'); }
    if ($act === 'rel_beta_off') { $CFG['menu_beta'] = ''; cfg_save(); flash('Beta o\'chirildi - hamma barqaror versiyada'); go('?p=menuver'); }
    if ($act === 'rel_del' && $relv !== '' && is_dir($relDir) && trim((string)@file_get_contents(__DIR__ . '/ver.txt')) !== $relv && (empty($CFG['menu_beta']) || $CFG['menu_beta'] !== $relv)) {
        foreach ((array)glob($relDir . '/*') as $f) @unlink($f); @rmdir($relDir); flash('v' . $relv . ' o\'chirildi'); go('?p=menuver');
    }
    if ($act === 'beta_save') {
        $CFG['beta_ips'] = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string)pp('ips'))), function ($x) { return (bool)filter_var($x, FILTER_VALIDATE_IP); }));
        $CFG['beta_pcs'] = array_values(array_filter(array_map(function ($x) { return strtolower(trim($x)); }, preg_split('/[\s,]+/', (string)pp('pcs'))), function ($x) { return (bool)preg_match('/^[a-z0-9]{8,40}$/', $x); }));
        cfg_save(); flash('Beta testerlar saqlandi'); go('?p=menuver');
    }
    if ($act === 'beta_myip') { $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''; if (!isset($CFG['beta_ips'])) $CFG['beta_ips'] = array(); if ($ip && !in_array($ip, $CFG['beta_ips'])) $CFG['beta_ips'][] = $ip; cfg_save(); flash('IP qo\'shildi: ' . $ip); go('?p=menuver'); }
    if ($act === 'feat_save') { $CFG['feat'] = array(); foreach (array('duel', 'chest', 'ring', 'wall', 'suggest', 'daily', 'feedback', 'particles', 'anim', 'holiday', 'clicks', 'prefetch') as $k) $CFG['feat'][$k] = pp('f_' . $k) ? 1 : 0; cfg_save(); flash('Funksiyalar saqlandi - o\'yinchilar menyuni qayta ochganda kuchga kiradi'); go('?p=feat'); }
    if ($act === 'jserr_clear') { wr('jserr', array()); go('?p=reports'); }
    if ($act === 'wn_save') {
        $items = array(); foreach (preg_split('/\r?\n/', (string)pp('items')) as $x) { $x = trim($x); if ($x !== '') $items[] = mb_substr($x, 0, 300, 'UTF-8'); }
        wr('whatsnew', $items ? array('id' => substr(rnd(4), 0, 8), 'title' => mb_substr(pp('title'), 0, 80, 'UTF-8'), 'ver' => mb_substr(pp('ver'), 0, 40, 'UTF-8'), 'items' => array_slice($items, 0, 20), 't' => time()) : null);
        $bcn = 0;
        if ($items && pp('to_tg')) {                     // yangi versiya haqida bot xabari: akkaunt ulaganlar + xclient.uz obunachilari
            $txt = "\xF0\x9F\x86\x95 " . (trim(pp('title')) !== '' ? trim(pp('title')) : 'X CLIENT yangilandi!') . (trim(pp('ver')) !== '' ? ' (' . trim(pp('ver')) . ')' : '') . "\n\n";
            foreach (array_slice($items, 0, 20) as $x) $txt .= "• " . $x . "\n";
            $txt .= "\nX CLIENT o'zi yangilanadi - menyuni oching.\nYuklab olish: xclient.uz";
            $ids = tg_bc_ids(); wr('tgbcq', array('text' => mb_substr($txt, 0, 3500, 'UTF-8'), 'q' => $ids, 'ok' => 0, 't' => time())); $bcn = count($ids);
        }
        flash($items ? '"Nima yangi" saqlandi - har o\'yinchida bir marta chiqadi' . ($bcn ? '. Telegram: ' . $bcn . ' kishiga navbatga qo\'yildi' : '') : '"Nima yangi" o\'chirildi'); go('?p=upd');
    }
    if ($act === 'rel_check') { rel_latest('stable', true); rel_latest('beta', true); flash('GitHub tekshirildi'); go('?p=upd'); }
    if ($act === 'pack_all') {
        $id = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', pp('id'))); $f = PACKS_DIR . '/' . $id . '/pack.json';
        if ($id !== '' && is_dir(PACKS_DIR . '/' . $id)) {
            $m = json_decode((string)@file_get_contents($f), true); if (!is_array($m)) $m = array('name' => $id);
            if (pp('do') === 'on') { $m['all'] = true; if (empty($m['ver'])) $m['ver'] = 1; flash('Paket endi HAMMA o\'yinchilarga o\'rnatiladi (XCLauncher.exe ochilganda)'); }
            if (pp('do') === 'off') { $m['all'] = false; flash('Paket majburiy emas - o\'yinchilarda olib tashlanadi'); }
            if (pp('do') === 'bump') { $m['ver'] = (isset($m['ver']) ? (int)$m['ver'] : 1) + 1; flash('Versiya ' . $m['ver'] . ' - hammada qayta o\'rnatiladi'); }
            @file_put_contents($f, json_encode($m));
        }
        go('?p=packs&id=' . $id);
    }
    if ($act === 'fb_del') {                             // fikrni o'chirish (o'qib bo'lingach)
        foreach ((array)pp('ids', array()) as $id) { $id = preg_replace('/[^0-9\-]/', '', (string)$id); if ($id !== '') @unlink(XC_DIR . '/feedback/' . $id . '.php'); }
        go('?p=fb');
    }
    if ($act === 'clip_del') {                           // klipni o'chirish (nomaqbul video)
        $id = preg_replace('/[^a-f0-9]/', '', (string)pp('id'));
        if ($id !== '') { $l = array(); foreach (rd('clips', array()) as $c) if ($c['id'] !== $id) $l[] = $c; wr('clips', $l); @unlink(__DIR__ . '/clips/' . $id . '.mp4'); flash("Klip o'chirildi"); }
        go('?p=clips');
    }
    if ($act === 'tg_save') {
        if (pp('token') !== '' || pp('tg_del') === '1') $CFG['tg_token'] = preg_replace('/[^A-Za-z0-9:_\-]/', '', pp('token'));   // bo'sh qoldirilsa - eskisi qoladi
        $CFG['tg_chat'] = preg_replace('/[^0-9\-@A-Za-z_]/', '', pp('chat'));
        $CFG['tg_clips'] = preg_replace('/[^0-9\-@A-Za-z_]/', '', pp('clips'));
        $CFG['tg_ev'] = array(); foreach (array('install', 'account', 'report', 'daily', 'feedback', 'cheat') as $e) $CFG['tg_ev'][$e] = pp('ev_' . $e) ? 1 : 0;
        $CFG['tg_bot'] = pp('tg_bot') ? 1 : 0;
        if ($CFG['tg_bot'] && $CFG['tg_token']) { $me = json_decode((string)@file_get_contents('https://api.telegram.org/bot' . $CFG['tg_token'] . '/getMe', false, stream_context_create(array('http' => array('timeout' => 5)))), true);
            if (!empty($me['result']['username'])) $CFG['tg_botname'] = $me['result']['username'];
            wr('tgwh', array()); }                         // webhook keyingi API so'rovida yangi token bilan qayta o'rnatiladi (xc_api.php tg_wh_ensure)
        cfg_save(); flash('Telegram sozlamalari saqlandi'); go('?p=tg');
    }
    if ($act === 'tg_bc') {                               // bot orqali hammaga e'lon - navbatga qo'yiladi, xc_api.php 20 tadan yuboradi
        $txt = trim(mb_substr((string)pp('text'), 0, 2000, 'UTF-8'));
        if ($txt === '' || !pp('sure')) { flash('Matnni yozing va «Ha, yuborilsin» belgisini qo\'ying'); go('?p=tg'); }
        $ids = tg_bc_ids();
        wr('tgbcq', array('text' => $txt, 'q' => $ids, 'ok' => 0, 't' => time()));
        flash('E\'lon navbatga qo\'yildi: ' . count($ids) . ' kishi. Bir necha daqiqada hammaga yetib boradi');
        go('?p=tg');
    }
    if ($act === 'tg_test') {
        $ctx = stream_context_create(array('http' => array('method' => 'POST', 'timeout' => 5, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(array('chat_id' => isset($CFG['tg_chat']) ? $CFG['tg_chat'] : '', 'text' => "X CLIENT admin: sinov xabari ✓")))));
        $r = json_decode((string)@file_get_contents('https://api.telegram.org/bot' . (isset($CFG['tg_token']) ? $CFG['tg_token'] : '') . '/sendMessage', false, $ctx), true);
        flash(!empty($r['ok']) ? 'Sinov xabari yuborildi ✓' : 'Yuborilmadi: ' . (isset($r['description']) ? $r['description'] : 'token yoki chat id noto\'g\'ri')); go('?p=tg');
    }
    if ($act === 'api_new') { if (!isset($CFG['api'])) $CFG['api'] = array(); $CFG['api'][] = array('k' => rnd(20), 'name' => mb_substr(pp('name') !== '' ? pp('name') : 'Kalit', 0, 40, 'UTF-8'), 't' => time()); cfg_save(); flash('Yangi API kalit yaratildi'); go('?p=api'); }
    if ($act === 'api_del') { $n = array(); foreach ((array)$CFG['api'] as $k) if ($k['k'] !== pp('k')) $n[] = $k; $CFG['api'] = $n; cfg_save(); flash("Kalit o'chirildi"); go('?p=api'); }
    if ($act === 'nd_save') {
        $nu = strtolower(preg_replace('#^https?://#i', '', trim(pp('url')))); $nu = preg_replace('#/.*$#', '', $nu);
        $CFG['nd_url'] = preg_match('/^[a-z0-9.-]{3,80}$/', $nu) && !filter_var($nu, FILTER_VALIDATE_IP) && strpos($nu, '.') !== false && $nu !== 'localhost' ? $nu : '';
        if (pp('key') !== '' || pp('del') === '1') $CFG['nd_key'] = preg_replace('/[^A-Za-z0-9_\-\.|]/', '', pp('key'));
        cfg_save();
        foreach ((array)glob(XC_DIR . '/ndcache/*.php') as $f) @unlink($f);
        if (empty($CFG['nd_key'])) { flash(pp('del') === '1' ? "nDirect kaliti o'chirildi" : "Manzil saqlandi. Endi nDirect kalitini kiriting"); go('?p=settings'); }
        $t = nd_api('unique', array('tz' => 'Asia/Tashkent'), 0);
        flash(is_array($t) ? 'nDirect ulandi ✓ Infopanel endi NextClient raqamlarini nDirect dan oladi' : 'nDirect javob bermadi: ' . $ND_ERR);
        go('?p=settings');
    }
    if ($act === 'promo_add') {                          // X CLIENT reklama joyi: server TOP ro'yxatining eng tepasida (muddatli)
        $ip = trim(pp('ip')); $days = max(1, min(365, (int)pp('days')));
        if (!preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', $ip)) { flash("Manzil noto'g'ri: 1.2.3.4:27015"); go('?p=promo'); }
        $l = array(); foreach (rd('promo', array()) as $x) if ($x['ip'] !== $ip) $l[] = $x;
        $l[] = array('ip' => $ip, 'title' => mb_substr(pp('title'), 0, 60, 'UTF-8'), 'until' => time() + $days * 86400, 'note' => mb_substr(pp('note'), 0, 100, 'UTF-8'), 't' => time());
        wr('promo', $l); flash("Qo'shildi: $ip ($days kun)"); go('?p=promo');
    }
    if ($act === 'promo_del') { $l = array(); foreach (rd('promo', array()) as $x) if ($x['ip'] !== pp('ip')) $l[] = $x; wr('promo', $l); flash("O'chirildi"); go('?p=promo'); }
    if ($act === 'pass') {
        if (!password_verify(pp('old'), $adm['pass'])) flash('Eski parol noto\'g\'ri');
        elseif (strlen(pp('new')) < 8) flash('Yangi parol kamida 8 belgi');
        else { $adm['pass'] = password_hash(pp('new'), PASSWORD_DEFAULT); wr('admin', $adm); flash('Parol almashtirildi ✓'); }
        go('?p=settings');
    }
    if ($act === 'backup') {                            // xc_data zaxirasi: akkauntlar, XP, statistika, sozlamalar
        @set_time_limit(300);
        $shots = pp('shots') === '1';
        $tmp = tempnam(sys_get_temp_dir(), 'xcb');
        $files = array();
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(XC_DIR, FilesystemIterator::SKIP_DOTS)) as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(XC_DIR) + 1));
            if (!$shots && strpos($rel, 'shots/') === 0) continue;   // skrinshotlar katta - xohlasa qo'shiladi
            $files[$rel] = $f->getPathname();
        }
        if (class_exists('ZipArchive')) {
            $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
            foreach ($files as $rel => $path) $z->addFile($path, 'xc_data/' . $rel);
            $z->close(); $name = 'xclient-zaxira-' . date('Ymd-Hi') . '.zip';
        } else {
            @unlink($tmp); $tmp .= '.tar'; $t = new PharData($tmp);
            foreach ($files as $rel => $path) $t->addFile($path, 'xc_data/' . $rel);
            $name = 'xclient-zaxira-' . date('Ymd-Hi') . '.tar';
        }
        $CFG['backup_t'] = time(); cfg_save();
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $name . '"'); header('Content-Length: ' . filesize($tmp));
        readfile($tmp); @unlink($tmp); exit;
    }
    if ($act === 'clean_days') {
        $keep = max(30, (int)pp('keep')); $n = 0;
        foreach ((array)glob(XC_DIR . '/daily/*.php') as $f) if (basename($f, '.php') < date('Y-m-d', strtotime("-$keep day"))) { @unlink($f); $n++; }
        flash($n . " ta eski kun o'chirildi"); go('?p=settings');
    }
    go('?p=' . urlencode($P));
}

/* ---------- CSV ---------- */
if ($P === 'installs' && g('csv')) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="xclient-installs-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBFUID;IP;Davlat;Versiya;Windows;Ekran;RAM MB;CPU;GPU;Hamkor;O'rnatilgan;Oxirgi\n";
    foreach (all_of('dev') as $o) echo implode(';', array($o['id'], isset($o['ip']) ? $o['ip'] : '', isset($o['cc']) ? strtoupper($o['cc']) : '', isset($o['ver']) ? $o['ver'] : '', isset($o['os']) ? $o['os'] : '', (isset($o['scr']) ? $o['scr'] : (isset($o['res']) ? $o['res'] : '')),
        isset($o['hw']['ram']) ? $o['hw']['ram'] : '', isset($o['hw']['cpu']) ? $o['hw']['cpu'] : '', isset($o['hw']['gpu']) ? str_replace(';', ',', $o['hw']['gpu']) : '', isset($o['pt']) ? $o['pt'] : '', dt(isset($o['first']) ? $o['first'] : 0), dt(isset($o['seen']) ? $o['seen'] : 0))) . "\n";
    exit;
}

/* ---------- iPhone: Apple Developer > Devices > "Register Multiple Devices" uchun fayl ---------- */
if ($P === 'ios' && g('csr')) {
    $k = rd('ios/key', array());
    if (empty($k['csr'])) go('?p=ios');
    header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="XCLIENT.certSigningRequest"');
    echo $k['csr']; exit;
}
if ($P === 'ios' && g('txt')) {
    header('Content-Type: text/plain; charset=utf-8'); header('Content-Disposition: attachment; filename="xclient-iphones-' . date('Ymd') . '.txt"');
    echo "Device ID\tDevice Name\tDevice Platform\n";
    foreach (rd('ios/devices', array()) as $u => $o) if (g('txt') === 'all' || empty($o['ok'])) echo $u . "\t" . substr(preg_replace('/[^A-Za-z0-9 _\-]/', '', (isset($o['n']) && $o['n'] !== '' ? $o['n'] : 'iPhone') . ' ' . substr($u, -4)), 0, 50) . "\tios\n";
    exit;
}

/* ---------- sahifa ---------- */
$NAV = array('dash' => array('Infopanel', '⌂'), 'online' => array('Onlayn', '●'), 'players' => array("O'yinchilar", '☺'), 'installs' => array("O'rnatishlar", '↓'), 'accounts' => array('Akkauntlar', '✉'), 'chats' => array('Yozishmalar', '✆'),
    'ann' => array("E'lonlar", '!'), 'reports' => array('Xatolar', '⚠'), 'upd' => array('Yangilanishlar', '⟳'), 'packs' => array('Paketlar', '▤'), 'stats' => array('Statistika', '★'), 'msstat' => array('Monitoring', '📊'), 'churn' => array('Ketganlar', '↘'), 'fb' => array('Fikrlar', '✎'), 'clips' => array('Kliplar', '▶'), 'crash' => array('Yiqilishlar', '✖'), 'lag' => array('Lag', '≈'), 'clicks' => array('Tugmalar', '⊙'), 'ret' => array('Natijalar', '↗'), 'funnel' => array('Voronka', '▽'), 'prob' => array('Muammolar', '⚑'), 'menuver' => array('Menyu versiyalari', '⇅'), 'feat' => array('Funksiyalar', '◧'), 'speed' => array('Tezlik', '⚡'), 'promo' => array('Reklama', '$'), 'ios' => array('iPhone', '\u{F8FF}'), 'tg' => array('Telegram', '➤'), 'api' => array('API', '⌘'), 'settings' => array('Sozlamalar', '⚙'));
$devCount = count((array)glob(XC_DIR . '/dev/*.php')); $ncCount = count((array)glob(XC_DIR . '/nc/*.php')); $accCount = count((array)glob(XC_DIR . '/users/*.php')); $repCount = count((array)glob(XC_DIR . '/reports/*.php'));
$fbCount = count((array)glob(XC_DIR . '/feedback/*.php'));
$badge = array('players' => $devCount + $ncCount, 'installs' => $devCount, 'accounts' => $accCount, 'reports' => $repCount, 'fb' => $fbCount);
head(isset($NAV[$P]) ? $NAV[$P][0] : 'Admin');
echo '<div class="side"><div class="brand"><span>X</span> CLIENT<small>admin panel</small></div>';
foreach ($NAV as $k => $n) echo '<a href="?p=' . $k . '" class="' . ($P === $k || ($P === 'player' && $k === 'players') || ($P === 'report' && $k === 'reports') ? 'on' : '') . '"><i>' . $n[1] . '</i>' . h($n[0]) . (!empty($badge[$k]) ? '<em>' . $badge[$k] . '</em>' : '') . '</a>';
echo '<div class="sep"></div><a href="' . h(nd_base() . 'admin') . '" target="_blank"><i>↗</i>NextClient (nDirect)</a><a href="?logout=1" class="out"><i>⏻</i>Chiqish</a></div><div class="main">';
if (!empty($_SESSION['flash'])) { echo '<div class="flash">' . h($_SESSION['flash']) . '</div>'; unset($_SESSION['flash']); }
/* menyu sayti kuzatuvi (xc_api.php menu_watch): buzilgan bo'lsa - har sahifa tepasida qizil ogohlantirish */
$W = rd('watch', array());
if (isset($W['ok']) && !$W['ok']) echo '<div class="panel" style="border-color:#ff3b3b;background:rgba(255,59,59,.12)"><div class="ph" style="color:#ff6a6a">⚠ Menyu o\'yinchilarda ochilmayapti</div>'
    . '<div>http://mmb.boost-top.com/xc.html: ' . h($W['why']) . '</div><div class="mut small">' . dt(isset($W['since']) ? $W['since'] : $W['t']) . ' dan beri · oxirgi tekshiruv ' . dt($W['t']) . '</div></div>';

/* ===== INFOPANEL ===== */
if ($P === 'dash') {
    $range = g('r', 'w'); if (!in_array($range, array('w', 'm', 'q'), true)) $range = 'w';   // havolaga qo'yiladi - faqat ruxsat etilgan qiymat
    $days = $range === 'q' ? 90 : ($range === 'm' ? 30 : 7);
    $src = g('s', 'xc') === 'nc' ? 'nc' : 'xc';
    $ser = array();
    for ($i = max($days, 14) - 1; $i >= 0; $i--) { $ts = strtotime("-$i day"); $x = day(date('Y-m-d', $ts)); $ser[] = array('date' => date('Y-m-d', $ts), 'l' => date('d.m', $ts), 'xc' => cnt($x['d']), 'xn' => cnt($x['n']), 'nc' => cnt($x['m']), 'nn' => cnt($x['mn']), 'ph' => cnt(isset($x['p']) ? $x['p'] : null), 'pn' => cnt(isset($x['pn']) ? $x['pn'] : null)); }
    /* NextClient: kalit bo'lsa - nDirect'ning aniq raqamlari (unikal o'yinchilar va o'rnatishlar), bo'lmasa - menyu sanagani */
    $ndU = nd_days('unique', $ser[0]['date']); $ndI = $ndU === null ? null : nd_days('installs', $ser[0]['date']);
    $nd = $ndU !== null;
    if ($nd) foreach ($ser as $i => $s) { $ser[$i]['nc'] = isset($ndU[$s['date']]) ? $ndU[$s['date']] : 0; $ser[$i]['nn'] = isset($ndI[$s['date']]) ? $ndI[$s['date']] : 0; }
    $ndOn = null; $ndTop = array();
    if ($nd) {                                          // bugungi ulanishlar: hozir serverda + eng ko'p kirilgan serverlar
        $cn = nd_api('connects', array('from' => date('Y-m-d'), 'to' => date('Y-m-d'), 'tz' => 'Asia/Tashkent'), 120);
        if (is_array($cn)) {
            $on = array(); $srv = array();
            foreach ($cn as $day => $rows) foreach ((array)$rows as $r) {
                if (!is_array($r) || empty($r['uid'])) continue;
                if (!empty($r['is_connected'])) $on[$r['uid']] = 1;
                if (!empty($r['server'])) $srv[$r['server']][$r['uid']] = 1;
            }
            $ndOn = count($on);
            foreach ($srv as $k => $u) $ndTop[$k] = count($u);
            arsort($ndTop); $ndTop = array_slice($ndTop, 0, 8, true);
        }
    }
    $t = $ser[count($ser) - 1]; $y = $ser[count($ser) - 2]; $last14 = array_slice($ser, -14);
    $users = all_of('users'); $online = 0; $onPh = 0; $phAll = 0;
    foreach ($users as $u) { if (!empty($u['seen']) && time() - $u['seen'] < 150) { $online++; if (!empty($u['mobt']) && time() - (int)$u['mobt'] < 150) $onPh++; } if (!empty($u['mob']) || !empty($u['mobf'])) $phAll++; }
    $card = function ($cls, $val, $title, $prev, $key) use ($last14) {
        $d = $val - $prev; $tr = $d > 0 ? '<span class="up">' . $d . ' ko\'p, kechagidan ↗</span>' : ($d < 0 ? '<span class="dn">' . (-$d) . ' kam, kechagidan ↘</span>' : '<span class="mut">kechagidek</span>');
        $sp = ''; if ($key) { $mx = 1; foreach ($last14 as $s) $mx = max($mx, $s[$key]); $pts = array(); foreach ($last14 as $i => $s) $pts[] = round($i * 200 / 13) . ',' . round(34 - 30 * $s[$key] / $mx); $sp = '<svg class="spark" viewBox="0 0 200 36" preserveAspectRatio="none"><polyline points="' . implode(' ', $pts) . '"/></svg>'; }
        return '<div class="card ' . $cls . '"><span class="ct">' . $title . '</span><b>' . $val . '</b>' . ($prev === null ? '' : $tr) . $sp . '</div>';
    };
    if (empty($CFG['backup_t']) || time() - $CFG['backup_t'] > 7 * 86400) echo '<div class="flash" style="margin-bottom:14px">Zaxira nusxa ' . (empty($CFG['backup_t']) ? 'hali olinmagan' : '7 kundan ko\'p oldin olingan') . ' - <a href="?p=settings">Sozlamalar → Zaxira nusxa</a></div>';
    echo '<h1>Infopanel</h1><div class="cards">'
        . $card('xc', $t['xc'], 'X CLIENT o\'yinchilar bugun', $y['xc'], 'xc')
        . $card('nc', $t['nc'], 'NextClient o\'yinchilar bugun' . ($nd ? ' · nDirect' : ''), $y['nc'], 'nc')
        . $card('xc', $t['xn'], 'X CLIENT o\'rnatishlar bugun', $y['xn'], 'xn')
        . $card('nc', $t['nn'], $nd ? 'NextClient o\'rnatishlar bugun · nDirect' : 'NextClient yangi o\'yinchilar bugun', $y['nn'], 'nn')
        . $card('ph', $t['ph'], 'Telefon o\'yinchilar bugun', $y['ph'], 'ph')
        . $card('ph', $t['pn'], 'Telefon yangi o\'yinchilar bugun', $y['pn'], 'pn')
        . '<div class="card"><span class="ct">Hozir onlayn</span><b>' . $online . '</b><span class="mut">akkaunt bilan, menyu yoki serverda<br>shundan telefonda: <b style="font-size:inherit;display:inline">' . $onPh . '</b>' . ($ndOn !== null ? '<br>NextClient serverlarda: <b style="font-size:inherit;display:inline">' . $ndOn . '</b>' : '') . '</span></div>'
        . '<div class="card"><span class="ct">Jami (hamma vaqt)</span><span class="mut">X CLIENT o\'rnatgan: <b style="font-size:inherit;display:inline">' . $devCount . '</b><br>NextClient o\'yinchi' . ($nd ? ' (menyu, taxminiy)' : '') . ': <b style="font-size:inherit;display:inline">' . $ncCount . '</b><br>Akkauntlar: <b style="font-size:inherit;display:inline">' . $accCount . '</b><br>Telefon ilovasidan kirgan: <b style="font-size:inherit;display:inline">' . $phAll . '</b></span></div></div>';
    $ser = array_slice($ser, -$days);
    // chiziqli grafik: Unikal / Yangi / Eski
    $ku = $src === 'nc' ? 'nc' : 'xc'; $kn = $src === 'nc' ? 'nn' : 'xn';
    $lines = array(array('Unikal', '#4a90e2', array()), array('Yangi', '#34d058', array()), array('Eski', '#f5a623', array()));
    foreach ($ser as $s) { $lines[0][2][] = $s[$ku]; $lines[1][2][] = $s[$kn]; $lines[2][2][] = max(0, $s[$ku] - $s[$kn]); }
    echo '<div class="panel"><div class="ph">Unikal o\'yinchilar grafigi'
        . '<span class="seg"><a href="?r=' . $range . '&s=xc" class="' . ($src === 'xc' ? 'on' : '') . '">X CLIENT</a><a href="?r=' . $range . '&s=nc" class="' . ($src === 'nc' ? 'on' : '') . '">NextClient</a></span>'
        . '<span class="seg r">' . implode('', array_map(function ($r) use ($range, $src) { $n = array('w' => 'Hafta', 'm' => 'Oy', 'q' => '3 oy'); return '<a href="?r=' . $r . '&s=' . $src . '" class="' . ($r === $range ? 'on' : '') . '">' . $n[$r] . '</a>'; }, array('w', 'm', 'q'))) . '</span></div>'
        . line_chart($ser, $lines) . '</div>';
    // ustunli: X CLIENT va NextClient
    echo '<div class="panel"><div class="ph">NextClient va X CLIENT <span class="lg"><i style="background:#3d86df"></i>NextClient <i style="background:#c84bdc"></i>X CLIENT</span></div>' . bar_chart($ser) . '</div>';
    if ($nd) {                                          // X CLIENT o'yini ham NextClient - nDirect ularni ham sanaydi
        $onlyU = max(0, $t['nc'] - $t['xc']); $onlyI = max(0, $t['nn'] - $t['xn']);
        echo '<div class="panel small"><b>Eslatma:</b> X CLIENT o\'yini ichida NextClient bor, shuning uchun nDirect X CLIENT o\'yinchilari va o\'rnatishlarini ham NextClient deb sanaydi.'
            . '<div class="kv" style="margin-top:8px"><span>Bugun o\'yinchilar: NextClient (jami) ' . $t['nc'] . ' − X CLIENT ' . $t['xc'] . '</span><b>faqat NextClient ≈ ' . $onlyU . '</b></div>'
            . '<div class="kv"><span>Bugun o\'rnatishlar: NextClient (jami) ' . $t['nn'] . ' − X CLIENT ' . $t['xn'] . '</span><b>faqat NextClient ≈ ' . $onlyI . '</b></div></div>';
    }
    if ($ndTop) {
        $mx = max($ndTop); $rows = '';
        foreach ($ndTop as $k => $v) $rows .= '<div class="kv"><span class="mono">' . h($k) . '</span><b>' . $v . '</b></div><div style="height:4px;margin:-4px 0 8px;border-radius:2px;background:#3d86df;width:' . max(2, round(100 * $v / $mx)) . '%"></div>';
        echo '<div class="panel"><div class="ph">Bugun eng ko\'p kirilgan serverlar <span class="mut small">NextClient o\'yinchilari, nDirect</span></div>' . $rows . '</div>';
    }
    if (!$nd) echo '<div class="panel mut small">NextClient raqamlari hozir menyu orqali taxminiy sanalyapti. Aniq raqamlar uchun <a href="?p=settings">Sozlamalar → nDirect API</a> ga kalitni kiriting.' . ($ND_ERR ? ' Xato: ' . h($ND_ERR) : '') . '</div>';
    // diagrammalar
    $devs = all_of('dev'); $ncs = all_of('nc');
    $agg = function ($list, $fn) { $r = array(); foreach ($list as $o) { $k = $fn($o); if ($k === '' || $k === null) $k = "noma'lum"; $r[$k] = (isset($r[$k]) ? $r[$k] : 0) + 1; } arsort($r); return $r; };
    $cc = function ($o) { return isset($o['cc']) && $o['cc'] !== '' ? strtoupper($o['cc']) : ''; };
    echo '<div class="grid3">'
        . '<div class="panel"><div class="ph">Davlatlar · X CLIENT</div>' . pie($agg($devs, $cc), true) . '</div>'
        . '<div class="panel"><div class="ph">Davlatlar · NextClient</div>' . pie($agg($ncs, $cc), true) . '</div>'
        . '<div class="panel"><div class="ph">X CLIENT versiyalari</div>' . pie($agg($devs, function ($o) { return isset($o['ver']) ? 'v' . $o['ver'] : ''; })) . '</div>'
        . '<div class="panel"><div class="ph">Windows</div>' . pie($agg($devs, function ($o) { return isset($o['os']) && is_string($o['os']) ? $o['os'] : ''; })) . '</div>'
        . '<div class="panel"><div class="ph">Ekran o\'lchami</div>' . pie($agg(array_merge($devs, $ncs), function ($o) { return isset($o['scr']) ? $o['scr'] : (isset($o['res']) ? $o['res'] : ''); })) . '</div>'
        . '<div class="panel"><div class="ph">Kompyuter quvvati</div>' . pie($agg($devs, 'hw_class')) . '</div>'
        . '<div class="panel"><div class="ph">Hamkorlar</div>' . pie($agg($devs, function ($o) { return isset($o['pt']) ? $o['pt'] : ''; })) . '</div>'
        . '<div class="panel"><div class="ph">Vetka</div>' . pie($agg($devs, function ($o) { return isset($o['ch']) ? $o['ch'] : ''; })) . '</div>'
        . '<div class="panel"><div class="ph">Videokartalar</div>' . pie($agg($devs, function ($o) { return isset($o['hw']['gpu']) ? $o['hw']['gpu'] : ''; })) . '</div>'
        . '</div>';
}

/* ===== MONITORING STATISTIKA (boost-top.com noyob o'yinchilar - xauth/stats.php) ===== */
if ($P === 'msstat') {
    $api = 'https://boost-top.com/xauth/stats.php';
    $metric = g('t', 'unique'); if (!in_array($metric, array('unique', 'connects', 'installs'), true)) $metric = 'unique';
    $r = (int)g('r', 30); if (!in_array($r, array(7, 30, 90), true)) $r = 30;
    $ML = array('unique' => array('Noyob o\'yinchilar', 'noyob o\'yinchilar'), 'connects' => array('Ulanishlar', 'ulanishlar'), 'installs' => array('O\'rnatishlar', 'o\'rnatishlar'));
    $mlabel = $ML[$metric][0]; $mlow = $ML[$metric][1];
    $ctx = stream_context_create(array('http' => array('method' => 'GET', 'timeout' => 8, 'ignore_errors' => true)));
    $raw = @file_get_contents($api . '?type=' . $metric, false, $ctx);
    $d = json_decode((string)$raw, true);
    echo '<h1>Monitoring statistika <span class="mut" style="font-size:14px;font-weight:400">boost-top.com · ' . h($mlow) . '</span></h1>';
    $mt = '<div style="margin:0 0 14px"><span class="seg">';
    foreach ($ML as $mk => $mv) $mt .= '<a href="?p=msstat&t=' . $mk . '&r=' . $r . '" class="' . ($mk === $metric ? 'on' : '') . '">' . $mv[0] . '</a>';
    echo $mt . '</span></div>';
    if (!is_array($d) || empty($d['ok'])) {
        echo '<div class="panel mut">Statistikani olib bo\'lmadi. Keyinroq urinib ko\'ring.<br><span class="small mono">' . h($api) . '</span></div>';
    } else {
        /* umumiy stil + animatsiyalar */
        echo '<style>'
            . '.mscards .card{position:relative;overflow:hidden}'
            . '.mscards .card.rec{border:1px solid rgba(255,196,60,.45);box-shadow:0 0 22px -6px rgba(255,196,60,.35)}'
            . '.mscards .card.rec b{color:#ffcf4d}'
            . '.mslive{display:inline-block;width:8px;height:8px;border-radius:50%;background:#34d058;margin-left:7px;vertical-align:middle;animation:mspulse 1.7s ease-in-out infinite}'
            . '@keyframes mspulse{0%,100%{box-shadow:0 0 0 0 rgba(52,208,88,.55)}50%{box-shadow:0 0 0 7px rgba(52,208,88,0)}}'
            . '.msbars{display:flex;align-items:flex-end;gap:3px;height:190px;padding:14px 0 2px}'
            . '.msbar{flex:1;display:flex;align-items:flex-end;height:100%;cursor:default}'
            . '.msbar>i{display:block;width:100%;min-height:3px;height:var(--h);border-radius:4px 4px 0 0;'
            . 'background:linear-gradient(180deg,#7ab4ff 0%,#3f82e0 55%,#2b63c2 100%);animation:msgrow .95s cubic-bezier(.22,1,.36,1) both}'
            . '.msbar>i.rec{background:linear-gradient(180deg,#ffe08a 0%,#f1b53a 55%,#dc9a12 100%);box-shadow:0 0 14px -2px rgba(240,180,60,.6)}'
            . '.msbar:hover>i{filter:brightness(1.18) saturate(1.1)}'
            . '@keyframes msgrow{from{height:0;opacity:.3}to{height:var(--h);opacity:1}}'
            . '</style>';

        $rec = isset($d['record']) && is_array($d['record']) ? $d['record'] : array('value' => 0, 'date' => null);
        $ds = $rec['date'] ? date('d.m.Y', strtotime($rec['date'])) : '';

        /* trend hisoblash uchun to'liq qator */
        $full = isset($d['series']) && is_array($d['series']) ? $d['series'] : array();
        $vals = array(); foreach ($full as $s) $vals[] = (int)$s['total'];
        $nf = count($vals);
        $yest    = $nf >= 2 ? $vals[$nf - 2] : 0;
        $prevDay = $nf >= 3 ? $vals[$nf - 3] : 0;
        $last7   = array_sum(array_slice($vals, -7));
        $prev7   = $nf >= 14 ? array_sum(array_slice($vals, -14, 7)) : 0;
        $last30  = array_sum(array_slice($vals, -30));
        $prev30  = $nf >= 60 ? array_sum(array_slice($vals, -60, 30)) : 0;
        $trend = function ($cur, $prev) {
            if ($prev <= 0) return '';
            $diff = $cur - $prev; $pct = round(100 * $diff / $prev);
            if ($diff > 0) return '<span class="up">↗ ' . $pct . '% · oldingidan ko\'p</span>';
            if ($diff < 0) return '<span class="dn">↘ ' . abs($pct) . '% · oldingidan kam</span>';
            return '<span class="mut">o\'zgarishsiz</span>';
        };

        echo '<div class="cards mscards">'
            . '<div class="card xc"><span class="ct">Bugun<span class="mslive" title="jonli"></span></span><b>' . (int)$d['today'] . '</b><span class="mut">' . h($mlow) . ' (hali davom etmoqda)</span></div>'
            . '<div class="card nc"><span class="ct">Kecha</span><b>' . (int)$d['yesterday'] . '</b>' . $trend($yest, $prevDay) . '</div>'
            . '<div class="card"><span class="ct">So\'nggi 30 kun</span><b>' . (int)$d['d30'] . '</b>' . $trend($last30, $prev30) . '</div>'
            . '<div class="card ph rec"><span class="ct">Rekord</span><b>' . (int)$rec['value'] . '</b>' . ($ds ? '<span class="mut">' . h($ds) . '</span>' : '') . '</div>'
            . '</div>';

        /* grafik: 7 / 30 / 90 kun (r yuqorida aniqlangan) */
        $ser = array_slice($full, -$r);
        if ($ser) {
            $mx = 1; foreach ($ser as $s) $mx = max($mx, (int)$s['total']);
            $sum = 0; $pk = 0; $pkd = '';
            foreach ($ser as $s) { $v = (int)$s['total']; $sum += $v; if ($v > $pk) { $pk = $v; $pkd = $s['date']; } }
            $avg = count($ser) ? round($sum / count($ser)) : 0;
            $bars = ''; $i = 0;
            foreach ($ser as $s) {
                $v = (int)$s['total']; $hgt = max(3, round(100 * $v / $mx));
                $isRec = ($rec['date'] && $s['date'] === $rec['date']) ? ' class="rec"' : '';
                $dly = min(700, $i * 18);
                $bars .= '<div class="msbar" title="' . h(date('d.m.Y', strtotime($s['date'])) . ': ' . $v) . '"><i' . $isRec . ' style="--h:' . $hgt . '%;animation-delay:' . $dly . 'ms"></i></div>';
                $i++;
            }
            $segs = '<span class="seg r">';
            foreach (array(7, 30, 90) as $rr) $segs .= '<a href="?p=msstat&t=' . $metric . '&r=' . $rr . '" class="' . ($rr === $r ? 'on' : '') . '">' . $rr . ' kun</a>';
            $segs .= '</span>';
            echo '<div class="panel"><div class="ph">' . h($mlabel) . ' · so\'nggi ' . $r . ' kun <span class="mut small">manba: nDirect master-server</span>' . $segs . '</div>'
                . '<div class="msbars">' . $bars . '</div>'
                . '<div class="mut small" style="margin-top:8px">O\'rtacha: <b style="font-size:inherit;display:inline">' . $avg . '</b>/kun · Eng yuqori: <b style="font-size:inherit;display:inline">' . $pk . '</b>' . ($pkd ? ' (' . h(date('d.m', strtotime($pkd))) . ')' : '') . ' · <span style="color:#f1b53a">■</span> rekord kuni</div></div>';
        }
        /* taqqoslash va umumiy */
        $total90 = array_sum($vals); $avg90 = $nf ? round($total90 / $nf) : 0;
        $wd = array_fill(0, 7, 0); $wc = array_fill(0, 7, 0);
        foreach ($full as $s) { $tt = strtotime($s['date']); $w = (int)date('w', $tt); $wd[$w] += (int)$s['total']; $wc[$w]++; }
        $wbest = 0; $wbestAvg = -1;
        for ($k = 0; $k < 7; $k++) { $a = $wc[$k] ? round($wd[$k] / $wc[$k]) : 0; if ($a > $wbestAvg) { $wbestAvg = $a; $wbest = $k; } }
        $wn = array('Yakshanba', 'Dushanba', 'Seshanba', 'Chorshanba', 'Payshanba', 'Juma', 'Shanba');
        echo '<div class="panel"><div class="ph">Taqqoslash va umumiy <span class="mut small">' . h($mlow) . '</span></div>'
            . '<div class="kv"><span>Bu hafta (7 kun)' . $trend($last7, $prev7) . '</span><b>' . $last7 . '</b></div>'
            . '<div class="kv"><span>Bu oy (30 kun)' . $trend($last30, $prev30) . '</span><b>' . $last30 . '</b></div>'
            . '<div class="kv"><span>So\'nggi 90 kun jami</span><b>' . $total90 . '</b></div>'
            . '<div class="kv"><span>Kunlik o\'rtacha (90 kun)</span><b>' . $avg90 . '</b></div>'
            . '<div class="kv"><span>Eng gavjum hafta kuni</span><b>' . h($wn[$wbest]) . ' · ' . $wbestAvg . '</b></div>'
            . '</div>';
        echo '<div class="panel small"><b>Boshqa saytlarga ulashish uchun API:</b> ularga shu havolani bering:<br><code class="mono">' . h($api) . '</code> <span class="mut">(metrika: <code class="mono">?type=connects</code> yoki <code class="mono">?type=installs</code>)</span><br><span class="mut">JSON qaytaradi: today, yesterday, d30, record, series. Har qanday sayt o\'qiy oladi (ochiq).</span></div>';
        echo '<div class="panel mut small">Yangilangan: ' . (isset($d['generated']) ? h(date('d.m.Y H:i', strtotime($d['generated']))) : '-') . ' · 5 daqiqa kesh.</div>';
    }
}

/* ===== O'YINCHILAR ===== */
if ($P === 'players') {
    $src = g('src', 'xc') === 'nc' ? 'nc' : 'xc'; $q = g('q');
    $list = all_of($src === 'nc' ? 'nc' : 'dev');
    $nickByIp = array(); if ($src === 'xc') foreach (all_of('nc') as $n) if (!empty($n['nick']) && !empty($n['ip'])) $nickByIp[$n['ip']] = $n['nick'];
    foreach ($list as &$o) { if ($src === 'xc' && empty($o['nick']) && !empty($o['ip']) && isset($nickByIp[$o['ip']])) $o['nick'] = $nickByIp[$o['ip']]; } unset($o);
    if ($q !== '') $list = array_values(array_filter($list, function ($o) use ($q) { return stripos($o['id'] . ' ' . (isset($o['nick']) ? $o['nick'] : '') . ' ' . (isset($o['ip']) ? $o['ip'] : ''), $q) !== false; }));
    $sort = g('sort', 'first');
    usort($list, function ($a, $b) use ($sort) { $x = isset($a[$sort]) ? $a[$sort] : 0; $y = isset($b[$sort]) ? $b[$sort] : 0; return $x == $y ? 0 : ($x < $y ? 1 : -1); });
    echo '<h1>O\'yinchilar</h1><div class="panel"><div class="ph"><span class="seg"><a href="?p=players&src=xc" class="' . ($src === 'xc' ? 'on' : '') . '">X CLIENT <em>' . $devCount . '</em></a><a href="?p=players&src=nc" class="' . ($src === 'nc' ? 'on' : '') . '">NextClient <em>' . $ncCount . '</em></a></span>'
        . '<form class="srch r"><input type="hidden" name="p" value="players"><input type="hidden" name="src" value="' . $src . '"><input name="q" value="' . h($q) . '" placeholder="UID, nik yoki IP..."><button class="btn">Qidirish</button></form></div>';
    $pg = pager(count($list)); $rows = array_slice($list, $pg['off'], PER_PAGE);
    $sl = function ($k, $t) use ($src, $q, $sort) { return '<a href="?p=players&src=' . $src . '&q=' . urlencode($q) . '&sort=' . $k . '"' . ($sort === $k ? ' class="on"' : '') . '>' . $t . ($sort === $k ? ' ↓' : '') . '</a>'; };
    echo '<table class="list"><tr><th>UID</th><th>Nik</th><th>IP manzil</th><th>Davlat</th><th>' . ($src === 'xc' ? 'Versiya' : 'Faol kunlar') . '</th><th>' . $sl('first', "Qo'shilgan") . '</th><th>' . $sl('seen', 'Yangilangan') . '</th><th></th></tr>';
    foreach ($rows as $o) {
        echo '<tr><td class="mono">' . h(strtoupper($o['id'])) . '</td><td>' . h(isset($o['nick']) ? $o['nick'] : '—') . '</td><td>' . h(isset($o['ip']) ? $o['ip'] : '—') . '</td><td>' . flag(isset($o['cc']) ? $o['cc'] : '') . ' ' . h(isset($o['cc']) ? strtoupper($o['cc']) : '') . '</td>'
            . '<td>' . ($src === 'xc' ? 'v' . h(isset($o['ver']) ? $o['ver'] : '?') : (int)(isset($o['days']) ? $o['days'] : 0)) . '</td><td>' . dt(isset($o['first']) ? $o['first'] : 0) . '</td><td>' . ago(isset($o['seen']) ? $o['seen'] : 0) . '</td>'
            . '<td class="r"><a class="lnk" href="?p=player&src=' . $src . '&id=' . urlencode($o['id']) . '">◉ Ko\'rish</a></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8" class="mut">Hali o\'yinchi yo\'q</td></tr>';
    echo '</table>' . $pg['html'] . '</div>';
}
if ($P === 'player') {
    $src = g('src') === 'nc' ? 'nc' : 'xc'; $id = preg_replace('/[^A-Za-z0-9_\-]/', '', g('id'));
    $o = rd(($src === 'nc' ? 'nc/' : 'dev/') . $id, null);
    if (!$o) echo '<h1>Topilmadi</h1>';
    else {
        $hw = isset($o['hw']) ? $o['hw'] : null;
        $row = function ($k, $v) { return '<div class="kv"><span>' . $k . '</span><b>' . $v . '</b></div>'; };
        echo '<div class="crumb"><a href="?p=players&src=' . $src . '">O\'yinchilar</a> › ' . h(strtoupper($id)) . '</div><h1>' . ($src === 'xc' ? 'X CLIENT' : 'NextClient') . ' o\'yinchi</h1><div class="grid2">'
            . '<div class="panel"><div class="ph">Asosiy ma\'lumot</div>' . $row('UID', '<span class="mono">' . h(strtoupper($id)) . '</span>') . $row('IP manzil', h(isset($o['ip']) ? $o['ip'] : '—'))
            . $row('Nik', h(isset($o['nick']) ? $o['nick'] : '—')) . $row('Davlat', flag(isset($o['cc']) ? $o['cc'] : '') . ' ' . h(isset($o['cc']) ? strtoupper($o['cc']) : '—'))
            . ($src === 'xc' ? $row('Hamkor', h(isset($o['pt']) ? $o['pt'] : '—')) . $row('Vetka', h(isset($o['ch']) ? $o['ch'] : '—')) : '') . '</div>'
            . '<div class="panel"><div class="ph">Batafsil</div>' . $row('Ekran o\'lchami', h(isset($o['scr']) ? $o['scr'] : (isset($o['res']) ? $o['res'] : '—'))) . $row('O\'yin o\'lchami (tanlangan)', h(!empty($o['res']) ? $o['res'] : 'Avto'))
            . ($src === 'xc' ? $row('X CLIENT versiyasi', 'v' . h(isset($o['ver']) ? $o['ver'] : '?')) . $row('Windows', h(isset($o['os']) ? $o['os'] : '—'))
                . $row('Kompyuter', $hw ? h(round($hw['ram'] / 1024) . ' GB RAM · ' . $hw['cpu'] . ' yadro · ' . $hw['gpu']) . ' <span class="tag">' . h(hw_class($o)) . '</span>' : '—')
                . $row('Ishga tushirishlar', (int)(isset($o['runs']) ? $o['runs'] : 0)) . $row('Kesh', (int)(isset($o['cachemb']) ? $o['cachemb'] : 0) . ' MB')
                . $row('Sozlamalar', h(implode(' · ', array_filter(array(!empty($o['beta']) ? 'beta' : '', !empty($o['prio']) ? 'tezlashtirish' : '', !empty($o['shots']) ? 'skrinshotlar' : '', !empty($o['packs']) ? 'paketlar: ' . $o['packs'] : '', !empty($o['spray']) ? 'spray' : '')))) ?: '—')
              : $row('Menyu versiyasi', h(isset($o['ver']) ? $o['ver'] : '—')) . $row('Faol kunlar', (int)(isset($o['days']) ? $o['days'] : 0)))
            . $row("Qo'shilgan", dt(isset($o['first']) ? $o['first'] : 0)) . $row('Yangilangan', dt(isset($o['seen']) ? $o['seen'] : 0)) . '</div></div>'
            . '<form method="post" onsubmit="return confirm(\'O\\\'chirilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="player_del"><input type="hidden" name="src" value="' . $src . '"><input type="hidden" name="id" value="' . h($id) . '"><button class="btn out">O\'yinchini o\'chirish</button></form>';
    }
}

/* ===== O'RNATISHLAR ===== */
if ($P === 'installs') {
    $list = all_of('dev'); $q = g('q');
    if ($q !== '') $list = array_values(array_filter($list, function ($o) use ($q) { return stripos($o['id'] . ' ' . (isset($o['ip']) ? $o['ip'] : '') . ' ' . (isset($o['pt']) ? $o['pt'] : ''), $q) !== false; }));
    usort($list, function ($a, $b) { return (isset($b['first']) ? $b['first'] : 0) - (isset($a['first']) ? $a['first'] : 0); });
    $pg = pager(count($list)); $rows = array_slice($list, $pg['off'], PER_PAGE);
    echo '<h1>O\'rnatishlar</h1><div class="panel"><div class="ph"><form class="srch"><input type="hidden" name="p" value="installs"><input name="q" value="' . h($q) . '" placeholder="UID, IP yoki hamkor..."><button class="btn">Qidirish</button></form><a class="btn r" href="?p=installs&csv=1">⇩ CSV yuklab olish</a></div>'
        . '<form method="post" onsubmit="return confirm(\'Belgilanganlar o\\\'chirilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="dev_del"><table class="list"><tr><th><input type="checkbox" onclick="var c=document.querySelectorAll(\'.ck\');for(var i=0;i<c.length;i++)c[i].checked=this.checked"></th><th>UID</th><th>Hamkor</th><th>Davlat</th><th>Versiya</th><th>Sana</th><th></th></tr>';
    foreach ($rows as $o) echo '<tr><td><input class="ck" type="checkbox" name="ids[]" value="' . h($o['id']) . '"></td><td class="mono">' . h(strtoupper($o['id'])) . '</td><td>' . h(isset($o['pt']) ? $o['pt'] : '—') . '</td><td>' . flag(isset($o['cc']) ? $o['cc'] : '') . '</td><td>v' . h(isset($o['ver']) ? $o['ver'] : '?') . '</td><td>' . dt(isset($o['first']) ? $o['first'] : 0) . '</td><td class="r"><a class="lnk" href="?p=player&src=xc&id=' . urlencode($o['id']) . '">◉ Ko\'rish</a></td></tr>';
    if (!$rows) echo '<tr><td colspan="7" class="mut">Hali o\'rnatish yo\'q</td></tr>';
    echo '</table><button class="btn out" style="margin-top:12px">🗑 Belgilanganlarni o\'chirish</button></form>' . $pg['html'] . '</div>';
}

/* ===== AKKAUNTLAR ===== */
if ($P === 'accounts') {
    $q = g('q'); $list = all_of('users');
    if ($q !== '') $list = array_values(array_filter($list, function ($u) use ($q) { return stripos($u['login'] . ' ' . $u['name'] . ' ' . (isset($u['email']) ? $u['email'] : '') . ' ' . $u['id'], $q) !== false; }));
    usort($list, function ($a, $b) { return (isset($b['seen']) ? $b['seen'] : 0) - (isset($a['seen']) ? $a['seen'] : 0); });
    $pg = pager(count($list)); $rows = array_slice($list, $pg['off'], PER_PAGE);
    echo '<h1>Akkauntlar</h1><div class="panel"><div class="ph"><form class="srch"><input type="hidden" name="p" value="accounts"><input name="q" value="' . h($q) . '" placeholder="Login, nom, email yoki ID..."><button class="btn">Qidirish</button></form></div>'
        . '<table class="list"><tr><th>Login</th><th>Nom</th><th>ID</th><th>Email</th><th>Daraja</th><th>O\'yin vaqti</th><th>Kompyuter</th><th>Oxirgi faollik</th><th>VIP</th><th></th></tr>';
    foreach ($rows as $u) {
        $on = !empty($u['seen']) && time() - $u['seen'] < 150;
        $f = function ($act, $label, $cls, $conf) use ($u, $q) { return '<form method="post" class="inl"' . ($conf ? ' onsubmit="return confirm(\'' . $conf . '\')"' : '') . '>' . csrf_in() . '<input type="hidden" name="act" value="' . $act . '"><input type="hidden" name="login" value="' . h($u['login']) . '"><button class="' . $cls . '">' . $label . '</button></form>'; };
        echo '<tr><td>' . ($on ? '<i class="dot"></i>' : '') . h($u['login']) . '</td><td>' . h($u['name']) . '</td><td class="mut">' . h($u['id']) . '</td><td>' . h(isset($u['email']) ? $u['email'] : '') . '</td>'
            . '<td>' . ((int)floor($u['xp'] / 1000) + 1) . '</td><td>' . round($u['xp'] / 60, 1) . ' soat</td><td>' . cnt(isset($u['devices']) ? $u['devices'] : null) . '</td><td>' . ago(isset($u['seen']) ? $u['seen'] : 0) . ($on && !empty($u['server']) ? '<br><small class="mut">' . h($u['server']) . '</small>' : '') . '</td>'
            . '<td>' . $f('acc_vip', !empty($u['vip']) ? 'VIP' : '—', 'tg' . (!empty($u['vip']) ? ' on' : ''), '') . '</td>'
            . '<td class="r">' . msg_form($u['login'], 'accounts') . ' ' . $f('acc_pass', 'Parol tiklash', 'lnk', 'Yangi parol yaratilsinmi?') . ' ' . $f('acc_del', "O'chirish", 'lnk red', "Akkaunt butunlay o\\'chirilsinmi?") . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="10" class="mut">Akkaunt topilmadi</td></tr>';
    echo '</table>' . $pg['html'] . '</div>';
}

/* ===== YOZISHMALAR: do'stlar orasidagi xabarlar (xc_data/chat/<a>__<b>, oxirgi 100 ta) - qoidabuzarlikni kuzatish uchun.
 * O'yinchilarga menyudagi chat oynasida "xabarlarni administratsiya ko'rishi mumkin" deb yozilgan ===== */
if ($P === 'chats') {
    $q = strtolower(trim(g('q'))); $pair = g('c');
    if ($pair !== '' && preg_match('/^[a-z0-9_]{3,20}__[a-z0-9_]{3,20}$/', $pair)) {
        $c = rd('chat/' . $pair, array()); list($pa, $pb) = explode('__', $pair);
        echo '<h1>Yozishma: ' . h($pa) . ' ↔ ' . h($pb) . '</h1><div class="panel"><div class="ph"><a class="lnk" href="?p=chats' . ($q !== '' ? '&q=' . urlencode($q) : '') . '">← Barcha yozishmalar</a> <span class="mut">· ' . count($c) . ' ta xabar (oxirgi 100 tasi saqlanadi)</span></div>'
            . '<table class="list"><tr><th style="width:140px">Vaqt</th><th style="width:160px">Kim</th><th>Xabar</th></tr>';
        foreach (array_reverse($c) as $m) echo '<tr><td class="mut">' . dt(isset($m['t']) ? $m['t'] : 0) . '</td><td><b>' . h(isset($m['f']) ? $m['f'] : '?') . '</b></td><td style="white-space:pre-wrap;word-break:break-word">' . h(isset($m['m']) ? $m['m'] : '') . '</td></tr>';
        if (!$c) echo '<tr><td colspan="3" class="mut">Xabar yo\'q</td></tr>';
        echo '</table></div>';
    } else {
        $list = array();
        foreach ((array)glob(XC_DIR . '/chat/*.php') as $f) {
            $k = basename($f, '.php'); if (!preg_match('/^([a-z0-9_]{3,20})__([a-z0-9_]{3,20})$/', $k, $mm)) continue;
            if ($q !== '' && strpos($mm[1], $q) === false && strpos($mm[2], $q) === false) continue;
            $list[] = array('k' => $k, 'a' => $mm[1], 'b' => $mm[2], 't' => filemtime($f));
        }
        usort($list, function ($x, $y) { return $y['t'] - $x['t']; });
        $pg = pager(count($list)); $rows = array_slice($list, $pg['off'], PER_PAGE);
        echo '<h1>Yozishmalar</h1><div class="panel"><div class="ph"><form class="srch"><input type="hidden" name="p" value="chats"><input name="q" value="' . h($q) . '" placeholder="Login bo\'yicha qidirish..."><button class="btn">Qidirish</button></form></div>'
            . '<table class="list"><tr><th>O\'yinchilar</th><th>Xabarlar</th><th>Oxirgi xabar</th><th>Vaqt</th><th></th></tr>';
        foreach ($rows as $r) {
            $c = rd('chat/' . $r['k'], array()); $last = $c ? $c[count($c) - 1] : null;
            $lt = $last ? (string)$last['m'] : ''; if (function_exists('mb_substr') && mb_strlen($lt, 'UTF-8') > 70) $lt = mb_substr($lt, 0, 70, 'UTF-8') . '…';
            echo '<tr><td><b>' . h($r['a']) . '</b> ↔ <b>' . h($r['b']) . '</b></td><td>' . count($c) . '</td><td class="mut">' . ($last ? h($last['f']) . ': ' . h($lt) : '—') . '</td><td>' . ago($r['t']) . '</td><td class="r"><a class="lnk" href="?p=chats&c=' . urlencode($r['k']) . ($q !== '' ? '&q=' . urlencode($q) : '') . '">◉ Ochish</a></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="5" class="mut">Yozishma topilmadi</td></tr>';
        echo '</table>' . $pg['html'] . '</div>';
    }
}

/* ===== ONLAYN ===== */
if ($P === 'online') {
    $by = array(); $menu = array(); $n = 0;
    foreach (all_of('users') as $u) {
        if (empty($u['seen']) || time() - $u['seen'] >= 150) continue;
        $n++;
        if (!empty($u['server'])) $by[$u['server']][] = $u; else $menu[] = $u;
    }
    uasort($by, function ($a, $b) { return count($b) - count($a); });
    $dev = 0; foreach ((array)glob(XC_DIR . '/dev/*.php') as $f) if (time() - filemtime($f) < 900) $dev++;
    echo '<h1>Onlayn</h1><div class="cards"><div class="card xc"><b>' . $n . '</b><span class="ct">Akkaunt bilan onlayn</span></div><div class="card nc"><b>' . count($by) . '</b><span class="ct">Serverlarda</span></div><div class="card"><b>' . count($menu) . '</b><span class="ct">Menyuda</span></div><div class="card"><b>' . $dev . '</b><span class="ct">XCLauncher 15 daqiqada ochilgan</span></div></div>';
    $row = function ($u) { return '<tr><td><i class="dot"></i>' . h($u['name']) . ' <small class="mut">' . h($u['login']) . '</small></td><td>' . (!empty($u['map']) ? h($u['map']) : '—') . '</td><td>' . ((int)floor($u['xp'] / 1000) + 1) . '-daraja</td><td class="r">' . msg_form($u['login'], 'online') . '</td></tr>'; };
    foreach ($by as $srv => $us) {
        echo '<div class="panel"><div class="ph">' . h($srv) . ' <span class="mut">· ' . count($us) . ' o\'yinchi</span> <a class="lnk r" href="steam://connect/' . h($srv) . '">Ulanish</a></div><table class="list"><tr><th>O\'yinchi</th><th>Xarita</th><th>Daraja</th><th></th></tr>';
        foreach ($us as $u) echo $row($u);
        echo '</table></div>';
    }
    if ($menu) { echo '<div class="panel"><div class="ph">Bosh menyuda</div><table class="list"><tr><th>O\'yinchi</th><th>Xarita</th><th>Daraja</th><th></th></tr>'; foreach ($menu as $u) echo $row($u); echo '</table></div>'; }
    if (!$n) echo '<div class="panel mut">Hozir akkaunt bilan kirgan hech kim onlayn emas. (Akkauntsiz o\'ynayotganlar bu yerda ko\'rinmaydi.)</div>';
    echo '<div class="mut small">Har daqiqada yangilanadi. Sahifani yangilang (F5).</div>';
}

/* ===== E'LONLAR ===== */
if ($P === 'ann') {
    echo '<h1>E\'lonlar</h1><div class="panel"><div class="ph">Hammaga sovg\'a (XP)</div><form method="post" class="frm" onsubmit="return confirm(\'Barcha akkauntlarga yuborilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="gift"><input type="hidden" name="all" value="1">'
        . '<div class="row"><input name="xp" type="number" min="1" max="100000" value="500" placeholder="XP"><input name="text" maxlength="300" placeholder="Izoh: masalan, Navro\'z bayrami bilan!"></div><button class="btn red">Hammaga yuborish</button> <span class="mut small">Har o\'yinchi menyuni ochganda "Sovg\'a: +500 XP" xabarini ko\'radi</span></form></div>'
        . '<div class="panel"><div class="ph">Yangi e\'lon</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="ann_add">'
        . '<textarea name="text" maxlength="400" placeholder="Masalan: Bugun 20:00 da UZB ARENA serverida turnir! Sovrin - 1 oy VIP"></textarea>'
        . '<div class="row"><select name="type"><option value="info">Yangilik (ko\'k)</option><option value="promo">Reklama (qizil)</option><option value="warn">Muhim (sariq)</option></select>'
            . '<input name="ip" maxlength="70" placeholder="Server IP (ixtiyoriy): 212.47.58.89:27015" style="max-width:300px">'
        . '<select name="days"><option value="1">1 kun</option><option value="3">3 kun</option><option value="7" selected>7 kun</option><option value="30">30 kun</option><option value="0">Muddatsiz</option></select><button class="btn red">E\'lon qilish</button></div>'
        . '<div class="mut small">E\'lon barcha o\'yinchilarning X CLIENT menyusida, pastki qatorda (nik va versiya orasida) chiqadi. Bir nechta bo\'lsa - navbat bilan almashadi, uzun matn yugurib o\'tadi. Server IP yozilsa - o\'yinchi bosganda shu serverga kiradi (reklama uchun qulay).</div></form></div>';
    echo '<div class="panel"><div class="ph">Barcha e\'lonlar</div><table class="list"><tr><th>Matn</th><th>Server</th><th>Turi</th><th>Qo\'shilgan</th><th>Muddati</th><th></th></tr>';
    foreach (rd('announce', array()) as $a) echo '<tr><td style="white-space:normal">' . h($a['text']) . '</td><td>' . h(isset($a['ip']) ? $a['ip'] : '') . '</td><td><span class="tag ' . h($a['type']) . '">' . h($a['type']) . '</span></td><td>' . dt($a['t']) . '</td><td>' . ($a['until'] ? ($a['until'] < time() ? '<span class="dn">tugagan</span>' : dt($a['until'])) : 'muddatsiz') . '</td>'
        . '<td class="r"><form method="post" class="inl">' . csrf_in() . '<input type="hidden" name="act" value="ann_del"><input type="hidden" name="id" value="' . h($a['id']) . '"><button class="lnk red">O\'chirish</button></form></td></tr>';
    echo '</table></div>';
}

/* ===== XATOLAR ===== */
if ($P === 'reports' || $P === 'report') {
    if ($P === 'report') {
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', g('id')); $r = rd('reports/' . $id, null);
        echo '<div class="crumb"><a href="?p=reports">Xatolar</a> › ' . h($id) . '</div>';
        if ($r) echo '<h1>Xatolik haqida xabar</h1><div class="panel"><div class="kv"><span>Kimdan</span><b>' . h($r['who']) . '</b></div><div class="kv"><span>Versiya</span><b>' . h($r['ver']) . '</b></div><div class="kv"><span>Sana</span><b>' . dt($r['t']) . '</b></div></div><div class="panel"><div class="ph">Konsol logi</div><pre>' . h($r['log']) . '</pre></div>';
    } else {
        $files = (array)glob(XC_DIR . '/reports/*.php'); rsort($files);
        $je = rd('jserr', array()); uasort($je, function ($a, $b) { return $b['last'] - $a['last']; });
        echo '<h1>Xatolar</h1><div class="panel"><div class="ph">Menyu xatolari (avtomatik yig\'iladi) <form method="post" class="inl r">' . csrf_in() . '<input type="hidden" name="act" value="jserr_clear"><button class="lnk">Tozalash</button></form></div><table class="list"><tr><th>Xato</th><th>Joyi</th><th>Necha marta</th><th>Versiya</th><th>Oxirgi</th></tr>';
        foreach (array_slice($je, 0, 50, true) as $e) echo '<tr><td>' . h($e['msg']) . '</td><td class="mono mut">' . h($e['src']) . ':' . (int)$e['line'] . '</td><td><b>' . (int)$e['n'] . '</b></td><td>' . h($e['ver']) . '</td><td>' . ago($e['last']) . '</td></tr>';
        if (!$je) echo '<tr><td colspan="5" class="mut">Xato yo\'q ✓</td></tr>';
        echo '</table></div>';
        echo '<div class="panel"><div class="ph">O\'yinchilar yuborgan konsol loglari</div><table class="list"><tr><th>Sana</th><th>Kimdan</th><th>Versiya</th><th>Hajm</th><th></th></tr>';
        foreach (array_slice($files, 0, 200) as $f) { $id = basename($f, '.php'); $r = rd('reports/' . $id, array());
            echo '<tr><td>' . dt(isset($r['t']) ? $r['t'] : 0) . '</td><td>' . h(isset($r['who']) ? $r['who'] : '') . '</td><td>' . h(isset($r['ver']) ? $r['ver'] : '') . '</td><td>' . size_h(filesize($f)) . '</td>'
                . '<td class="r"><a class="lnk" href="?p=report&id=' . urlencode($id) . '">◉ Ko\'rish</a> <form method="post" class="inl">' . csrf_in() . '<input type="hidden" name="act" value="rep_del"><input type="hidden" name="id" value="' . h($id) . '"><button class="lnk red">O\'chirish</button></form></td></tr>'; }
        if (!$files) echo '<tr><td colspan="5" class="mut">Xabar yo\'q - o\'yinchilar Sozlamalar > Tizim > "Xatolik haqida xabar" orqali yuboradi</td></tr>';
        echo '</table></div>';
    }
}

/* ===== PAKETLAR ===== */
if ($P === 'packs') {
    @mkdir(PACKS_DIR, 0755, true);
    $id = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', g('id')));
    $files_of = function ($dir, $rel = '') use (&$files_of) { $o = array(); foreach ((array)@scandir($dir) as $f) { if ($f === '.' || $f === '..' || $f === '') continue; if (is_dir("$dir/$f")) $o = array_merge($o, $files_of("$dir/$f", $rel . $f . '/')); else $o[] = array($rel . $f, filesize("$dir/$f")); } return $o; };
    echo '<h1>Paketlar</h1><div class="mut" style="margin:-8px 0 16px">Paketdagi fayllar o\'yinchi menyuda (Sozlamalar > Kontent) yoqqanda XCLauncher.exe orqali o\'yin papkasiga o\'rnatiladi. Ovozlar, modellar, NextClient yangilanishi va boshqalar.</div><div class="grid2"><div class="panel"><div class="ph">Paketlar ro\'yxati</div><table class="list">';
    foreach ((array)@scandir(PACKS_DIR) as $p) { if (!preg_match('/^[a-z0-9_\-]+$/', $p) || !is_dir(PACKS_DIR . "/$p/files")) continue;
        $m = json_decode((string)@file_get_contents(PACKS_DIR . "/$p/pack.json"), true); $fl = $files_of(PACKS_DIR . "/$p/files"); $sz = 0; foreach ($fl as $x) $sz += $x[1];
        echo '<tr class="' . ($p === $id ? 'sel' : '') . '"><td><a href="?p=packs&id=' . $p . '"><b>' . h(isset($m['name']) ? $m['name'] : $p) . '</b></a><br><small class="mut">' . h($p) . ' · ' . count($fl) . ' fayl · ' . size_h($sz) . '</small></td></tr>'; }
    echo '</table><div class="ph" style="margin-top:16px">Yangi paket</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="pack_new"><input name="id" placeholder="paket_id (masalan sound_pro)"><input name="name" placeholder="Nomi (menyuda ko\'rinadi)"><input name="desc" placeholder="Qisqacha tavsif"><button class="btn red">Yaratish</button></form></div>';
    if ($id !== '' && is_dir(PACKS_DIR . "/$id")) {
        $fl = $files_of(PACKS_DIR . "/$id/files");
        echo '<div class="panel"><div class="ph">' . h($id) . ' — fayllar</div><form method="post" enctype="multipart/form-data" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="pack_up"><input type="hidden" name="id" value="' . h($id) . '">'
            . '<input name="path" placeholder="O\'yin papkasidagi yo\'li: cstrike/sound/weapons/ak47-1.wav"><input type="file" name="f"><button class="btn red">Yuklash</button>'
            . '<div class="mut small">Bitta fayl hajmi chegarasi: ' . h(ini_get('upload_max_filesize')) . '. Katta fayllarni FastPanel orqali mmb/packs/' . h($id) . '/files/ ga yuklang.</div></form><table class="list">';
        foreach ($fl as $x) echo '<tr><td class="mono">' . h($x[0]) . '</td><td>' . size_h($x[1]) . '</td><td class="r"><form method="post" class="inl">' . csrf_in() . '<input type="hidden" name="act" value="pack_rm"><input type="hidden" name="id" value="' . h($id) . '"><input type="hidden" name="path" value="' . h($x[0]) . '"><button class="lnk red">O\'chirish</button></form></td></tr>';
        if (!$fl) echo '<tr><td class="mut">Hali fayl yo\'q</td></tr>';
        $pm = json_decode((string)@file_get_contents(PACKS_DIR . "/$id/pack.json"), true); $pall = !empty($pm['all']); $pv = isset($pm['ver']) ? (int)$pm['ver'] : 1;
        $pb = function ($do, $t, $cls) use ($id) { return '<form method="post" class="inl">' . csrf_in() . '<input type="hidden" name="act" value="pack_all"><input type="hidden" name="id" value="' . h($id) . '"><input type="hidden" name="do" value="' . $do . '"><button class="btn ' . $cls . '">' . $t . '</button></form> '; };
        echo '</table><div class="ph" style="margin-top:16px">Kimga o\'rnatiladi</div>'
            . ($pall ? '<p><b style="color:#3fb950">HAMMA o\'yinchilarga</b> · versiya ' . $pv . '</p>' . $pb('bump', 'Fayllarni yangiladim - hammaga qayta tarqatish', 'red') . $pb('off', 'Majburiy emas qilish', 'out')
                     : '<p class="mut">Faqat menyuda (Sozlamalar > Kontent) o\'zi yoqqanlarga.</p>' . $pb('on', 'Hamma o\'yinchilarga o\'rnatish', 'red'))
            . '<div class="mut small" style="margin-top:6px">Sborka yangilanishi: fayllarni shu paketga yuklang → "Hamma o\'yinchilarga" → keyin har o\'zgartirganda "qayta tarqatish". O\'yinchi XCLauncher.exe ni ochganda yuklab oladi; paket o\'chirilsa asl fayllar qaytariladi.</div>'
            . '<form method="post" onsubmit="return confirm(\'Paket butunlay o\\\'chirilsinmi?\')" style="margin-top:12px">' . csrf_in() . '<input type="hidden" name="act" value="pack_del"><input type="hidden" name="id" value="' . h($id) . '"><button class="btn out">Paketni o\'chirish</button></form></div>';
    } else echo '<div class="panel mut">Chapdan paketni tanlang yoki yangisini yarating.</div>';
    echo '</div>';
}

/* ===== YANGILANISHLAR ===== */
if ($P === 'upd') {
    $cfg = rel_rd('release', array()); $hist = rel_rd('rel_hist', array());
    $vers = array(); foreach (all_of('dev') as $o) { $k = isset($o['ver']) && $o['ver'] !== '' ? $o['ver'] : "noma'lum"; $vers[$k] = (isset($vers[$k]) ? $vers[$k] : 0) + 1; } arsort($vers);
    echo '<h1>Yangilanishlar</h1><div class="mut" style="margin:-8px 0 16px">XCLauncher.exe har ochilganda shu yerdan so\'raydi va yangi build bo\'lsa o\'zgargan fayllarni (XCLauncher.exe, dizayn xc_theme) o\'zi yuklab oladi.'
        . ' Yangi build: GitHub Actions → "X CLIENT CS 1.6 PC" → Run workflow (stable). O\'yin fayllari (sborka) uchun - <a href="?p=packs">Paketlar</a> → "Hamma o\'yinchilarga".</div>'
        . '<form method="post" style="margin-bottom:12px">' . csrf_in() . '<input type="hidden" name="act" value="rel_check"><button class="btn">GitHub\'ni hozir tekshirish</button></form><div class="grid2">';
    foreach (array('stable' => 'Stable (hamma)', 'beta' => 'Beta (sinov)') as $ch => $title) {
        $l = rel_latest($ch); $cur = rel_current($ch); $r = isset($cfg[$ch]) ? $cfg[$ch] : array(); $mode = isset($r['mode']) ? $r['mode'] : 'auto';
        $opt = function ($v, $t) use ($mode) { return '<option value="' . $v . '"' . ($mode === $v ? ' selected' : '') . '>' . $t . '</option>'; };
        echo '<div class="panel"><div class="ph">' . $title . '</div>'
            . '<div class="kv"><span>GitHub\'dagi oxirgi build</span><b>' . ($l ? $l['build'] . ' · v' . h($l['version']) . ' · ' . dt($l['date']) : '— (GitHub javob bermadi)') . '</b></div>'
            . '<div class="kv"><span>O\'yinchilarga berilmoqda</span><b>' . ($cur['build'] ? 'build ' . $cur['build'] . ' · v' . h($cur['version']) : ($mode === 'pause' ? 'to\'xtatilgan' : '—')) . '</b></div>'
            . '<form method="post" class="frm" style="margin-top:10px">' . csrf_in() . '<input type="hidden" name="act" value="rel_save"><input type="hidden" name="ch" value="' . $ch . '">'
            . '<label>Rejim</label><select name="mode">' . $opt('auto', 'Avto - GitHub\'dagi oxirgisi darhol hammaga') . $opt('manual', 'Qo\'lda - tanlangan build (pastdan)') . $opt('pause', 'To\'xtatish - hech kim yangilanmaydi') . '</select>'
            . '<label>Majburiy minimal build (bundan eski bo\'lsa, "Avto yangilash" o\'chiq bo\'lsa ham yangilanadi; 0 = yo\'q)</label><input name="min" type="number" min="0" value="' . (isset($r['min']) ? (int)$r['min'] : 0) . '">'
            . '<label>Ochilishda xabar oynasi (bo\'sh = yo\'q; har ochilganda chiqadi)</label><input name="msg" value="' . h(isset($r['msg']) ? $r['msg'] : '') . '" maxlength="200">'
            . '<button class="btn red">Saqlash</button></form></div>';
    }
    echo '</div><div class="grid2"><div class="panel"><div class="ph">Buildlar tarixi (orqaga qaytarish)</div><table class="list"><tr><th>Build</th><th>Versiya</th><th>Vetka</th><th>Sana</th><th></th></tr>';
    foreach ($hist as $b => $x) {
        echo '<tr><td><b>' . (int)$b . '</b></td><td>v' . h($x['version']) . '</td><td>' . h($x['ch']) . '</td><td>' . dt($x['date']) . '</td><td class="r">';
        foreach (array('stable', 'beta') as $ch) echo '<form method="post" class="inl" onsubmit="return confirm(\'' . $ch . ' o\\\'yinchilariga build ' . (int)$b . ' berilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="rel_pin"><input type="hidden" name="ch" value="' . $ch . '"><input type="hidden" name="build" value="' . (int)$b . '"><button class="lnk">→ ' . $ch . '</button></form> ';
        echo '</td></tr>';
    }
    if (!$hist) echo '<tr><td colspan="5" class="mut">Hali yo\'q - GitHub\'da build bo\'lganda shu yerda paydo bo\'ladi</td></tr>';
    echo '</table></div><div class="panel"><div class="ph">O\'yinchilardagi versiyalar</div>' . pie($vers) . '</div></div>';
    $wn = rd('whatsnew', null);
    echo '<div class="panel"><div class="ph">"Nima yangi" oynasi</div><div class="mut small" style="margin-bottom:8px">Yangilanishdan keyin har o\'yinchining menyusida bir marta chiqadi. Har qatorga bitta yangilik. Bo\'sh qoldirib saqlasangiz - o\'chadi.</div>'
        . '<form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="wn_save"><div class="row"><input name="title" value="' . h($wn ? $wn['title'] : '') . '" placeholder="Sarlavha (masalan: X CLIENT yangilandi!)"><input name="ver" value="' . h($wn ? $wn['ver'] : '') . '" placeholder="Versiya (masalan: v1.0.46)"></div>'
        . '<textarea name="items" rows="7" placeholder="Menyu ovozlari qo\'shildi&#10;Pritsel eng kichik o\'lchami (x1)&#10;Kunlik vazifalar va XP">' . h($wn ? implode("\n", $wn['items']) : '') . '</textarea><label class="chk"><input type="checkbox" name="to_tg" value="1"> Telegram botga ham yuborilsin (akkaunt ulaganlar va xclient.uz obunachilari)</label><button class="btn red">Saqlash va tarqatish</button>'
        . ($wn ? ' <span class="mut small">Oxirgi: ' . dt($wn['t']) . '</span>' : '') . '</form></div>';
}

/* bot e'lonlari kimga boradi: akkaunt ulagan (eslatmani o'chirmagan) o'yinchilar + xclient.uz dan obuna bo'lganlar */
function tg_bc_ids() {
    $ids = array(); foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = rd('users/' . basename($f, '.php'), null); if ($x && !empty($x['tgid']) && empty($x['tgoff'])) $ids[] = (string)$x['tgid']; }
    foreach (array_keys((array)rd('tgsubs', array())) as $c) $ids[] = (string)$c;
    return array_values(array_unique($ids));
}
/* ===== TELEGRAM ===== */
/* ===== STATISTIKA: o'yinchilar jang statistikasi, serverlar, klanlar ===== */
if ($P === 'stats') {
    $users = all_of('users'); $wk = date('o-W'); $all = array(); $week = array(); $srv = array(); $wpn = array(); $tk = 0; $tt = 0;
    foreach ($users as $u) {
        $st = isset($u['st']) ? $u['st'] : array(); if (empty($st['g'])) continue;
        $all[] = array($u['name'], $u['login'], (int)$st['k'], (int)$st['d'], (int)$st['g'], (int)$st['t'], isset($u['clan']['tag']) ? $u['clan']['tag'] : '');
        if (isset($u['wkkid']) && $u['wkkid'] === $wk && !empty($u['wkk'])) $week[] = array($u['name'], (int)$u['wkk']);
        $tk += (int)$st['k']; $tt += (int)$st['t'];
        foreach ((array)@$st['srv'] as $ip => $x) { if (!isset($srv[$ip])) $srv[$ip] = array('n' => '', 'k' => 0, 't' => 0, 'p' => 0); $srv[$ip]['k'] += $x['k']; $srv[$ip]['t'] += $x['t']; $srv[$ip]['p']++; if (!empty($x['n'])) $srv[$ip]['n'] = $x['n']; }
        foreach ((array)@$st['wpn'] as $w => $c) $wpn[$w] = (isset($wpn[$w]) ? $wpn[$w] : 0) + $c;
    }
    usort($all, function ($a, $b) { return $b[2] - $a[2]; }); usort($week, function ($a, $b) { return $b[1] - $a[1]; });
    uasort($srv, function ($a, $b) { return $b['t'] - $a['t']; }); arsort($wpn);
    $ch = rd('champ', array());
    echo '<h1>Statistika</h1><div class="cards"><div class="card xc"><b>' . count($all) . '</b><span class="ct">Statistikasi bor o\'yinchilar</span></div><div class="card"><b>' . $tk . '</b><span class="ct">Jami kill</span></div>'
        . '<div class="card"><b>' . round($tt / 3600) . '</b><span class="ct">O\'ynalgan soat</span></div><div class="card"><b>' . count((array)glob(XC_DIR . '/clans/*.php')) . '</b><span class="ct">Klanlar</span></div>'
        . '<div class="card"><b>' . h(!empty($ch['name']) ? $ch['name'] : '—') . '</b><span class="ct">O\'tgan hafta chempioni' . (!empty($ch['k']) ? ' · ' . (int)$ch['k'] . ' kill' : '') . '</span></div></div>';
    echo '<div class="grid2"><div class="panel"><div class="ph">Eng ko\'p kill (hamma vaqt)</div><table class="list"><tr><th>#</th><th>O\'yinchi</th><th>Kill</th><th>O\'lim</th><th>K/D</th><th>O\'yin</th><th>Soat</th></tr>';
    foreach (array_slice($all, 0, 25) as $i => $r) echo '<tr><td>' . ($i + 1) . '</td><td>' . ($r[6] ? '<b>[' . h($r[6]) . ']</b> ' : '') . h($r[0]) . ' <span class="mut">@' . h($r[1]) . '</span></td><td>' . $r[2] . '</td><td>' . $r[3] . '</td><td>' . ($r[3] ? round($r[2] / $r[3], 2) : $r[2]) . '</td><td>' . $r[4] . '</td><td>' . round($r[5] / 3600, 1) . '</td></tr>';
    echo '</table></div><div class="panel"><div class="ph">Shu hafta qotillari</div><table class="list">';
    foreach (array_slice($week, 0, 15) as $i => $r) echo '<tr><td>' . ($i + 1) . '</td><td>' . h($r[0]) . '</td><td>' . $r[1] . ' kill</td></tr>';
    if (!$week) echo '<tr><td class="mut">Hali yo\'q</td></tr>';
    echo '</table><div class="ph" style="margin-top:14px">Qurollar</div><table class="list">';
    foreach (array_slice($wpn, 0, 10, true) as $w => $c) echo '<tr><td>' . h($w) . '</td><td>' . $c . '</td></tr>';
    echo '</table></div></div><div class="panel"><div class="ph">Eng ko\'p o\'ynalgan serverlar (X CLIENT akkauntlari)</div><table class="list"><tr><th>Server</th><th>O\'yinchilar</th><th>Kill</th><th>Soat</th></tr>';
    foreach (array_slice($srv, 0, 20, true) as $ip => $x) echo '<tr><td>' . h($x['n'] && $x['n'] !== $ip ? $x['n'] : '') . ' <span class="mono mut">' . h($ip) . '</span></td><td>' . $x['p'] . '</td><td>' . $x['k'] . '</td><td>' . round($x['t'] / 3600, 1) . '</td></tr>';
    echo '</table></div>';
    $cl = all_of('clans');
    if ($cl) { echo '<div class="panel"><div class="ph">Klanlar</div><table class="list"><tr><th>Teg</th><th>Nomi</th><th>A\'zolar</th><th>Boshliq</th></tr>'; foreach ($cl as $c) echo '<tr><td><b>[' . h($c['tag']) . ']</b></td><td>' . h($c['name']) . '</td><td>' . count($c['members']) . '</td><td>' . h($c['owner']) . '</td></tr>'; echo '</table></div>'; }
}

/* ===== REKLAMA: X CLIENT menyusidagi TOP ro'yxatining eng tepasiga server (muddatli) ===== */
if ($P === 'promo') {
    echo '<h1>Reklama joylari</h1><div class="grid2"><div class="panel"><div class="ph">Server qo\'shish</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="promo_add">'
        . '<label>Server manzili</label><input name="ip" placeholder="1.2.3.4:27015"><label>Nomi (bo\'sh bo\'lsa - serverning o\'z nomi)</label><input name="title" maxlength="60">'
        . '<label>Necha kunga</label><input name="days" type="number" min="1" max="365" value="30"><label>Izoh (faqat siz ko\'rasiz: kim to\'ladi, qancha)</label><input name="note" maxlength="100">'
        . '<button class="btn red">Qo\'shish</button></form></div><div class="panel"><div class="ph">Qanday ishlaydi</div><div class="mut small">Qo\'shilgan server X CLIENT menyusida "TOP serverlar" ro\'yxatining eng tepasida ★ belgisi bilan chiqadi va "Tezkor o\'yin" uni birinchi tanlaydi. Muddat tugasa - o\'zi yo\'qoladi. Server egalaridan shu joy uchun to\'lov olishingiz mumkin.</div></div></div>';
    echo '<div class="panel"><div class="ph">Hozirgi reklamalar</div><table class="list"><tr><th>Server</th><th>Nomi</th><th>Tugaydi</th><th>Izoh</th><th></th></tr>';
    $l = rd('promo', array());
    foreach ($l as $x) { $act = $x['until'] > time(); echo '<tr' . ($act ? '' : ' class="mut"') . '><td class="mono">' . h($x['ip']) . '</td><td>' . h($x['title']) . '</td><td>' . dt($x['until']) . ($act ? ' <span class="mut">(' . ceil(($x['until'] - time()) / 86400) . ' kun)</span>' : ' — tugagan') . '</td><td>' . h(@$x['note']) . '</td><td class="r"><form method="post" class="inl">' . csrf_in() . '<input type="hidden" name="act" value="promo_del"><input type="hidden" name="ip" value="' . h($x['ip']) . '"><button class="lnk red">O\'chirish</button></form></td></tr>'; }
    if (!$l) echo '<tr><td class="mut">Hozircha yo\'q</td></tr>';
    echo '</table></div>';
}

/* ===== KETGANLAR: kim qancha vaqtdan beri kirmayapti, haftalar bo'yicha kelgan/ketgan, o'chirish sabablari ===== */
if ($P === 'churn') {
    $now = time(); $D = 86400;
    $grp = function ($list) use ($now, $D) { $r = array(0, 0, 0, 0); foreach ($list as $o) { $s = isset($o['seen']) ? (int)$o['seen'] : (isset($o['first']) ? (int)$o['first'] : 0); $a = $now - $s; $r[$a < 7 * $D ? 0 : ($a < 14 * $D ? 1 : ($a < 30 * $D ? 2 : 3))]++; } return $r; };
    $devs = all_of('dev'); $ncs = all_of('nc'); $users = all_of('users');
    $gx = $grp($devs); $gn = $grp($ncs); $gu = $grp($users);
    $ser = array(); $lnew = array(); $lgone = array(); $lback = array();
    for ($w = 11; $w >= 0; $w--) {                       // har hafta: yangi kelganlar va o'sha hafta oxirgi marta ko'ringanlar (keyin 7+ kun kirmagan)
        $a = $now - ($w + 1) * 7 * $D; $b = $now - $w * 7 * $D; $nn = 0; $gg = 0;
        foreach (array_merge($devs, $ncs) as $o) {
            $f = isset($o['first']) ? (int)$o['first'] : 0; $s = isset($o['seen']) ? (int)$o['seen'] : $f;
            if ($f >= $a && $f < $b) $nn++;
            if ($s >= $a && $s < $b && $now - $s >= 7 * $D) $gg++;
        }
        $ser[] = array('l' => date('d.m', $a)); $lnew[] = $nn; $lgone[] = $gg;
    }
    $row = function ($t, $g) { $tot = max(1, array_sum($g)); return '<tr><td>' . $t . '</td><td><b>' . $g[0] . '</b></td><td>' . $g[1] . '</td><td>' . $g[2] . '</td><td class="red">' . $g[3] . '</td><td>' . round(100 * ($g[1] + $g[2] + $g[3]) / $tot) . '%</td></tr>'; };
    echo '<h1>Ketganlar</h1><div class="cards"><div class="card xc"><b>' . ($gx[0] + $gn[0]) . '</b><span class="ct">Faol (7 kun ichida kirgan)</span></div><div class="card"><b>' . ($gx[1] + $gn[1] + $gx[2] + $gn[2]) . '</b><span class="ct">1-4 hafta kirmagan (hali qaytarsa bo\'ladi)</span></div><div class="card"><b>' . ($gx[3] + $gn[3]) . '</b><span class="ct">30+ kun kirmagan (ketgan)</span></div></div>';
    echo '<div class="panel"><div class="ph">Haftalar bo\'yicha: yangi kelganlar va ketganlar</div>' . line_chart($ser, array(array('Yangi', '#3fbfb0', $lnew), array('Ketgan', '#e5484d', $lgone))) . '<div class="mut small">"Ketgan" - shu haftada oxirgi marta ko\'rinib, keyin 7 kundan ko\'p kirmagan kompyuterlar. Qizil chiziq ko\'tarilsa - o\'sha haftadagi yangilanishni tekshiring.</div></div>';
    echo '<div class="grid2"><div class="panel"><div class="ph">Oxirgi kirish</div><table class="list"><tr><th></th><th>7 kun ichida</th><th>1-2 hafta</th><th>2-4 hafta</th><th>30+ kun</th><th>Kirmayapti</th></tr>'
        . $row('X CLIENT kompyuterlar', $gx) . $row('NextClient (menyu)', $gn) . $row('Akkauntlar', $gu) . '</table>'
        . '<div class="mut small" style="margin-top:8px">Menyudagi "Sizni sog\'indik" tugmasi do\'stlarga 3+ kun kirmaganlarni chaqirishga imkon beradi.</div></div>';
    $bye = array_reverse(all_of('bye')); $why = array(); $nm = array('lag' => "Qotadi / FPS past", 'bugs' => 'Xatolar', 'menu' => 'Menyu yoqmadi', 'ads' => 'Reklama/xabar ko\'p', 'other' => 'Boshqa sborka', 'reinst' => 'Qayta o\'rnatish', 'nogame' => 'O\'ynamay qo\'ydi', 'av' => 'Antivirus');
    foreach ($bye as $b) { $k = isset($nm[$b['r']]) ? $nm[$b['r']] : 'izohsiz'; $why[$k] = (isset($why[$k]) ? $why[$k] : 0) + 1; } arsort($why);
    echo '<div class="panel"><div class="ph">Nega o\'chirishdi (' . count($bye) . ' ta javob)</div>' . pie($why) . '</div></div>';
    echo '<div class="panel"><div class="ph">O\'chirganlarning izohlari</div><table class="list"><tr><th>Sana</th><th>Sabab</th><th>Izoh</th><th>Kompyuter</th></tr>';
    $n = 0; foreach ($bye as $b) { if ($b['text'] === '' && $n > 30) continue; if (++$n > 60) break; echo '<tr><td>' . dt($b['t']) . '</td><td>' . h(isset($nm[$b['r']]) ? $nm[$b['r']] : '—') . '</td><td>' . h($b['text']) . '</td><td class="mono mut">' . h($b['d']) . '</td></tr>'; }
    if (!$bye) echo '<tr><td colspan="4" class="mut">Hali yo\'q. X CLIENT o\'chirilganda so\'rovnoma brauzerda ochiladi (yangi X-Client-Setup bilan o\'rnatilganlarda).</td></tr>';
    echo '</table></div>';
}

/* ===== MENYU VERSIYALARI: beta guruh, hammaga chiqarish, orqaga qaytarish ===== */
if ($P === 'menuver') {
    $stable = trim((string)@file_get_contents(__DIR__ . '/ver.txt')); $beta = isset($CFG['menu_beta']) ? $CFG['menu_beta'] : '';
    $rels = array(); foreach ((array)glob(__DIR__ . '/rel/*', GLOB_ONLYDIR) as $d) { $v = basename($d); if (preg_match('/^\d{6,12}$/', $v)) $rels[$v] = filemtime($d); } krsort($rels);
    $je = rd('jserr_hour', array()); $errBy = array(); foreach ($je as $k => $n) { $vv = substr($k, strpos($k, '-') + 1); $errBy[$vv] = (isset($errBy[$vv]) ? $errBy[$vv] : 0) + $n; }
    $btn = function ($act, $v, $t, $cls, $conf) { return '<form method="post" class="inl"' . ($conf ? ' onsubmit="return confirm(\'' . $conf . '\')"' : '') . '>' . csrf_in() . '<input type="hidden" name="act" value="' . $act . '"><input type="hidden" name="v" value="' . h($v) . '"><button class="btn ' . $cls . '">' . $t . '</button></form> '; };
    echo '<h1>Menyu versiyalari</h1><div class="cards"><div class="card xc"><b>v' . h($stable) . '</b><span class="ct">Hamma o\'yinchilarda (barqaror)</span></div><div class="card"><b>' . ($beta ? 'v' . h($beta) : '—') . '</b><span class="ct">Beta testerlarda</span></div></div>';
    echo '<div class="panel"><div class="ph">Qanday ishlaydi</div><ol class="help"><li>Yangi menyu zipini FastPanel orqali yuklang - u <b>rel/versiya</b> papkasiga tushadi va hali hech kimga ko\'rinmaydi.</li><li><b>Beta</b> ni bosing - faqat pastdagi beta testerlar (siz va ishonchli o\'yinchilar) ko\'radi.</li><li>1-2 kun muammo bo\'lmasa - <b>Hammaga</b> ni bosing.</li><li>Xato chiqsa - oldingi versiya yonidagi <b>Hammaga</b> ni bosing: 1 daqiqada hamma eski versiyaga qaytadi.</li></ol></div>';
    echo '<div class="panel"><div class="ph">Versiyalar</div><table class="list"><tr><th>Versiya</th><th>Yuklangan</th><th>Holat</th><th>Xatolar (48 soat)</th><th></th></tr>';
    foreach ($rels as $v => $t) {
        $v = (string)$v;                                  // massiv kaliti son bo'lib qoladi - matn bilan solishtiramiz
        $st = $v === $stable ? '<b class="gr">HAMMADA</b>' : ($v === $beta ? '<b style="color:#f5c542">BETA</b>' : '<span class="mut">-</span>');
        echo '<tr><td class="mono"><b>v' . h($v) . '</b></td><td>' . dt($t) . '</td><td>' . $st . '</td><td>' . (isset($errBy[$v]) ? '<b class="red">' . $errBy[$v] . '</b>' : '0') . '</td><td class="r">'
            . ($v !== $stable ? $btn('rel_stable', $v, ($v < $stable ? '⟲ Shunga qaytarish' : 'Hammaga'), 'red', 'v' . $v . ' hamma o\\\'yinchilarga berilsinmi?') : '')
            . ($v !== $beta && $v !== $stable ? $btn('rel_beta', $v, 'Beta', '', '') : '')
            . ($v !== $stable && $v !== $beta ? $btn('rel_del', $v, 'O\'chirish', '', 'O\\\'chirilsinmi?') : '') . '</td></tr>';
    }
    if (!$rels) echo '<tr><td colspan="5" class="mut">Hali versiya yo\'q - yangi menyu zipini yuklang</td></tr>';
    echo '</table>' . ($beta ? '<div style="margin-top:10px">' . $btn('rel_beta_off', '', 'Betani o\'chirish', '', '') . '</div>' : '') . '</div>';
    echo '<div class="panel"><div class="ph">Beta testerlar</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="beta_save">'
        . '<label>IP manzillar (har qatorga bittadan)</label><textarea name="ips" rows="3">' . h(implode("\n", isset($CFG['beta_ips']) ? $CFG['beta_ips'] : array())) . '</textarea>'
        . '<label>Kompyuter ID lari (O\'yinchilar sahifasidagi UID)</label><textarea name="pcs" rows="3">' . h(implode("\n", isset($CFG['beta_pcs']) ? $CFG['beta_pcs'] : array())) . '</textarea><button class="btn red">Saqlash</button></form>'
        . '<form method="post" style="margin-top:8px">' . csrf_in() . '<input type="hidden" name="act" value="beta_myip"><button class="btn">+ Mening hozirgi IP\'imni qo\'shish (' . h(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . ')</button></form></div>';
}

/* ===== FUNKSIYALAR: har birini alohida o'chirish ===== */
if ($P === 'feat') {
    $F = array('duel' => 'Duel', 'chest' => 'Sandiqlar', 'ring' => "Qo'ng'iroq", 'wall' => 'Profil devori', 'suggest' => "Do'st tavsiyalari", 'daily' => 'Kunlik mukofot',
        'feedback' => 'Taklif / shikoyat tugmasi', 'particles' => 'Uchqun / qor zarrachalari', 'anim' => 'Animatsiyalar (jonli ramka va h.k.)', 'holiday' => 'Bayram bezaklari', 'clicks' => 'Tugma statistikasi yig\'ish',
        'prefetch' => 'Server fayllarini oldindan yuklash (launcher, o\'yin yopilgandan keyin fonda; muammo bo\'lsa o\'chiring)');
    $cur = isset($CFG['feat']) ? $CFG['feat'] : array();
    echo '<h1>Funksiyalar</h1><div class="panel"><div class="ph">Biror funksiya muammo qilsa - butun menyuni qaytarmasdan faqat o\'shani o\'chiring</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="feat_save">';
    foreach ($F as $k => $n) echo '<label class="chk"><input type="checkbox" name="f_' . $k . '" value="1"' . ((isset($cur[$k]) ? !empty($cur[$k]) : $k !== 'prefetch') ? ' checked' : '') . '> ' . h($n) . '</label>';
    echo '<button class="btn red">Saqlash</button></form></div>';
}

/* ===== TEZLIK: har versiyada menyu ochilish vaqti va qotishlar ===== */
if ($P === 'speed') {
    $rows = array(); foreach ((array)glob(XC_DIR . '/perf/*.php') as $f) { $v = basename($f, '.php'); $x = rd('perf/' . $v, null); if ($x && $x['n']) $rows[$v] = $x; } krsort($rows);
    echo '<h1>Tezlik</h1><div class="panel"><div class="ph">Menyu tezligi versiyalar bo\'yicha</div><table class="list"><tr><th>Versiya</th><th>Sessiyalar</th><th>Ochilish (o\'rtacha)</th><th>Eng katta qotish (o\'rtacha)</th><th>Qotgan sessiyalar (&gt;0.5 s)</th><th>Menyu FPS</th><th>O\'yin ichida</th><th>Yengil menyu</th></tr>';
    foreach ($rows as $v => $x) { $bad = round(100 * $x['bad'] / $x['n']);
        echo '<tr><td class="mono"><b>v' . h($v) . '</b></td><td>' . $x['n'] . '</td><td>' . round($x['load'] / $x['n'] / 1000, 1) . ' s</td><td>' . round($x['lag'] / $x['n']) . ' ms</td><td class="' . ($bad > 15 ? 'red' : '') . '"><b>' . $bad . '%</b></td><td>' . ($x['fpsn'] ? round($x['fps'] / $x['fpsn']) : '—') . '</td><td>' . round(100 * $x['game'] / $x['n']) . '%</td><td>' . round(100 * $x['low'] / $x['n']) . '%</td></tr>'; }
    if (!$rows) echo '<tr><td colspan="8" class="mut">Hali ma\'lumot yo\'q - yangi menyu o\'yinchilarda ochilgach yig\'iladi</td></tr>';
    echo '</table><div class="mut small" style="margin-top:8px">Yangi versiyada "Qotgan sessiyalar" yoki "Ochilish" keskin oshsa - Menyu versiyalari sahifasida oldingisiga qaytaring. Menyu FPS - menyu animatsiyalari tezligi (o\'yin FPS\'ini menyu o\'qiy olmaydi).</div></div>';
}

/* ===== NATIJALAR: o'yinchilarni ushlab qolish funksiyalari foyda berdimi ===== */
if ($P === 'ret') {
    @date_default_timezone_set('Asia/Tashkent');
    $users = all_of('users'); $D = 14; $reg = array(); $rgw = array();
    for ($i = $D - 1; $i >= 0; $i--) { $k = date('Y-m-d', strtotime("-$i day")); $reg[$k] = 0; $rgw[$k] = 0; }
    $c2 = array('new' => array(0, 0), 'old' => array(0, 0));      // [ertasi kuni kelishi mumkin bo'lganlar, qaytganlar]
    foreach ($users as $u) {
        $ct = (int)@$u['created']; if (!$ct) continue; $k = date('Y-m-d', $ct);
        if (isset($reg[$k])) { $reg[$k]++; if (!empty($u['rgw'])) $rgw[$k]++; }
        if (empty($u['rgw']) || date('Y-m-d') <= date('Y-m-d', $ct + 86400)) continue;   // ertasi kuni hali tugamagan
        $c2['new'][0]++; if (!empty($u['r2']) || !empty($u['d2'])) $c2['new'][1]++;
    }
    $sum = array(); for ($i = 0; $i < $D; $i++) foreach (rd('clicks/' . date('Y-m-d', strtotime("-$i day")), array()) as $k => $n) { $p2 = explode(':', $k, 2); $kk = isset($p2[1]) ? $p2[1] : $p2[0]; $sum[$kk] = (isset($sum[$kk]) ? $sum[$kk] : 0) + $n; }
    $ck = function ($k) use ($sum) { return isset($sum[$k]) ? (int)$sum[$k] : 0; };
    $before = 0; $after = 0; $nb = 0; $na = 0;
    foreach ($reg as $k => $n) { if ($rgw[$k] > 0 || $after) { $after += $n; $na++; } else { $before += $n; $nb++; } }
    echo '<h1>Natijalar</h1><div class="grid2">';
    echo '<div class="panel"><div class="ph">Akkaunt ochish (+500 XP va sandiq sovg\'asidan oldin va keyin)</div>'
        . '<div class="big">' . ($na ? round($after / $na, 1) : 0) . ' <span class="mut small">ta/kun keyin</span> · ' . ($nb ? round($before / $nb, 1) : 0) . ' <span class="mut small">ta/kun oldin</span></div>'
        . '<table class="list"><tr><th>Kun</th><th>Yangi akkaunt</th><th>Sovg\'a bilan</th></tr>';
    foreach (array_reverse($reg, true) as $k => $n) echo '<tr><td>' . h($k) . '</td><td><b>' . $n . '</b></td><td class="mut">' . ($rgw[$k] ? $rgw[$k] : '') . '</td></tr>';
    echo '</table></div>';
    $p2r = $c2['new'][0] ? round($c2['new'][1] * 100 / $c2['new'][0]) : null;
    echo '<div class="panel"><div class="ph">Ertasi kuni qaytganlar (2-kun sandig\'i)</div>'
        . '<div class="big">' . ($p2r === null ? '—' : $p2r . '%') . '</div><div class="mut small">Sovg\'a bilan ro\'yxatdan o\'tgan ' . $c2['new'][0] . ' kishidan ' . $c2['new'][1] . ' tasi ertasi kuni ham kirdi. 40% dan yuqori - yaxshi natija.</div>'
        . '<div class="ph" style="margin-top:18px">Menyuda (oxirgi ' . $D . ' kun)</div><table class="list">';
    foreach (array(array('regoffer', "O'yindan keyingi \"Akkaunt oching\" taklifi bosildi"), array('trreg', 'Tanishtiruvdan akkaunt ochishga o\'tdi'), array('trnext', 'Tanishtiruv: "Keyingi" bosildi'), array('trskip', "Tanishtiruv o'tkazib yuborildi"), array('login', 'Kirish / ro\'yxatdan o\'tish oynasi ochildi'), array('nolaunch', "O'yin X CLIENT'siz ochildi (ogohlantirish ko'rsatildi)")) as $r)
        echo '<tr><td>' . h($r[1]) . '</td><td><b>' . $ck($r[0]) . '</b></td></tr>';
    echo '</table></div></div>';
    $bye = all_of('bye'); $w = array(); $nm = array('lag' => "Qotadi / FPS past", 'bugs' => 'Xatolar', 'menu' => 'Menyu yoqmadi', 'ads' => 'Reklama/xabar ko\'p', 'other' => 'Boshqa sborka', 'reinst' => 'Qayta o\'rnatish', 'nogame' => 'O\'ynamay qo\'ydi', 'av' => 'Antivirus');
    foreach ($bye as $b) if ((int)@$b['t'] > time() - 7 * 86400) { $k = isset($nm[$b['r']]) ? $nm[$b['r']] : 'izohsiz'; $w[$k] = (isset($w[$k]) ? $w[$k] : 0) + 1; }
    arsort($w);
    echo '<div class="panel"><div class="ph">Nega o\'chirishdi - oxirgi 7 kun (' . array_sum($w) . ' ta javob)</div>' . ($w ? pie($w) : '<div class="mut">Bu hafta javob yo\'q</div>') . '</div>';
    echo '<div class="mut small">Ertasi kuni qaytish yangi menyu (10200200+) ishlay boshlagan kundan hisoblanadi. Tugmalar soni menyu yuborgan statistikadan.</div>';
}

/* ===== MUAMMOLAR: o'rnatish, internet, menyu ochilishi - nechta kompyuterda (14 kun). Launcher 1.0.118+, menyu 10202500+ ===== */
if ($P === 'prob') {
    @date_default_timezone_set('Asia/Tashkent'); $D = 14;
    $nm = array('dl_net' => "O'rnatish: CS 1.6 yuklanmadi (internet sekin/uzildi)", 'dl_disk' => "O'rnatish: diskda joy yo'q", 'dl_perm' => "O'rnatish: papkaga yozib bo'lmadi (ruxsat/antivirus)",
        'av_del' => "O'rnatish: antivirus yuklangan faylni o'chirdi", 'setup_no' => "O'rnatish: Windows ruxsatiga \"Yo'q\" bosildi", 'setup_fail' => "O'rnatish: o'rnatuvchi ishlamadi (inno= kodi tafsilotda)",
        'net_slow' => "Launcher: internet sekin - yangilanishsiz ochildi", 'menu_wd' => "Menyu: 20 s da ochilmadi, o'zi qayta yuklandi", 'menu_lite' => "(Ma'lumot, xato emas) Menyu: kuchsiz kompyuter - yengil rejim",
        'hitch' => "O'yin paytida qotish (serverga kirgandan keyin soniya: ms)", 'dl_mirror' => "O'rnatish: cssborka.uz ishlamadi - zaxira manzildan yuklandi", 'demo_hl' => "Demo klassik dvigatelda (hl.exe) ko'rildi", 'res_mm' => "Ekran: tanlangan o'lcham o'yinda qo'llanmadi", 'res_ok' => "Ekran: tanlangan o'lcham (4:3/16:10) o'yinda ishladi", 'demo_dbg' => "Demo: ko'rish jarayoni (diagnostika)", 'demo_bar' => "Demo: launcher paneli (diagnostika)",  'nc_api' => "Demo: NextClient API ro'yxati (diagnostika)", 'res_stx' => "Ekran: 4:3 yon qora chiziqlar olib tashlandi (cho'zish, r=0 - muvaffaqiyatli)", 'join_stuck' => "Server: kirishda 60 s+ yuklanish (qotdi)", 'classic' => "O'yinchi eski launcherni tanladi (o'yin X CLIENT menyusisiz qayta ochildi)", 'classic_back' => "O'yinchi eski launcherdan yangi launcherga qaytdi", 'pman_fix' => "O'yinda cl_dlls/particleman.dll yo'q edi (serverga kirishda 'Bad file') - valve nusxasidan qo'yildi", 'netmon' => "Lag aniqlagich: o'yin yakunida lag qayerda bo'lgani (router/Wi-Fi, internet, server) va Wi-Fi qidiruvi to'xtatildimi", 'tb_fix' => "O'yin oynasi monitor burchagidan siljigan edi (pusk paneli ko'rinardi) - launcher joyiga qo'ydi", 'join_slow' => "Server: kirish 40 s+ davom etdi", 'join_fail' => "Server: yuklanishda chiqib ketdi", 'mob_crash' => "Telefon: yiqildi", 'mob_anr' => "Telefon: qotib qoldi (ANR)", 'mob_lowmem' => "Telefon: xotira yetmadi", 'mob_join' => "Telefon: serverga kira olmadi", 'mob_rc' => "Telefon: valve.rc da stuffcmds yo'q edi (serverga bosilsa main menyuda qolardi) - tuzatildi", 'mob_upd' => "Telefon: ilova yangilanmadi", 'vc_ok' => "Visual C++: launcher o'zi o'rnatdi", 'vc_fail' => "Visual C++: avtomatik o'rnatilmadi", 'vc_deny' => "Visual C++: o'yinchi ruxsat bermadi", 'mob_lite' => "Telefon: kuchsiz - yengil grafika o'zi yoqildi", 'bind_fix' => "Tugmalar: yo'qolgan otish/yurish tugmasi asliga qaytarildi", 'start_aff' => "O'yin ochilmadi - 4 yadroda qayta ochilmoqda", 'aff_ok' => "O'yin 4 yadroda ochildi (ko'p yadroli muammo tuzaldi)", 'appinit' => "Kompyuterda AppInit_DLLs (majburiy DLL) bor - o'yin usiz ochildi", 't0_fix' => "O'yin ochilmadi (0xc0000005) - tier0.dll tuzatildi, qayta ochildi", 'tls12_on' => "Windows 7: yangilanish uchun TLS 1.2 yoqildi", 'prefetch' => "Server fayllari oldindan yuklandi (serverga tez kirish)", 'mob_scope' => "Telefon: snayper prizmasi rasmlari yo'q/buzuq edi - tiklandi", 'offline' => "O'rnatish: oflayn paketdan (internetsiz)", 'gpu_nodrv' => "O'yin: videokarta drayveri o'rnatilmagan",
        'safe_mode' => "O'yin: 3 marta ketma-ket yiqildi - xavfsiz rejimda ochildi", 'autover' => "O'yin: yiqilishdan keyin fayllar avtomatik tekshirildi", 'start_fail' => "O'yin: ochilishda yiqildi (0xc0000005)", 'game_crash' => "O'yin: o'ynab turganda yiqildi", 'proc_fail' => "O'yin: ochib bo'lmadi (fayl yo'q / antivirus to'sdi)", 'launch_err' => "Launcher: xato oynasi ko'rsatildi", 'elev_fixed' => "O'yin: «administrator sifatida» belgisi olib tashlandi - ochildi", 'elev_uac' => "O'yin: administrator ruxsati (UAC) bilan ochildi", 'smart_fix' => "Aqlli tuzatish: o'yinchiga aniq yo'l-yo'riq ko'rsatildi (1 Intel, 2 NVIDIA, 3 AMD drayver, 4 overlay, 5 antivirus, 6 o'yin fayli, 7 Win7 SP1, 8 Win7 tizim fayllari)", 'upd_fail' => "Launcher: yangilanmadi (fayllar ro'yxati yoki fayl yuklanmadi) - tafsilotda qaysi fayl", 'dl_short' => "CS 1.6 o'rnatuvchisi chala yuklandi", 'ram_low' => "O'yin oldidan bo'sh xotira kam");
    $days = array(); $sum = array();
    for ($i = 0; $i < $D; $i++) { $k = date('Y-m-d', strtotime("-$i day")); $x = rd('probs/' . $k, array()); $dd = rd('daily/' . $k, array()); $days[$k] = array('x' => $x, 'd' => isset($dd['d']) ? count($dd['d']) : 0);
        foreach ($x as $t => $ids) $sum[$t] = (isset($sum[$t]) ? $sum[$t] : 0) + count($ids); }
    arsort($sum);
    echo '<h1>Muammolar</h1><div class="panel"><div class="ph">Oxirgi ' . $D . ' kun - nechta kompyuterda bo\'ldi (eng ko\'pi tepada)</div><table class="list"><tr><th>Muammo</th><th>Kompyuterlar</th></tr>';
    foreach ($sum as $t => $n) echo '<tr><td>' . h(isset($nm[$t]) ? $nm[$t] : $t) . '</td><td><b>' . $n . '</b></td></tr>';
    if (!$sum) echo '<tr><td class="mut" colspan="2">Hali muammo yozilmagan (launcher 1.0.118 va menyu 10202500 dan boshlab yig\'iladi)</td></tr>';
    echo '</table></div><div class="panel"><div class="ph">Kunlar bo\'yicha</div><table class="list"><tr><th>Kun</th><th>Launcher ochganlar</th>';
    $ks = array_keys($nm); foreach ($ks as $t) echo '<th class="small">' . h(preg_replace('/^[^:]+: /', '', $nm[$t])) . '</th>';
    echo '</tr>';
    foreach ($days as $k => $r) { echo '<tr><td>' . h($k) . '</td><td><b>' . $r['d'] . '</b></td>'; foreach ($ks as $t) { $n = isset($r['x'][$t]) ? count($r['x'][$t]) : 0; echo '<td' . ($n ? ' class="red"' : ' class="mut"') . '>' . ($n ? $n : '·') . '</td>'; } echo '</tr>'; }
    echo '</table><div class="mut small" style="margin-top:8px">O\'yin yiqilishlari - «Yiqilishlar» sahifasida. Menyu JavaScript xatolari - «Xatolar» sahifasida.</div></div>';
    $dx = array_reverse(rd('probs_x', array()));
    echo '<div class="panel"><div class="ph">Tafsilotlar - har bir muammo: sababi va kompyuter holati (oxirgi 30)</div><table class="list"><tr><th>Vaqt</th><th>Kompyuter</th><th>Versiya</th><th>Muammo</th><th>Tafsilot</th></tr>';
    foreach (array_slice($dx, 0, 30) as $r) echo '<tr><td>' . dt($r['t']) . '</td><td><a href="?p=player&id=' . h($r['d']) . '">' . h(substr($r['d'], 0, 10)) . '</a></td><td>' . h($r['v']) . '</td><td>' . h(isset($nm[$r['k']]) ? $nm[$r['k']] : $r['k']) . (!empty($r['n']) && $r['n'] > 1 ? ' <b class="red">x' . (int)$r['n'] . '</b>' : '') . '</td><td class="mono small" style="white-space:normal;word-break:break-all;max-width:620px">' . h(str_replace(' | ', "\n", $r['x'])) . '</td></tr>';
    if (!$dx) echo '<tr><td class="mut" colspan="5">Hali yo\'q - launcher 1.0.122 dan boshlab yig\'iladi</td></tr>';
    echo '</table><div class="mut small" style="margin-top:8px">mod= - yiqilgan fayl (masalan ig4icd32.dll - Intel videokarta drayveri, nvoglv32.dll - NVIDIA, atioglxx.dll - AMD, hw.dll - o\'yin dvigateli). noevent - Windows hech narsa yozmagan.</div></div>';
    $rk = rd('repkey', null);
    echo '<div class="panel"><div class="ph">Claude uchun o\'qish kaliti</div><div class="mut small" style="margin-bottom:8px">Bu kalit bilan faqat shu sahifadagi ma\'lumotni o\'qish mumkin - hech narsani o\'zgartirib bo\'lmaydi. Kalitni chatga yozmang: Claude ko\'rsatgan himoyalangan oynaga kiriting.</div>'
        . ($rk ? '<div style="margin-bottom:8px">Kalit faol (yaratilgan: ' . dt($rk['t']) . ')</div>' : '<div class="mut" style="margin-bottom:8px">Kalit yo\'q</div>')
        . '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="act" value="repkey_new"><button class="btn">' . ($rk ? 'Yangi kalit (eskisi o\'chadi)' : 'Kalit yaratish') . '</button></form> '
        . ($rk ? '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="act" value="repkey_del"><button class="btn red">Kalitni o\'chirish</button></form>' : '') . '</div>';
}

/* ===== VORONKA: o'rnatganlar qaysi bosqichgacha yetdi (launcher 1.0.133+) ===== */
if ($P === 'funnel') {
    $c = funnel_cohorts(14); $tot = array('n' => 0, 'inst' => 0, 'game' => 0, 'p10' => 0, 'ret' => 0, 'sb' => 0, 'old' => 0);
    foreach ($c as $r) foreach ($tot as $k => $v) $tot[$k] += $r[$k];
    $pc = function ($a, $b) { return $b ? round($a * 100 / $b) . '%' : '—'; };
    echo '<h1>Voronka</h1><div class="panel"><div class="ph">Birinchi marta X CLIENT ni ochganlar - qaysi bosqichgacha yetishdi (14 kun)</div>'
        . '<div class="mut small" style="margin-bottom:10px">Bosqichlar launcher 1.0.133 dan boshlab yoziladi - undan oldingi kunlarda faqat "Ochdi" va "Qaytdi" to\'g\'ri. Eng ko\'p odam tushib qolgan bosqich - tuzatish kerak bo\'lgan joy. Antivirus tekshiruv mashinalari (videokartasiz, chet eldan) "Ochdi" ga qo\'shilmaydi.</div>'
        . '<table class="list"><tr><th>Kun</th><th>Ochdi</th><th>CS 1.6 o\'rnatildi</th><th>O\'yin ochildi</th><th>10+ daqiqa o\'ynadi</th><th>Boshqa kuni qaytdi</th><th>Eski launcher<br><span class="mut small">bosqich yozilmaydi</span></th><th>Antivirus tekshiruvi<br><span class="mut small">hisobga kirmaydi</span></th></tr>';
    $row = function ($k, $r, $b) use ($pc) { return '<tr><td>' . ($b ? '<b>' . h($k) . '</b>' : h($k)) . '</td><td><b>' . $r['n'] . '</b></td>'
        . '<td>' . $r['inst'] . ' <span class="mut small">' . $pc($r['inst'], $r['n']) . '</span></td><td>' . $r['game'] . ' <span class="mut small">' . $pc($r['game'], $r['n']) . '</span></td>'
        . '<td>' . $r['p10'] . ' <span class="mut small">' . $pc($r['p10'], $r['n']) . '</span></td><td>' . $r['ret'] . ' <span class="mut small">' . $pc($r['ret'], $r['n']) . '</span></td><td class="mut">' . $r['old'] . '</td><td class="mut">' . $r['sb'] . '</td></tr>'; };
    echo $row('Jami 14 kun', $tot, true);
    foreach ($c as $k => $r) echo $row($k, $r, false);
    echo '</table></div>';
}

/* ===== TUGMALAR: menyuda nima ko'p bosiladi (7 kun) ===== */
if ($P === 'clicks') {
    $days = max(1, min(30, (int)g('d', '7'))); $sum = array();
    for ($i = 0; $i < $days; $i++) foreach (rd('clicks/' . date('Y-m-d', strtotime("-$i day")), array()) as $k => $n) $sum[$k] = (isset($sum[$k]) ? $sum[$k] : 0) + $n;
    arsort($sum); $max = max(1, $sum ? max($sum) : 1);
    $nm = array('quick' => "Tezkor o'yin", 'servers' => 'Serverlar', 'friends' => "Do'stlar", 'profile' => 'Profil', 'missions' => 'Vazifalar', 'settings' => 'Sozlamalar', 'quit' => 'Chiqish', 'stats' => 'Statistika', 'clan' => 'Klan', 'feedback' => 'Taklif/shikoyat', 'langmenu' => 'Til', 'promo' => 'X CLIENT reklama', 'login' => 'Kirish', 'weekall' => 'Hafta qotillari', 'connect' => 'Serverga kirish');
    echo '<h1>Tugmalar</h1><div class="panel"><div class="ph">Oxirgi ' . $days . ' kunda nima necha marta bosildi <span class="seg r"><a href="?p=clicks&d=1"' . ($days === 1 ? ' class="on"' : '') . '>Bugun</a><a href="?p=clicks&d=7"' . ($days === 7 ? ' class="on"' : '') . '>7 kun</a><a href="?p=clicks&d=30"' . ($days === 30 ? ' class="on"' : '') . '>30 kun</a></span></div><table class="list">';
    foreach ($sum as $k => $n) { $p2 = explode(':', $k, 2); $kk = isset($p2[1]) ? $p2[1] : $p2[0]; $lab = isset($nm[$kk]) ? $nm[$kk] : $kk; echo '<tr><td style="width:260px">' . h($lab) . ' <span class="mut small mono">' . h($k) . '</span></td><td><div style="height:14px;width:' . round(100 * $n / $max) . '%;background:#c84bdc;border-radius:3px"></div></td><td class="r"><b>' . $n . '</b></td></tr>'; }
    if (!$sum) echo '<tr><td class="mut">Hali ma\'lumot yo\'q - yangi menyu o\'yinchilarda ochilgach yig\'iladi</td></tr>';
    echo '</table><div class="mut small" style="margin-top:8px">Pastdagilar kam bosiladi - ularni ko\'zga ko\'rinarliroq qilish yoki olib tashlash mumkin.</div></div>';
}

/* ===== FIKRLAR: menyudagi "Taklif / shikoyat" ===== */
if ($P === 'fb') {
    $l = array(); foreach ((array)glob(XC_DIR . '/feedback/*.php') as $f) { $id = basename($f, '.php'); $o = rd('feedback/' . $id, null); if ($o) { $o['id'] = $id; $l[] = $o; } }
    usort($l, function ($a, $b) { return $b['t'] - $a['t']; });
    $kn = array('idea' => array('Taklif', ''), 'bug' => array('Xatolik', 'red'), 'complain' => array('Shikoyat', 'red'), 'first' => array('Birinchi o\'yin', ''));
    echo '<h1>Fikrlar</h1><div class="panel"><div class="ph">O\'yinchilarning taklif va shikoyatlari (' . count($l) . ')</div>'
        . '<form method="post" onsubmit="return confirm(\'Belgilanganlar o\\\'chirilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="fb_del"><table class="list"><tr><th><input type="checkbox" onclick="var c=document.querySelectorAll(\'.ck\');for(var i=0;i<c.length;i++)c[i].checked=this.checked"></th><th>Sana</th><th>Turi</th><th>Kim</th><th>Matn</th><th>Javob</th></tr>';
    foreach ($l as $o) { $k = isset($kn[$o['kind']]) ? $kn[$o['kind']] : $kn['idea']; echo '<tr><td><input type="checkbox" class="ck" name="ids[]" value="' . h($o['id']) . '"></td><td>' . dt($o['t']) . '</td><td class="' . $k[1] . '">' . $k[0] . '</td><td>' . ($o['who'] !== '' ? '<b>' . h($o['who']) . '</b>' : h($o['nick'] !== '' ? $o['nick'] : 'mehmon')) . ' <span class="mut small">v' . h($o['ver']) . '</span></td><td style="white-space:pre-wrap">' . h($o['text']) . '</td><td style="min-width:280px">'
        . (!empty($o['reply']) ? '<div style="white-space:pre-wrap">' . h($o['reply']) . '</div><div class="mut small">✓ javob berilgan · ' . dt($o['rt']) . '</div>'
            : ($o['who'] !== '' ? '<button type="button" class="btn" onclick="var f=document.getElementById(\'rp' . h($o['id']) . '\');f.style.display=f.style.display?\'\':\'none\'">Javob yozish</button>'
            : '<span class="mut small">akkauntsiz - javob yetkazib bo\'lmaydi</span>')) . '</td></tr>'
        . (empty($o['reply']) && $o['who'] !== '' ? '<tr id="rp' . h($o['id']) . '" style="display:none"><td></td><td colspan="5"><textarea form="fr' . h($o['id']) . '" name="text" maxlength="800" rows="3" style="width:100%" placeholder="Javobingiz - o\'yinchi menyuni ochganda ko\'radi"></textarea><button class="btn red" form="fr' . h($o['id']) . '" style="margin-top:6px">Yuborish</button></td></tr>' : ''); }
    if (!$l) echo '<tr><td colspan="5" class="mut">Hali yo\'q. O\'yinchilar menyuning pastidagi ✎ tugmasi orqali yozadi.</td></tr>';
    echo '</table>' . ($l ? '<button class="btn" style="margin-top:10px">Belgilanganlarni o\'chirish</button>' : '') . '</form>';
    foreach ($l as $o) if (empty($o['reply']) && $o['who'] !== '') echo '<form method="post" id="fr' . h($o['id']) . '">' . csrf_in() . '<input type="hidden" name="act" value="fb_reply"><input type="hidden" name="id" value="' . h($o['id']) . '"></form>';
    echo '</div>';
}

if ($P === 'clips') {
    $l = rd('clips', array()); $mb = 0; foreach ($l as $c) $mb += $c['mb'];
    echo '<h1>Kliplar</h1><div class="panel"><div class="ph">O\'yinchilar ulashgan kliplar: ' . count($l) . ' ta · ' . round($mb) . ' MB <a class="btn r" href="clips.php" target="_blank">Sahifani ochish</a></div><table class="list"><tr><th>Vaqt</th><th>O\'yinchi</th><th>Server</th><th>Hajm</th><th></th></tr>';
    foreach ($l as $c) echo '<tr><td>' . dt($c['t']) . '</td><td><b>' . h($c['name']) . '</b> <span class="mut small">' . h($c['login']) . '</span></td><td>' . h($c['srv']) . '</td><td>' . h($c['mb']) . ' MB</td><td class="r"><a class="lnk" href="clips.php?v=' . h($c['id']) . '" target="_blank">▶ Ko\'rish</a> <form method="post" class="inl" onsubmit="return confirm(\'O\\\'chirilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="clip_del"><input type="hidden" name="id" value="' . h($c['id']) . '"><button class="lnk red">O\'chirish</button></form></td></tr>';
    if (!$l) echo '<tr><td colspan="5" class="mut">Hali yo\'q. O\'yinchilar menyu → Demo → "Ulashish" orqali yuboradi. Eng ko\'pi 300 ta saqlanadi, eskilari o\'zi o\'chadi.</td></tr>';
    echo '</table></div>';
}

/* ===== YIQILISHLAR: launcher o'yin haqiqatan yiqilganini (Windows xato kodi, config.cfg yozilmagan) yuboradi ===== */
if ($P === 'crash') {
    $CN = array('c0000005' => 'Xotiraga noto\'g\'ri murojaat (ko\'pincha buzilgan model/sprayt/xarita yoki plagin)', 'c00000fd' => 'Stek to\'ldi', 'c0000409' => 'Stek buzildi',
        'c0000374' => 'Xotira (heap) buzildi', 'c000001d' => 'Protsessor buyrug\'i yo\'q (eski protsessor)', 'c0000094' => 'Nolga bo\'lish', 'c0000017' => 'Xotira yetmadi');
    $rows = array(); $d1 = 0; $d7 = 0; $codes = array();
    foreach ((array)glob(XC_DIR . '/dev/*.php') as $f) {
        $o = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true);
        if (empty($o['cr']['t']) || time() - $o['cr']['t'] > 30 * 86400) continue;
        $o['_d'] = basename($f, '.php'); $rows[] = $o;
        if (time() - $o['cr']['t'] < 86400) $d1++;
        if (time() - $o['cr']['t'] < 7 * 86400) $d7++;
        $c = $o['cr']['c']; $codes[$c] = (isset($codes[$c]) ? $codes[$c] : 0) + 1;
    }
    usort($rows, function ($a, $b) { return $b['cr']['t'] - $a['cr']['t']; });
    arsort($codes);
    $w = rd('watch', array());
    echo '<h1>Yiqilishlar</h1><div class="grid2"><div class="panel"><div class="ph">Oxirgi yiqilishlar</div><div>24 soatda: <b>' . $d1 . '</b> ta kompyuter · 7 kunda: <b>' . $d7 . '</b> · 30 kunda: <b>' . count($rows) . '</b></div>'
        . '<div class="mut small" style="margin-top:6px">Faqat haqiqiy yiqilishlar (o\'yin oddiy yopilganda hisoblanmaydi). Yiqilishda launcher shu o\'yinda serverdan yuklangan fayllarni xc_backup\\crash ga oladi - "Fayllar" ustuni.</div></div>'
        . '<div class="panel"><div class="ph">Menyu sayti</div><div>' . (isset($w['ok']) ? ($w['ok'] ? '✅ ochilyapti' : '⚠ <b>ochilmayapti</b>: ' . h($w['why'])) : 'hali tekshirilmagan') . '</div><div class="mut small">Oxirgi tekshiruv: ' . dt(isset($w['t']) ? $w['t'] : 0) . '. Har 5 daqiqada (o\'yinchilar o\'yinni ochganda yoki planirovshik orqali).</div></div></div>';
    echo '<div class="panel"><div class="ph">Xato turlari</div><table class="list"><tr><th>Kod</th><th>Ma\'nosi</th><th>Kompyuterlar</th></tr>';
    foreach ($codes as $c => $n) echo '<tr><td><code>0x' . h(strtoupper($c)) . '</code></td><td>' . h(isset($CN[$c]) ? $CN[$c] : '—') . '</td><td>' . $n . '</td></tr>';
    if (!$codes) echo '<tr><td colspan="3" class="mut">30 kunda yiqilish yo\'q</td></tr>';
    $dl = array(); foreach ((array)glob(XC_DIR . '/dumps/*.dmp') as $f) { $m = is_file($f . '.txt') ? json_decode((string)@file_get_contents($f . '.txt'), true) : null; if ($m) $dl[] = array('id' => basename($f, '.dmp'), 'm' => $m); }
    usort($dl, function ($a, $b) { return $b['m']['t'] - $a['m']['t']; });
    echo '</table></div><div class="panel"><div class="ph">Yiqilish damplari (o\'yin ochilishda yiqilsa launcher yozadi - nDirect\'ga yuborish uchun)</div><table class="list"><tr><th>Vaqt</th><th>Kompyuter</th><th>Launcher</th><th>Hajm</th><th></th></tr>';
    foreach (array_slice($dl, 0, 30) as $x) echo '<tr><td>' . dt($x['m']['t']) . '</td><td><a href="?p=player&id=' . h($x['m']['d']) . '">' . h(substr($x['m']['d'], 0, 10)) . '</a></td><td>' . h($x['m']['v']) . '</td><td>' . round($x['m']['size'] / 1024) . ' KB</td><td class="r"><a class="lnk" href="?p=crash&dmp=' . urlencode($x['id']) . '">⇩ Yuklab olish</a></td></tr>';
    if (!$dl) echo '<tr><td colspan="5" class="mut">Hozircha damp yo\'q</td></tr>';
    echo '</table></div><div class="panel"><div class="ph">Kompyuterlar</div><table class="list"><tr><th>Vaqt</th><th>Kompyuter</th><th>Windows</th><th>Versiya</th><th>Kod</th><th>Fayllar</th><th>Jami</th></tr>';
    foreach (array_slice($rows, 0, 200) as $o) echo '<tr><td>' . dt($o['cr']['t']) . '</td><td><a href="?p=player&id=' . h($o['_d']) . '">' . h(substr($o['_d'], 0, 10)) . '</a></td><td>' . h(isset($o['os']) ? $o['os'] : '') . '</td><td>' . h(isset($o['ver']) ? $o['ver'] : '') . '</td><td><code>0x' . h(strtoupper($o['cr']['c'])) . '</code></td><td>' . (int)$o['cr']['n'] . '</td><td>' . (int)(isset($o['crn']) ? $o['crn'] : 1) . '</td></tr>';
    echo '</table></div>';
}

/* ---- Lag: o'yinchilar o'yin paytida o'lchagan ping (menyu, gperf) va kompyuter yuklamasi (launcher, perfl). Sabab: internetmi, kompyutermi ---- */
if ($P === 'lag') {
    $days = isset($_GET['d']) && in_array((int)$_GET['d'], array(1, 3, 7), true) ? (int)$_GET['d'] : 3;
    $L = rd('perflog', array()); $from = time() - $days * 86400;
    $srv = array(); $dev = array(); $nm = 0; $nl = 0; $lagN = 0; $hiPing = 0; $hiLoss = 0; $cpuHi = 0; $ramLow = 0; $pings = array();
    foreach ($L as $x) {
        if (!isset($x['t']) || $x['t'] < $from) continue;
        if ($x['s'] === 'm') {
            if (empty($x['ip']) || (isset($x['n']) && $x['n'] < 4) || preg_match('/^(local|loopback|localhost|127\.)/i', $x['ip'])) { if (!empty($x['lag'])) $lagN++; continue; }
            $nm++; $pings[] = (int)$x['pm']; if (!empty($x['lag'])) $lagN++;
            $bad = $x['px'] >= 700 || $x['pm'] >= 150 || $x['l'] >= 5; if ($x['pm'] >= 120) $hiPing++; if ($x['l'] >= 5) $hiLoss++;
            $ip = $x['ip']; if (!isset($srv[$ip])) $srv[$ip] = array('n' => 0, 'b' => 0, 'p' => array(), 'px' => 0, 'l' => 0);
            $srv[$ip]['n']++; if ($bad) $srv[$ip]['b']++; $srv[$ip]['p'][] = (int)$x['pm']; $srv[$ip]['px'] = max($srv[$ip]['px'], (int)$x['px']); $srv[$ip]['l'] += (int)$x['l'];
        } elseif ($x['s'] === 'l') {
            $nl++; $d = $x['d']; $hi = $x['g90'] >= 50 || $x['gc'] >= 90; if ($hi) $cpuHi++; if ($x['ram'] < 400) $ramLow++;
            if (!isset($dev[$d])) $dev[$d] = array('n' => 0, 'hi' => 0, 'gc' => 0, 'ram' => 999999, 'cores' => $x['cores'], 't' => $x['t'], 'dur' => 0);
            $dev[$d]['n']++; if ($hi) $dev[$d]['hi']++; $dev[$d]['gc'] = max($dev[$d]['gc'], (int)$x['gc']); $dev[$d]['ram'] = min($dev[$d]['ram'], (int)$x['ram']); $dev[$d]['dur'] += (int)$x['dur'];
        }
    }
    $med = function ($a) { if (!$a) return 0; sort($a); return $a[(int)floor(count($a) / 2)]; };
    $pct = function ($a, $b) { return $b ? round($a * 100 / $b) : 0; };
    $bar = function ($v, $max, $col) { $w = $max ? min(100, round($v * 100 / $max)) : 0; return '<span style="display:inline-block;width:120px;height:8px;background:#2a2026;border-radius:4px;vertical-align:middle"><i style="display:block;width:' . $w . '%;height:8px;background:' . $col . ';border-radius:4px"></i></span>'; };
    $u = rd('unstable_c', array('u' => array())); $U = isset($u['u']) ? $u['u'] : array();
    $seg = ''; foreach (array(1 => 'Bugun', 3 => '3 kun', 7 => '7 kun') as $k => $t) $seg .= '<a href="?p=lag&d=' . $k . '"' . ($days === $k ? ' class="on"' : '') . '>' . $t . '</a>';
    // xulosa: lag ko'proq nimadan
    $net = $pct($hiPing + $hiLoss, max(1, $nm)); $cpu = $pct($cpuHi, max(1, $nl));
    $why = !$nm && !$nl ? 'Hali ma\'lumot yo\'q (launcher 1.0.140+ va menyu 10204500+ kerak)' : ($cpu >= $net + 15 ? 'Lagning asosiy sababi - <b>kompyuter kuchi</b> (protsessor to\'la band, FPS tushadi)' : ($net >= $cpu + 15 ? 'Lagning asosiy sababi - <b>internet</b> (ping baland yoki paket yo\'qoladi)' : 'Lag sabablari aralash: internet ham, kompyuter kuchi ham'));
    echo '<h1>Lag</h1><div class="panel"><div class="ph">Xulosa <span class="seg r">' . $seg . '</span></div><div style="font-size:16px">' . $why . '</div>'
        . '<div class="mut small" style="margin-top:6px">Menyu o\'yin paytida har 45 s serverga so\'rov yuboradi (ping), launcher o\'yin protsessorni qancha band qilganini o\'lchaydi. "Lag" deganlar - birinchi o\'yindan keyingi savolga javob.</div></div>';
    echo '<div class="grid2"><div class="panel"><div class="ph">Internet (' . $nm . ' ta o\'yin)</div><table class="list">'
        . '<tr><td>O\'rtacha ping</td><td><b>' . $med($pings) . ' ms</b></td></tr>'
        . '<tr><td>Ping 120 ms dan baland</td><td>' . $bar($hiPing, max(1, $nm), '#ff9a39') . ' ' . $hiPing . ' (' . $pct($hiPing, $nm) . '%)</td></tr>'
        . '<tr><td>Paket yo\'qolishi 5%+</td><td>' . $bar($hiLoss, max(1, $nm), '#ff3b3b') . ' ' . $hiLoss . ' (' . $pct($hiLoss, $nm) . '%)</td></tr>'
        . '<tr><td>"Lag" deganlar</td><td><b>' . $lagN . '</b></td></tr></table></div>'
        . '<div class="panel"><div class="ph">Kompyuter (' . $nl . ' ta o\'yin, ' . count($dev) . ' kompyuter)</div><table class="list">'
        . '<tr><td>Protsessor to\'la band (FPS tushgan)</td><td>' . $bar($cpuHi, max(1, $nl), '#ff3b3b') . ' ' . $cpuHi . ' (' . $pct($cpuHi, $nl) . '%)</td></tr>'
        . '<tr><td>Bo\'sh xotira 400 MB dan kam</td><td>' . $bar($ramLow, max(1, $nl), '#ff9a39') . ' ' . $ramLow . ' (' . $pct($ramLow, $nl) . '%)</td></tr></table>'
        . '<div class="mut small" style="margin-top:6px">Shunday kompyuterlarga menyu keyingi ochilishda "chuqur yengillashtirish"ni o\'zi taklif qiladi.</div></div></div>';
    uasort($srv, function ($a, $b) { return $b['n'] - $a['n']; });
    echo '<div class="panel"><div class="ph">Serverlar (o\'yinchilar o\'lchagani bo\'yicha)</div><table class="list"><tr><th>Server</th><th>O\'yinlar</th><th>O\'rtacha ping</th><th>Eng katta sakrash</th><th>Yomon o\'yinlar</th><th>Holat</th></tr>';
    foreach (array_slice($srv, 0, 40, true) as $ip => $v) {
        $st = isset($U[$ip]) ? '<b class="red">beqaror</b> - Tezkor o\'yin pastroqqa qo\'yadi' : ($v['b'] ? 'ba\'zan sakraydi' : '<span style="color:#3ccf4e">yaxshi</span>');
        echo '<tr><td class="mono">' . h($ip) . '</td><td>' . $v['n'] . '</td><td>' . $med($v['p']) . ' ms</td><td>' . $v['px'] . ' ms</td><td>' . $bar($v['b'], $v['n'], '#ff3b3b') . ' ' . $pct($v['b'], $v['n']) . '%</td><td>' . $st . '</td></tr>';
    }
    if (!$srv) echo '<tr><td colspan="6" class="mut">Ma\'lumot yo\'q</td></tr>';
    echo '</table></div>';
    uasort($dev, function ($a, $b) { $x = $b['hi'] / max(1, $b['n']); $y = $a['hi'] / max(1, $a['n']); return $x == $y ? 0 : ($x > $y ? 1 : -1); });
    echo '<div class="panel"><div class="ph">Kompyuterlar (launcher o\'lchagan)</div><table class="list"><tr><th>Kompyuter</th><th>O\'yinlar</th><th>Protsessor to\'la band</th><th>Eng ko\'p yuklama</th><th>Eng kam bo\'sh xotira</th><th>Yadro</th><th>Jami vaqt</th></tr>';
    foreach (array_slice($dev, 0, 60, true) as $d => $v) {
        $o = rd('dev/' . $d, array()); $gpu = isset($o['hw']['gpu']) ? $o['hw']['gpu'] : ''; $ram = isset($o['hw']['ram']) ? $o['hw']['ram'] : '';
        echo '<tr><td><a href="?p=player&id=' . h($d) . '">' . h(substr($d, 0, 10)) . '</a><br><small class="mut">' . h($gpu) . ($ram ? ' · ' . round($ram / 1024, 1) . ' GB' : '') . '</small></td><td>' . $v['n'] . '</td><td>' . $bar($v['hi'], $v['n'], '#ff3b3b') . ' ' . $pct($v['hi'], $v['n']) . '%</td><td>' . $v['gc'] . '% (1 yadro)</td><td>' . ($v['ram'] < 400 ? '<b class="red">' . $v['ram'] . ' MB</b>' : $v['ram'] . ' MB') . '</td><td>' . (int)$v['cores'] . '</td><td>' . round($v['dur'] / 3600, 1) . ' soat</td></tr>';
    }
    if (!$dev) echo '<tr><td colspan="7" class="mut">Ma\'lumot yo\'q</td></tr>';
    echo '</table></div>';
}

if ($P === 'tg') {
    $ev = isset($CFG['tg_ev']) ? $CFG['tg_ev'] : array('install' => 1, 'account' => 1, 'report' => 1);
    $ck = function ($k, $t) use ($ev) { return '<label class="chk"><input type="checkbox" name="ev_' . $k . '" value="1"' . (!empty($ev[$k]) ? ' checked' : '') . '> ' . $t . '</label>'; };
    echo '<h1>Telegram xabarnomalar</h1><div class="grid2"><div class="panel"><div class="ph">Sozlash</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="tg_save">'
        . '<label>Bot token</label><input name="token" type="password" autocomplete="new-password" value="" placeholder="' . (!empty($CFG['tg_token']) ? 'saqlangan ✓ (…' . h(substr($CFG['tg_token'], -4)) . ') - almashtirish uchun yangisini yozing' : '123456:ABC-DEF...') . '">'
        . (!empty($CFG['tg_token']) ? '<label class="chk"><input type="checkbox" name="tg_del" value="1"> Tokenni o\'chirish</label>' : '')
        . '<label>Chat ID (siz yoki guruh)</label><input name="chat" value="' . h(isset($CFG['tg_chat']) ? $CFG['tg_chat'] : '') . '" placeholder="123456789 yoki -100...">'
        . $ck('cheat', 'Ehtimoliy chiter (24 soatda 3+ shikoyat)') . $ck('install', 'Yangi X CLIENT o\'rnatish') . $ck('account', 'Yangi akkaunt') . $ck('report', 'Xatolik haqida xabar') . $ck('daily', 'Kunlik hisobot (har kuni 9:00 dan keyin) va hafta chempioni') . $ck('feedback', 'Menyudan taklif / shikoyat')
        . '<div class="ph" style="margin-top:14px">Kliplar kanali</div><label>O\'yinchilar ulashgan kliplar shu kanalga tushadi (botni kanalga admin qiling)</label><input name="clips" value="' . h(isset($CFG['tg_clips']) ? $CFG['tg_clips'] : '') . '" placeholder="@kanal_nomi yoki -100... (bo\'sh - yubormaydi)">'
        . '<div class="ph" style="margin-top:14px">O\'yinchilar uchun bot</div><label class="chk"><input type="checkbox" name="tg_bot" value="1"' . (!empty($CFG['tg_bot']) ? ' checked' : '') . '> O\'yinchilar shu botga akkauntini ulaydi: /me, /friends, /top, /online' . (!empty($CFG['tg_botname']) ? ' (@' . h($CFG['tg_botname']) . ')' : '') . '</label>'
        . '<button class="btn red">Saqlash</button></form><form method="post" style="margin-top:10px">' . csrf_in() . '<input type="hidden" name="act" value="tg_test"><button class="btn">Sinov xabarini yuborish</button></form></div>'
        . '<div class="panel"><div class="ph">Qanday ulash</div><ol class="help"><li>Telegram\'da <b>@BotFather</b> ga yozing → <b>/newbot</b> → bot nomini bering. U <b>token</b> beradi.</li><li>Yaratilgan botingizga <b>/start</b> yozing.</li><li><b>@userinfobot</b> ga yozing - u sizning <b>Chat ID</b> raqamingizni beradi.</li><li>Ikkalasini shu yerga yozib, Saqlash va "Sinov xabari"ni bosing.</li></ol></div></div>';
    /* hammaga e'lon: botga ulangan va eslatmalarni o'chirmagan o'yinchilar (navbat bilan, 20 tadan) */
    $q = rd('tgbcq', null); $nlink = 0; $nsend = count(tg_bc_ids()); $nsite = count((array)rd('tgsubs', array()));
    foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = rd('users/' . basename($f, '.php'), null); if ($x && !empty($x['tgid'])) $nlink++; }
    echo '<div class="panel" style="margin-top:16px"><div class="ph">Hammaga e\'lon (botga ulangan o\'yinchilar)</div>'
        . '<div class="mut small" style="margin-bottom:8px">Botga ulangan: <b>' . $nlink . '</b> · xclient.uz obunachilari: <b>' . $nsite . '</b> · xabar oladi (eslatmalarni o\'chirmaganlar): <b>' . $nsend . '</b>'
        . ($q && !empty($q['q']) ? ' · <span style="color:#f5c518">yuborilmoqda: yana ' . count($q['q']) . ' ta (yuborildi: ' . (int)@$q['ok'] . ')</span>' : ($q ? ' · oxirgi e\'lon ' . date('d.m H:i', (int)$q['t']) . ' da yuborildi: ' . (int)@$q['ok'] . ' ta' : '')) . '</div>'
        . '<form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="tg_bc"><textarea name="text" rows="4" maxlength="2000" placeholder="Masalan: Bugun 20:00 da turnir! Sovrin - 100 000 so\'m. Ro\'yxatdan o\'tish: X CLIENT menyusida"></textarea>'
        . '<label class="chk"><input type="checkbox" name="sure" value="1"> Ha, ' . $nsend . ' kishiga yuborilsin</label><button class="btn red">Hammaga yuborish</button></form></div>';
}

/* ===== API ===== */
if ($P === 'ios') {
    $db = rd('ios/devices', array()); uasort($db, function ($a, $b) { return $b['t'] - $a['t']; });
    $new = 0; foreach ($db as $o) if (empty($o['ok'])) $new++;
    echo '<div class="panel"><div class="ph">iPhone ro\'yxati (' . count($db) . ', yangi: ' . $new . ')</div>'
        . '<div class="mut small" style="margin-bottom:10px">O\'yinchilar <b>ios.php</b> sahifasida iPhone raqamini yuboradi. Apple yiliga 100 ta iPhone ga ruxsat beradi.<br>'
        . '1) «Yangilarini yuklab olish» → 2) developer.apple.com → Devices → «+» → Register Multiple Devices → shu faylni yuklang → 3) «Hammasi qo\'shildi» ni bosing → 4) GitHub da iPhone yig\'ishni qayta ishga tushiring (yangi ro\'yxat ilovaga kiradi).</div>'
        . '<a class="btn" href="?p=ios&txt=new">Yangilarini yuklab olish (txt)</a> <a class="btn" href="?p=ios&txt=all">Hammasi (txt)</a> '
        . '<form method="post" style="display:inline">' . csrf_in() . '<input type="hidden" name="act" value="ios_ok"><input type="hidden" name="u" value="all"><button class="btn">Hammasi qo\'shildi</button></form></div>';
    $ik = rd('ios/key', array()); $ic = rd('ios/cert', array()); $ip = rd('ios/prov', array());
    $st = function ($ok, $t) { return '<span style="color:' . ($ok ? '#3ccf6e' : '#f5c518') . '">' . ($ok ? '✓ ' : '○ ') . $t . '</span>'; };
    echo '<div class="panel"><div class="ph">Imzo (Apple Developer)</div><div class="mut small" style="margin-bottom:10px">Maxfiy kalit faqat shu serverda turadi. Hech kimga (chatga ham) yubormang.</div>'
        . '<div class="kv"><span>1. Kalit va CSR</span><b>' . $st(!empty($ik['pem']), !empty($ik['pem']) ? 'bor · <a href="?p=ios&csr=1">CSR ni yuklab olish</a>' : 'yo\'q') . '</b></div>'
        . (empty($ik['pem']) ? '<form method="post">' . csrf_in() . '<input type="hidden" name="act" value="ios_key"><button class="btn red">Kalit va CSR yaratish</button></form>' : '')
        . '<div class="kv"><span>2. Sertifikat (.cer)</span><b>' . $st(!empty($ic['pem']), !empty($ic['pem']) ? h($ic['cn']) . ' · ' . dt($ic['to']) . ' gacha' : 'Apple dan «Apple Distribution» sertifikatini yuklang') . '</b></div>'
        . '<form method="post" enctype="multipart/form-data">' . csrf_in() . '<input type="hidden" name="act" value="ios_cer"><input type="file" name="f" accept=".cer,.crt,.pem"> <button class="btn">Yuklash</button></form>'
        . '<div class="kv"><span>3. Profil (.mobileprovision)</span><b>' . $st(!empty($ip['b64']), !empty($ip['b64']) ? h($ip['name']) . ' · ' . (int)$ip['n'] . ' iPhone · ' . dt($ip['exp']) . ' gacha' : 'Ad Hoc profil, bundle: uz.cssborka.xclient') . '</b></div>'
        . '<form method="post" enctype="multipart/form-data">' . csrf_in() . '<input type="hidden" name="act" value="ios_prov"><input type="file" name="f" accept=".mobileprovision"> <button class="btn">Yuklash</button></form>'
        . '<div class="kv"><span>4. Imzolash (serverda)</span><b>' . (is_file(__DIR__ . '/mobile/X-CLIENT.ipa') ? $st(1, 'mobile/X-CLIENT.ipa · ' . dt(filemtime(__DIR__ . '/mobile/X-CLIENT.ipa'))) : $st(0, 'hali yo\'q')) . '</b></div></div>';
    echo '<div class="panel"><table class="list"><tr><th>Nik</th><th>iPhone</th><th>UDID</th><th>Yuborgan</th><th>Apple</th><th></th></tr>';
    foreach ($db as $u => $o) echo '<tr><td>' . h(isset($o['n']) ? $o['n'] : '') . '</td><td>' . h((isset($o['p']) ? $o['p'] : '') . ' · iOS ' . (isset($o['v']) ? $o['v'] : '')) . '</td><td><code>' . h($u) . '</code></td><td>' . dt($o['t']) . '</td>'
        . '<td>' . (empty($o['ok']) ? '<b style="color:#f5c518">yangi</b>' : '<b style="color:#3ccf6e">qo\'shilgan</b>') . '</td><td>'
        . '<form method="post" style="display:inline">' . csrf_in() . '<input type="hidden" name="act" value="ios_ok"><input type="hidden" name="u" value="' . h($u) . '"><button class="btn">✓</button></form> '
        . '<form method="post" style="display:inline">' . csrf_in() . '<input type="hidden" name="act" value="ios_del"><input type="hidden" name="u" value="' . h($u) . '"><button class="btn red">✖</button></form></td></tr>';
    if (!$db) echo '<tr><td colspan="6" class="mut">Hali hech kim yubormagan. O\'yinchilarga havola: <b>mmb.boost-top.com/ios.php</b></td></tr>';
    echo '</table></div>';
}
if ($P === 'api') {
    $base = 'https://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'mmb.boost-top.com') . '/admin.php';
    echo '<h1>API kalitlari</h1><div class="panel"><div class="ph">Kalitlar <form method="post" class="inl r">' . csrf_in() . '<input type="hidden" name="act" value="api_new"><input name="name" placeholder="Nomi (masalan: boost-top sayt)"><button class="btn red">Yaratish</button></form></div><table class="list"><tr><th>Nomi</th><th>Kalit</th><th>Yaratilgan</th><th></th></tr>';
    foreach ((array)(isset($CFG['api']) ? $CFG['api'] : array()) as $k) echo '<tr><td>' . h($k['name']) . '</td><td class="mono">' . h($k['k']) . '</td><td>' . dt($k['t']) . '</td><td class="r"><form method="post" class="inl" onsubmit="return confirm(\'O\\\'chirilsinmi?\')">' . csrf_in() . '<input type="hidden" name="act" value="api_del"><input type="hidden" name="k" value="' . h($k['k']) . '"><button class="lnk red">O\'chirish</button></form></td></tr>';
    echo '</table></div><div class="panel"><div class="ph">API hujjati</div><p>Statistika (JSON):</p><pre>GET ' . h($base) . '?api=stats&amp;key=KALIT&amp;days=7</pre>'
        . '<p>Javob: <code>installs</code> (jami X CLIENT), <code>nextclient_devices</code>, <code>accounts</code>, <code>days[]</code> - har kun uchun <code>xclient</code>, <code>xclient_new</code>, <code>nextclient</code>, <code>nextclient_new</code>.</p>'
        . '<p class="mut">Masalan, boost-top.com saytida "X CLIENT o\'yinchilari: 125" deb chiqarish uchun.</p></div>';
}

/* ===== SOZLAMALAR ===== */
if ($P === 'settings') {
    $sz = 0; $n = 0; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(XC_DIR, FilesystemIterator::SKIP_DOTS)) as $f) { $sz += $f->getSize(); $n++; }
    echo '<h1>Sozlamalar</h1><div class="grid2"><div class="panel"><div class="ph">Admin parolini almashtirish</div><form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="pass"><input type="password" name="old" placeholder="Eski parol"><input type="password" name="new" placeholder="Yangi parol (8+ belgi)"><button class="btn red">Almashtirish</button></form></div>'
        . '<div class="panel"><div class="ph">Ma\'lumotlar</div><div class="kv"><span>xc_data hajmi</span><b>' . size_h($sz) . ' · ' . $n . ' fayl</b></div><div class="kv"><span>PHP</span><b>' . h(PHP_VERSION) . '</b></div>'
        . '<form method="post" class="frm" style="margin-top:10px">' . csrf_in() . '<input type="hidden" name="act" value="clean_days"><div class="row"><select name="keep"><option value="90">90 kundan eski</option><option value="180">180 kundan eski</option><option value="365" selected>1 yildan eski</option></select><button class="btn">Kunlik statistikani tozalash</button></div></form></div></div>'
        . '<div class="panel"><div class="ph">nDirect API (NextClient statistikasi)</div><div class="mut small" style="margin-bottom:10px">nDirect paneli → API ключи → kalitni nusxalab shu yerga qo\'ying. Manzil - nDirect panelingiz qaysi saytda ochilsa o\'sha (masalan ndirect.cssborka.com). Shunda Infopanel NextClient o\'yinchilari va o\'rnatishlarini nDirect bilan bir xil ko\'rsatadi. Kalit faqat serveringizda saqlanadi.</div>'
        . '<form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="nd_save"><input name="url" placeholder="nDirect manzili, masalan ndirect.cssborka.com" value="' . h(isset($CFG['nd_url']) && $CFG['nd_url'] !== '' ? $CFG['nd_url'] : 'nextcs.boost-top.com') . '"><input type="password" name="key" autocomplete="off" placeholder="' . (empty($CFG['nd_key']) ? 'X-API-Key' : 'saqlangan ✓ (…' . h(substr($CFG['nd_key'], -4)) . ') - almashtirish uchun yangisini yozing, bo\'sh qoldirsangiz eskisi qoladi') . '">'
        . '<label class="mut small"><input type="checkbox" name="del" value="1" style="width:auto"> Kalitni o\'chirish</label>'
        . '<button class="btn red">Saqlash va tekshirish</button>'
        . (!empty($CFG['nd_key']) ? (is_array(nd_api('unique', array('tz' => 'Asia/Tashkent'), 600)) ? '<div class="gr small" style="margin-top:8px">✓ nDirect ulangan</div>' : '<div class="red small" style="margin-top:8px">✗ nDirect javob bermadi: ' . h($ND_ERR) . '</div>') : '') . '</form></div>'
        . '<div class="panel"><div class="ph">Menyu musiqalari</div><div class="mut small" style="margin-bottom:8px">O\'yinchilar Sozlamalar > Ovoz bo\'limida shulardan birini tanlaydi. Har qatorga: <b>Nomi | media/fayl.mp3</b>. MP3 fayllarni "Paketlar" orqali o\'yin papkasiga (cstrike/media/...) yuboring. "Asl musiqa" har doim bor.</div>'
        . '<form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="music_save"><textarea name="music" rows="5" placeholder="Jangovar | media/xc_battle.mp3&#10;Sokin | media/xc_calm.mp3">' . h(isset($CFG['music']) ? $CFG['music'] : '') . '</textarea><button class="btn red">Saqlash</button></form></div>'
        . '<div class="panel"><div class="ph">Zaxira nusxa</div><div class="mut small" style="margin-bottom:10px">Akkauntlar, XP, do\'stlar, statistika, e\'lonlar, sozlamalar - hammasi bitta faylga yuklab olinadi. Haftada bir marta olib, kompyuteringizda saqlang. Tiklash: faylni ochib, ichidagi xc_data papkasini FastPanel orqali mmb ga qayta yuklang.</div>'
        . '<form method="post" class="frm">' . csrf_in() . '<input type="hidden" name="act" value="backup"><label class="chk"><input type="checkbox" name="shots" value="1"> Skrinshotlarni ham qo\'shish (katta bo\'lishi mumkin)</label>'
        . '<button class="btn red">⬇ Zaxirani yuklab olish</button> <span class="mut small">Oxirgi: ' . (empty($CFG['backup_t']) ? 'hali olinmagan' : dt($CFG['backup_t'])) . '</span></form></div>';
}
echo '</div>';
foot();

/* ===================================================================== yordamchi chizish funksiyalari */
function msg_form($login, $back) {
    return '<form method="post" class="inl msgf" onsubmit="var t=prompt(\'' . h($login) . ' ga xabar (menyusida chiqadi):\');if(!t)return false;this.text.value=t;">' . csrf_in()
        . '<input type="hidden" name="act" value="acc_msg"><input type="hidden" name="login" value="' . h($login) . '"><input type="hidden" name="back" value="' . $back . '"><input type="hidden" name="text" value=""><button class="lnk">✉ Xabar</button></form>'
        . '<form method="post" class="inl msgf" onsubmit="var x=prompt(\'' . h($login) . ' ga necha XP sovg\\\'a qilasiz?\',\'500\');if(!x)return false;this.xp.value=x;this.text.value=prompt(\'Izoh (ixtiyoriy):\')||\'\';">' . csrf_in()
        . '<input type="hidden" name="act" value="gift"><input type="hidden" name="login" value="' . h($login) . '"><input type="hidden" name="xp" value=""><input type="hidden" name="text" value=""><button class="lnk">★ Sovg\'a</button></form>';
}
function pager($total) {
    $pages = max(1, (int)ceil($total / PER_PAGE)); $cur = max(1, min($pages, (int)g('pg', 1)));
    $q = $_GET; $html = '<div class="pager"><span class="mut">Ko\'rsatilgan: ' . min($total, ($cur - 1) * PER_PAGE + 1) . '–' . min($total, $cur * PER_PAGE) . ' / ' . $total . '</span>';
    if ($pages > 1) for ($i = 1; $i <= $pages; $i++) { if ($i > 2 && $i < $pages - 1 && abs($i - $cur) > 2) { if ($i == 3 || $i == $pages - 2) $html .= '<span>…</span>'; continue; } $q['pg'] = $i; $html .= '<a href="?' . h(http_build_query($q)) . '" class="' . ($i == $cur ? 'on' : '') . '">' . $i . '</a>'; }
    return array('off' => ($cur - 1) * PER_PAGE, 'html' => $html . '</div>');
}
function axis_top($max) { $step = $max <= 5 ? 1 : ($max <= 12 ? 2 : ($max <= 30 ? 5 : ceil($max / 6 / 10) * 10)); return array(max($step, ceil($max / $step) * $step), $step); }
function line_chart($ser, $lines) {
    $W = 1100; $H = 300; $L = 40; $B = 28; $max = 1; foreach ($lines as $l) foreach ($l[2] as $v) $max = max($max, $v);
    list($top, $step) = axis_top($max); $n = count($ser); $dx = ($W - $L - 20) / max(1, $n - 1);
    $s = ''; for ($v = 0; $v <= $top; $v += $step) { $y = $H - $B - ($H - $B - 12) * $v / $top; $s .= '<line x1="' . $L . '" x2="' . $W . '" y1="' . $y . '" y2="' . $y . '" class="g"/><text x="' . ($L - 10) . '" y="' . ($y + 4) . '" class="ax" text-anchor="end">' . $v . '</text>'; }
    foreach ($ser as $i => $p) if ($i % max(1, (int)round($n / 10)) === 0 || $i === $n - 1) $s .= '<text x="' . ($L + 10 + $dx * $i) . '" y="' . ($H - 8) . '" class="ax" text-anchor="middle">' . $p['l'] . '</text>';
    foreach (array_reverse($lines) as $l) {           // Unikal oxirida chiziladi - ustida ko'rinsin
        $pts = array(); foreach ($l[2] as $i => $v) $pts[] = array($L + 10 + $dx * $i, $H - $B - ($H - $B - 12) * $v / $top);
        $d = 'M' . round($pts[0][0], 1) . ',' . round($pts[0][1], 1);
        for ($i = 1; $i < count($pts); $i++) { $cx = ($pts[$i - 1][0] + $pts[$i][0]) / 2; $d .= ' C' . round($cx, 1) . ',' . round($pts[$i - 1][1], 1) . ' ' . round($cx, 1) . ',' . round($pts[$i][1], 1) . ' ' . round($pts[$i][0], 1) . ',' . round($pts[$i][1], 1); }
        $s .= '<path d="' . $d . '" fill="none" stroke="' . $l[1] . '" stroke-width="2.5"/>';
        foreach ($pts as $i => $p) $s .= '<circle cx="' . round($p[0], 1) . '" cy="' . round($p[1], 1) . '" r="' . ($n > 40 ? 2 : 3.5) . '" fill="' . $l[1] . '" data-v="' . $l[2][$i] . '" data-l="' . $ser[$i]['l'] . ' · ' . $l[0] . '"/>';
    }
    $lg = ''; foreach ($lines as $l) $lg .= '<i style="background:' . $l[1] . '"></i>' . $l[0] . ' ';
    return '<div class="chart"><svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none">' . $s . '</svg><div class="tip"></div></div><div class="lg c">' . $lg . '</div>';
}
function bar_chart($ser) {
    $W = 1100; $H = 280; $L = 40; $B = 26; $max = 1; foreach ($ser as $s) $max = max($max, $s['nc'], $s['xc']);
    list($top, $step) = axis_top($max); $cw = ($W - $L) / count($ser); $bw = min(26, $cw * 0.32); $svg = '';
    for ($v = 0; $v <= $top; $v += $step) { $y = $H - $B - ($H - $B - 10) * $v / $top; $svg .= '<line x1="' . $L . '" x2="' . $W . '" y1="' . $y . '" y2="' . $y . '" class="g"/><text x="' . ($L - 10) . '" y="' . ($y + 4) . '" class="ax" text-anchor="end">' . $v . '</text>'; }
    foreach ($ser as $i => $s) {
        $cx = $L + $cw * $i + $cw / 2;
        foreach (array(array('nc', 'NextClient', -$bw - 2, '#3d86df'), array('xc', 'X CLIENT', 2, '#c84bdc')) as $k) {
            $hg = ($H - $B - 10) * $s[$k[0]] / $top;
            if ($s[$k[0]] > 0) $svg .= '<rect x="' . round($cx + $k[2], 1) . '" y="' . round($H - $B - $hg, 1) . '" width="' . round($bw, 1) . '" height="' . round(max(2, $hg), 1) . '" rx="3" fill="' . $k[3] . '" data-v="' . $s[$k[0]] . '" data-l="' . $s['l'] . ' · ' . $k[1] . '"/>';
        }
        if ($i % max(1, (int)round(count($ser) / 10)) === 0 || $i === count($ser) - 1) $svg .= '<text x="' . round($cx, 1) . '" y="' . ($H - 6) . '" class="ax" text-anchor="middle">' . $s['l'] . '</text>';
    }
    return '<div class="chart"><svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none">' . $svg . '</svg><div class="tip"></div></div>';
}
function pie($data, $flags = false) {
    $tot = array_sum($data); if (!$tot) return '<div class="mut small">Hali ma\'lumot yo\'q</div>';
    $cols = array('#f5c542', '#a86fd0', '#3d9be9', '#f08c4a', '#3fbfb0', '#e5484d', '#7cc95b', '#8a8fa0', '#d46fb0', '#5a6cf0');
    if (count($data) > 9) { $rest = array_sum(array_slice($data, 9)); $data = array_slice($data, 0, 9, true); $data['boshqa'] = $rest; }
    $a = -M_PI / 2; $s = ''; $lg = ''; $i = 0;
    foreach ($data as $k => $v) {
        $c = $cols[$i++ % count($cols)]; $b = $a + 2 * M_PI * $v / $tot;
        if ($v == $tot) $s .= '<circle cx="100" cy="100" r="90" fill="' . $c . '" data-v="' . $v . '" data-l="' . h($k) . '"/>';
        else $s .= '<path d="M100,100 L' . round(100 + 90 * cos($a), 2) . ',' . round(100 + 90 * sin($a), 2) . ' A90,90 0 ' . ($b - $a > M_PI ? 1 : 0) . ',1 ' . round(100 + 90 * cos($b), 2) . ',' . round(100 + 90 * sin($b), 2) . ' Z" fill="' . $c . '" stroke="#1c1f26" stroke-width="2" data-v="' . $v . '" data-l="' . h($k) . ' · ' . round(100 * $v / $tot) . '%"/>';
        $lg .= '<span><i style="background:' . $c . '"></i>' . ($flags ? flag(strtolower($k)) : '') . h($k) . ' <b>' . $v . '</b></span>';
        $a = $b;
    }
    return '<div class="pie chart"><svg viewBox="0 0 200 200">' . $s . '</svg><div class="tip"></div></div><div class="plg">' . $lg . '</div>';
}
function head($t) {
    echo '<!DOCTYPE html><html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>X CLIENT admin · ' . h($t) . '</title><style>
*{box-sizing:border-box}body{margin:0;background:#15171c;color:#e6e8ee;font:14px/1.45 "Segoe UI",Tahoma,Arial,sans-serif}a{color:#8ab4ff;text-decoration:none}
h1{font-size:26px;margin:0 0 18px}.mut{color:#8b90a0}.small{font-size:12px;margin-top:8px}.r{margin-left:auto;text-align:right}.mono{font-family:Consolas,monospace;font-size:12.5px}
.side{position:fixed;left:0;top:0;bottom:0;width:230px;background:#1a1d23;border-right:1px solid #2a2e38;padding:18px 12px;overflow-y:auto}
.brand{font:900 21px "Arial Black",Arial;letter-spacing:2px;padding:0 10px 18px}.brand span,.login h1 span{color:#ff3b3b}.brand small{display:block;font:12px Tahoma;color:#8b90a0;letter-spacing:0;margin-top:2px}
.side a{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:8px;color:#c9cdd8;margin-bottom:2px}.side a:hover{background:#22262e}.side a.on{background:#2a1518;color:#ff7a7a}
.side a i{font-style:normal;width:18px;text-align:center;opacity:.8}.side a em{margin-left:auto;font-style:normal;font-size:11px;background:#3a2a18;color:#f5b84a;border-radius:9px;padding:1px 8px}.side .sep{height:1px;background:#2a2e38;margin:12px 6px}.side a.out{color:#ff7a7a}
.main{margin-left:230px;padding:26px 30px;max-width:1500px}@media(max-width:800px){.side{position:static;width:auto}.main{margin:0;padding:16px}}
.flash{background:#1f3a2a;border:1px solid #2f6a45;color:#9be8b9;border-radius:10px;padding:10px 14px;margin-bottom:16px;white-space:pre-wrap}
.crumb{color:#8b90a0;margin-bottom:6px}
.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px;margin-bottom:18px}
.card{position:relative;background:#1c1f26;border:1px solid #2a2e38;border-radius:12px;padding:16px 16px 40px;display:flex;flex-direction:column;gap:3px;overflow:hidden}.card .ct{font-size:13px;color:#aab}.card b{font-size:32px;line-height:38px}
.card.nc{border-color:#2f5fa8}.card.nc b{color:#4a90e2}.card.xc{border-color:#7a2f8f}.card.xc b{color:#d466e6}.card .spark{position:absolute;left:0;right:0;bottom:0;width:100%;height:34px}.card .spark polyline{fill:none;stroke-width:2}.card.nc polyline{stroke:#3d86df}.card.xc polyline{stroke:#c84bdc}.card.ph{border-color:#2f8f4e}.card.ph b{color:#3ddc84}.card.ph polyline{stroke:#34c26a}.card:not(.nc):not(.xc):not(.ph){padding-bottom:16px}
.up{color:#3ccf8e;font-size:13px}.dn{color:#f5a623;font-size:13px}
.panel{background:#1c1f26;border:1px solid #2a2e38;border-radius:12px;padding:18px;margin-bottom:18px;overflow:auto}
.ph{font-weight:600;font-size:15px;margin-bottom:12px;display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.seg{display:inline-flex;background:#15171c;border:1px solid #2a2e38;border-radius:8px;padding:2px;font-weight:400}.seg a{padding:5px 12px;border-radius:6px;color:#aab;font-size:13px}.seg a.on{background:#2a2e38;color:#fff}.seg em{font-style:normal;font-size:11px;color:#8b90a0;margin-left:4px}
.lg{font-weight:400;font-size:12px;color:#aab}.lg.c{text-align:center;margin-top:6px}.lg i,.plg i{display:inline-block;width:10px;height:10px;border-radius:2px;margin:0 5px 0 12px}
.chart{position:relative}.chart svg{width:100%;height:300px;display:block}.g{stroke:#2a2e38;stroke-dasharray:3 4}.ax{fill:#6f7585;font-size:11px}.chart [data-v]:hover{stroke:#fff;stroke-width:1.5}
.tip{position:absolute;display:none;pointer-events:none;background:#23262e;border:1px solid #3a3f4c;border-radius:8px;padding:6px 10px;font-size:13px;white-space:nowrap;z-index:5}.tip b{font-size:16px;margin-right:6px}.tip i{display:inline-block;width:9px;height:9px;border-radius:2px;margin-right:6px}
.big{font-size:30px;font-weight:700;margin:4px 0 12px}.grid2{display:grid;grid-template-columns:1fr 1fr;gap:18px}.grid3{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:18px}@media(max-width:900px){.grid2{grid-template-columns:1fr}}
.pie{display:flex;justify-content:center}.pie svg{width:190px;height:190px}.plg{display:flex;flex-wrap:wrap;gap:4px 0;justify-content:center;margin-top:10px;font-size:12px;color:#c9cdd8}.plg span{white-space:nowrap}.plg b{color:#8b90a0;font-weight:400;margin-right:4px}
table{width:100%;border-collapse:collapse}td,th{padding:10px;border-bottom:1px solid #262a33;text-align:left;vertical-align:middle}th{color:#8b90a0;font-weight:500;font-size:12px;white-space:nowrap}th a{color:#8b90a0}th a.on{color:#fff}
.list td{white-space:nowrap}tr.sel td{background:#22262e}.dot{display:inline-block;width:8px;height:8px;border-radius:4px;background:#3ccf8e;margin-right:6px}
.flg{width:18px;height:12px;vertical-align:middle;margin-right:4px;border-radius:2px}
.kv{display:flex;justify-content:space-between;gap:16px;padding:9px 0;border-bottom:1px solid #262a33}.kv span{color:#8b90a0}.kv b{font-weight:500;text-align:right}
.tag{display:inline-block;font-size:11px;padding:1px 8px;border-radius:9px;background:#2a2e38;color:#c9cdd8}.tag.promo{background:#4a1b1f;color:#ff8a8a}.tag.warn{background:#4a3a14;color:#ffc46a}.tag.info{background:#1b2f4a;color:#8ab4ff}
.btn{display:inline-block;background:#262a33;border:1px solid #3a3f4c;color:#e6e8ee;border-radius:8px;padding:8px 14px;font-size:13.5px;cursor:pointer;font-family:inherit}.btn:hover{background:#2f343f}.btn.red{background:#e5383d;border-color:#ff5a5f;color:#fff}.btn.out{border-color:#7a2a2e;color:#ff7a7a;background:transparent}
.lnk{background:none;border:0;color:#8ab4ff;cursor:pointer;font:inherit;padding:0}.lnk.red{color:#ff7a7a}
.tg{background:#262a33;border:1px solid #3a3f4c;color:#aab;border-radius:6px;padding:3px 10px;cursor:pointer}.tg.on{background:#5a4510;border-color:#d6a520;color:#ffd24a}
form.inl{display:inline}.srch{display:flex;gap:8px}.srch input{min-width:260px}
input,select,textarea{background:#15171c;border:1px solid #3a3f4c;color:#fff;border-radius:8px;padding:9px 12px;font:inherit}textarea{width:100%;min-height:90px}
.frm{display:flex;flex-direction:column;gap:10px}.frm label{color:#aab;font-size:13px;margin-bottom:-6px}.frm .row{display:flex;gap:10px;flex-wrap:wrap}.chk{display:flex;gap:8px;align-items:center;color:#c9cdd8!important;margin:0!important}
.pager{display:flex;gap:6px;align-items:center;margin-top:14px;flex-wrap:wrap}.pager a{padding:5px 11px;border:1px solid #2a2e38;border-radius:6px;color:#c9cdd8}.pager a.on{background:#2a1518;border-color:#7a2a2e;color:#ff7a7a}.pager .mut{margin-right:auto}
pre{background:#121418;border:1px solid #262a33;border-radius:8px;padding:12px;overflow:auto;max-height:600px;font-size:12px;white-space:pre-wrap}code{background:#262a33;border-radius:4px;padding:1px 5px}
.help li{margin-bottom:8px;color:#c9cdd8}
.login{max-width:400px;margin:12vh auto;background:#1c1f26;border:1px solid #2a2e38;border-radius:14px;padding:28px}.login h1{font:900 26px "Arial Black",Arial;margin:0 0 8px}.login form{display:flex;flex-direction:column;gap:10px;margin-top:16px}
.err{background:#4a1b1f;color:#ff9a9a;border-radius:8px;padding:8px 12px;margin-top:10px}
</style></head><body>';
}
function foot() {
    echo '<script>(function(){var cs=document.querySelectorAll(".chart");for(var j=0;j<cs.length;j++)(function(c){var t=c.querySelector(".tip");
c.addEventListener("mousemove",function(e){var r=e.target;if(!r.getAttribute||!r.getAttribute("data-v")){t.style.display="none";return;}
var b=c.getBoundingClientRect();t.innerHTML="";var ti=document.createElement("i");ti.style.background=r.getAttribute("fill")||"#888";var tb=document.createElement("b");tb.textContent=r.getAttribute("data-v");t.appendChild(ti);t.appendChild(tb);t.appendChild(document.createTextNode(r.getAttribute("data-l")));
t.style.display="block";var x=e.clientX-b.left+14;if(x+t.offsetWidth>b.width)x=e.clientX-b.left-t.offsetWidth-10;t.style.left=x+"px";t.style.top=(e.clientY-b.top-44)+"px";});
c.addEventListener("mouseleave",function(){t.style.display="none";});})(cs[j]);})();</script></body></html>';
}
