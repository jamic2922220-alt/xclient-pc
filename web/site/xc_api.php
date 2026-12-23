<?php
/* =====================================================================
 *  X CLIENT — akkaunt API (boost-top.com/mmb/xc_api.php)
 *  O'yin ichidagi X CLIENT menyusi (index.html) shu fayl bilan ishlaydi:
 *  ro'yxatdan o'tish, kirish, profil, bulutga saqlash, do'stlar, haftalik TOP,
 *  o'yin vaqti (XP) va xatolik loglari.
 *
 *  Ma'lumotlar xc_data/ papkasida, har biri "<?php exit; ?>" bilan boshlanadigan
 *  .php fayllarda saqlanadi — brauzerdan o'qib bo'lmaydi. MySQL kerak emas.
 *  PHP 5.6+ / 7 / 8.
 * ===================================================================== */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

define('XC_DIR', __DIR__ . '/xc_data');
define('XC_GUARD', "<?php exit; ?>\n");
define('XP_PER_MIN', 1);          // har bir o'ynalgan daqiqa uchun XP
define('XP_PER_LEVEL', 1000);
define('XP_PER_KILL', 2);         // har kill uchun XP (jang statistikasi orqali)

/* Admin "hamma uchun" deb belgilagan paketlar har bir XClient.exe ga "id~versiya" ko'rinishida qo'shiladi:
 * versiya oshirilsa, eski nusxa olib tashlanib yangisi o'rnatiladi (sborka yangilanishi). */
define('SPRAY_DEFAULT_VER', 20261026);   // spray_default.wad almashtirilsa - oshiring (hammaga qayta o'rnatiladi)
function with_forced_packs($o, $d) {
    // spray hammada bir xil - X CLIENT logotipi. sprays: tempdecal.wad hajmi - launcher farq qilsa qayta yozadi
    unset($o['spray'], $o['sprays']);
    unset($o['sprayh']);
    if (is_file(__DIR__ . '/spray_default.wad')) { $o['spray'] = SPRAY_DEFAULT_VER; $o['sprays'] = filesize(__DIR__ . '/spray_default.wad'); $o['sprayh'] = hash_file('sha256', __DIR__ . '/spray_default.wad'); }
    $mine = array_filter(explode(',', isset($o['packs']) ? $o['packs'] : ''));
    $all = array();
    foreach ((array)@scandir(__DIR__ . '/packs') as $id) {
        if (!preg_match('/^[a-z0-9_\-]{1,40}$/', $id) || !is_dir(__DIR__ . "/packs/$id/files")) continue;
        $m = json_decode((string)@file_get_contents(__DIR__ . "/packs/$id/pack.json"), true);
        if (empty($m['all'])) continue;
        $all[] = $id . '~' . max(1, isset($m['ver']) ? (int)$m['ver'] : 1);
        $mine = array_diff($mine, array($id));
    }
    $o['packs'] = implode(',', array_merge($all, $mine));
    return $o;
}
/* Muammo tafsiloti: bitta kompyuter bir xil muammoni 3 soat ichida qayta yuborsa - yangi qator emas, hisoblagich (n) oshadi */
function probx_add($k, $who, $det) {
    $l = rd('probs_x', array());
    for ($i = count($l) - 1; $i >= 0 && $i >= count($l) - 30; $i--) if ($l[$i]['k'] === $k && $l[$i]['d'] === $who && time() - $l[$i]['t'] < 3 * 3600) {
        $l[$i]['n'] = (isset($l[$i]['n']) ? $l[$i]['n'] : 1) + 1; $l[$i]['t'] = time(); $l[$i]['x'] = $det; $l[$i]['v'] = clean_str(p('v'), 20); wr('probs_x', $l); return; }
    $l[] = array('t' => time(), 'k' => $k, 'd' => $who, 'v' => clean_str(p('v'), 20), 'x' => $det); if (count($l) > 60) $l = array_slice($l, -60); wr('probs_x', $l);
}
/* Antivirus/sandbox tekshiruv mashinasi: haqiqiy videokartasiz (Basic Display) va kichik RAM yoki chet eldan, yoki Windows Server/LTSB obrazi.
 * Ular launcherni 1-2 marta ochib ketadi - statistikada "bir marta ochib ketgan o'yinchi" bo'lib ko'rinmasin */
function dev_sandbox($o) {
    $g = isset($o['hw']['gpu']) ? strtolower($o['hw']['gpu']) : ''; $ram = isset($o['hw']['ram']) ? (int)$o['hw']['ram'] : 0;
    $cc = isset($o['cc']) ? $o['cc'] : ''; $os = isset($o['os']) ? $o['os'] : '';
    if (strpos($os, 'LTSB') !== false) return true;
    /* virtual mashina videokartasi (Hyper-V, VMware, VirtualBox, QEMU, "Standard VGA") va O'rta Osiyodan emas - antivirus tekshiruv mashinasi */
    $local = $cc === '' || in_array($cc, array('uz', 'kz', 'tj', 'kg', 'tm', 'af', 'ru'), true);
    foreach (array('hyper-v', 'virtual machine bus', 'vmware', 'virtualbox', 'qxl', 'red hat', 'standard vga', 'bochs', 'parallels') as $vg)
        if (strpos($g, $vg) !== false && (!$local || ($ram > 0 && $ram <= 2100))) return true;
    /* O'rta Osiyodan tashqari: 2 GB gacha xotira, videokarta nomi yo'q, server videokartasi (ASPEED) yoki IoT Enterprise - tekshiruv mashinasi */
    if (!$local && (($ram > 0 && $ram <= 2100) || $g === '' || strpos($g, 'aspeed') !== false || stripos($os, 'IoT Enterprise') !== false)) return true;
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
function out($a) { $j = json_encode($a); if ($j === false) $j = json_encode(utf8_fix($a)); echo $j === false ? '{"ok":false,"err":"enc"}' : $j; exit; }
function fail($code, $msg) { out(array('ok' => false, 'err' => $code, 'msg' => $msg)); }
function p($k, $def = '') { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : (isset($_GET[$k]) ? trim((string)$_GET[$k]) : $def); }

function ensure_dir() {
    if (!is_dir(XC_DIR)) {
        @mkdir(XC_DIR, 0755, true);
        @mkdir(XC_DIR . '/users', 0755, true);
        @file_put_contents(XC_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents(XC_DIR . '/index.html', '');
    }
    if (!is_dir(XC_DIR . '/users')) @mkdir(XC_DIR . '/users', 0755, true);
    if (!is_file(XC_DIR . '/.htaccess')) @file_put_contents(XC_DIR . '/.htaccess', "Require all denied\nDeny from all\n");
    if (!is_file(XC_DIR . '/index.html')) @file_put_contents(XC_DIR . '/index.html', '');
    if (!is_writable(XC_DIR)) fail('storage', 'xc_data papkasiga yozib bo\'lmadi (ruxsat 755 kerak)');
}
function rd($name, $def) {
    $f = XC_DIR . '/' . $name . '.php';
    if (!is_file($f)) return $def;
    $s = @file_get_contents($f);
    if ($s === false) return $def;
    $j = json_decode(substr($s, strlen(XC_GUARD)), true);
    return is_array($j) ? $j : $def;
}
/* noto'g'ri UTF-8 (masalan baytlab kesilgan kirill harfi) json_encode ni false qiladi - fayl bo'sh qolib, akkaunt yo'qolardi.
 * Shuning uchun: avval tozalab qayta urinamiz, baribir bo'lmasa - eski faylga umuman tegmaymiz */
function utf8_fix($v) {
    if (is_array($v)) { $o = array(); foreach ($v as $k => $x) $o[is_string($k) ? utf8_fix($k) : $k] = utf8_fix($x); return $o; }
    if (!is_string($v) || preg_match('//u', $v)) return $v;
    return function_exists('mb_convert_encoding') ? mb_convert_encoding($v, 'UTF-8', 'UTF-8') : preg_replace('/[\x80-\xff]/', '?', $v);
}
function wr($name, $data) {
    $j = json_encode($data);
    if ($j === false) $j = json_encode(utf8_fix($data));
    if ($j === false) return false;
    $f = XC_DIR . '/' . $name . '.php';
    $tmp = $f . '.' . mt_rand() . '.tmp';
    if (file_put_contents($tmp, XC_GUARD . $j, LOCK_EX) === false) { @unlink($tmp); return false; }
    return @rename($tmp, $f);
}
/* butun yozish jarayonini bitta qulf ostida bajaramiz (bir vaqtda ikki so'rov) */
$LOCK = null;
function lock() {
    global $LOCK;
    if ($LOCK) return;                                   // bir so'rovda ikkinchi marta - o'zini o'zi kutib qolmasin
    $LOCK = fopen(XC_DIR . '/.lock', 'c');
    if ($LOCK) flock($LOCK, LOCK_EX);
}

function unlock() { global $LOCK; if ($LOCK) { flock($LOCK, LOCK_UN); fclose($LOCK); $LOCK = null; } }   // tarmoqqa chiqishdan oldin - boshqa so'rovlar kutib qolmasin

/* oddiy chastota cheklovi: $key bo'yicha $win soniyada nechta hodisa bo'lgani (xc_data/rl/) */
function rl_count($key, $win) {
    $x = rd('rl/' . substr(sha1($key), 0, 24), array());
    $n = 0; foreach ($x as $t) if (time() - $t < $win) $n++;
    return $n;
}
function rl_add($key, $win) {
    @mkdir(XC_DIR . '/rl', 0755, true);
    $k = 'rl/' . substr(sha1($key), 0, 24); $x = rd($k, array()); $y = array();
    foreach ($x as $t) if (time() - $t < $win) $y[] = $t;
    $y[] = time(); wr($k, array_slice($y, -200));
}
/* istalgan turdagi fayllar uchun (jonli ko'rinish rasmlari) */
function cap_dir_any($dir, $mask, $max) {
    $all = (array)glob($dir . '/' . $mask);
    if (count($all) <= $max) return;
    usort($all, function ($a, $b) { return filemtime($a) - filemtime($b); });
    foreach (array_slice($all, 0, count($all) - $max) as $f) @unlink($f);
}
/* papkadagi fayllar sonini cheklash: eng eskilarini o'chiradi */
function cap_dir($dir, $max) {
    $all = (array)glob($dir . '/*.php');
    if (count($all) <= $max) return;
    usort($all, function ($a, $b) { return filemtime($a) - filemtime($b); });
    foreach (array_slice($all, 0, count($all) - $max) as $f) @unlink($f);
}
/* Kompyuter (XCLauncher) ma'lumotlariga kirish: menyu o'z kaliti (k) bilan, launcher esa
 * o'sha IP dan yaqinda 'hello' yuborgan bo'lsa. Kalit boshqa hech kimga berilmaydi. */
function ip_key() { return 'ip/' . substr(sha1(client_ip() . 'xc'), 0, 24); }
function ip_dev($maxAge) { $m = rd(ip_key(), null); return ($m && time() - $m['t'] <= $maxAge) ? $m['d'] : ''; }
/* kompyuter ma'lumotiga (saqlangan kirish tokeni ham bor) faqat shu kompyuterning maxfiy kaliti bilan: bitta IP dagi (internet-kafe,
 * mobil internet) boshqa odam IP orqali kira olmasin. Kalitni menyu launcher ochilgach bir marta oladi (opts) */
function dev_ok($d, $o) { $k = p('k'); return $k !== '' && !empty($o['k']) && hash_equals($o['k'], $k); }
function ukey($login) { return 'users/' . strtolower($login); }
/* login: bo'shliq -> _, tutuq belgilar (o', g') olib tashlanadi, kirill harflari lotinchaga - o'yinchi "Ali Valiyev" yoki
 * "Шерзод" yozsa ham ro'yxatdan o'tadi (oldin "Login 3-20 belgi" xatosi chiqib, ko'pchilik to'xtab qolardi) */
function login_norm($s) {
    $s = trim((string)$s);
    $tr = array('А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Е'=>'E','Ё'=>'Yo','Ж'=>'J','З'=>'Z','И'=>'I','Й'=>'Y','К'=>'K','Л'=>'L','М'=>'M','Н'=>'N','О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','У'=>'U','Ф'=>'F','Х'=>'X','Ц'=>'Ts','Ч'=>'Ch','Ш'=>'Sh','Щ'=>'Sh','Ъ'=>'','Ы'=>'I','Ь'=>'','Э'=>'E','Ю'=>'Yu','Я'=>'Ya','Ў'=>'O','Қ'=>'Q','Ғ'=>'G','Ҳ'=>'H',
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'j','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'x','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sh','ъ'=>'','ы'=>'i','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya','ў'=>'o','қ'=>'q','ғ'=>'g','ҳ'=>'h');
    $s = strtr($s, $tr);
    $s = str_replace(array("'", '`', "\xCA\xBB", "\xCA\xBC", "\xE2\x80\x98", "\xE2\x80\x99"), '', $s);   // o' g' tutuqlari
    $s = preg_replace('/[\s\-\.]+/', '_', $s);
    return substr(preg_replace('/_+/', '_', $s), 0, 20);
}
function user($login) { return preg_match('/^[A-Za-z0-9_]{3,20}$/', (string)$login) ? rd(ukey($login), null) : null; }   // login fayl nomi bo'ladi: ../ bilan boshqa fayllarni o'qib bo'lmasin
function save_user($u) { wr(ukey($u['login']), $u); }
function week_id() { return date('o-W'); }

function auth() {
    $t = isset($_POST['token']) ? trim((string)$_POST['token']) : '';   // faqat POST: GET manzillar loglarga tushadi
    if (!preg_match('/^[a-f0-9]{40}$/', $t)) fail('auth', 'Qayta kiring');
    $tokens = rd('tokens', array());
    if (empty($tokens[$t])) fail('auth', 'Qayta kiring');
    $u = user($tokens[$t]);
    if (!$u) fail('auth', 'Qayta kiring');
    return $u;
}
function new_token($login) {
    $t = bin2hex(function_exists('random_bytes') ? random_bytes(20) : openssl_random_pseudo_bytes(20));
    $tokens = rd('tokens', array());
    $l = strtolower($login); $mine = array_keys($tokens, $l);
    foreach (array_slice($mine, 0, max(0, count($mine) - 19)) as $old) unset($tokens[$old]);   // bir akkauntga 20 tagacha kirish (8 edi: telefon + bir necha kompyuterda tez-tez kirilsa, kompyuterdagi eski kirish o'chib, yana login so'ralardi)
    $tokens[$t] = $l;
    wr('tokens', $tokens);
    return $t;
}
function level($xp) { return (int)floor($xp / XP_PER_LEVEL) + 1; }
function is_online($u) { return !empty($u['seen']) && time() - $u['seen'] < 150; }

/* profilni mijozga beriladigan ko'rinishi (parol xeshisiz) */
function pub($u, $full) {
    $r = array(
        'id' => $u['id'], 'login' => $u['login'], 'name' => $u['name'],
        'xp' => (int)$u['xp'], 'level' => level($u['xp']), 'lvlxp' => (int)$u['xp'] % XP_PER_LEVEL, 'lvlmax' => XP_PER_LEVEL,
        'vip' => !empty($u['vip']), 'online' => is_online($u), 'seen' => isset($u['seen']) ? (int)$u['seen'] : 0,
        'avc' => isset($u['avc']) ? $u['avc'] : '',
        'av' => !empty($u['avt']) ? 'xc_api.php?a=av&l=' . strtolower($u['login']) . '&t=' . $u['avt'] : '',
        'server' => is_online($u) && !empty($u['server']) ? $u['server'] : '', 'map' => is_online($u) && !empty($u['map']) ? $u['map'] : '',
        'mob' => is_online($u) && !empty($u['mobt']) && time() - (int)$u['mobt'] < 150 ? 1 : 0,
    );
    if ($full) $r['mobl'] = !empty($u['mob']) ? 1 : 0;   // telefon ilovasi ulanganmi (menyu kartasi)
    $st = isset($u['st']) && is_array($u['st']) ? $u['st'] : array();
    $r['ach'] = isset($u['ach']) ? array_keys($u['ach']) : array();
    $ch = rd('champ', array()); $r['champ'] = !empty($ch['login']) && $ch['login'] === strtolower($u['login']);
    if (!empty($u['clan'])) $r['clan'] = $u['clan'];
    if (!empty($u['last'])) $r['last'] = $u['last'];
    if (!empty($u['dly']['s'])) $r['streak'] = (int)$u['dly']['s'];
    $r['rp'] = (int)@$u['rp']; $r['rank'] = rank_of((int)@$u['rp']);
    if (!empty($u['nc'])) $r['nc'] = $u['nc'];
    if (!empty($u['frame'])) $r['frame'] = $u['frame'];
    if (!empty($u['duels'])) $r['duels'] = $u['duels'];
    $r['st'] = array('k' => (int)@$st['k'], 'd' => (int)@$st['d'], 'g' => (int)@$st['g'], 't' => (int)@$st['t'], 'best' => (int)@$st['best'],
        'wk' => (isset($u['wkkid']) && $u['wkkid'] === week_id()) ? (int)$u['wkk'] : 0);
    if ($full) {
        $w = isset($st['wpn']) ? $st['wpn'] : array(); arsort($w); $r['st']['wpn'] = array_slice($w, 0, 6, true);
        $sv = isset($st['srv']) ? $st['srv'] : array(); uasort($sv, function ($a, $b) { return $b['k'] - $a['k']; }); $r['st']['srv'] = array_slice($sv, 0, 5, true);
        $r['email'] = isset($u['email']) ? preg_replace('/^(.).*(@.*)$/', '$1*****$2', $u['email']) : '';
        $r['tg'] = isset($u['tg']) ? $u['tg'] : '';
        $r['created'] = $u['created'];
        $r['pwchanged'] = isset($u['pwchanged']) ? $u['pwchanged'] : $u['created'];
        $r['cloud'] = isset($u['cloud']) ? $u['cloud'] : null;
        $r['refby'] = isset($u['refby']) ? $u['refby'] : '';
        $r['bf'] = !empty($u['bf']) ? 1 : 0;
        $r['refs'] = isset($u['refs']) ? count($u['refs']) : 0;
        $r['cloudt'] = isset($u['cloudt']) ? $u['cloudt'] : 0;
        $r['devices'] = isset($u['devices']) ? count($u['devices']) : 0;
        $r['friends'] = isset($u['friends']) ? $u['friends'] : array();
        $r['week'] = (isset($u['wk']) && $u['wk'] === week_id()) ? (int)$u['wkxp'] : 0;
        $r['wkst'] = isset($u['wkst']) ? $u['wkst'] : new stdClass();
        $r['tglinked'] = !empty($u['tgid']) ? 1 : 0;
        $r['chests'] = chests_avail($u);
        $r['inv'] = inv_of($u);
    }
    return $r;
}
/* ---- admin sozlamalari (admin.php yozadi): telegram, e'lonlar, api kalitlar ---- */
function xc_cfg() { static $c = null; if ($c === null) $c = rd('config', array()); return $c; }
/* Rasmiy launcher imzosi (HMAC-SHA256). Rasmiy build &ts= va &sig= yuboradi: sig = HMAC(secret, "a|d|ts").
 * secret FAQAT serverda (config['apisig_secret']) va rasmiy build ichida - ochiq kodda yo'q.
 * 1-bosqich: natija faqat statistika uchun ishlatiladi, hech bir so'rov rad etilmaydi. */
function apisig_ok() {
    $c = xc_cfg(); $sec = isset($c['apisig_secret']) ? (string)$c['apisig_secret'] : '';
    if ($sec === '') return false;                         // sir hali qo'yilmagan
    $ts = (int)p('ts'); $sig = (string)p('sig');
    if ($ts <= 0 || $sig === '' || abs(time() - $ts) > 3600) return false;  // yo'q yoki eski (replay oldini olish)
    return hash_equals(hash_hmac('sha256', p('a') . '|' . p('d') . '|' . $ts, $sec), $sig);
}
function client_ip() { return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''; }
/* IP -> davlat kodi (geo.php bilan bir xil kesh: xc_data/geo.php) */
function geo_cc($ip) {
    if (!preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', $ip) || preg_match('/^(10|127|192\.168|172\.(1[6-9]|2\d|3[01]))\./', $ip)) return '';
    $c = rd('geo', array());
    if (isset($c[$ip]) && time() - $c[$ip][1] < 30 * 86400) return $c[$ip][0];
    $ctx = stream_context_create(array('http' => array('timeout' => 2)));
    $r = json_decode((string)@file_get_contents('http://ip-api.com/json/' . $ip . '?fields=countryCode', false, $ctx), true);
    $cc = isset($r['countryCode']) ? strtolower($r['countryCode']) : '';
    $c[$ip] = array($cc, time());
    if (count($c) > 5000) $c = array_slice($c, -4000, null, true);
    wr('geo', $c);
    return $cc;
}
/* Telegram xabarnoma (admin.php > Telegram bo'limida yoqiladi) */
function tg_notify($event, $text) {
    $c = xc_cfg();
    if (empty($c['tg_token']) || empty($c['tg_chat'])) return;
    if (empty($c['tg_ev'][$event]) && !($event === 'cheat' && !isset($c['tg_ev']['cheat']))) return;   // chit shikoyati - sozlanmagan bo'lsa ham yoqiq
    if (rl_count('tg', 3600) >= 30) return;              // soatiga 30 tadan ko'p xabar yubormaymiz
    rl_add('tg', 3600);
    $ctx = stream_context_create(array('http' => array('method' => 'POST', 'timeout' => 3,
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query(array('chat_id' => $c['tg_chat'], 'text' => $text, 'disable_web_page_preview' => 1)))));
    @file_get_contents('https://api.telegram.org/bot' . $c['tg_token'] . '/sendMessage', false, $ctx);
}
/* ---- reyting (RP): kill +2, o'lim -1.5 (0 dan pastga tushmaydi). Unvon RP bo'yicha ---- */
function rank_of($rp) { $r = array(array(0, 'bronze'), array(400, 'silver'), array(900, 'gold'), array(1600, 'plat'), array(2500, 'diamond'), array(3600, 'legend')); $o = 'bronze'; foreach ($r as $x) if ($rp >= $x[0]) $o = $x[1]; return $o; }
/* ---- sandiq: har darajada bittadan + bonuslar (duel g'alabasi, 7 kunlik ketma-ketlik) ---- */
function inv_of($u) { $i = isset($u['bag']) && is_array($u['bag']) ? $u['bag'] : array(); if (!isset($i['nc']) || !is_array($i['nc'])) $i['nc'] = array(); if (!isset($i['fr']) || !is_array($i['fr'])) $i['fr'] = array(); return $i; }
function chests_avail($u) { return max(0, level($u['xp']) - 1 + (int)@$u['chb'] - (int)@$u['cho']); }
function nick_colors() { return array('red', 'orange', 'yellow', 'green', 'cyan', 'blue', 'purple', 'pink'); }   // 10-darajadan bepul
function nick_rare() { return array('gold', 'neon', 'ice', 'toxic', 'rainbow'); }                               // faqat sandiqdan
function frames_rare() { return array('ffire', 'fice', 'fneon', 'ftoxic', 'flegend'); }
/* ---- duel: 2 do'st N daqiqa ichida kim ko'p kill qilsa (istalgan serverda) ---- */
function duel_finish($id) {
    $d = rd('duels/' . $id, null);
    if (!$d || $d['st'] !== 'on' || time() < $d['end'] + 60) return $d;   // 60 s kutish: oxirgi daqiqadagi kill'lar ham yetib kelsin
    $d['st'] = 'end'; $w = $d['ka'] > $d['kb'] ? 'a' : ($d['kb'] > $d['ka'] ? 'b' : '');
    $d['win'] = $w; wr('duels/' . $id, $d);
    foreach (array('a', 'b') as $side) {
        $x = user($d[$side]); if (!$x) continue;
        if (!isset($x['duels'])) $x['duels'] = array('w' => 0, 'l' => 0, 'd' => 0);
        if ($w === '') { $x['duels']['d']++; $x['xp'] = (int)$x['xp'] + 50; }
        elseif ($w === $side) { $x['duels']['w']++; $x['xp'] = (int)$x['xp'] + 150; $x['chb'] = (int)@$x['chb'] + 1; }
        else { $x['duels']['l']++; $x['xp'] = (int)$x['xp'] + 30; }
        $x['dres'] = $id; if (isset($x['duel']) && $x['duel'] === $id) unset($x['duel']);
        save_user($x);
    }
    return $d;
}
function duel_pub($d, $me) {
    if (!$d) return null;
    $a = strtolower($d['a']) === $me;
    return array('id' => $d['id'], 'st' => $d['st'], 'mins' => $d['mins'], 'start' => isset($d['start']) ? $d['start'] : 0, 'end' => isset($d['end']) ? $d['end'] : 0,
        'op' => $a ? $d['b'] : $d['a'], 'opn' => $a ? $d['bn'] : $d['an'], 'me_k' => $a ? $d['ka'] : $d['kb'], 'op_k' => $a ? $d['kb'] : $d['ka'],
        'win' => isset($d['win']) ? ($d['win'] === '' ? 'draw' : (($d['win'] === 'a') === $a ? 'me' : 'op')) : '');
}
/* ---- funksiya tugmalari (admin panel > Funksiyalar): biror funksiya muammo qilsa - faqat o'shani o'chirish ---- */
function feat_list() { return array('duel' => 'Duel', 'chest' => 'Sandiqlar', 'ring' => "Qo'ng'iroq", 'wall' => 'Profil devori', 'suggest' => "Do'st tavsiyalari", 'daily' => 'Kunlik mukofot',
    'feedback' => 'Taklif / shikoyat', 'particles' => 'Uchqun / qor', 'anim' => 'Animatsiyalar (ramka va h.k.)', 'holiday' => 'Bayram bezaklari', 'clicks' => 'Tugma statistikasi'); }
function feat_on($k) { $c = xc_cfg(); return !isset($c['feat'][$k]) || !empty($c['feat'][$k]); }
/* ---- menyu versiyalari: beta testerlar (IP yoki kompyuter ID) ---- */
function is_beta_tester() {
    $c = xc_cfg();
    if (!empty($c['beta_ips']) && in_array(client_ip(), $c['beta_ips'], true)) return true;
    $pc = ip_dev(3 * 86400);
    return $pc !== '' && !empty($c['beta_pcs']) && in_array($pc, $c['beta_pcs'], true);
}
/* bot nomi (t.me/NOM): admin panel saqlaganda yoziladi; bo'lmasa Telegram'dan (getMe) olib, keshda saqlaymiz */
function tg_botname() {
    $c = xc_cfg(); $bn = isset($c['tg_botname']) ? preg_replace('/[^A-Za-z0-9_]/', '', $c['tg_botname']) : '';
    if ($bn !== '' || empty($c['tg_token'])) return $bn;
    $k = rd('tgbn', array()); if (!empty($k['n']) && time() - (int)$k['t'] < 86400) return $k['n'];
    $me = json_decode((string)@file_get_contents('https://api.telegram.org/bot' . $c['tg_token'] . '/getMe', false, stream_context_create(array('http' => array('timeout' => 4)))), true);
    $bn = !empty($me['result']['username']) ? preg_replace('/[^A-Za-z0-9_]/', '', $me['result']['username']) : '';
    if ($bn !== '') wr('tgbn', array('n' => $bn, 't' => time()));
    return $bn;
}
function tg_api($m, $q, $to = 4) {
    $c = xc_cfg(); if (empty($c['tg_token'])) return null;
    $ctx = stream_context_create(array('http' => array('method' => 'POST', 'timeout' => $to, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query($q))));
    return json_decode((string)@file_get_contents('https://api.telegram.org/bot' . $c['tg_token'] . '/' . $m, false, $ctx), true);
}
function tg_send($chat, $text, $kb = null) {
    if (!$chat) return;
    $q = array('chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => 1);
    if ($kb) $q['reply_markup'] = json_encode($kb);
    tg_api('sendMessage', $q, 3);
}
define('TG_SITE', 'https://mmb.boost-top.com/');
function tg_is_admin($chat) { $c = xc_cfg(); return !empty($c['tg_chat']) && (string)$c['tg_chat'] === (string)$chat; }
/* O'yinchilar uchun bot: HTTPS webhook shart emas - getUpdates bilan olamiz.
 *  - har qanday API so'rovida 10 soniyada bir (qisqa so'rov);
 *  - cron (har daqiqa xc_api.php?a=tgtick): ~55 s "uzun kutish" - bot bir zumda javob beradi, kechasi ham. */
/* Webhook: Telegram xabarni o'zi saytga yuboradi (xc_api.php?a=tghook) - uzoq kutadigan PHP jarayoni kerak emas.
 * Sayt serverida xotira kam (≈800 MB): cron bilan 55 soniyalik getUpdates jarayoni xotira tugaganda o'ldirilib, boshqa so'rovlar ham uzilardi.
 * Webhook o'rnatilmasa (masalan Telegram saytga ulana olmasa) - eski getUpdates usuli zaxira bo'lib qoladi. */
function tg_wh_ok() { $w = rd('tgwh', array()); $c = xc_cfg(); return !empty($w['ok']) && !empty($c['tg_token']) && isset($w['tok']) && $w['tok'] === substr(md5($c['tg_token']), 0, 10); }
function tg_wh_ensure() {
    $c = xc_cfg(); if (empty($c['tg_bot']) || empty($c['tg_token'])) return;
    $w = rd('tgwh', array()); $tok = substr(md5($c['tg_token']), 0, 10);
    if (!empty($w['ok']) && isset($w['tok']) && $w['tok'] === $tok) return;
    if (!empty($w['t']) && time() - (int)$w['t'] < 600) return;           // muvaffaqiyatsiz urinishdan keyin 10 daqiqa kutamiz
    $sec = function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid(mt_rand(), true));
    wr('tgwh', array('ok' => 0, 't' => time(), 'tok' => $tok, 's' => $sec));
    $r = tg_api('setWebhook', array('url' => TG_SITE . 'xc_api.php?a=tghook', 'secret_token' => $sec, 'max_connections' => 4,
        'allowed_updates' => json_encode(array('message', 'callback_query'))), 8);
    wr('tgwh', array('ok' => !empty($r['ok']) ? 1 : 0, 't' => time(), 'tok' => $tok, 's' => $sec, 'err' => isset($r['description']) ? substr((string)$r['description'], 0, 120) : ''));
}
function tg_bot_poll($long = 0) {
    $c = xc_cfg();
    if (empty($c['tg_bot']) || empty($c['tg_token'])) return;
    $f = XC_DIR . '/tgpoll.lock';
    if (is_file($f) && time() - filemtime($f) < 10) return;
    $h = @fopen($f, 'c'); if (!$h || !flock($h, LOCK_EX | LOCK_NB)) return;
    touch($f);
    tg_wh_ensure();
    if (tg_wh_ok()) $long = -1;                           // webhook ishlayapti - getUpdates kerak emas (u bilan birga ishlamaydi ham)
    $t0 = time();
    if ($long >= 0) do {
        $st = rd('tgbot', array('off' => 0));
        $w = $long ? max(0, min(25, $long - (time() - $t0) - 3)) : 0;
        $ctx = stream_context_create(array('http' => array('timeout' => $w + 4)));
        $r = json_decode((string)@file_get_contents('https://api.telegram.org/bot' . $c['tg_token'] . '/getUpdates?timeout=' . $w . '&limit=30&offset=' . ((int)$st['off'] + 1), false, $ctx), true);
        if (!empty($r['result'])) {
            foreach ($r['result'] as $up) $st['off'] = max((int)$st['off'], (int)$up['update_id']);
            wr('tgbot', $st);                                 // avval belgilaymiz - xato bo'lsa ham bir xabarga ikki marta javob bermaymiz
            foreach ($r['result'] as $up) tg_update($up);
        }
        touch($f);
    } while ($long && time() - $t0 < $long - 5);
    $st = rd('tgbot', array('off' => 0));
    if (empty($st['cmds']) || $st['cmds'] !== 3) {         // Telegram'dagi "/" menyusi - bir marta
        $cm = array();
        foreach (array('me' => 'Statistikam (karta)', 'servers' => 'Serverlar va kirish', 'friends' => "Onlayn do'stlar", 'top' => 'Hafta TOP qotillari',
            'online' => "Kim o'ynayapti", 'gifts' => "Sovg'alar va seriya", 'clips' => 'Kliplarim', 'stop' => "Eslatmalarni o'chirish", 'eslatma' => 'Eslatmalarni yoqish', 'help' => 'Yordam') as $k => $v)
            $cm[] = array('command' => $k, 'description' => $v);
        $rr = tg_api('setMyCommands', array('commands' => json_encode($cm)));
        if (!empty($rr['ok'])) { $st['cmds'] = 3; wr('tgbot', $st); }
    }
    tg_bc_tick();
    flock($h, LOCK_UN); fclose($h);
}
function tg_update($up) {
    if (!empty($up['callback_query'])) { tg_callback($up['callback_query']); return; }
    if (empty($up['message']['text']) || empty($up['message']['chat']['id']) || $up['message']['chat']['type'] !== 'private') return;
    $chat = $up['message']['chat']['id']; $txt = trim($up['message']['text']);
    $GLOBALS['tg_me'] = '';
    $ans = tg_bot_answer($chat, $txt);
    $kb = tg_kb($GLOBALS['tg_me'] !== '' ? user($GLOBALS['tg_me']) : null, tg_is_admin($chat));
    if (is_array($ans)) {
        if (!empty($ans['photo'])) {                          // karta rasm bo'lib; Telegram rasmni ololmasa - oddiy matn
            $r = tg_api('sendPhoto', array('chat_id' => $chat, 'photo' => $ans['photo'], 'caption' => $ans['text'], 'reply_markup' => json_encode($kb)), 8);
            if (!empty($r['ok'])) return;
        }
        tg_send($chat, $ans['text'], !empty($ans['ikb']) ? array('inline_keyboard' => $ans['ikb']) : $kb);
        return;
    }
    tg_send($chat, $ans, $kb);
}
function tg_user_by_chat($chat) {
    foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php')); if ($x && !empty($x['tgid']) && (string)$x['tgid'] === (string)$chat) return $x; }
    return null;
}
/* inline tugmalar: do'stlik so'rovini qabul qilish / rad etish (fa:LOGIN, fd:LOGIN) */
function tg_callback($cq) {
    $chat = isset($cq['message']['chat']['id']) ? $cq['message']['chat']['id'] : (isset($cq['from']['id']) ? $cq['from']['id'] : 0);
    $data = isset($cq['data']) ? (string)$cq['data'] : ''; $note = '';
    if (preg_match('/^(fa|fd):([a-z0-9_]{3,20})$/', $data, $m) && $chat) {
        $me0 = tg_user_by_chat($chat);
        if (!$me0) $note = "Akkaunt ulanmagan";
        else {
            lock(); $u = user($me0['login']); $t = user($m[2]); $me = strtolower($u['login']); $fl = $m[2];
            if (!$t) { unlock(); $note = "O'yinchi topilmadi"; }
            else {
                foreach (array('friends', 'freq', 'fsent') as $k) { if (!isset($u[$k]) || !is_array($u[$k])) $u[$k] = array(); if (!isset($t[$k]) || !is_array($t[$k])) $t[$k] = array(); }
                $u['friends'] = array_map('strtolower', $u['friends']); $t['friends'] = array_map('strtolower', $t['friends']);
                if (!isset($u['freq'][$fl]) && !in_array($fl, $u['friends'])) { unlock(); $note = "So'rov topilmadi yoki eskirgan"; }
                elseif ($m[1] === 'fa') {
                    if (!in_array($fl, $u['friends'])) $u['friends'][] = $fl;
                    if (!in_array($me, $t['friends'])) $t['friends'][] = $me;
                    unset($u['freq'][$fl], $t['fsent'][$me], $u['fsent'][$fl], $t['freq'][$me]);
                    save_user($u); save_user($t); unlock(); $note = "✅ " . $t['name'] . " endi do'stingiz!";
                    if (!empty($t['tgid']) && empty($t['tgoff'])) tg_send($t['tgid'], "🤝 " . $u['name'] . " do'stlik so'rovingizni qabul qildi!");
                } else { unset($u['freq'][$fl], $t['fsent'][$me]); save_user($u); save_user($t); unlock(); $note = "So'rov rad etildi"; }
            }
        }
        if (isset($cq['message']['message_id'])) tg_api('editMessageReplyMarkup', array('chat_id' => $chat, 'message_id' => $cq['message']['message_id'], 'reply_markup' => json_encode(array('inline_keyboard' => array()))));
        if ($note !== '') tg_send($chat, $note);
    }
    tg_api('answerCallbackQuery', array('callback_query_id' => $cq['id']));
}
/* admin paneldan "Hammaga e'lon": navbat (tgbcq) - har tekshiruvda 20 tadan yuboriladi (Telegram cheklovi va sayt qotmasin) */
function tg_bc_tick() {
    $q = rd('tgbcq', null); if (!$q || empty($q['q'])) return;
    $part = array_splice($q['q'], 0, 20); wr('tgbcq', $q);
    $ok = 0; foreach ($part as $id) { $r = tg_api('sendMessage', array('chat_id' => $id, 'text' => $q['text'], 'disable_web_page_preview' => 1), 3); if (!empty($r['ok'])) $ok++; }
    $cur = rd('tgbcq', $q); $cur['ok'] = (int)@$cur['ok'] + $ok; wr('tgbcq', $cur);
}
/* menyudagi voqealar Telegramga (o'yinchi menyuda bo'lmasa): do'stlik so'rovi (qabul/rad tugmalari), do'stdan xabar */
function tg_fr_req($t, $u) {
    if (empty($t['tgid']) || !empty($t['tgoff']) || is_online($t)) return;
    tg_send($t['tgid'], "👋 " . $u['name'] . " sizga do'stlik so'rovi yubordi (" . level($u['xp']) . "-daraja).",
        array('inline_keyboard' => array(array(array('text' => '✅ Qabul qilish', 'callback_data' => 'fa:' . strtolower($u['login'])), array('text' => '✖ Rad etish', 'callback_data' => 'fd:' . strtolower($u['login']))))));
}
function tg_msg_note($t, $u, $txt) {
    tg_send($t['tgid'], "💬 " . $u['name'] . ": " . $txt . "\n\nJavob berish: X CLIENT → Do'stlar");
}
/* botdagi pastki tugmalar: ulangan o'yinchiga - hamma buyruqlar (eslatma/do'st xabari holatiga qarab), ulanmaganga - yordam; admin - qo'shimcha qator */
function tg_btns() { return array('📊 Statistikam' => '/me', "👥 Onlayn do'stlar" => '/friends', '🏆 Hafta TOP' => '/top', "🟢 Kim o'ynayapti" => '/online',
    '🎮 Serverlar' => '/servers', '🎬 Kliplarim' => '/clips', "🎁 Sovg'alar" => '/gifts',
    "🔕 Eslatmalarni o'chirish" => '/stop', '🔔 Eslatmalarni yoqish' => '/eslatma', "🙈 Do'st xabarlarini o'chirish" => '/dostoff', "🎮 Do'st xabarlarini yoqish" => '/doston', '❓ Yordam' => '/help',
    '📈 Bugun' => '/a_day', '⚑ Muammolar' => '/a_prob', '⚠ Xatolik xabarlari' => '/a_rep'); }
function tg_kb($u, $adm = false) {
    $rows = array();
    if ($u) {
        $rows[] = array(array('text' => '📊 Statistikam'), array('text' => '🎮 Serverlar'));
        $rows[] = array(array('text' => "👥 Onlayn do'stlar"), array('text' => '🏆 Hafta TOP'));
        $rows[] = array(array('text' => "🎁 Sovg'alar"), array('text' => '🎬 Kliplarim'), array('text' => "🟢 Kim o'ynayapti"));
        $rows[] = array(array('text' => empty($u['tgoff']) ? "🔕 Eslatmalarni o'chirish" : '🔔 Eslatmalarni yoqish'),
                        array('text' => empty($u['tgfroff']) ? "🙈 Do'st xabarlarini o'chirish" : "🎮 Do'st xabarlarini yoqish"));
    } else $rows[] = array(array('text' => '🎮 Serverlar'), array('text' => "🟢 Kim o'ynayapti"));
    if ($adm) $rows[] = array(array('text' => '📈 Bugun'), array('text' => '⚑ Muammolar'), array('text' => '⚠ Xatolik xabarlari'));
    $rows[] = array(array('text' => '❓ Yordam'));
    return array('keyboard' => $rows, 'resize_keyboard' => true, 'is_persistent' => true);
}
/* serverlar: hozir X CLIENT o'yinchilari o'ynayotgan serverlar (+ admin reklama serverlari) - "Kirish" tugmasi j.php orqali X CLIENT ni ochadi */
function tg_servers() {
    $sv = array();
    foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php'));
        if (!$x || !is_online($x) || empty($x['server']) || preg_match('/^(local|loopback|localhost|127\.|0\.0\.0\.0|10\.|192\.168\.)/i', $x['server'])) continue;
        $k = $x['server']; if (!isset($sv[$k])) $sv[$k] = array('n' => 0, 'map' => '');
        $sv[$k]['n']++; if (!empty($x['map'])) $sv[$k]['map'] = $x['map']; }
    foreach (rd('promo', array()) as $p) if (!empty($p['until']) && $p['until'] > time() && !empty($p['ip']) && preg_match('/^[\w.\-]+:\d+$/', $p['ip']) && !isset($sv[$p['ip']])) $sv[$p['ip']] = array('n' => 0, 'map' => '', 'title' => $p['title']);
    uasort($sv, function ($a, $b) { return $b['n'] - $a['n']; });
    $sv = array_slice($sv, 0, 8, true);
    if (!$sv) return "Hozir hech kim serverda emas. X CLIENT menyusida «Tezkor o'yin» - eng yaxshi serverni o'zi tanlaydi.";
    $txt = "🎮 Hozir X CLIENT o'yinchilari o'ynayotgan serverlar:"; $ikb = array(); $i = 0;
    foreach ($sv as $ip => $x) { $i++;
        $txt .= "\n\n" . $i . ". " . (!empty($x['title']) ? $x['title'] . "\n   " : '') . $ip . ($x['map'] !== '' ? " · " . $x['map'] : '') . ($x['n'] ? " · 👤 " . $x['n'] . " ta X CLIENT" : '');
        $ikb[] = array(array('text' => '▶ ' . $i . '. Kirish: ' . $ip, 'url' => TG_SITE . 'j.php?s=' . rawurlencode($ip))); }
    $txt .= "\n\n«Kirish» bosilsa X CLIENT o'zi ochilib, serverga ulanadi (kompyuterda).";
    return array('text' => $txt, 'ikb' => $ikb);
}
/* admin uchun qisqa hisobotlar */
function tg_admin_day() {
    @date_default_timezone_set('Asia/Tashkent'); $k = date('Y-m-d'); $dd = rd('daily/' . $k, array()); $pr = rd('probs/' . $k, array());
    $n = 0; $srv = 0; $tg = 0; foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php')); if (!$x) continue; if (is_online($x)) { $n++; if (!empty($x['server'])) $srv++; } if (!empty($x['tgid'])) $tg++; }
    $cr = isset($pr['game_crash']) ? count($pr['game_crash']) : 0; $jf = isset($pr['join_fail']) ? count($pr['join_fail']) : 0;
    return "📈 Bugun (" . date('d.m H:i') . ")\nX CLIENT ochganlar: " . (isset($dd['d']) ? count($dd['d']) : 0) . " kompyuter\nYangi o'rnatishlar: " . (isset($dd['n']) ? count($dd['n']) : 0)
        . "\nMenyu ochganlar: " . (isset($dd['m']) ? count($dd['m']) : 0) . "\nHozir onlayn: $n (serverda: $srv)\nO'yin yiqilishi: $cr · Serverga kira olmadi: $jf\nAkkauntlar: " . count((array)glob(XC_DIR . '/users/*.php')) . " · Botga ulangan: $tg";
}
function tg_admin_prob() {
    @date_default_timezone_set('Asia/Tashkent'); $pr = rd('probs/' . date('Y-m-d'), array()); $c = array(); foreach ($pr as $t => $ids) $c[$t] = count($ids); arsort($c);
    if (!$c) return "⚑ Bugun muammo qayd etilmadi.";
    $o = "⚑ Bugungi muammolar (kompyuterlar soni):"; foreach (array_slice($c, 0, 15, true) as $t => $n) $o .= "\n" . $t . ": " . $n;
    return $o . "\n\nBatafsil: admin panel → Muammolar";
}
function tg_admin_rep() {
    $o = "⚠ Oxirgi xatolik xabarlari:"; $i = 0;
    foreach (array_slice(array_reverse((array)glob(XC_DIR . '/reports/*.php')), 0, 5) as $f) { $x = rd('reports/' . basename($f, '.php'), null); if (!$x) continue; $i++;
        $acc = preg_match('/Akkaunt: ([^\n·]+)/u', (string)$x['log'], $m) ? trim($m[1]) : $x['who'];
        $srv = preg_match('/Server: ([^\n]+)/u', (string)$x['log'], $m2) ? trim($m2[1]) : '';
        $o .= "\n\n" . date('d.m H:i', $x['t']) . " · v" . $x['ver'] . "\n" . $acc . ($srv !== '' ? "\nServer: " . $srv : ''); }
    return $i ? $o . "\n\nTo'liq jurnal: admin panel → Xatolar" : "Xatolik xabarlari yo'q.";
}
function tg_bot_answer($chat, $txt) {
    $me = null;
    $bt = tg_btns(); if (isset($bt[$txt])) $txt = $bt[$txt];
    $me = tg_user_by_chat($chat);
    if ($me) $GLOBALS['tg_me'] = $me['login'];
    $cmd0 = strtolower(preg_replace('/@.*$/', '', $txt));
    if (tg_is_admin($chat)) {                              // faqat admin (admin panel > Telegram > Chat ID)
        if ($cmd0 === '/a_day') return tg_admin_day();
        if ($cmd0 === '/a_prob') return tg_admin_prob();
        if ($cmd0 === '/a_rep') return tg_admin_rep();
    }
    if ($cmd0 === '/servers') return tg_servers();
    if ($cmd0 === '/online' && !$me) {
        $n = 0; $srv = 0; foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php')); if ($x && is_online($x)) { $n++; if (!empty($x['server'])) $srv++; } }
        return "Hozir X CLIENT da: $n kishi ($srv tasi serverda o'ynayapti).";
    }
    if (preg_match('/^\/(dostoff|doston)$/i', $txt, $sm) && $me) {   // do'stlar o'yinga kirganda xabar
        lock(); $u = user($me['login']); if ($u) { if (strtolower($sm[1]) === 'dostoff') $u['tgfroff'] = 1; else unset($u['tgfroff']); save_user($u); } unlock();
        return strtolower($sm[1]) === 'dostoff' ? "Do'stlar o'yinga kirganda xabar bermayman. Qayta yoqish: /doston" : "Do'stlaringiz o'yinga kirganda xabar beraman. O'chirish: /dostoff";
    }
    if (preg_match('/^\/(stop|eslatma)$/i', $txt, $sm) && $me) {   // eslatmalarni o'chirish / yoqish
        lock(); $u = user($me['login']); if ($u) { if (strtolower($sm[1]) === 'stop') $u['tgoff'] = 1; else unset($u['tgoff']); save_user($u); } unlock();
        return strtolower($sm[1]) === 'stop' ? "Eslatmalar o'chirildi. Qayta yoqish: /eslatma" : "Eslatmalar yoqildi: kunlik sovg'a va seriya haqida kechqurun xabar beraman. O'chirish: /stop";
    }
    if (preg_match('/^\/start\s+lg(\d{8})$/', $txt, $m)) {   // telefon ilovasi: "Telegram orqali kirish" (t.me/bot?start=lgKOD)
        if (!$me) return "Bu Telegram hali X CLIENT akkauntiga ulanmagan - shuning uchun Telegram orqali kirib bo'lmaydi.\n\nBir marta ulash kerak (keyin har safar bir bosishda kirasiz):\n1) Ilovada \"Kirish\" > kompyuterdagi 6 xonali kod (yoki login/parol) bilan kiring.\n2) Ilovada ismingizga bosing > \"Telegram'ni ulash\".\nYoki kompyuterda: X CLIENT menyusi > Sozlamalar > Akkaunt > \"Telegram'ni ulash\". Ulaganingiz uchun 1 ta sandiq sovg'a!";
        lock(); $lg = rd('tglogin', array());
        if (empty($lg[$m[1]]) || time() - $lg[$m[1]]['t'] > 600) { unlock(); return "Kod eskirgan. Ilovada \"Telegram orqali kirish\" ni qayta bosing."; }
        $lg[$m[1]]['l'] = strtolower($me['login']); wr('tglogin', $lg); unlock();
        return "Tayyor, " . $me['name'] . "! Ilovaga qayting - akkauntingizga kirildi.";
    }
    if (preg_match('/^(?:\/link\s*|\/start\s+)?(\d{6})$/', $txt, $m)) {   // /start KOD - menyudagi QR yoki tugma (t.me/bot?start=KOD)
        $codes = rd('tglink', array());
        if (empty($codes[$m[1]]) || time() - $codes[$m[1]]['t'] > 900) return "Kod topilmadi yoki eskirgan. X CLIENT menyusida: Sozlamalar > Akkaunt > Telegram'ni ulash.";
        lock(); $codes = rd('tglink', array());          // ping/stat bilan bir vaqtda yozib, ma'lumot yo'qolmasin
        if (empty($codes[$m[1]])) return "Kod topilmadi yoki eskirgan.";
        $u = user($codes[$m[1]]['l']); if (!$u) return 'Akkaunt topilmadi.';
        $u['tgid'] = $chat; $gift = empty($u['tgbonus']);
        if ($gift) { $u['tgbonus'] = 1; $u['chb'] = (int)@$u['chb'] + 1; }   // ulash sovg'asi - bir marta sandiq
        save_user($u); unset($codes[$m[1]]); wr('tglink', $codes); unlock(); $GLOBALS['tg_me'] = $u['login'];
        return "Ulandi! Salom, " . $u['name'] . "." . ($gift ? "\n\xF0\x9F\x8E\x81 Sovg'a: 1 ta sandiq - X CLIENT menyusida oching!" : '') . "\nKechqurun kunlik sovg'a va seriya haqida eslatib turaman (o'chirish: /stop).\n/me - statistikam\n/friends - onlayn do'stlar\n/top - hafta qotillari\n/online - hozir o'ynayotganlar";
    }
    if (preg_match('/^\/start\s+site$/i', $txt)) {      // xclient.uz: "Telegram botga ulanish" - yangi versiya chiqqanda xabar
        lock(); $sb = rd('tgsubs', array()); $sb[(string)$chat] = time(); wr('tgsubs', $sb); unlock();
        if ($me) { lock(); $u = user($me['login']); if ($u && !empty($u['tgoff'])) { unset($u['tgoff']); save_user($u); } unlock(); }
        return "Salom! \xF0\x9F\x8E\xAE Siz X CLIENT yangiliklariga obuna bo'ldingiz.\nYangi versiya, turnir va muhim e'lonlar chiqqanda shu yerga xabar beraman.\n\n"
            . "\xF0\x9F\x93\xA5 Yuklab olish: xclient.uz\n\xF0\x9F\x93\xB1 Telefon uchun: xclient.uz/android\n/servers - serverlar\n/online - kim o'ynayapti\n/obuna_stop - xabarlarni o'chirish"
            . ($me ? '' : "\n\nX CLIENT akkauntingiz bo'lsa - menyuda Sozlamalar > Akkaunt > \"Telegram'ni ulash\": statistika, do'stlar va sovg'alar ham shu yerda bo'ladi.");
    }
    if (strtolower($txt) === '/obuna_stop' || (!$me && strtolower($txt) === '/stop')) {
        lock(); $sb = rd('tgsubs', array()); $was = isset($sb[(string)$chat]); unset($sb[(string)$chat]); wr('tgsubs', $sb); unlock();
        return $was ? "Yangiliklar xabarlari o'chirildi. Qayta yoqish: xclient.uz dagi \"Telegram\" tugmasi yoki /start site" : "Siz yangiliklarga obuna emassiz.";
    }
    if (!$me) return "Salom! Bu X CLIENT boti.\nAkkauntingizni ulash: X CLIENT menyusida Sozlamalar > Akkaunt > \"Telegram'ni ulash\" ni bosing va chiqqan 6 xonali kodni shu yerga yozing.";
    $cmd = strtolower(preg_replace('/@.*$/', '', $txt));
    if ($cmd === '/me' || $cmd === '/stats') {
        $st = isset($me['st']) ? $me['st'] : array(); $k = (int)@$st['k']; $d = (int)@$st['d'];
        $t = $me['name'] . " - " . level($me['xp']) . "-daraja (" . ((int)$me['xp'] % XP_PER_LEVEL) . "/" . XP_PER_LEVEL . " XP)\nKill: $k · O'lim: $d · K/D: " . ($d ? round($k / $d, 2) : $k) . "\nO'yinlar: " . (int)@$st['g'] . " · Soat: " . round((int)@$st['t'] / 3600, 1) . "\nEng zo'r o'yin: " . (int)@$st['best'] . " kill\nYutuqlar: " . (isset($me['ach']) ? count($me['ach']) : 0);
        return array('text' => $t, 'photo' => TG_SITE . 'card.php?u=' . rawurlencode(strtolower($me['login'])) . '&v=2&t=' . floor(time() / 1800));
    }
    if ($cmd === '/friends') {
        $on = array(); foreach ((isset($me['friends']) ? $me['friends'] : array()) as $fl) { $f = user($fl); if ($f && is_online($f)) $on[] = $f['name'] . (!empty($f['server']) ? ' - ' . $f['server'] . (!empty($f['map']) ? ' (' . $f['map'] . ')' : '') : ' - menyuda'); }
        return $on ? "Onlayn do'stlar:\n" . implode("\n", $on) : "Hozir onlayn do'st yo'q.";
    }
    if ($cmd === '/top') {
        $l = array(); $wk = week_id();
        foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php')); if ($x && isset($x['wkkid']) && $x['wkkid'] === $wk && !empty($x['wkk'])) $l[] = array($x['name'], (int)$x['wkk']); }
        usort($l, function ($a, $b) { return $b[1] - $a[1]; });
        $o = "Hafta qotillari:"; foreach (array_slice($l, 0, 10) as $i => $x) $o .= "\n" . ($i + 1) . ". " . $x[0] . " - " . $x[1] . " kill";
        return $l ? $o : "Bu hafta hali hech kim kill qilmadi.";
    }
    if ($cmd === '/online') {
        $n = 0; $srv = 0; foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php')); if ($x && is_online($x)) { $n++; if (!empty($x['server'])) $srv++; } }
        return "Hozir X CLIENT da: $n kishi ($srv tasi serverda o'ynayapti).";
    }
    if ($cmd === '/clips') {
        $o = array(); foreach (rd('clips', array()) as $c) if (strtolower($c['login']) === strtolower($me['login'])) { $o[] = $c; if (count($o) >= 5) break; }
        if (!$o) return "Sizda ulashilgan klip yo'q.\nX CLIENT menyusi → Demo → klipni tanlang → «Ulashish». Eng zo'r kliplar kanalga ham tushadi!";
        $t = "🎬 Kliplaringiz:"; foreach ($o as $c) $t .= "\n\n" . date('d.m H:i', $c['t']) . ($c['sec'] ? " · " . (int)$c['sec'] . " s" : '') . ($c['srv'] !== '' ? " · " . $c['srv'] : '') . "\n" . TG_SITE . 'clips.php?v=' . $c['id'];
        return $t;
    }
    if ($cmd === '/gifts' || $cmd === '/sovga') {
        @date_default_timezone_set('Asia/Tashkent'); $day = date('Y-m-d'); $yd = date('Y-m-d', time() - 86400);
        $dl = isset($me['dly']) && is_array($me['dly']) ? $me['dly'] : array('d' => '', 's' => 0); $s0 = (int)$dl['s']; $chb = (int)@$me['chb'];
        $t = "🎁 Sovg'alar\n";
        if ($dl['d'] === $day) $t .= "✅ Bugungi sovg'a olingan. Seriya: " . $s0 . " kun.";
        else { $ns = $dl['d'] === $yd ? $s0 + 1 : 1; $xp = $ns % 7 === 0 ? 200 : 20 + 10 * min(5, ($ns - 1) % 7);
            $t .= "⏳ Bugungi sovg'a hali olinmagan: +" . $xp . " XP" . ($ns % 7 === 0 ? " va SANDIQ" : '') . ".\n" . ($dl['d'] === $yd ? "Seriya: " . $s0 . " kun - bugun kirmasangiz 1-kundan boshlanadi!" : "Seriya 1-kundan boshlanadi."); }
        $left = 7 - ($s0 % 7); if ($dl['d'] === $day && $left < 7) $t .= "\n🗓 Sandiqqacha: yana " . $left . " kun.";
        $t .= $chb > 0 ? "\n📦 Ochilmagan sandiq: " . $chb . " ta - X CLIENT menyusida oching!" : "\n📦 Ochilmagan sandiq yo'q.";
        return $t . "\n\nSovg'ani olish: X CLIENT menyusini oching.";
    }
    return "Salom, " . $me['name'] . "! Pastdagi tugmalardan foydalaning:\n📊 Statistikam - darajangiz, kill, K/D\n👥 Onlayn do'stlar - kim qaysi serverda\n🏆 Hafta TOP - haftaning eng ko'p kill qilganlari\n🟢 Kim o'ynayapti - hozir X CLIENT da nechta kishi\n🎮 Serverlar - qayerda o'ynashyapti, bir bosishda kirish\n🎁 Sovg'alar - kunlik sovg'a, seriya, sandiqlar\n🎬 Kliplarim - ulashgan kliplaringiz\n🔕/🔔 Eslatmalar - kechki kunlik sovg'a eslatmasi\n🙈/🎮 Do'st xabarlari - do'stingiz o'yinga kirganda xabar";
}
/* Telegram eslatmalari (botga ulanganlar, /stop - o'chirish). 20 daqiqada bir tekshiriladi (har qanday API so'rovida, qulf bilan):
 *  - kechqurun 18-22 (Toshkent): kunlik seriya bor, bugun hali kirmagan - "seriya uzilmasin, bugun +N XP"
 *  - 3-14 kun kirmagan - haftada ko'pi bilan bir marta "sizni sog'indik" */
/* Do'st taklifi: yangi o'yinchi +100 XP va 1 sandiq, taklif qilgan +300 XP va 1 sandiq.
 * Xato bo'lsa matn qaytaradi ('' = muvaffaqiyat). $u ni o'zgartiradi, lekin saqlamaydi (chaqiruvchi saqlaydi). */
function ref_apply(&$u, $raw) {
    if (!empty($u['refby'])) return 'Taklif kodi allaqachon kiritilgan';
    $code = strtolower(preg_replace('/[^A-Za-z0-9_]/', '', (string)$raw));
    if ($code === '') return 'Taklif kodi bo\'sh';
    if ($code === strtolower($u['login'])) return 'O\'zingizni taklif qila olmaysiz';
    $inv = user($code);
    if (!$inv) return 'Bunday taklif kodi yo\'q';
    if (rl_count('ref' . client_ip(), 86400) >= 3) return 'Bugun bu tarmoqdan juda ko\'p taklif kiritildi';
    if (!empty($inv['devices']) && !empty($u['devices']) && array_intersect(array_keys($inv['devices']), array_keys($u['devices']))) return 'Bitta kompyuterdan o\'zingizni taklif qilib bo\'lmaydi';
    rl_add('ref' . client_ip(), 86400);
    $u['refby'] = strtolower($inv['login']); $u['xp'] = (int)$u['xp'] + 100; $u['chb'] = (int)@$u['chb'] + 1;
    if (!isset($inv['refs'])) $inv['refs'] = array();
    $inv['refs'][strtolower($u['login'])] = time(); $inv['xp'] = (int)$inv['xp'] + 300; $inv['chb'] = (int)@$inv['chb'] + 1;
    if (!isset($inv['msgs'])) $inv['msgs'] = array();
    $inv['msgs'][] = array('t' => time(), 'text' => "\xF0\x9F\x8E\x81 " . $u['name'] . " sizning taklifingiz bilan qo'shildi: +300 XP va 1 ta sandiq!");
    if (!isset($u['msgs'])) $u['msgs'] = array();
    $u['msgs'][] = array('t' => time(), 'text' => "\xF0\x9F\x8E\x81 Do'stingiz " . $inv['name'] . " taklifi uchun: +100 XP va 1 ta sandiq!");
    ach_check($inv); save_user($inv);
    if (!empty($inv['tgid']) && empty($inv['tgoff'])) tg_send($inv['tgid'], "\xF0\x9F\x8E\x81 " . $u['name'] . " sizning taklifingiz bilan X CLIENT'ga qo'shildi! +300 XP va 1 ta sandiq.");
    return '';
}

/* do'st o'yinga kirdi -> Telegram'i ulangan (ikki tomonlama) do'stlariga xabar. Bir juftga 3 soatda bir marta, ko'pi bilan 8 kishiga,
 * o'zi o'ynab turganlarga yubormaymiz. O'chirish: botda /dostoff */
function fr_play_notify($u, $srv, $map) {
    if (empty($u['friends'])) return;
    $me = strtolower($u['login']); $seen = rd('tgfn', array()); $now = time(); $sent = 0; $ch = false;
    foreach ($seen as $k => $t) if ($now - $t > 86400) { unset($seen[$k]); $ch = true; }
    foreach (array_slice(array_map('strtolower', (array)$u['friends']), 0, 40) as $fl) {
        if ($sent >= 8) break;
        $t = user($fl); if (!$t || empty($t['tgid']) || !empty($t['tgoff']) || !empty($t['tgfroff'])) continue;
        if (empty($t['friends']) || !in_array($me, array_map('strtolower', (array)$t['friends']))) continue;
        if (is_online($t) && !empty($t['server'])) continue;
        $key = $me . '|' . $fl; if (isset($seen[$key]) && $now - $seen[$key] < 3 * 3600) continue;
        $seen[$key] = $now; $ch = true; $sent++;
        tg_send($t['tgid'], "\xF0\x9F\x8E\xAE " . $u['name'] . " hozir o'ynayapti" . ($map !== '' ? ': ' . $map : '') . " \xC2\xB7 " . $srv . "\nQo'shilish: X CLIENT \xE2\x86\x92 Do'stlar \xE2\x86\x92 Kirish\n(Bu xabarlarni o'chirish: /dostoff)");
    }
    if ($ch) { lock(); $cur = rd('tgfn', array()); foreach ($seen as $k => $t) $cur[$k] = $t; foreach ($cur as $k => $t) if ($now - $t > 86400) unset($cur[$k]); wr('tgfn', $cur); unlock(); }
}
function aim_top($b) {
    $l = array(); foreach ($b as $lk => $x) $l[] = array('n' => $x['n'], 'k' => (int)$x['k'], 'h' => (int)$x['h']);
    usort($l, function ($a, $c) { return $c['k'] - $a['k'] ?: $c['h'] - $a['h']; });
    return array_slice($l, 0, 10);
}
function tg_remind_tick() {
    $c = xc_cfg();
    if (empty($c['tg_bot']) || empty($c['tg_token'])) return;
    $f = XC_DIR . '/tgremind.lock';
    if (is_file($f) && time() - filemtime($f) < 1200) return;
    $h = @fopen($f, 'c'); if (!$h || !flock($h, LOCK_EX | LOCK_NB)) return;
    touch($f);
    @date_default_timezone_set('Asia/Tashkent');
    $hr = (int)date('G'); $day = date('Y-m-d'); $yd = date('Y-m-d', time() - 86400); $sent = 0;
    foreach ((array)glob(XC_DIR . '/users/*.php') as $uf) {
        if ($sent >= 15) break;                                // bitta so'rovda ko'pi bilan 15 xabar (javob kechikmasin)
        $u = user(basename($uf, '.php'));
        if (!$u || empty($u['tgid']) || !empty($u['tgoff'])) continue;
        $seen = (int)@$u['seen']; $dl = isset($u['dly']) && is_array($u['dly']) ? $u['dly'] : array('d' => '', 's' => 0); $msg = '';
        if ($hr >= 18 && $hr < 22 && $dl['d'] === $yd && (int)$dl['s'] >= 1 && @$u['remd'] !== $day) {
            $st = (int)$dl['s'] + 1; $xp = $st % 7 === 0 ? 200 : 20 + 10 * min(5, ($st - 1) % 7);
            $msg = "\xF0\x9F\x94\xA5 " . $u['name'] . ", seriyangiz " . (int)$dl['s'] . " kun! Bugun X CLIENT ga kirsangiz: +" . $xp . " XP" . ($st % 7 === 0 ? " va SANDIQ" : '') . ".\nKirmasangiz seriya 1-kundan boshlanadi."
                . ($st % 7 !== 0 ? "\n🗓 Sandiqqacha: yana " . (7 - ($st % 7)) . " kun." : '') . ((int)@$u['chb'] > 0 ? "\n📦 Ochilmagan sandiq: " . (int)$u['chb'] . " ta!" : '');
            $u['remd'] = $day;
        } elseif ($hr >= 17 && $hr < 22 && $seen && time() - $seen > 3 * 86400 && time() - $seen < 14 * 86400 && time() - (int)@$u['remw'] > 7 * 86400) {
            $on = 0; foreach ((isset($u['friends']) ? $u['friends'] : array()) as $fl) { $fx = user($fl); if ($fx && !empty($fx['seen']) && time() - $fx['seen'] < 86400) $on++; }
            $msg = "Sizni sog'indik, " . $u['name'] . "! \xF0\x9F\x8E\xAE\n" . ($on ? $on . " ta do'stingiz bugun o'ynadi. " : '') . "Kunlik sovg'a va yangi imkoniyatlar kutyapti: botlar bilan mashq, do'stlar bilan LAN.\n(eslatmalarni o'chirish: /stop)";
            $u['remw'] = time();
        }
        if ($msg === '') continue;
        lock(); $u2 = user($u['login']); if ($u2) { foreach (array('remd', 'remw') as $k) if (isset($u[$k])) $u2[$k] = $u[$k]; save_user($u2); } unlock();
        tg_send($u['tgid'], $msg); $sent++;
    }
    flock($h, LOCK_UN); fclose($h);
}
/* Kunlik vazifalar: sana bo'yicha hammaga bir xil 3 ta vazifa. Bajarilishini menyu o'yin tarixidan hisoblaydi,
 * mukofot (XP) bu yerda kuniga bir marta beriladi. */
/* Yangi yil iventi: 15-dekabr - 10-yanvar. Vazifalar XP x1.5, 5 ta vazifa - cheklangan "Yangi yil" ramkasi (fny) */
function ny_event() {
    @date_default_timezone_set('Asia/Tashkent'); $md = (int)date('nd');
    if ($md < 1215 && $md > 110) return null;
    $y = (int)date('Y') + ($md >= 1215 ? 1 : 0);          // qaysi Yangi yil (2027)
    $end = mktime(23, 59, 59, 1, 10, $y);
    return array('y' => $y, 'end' => $end, 'goal' => 5);
}
function missions_today() {
    @date_default_timezone_set('Asia/Tashkent');
    $pool = array(
        array('min', array(30, 45, 60), 60), array('kills', array(20, 35, 50), 70), array('servers', array(2, 3), 40),
        array('xsrv', array(15, 30), 60), array('maps', array(2, 3, 4), 50), array('kd', array(10, 15), 80),
    );
    $seed = crc32(date('Y-m-d')) & 0x7fffffff; $out = array(); $used = array();
    for ($i = 0; count($out) < 3 && $i < 50; $i++) {
        $k = ($seed + $i * 7) % count($pool);
        if (isset($used[$k])) continue;
        $used[$k] = 1; $g = $pool[$k][1];
        $out[] = array('id' => $pool[$k][0], 'goal' => $g[($seed >> 4) % count($g)], 'xp' => $pool[$k][2]);
    }
    return $out;
}
/* vazifa progressi saytning o'z bugungi statistikasidan (stat orqali yig'iladi) - menyu ham shuni ko'rsatadi */
function mis_prog($u, $day, $id) {
    $ds = isset($u['dst'][$day]) && is_array($u['dst'][$day]) ? $u['dst'][$day] : array();
    $k = (int)@$ds['k']; $d = (int)@$ds['d']; $t = (int)@$ds['t'];
    if ($id === 'min' || $id === 'xsrv') return (int)floor($t / 60);
    if ($id === 'kills') return $k;
    if ($id === 'servers') return isset($ds['ips']) && is_array($ds['ips']) ? count($ds['ips']) : (isset($ds['srv']) && is_array($ds['srv']) ? count($ds['srv']) : 0);
    if ($id === 'maps') return isset($ds['maps']) && is_array($ds['maps']) ? count($ds['maps']) : 0;
    if ($id === 'kd') return $k >= $d ? $k : 0;
    return 0;
}
/* ---------- yutuqlar (achievement): shart bajarilganda bir marta beriladi, profilda nishon ---------- */
function ach_list() {
    return array(
        'k100' => array(100, 'k'), 'k1000' => array(1000, 'k'), 'k5000' => array(5000, 'k'),
        'best30' => array(30, 'best'), 'g100' => array(100, 'g'), 't10h' => array(36000, 't'), 't50h' => array(180000, 't'),
        'awp100' => array(100, 'w:awp'), 'ak500' => array(500, 'w:ak47'), 'knife10' => array(10, 'w:knife'), 'deagle100' => array(100, 'w:deagle'),
        'fr5' => array(5, 'fr'), 'ref3' => array(3, 'ref'), 'champ' => array(1, 'champ'), 'clan' => array(1, 'clan'),
        'k10000' => array(10000, 'k'), 'best50' => array(50, 'best'), 'g500' => array(500, 'g'), 't100h' => array(360000, 't'),
        'fr20' => array(20, 'fr'), 'streak7' => array(7, 'streak'), 'srv10' => array(10, 'srvn'), 'wall10' => array(10, 'wall'),
    );
}
function ach_check(&$u) {
    $st = isset($u['st']) ? $u['st'] : array(); $new = array();
    if (!isset($u['ach']) || !is_array($u['ach'])) $u['ach'] = array();
    foreach (ach_list() as $id => $a) {
        if (isset($u['ach'][$id])) continue;
        $f = $a[1];
        if (strpos($f, 'w:') === 0) { $wn = substr($f, 2); $v = isset($st['wpn'][$wn]) ? (int)$st['wpn'][$wn] : 0; }
        elseif ($f === 'fr') $v = isset($u['friends']) ? count($u['friends']) : 0;
        elseif ($f === 'ref') $v = isset($u['refs']) ? count($u['refs']) : 0;
        elseif ($f === 'champ') $v = !empty($u['champs']) ? 1 : 0;
        elseif ($f === 'clan') $v = !empty($u['clan']) ? 1 : 0;
        elseif ($f === 'streak') $v = isset($u['dly']['s']) ? (int)$u['dly']['s'] : 0;
        elseif ($f === 'srvn') $v = isset($st['srv']) ? count($st['srv']) : 0;
        elseif ($f === 'wall') $v = isset($u['walln']) ? (int)$u['walln'] : 0;
        else $v = isset($st[$f]) ? (int)$st[$f] : 0;
        if ($v >= $a[0]) { $u['ach'][$id] = time(); $new[] = $id; $u['xp'] = (int)$u['xp'] + 100; }   // har yutuq +100 XP
    }
    return $new;
}
/* hafta chempioni: o'tgan haftaning eng ko'p kill qilgani - toj nishoni (bir hafta) + 500 XP. Hafta almashgach birinchi so'rovda hisoblanadi */
function champ_update() {
    $prev = date('o-W', strtotime('-7 day')); $c = rd('champ', array());
    if (isset($c['wk']) && $c['wk'] === $prev) return $c;
    lock(); $c = rd('champ', array());                    // hafta almashganda ikki so'rov bir vaqtda kelsa - mukofot bir marta
    if (isset($c['wk']) && $c['wk'] === $prev) return $c;
    $best = null; $bk = 0;
    foreach (glob(XC_DIR . '/users/*.php') as $f) {
        $x = rd('users/' . basename($f, '.php'), null); if (!$x) continue;
        $k = (isset($x['wkkid']) && $x['wkkid'] === $prev) ? (int)$x['wkk'] : ((isset($x['wkkpid']) && $x['wkkpid'] === $prev) ? (int)$x['wkkp'] : 0);
        if ($k > $bk) { $bk = $k; $best = $x; }
    }
    $c = array('wk' => $prev, 'login' => $best ? strtolower($best['login']) : '', 'name' => $best ? $best['name'] : '', 'k' => $bk);
    wr('champ', $c);
    if ($best) {
        $best['champs'] = (isset($best['champs']) ? (int)$best['champs'] : 0) + 1; $best['xp'] = (int)$best['xp'] + 500;
        ach_check($best);
        if (!isset($best['msgs'])) $best['msgs'] = array();
        $best['msgs'][] = array('t' => time(), 'text' => "\xF0\x9F\x91\x91 Tabriklaymiz! Siz o'tgan haftaning chempionisiz ($bk kill). +500 XP va toj nishoni.");
        save_user($best); unlock();
        tg_notify('daily', "Hafta chempioni: " . $best['name'] . " - $bk kill");
    }
    return $c;
}
/* Telegram'ga kunlik hisobot: soat 9 dan keyin birinchi so'rovda, kuniga bir marta (cron kerak emas) */
function daily_report() {
    @date_default_timezone_set('Asia/Tashkent');
    if ((int)date('G') < 9) return;
    $c = xc_cfg(); if (empty($c['tg_token']) || empty($c['tg_ev']['daily'])) return;
    $today = date('Y-m-d'); $m = rd('dailyrep', array());
    if (isset($m['d']) && $m['d'] === $today) return;
    wr('dailyrep', array('d' => $today));                 // avval belgi: parallel so'rovlar ikki marta yubormasin
    $y = date('Y-m-d', strtotime('-1 day'));
    $x = rd('daily/' . $y, array('d' => array(), 'n' => array(), 'm' => array(), 'mn' => array()));
    $cnt = function ($a) { return is_array($a) ? count($a) : 0; };
    $users = 0; $newu = 0; $top = array(); $wk = week_id();
    foreach (glob(XC_DIR . '/users/*.php') as $f) {
        $u = rd('users/' . basename($f, '.php'), null); if (!$u) continue;
        $users++; if (!empty($u['created']) && date('Y-m-d', $u['created']) === $y) $newu++;
        if (isset($u['wkkid']) && $u['wkkid'] === $wk && !empty($u['wkk'])) $top[] = array($u['name'], (int)$u['wkk']);
    }
    usort($top, function ($a, $b) { return $b[1] - $a[1]; });
    $t = "X CLIENT - kecha ($y)\n"
        . "O'yinchilar: " . $cnt($x['d']) . " (yangi o'rnatish: " . $cnt($x['n']) . ")\n"
        . "NextClient menyu: " . $cnt($x['m']) . "\n"
        . "Akkauntlar: $users (kecha +$newu)\n"
        . "Klanlar: " . count((array)glob(XC_DIR . '/clans/*.php'));
    /* qurilmalar: kecha birinchi ochganlar (antivirus tekshiruvisiz), o'yinga yetganlar, faol eski launcherlar */
    $gs = rd('gh_stable', null); $lv = $gs && !empty($gs['version']) ? $gs['version'] : '';
    $nd = 0; $ng = 0; $nsb = 0; $act7 = 0; $old7 = 0; $now = time();
    foreach ((array)glob(XC_DIR . '/dev/*.php') as $f) { $o = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true); if (!$o) continue;
        if (dev_sandbox($o)) { if (!empty($o['first']) && date('Y-m-d', (int)$o['first']) === $y) $nsb++; continue; }
        if (!empty($o['first']) && date('Y-m-d', (int)$o['first']) === $y) { $nd++; if (!empty($o['fn']['game'])) $ng++; }
        if (!empty($o['seen']) && $now - (int)$o['seen'] < 7 * 86400) { $act7++; if ($lv !== '' && !empty($o['ver']) && version_compare($o['ver'], $lv, '<')) $old7++; } }
    $pr = rd('probs/' . $y, array()); $pc = function ($k) use ($pr) { return isset($pr[$k]) ? count($pr[$k]) : 0; };
    $t .= "\n\nYangi kompyuterlar: $nd (o'yinni ochdi: $ng)" . ($nsb ? ", antivirus tekshiruvi: $nsb" : '')
        . "\nYiqilishlar: o'yinda " . $pc('game_crash') . ", ochilmadi " . $pc('start_fail') . ", o'rnatilmadi " . ($pc('setup_fail') + $pc('dl_net'))
        . ($pc('upd_fail') ? ", yangilanmadi " . $pc('upd_fail') : '')
        . "\nServerga kirish: qotdi " . $pc('join_stuck') . ", kirolmay chiqdi " . $pc('join_fail') . ", sekin " . $pc('join_slow')
        . "\nYangilarning 1-o'yini: serverga urindi " . $pc('f1_join') . ", kirdi " . $pc('f1_in') . ", kira olmadi " . $pc('f1_fail') . ", qotdi " . $pc('f1_stuck')
        . "\nTelefon: yiqildi " . ($pc('mob_crash') + $pc('mob_anr')) . ", kira olmadi " . $pc('mob_join')
        . call_user_func(function () use ($y) { $sd = rd('sitedl', array()); $q = isset($sd[$y]) ? $sd[$y] : array(); $g = function ($k) use ($q) { return isset($q[$k]) ? (int)$q[$k] : 0; };
            return "\nxclient.uz: kirdi " . $g('visit') . ", PC yuklab oldi " . $g('pc') . ", APK " . $g('apk') . ", Instagram " . $g('ig') . ", Telegram bot " . $g('tg') . " (obunachilar: " . count((array)rd('tgsubs', array())) . ")"; })
        . "\nFaol (7 kun): $act7" . ($lv !== '' ? ", eski launcherda: $old7 (oxirgisi $lv)" : '');
    if ($top) { $t .= "\nHafta qotillari:"; foreach (array_slice($top, 0, 3) as $i => $r) $t .= "\n" . ($i + 1) . ". " . $r[0] . " - " . $r[1] . " kill"; }
    tg_notify('daily', $t);
}
function clean_str($s, $n) {
    $s = (string)preg_replace('/[\x00-\x1f<>"\\\\]/u', '', (string)$s);   // noto'g'ri UTF-8 bo'lsa preg_replace null qaytaradi - bo'sh satr
    return function_exists('mb_strcut') ? mb_strcut($s, 0, $n, 'UTF-8') : substr($s, 0, $n);   // harfni o'rtasidan kesmaydi
}

/* kunlik statistika (admin.php): xc_data/daily/YYYY-MM-DD.php  {d:{qurilma:1}, n:{yangi:1}, m:{menyu:1}} */
function day_mark($kind, $id, $isNew) {
    @mkdir(XC_DIR . '/daily', 0755, true);
    @date_default_timezone_set('Asia/Tashkent');
    $k = 'daily/' . date('Y-m-d');
    $x = rd($k, array('d' => array(), 'n' => array(), 'm' => array(), 'mn' => array()));
    if (!isset($x[$kind])) $x[$kind] = array();
    $x[$kind][$id] = 1;
    if ($isNew) $x['n'][$id] = 1;
    wr($k, $x);
}
function touch_device(&$u) {
    $d = p('device');
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d)) return;
    if (!isset($u['devices'])) $u['devices'] = array();
    $u['devices'][$d] = time();
}

ensure_dir();
$a = p('a');
/* 1-bosqich (faqat-log): imzoni tekshirib, 'hello' bo'yicha kunlik statistika yig'amiz.
 * Hech kim rad etilmaydi - bu faqat "nechta launcher imzo yuboryapti" ni o'lchash uchun.
 * Imzo majburlash (imzosizni rad etish) keyin, foydalanuvchilar yangilangach qo'shiladi. */
$GLOBALS['xc_sig'] = apisig_ok();
if ($a === 'hello') {
    $ds = date('Y-m-d'); $st = rd('apisig_stat', array());
    if (!isset($st[$ds])) $st[$ds] = array('ok' => 0, 'no' => 0);
    $st[$ds][$GLOBALS['xc_sig'] ? 'ok' : 'no']++;
    if (count($st) > 40) $st = array_slice($st, -40, null, true);
    wr('apisig_stat', $st);
    /* VAQTINCHA diagnostika: oxirgi 20 ta hello - versiya, ts/sig yuborilganmi, imzo to'g'rimi.
     * Tashxis tugagach olib tashlanadi. */
    $dbg = rd('apisig_dbg', array());
    $dbg[] = array('t' => date('H:i:s'), 'v' => substr((string)p('v'), 0, 12),
                   'ts' => p('ts') !== '' ? 1 : 0, 'sig' => p('sig') !== '' ? 1 : 0,
                   'ok' => $GLOBALS['xc_sig'] ? 1 : 0);
    if (count($dbg) > 20) $dbg = array_slice($dbg, -20);
    wr('apisig_dbg', $dbg);
}
/* ---- menyu saytini kuzatish: o'yin brauzeri menyuni http://mmb.boost-top.com/xc.html dan ochadi.
 * Bu manzil yo'naltirilsa (masalan, boost-top.com yangilanganda qo'shilgan "https ga" qoidasi) yoki ochilmasa - menyu hammada qora bo'lib qoladi.
 * Launcherlar 'hello' da (o'yinchilar o'yinni ochganda) va FastPanel planirovshigi ?a=watch orqali eng ko'pi 5 daqiqada bir tekshiradi;
 * holat o'zgarsa (buzildi / tuzaldi) - admin Telegram'iga xabar. */
/* radar foni: o'yinchi o'zi tanlagan bo'lsa (rskx) - o'sha; aks holda standart - 3 (taktik to'r).
 * Eski menyu har sozlama saqlanganda rsk=1 ni ham yozib qo'yardi - o'shani "tanlov" deb hisoblamaymiz */
function rsk_of($o) { return isset($o['rsk']) && (!empty($o['rskx']) || (int)$o['rsk'] !== 1) ? (int)$o['rsk'] : 3; }
function menu_watch() {
    $st = rd('watch', array('t' => 0, 'ok' => 1, 'why' => ''));
    if (time() - $st['t'] < 300) return $st;
    $st['t'] = time(); wr('watch', $st);                 // boshqa so'rovlar bir vaqtda tekshirmasin
    $why = '';
    $ctx = stream_context_create(array('http' => array('method' => 'GET', 'timeout' => 4, 'follow_location' => 0, 'ignore_errors' => true,
        'header' => "User-Agent: XClient-watch\r\nCache-Control: no-cache\r\n")));
    $body = @file_get_contents('http://mmb.boost-top.com/xc.html?w=' . time(), false, $ctx);
    if ($body === false && empty($http_response_header)) {   // server o'z domenini ichkaridan ocholmasa - to'g'ridan-to'g'ri o'ziga (Host bilan)
        $ctx = stream_context_create(array('http' => array('method' => 'GET', 'timeout' => 4, 'follow_location' => 0, 'ignore_errors' => true,
            'header' => "Host: mmb.boost-top.com\r\nUser-Agent: XClient-watch\r\n")));
        $body = @file_get_contents('http://127.0.0.1/xc.html?w=' . time(), false, $ctx);
        if ($body === false && empty($http_response_header)) return $st;   // tekshirib bo'lmadi - "buzilgan" demaymiz
    }
    $code = 0; $loc = '';
    foreach ((array)(isset($http_response_header) ? $http_response_header : array()) as $hl) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $hl, $m)) $code = (int)$m[1];
        if (stripos($hl, 'Location:') === 0) $loc = trim(substr($hl, 9));
    }
    if ($body === false && !$code) $why = 'sayt javob bermadi';
    elseif ($code >= 300 && $code < 400) $why = 'yo\'naltirilyapti (' . $code . ') -> ' . $loc . ' . Sabab ko\'pincha: boost-top.com yoki FastPanel\'dagi "https ga yo\'naltirish". mmb papkasidagi .htaccess ni tekshiring';
    elseif ($code !== 200) $why = 'xato ' . $code;
    elseif (strpos((string)$body, 'id="app"') === false) $why = 'sahifa buzilgan (menyu kodi topilmadi)';
    $ok = $why === '' ? 1 : 0;
    if ($ok !== (int)$st['ok']) {
        $c = xc_cfg();
        if (!empty($c['tg_chat'])) tg_send($c['tg_chat'], $ok ? "✅ X CLIENT menyusi yana ochilyapti." : "⚠️ X CLIENT menyusi o'yinchilarda OCHILMAYAPTI!\nhttp://mmb.boost-top.com/xc.html: " . $why);
    }
    $st = array('t' => time(), 'ok' => $ok, 'why' => $why, 'since' => $ok !== (int)$st['ok'] ? time() : (isset($st['since']) ? $st['since'] : time()));
    wr('watch', $st);
    return $st;
}
if ($a === 'watch') { header('Content-Type: text/plain'); header('Cache-Control: no-store'); $w = menu_watch(); echo $w['ok'] ? "ok\n" : 'BUZILGAN: ' . $w['why'] . "\n"; exit; }
/* menyu qaysi versiyani ochsin: beta testerlarga - beta, boshqalarga - barqaror (ver.txt). Tez javob: boshqa ishlarsiz */
if ($a === 'menuver') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $c = xc_cfg(); $st = trim((string)@file_get_contents(__DIR__ . '/ver.txt'));
    $b = isset($c['menu_beta']) ? preg_replace('/[^0-9]/', '', $c['menu_beta']) : '';
    echo ($b !== '' && is_file(__DIR__ . '/rel/' . $b . '/index.html') && is_beta_tester()) ? $b : $st;
    exit;
}
/* launcher: F10 bosilganda video sifatini so'raydi (o'yin paytida menyuda o'zgartirilgan bo'lishi mumkin). Maxfiy emas - kalitsiz */
/* ---- F10 videolari (Demo bo'limi). Ro'yxat kompyuter yozuvida ('vids'); menyu buyruqlari ('vc') launcherga navbat orqali ----
 * vadd  - launcher: yangi video saqlandi (n, mb, sec)
 * vpoll - launcher: o'yin paytida har 4 soniyada - menyu yuborgan buyruqlarni oladi ("open|del|folder nom" qatorlari) */
/* oddiy demo nomi: server yozdirgan demolarda probel, qavs, kirill bo'ladi - faqat yo'l belgilari va boshqaruv belgilari taqiqlanadi */
function dem_ok($n) { return is_string($n) && $n !== '' && strlen($n) <= 120 && strpos($n, '..') === false && !preg_match('#[\x00-\x1f\\\\/:*?"<>|]#', $n) && (!function_exists('mb_check_encoding') || mb_check_encoding($n, 'UTF-8')); }
function vid_name($n) { return is_string($n) && preg_match('/^xc_\d{8}_\d{6}$/', $n) ? $n : ''; }
/* 1.0.138 - 10204500: F11 ro'yxati xato bilan 'shots' ga (bu "galereyaga yuklash" belgisi) yozilgan edi - ajratamiz, belgi qaytadi (0) */
function f11_fix(&$o) { if (isset($o['shots']) && is_array($o['shots'])) { if (!isset($o['f11'])) $o['f11'] = $o['shots']; $o['shots'] = 0; } }
function shot_name($n) { return is_string($n) && preg_match('/^xc_\d{8}_\d{6}(_\d{1,2})?$/', $n) ? $n : ''; }   // F11 skrinshot (shu soniyada bir nechta - _2)
/* LAN: launcher lokal tarmoqdagi serverlarni topib yuboradi (menyu "LAN" bo'limi so'raganda) - ip:port|nom|xarita|o'yinchi|max ; ... */
if ($a === 'lanset') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php') || rl_count('lan' . $d, 60) >= 20) exit;
    rl_add('lan' . $d, 60);
    $l = array();
    foreach (explode(';', (string)p('l')) as $x) {
        $f = explode('|', $x);
        if (count($f) < 5 || !preg_match('/^(10|127|172|192)\.[0-9.]{3,11}:\d{2,5}$/', $f[0]) || count($l) >= 40) continue;
        $l[] = array('ip' => $f[0], 'name' => clean_str($f[1], 64), 'map' => clean_str($f[2], 32), 'pl' => max(0, min(64, (int)$f[3])), 'max' => max(0, min(64, (int)$f[4])));
    }
    lock(); $o = rd('dev/' . $d, array()); $o['lan'] = array('t' => time(), 'l' => $l); wr('dev/' . $d, $o); unlock();
    echo 'ok'; exit;
}
/* Internet orqali o'z serveri (relay): o'yinchining kompyuterida ochilgan LAN server do'stlarga internetdan ham ko'rinsin.
 * VPS'dagi tools/relay/xc_relay.py ochiq port beradi; kalit xc_data/relay.php da (serverda yaratiladi, git'da yo'q).
 * relay_tok - launcher: relay'ga kirish uchun 10 daqiqalik imzo; relayset - launcher: server holati (har 20 s); rooms - menyu: ro'yxat */
if ($a === 'relay_tok' || $a === 'relayset') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) { echo 'bad'; exit; }
    if ($a === 'relay_tok') {
        if (rl_count('rlt' . $d, 3600) >= 30) { echo 'limit'; exit; }
        rl_add('rlt' . $d, 3600);
        $cfg = rd('relay', null);
        if (!$cfg || empty($cfg['key']) || strlen($cfg['key']) < 32 || !empty($cfg['off'])) { echo 'off'; exit; }
        $host = !empty($cfg['host']) ? $cfg['host'] : (isset($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : '');
        if (!preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', $host)) { echo 'off'; exit; }
        $exp = (string)(time() + 600);
        echo 'ok ' . $host . ' ' . (isset($cfg['port']) ? (int)$cfg['port'] : 27100) . ' ' . $exp . '.' . $d . '.' . substr(hash_hmac('sha256', $exp . '.' . $d, $cfg['key']), 0, 32);
        exit;
    }
    if (rl_count('rls' . $d, 60) >= 12) { echo 'limit'; exit; }
    rl_add('rls' . $d, 60);
    $on = p('on') === '1'; $ad = p('ad');
    if ($on && !preg_match('/^\d{1,3}(\.\d{1,3}){3}:\d{2,5}$/', $ad)) { echo 'bad'; exit; }
    lock();
    $rm = rd('rooms', array()); $now = time();
    foreach ($rm as $k => $x) if ($now - (int)$x['t'] > 120) unset($rm[$k]);
    if ($on) {
        $o = rd('dev/' . $d, array());
        $rm[$d] = array('a' => $ad, 'n' => clean_str(p('n'), 64), 'm' => preg_replace('/[^\w\-.]/', '', substr((string)p('m'), 0, 32)),
            'pl' => max(0, min(64, (int)p('pl'))), 'mx' => max(0, min(64, (int)p('mx'))), 'pw' => p('pw') === '1' ? 1 : 0,
            't' => $now, 't0' => isset($rm[$d]['t0']) ? $rm[$d]['t0'] : $now);
    } else unset($rm[$d]);
    wr('rooms', $rm); unlock();
    echo 'ok'; exit;
}
/* launcher: "&vd=<hex utf8>" - MP4 papkasi (1.0.205+), "&vl=nom~MB,..." - papkadagi haqiqiy MP4 lar (qo'lda o'chirilganlar ro'yxatdan ketadi) */
function vl_apply(&$o) {
    if (isset($_GET['vd']) || isset($_POST['vd'])) {
        $h = (string)p('vd'); $vd = '';
        if (preg_match('/^[0-9a-f]{2,1200}$/', $h) && strlen($h) % 2 === 0) $vd = (string)@hex2bin($h);
        if ($vd !== '' && preg_match('//u', $vd) && !preg_match('/[\x00-\x1f\x7f]/', $vd)) $o['vd'] = $vd;
    }
    if (isset($_GET['vl']) || isset($_POST['vl'])) {
        $old = array(); foreach ((isset($o['vids']) && is_array($o['vids']) ? $o['vids'] : array()) as $x) if (isset($x['n'])) $old[$x['n']] = $x;
        $v = array();
        foreach (explode(',', (string)p('vl')) as $x) {
            $pp = explode('~', $x); $n = vid_name($pp[0]);
            if ($n === '' || count($v) >= 200) continue;
            $v[] = isset($old[$n]) ? $old[$n] : array('n' => $n, 'mb' => isset($pp[1]) ? (int)$pp[1] : 0, 'sec' => 0, 'q' => '');
        }
        $o['vids'] = $v;
    }
}
if ($a === 'vadd' || $a === 'vpoll') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) exit;
    if ($a === 'vpoll') {
        $o = rd('dev/' . $d, array());
        if (empty($o['vc'])) exit;                           // ko'p hollarda - faqat o'qish, yozuvsiz
        lock(); $o = rd('dev/' . $d, array()); $c = isset($o['vc']) ? $o['vc'] : array(); unset($o['vc']); wr('dev/' . $d, $o); unlock();
        foreach ($c as $x) echo $x, "\n";
        exit;
    }
    if (p('t') === 'vd') {                                // menyuda MP4 papkasi tanlandi (launcher 1.0.205+): yangi yo'l va undagi videolar
        if (rl_count('vdset' . $d, 3600) >= 60) exit;
        rl_add('vdset' . $d, 3600);
        lock(); $o = rd('dev/' . $d, array()); vl_apply($o); wr('dev/' . $d, $o); unlock();
        echo 'ok'; exit;
    }
    if (p('t') === 's') {                                 // F11 skrinshot saqlandi (launcher 1.0.138+)
        $n = shot_name(p('n'));
        if ($n === '' || !is_file(XC_DIR . '/dev/' . $d . '.php') || rl_count('sadd' . $d, 3600) >= 300) exit;
        rl_add('sadd' . $d, 3600);
        lock();
        $o = rd('dev/' . $d, array());
        $v = isset($o['f11']) && is_array($o['f11']) ? $o['f11'] : array();
        $v = array_values(array_filter($v, function ($x) use ($n) { return isset($x['n']) && $x['n'] !== $n; }));
        array_unshift($v, array('n' => $n, 'kb' => max(0, min(200000, (int)p('kb')))));
        $o['f11'] = array_slice($v, 0, 48); f11_fix($o);
        wr('dev/' . $d, $o);
        echo 'ok';
        exit;
    }
    $n = vid_name(p('n'));
    if ($n === '' || rl_count('vadd' . $d, 3600) >= 120) exit;
    rl_add('vadd' . $d, 3600);
    lock();
    $o = rd('dev/' . $d, array());
    $v = isset($o['vids']) && is_array($o['vids']) ? $o['vids'] : array();
    $v = array_values(array_filter($v, function ($x) use ($n) { return isset($x['n']) && $x['n'] !== $n; }));
    array_unshift($v, array('n' => $n, 'mb' => max(0, min(100000, (int)p('mb'))), 'sec' => max(0, min(86400, (int)p('sec'))), 'q' => preg_replace('/[^a-z]/', '', substr(p('q'), 0, 4))));
    $o['vids'] = array_slice($v, 0, 200);
    wr('dev/' . $d, $o);
    echo 'ok';
    exit;
}
if ($a === 'vq') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d'));
    $o = preg_match('/^[a-z0-9]{8,40}$/', $d) ? rd('dev/' . $d, array()) : array();
    // "sifat mikrofon bufer": eski launcher faqat birinchi so'zni o'qiydi
    // "sifat mikrofon bufer radar": F9 buferi (orqa fonda doim yozish) hammada o'chiq - o'yinni qotirardi
    /* o'yinchi sifatni o'zi tanlamagan bo'lsa (o'rtacha - standart) - "auto": launcher 1.0.109+ kuchsiz kompyuterda 720p yozadi, eskisi "mid" deb tushunadi */
    $vqv = isset($o['vq']) && in_array($o['vq'], array('hi', 'mid', 'low'), true) ? $o['vq'] : 'mid';
    if ($vqv === 'mid' && empty($o['vqx'])) $vqv = 'auto';
    $vfm = array('src' => 0, '43' => 1, '169' => 2, '916' => 3, '11' => 4);
    echo $vqv, ' ', empty($o['mic']) ? 0 : 1, ' ',
        0, ' ', rsk_of($o), ' ', isset($o['vf']) && isset($vfm[$o['vf']]) ? $vfm[$o['vf']] : 0;   // 5-so'z: video formati (launcher 1.0.135+)
    exit;
}
/* ---- klip ulashish: menyu 'share' buyrug'i chipta (tk) yaratadi, launcher videoni bo'laklab yuklaydi ----
 * clipup   - launcher: ?a=clipup&tk=..&off=N, tana - xom baytlar (2 MB gacha). Javob: "ok N" (fayl hajmi) yoki "off N" (shu joydan davom eting)
 * clipdone - launcher: hammasi yuklandi -> clips/<id>.mp4, ro'yxatga, Telegram kanalga */
define('CLIP_MAX', 60 * 1024 * 1024);
define('CLIP_DIR', __DIR__ . '/clips');
function clip_dir_ok() {
    if (!is_dir(CLIP_DIR)) @mkdir(CLIP_DIR, 0755, true);
    if (!is_file(CLIP_DIR . '/.htaccess')) @file_put_contents(CLIP_DIR . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php\\d?|phtml|phar|html?|svg|js)$\">\nRequire all denied\n</FilesMatch>\n");
    if (!is_file(CLIP_DIR . '/index.html')) @file_put_contents(CLIP_DIR . '/index.html', '');
    return is_writable(CLIP_DIR);
}
function clip_ticket($tk) { $s = rd('shares', array()); return preg_match('/^[a-f0-9]{32}$/', $tk) && isset($s[$tk]) && time() - $s[$tk]['t'] < 7200 ? $s[$tk] : null; }
function clip_mark($d, $n, $v) {                         // kompyuter video ro'yxatida: 'sh' - 'q' (navbatda), '45' (%), yoki klip id
    $o = rd('dev/' . $d, array());
    if (empty($o['vids'])) return;
    foreach ($o['vids'] as &$x) if (isset($x['n']) && $x['n'] === $n) { $x['sh'] = $v; $x['sht'] = time(); }
    unset($x); wr('dev/' . $d, $o);
}
function clip_url($id) { return 'https://mmb.boost-top.com/clips.php?v=' . $id; }
function tg_clip($c) {
    $cf = xc_cfg(); if (empty($cf['tg_token']) || empty($cf['tg_clips'])) return;
    $cap = "\xF0\x9F\x8E\xAC " . $c['name'] . ($c['srv'] !== '' ? " \xC2\xB7 " . $c['srv'] : '') . "\n" . clip_url($c['id']) . "\n#xclient";
    $f = CLIP_DIR . '/' . $c['id'] . '.mp4';
    if (function_exists('curl_init') && class_exists('CURLFile') && filesize($f) < 48 * 1024 * 1024) {
        $ch = curl_init('https://api.telegram.org/bot' . $cf['tg_token'] . '/sendVideo');
        curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
            CURLOPT_POSTFIELDS => array('chat_id' => $cf['tg_clips'], 'caption' => $cap, 'supports_streaming' => 'true', 'video' => new CURLFile($f, 'video/mp4', $c['id'] . '.mp4'))));
        $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
        if (!empty($r['ok'])) return;
    }
    tg_send($cf['tg_clips'], $cap);                       // katta fayl yoki curl yo'q - havola bilan
}
/* Lag sababi: launcher (perfl) - o'yin protsessorni qancha band qildi; menyu (perf) - o'yin paytidagi ping va yo'qotish.
 * Ikkalasi 'perflog' ga (oxirgi 400 ta). gc - bitta yadroning necha % i (90+ - FPS kompyuter kuchiga tiralgan) */
function perf_add($e) {
    lock(); $l = rd('perflog', array()); array_unshift($l, $e); wr('perflog', array_slice($l, 0, 400)); unlock();
}
if ($a === 'perfl') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php') || rl_count('perfl' . $d, 3600) >= 20) exit;
    rl_add('perfl' . $d, 3600);
    $e = array('t' => time(), 's' => 'l', 'd' => $d, 'gc' => max(0, min(400, (int)p('gc'))), 'g90' => max(0, min(100, (int)p('g90'))), 'sc' => max(0, min(100, (int)p('sc'))), 'gm' => max(0, min(9999, (int)p('gm'))), 'st' => max(0, min(600000, (int)p('st'))),
        'ram' => max(0, min(1000000, (int)p('ram'))), 'cores' => max(0, min(256, (int)p('cores'))), 'dur' => max(0, min(86400 * 2, (int)p('t'))), 'tr' => max(0, min(9999, (int)p('tr'))));   // tr - o'yin paytida xotira necha marta bo'shatildi
    perf_add($e);
    lock(); $o = rd('dev/' . $d, array());
    /* CS 1.6 (GoldSrc) kadrlar orasida bitta yadroni doim 100% band qiladi - gc/g90 deyarli hammada ~100, shuning uchun ular "kuchsiz kompyuter" belgisi emas
     * (avval har o'yindan keyin hammaga "yengillashtirish" taklif qilinardi). Haqiqiy belgilar: bo'sh xotira tugagan, 2 yadro yoki boshqa dasturlar protsessorni band qilgan */
    $o['perf'] = $e; if (($e['ram'] > 0 && $e['ram'] < 400) || ($e['cores'] > 0 && $e['cores'] <= 2) || $e['sc'] >= 70 || $e['tr'] >= 3) $o['cpuhi'] = time();   // menyu keyingi safar "yengillashtirish" ni taklif qiladi
    wr('dev/' . $d, $o); unlock();
    echo 'ok'; exit;
}
/* Lag aniqlagich (launcher 1.0.230+): o'yin paytida launcher router, internet va serverga pingni o'lchaydi, qisqa natijani shu yerga
 * yuboradi (holat o'zgarsa yoki 30 s da bir). Menyu ESC bosilganda nmget bilan o'qib "lag qayerda" ni ko'rsatadi */
if ($a === 'nmon') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d')); $s = p('s');
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php') || !preg_match('/^[a-z0-9=;,._\-]{1,400}$/i', $s) || rl_count('nmon' . $d, 3600) >= 200) exit;
    rl_add('nmon' . $d, 3600);
    if (!is_dir(XC_DIR . '/nm')) @mkdir(XC_DIR . '/nm', 0755, true);
    wr('nm/' . $d, array('t' => time(), 's' => $s));
    echo 'ok'; exit;
}
if ($a === 'nmget') {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) out(array('ok' => false));
    if (!dev_ok($d, rd('dev/' . $d, array()))) out(array('ok' => false));
    $x = rd('nm/' . $d, array());
    out(array('ok' => true, 'age' => isset($x['t']) ? time() - (int)$x['t'] : -1, 's' => isset($x['s']) ? $x['s'] : ''));
}
/* Yiqilish dampi (launcher 1.0.139+): o'yin ishga tushmasa launcher minidump yozadi va 1 MB bo'laklab yuboradi.
 * Faqat admin kaliti bilan olinadi (dmplist / dmpget) - o'yin ishlab chiqaruvchisiga (NextClient) berish uchun */
if ($a === 'dmpup') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $d = strtolower(p('d')); $n = p('n'); $off = (int)p('off'); $tot = (int)p('tot');
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !preg_match('/^\d{9,11}$/', $n) || !is_file(XC_DIR . '/dev/' . $d . '.php') || $tot < 1024 || $tot > 48 * 1048576) { echo 'bad'; exit; }
    if ($off === 0 && rl_count('dmp' . $d, 86400) >= 3) { echo 'limit'; exit; }
    if ($off === 0) rl_add('dmp' . $d, 86400);
    @mkdir(XC_DIR . '/dumps', 0755, true);
    if (!is_file(XC_DIR . '/dumps/.htaccess')) @file_put_contents(XC_DIR . '/dumps/.htaccess', "Require all denied\n");
    $f = XC_DIR . '/dumps/' . $d . '_' . $n . '.dmp';
    $data = file_get_contents('php://input', false, null, 0, 1048577);
    if ($data === false || $data === '' || strlen($data) > 1048576) { echo 'bad'; exit; }
    if ($off === 0 && substr($data, 0, 4) !== 'MDMP') { echo 'bad'; exit; }
    $have = is_file($f) ? filesize($f) : 0;
    if ($off !== $have) { echo 'off ', $have; exit; }
    if ($have + strlen($data) > $tot) { echo 'bad'; exit; }
    file_put_contents($f, $data, FILE_APPEND | LOCK_EX);
    clearstatcache();
    if (filesize($f) >= $tot) {                       // tugadi: ma'lumot yozuvi, eng eskilari o'chadi (30 ta qoladi)
        @file_put_contents($f . '.txt', json_encode(array('d' => $d, 't' => (int)$n, 'size' => $tot, 'k' => preg_replace('/[^a-z]/', '', substr(p('k'), 0, 10)), 'v' => preg_replace('/[^\w.\-]/', '', substr(p('v'), 0, 20)))));
        $all = (array)glob(XC_DIR . '/dumps/*.dmp'); usort($all, function ($x, $y) { return filemtime($y) - filemtime($x); });
        foreach (array_slice($all, 30) as $old) { @unlink($old); @unlink($old . '.txt'); }
    }
    echo 'ok ', filesize($f); exit;
}
/* "Mening videolarim" dagi jonli ko'rinish: launcher 8 kadrli JPEG yuboradi (vthumb), menyu o'z kaliti bilan oladi (vth) */
if ($a === 'vthumb' || $a === 'vth') {
    $isS = p('t') === 's';                                 // F11 skrinshotning kichik rasmi
    $d = strtolower(p('d')); $n = $isS ? shot_name(p('n')) : vid_name(p('n'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || $n === '' || !is_file(XC_DIR . '/dev/' . $d . '.php')) { header('HTTP/1.1 404 Not Found'); exit; }
    @mkdir(XC_DIR . '/vth', 0755, true);
    $f = XC_DIR . '/vth/' . $d . '_' . ($isS ? 's_' : '') . $n . '.jpg';
    if ($a === 'vthumb') {
        header('Content-Type: text/plain');
        if (rl_count('vth' . $d, 3600) >= 300) { echo 'limit'; exit; }
        rl_add('vth' . $d, 3600);
        $data = file_get_contents('php://input', false, null, 0, 300001);
        if ($data === false || strlen($data) < 200 || strlen($data) > 300000 || substr($data, 0, 2) !== "\xFF\xD8") { echo 'bad'; exit; }
        file_put_contents($f, $data, LOCK_EX);
        cap_dir_any(XC_DIR . '/vth', '*.jpg', 20000);
        echo 'ok'; exit;
    }
    $o = rd('dev/' . $d, array());
    if (!dev_ok($d, $o) || !is_file($f)) { header('HTTP/1.1 404 Not Found'); exit; }
    header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=604800');
    readfile($f); exit;
}
if ($a === 'clipfail' || $a === 'clipstat') {                // launcher: yuklab bo'lmadi (x / l - juda uzun) yoki kichraytirilmoqda (c)
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $tk = strtolower(p('tk')); $t = clip_ticket($tk);
    if ($t && $a === 'clipstat') { lock(); clip_mark($t['d'], $t['n'], p('s') === 'c' ? 'c' : 'q'); unlock(); }
    elseif ($t) { lock(); $s = rd('shares', array()); unset($s[$tk]); wr('shares', $s); clip_mark($t['d'], $t['n'], p('r') === 'l' ? 'l' : 'x'); unlock(); @unlink(XC_DIR . '/up/' . $tk . '.part'); }
    echo 'ok'; exit;
}
if ($a === 'clipup' || $a === 'clipdone') {
    header('Content-Type: text/plain'); header('Cache-Control: no-store');
    $tk = strtolower(p('tk'));
    $t = clip_ticket($tk);
    if (!$t) { echo 'gone'; exit; }
    @mkdir(XC_DIR . '/up', 0755, true);
    $part = XC_DIR . '/up/' . $tk . '.part';
    $have = is_file($part) ? filesize($part) : 0;
    if ($a === 'clipup') {
        $off = (int)p('off');
        $data = file_get_contents('php://input', false, null, 0, 2 * 1024 * 1024 + 1);
        $cl = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : -1;
        if ($data === false || $data === '' || strlen($data) > 2 * 1024 * 1024 || ($cl >= 0 && $cl !== strlen($data))) { echo 'bad'; exit; }   // uzilib kelgan bo'lak - yozmaymiz
        /* bitta bo'lak ikki marta kelsa (launcher qayta yubordi) - faqat bittasi yozilsin: tekshirish va yozish bitta qulf ostida */
        $fh = fopen($part, 'c+'); if (!$fh) { echo 'disk'; exit; }
        flock($fh, LOCK_EX); clearstatcache(); $have = filesize($part);
        if ($off !== $have) { flock($fh, LOCK_UN); fclose($fh); echo 'off ', $have; exit; }
        if ($have + strlen($data) > CLIP_MAX) { flock($fh, LOCK_UN); fclose($fh); echo 'big'; exit; }
        fseek($fh, 0, SEEK_END); $wok = fwrite($fh, $data) === strlen($data); fflush($fh);
        flock($fh, LOCK_UN); fclose($fh);
        if (!$wok) { echo 'disk'; exit; }
        clearstatcache(); $have = filesize($part);
        $tot = max(1, (int)p('tot'));
        lock(); clip_mark($t['d'], $t['n'], (string)min(99, (int)($have * 100 / $tot))); unlock();
        echo 'ok ', $have; exit;
    }
    $hd = $have > 4096 ? file_get_contents($part, false, null, 4, 4) : '';
    if ($hd !== 'ftyp' || !clip_dir_ok()) { @unlink($part); lock(); $s = rd('shares', array()); unset($s[$tk]); wr('shares', $s); clip_mark($t['d'], $t['n'], 'x'); unlock(); echo 'bad'; exit; }
    $id = substr($tk, 0, 12);
    if (!@rename($part, CLIP_DIR . '/' . $id . '.mp4')) { echo 'disk'; exit; }
    $dv = rd('dev/' . $t['d'], array()); $u = user($t['login']); $sec = 0;
    foreach ((array)(isset($dv['vids']) ? $dv['vids'] : array()) as $x) if (isset($x['n']) && $x['n'] === $t['n']) $sec = (int)$x['sec'];
    $c = array('id' => $id, 'login' => $t['login'], 'name' => $u ? $u['name'] : $t['login'], 't' => time(), 'mb' => round($have / 1048576, 1), 'sec' => $sec, 'srv' => clean_str($t['srv'], 64));
    lock();
    $s = rd('shares', array()); unset($s[$tk]); wr('shares', $s);
    $l = rd('clips', array()); array_unshift($l, $c);
    foreach (array_slice($l, 300) as $old) @unlink(CLIP_DIR . '/' . $old['id'] . '.mp4');   // eng eskilari o'chadi (disk to'lmasin)
    wr('clips', array_slice($l, 0, 300));
    clip_mark($t['d'], $t['n'], $id);
    unlock();
    /* launcherga javobni darhol beramiz - Telegram'ga yuborish (2 daqiqagacha) kutdirmasin, aks holda launcher "yuklanmadi" deb o'ylaydi */
    ignore_user_abort(true);
    $ans = 'ok ' . $id;
    header('Connection: close'); header('Content-Length: ' . strlen($ans));
    echo $ans;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else { while (ob_get_level() > 0) @ob_end_flush(); flush(); }
    @set_time_limit(180);
    tg_clip($c);
    exit;
}
daily_report();
if ($a === 'tghook') {                                     // Telegram webhook: yangi xabar / tugma bosildi
    $w = rd('tgwh', array()); $hdr = isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']) ? (string)$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] : '';
    if (empty($w['s']) || $hdr === '' || !hash_equals((string)$w['s'], $hdr)) { http_response_code(403); exit; }
    $up = json_decode((string)file_get_contents('php://input'), true);
    if (is_array($up) && isset($up['update_id'])) {
        $st = rd('tgbot', array('off' => 0));
        if ((int)$up['update_id'] > (int)@$st['wlast']) {     // Telegram qayta yuborsa - ikki marta javob bermaymiz
            $st['wlast'] = (int)$up['update_id']; wr('tgbot', $st);
            @set_time_limit(25); tg_update($up);
        }
    }
    out(array('ok' => true));
}
if ($a === 'tgtick') {                                     // cron (eski): webhook ishlasa - qisqa (eslatmalar va e'lon navbati), aks holda getUpdates
    @set_time_limit(70); ignore_user_abort(true);
    tg_bot_poll(tg_wh_ok() ? 0 : 25); tg_remind_tick();
    out(array('ok' => true));
}
tg_bot_poll();
tg_remind_tick();

switch ($a) {

/* ro'yxatdan o'tish oynasi: login yozilayotganda bo'sh/bandligini ko'rsatadi (bo'sh variant taklifi bilan) */
case 'unstable':                                        // menyu "Tezkor o'yin": o'yinchilar o'yin paytida o'lchagan ping sakrashlari (oxirgi 3 kun) - beqaror serverlar
    $c = rd('unstable_c', null);
    if ($c && time() - $c['t'] < 600) out(array('ok' => true, 'u' => $c['u']));
    $agg = array();
    foreach (rd('perflog', array()) as $x) {
        if (!isset($x['s']) || $x['s'] !== 'm' || empty($x['ip']) || time() - $x['t'] > 3 * 86400 || (isset($x['n']) && $x['n'] < 4) || preg_match('/^(local|loopback|localhost|127\.)/i', $x['ip'])) continue;
        $ip = $x['ip']; if (!isset($agg[$ip])) $agg[$ip] = array(0, 0);
        $agg[$ip][0]++;
        if ($x['px'] >= 700 || $x['pm'] >= 150 || $x['l'] >= 5) $agg[$ip][1]++;           // ping sakradi / baland / paket yo'qoldi
    }
    $u = array();
    foreach ($agg as $ip => $v) if ($v[0] >= 2 && $v[1] / $v[0] >= 0.34) $u[$ip] = round($v[1] / $v[0], 2);   // kamida 2 o'yin, uchdan biri yomon
    wr('unstable_c', array('t' => time(), 'u' => $u));
    out(array('ok' => true, 'u' => $u));

case 'gperf':                                           // menyu: o'yin paytidagi ping (lag sababi). lag=1 - o'yinchi "lag" dedi, oxirgi yozuvga belgi
    $dv = preg_replace('/[^a-z0-9]/', '', strtolower(p('device'))); $pc = strtolower(p('d'));
    if ($dv === '' || rl_count('perfm' . $dv, 3600) >= 30) out(array('ok' => true));
    rl_add('perfm' . $dv, 3600);
    if (p('lag') === '1') {
        lock(); $l = rd('perflog', array());
        foreach ($l as $i => $x) if (isset($x['dv']) && $x['dv'] === $dv) { $l[$i]['lag'] = 1; break; }
        wr('perflog', $l); unlock(); out(array('ok' => true));
    }
    perf_add(array('t' => time(), 's' => 'm', 'dv' => $dv, 'd' => preg_match('/^[a-z0-9]{8,40}$/', $pc) ? $pc : '', 'ip' => clean_str(p('ip'), 64),
        'pm' => max(0, min(5000, (int)p('pm'))), 'px' => max(0, min(5000, (int)p('px'))), 'l' => max(0, min(100, (int)p('l'))), 'n' => max(0, min(9999, (int)p('n'))),
        'dur' => max(0, min(86400, (int)p('dur'))), 'fps' => max(0, min(1000, (int)p('fps'))), 'lg' => p('lg') === '1' ? 1 : 0, 'w' => p('w') === '1' ? 1 : 0));
    out(array('ok' => true));

case 'dmplist':                                         // yiqilish damplari ro'yxati / bittasini yuklab olish - probrep kaliti bilan
case 'dmpget':
    if (rl_count('pr' . client_ip(), 600) >= 10) { http_response_code(429); out(array('ok' => false, 'err' => 'rl')); }
    $hd = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) ? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] : '');
    if ($hd === '' && function_exists('getallheaders')) foreach ((array)getallheaders() as $hk => $hv) if (strtolower($hk) === 'authorization') $hd = $hv;
    $rk = rd('repkey', null); $tok = preg_match('/^Bearer\s+([a-f0-9]{32,64})$/i', trim($hd), $mm) ? strtolower($mm[1]) : '';
    if (!$rk || empty($rk['h']) || $tok === '' || !hash_equals($rk['h'], hash('sha256', $tok))) { rl_add('pr' . client_ip(), 600); http_response_code(403); out(array('ok' => false, 'err' => 'key')); }
    if ($a === 'dmpget') {
        $id = p('id');
        $f = XC_DIR . '/dumps/' . $id . '.dmp';
        if (!preg_match('/^[a-z0-9]{8,40}_\d{9,11}$/', $id) || !is_file($f)) { http_response_code(404); out(array('ok' => false, 'err' => 'nf')); }
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $id . '.dmp"'); header('Content-Length: ' . filesize($f));
        readfile($f); exit;
    }
    $l = array();
    foreach ((array)glob(XC_DIR . '/dumps/*.dmp') as $f) {
        $m = is_file($f . '.txt') ? json_decode((string)@file_get_contents($f . '.txt'), true) : null;
        $l[] = array('id' => basename($f, '.dmp'), 'size' => filesize($f), 'done' => (bool)$m, 'info' => $m);
    }
    usort($l, function ($x, $y) { return strcmp($y['id'], $x['id']); });
    out(array('ok' => true, 'dumps' => $l));

case 'probrep':                                         // faqat o'qish: Muammolar hisoboti (admin panelda yaratilgan kalit bilan, Authorization: Bearer)
    if (rl_count('pr' . client_ip(), 600) >= 10) { http_response_code(429); out(array('ok' => false, 'err' => 'rl')); }
    $hd = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) ? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] : '');
    if ($hd === '' && function_exists('getallheaders')) foreach ((array)getallheaders() as $hk => $hv) if (strtolower($hk) === 'authorization') $hd = $hv;
    $rk = rd('repkey', null); $tok = preg_match('/^Bearer\s+([a-f0-9]{32,64})$/i', trim($hd), $mm) ? strtolower($mm[1]) : '';
    if (!$rk || empty($rk['h']) || $tok === '' || !hash_equals($rk['h'], hash('sha256', $tok))) { rl_add('pr' . client_ip(), 600); http_response_code(403); out(array('ok' => false, 'err' => 'key')); }
    @date_default_timezone_set('Asia/Tashkent'); $days = array();
    for ($i = 0; $i < 14; $i++) { $k = date('Y-m-d', strtotime("-$i day")); $x = rd('probs/' . $k, array()); $dd = rd('daily/' . $k, array()); $c = array(); foreach ($x as $t => $ids) $c[$t] = count($ids);
        $days[$k] = array('launch' => isset($dd['d']) ? count($dd['d']) : 0, 'p' => $c); }
    $js = array_values(rd('jserr', array())); usort($js, function ($a, $b) { return $b['last'] - $a['last']; }); $js = array_slice($js, 0, 40);
    $cr = array(); foreach ((array)glob(XC_DIR . '/dev/*.php') as $f) { $o = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true);
        if (empty($o['cr']['t']) || time() - $o['cr']['t'] > 30 * 86400) continue;
        $cr[] = array('d' => substr(basename($f, '.php'), 0, 10), 'cr' => $o['cr'], 'crn' => isset($o['crn']) ? $o['crn'] : 0, 'os' => isset($o['os']) ? $o['os'] : '', 'hw' => isset($o['hw']) ? $o['hw'] : null, 'v' => isset($o['v']) ? $o['v'] : ''); }
    usort($cr, function ($a, $b) { return $b['cr']['t'] - $a['cr']['t']; });
    $fb = array(); foreach (array_slice(array_reverse((array)glob(XC_DIR . '/feedback/*.php')), 0, 25) as $f) { $o = rd('feedback/' . basename($f, '.php'), null); if ($o) $fb[] = array('t' => $o['t'], 'kind' => $o['kind'], 'text' => $o['text'], 'ver' => isset($o['ver']) ? $o['ver'] : ''); }
    $rp = array(); foreach (array_slice(array_reverse((array)glob(XC_DIR . '/reports/*.php')), 0, 8) as $f) { $o = rd('reports/' . basename($f, '.php'), null); if ($o) $rp[] = array('t' => $o['t'], 'ver' => $o['ver'], 'log' => mb_substr((string)$o['log'], 0, 2500, 'UTF-8')); }
    $act = array(); $now = time();
    foreach (array('dev', 'nc') as $src) { $a = array('total' => 0, 'd1' => 0, 'd7' => 0, 'd30' => 0, 'new7' => 0, 'new30' => 0, 'old7' => 0, 'old7back' => 0, 'once' => 0, 'sb' => 0, 'ver' => array(), 'ver7' => array());
        foreach ((array)glob(XC_DIR . '/' . $src . '/*.php') as $f) { $o = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true); if (!$o) continue;
            if ($src === 'dev' && dev_sandbox($o)) { $a['sb']++; continue; }   // antivirus tekshiruv mashinalari - alohida
            $se = isset($o['seen']) ? (int)$o['seen'] : 0; $fi = isset($o['first']) ? (int)$o['first'] : $se; $a['total']++;
            if ($now - $se < 86400) $a['d1']++; if ($now - $se < 7 * 86400) $a['d7']++; if ($now - $se < 30 * 86400) $a['d30']++;
            if ($now - $fi < 7 * 86400) $a['new7']++; if ($now - $fi < 30 * 86400) $a['new30']++;
            if ($now - $fi >= 7 * 86400) { $a['old7']++; if ($now - $se < 7 * 86400) $a['old7back']++; }
            if ($se - $fi < 3600) $a['once']++;
            if ($src === 'dev' && $now - $se < 30 * 86400) { $v = isset($o['ver']) && $o['ver'] !== '' ? $o['ver'] : '?'; $a['ver'][$v] = (isset($a['ver'][$v]) ? $a['ver'][$v] : 0) + 1;
                if ($now - $se < 7 * 86400) $a['ver7'][$v] = (isset($a['ver7'][$v]) ? $a['ver7'][$v] : 0) + 1; } }   // hozir ishlatilayotgan versiyalar
        $act[$src] = $a; }
    $dl = array(); for ($i = 0; $i < 30; $i++) { $k = date('Y-m-d', strtotime("-$i day")); $x = rd('daily/' . $k, array()); $dl[$k] = array();
        foreach (array('d', 'n', 'm', 'mn') as $t) $dl[$k][$t] = isset($x[$t]) ? count($x[$t]) : 0; }
    $act['funnel'] = funnel_cohorts(14);
    $act['cheats'] = array_slice(array_reverse(rd('cheats', array())), 0, 40);
    /* yangi kompyuterlar (14 kun): qaysi bosqichda to'xtagan - "bir marta ochib ketganlar" sababini topish uchun */
    $nd = array(); foreach ((array)glob(XC_DIR . '/dev/*.php') as $f) { $o = json_decode(substr((string)@file_get_contents($f), strlen(XC_GUARD)), true);
        if (!$o || empty($o['first']) || $now - (int)$o['first'] > 14 * 86400) continue;
        $nd[] = array('d' => substr(basename($f, '.php'), 0, 10), 'first' => (int)$o['first'], 'seen' => isset($o['seen']) ? (int)$o['seen'] : 0, 'runs' => isset($o['runs']) ? (int)$o['runs'] : 0,
            'v' => isset($o['ver']) ? $o['ver'] : '', 'fn' => isset($o['fn']) ? array_keys((array)$o['fn']) : array(), 'os' => isset($o['os']) ? $o['os'] : '', 'hw' => isset($o['hw']) ? $o['hw'] : null,
            'sb' => dev_sandbox($o) ? 1 : 0, 'cc' => isset($o['cc']) ? $o['cc'] : '', 'ch' => isset($o['ch']) ? $o['ch'] : '', 'pt' => isset($o['pt']) ? $o['pt'] : '', 'il' => isset($o['ilang']) ? $o['ilang'] : ''); }
    usort($nd, function ($a, $b) { return $b['first'] - $a['first']; });
    $act['newdev'] = array_slice($nd, 0, 120);
    $us = array(); $wkn = week_id();   // akkauntlar: o'yin statistikasi yig'ilyaptimi (kill, o'yin soni, oxirgi o'yin)
    foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = rd('users/' . basename($f, '.php'), null); if (!$x) continue;
        $st0 = isset($x['st']) && is_array($x['st']) ? $x['st'] : array(); $ls = 0;
        if (!empty($x['ss']) && is_array($x['ss'])) foreach ($x['ss'] as $sid => $v) $ls = max($ls, (int)(((float)$sid) / 1000));
        $us[] = array('l' => $x['login'], 'lv' => level((int)@$x['xp']), 'k' => (int)@$st0['k'], 'd' => (int)@$st0['d'], 'g' => (int)@$st0['g'], 't' => (int)@$st0['t'],
            'wkk' => (isset($x['wkkid']) && $x['wkkid'] === $wkn) ? (int)$x['wkk'] : 0, 'last' => $ls, 'seen' => (int)@$x['seen'], 'cr' => (int)@$x['created'], 'cd' => isset($x['cdiag']) ? $x['cdiag'] : null); }
    $act['users_st'] = $us; $act['week'] = $wkn;
    $act['daily'] = $dl; $act['users'] = count((array)glob(XC_DIR . '/users/*.php'));
    out(array('ok' => true, 'now' => date('Y-m-d H:i'), 'days' => $days, 'act' => $act, 'x' => rd('probs_x', array()), 'jserr' => $js, 'crash' => array_slice($cr, 0, 60), 'fb' => $fb, 'rep' => $rp, 'jshour' => rd('jserr_hour', array()), 'perf' => array_slice(rd('perflog', array()), 0, 120), 'sitedl' => array_slice(rd('sitedl', array()), 0, 30, true)));
case 'login_check':
    if (rl_count('lc' . client_ip(), 60) >= 60) out(array('ok' => false));
    rl_add('lc' . client_ip(), 60);
    $l = login_norm(p('login'));
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $l)) out(array('ok' => true, 'free' => false, 'login' => $l, 'sug' => ''));
    $free = !user($l); $sug = '';
    if (!$free) for ($i = 0; $i < 20 && $sug === ''; $i++) { $c = substr($l, 0, 16) . mt_rand(10, 999); if (!user($c)) $sug = $c; }
    out(array('ok' => true, 'free' => $free, 'login' => $l, 'sug' => $sug));
case 'register':
    $login = login_norm(p('login')); $pass = p('pass'); $email = trim(p('email'));
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $login)) fail('login', 'Login 3-20 belgi: harf, raqam, _');
    if (strlen($pass) < 4) fail('pass', 'Parol kamida 4 belgi');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email', 'Email noto\'g\'ri');
    /* Limit: bitta IP ortida (mobil internet, provayder NAT, internet-kafe) yuzlab o'yinchi bo'ladi - IP ga 40/soat,
     * bitta qurilmaga 3/soat (avval IP ga 5/soat edi: bir mahalladagi o'yinchilar ro'yxatdan o'ta olmay qolardi) */
    $rdev = preg_match('/^[a-z0-9]{8,40}$/', p('device')) ? 'regd' . p('device') : '';
    if (rl_count('reg' . client_ip(), 3600) >= 40 || ($rdev && rl_count($rdev, 3600) >= 3)) fail('limit', 'Bir soatda juda ko\'p ro\'yxatdan o\'tish. Keyinroq urinib ko\'ring');
    lock();
    if (user($login)) {                                  // band - bo'sh variantini taklif qilamiz
        $sug = ''; for ($i = 0; $i < 20 && $sug === ''; $i++) { $c = substr($login, 0, 16) . mt_rand(10, 999); if (!user($c)) $sug = $c; }
        fail('exists', 'Bu login band' . ($sug !== '' ? '. Masalan: ' . $sug : ''));
    }
    rl_add('reg' . client_ip(), 3600); if ($rdev) rl_add($rdev, 3600);
    $meta = rd('meta', array('next' => 100001));
    $u = array(
        'id' => 'X-' . $meta['next'], 'login' => $login, 'name' => $login, 'email' => $email,
        'pass' => password_hash($pass, PASSWORD_DEFAULT), 'xp' => 500, 'vip' => true, 'chb' => 1, 'rgw' => 1,
        'created' => time(), 'pwchanged' => time(), 'friends' => array(), 'seen' => 0,
        'msgs' => array(array('t' => time(), 'text' => "\xF0\x9F\x8E\x81 X CLIENT'ga xush kelibsiz! Ro'yxatdan o'tganingiz uchun +500 XP va 1 ta sandiq berildi. Sandiqni yuqoridagi \xF0\x9F\x8E\x81 belgisidan oching.\n\nErtaga ham kiring - yana 1 ta sandiq!")),
    );
    $meta['next']++;
    wr('meta', $meta);
    touch_device($u);
    $refErr = trim(p('ref')) !== '' ? ref_apply($u, p('ref')) : '';
    save_user($u);
    tg_notify('account', "Yangi X CLIENT akkaunt: " . $login . ($email !== '' ? ' (' . $email . ')' : ''));
    out(array('ok' => true, 'token' => new_token($login), 'me' => pub($u, true), 'referr' => $refErr));

case 'login':
    $login = trim(p('login')); $pass = p('pass');
    if (strpos($login, '@') === false) $login = login_norm($login);
    if (strpos($login, '@') !== false) {                 // email bilan kirish
        foreach (glob(XC_DIR . '/users/*.php') as $f) {
            $x = rd('users/' . basename($f, '.php'), null);
            if ($x && isset($x['email']) && strcasecmp($x['email'], $login) === 0) { $login = $x['login']; break; }
        }
    }
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $login)) fail('bad', 'Login yoki parol noto\'g\'ri');
    $kip = 'lf' . client_ip(); $kl = 'lfu' . strtolower($login);
    if (rl_count($kip, 900) >= 60 || rl_count($kl, 900) >= 10) fail('limit', 'Juda ko\'p noto\'g\'ri urinish. 15 daqiqadan keyin qayta urinib ko\'ring');
    $u = user($login);
    if (!$u || !password_verify($pass, $u['pass'])) { rl_add($kip, 900); rl_add($kl, 900); usleep(400000); fail('bad', 'Login yoki parol noto\'g\'ri'); }
    lock();                                              // qulf faqat yozish uchun - noto'g'ri urinishlar boshqalarni to'xtatmasin
    $u = user($login);
    touch_device($u);
    if (p('mob') === '1') $u['mob'] = time();           // telefon ilovasidan kirdi
    save_user($u);
    out(array('ok' => true, 'token' => new_token($u['login']), 'me' => pub($u, true)));

case 'beat':                                             // menyu ochildi (kuniga bir marta hisoblanadi)
    if (!preg_match('/^[a-z0-9]{8,40}$/', p('device'))) fail('bad', 'bad');
    if (rl_count('bt' . client_ip(), 3600) >= 120) out(array('ok' => true));   // sun'iy "yangi o'yinchi" va disk to'ldirishga qarshi
    rl_add('bt' . client_ip(), 3600);
    /* O'yin brauzeri localStorage ni saqlamaydi - menyuning tasodifiy device id si har ochilishda yangi bo'lib,
     * bitta kompyuter o'nlab "yangi o'yinchi" bo'lib sanalardi. Shuning uchun id serverda: nik + ekran + IP tarmog'i */
    $ipn = implode('.', array_slice(explode('.', client_ip()), 0, 2));
    $dev = 'f' . substr(md5(strtolower(trim(p('nick'))) . '|' . p('res') . '|' . $ipn), 0, 15);
    geo_cc(client_ip());                                   // davlat - qulfdan oldin (yangi IP bo'lsa tarmoqqa chiqadi, boshqalar kutmasin)
    lock();
    @mkdir(XC_DIR . '/nc', 0755, true);
    $r = rd('nc/' . $dev, array());
    $new = empty($r['first']);
    if ($new) $r['first'] = time();
    $r['seen'] = time(); $r['days'] = (isset($r['days']) ? $r['days'] : 0) + 1;
    if (p('nick') !== '') $r['nick'] = clean_str(p('nick'), 40);
    if (preg_match('/^\d{3,5}x\d{3,5}$/', p('res'))) $r['res'] = p('res');
    if (p('mv') !== '') $r['ver'] = clean_str(p('mv'), 20);
    $ip = client_ip();
    if (empty($r['ip']) || $r['ip'] !== $ip || !isset($r['cc'])) { $r['ip'] = $ip; $r['cc'] = geo_cc($ip); }
    wr('nc/' . $dev, $r);
    day_mark('m', $dev, false);
    if ($new) day_mark('mn', $dev, false);
    out(array('ok' => true));

case 'reset_req':                                        // parolni tiklash: 1) emailga 6 xonali kod
    $who = p('login');
    $login = $who;
    if (strpos($who, '@') !== false) {
        foreach (glob(XC_DIR . '/users/*.php') as $f) {
            $x = rd('users/' . basename($f, '.php'), null);
            if ($x && !empty($x['email']) && strcasecmp($x['email'], $who) === 0) { $login = $x['login']; break; }
        }
    }
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $login)) fail('bad', 'Bunday akkaunt topilmadi');
    lock();
    $u = user($login);
    if (!$u) { usleep(400000); fail('bad', 'Bunday akkaunt topilmadi'); }
    if (empty($u['email'])) fail('noemail', 'Bu akkauntga email ulanmagan. Parolni tiklash uchun boost-top.com admini bilan bog\'laning');
    if (!empty($u['rst']['sent']) && time() - $u['rst']['sent'] < 120) fail('wait', 'Kod yaqinda yuborildi. 2 daqiqadan keyin qayta urinib ko\'ring');
    $code = (string)(function_exists('random_int') ? random_int(100000, 999999) : mt_rand(100000, 999999));
    $host = preg_replace('/^www\./', '', isset($_SERVER['HTTP_HOST']) ? preg_replace('/^mmb\./', '', $_SERVER['HTTP_HOST']) : 'boost-top.com');
    $subj = '=?UTF-8?B?' . base64_encode('X CLIENT: parolni tiklash kodi / код восстановления') . '?=';
    $body = "X CLIENT (boost-top.com)\r\n\r\nLogin: " . $u['login'] . "\r\nKod / Код: " . $code . "\r\n\r\n"
        . "Kodni o'yindagi X CLIENT oynasiga kiriting. Kod 15 daqiqa amal qiladi.\r\n"
        . "Введите код в окне X CLIENT в игре. Код действует 15 минут.\r\n\r\n"
        . "Agar siz so'ramagan bo'lsangiz - bu xatga e'tibor bermang.\r\n";
    $hdr = "From: X CLIENT <noreply@" . $host . ">\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0\r\n";
    if (!function_exists('mail') || !@mail($u['email'], $subj, $body, $hdr)) fail('mail', 'Serverdan email yuborib bo\'lmadi. boost-top.com admini bilan bog\'laning');
    $u['rst'] = array('h' => password_hash($code, PASSWORD_DEFAULT), 'exp' => time() + 900, 'n' => 0, 'sent' => time());
    save_user($u);
    out(array('ok' => true, 'login' => $u['login'], 'email' => preg_replace('/^(.).*(@.*)$/', '$1*****$2', $u['email'])));

case 'reset_do':                                         // 2) kod + yangi parol
    $login = p('login'); $code = preg_replace('/\D/', '', p('code')); $np = p('newpass');
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $login)) fail('bad', 'Bunday akkaunt topilmadi');
    if (strlen($np) < 4) fail('pass', 'Yangi parol kamida 4 belgi');
    lock();
    $u = user($login);
    if (!$u || empty($u['rst'])) fail('code', 'Avval kod so\'rang');
    if (time() > $u['rst']['exp'] || $u['rst']['n'] >= 5) { unset($u['rst']); save_user($u); fail('code', 'Kod eskirdi. Yangi kod so\'rang'); }
    if (!password_verify($code, $u['rst']['h'])) { $u['rst']['n']++; save_user($u); usleep(400000); fail('code', 'Kod noto\'g\'ri'); }
    unset($u['rst']);
    $u['pass'] = password_hash($np, PASSWORD_DEFAULT); $u['pwchanged'] = time();
    $tokens = rd('tokens', array());                     // eski sessiyalar bekor qilinadi
    foreach ($tokens as $t => $l) if ($l === strtolower($u['login'])) unset($tokens[$t]);
    wr('tokens', $tokens);
    touch_device($u);
    save_user($u);
    out(array('ok' => true, 'token' => new_token($u['login']), 'me' => pub($u, true)));

/* ---------- telefon + kompyuter bitta akkaunt: kompyuterdagi menyu 6 xonali kod beradi (10 daqiqa), telefon ilovasi shu kod bilan kiradi ---------- */
case 'mcode':
    lock(); $u = auth();
    if (rl_count('mc' . strtolower($u['login']), 3600) >= 20) fail('limit', 'Juda ko\'p urinish - keyinroq');
    rl_add('mc' . strtolower($u['login']), 3600);
    $mc = rd('mcodes', array()); $now = time();
    foreach ($mc as $c => $x) if ($now - $x['t'] > 600 || $x['l'] === strtolower($u['login'])) unset($mc[$c]);   // eskilar va shu akkauntning oldingi kodi
    do { $code = (string)mt_rand(100000, 999999); } while (isset($mc[$code]));
    $mc[$code] = array('l' => strtolower($u['login']), 't' => $now); wr('mcodes', $mc);
    out(array('ok' => true, 'code' => $code, 'ttl' => 600));
case 'mclaim':
    $code = preg_replace('/\D/', '', p('code'));
    if (rl_count('mcl' . client_ip(), 900) >= 10) fail('limit', 'Juda ko\'p noto\'g\'ri urinish. 15 daqiqadan keyin qayta urinib ko\'ring');
    lock(); $mc = rd('mcodes', array());
    if (strlen($code) !== 6 || empty($mc[$code]) || time() - $mc[$code]['t'] > 600) { rl_add('mcl' . client_ip(), 900); unlock(); usleep(400000); fail('bad', 'Kod noto\'g\'ri yoki eskirgan - kompyuterda yangi kod oling'); }
    $u = user($mc[$code]['l']); unset($mc[$code]); wr('mcodes', $mc);
    if (!$u) fail('bad', 'Akkaunt topilmadi');
    $u['mob'] = time(); save_user($u);
    out(array('ok' => true, 'token' => new_token($u['login']), 'me' => pub($u, true)));

/* telefon ilovasi: Telegram orqali kirish (parolsiz). Ilova kod oladi va t.me/bot?start=lgKOD ni ochadi, bot akkauntni tasdiqlaydi, ilova tgl_st bilan kutadi */
case 'tgl_code':
    $c = xc_cfg();
    if (empty($c['tg_bot']) || empty($c['tg_token'])) fail('off', 'Telegram orqali kirish hozircha o\'chiq. Kompyuterdagi kod yoki login/parol bilan kiring');
    $bn = tg_botname(); if ($bn === '') fail('off', 'Telegram bot javob bermadi. Kompyuterdagi kod yoki login/parol bilan kiring');
    if (rl_count('tgl' . client_ip(), 3600) >= 20) fail('limit', 'Juda ko\'p urinish - keyinroq');
    rl_add('tgl' . client_ip(), 3600);
    lock(); $lg = rd('tglogin', array()); foreach ($lg as $k => $v) if (time() - $v['t'] > 600) unset($lg[$k]);
    do { $code = (string)mt_rand(10000000, 99999999); } while (isset($lg[$code]));
    $sec = bin2hex(function_exists('random_bytes') ? random_bytes(12) : openssl_random_pseudo_bytes(12));   // faqat shu ilova biladi: kodni ko'rgan boshqa odam token ololmaydi
    $lg[$code] = array('t' => time(), 'l' => '', 's' => $sec); wr('tglogin', $lg);
    out(array('ok' => true, 'code' => $code, 'sec' => $sec, 'link' => 'https://t.me/' . $bn . '?start=lg' . $code, 'ttl' => 600));
case 'tgl_st':
    $code = preg_replace('/\D/', '', p('code'));
    if (rl_count('tgs' . client_ip(), 600) >= 200) fail('limit', 'limit');
    rl_add('tgs' . client_ip(), 600);
    lock(); $lg = rd('tglogin', array());
    if (strlen($code) !== 8 || empty($lg[$code]) || time() - $lg[$code]['t'] > 600 || !hash_equals($lg[$code]['s'], (string)p('sec'))) { unlock(); fail('bad', 'Kod eskirgan - qayta urinib ko\'ring'); }
    if ($lg[$code]['l'] === '') { unlock(); out(array('ok' => true, 'wait' => 1)); }
    $u = user($lg[$code]['l']); unset($lg[$code]); wr('tglogin', $lg);
    if (!$u) fail('bad', 'Akkaunt topilmadi');
    $u['mob'] = time(); save_user($u);
    out(array('ok' => true, 'token' => new_token($u['login']), 'me' => pub($u, true)));

case 'me':
    $u = auth();
    out(array('ok' => true, 'me' => pub($u, true)));

case 'logout':
    lock();
    $tokens = rd('tokens', array());
    unset($tokens[p('token')]);
    wr('tokens', $tokens);
    out(array('ok' => true));

case 'acc_delete':                                       // akkauntni butunlay o'chirish (Google Play talabi): login + parol, faqat POST
    if (!isset($_POST['pass'])) fail('bad', 'POST kerak');
    $login = trim(p('login'));
    if (strpos($login, '@') === false) $login = login_norm($login);
    else foreach (glob(XC_DIR . '/users/*.php') as $f) {    // email bilan
        $x = rd('users/' . basename($f, '.php'), null);
        if ($x && isset($x['email']) && strcasecmp($x['email'], $login) === 0) { $login = $x['login']; break; }
    }
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $login)) fail('bad', 'Login yoki parol noto\'g\'ri');
    $kip = 'lf' . client_ip(); $kl = 'lfu' . strtolower($login);
    if (rl_count($kip, 900) >= 60 || rl_count($kl, 900) >= 10) fail('limit', 'Juda ko\'p noto\'g\'ri urinish. 15 daqiqadan keyin qayta urinib ko\'ring');
    $u = user($login);
    if (!$u || !password_verify((string)$_POST['pass'], $u['pass'])) { rl_add($kip, 900); rl_add($kl, 900); usleep(400000); fail('bad', 'Login yoki parol noto\'g\'ri'); }
    lock();
    $l = strtolower($u['login']);
    $tokens = rd('tokens', array());
    foreach ($tokens as $k => $v) if (strtolower((string)$v) === $l) unset($tokens[$k]);
    wr('tokens', $tokens);
    foreach (array_merge((array)glob(XC_DIR . '/chat/' . $l . '__*.php'), (array)glob(XC_DIR . '/chat/*__' . $l . '.php')) as $f) @unlink($f);
    @unlink(XC_DIR . '/av/' . $l . '.php');
    @unlink(XC_DIR . '/users/' . $l . '.php');
    tg_notify('account', "X CLIENT akkaunt o'chirildi (o'zi so'radi): " . $u['login']);
    out(array('ok' => true));

case 'save':                                             // bulutga saqlash: sozlamalar, tugmalar, sevimlilar
    lock();
    $u = auth();
    $c = json_decode(p('cloud'), true);
    if (!is_array($c) || strlen(p('cloud')) > 60000) fail('bad', 'Ma\'lumot noto\'g\'ri');
    $u['cloud'] = $c; $u['cloudt'] = time();
    touch_device($u);
    save_user($u);
    out(array('ok' => true, 'cloudt' => $u['cloudt'], 'devices' => count($u['devices'])));

case 'profile':                                          // nom / email / parol
    lock();
    $u = auth();
    $name = p('name');
    if ($name !== '') {
        $name = preg_replace('/["\\\\;]/', '', $name);
        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 24) fail('name', 'Nom 2-24 belgi');
        $u['name'] = $name;
    }
    $email = p('email');
    if ($email !== '') { if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email', 'Email noto\'g\'ri'); $u['email'] = $email; }
    if (p('newpass') !== '') {
        if (!password_verify(p('oldpass'), $u['pass'])) fail('pass', 'Eski parol noto\'g\'ri');
        if (strlen(p('newpass')) < 4) fail('pass', 'Parol kamida 4 belgi');
        $u['pass'] = password_hash(p('newpass'), PASSWORD_DEFAULT); $u['pwchanged'] = time();
    }
    save_user($u);
    out(array('ok' => true, 'me' => pub($u, true)));

case 'avatar':                                           // profil rasmi (JPEG/PNG data URL, 128x128) yoki rang
    lock();
    $u = auth();
    $c = p('color');
    if ($c !== '') {
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c)) fail('bad', 'Rang noto\'g\'ri');
        $u['avc'] = $c;
    }
    $img = p('img');
    $pre = (int)p('preset');                              // o'yin ichida fayl oynasi ochilmaydi - tayyor rasmlardan biri (av/p1..p12.png)
    if ($pre >= 1 && $pre <= 12 && is_file(__DIR__ . '/av/p' . $pre . '.png')) {
        @mkdir(XC_DIR . '/av', 0755, true);
        wr('av/' . strtolower($u['login']), array('type' => 'png', 'data' => base64_encode(file_get_contents(__DIR__ . '/av/p' . $pre . '.png'))));
        $u['avt'] = time(); $img = '';
    }
    if ($img === 'none') { $u['avt'] = 0; @unlink(XC_DIR . '/av/' . strtolower($u['login']) . '.php'); }
    elseif ($img !== '') {
        if (!preg_match('#^data:image/(jpeg|png);base64,([A-Za-z0-9+/=]+)$#', $img, $m)) fail('bad', 'Rasm noto\'g\'ri');
        $bin = base64_decode($m[2]);
        if (!$bin || strlen($bin) > 80000) fail('big', 'Rasm juda katta');
        @mkdir(XC_DIR . '/av', 0755, true);
        wr('av/' . strtolower($u['login']), array('type' => $m[1], 'data' => $m[2]));
        $u['avt'] = time();
    }
    save_user($u);
    out(array('ok' => true, 'me' => pub($u, true)));

case 'av':                                               // rasmni berish
    $l = strtolower(p('l'));
    $a2 = preg_match('/^[a-z0-9_]{3,20}$/', $l) ? rd('av/' . $l, null) : null;
    if (!$a2) { header('HTTP/1.1 404 Not Found'); exit; }
    header('Content-Type: image/' . (in_array($a2['type'], array('jpeg', 'png', 'gif', 'webp')) ? $a2['type'] : 'jpeg'));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400');
    echo base64_decode($a2['data']);
    exit;

case 'ping':                                             // har daqiqada: onlayn holat + o'yin vaqti (XP)
    lock();
    $u = auth();
    $srv = p('server'); $map = p('map');
    $now = time();
    /* do'stlarga "o'yinga kirdi" xabari (Telegram): server bo'sh edi yoki 10 daqiqa ko'rinmagan edi -> endi haqiqiy serverda */
    $frn = $srv !== '' && preg_match('/^[\w.\-]+:\d+$/', $srv) && !preg_match('/^(local|loopback|localhost|127\.|0\.0\.0\.0)/i', $srv)
        && (empty($u['server']) || $now - (isset($u['seen']) ? (int)$u['seen'] : 0) > 600) && $now - (isset($u['tgstn']) ? (int)$u['tgstn'] : 0) > 1800;
    if ($frn) $u['tgstn'] = $now;
    if ($srv !== '' && preg_match('/^[\w.\-]+:\d+$/', $srv)) {
        $last = isset($u['seen']) ? $u['seen'] : 0;
        if (!empty($u['server']) && $u['server'] === $srv && $now - $last >= 50 && $now - $last <= 180) {
            $u['xp'] = (int)$u['xp'] + XP_PER_MIN;
            if (!isset($u['wk']) || $u['wk'] !== week_id()) { $u['wk'] = week_id(); $u['wkxp'] = 0; }
            $u['wkxp'] = (int)$u['wkxp'] + XP_PER_MIN;
        }
        $u['server'] = $srv; $u['map'] = substr(preg_replace('/[^\w\-]/', '', $map), 0, 40);
        $u['last'] = array('s' => $srv, 'm' => $u['map'], 't' => $now);   // oxirgi o'ynagan serveri (do'stlar profilida)
    } else { $u['server'] = ''; $u['map'] = ''; }
    $u['seen'] = $now;
    if (p('mob') === '1') $u['mobt'] = $now; else unset($u['mobt']);   // telefondan o'ynayapti (do'stlar ro'yxatida "telefonda")
    if (p('mob') === '1') {                              // kunlik statistika: telefon ilovasi foydalanuvchilari (admin Infopanel) - kuniga bir marta yoziladi
        @date_default_timezone_set('Asia/Tashkent'); $td = date('Y-m-d');
        if (!isset($u['mobd']) || $u['mobd'] !== $td) { $u['mobd'] = $td; $lg = strtolower($u['login']); day_mark('p', $lg, false); if (empty($u['mobf'])) { $u['mobf'] = $now; day_mark('pn', $lg, false); } }
    }
    $inv = array();                                      // do'stlardan kelgan takliflar (bir marta beriladi)
    if (!empty($u['inv'])) { foreach ((array)$u['inv'] as $i) if (is_array($i) && isset($i['t']) && $now - $i['t'] < 600) $inv[] = $i; $u['inv'] = array(); }
    $msgs = !empty($u['msgs']) ? $u['msgs'] : array(); $u['msgs'] = array();   // admin yuborgan shaxsiy xabarlar (bir marta)
    save_user($u);
    if ($frn) { unlock(); fr_play_notify($u, $srv, $u['map']); }
    out(array('ok' => true, 'xp' => (int)$u['xp'], 'level' => level($u['xp']), 'lvlxp' => (int)$u['xp'] % XP_PER_LEVEL, 'inv' => $inv, 'msgs' => $msgs));

case 'missions':                                         // bugungi vazifalar va qaysilari olingan
    $u = auth();
    $list = missions_today(); $day = date('Y-m-d');
    $prog = array(); foreach ($list as $x) $prog[$x['id']] = mis_prog($u, $day, $x['id']);
    $ny = ny_event(); if ($ny) { foreach ($list as &$lx) $lx['xp'] = (int)round($lx['xp'] * 1.5); unset($lx);
        $ny['n'] = isset($u['ny' . $ny['y']]) ? (int)$u['ny' . $ny['y']] : 0; $ny['has'] = in_array('fny', (array)@$u['bag']['fr'], true); $ny['now'] = time(); }
    out(array('ok' => true, 'day' => $day, 'list' => $list, 'prog' => $prog, 'done' => isset($u['mis'][$day]) ? array_keys($u['mis'][$day]) : array(), 'ny' => $ny));

case 'mission_claim':                                    // vazifa mukofoti (kuniga bir marta)
    lock();
    $u = auth();
    $list = missions_today(); $day = date('Y-m-d'); $id = p('id'); $m = null;
    foreach ($list as $x) if ($x['id'] === $id) $m = $x;
    if (!$m) fail('bad', 'Vazifa topilmadi');
    if (!isset($u['mis']) || !is_array($u['mis'])) $u['mis'] = array();
    foreach (array_keys($u['mis']) as $d) if ($d !== $day) unset($u['mis'][$d]);
    if (!empty($u['mis'][$day][$id])) fail('done', 'Allaqachon olingan');
    /* bajarilganini saytning o'zi tekshiradi (bugungi o'yin statistikasi - stat orqali yig'ilgan) */
    $okm = mis_prog($u, $day, $id) + ($id === 'min' || $id === 'xsrv' ? 2 : 0) >= $m['goal'];   // daqiqalarda 2 daq. zaxira (oxirgi xabar kechikishi)
    if (!$okm) fail('notyet', 'Vazifa hali bajarilmagan');
    $u['mis'][$day][$id] = 1;
    $ny = ny_event(); $nyr = null;
    if ($ny) {                                           // Yangi yil: XP x1.5 va ramka sari hisob
        $m['xp'] = (int)round($m['xp'] * 1.5);
        $nk = 'ny' . $ny['y']; $u[$nk] = (isset($u[$nk]) ? (int)$u[$nk] : 0) + 1; $got = false;
        if (!isset($u['bag']) || !is_array($u['bag'])) $u['bag'] = inv_of($u);
        if (!isset($u['bag']['fr']) || !is_array($u['bag']['fr'])) $u['bag']['fr'] = array();
        if ($u[$nk] >= $ny['goal'] && !in_array('fny', $u['bag']['fr'], true)) { $u['bag']['fr'][] = 'fny'; $got = true; }
        $nyr = array('n' => $u[$nk], 'goal' => $ny['goal'], 'got' => $got);
    }
    $u['xp'] = (int)$u['xp'] + $m['xp'];
    if (!isset($u['wk']) || $u['wk'] !== week_id()) { $u['wk'] = week_id(); $u['wkxp'] = 0; }
    $u['wkxp'] = (int)$u['wkxp'] + $m['xp'];
    save_user($u);
    out(array('ok' => true, 'xp' => (int)$u['xp'], 'level' => level($u['xp']), 'lvlxp' => (int)$u['xp'] % XP_PER_LEVEL, 'got' => $m['xp'], 'ny' => $nyr));

case 'whatsnew':                                         // "Nima yangi" oynasi (admin panelda yoziladi)
    out(array('ok' => true, 'w' => rd('whatsnew', null)));

case 'invite':                                           // do'stni o'zim o'ynayotgan serverga taklif qilish
    lock();
    $u = auth();
    $to = strtolower(p('to')); $ip = p('ip');
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $to)) fail('bad', 'Login noto\'g\'ri');
    if (!preg_match('/^[\w.\-]+:\d+$/', $ip)) fail('bad', 'Server manzili noto\'g\'ri');
    if (empty($u['friends']) || !in_array($to, array_map('strtolower', $u['friends']))) fail('bad', 'Faqat do\'stlarni taklif qilish mumkin');
    $t = user($to);
    if (!$t) fail('bad', 'Do\'st topilmadi');
    if (!isset($t['inv'])) $t['inv'] = array();
    $t['inv'][] = array('from' => $u['name'], 'login' => $u['login'], 'ip' => $ip, 't' => time());
    $t['inv'] = array_slice($t['inv'], -5);
    save_user($t);
    out(array('ok' => true));

case 'friends':
    $u = auth();
    $list = array();
    foreach ((isset($u['friends']) ? $u['friends'] : array()) as $fl) {
        $f = user($fl);
        if ($f) { $x = pub($f, false); $x['unread'] = isset($u['unread'][strtolower($fl)]) ? (int)$u['unread'][strtolower($fl)] : 0; $list[] = $x; }
    }
    usort($list, function ($a, $b) { return ($b['online'] ? 1 : 0) - ($a['online'] ? 1 : 0); });
    $req = array();                                      // menga kelgan do'stlik so'rovlari
    foreach ((isset($u['freq']) ? $u['freq'] : array()) as $fl => $t) { $f = user($fl); if ($f) $req[] = pub($f, false); }
    out(array('ok' => true, 'friends' => $list, 'req' => $req, 'sent' => array_keys(isset($u['fsent']) ? $u['fsent'] : array())));

/* o'yinchi qidirish: login yoki ism bo'yicha (kamida 2 harf), ostida variantlar chiqadi */
case 'user_search':
    $u = auth();
    $q = strtolower(p('q'));
    if (strlen($q) < 2 || strlen($q) > 20) out(array('ok' => true, 'list' => array()));
    if (rl_count('us' . $u['login'], 60) >= 90) out(array('ok' => true, 'list' => array()));
    rl_add('us' . $u['login'], 60);
    $me = strtolower($u['login']); $fr = array_map('strtolower', isset($u['friends']) ? $u['friends'] : array());
    $hit = array();
    foreach (glob(XC_DIR . '/users/*.php') as $f) {
        $l = basename($f, '.php');
        if ($l === $me) continue;
        $x = null;
        if (strpos($l, $q) !== false) $x = user($l);
        if (!$x) continue;
        $hit[] = array('x' => $x, 's' => strpos($l, $q) === 0 ? 0 : 1);
        if (count($hit) >= 40) break;
    }
    usort($hit, function ($a, $b) { return $a['s'] - $b['s'] ?: strcmp($a['x']['login'], $b['x']['login']); });
    $list = array();
    foreach (array_slice($hit, 0, 8) as $h) {
        $l = strtolower($h['x']['login']); $r = pub($h['x'], false); unset($r['server'], $r['map']);
        $r['st'] = in_array($l, $fr) ? 'friend' : (isset($u['fsent'][$l]) ? 'sent' : (isset($u['freq'][$l]) ? 'req' : ''));
        $list[] = $r;
    }
    out(array('ok' => true, 'list' => $list));

/* do'stlik: so'rov yuboriladi, u tomonda "qabul qilish / rad etish" chiqadi */
case 'friend_add':
case 'friend_accept':
case 'friend_decline':
case 'friend_del':
    lock();
    $u = auth();
    $fl = strtolower(p('login')); $me = strtolower($u['login']);
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $fl)) fail('bad', 'Login noto\'g\'ri');
    if ($fl === $me) fail('self', 'O\'zingizni qo\'sha olmaysiz');
    $t = user($fl);
    if (!$t) fail('nouser', 'Bunday o\'yinchi yo\'q');
    foreach (array('friends', 'freq', 'fsent') as $k) { if (!isset($u[$k]) || !is_array($u[$k])) $u[$k] = array(); if (!isset($t[$k]) || !is_array($t[$k])) $t[$k] = array(); }
    $u['friends'] = array_map('strtolower', $u['friends']); $t['friends'] = array_map('strtolower', $t['friends']);
    $st = '';
    if ($a === 'friend_add' || $a === 'friend_accept') {
        if (in_array($fl, $u['friends']) && in_array($me, $t['friends'])) $st = 'friend';
        elseif (isset($u['freq'][$fl]) || in_array($me, $t['friends'])) {             // u menga so'rov yuborgan (yoki eski usulda qo'shgan) - qabul
            if (!in_array($fl, $u['friends'])) $u['friends'][] = $fl;
            if (!in_array($me, $t['friends'])) $t['friends'][] = $me;
            unset($u['freq'][$fl], $t['fsent'][$me], $u['fsent'][$fl], $t['freq'][$me]);
            $st = 'friend';
        } elseif ($a === 'friend_add') {
            /* "Juda ko'p" xatosi chiqmasin: javobsiz qolgan eski so'rovlar (30 kundan eski) tozalanadi,
             * chegaraga yetsa - eng eskisi o'chirilib yangisi qo'shiladi (oldin so'rov umuman yuborilmasdi) */
            $old = time() - 30 * 86400;
            foreach ($u['fsent'] as $kk => $tt) if ($tt < $old) unset($u['fsent'][$kk]);
            foreach ($t['freq'] as $kk => $tt) if ($tt < $old) unset($t['freq'][$kk]);
            if (count($u['fsent']) >= 300) { asort($u['fsent']); $u['fsent'] = array_slice($u['fsent'], -299, 299, true); }
            if (count($t['freq']) >= 300) { asort($t['freq']); $t['freq'] = array_slice($t['freq'], -299, 299, true); }
            $u['fsent'][$fl] = time(); $t['freq'][$me] = time();
            $st = 'sent';
        } else fail('noreq', 'So\'rov topilmadi');
        if (count($u['friends']) > 2000) fail('many', 'Do\'stlar ko\'p');
    } elseif ($a === 'friend_decline') {
        unset($u['freq'][$fl], $t['fsent'][$me]);
    } else {
        $u['friends'] = array_values(array_diff($u['friends'], array($fl))); $t['friends'] = array_values(array_diff($t['friends'], array($me)));
        unset($u['fsent'][$fl], $t['freq'][$me]);
    }
    save_user($u); save_user($t);
    if ($a === 'friend_add' && $st === 'sent') { unlock(); tg_fr_req($t, $u); }   // menyuda bo'lmasa - Telegram'ga, qabul/rad tugmalari bilan
    out(array('ok' => true, 'st' => $st, 'friends' => $u['friends']));

/* do'stlar bilan yozishma: xc_data/chat/<a>__<b> (oxirgi 100 ta xabar) */
case 'msg_send':
case 'msg_list':
    if ($a === 'msg_send') lock();
    $u = auth();
    $fl = strtolower(p('login')); $me = strtolower($u['login']);
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $fl) || $fl === $me) fail('bad', 'Login noto\'g\'ri');
    $pair = array($me, $fl); sort($pair); $ck = 'chat/' . $pair[0] . '__' . $pair[1];
    if ($a === 'msg_send') {
        if (!in_array($fl, array_map('strtolower', isset($u['friends']) ? $u['friends'] : array()))) fail('bad', 'Faqat do\'stlarga yozish mumkin');
        $txt = trim(preg_replace('/[\x00-\x1f]+/u', ' ', p('text')));
        if ($txt === '') fail('empty', 'Xabar bo\'sh');
        if (function_exists('mb_substr')) $txt = mb_substr($txt, 0, 300, 'UTF-8'); else $txt = substr($txt, 0, 300);
        if (rl_count('ms' . $me, 60) >= 20) fail('limit', 'Juda tez yozyapsiz, biroz kuting');
        rl_add('ms' . $me, 60);
        @mkdir(XC_DIR . '/chat', 0755, true);
        $c = rd($ck, array());
        $c[] = array('f' => $me, 'm' => $txt, 't' => time());
        wr($ck, array_slice($c, -100));
        $t = user($fl);
        if ($t) { if (!isset($t['unread']) || !is_array($t['unread'])) $t['unread'] = array(); $t['unread'][$me] = (isset($t['unread'][$me]) ? (int)$t['unread'][$me] : 0) + 1;
            $tn = !empty($t['tgid']) && empty($t['tgoff']) && !is_online($t) && (!isset($t['tgmn'][$me]) || time() - (int)$t['tgmn'][$me] >= 600);
            if ($tn) { if (!isset($t['tgmn']) || !is_array($t['tgmn'])) $t['tgmn'] = array(); $t['tgmn'][$me] = time(); }
            save_user($t);
            if ($tn) { unlock(); tg_msg_note($t, $u, $txt); } }
        out(array('ok' => true));
    }
    $c = rd($ck, array());
    if (!empty($u['unread'][$fl])) { lock(); $u = user($me); unset($u['unread'][$fl]); save_user($u); }
    out(array('ok' => true, 'list' => array_slice($c, -60)));

/* tez-tez (15 soniyada) so'raladigan engil bildirishnoma: yangi xabarlar va do'stlik so'rovlari */
/* ---------- klanlar: 10 kishigacha jamoa, teg [TAG], taklif kodi bilan qo'shilish, haftalik klan reytingi (a'zolar killari) ---------- */
case 'clan_create':
case 'clan_join':
case 'clan_leave':
case 'clan_kick':
case 'clan_info':
case 'clan_top':
    @mkdir(XC_DIR . '/clans', 0755, true);
    if ($a === 'clan_top') {
        $cache = rd('clantop', null);
        if ($cache && time() - $cache['t'] < 300) out(array('ok' => true, 'top' => $cache['top']));
        $top = array(); $wk = week_id();
        foreach (glob(XC_DIR . '/clans/*.php') as $f) {
            $c = rd('clans/' . basename($f, '.php'), null); if (!$c) continue;
            $k = 0; foreach ($c['members'] as $ml) { $m = user($ml); if ($m && isset($m['wkkid']) && $m['wkkid'] === $wk) $k += (int)$m['wkk']; }
            $top[] = array('name' => $c['name'], 'tag' => $c['tag'], 'n' => count($c['members']), 'k' => $k);
        }
        usort($top, function ($x, $y) { return $y['k'] - $x['k']; });
        $top = array_slice($top, 0, 10); wr('clantop', array('t' => time(), 'top' => $top));
        out(array('ok' => true, 'top' => $top));
    }
    lock();
    $u = auth(); $me = strtolower($u['login']);
    $cid = !empty($u['clan']['id']) ? $u['clan']['id'] : '';
    $c = $cid ? rd('clans/' . $cid, null) : null;
    if ($a === 'clan_create') {
        if ($c) fail('bad', 'Siz allaqachon klandasiz');
        $name = clean_str(p('name'), 24); $tag = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', p('tag')));
        if (mb_strlen($name, 'UTF-8') < 3) fail('bad', 'Klan nomi kamida 3 harf');
        if (strlen($tag) < 2 || strlen($tag) > 5) fail('bad', 'Teg 2-5 ta lotin harf yoki raqam');
        foreach (glob(XC_DIR . '/clans/*.php') as $f) { $x = rd('clans/' . basename($f, '.php'), null); if ($x && $x['tag'] === $tag) fail('bad', 'Bu teg band'); }
        $cid = strtolower($tag);
        $c = array('id' => $cid, 'name' => $name, 'tag' => $tag, 'owner' => $me, 'members' => array($me), 'code' => strtoupper(substr(bin2hex(function_exists('random_bytes') ? random_bytes(4) : openssl_random_pseudo_bytes(4)), 0, 6)), 't' => time());
        wr('clans/' . $cid, $c);
        $u['clan'] = array('id' => $cid, 'tag' => $tag, 'name' => $name); ach_check($u); save_user($u);
    } elseif ($a === 'clan_join') {
        if ($c) fail('bad', 'Avval hozirgi klandan chiqing');
        if (rl_count('cj' . strtolower($u['login']), 3600) >= 15) fail('limit', 'Juda ko\'p urinish, keyinroq');   // taklif kodini terib topmasin
        rl_add('cj' . strtolower($u['login']), 3600);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', p('code'))); $found = null;
        foreach (glob(XC_DIR . '/clans/*.php') as $f) { $x = rd('clans/' . basename($f, '.php'), null); if ($x && $code !== '' && hash_equals($x['code'], $code)) $found = $x; }
        if (!$found) fail('bad', 'Taklif kodi noto\'g\'ri');
        if (count($found['members']) >= 10) fail('bad', 'Klan to\'la (10 kishi)');
        $found['members'][] = $me; wr('clans/' . $found['id'], $found); $c = $found;
        $u['clan'] = array('id' => $c['id'], 'tag' => $c['tag'], 'name' => $c['name']); ach_check($u); save_user($u);
    } elseif ($a === 'clan_leave') {
        if (!$c) fail('bad', 'Siz klanda emassiz');
        $c['members'] = array_values(array_diff($c['members'], array($me)));
        if (!$c['members']) @unlink(XC_DIR . '/clans/' . $c['id'] . '.php');
        else { if ($c['owner'] === $me) $c['owner'] = $c['members'][0]; wr('clans/' . $c['id'], $c); }
        unset($u['clan']); save_user($u);
        out(array('ok' => true, 'clan' => null));
    } elseif ($a === 'clan_kick') {
        if (!$c || $c['owner'] !== $me) fail('bad', 'Faqat klan boshlig\'i chiqara oladi');
        $who = strtolower(p('who'));
        if ($who === $me || !in_array($who, $c['members'])) fail('bad', 'Topilmadi');
        $c['members'] = array_values(array_diff($c['members'], array($who))); wr('clans/' . $c['id'], $c);
        $w = user($who); if ($w) { unset($w['clan']); save_user($w); }
    }
    if (!$c) out(array('ok' => true, 'clan' => null));
    $wk = week_id(); $mem = array(); $k = 0;
    foreach ($c['members'] as $ml) { $m = user($ml); if (!$m) continue; $x = pub($m, false); $x['wk'] = $x['st']['wk']; $k += $x['wk']; $mem[] = $x; }
    usort($mem, function ($x, $y) { return $y['wk'] - $x['wk']; });
    out(array('ok' => true, 'clan' => array('id' => $c['id'], 'name' => $c['name'], 'tag' => $c['tag'], 'owner' => $c['owner'], 'boss' => $c['owner'] === $me,
        'code' => $c['code'], 'members' => $mem, 'wk' => $k)));

/* ---------- taklif kodi: kodi = taklif qilganning logini. Yangi akkaunt 7 kun ichida kiritadi.
 * Taklif qilgan: +300 XP (3 ta taklifda "Taklifchi" yutug'i), yangi o'yinchi: +100 XP. Bir IP dan kuniga 3 tadan ortiq emas */
case 'ref_set':
    lock();
    $u = auth();
    if (time() - (int)$u['created'] > 7 * 86400) fail('bad', 'Taklif kodi faqat ro\'yxatdan o\'tgandan keyin 7 kun ichida kiritiladi');
    $re = ref_apply($u, p('code'));
    if ($re !== '') fail('bad', $re);
    out(array('ok' => true, 'me' => pub($u, true)));

/* ---------- Chit haqida shikoyat (o'yin paytida): 24 soatda bitta serverdagi bitta nikka 3+ turli o'yinchi - admin Telegram'ga ---------- */
case 'cheat_rep':
    $u = auth();
    $ip = p('ip'); $nick = clean_str(p('nick'), 40); $why = p('why');
    if (!preg_match('/^[\w.\-]+:\d+$/', $ip) || $nick === '' || !in_array($why, array('aim', 'wh', 'speed', 'other'), true)) fail('bad', 'Noto\'g\'ri ma\'lumot');
    if (rl_count('cheat' . strtolower($u['login']), 86400) >= 10) fail('limit', 'Bugun juda ko\'p shikoyat yubordingiz');
    rl_add('cheat' . strtolower($u['login']), 86400);
    lock();
    $l = rd('cheats', array()); $now = time(); $key = strtolower($ip . '|' . $nick); $who = array(strtolower($u['login']) => 1);
    foreach ($l as $x) if ($now - $x['t'] < 86400 && strtolower($x['ip'] . '|' . $x['nick']) === $key) $who[$x['by']] = 1;
    $l[] = array('t' => $now, 'ip' => $ip, 'nick' => $nick, 'why' => $why, 'by' => strtolower($u['login']), 'demo' => preg_replace('/[^\w\-]/', '', p('demo')));
    if (count($l) > 400) $l = array_slice($l, -400);
    wr('cheats', $l); unlock();
    if (count($who) === 3) tg_notify('cheat', "\xE2\x9A\xA0 Ehtimoliy chiter: " . $nick . "\nServer: " . $ip . "\n24 soatda 3 ta turli o'yinchi shikoyat qildi (" . implode(', ', array_keys($who)) . ")");
    out(array('ok' => true, 'n' => count($who)));

/* ---------- Aim test (60 soniya, joyida turgan botlar): haftalik TOP-10. Natija o'yinchining eng yaxshisi bilan almashadi ---------- */
case 'aim_set':
    $u = auth();
    $k = max(0, (int)p('k')); $h = max(0, min($k, (int)p('h')));
    if ($k > 90) fail('bad', 'Natija noto\'g\'ri');                   // 60 soniyada 90 dan ko'p kill - imkonsiz
    if (rl_count('aim' . strtolower($u['login']), 3600) >= 40) fail('limit', 'Juda ko\'p');
    rl_add('aim' . strtolower($u['login']), 3600);
    lock();
    $wk = 'aimtop_' . week_id(); $b = rd($wk, array()); $lk = strtolower($u['login']);
    $old = isset($b[$lk]) ? $b[$lk] : null;
    $better = !$old || $k > $old['k'] || ($k === $old['k'] && $h > $old['h']);
    if ($better) { $b[$lk] = array('n' => $u['name'], 'k' => $k, 'h' => $h, 't' => time()); wr($wk, $b); }
    unlock();
    out(array('ok' => true, 'best' => $better, 'top' => aim_top($b), 'me' => $b[$lk]));
case 'aim_top':
    out(array('ok' => true, 'top' => aim_top(rd('aimtop_' . week_id(), array()))));

/* ---------- CFG kodi: sozlama + tugmalar 6 belgili kod bilan ulashiladi (xc_data/cfgs) ---------- */
case 'cfg_share':
    $raw = p('cfg');
    if (strlen($raw) < 10 || strlen($raw) > 30000) fail('bad', 'CFG noto\'g\'ri');
    $c = json_decode($raw, true);
    if (!is_array($c) || !isset($c['s']) || !is_array($c['s'])) fail('bad', 'CFG noto\'g\'ri');
    if (rl_count('cfg' . client_ip(), 3600) >= 20) fail('limit', 'Juda ko\'p. Keyinroq urinib ko\'ring');
    rl_add('cfg' . client_ip(), 3600);
    @mkdir(XC_DIR . '/cfgs', 0755, true);
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do { $code = ''; for ($i = 0; $i < 6; $i++) $code .= $abc[mt_rand(0, strlen($abc) - 1)]; } while (is_file(XC_DIR . '/cfgs/' . $code . '.php'));
    unset($c['s']['name'], $c['s']['tag']);
    $title = trim(clean_str(p('title'), 40)); $who = '';
    $tok = p('token'); if (preg_match('/^[a-f0-9]{40}$/', $tok)) { $tks = rd('tokens', array()); if (!empty($tks[$tok])) $who = $tks[$tok]; }
    wr('cfgs/' . $code, array('t' => time(), 'c' => $c, 'title' => $title, 'who' => $who, 'lk' => array(), 'uses' => 0));
    cap_dir(XC_DIR . '/cfgs', 5000);
    if ($title !== '' && p('pub') === '1') {               // "Mashhur CFGlar" ro'yxatiga
        lock(); $ix = rd('cfgpub', array());
        $ix[$code] = array('code' => $code, 'title' => $title, 'who' => $who, 't' => time(), 'likes' => 0, 'uses' => 0);
        if (count($ix) > 300) { uasort($ix, function ($a, $b) { return ($b['likes'] * 5 + $b['uses']) - ($a['likes'] * 5 + $a['uses']); }); $ix = array_slice($ix, 0, 300, true); }
        wr('cfgpub', $ix);
    }
    out(array('ok' => true, 'code' => $code));

case 'feat':                                             // menyu: qaysi funksiyalar yoqilgan
    $f = array(); foreach (feat_list() as $k => $n) $f[$k] = feat_on($k) ? 1 : 0;
    out(array('ok' => true, 'f' => $f, 'beta' => is_beta_tester() ? 1 : 0));

/* ---------- menyu tezligi (admin panel > Tezlik): har sessiyada bir marta ---------- */
case 'perf':
    if (rl_count('pf' . client_ip(), 3600) >= 6) out(array('ok' => true));
    rl_add('pf' . client_ip(), 3600);
    $v = preg_replace('/[^0-9]/', '', p('v')); if ($v === '' || strlen($v) > 12) out(array('ok' => true));
    if (!is_file(XC_DIR . '/perf/' . $v . '.php')) cap_dir(XC_DIR . '/perf', 300);
    $load = max(0, min(60000, (int)p('load'))); $lag = max(0, min(60000, (int)p('lag'))); $fps = max(0, min(1000, (int)p('fps')));
    @mkdir(XC_DIR . '/perf', 0755, true); lock();
    $x = rd('perf/' . $v, array('n' => 0, 'load' => 0, 'lag' => 0, 'bad' => 0, 'game' => 0, 'fps' => 0, 'fpsn' => 0, 'low' => 0, 't0' => time()));
    $x['n']++; $x['load'] += $load; $x['lag'] += $lag; if ($lag > 500) $x['bad']++; if (p('game') === '1') $x['game']++; if (p('low') === '1') $x['low']++;
    if ($fps > 0) { $x['fps'] += $fps; $x['fpsn']++; }
    $x['t1'] = time(); wr('perf/' . $v, $x);
    out(array('ok' => true));

case 'music':                                            // menyu musiqalari ro'yxati (admin panel > Sozlamalar)
    $c = xc_cfg(); $l = array();
    foreach (preg_split('/\r?\n/', isset($c['music']) ? $c['music'] : '') as $ln) { $x = array_map('trim', explode('|', $ln)); if (count($x) === 2 && $x[0] !== '' && preg_match('/^[\w\/.\-]+\.mp3$/', $x[1])) $l[] = array($x[0], $x[1]); }
    out(array('ok' => true, 'list' => $l));
case 'cfg_top':
    $ix = array_values(rd('cfgpub', array()));
    usort($ix, function ($a, $b) { return ($b['likes'] * 5 + $b['uses']) - ($a['likes'] * 5 + $a['uses']); });
    out(array('ok' => true, 'list' => array_slice($ix, 0, 50)));
case 'cfg_like':
    lock();
    $u = auth();
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', p('code')));
    $x = rd('cfgs/' . $code, null); if (!$x) fail('bad', 'Kod topilmadi');
    $me = strtolower($u['login']);
    if (!isset($x['lk'])) $x['lk'] = array();
    if (isset($x['lk'][$me])) fail('done', 'Allaqachon yoqtirgansiz');
    $x['lk'][$me] = 1; wr('cfgs/' . $code, $x);
    $ix = rd('cfgpub', array()); if (isset($ix[$code])) { $ix[$code]['likes'] = count($x['lk']); wr('cfgpub', $ix); }
    out(array('ok' => true, 'likes' => count($x['lk'])));

case 'cfg_get':
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', p('code')));
    if (strlen($code) !== 6) fail('bad', 'Kod 6 belgidan iborat');
    $x = rd('cfgs/' . $code, null);
    if (!$x) fail('bad', 'Kod topilmadi');
    $ix = rd('cfgpub', array());
    if (isset($ix[$code]) && rl_count('cfgu' . $code . client_ip(), 86400) < 1) { rl_add('cfgu' . $code . client_ip(), 86400); lock(); $ix = rd('cfgpub', array()); $ix[$code]['uses']++; wr('cfgpub', $ix); }
    out(array('ok' => true, 'cfg' => $x['c']));

/* ---------- Telegram bot: o'yinchi akkauntini ulaydi -> /me, /friends, /top, /online ---------- */
case 'tg_code':
    lock();
    $u = auth();
    $c = xc_cfg();
    if (empty($c['tg_bot']) || empty($c['tg_token'])) fail('off', 'Telegram bot hali yoqilmagan');
    $codes = rd('tglink', array()); foreach ($codes as $k => $v) if (time() - $v['t'] > 900) unset($codes[$k]);
    do { $code = (string)mt_rand(100000, 999999); } while (isset($codes[$code]));
    $codes[$code] = array('l' => strtolower($u['login']), 't' => time()); wr('tglink', $codes);
    $bn = tg_botname();
    out(array('ok' => true, 'code' => $code, 'bot' => $bn, 'link' => $bn !== '' ? 'https://t.me/' . $bn . '?start=' . $code : '', 'linked' => !empty($u['tgid']), 'gift' => empty($u['tgbonus'])));
case 'tg_st':                                            // menyu: QR skanerlandimi (ulandi) - har 4 s so'raydi
    $u = auth();
    out(array('ok' => true, 'linked' => !empty($u['tgid']), 'chests' => chests_avail($u)));
case 'tg_unlink':
    lock(); $u = auth(); unset($u['tgid']); save_user($u); out(array('ok' => true));

/* ---------- muammolar hisoboti (admin panel > Muammolar): launcher va menyu nima bo'lganini yuboradi.
 * Kunlik fayl: probs/<sana> = [tur => [kompyuter => 1]] - har tur bo'yicha nechta kompyuterda bo'lgani ---------- */
case 'prob':
    $k = p('k');
    if (!in_array($k, array('hitch', 'demo_bar', 'net_slow', 'dl_net', 'dl_disk', 'dl_perm', 'av_del', 'setup_no', 'setup_fail', 'menu_wd', 'menu_lite', 'offline', 'dl_mirror', 'gpu_nodrv', 'safe_mode', 'autover', 'start_fail', 'game_crash', 'proc_fail', 'launch_err', 'smart_fix', 'elev_fixed', 'elev_uac', 'gpu_virt', 'fw_ok', 'fw_fail', 'ram_low', 'dl_short', 'upd_fail', 'shot_black', 'f1_join', 'f1_in', 'f1_fail', 'f1_stuck', 'join_stuck', 'join_slow', 'join_fail', 'mob_crash', 'mob_anr', 'mob_lowmem', 'mob_join', 'mob_upd', 'vc_ok', 'vc_fail', 'vc_deny', 'mob_lite', 'bind_fix', 'start_aff', 'aff_ok', 'appinit', 't0_fix', 'tls12_on', 'mob_scope', 'prefetch', 'demo_hl', 'res_mm', 'res_ok', 'demo_dbg', 'nc_api', 'res_stx', 'rl_ok', 'rl_fail', 'rl_nosrv', 'rl_tok', 'rl_off', 'rl_sock', 'rl_full', 'rl_busy', 'tb_fix', 'classic', 'classic_back', 'pman_fix', 'netmon', 'mob_rc'), true)) out(array('ok' => true));
    if (rl_count('pb' . client_ip(), 3600) >= 30) out(array('ok' => true));
    rl_add('pb' . client_ip(), 3600);
    $who = strtolower(p('d')); if (!preg_match('/^[a-z0-9]{8,40}$/', $who)) $who = 'ip' . substr(md5(client_ip()), 0, 10);
    @date_default_timezone_set('Asia/Tashkent'); @mkdir(XC_DIR . '/probs', 0755, true);
    lock(); $f = 'probs/' . date('Y-m-d'); $x = rd($f, array()); if (!isset($x[$k])) $x[$k] = array();
    if (count($x[$k]) < 5000) $x[$k][$who] = 1;
    wr($f, $x);
    $det = clean_str(p('x'), 1100);                       // tafsilot: qaysi modul yiqildi (launcher Windows jurnalidan oladi)
    if ($det !== '') probx_add($k, $who, $det);
    /* 8. Telegram: bugun shu muammo 5, 20, 50, 100 ta kompyuterga yetsa - adminga darhol xabar */
    $n = count($x[$k]); $nm = array('dl_net' => "CS 1.6 yuklanmadi (internet)", 'dl_disk' => "diskda joy yo'q", 'dl_perm' => "papkaga yozib bo'lmadi", 'av_del' => "antivirus faylni o'chirdi",
        'setup_no' => "o'rnatishga ruxsat berilmadi", 'setup_fail' => "o'rnatuvchi ishga tushmadi", 'menu_wd' => "menyu 20 s da ochilmadi", 'gpu_nodrv' => "videokarta drayveri yo'q", 'gpu_virt' => "asosiy ekran virtual drayverda (GameFusion va h.k.)", 'fw_ok' => "LAN server: firewall ruxsati qo'shildi", 'ram_low' => "o'yin oldidan bo'sh xotira kam (1.5 GB dan kam)", 'dl_short' => "CS 1.6 o'rnatuvchisi chala yuklandi - qayta / zaxiradan yuklanmoqda", 'upd_fail' => "launcher yangilanmadi (fayl yuklanmadi)", 'fw_fail' => "LAN server: firewall ruxsatiga «Да» bosilmadi (boshqalar ulana olmaydi)", 'safe_mode' => "3 marta ketma-ket yiqilish (xavfsiz rejim)", 'start_fail' => "o'yin ochilishda yiqildi (0xc0000005)", 'dl_mirror' => "cssborka.uz dan yuklanmadi - zaxira manzil ishlatildi", 'join_stuck' => "serverga kirishda 60 s dan ko'p yuklanish (qotib qoldi)", 'join_fail' => "serverga kirolmay yuklanishda chiqib ketdi", 'mob_crash' => "telefon: ilova/o'yin yiqildi", 'mob_anr' => "telefon: o'yin qotib qoldi (ANR)", 'mob_join' => "telefon: serverga kira olmadi", 'mob_upd' => "telefon: ilova yangilanmadi", 'vc_fail' => "Visual C++ avtomatik o'rnatilmadi");
    if ($det === '' && $k !== 'menu_lite' && $k !== 'offline') probx_add($k, $who, '-');
    if (isset($nm[$k]) && in_array($n, array(5, 20, 50, 100), true)) tg_notify('report', "X CLIENT muammo: bugun " . $n . " ta kompyuterda - " . $nm[$k] . ". Admin panel > Muammolar");
    out(array('ok' => true));

/* ---------- menyu xatolari (avtomatik): bir xil xato bir yozuvga yig'iladi, admin panel > Xatolar ---------- */
case 'jserr':
    if (rl_count('je' . client_ip(), 3600) >= 20) out(array('ok' => true));
    rl_add('je' . client_ip(), 3600);
    $msg = clean_str(p('msg'), 300); if ($msg === '') out(array('ok' => true));
    $src = clean_str(p('src'), 60); $line = (int)p('line'); $k = substr(md5($msg . '|' . $src . '|' . $line), 0, 12);
    lock(); $all = rd('jserr', array()); $new = !isset($all[$k]);
    if ($new) $all[$k] = array('msg' => $msg, 'src' => $src, 'line' => $line, 'ver' => clean_str(p('ver'), 20), 'n' => 0, 'first' => time(), 'last' => 0, 'ua' => clean_str(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 120));
    $all[$k]['n']++; $all[$k]['last'] = time(); $all[$k]['ver'] = clean_str(p('ver'), 20);
    if (count($all) > 200) { uasort($all, function ($a, $b) { return $b['last'] - $a['last']; }); $all = array_slice($all, 0, 200, true); }
    wr('jserr', $all);
    if ($new) tg_notify('report', "X CLIENT menyusida yangi xato: " . $msg . " (" . $src . ":" . $line . ")");
    $hv = rd('jserr_hour', array()); $hk = date('YmdH') . '-' . preg_replace('/[^0-9]/', '', p('ver'));   // shu soatda shu versiyada nechta xato
    $hv[$hk] = (isset($hv[$hk]) ? $hv[$hk] : 0) + 1; if (count($hv) > 48) $hv = array_slice($hv, -48, 48, true); wr('jserr_hour', $hv);
    if ($hv[$hk] === 15) tg_notify('report', "DIQQAT! Menyu v" . clean_str(p('ver'), 20) . " da 1 soatda 15+ xato. Admin panel > Menyu versiyalari > oldingisiga qaytaring.");
    out(array('ok' => true));

/* ---------- qaysi tugmalar bosiladi (admin panel > Tugmalar): menyu 2 daqiqada bir yig'ib yuboradi ---------- */
case 'clicks':
    if (!feat_on('clicks')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    if (rl_count('ck' . client_ip(), 3600) >= 40) out(array('ok' => true));
    rl_add('ck' . client_ip(), 3600);
    $c = json_decode(p('c'), true); if (!is_array($c)) out(array('ok' => true));
    @mkdir(XC_DIR . '/clicks', 0755, true); @date_default_timezone_set('Asia/Tashkent');
    lock(); $k = 'clicks/' . date('Y-m-d'); $x = rd($k, array());
    foreach (array_slice($c, 0, 60, true) as $a => $n) { $a = (string)$a; if (!preg_match('/^[a-z0-9_:\-]{1,40}$/i', $a) || (!isset($x[$a]) && count($x) >= 500)) continue; $x[$a] = (isset($x[$a]) ? $x[$a] : 0) + max(0, min(200, (int)$n)); }
    wr($k, $x);
    out(array('ok' => true));

case 'promo':                                            // admin panelda qo'yilgan reklama serverlari (muddati o'tmagan)
    $l = array(); foreach (rd('promo', array()) as $x) if (!empty($x['until']) && $x['until'] > time()) $l[] = array('ip' => $x['ip'], 'title' => $x['title']);
    out(array('ok' => true, 'list' => $l));

case 'notif':
    $u = auth();
    $un = array(); foreach ((isset($u['unread']) && is_array($u['unread']) ? $u['unread'] : array()) as $k => $n) if ($n > 0) { $f = user($k); $un[] = array('login' => $k, 'name' => $f ? $f['name'] : $k, 'n' => (int)$n); }
    $rq = array(); foreach ((isset($u['freq']) && is_array($u['freq']) ? $u['freq'] : array()) as $k => $tm) { $f = user($k); if ($f) $rq[] = array('login' => $k, 'name' => $f['name'], 't' => $tm); }
    $inv = array();                                      // do'st chaqiruvlari: 15 s ichida yetib boradi (ping 1 daqiqa kutmaydi)
    if (!empty($u['inv'])) { lock(); $u = auth(); foreach ((array)$u['inv'] as $i) if (is_array($i) && isset($i['t']) && time() - $i['t'] < 600) $inv[] = $i; $u['inv'] = array(); save_user($u); }
    $calls = array();                                    // "Sizni sog'indik": uzoq kirmagan paytda do'stlar chaqirgan
    if (!empty($u['calls'])) { lock(); $u = auth(); $calls = $u['calls']; $u['calls'] = array(); save_user($u); }
    $dinv = null; $duel = null; $dres = null;
    if (!empty($u['dinv'])) { $x = rd('duels/' . $u['dinv'], null); if ($x && $x['st'] === 'wait' && time() - $x['t'] < 90) $dinv = array('id' => $x['id'], 'from' => $x['an'], 'login' => $x['a'], 'mins' => $x['mins']); }
    if (!empty($u['duel'])) { lock(); $duel = duel_pub(duel_finish($u['duel']), strtolower($u['login'])); $u = auth(); }
    if (!empty($u['dres'])) { lock(); $u = auth(); $dres = duel_pub(rd('duels/' . $u['dres'], null), strtolower($u['login'])); unset($u['dres']); save_user($u); }
    $wn = 0; if (!empty($u['wallnew'])) { lock(); $u = auth(); $wn = (int)$u['wallnew']; $u['wallnew'] = 0; save_user($u); }
    $ring = null; $ans = array();                        // qo'ng'iroq: do'st menyuda qo'ng'iroq qilyapti / javob berdi
    if (!empty($u['ring']) || !empty($u['ringans'])) {
        lock(); $u = auth();
        if (!empty($u['ring']) && time() - $u['ring']['t'] < 90) $ring = $u['ring'];   // o'yin paytida menyu daqiqada bir so'raydi - 45 s da qo'ng'iroq yetib bormay qolardi
        if (!empty($u['ringans'])) foreach ($u['ringans'] as $x) if (time() - $x['t'] < 120) $ans[] = $x;
        unset($u['ring']); $u['ringans'] = array(); save_user($u);
    }
    out(array('ok' => true, 'unread' => $un, 'req' => $rq, 'inv' => $inv, 'calls' => $calls, 'ring' => $ring, 'ringans' => $ans, 'wallnew' => $wn, 'dinv' => $dinv, 'duel' => $duel, 'dres' => $dres));

case 'duel_req':
    lock();
    if (!feat_on('duel')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    $u = auth();
    $to = strtolower(p('to')); $mins = (int)p('mins'); if (!in_array($mins, array(5, 10, 15), true)) $mins = 10;
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $to) || empty($u['friends']) || !in_array($to, array_map('strtolower', $u['friends']))) fail('bad', 'Faqat do\'stni duelga chaqirish mumkin');
    if (!empty($u['duel'])) { $x = duel_finish($u['duel']); if ($x && $x['st'] === 'on') fail('busy', 'Sizda duel davom etyapti'); $u = auth(); }
    $t = user($to); if (!$t) fail('bad', 'Topilmadi');   // duel_finish ikkala tomonni saqlaydi - raqib undan keyin o'qiladi (eski nusxa natijani o'chirmasin)
    if (!is_online($t)) fail('off', 'Do\'stingiz hozir onlayn emas');
    @mkdir(XC_DIR . '/duels', 0755, true); cap_dir(XC_DIR . '/duels', 2000);
    $id = substr(md5(microtime() . mt_rand()), 0, 10);
    wr('duels/' . $id, array('id' => $id, 'a' => $u['login'], 'an' => $u['name'], 'b' => $t['login'], 'bn' => $t['name'], 'mins' => $mins, 'st' => 'wait', 't' => time(), 'ka' => 0, 'kb' => 0));
    $t['dinv'] = $id; save_user($t);
    out(array('ok' => true, 'id' => $id));
case 'duel_ans':
    lock();
    $u = auth();
    $id = preg_replace('/[^a-f0-9]/', '', p('id')); $d = rd('duels/' . $id, null);
    if (!$d || strtolower($d['b']) !== strtolower($u['login']) || $d['st'] !== 'wait') fail('bad', 'Duel topilmadi');
    unset($u['dinv']);
    if (p('ok') !== '1') { $d['st'] = 'no'; wr('duels/' . $id, $d); save_user($u); $a = user($d['a']); if ($a) { $a['dres'] = $id; save_user($a); } out(array('ok' => true)); }
    $d['st'] = 'on'; $d['start'] = time(); $d['end'] = time() + $d['mins'] * 60; wr('duels/' . $id, $d);
    $u['duel'] = $id; save_user($u);
    $a = user($d['a']); if ($a) { $a['duel'] = $id; save_user($a); }
    out(array('ok' => true, 'duel' => duel_pub($d, strtolower($u['login']))));

/* ---------- sandiq ochish ---------- */
case 'chest_open':
    lock();
    if (!feat_on('chest')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    $u = auth();
    if (chests_avail($u) <= 0) fail('none', 'Sandiq yo\'q. Har yangi darajada bittadan beriladi');
    $u['cho'] = (int)@$u['cho'] + 1;
    $u['bag'] = inv_of($u);
    $r = mt_rand(1, 1000); $rw = null;
    $pick = function ($all, $have) { $left = array_values(array_diff($all, $have)); return $left ? $left[mt_rand(0, count($left) - 1)] : null; };
    if ($r > 970) { $f = in_array('flegend', $u['bag']['fr']) ? null : 'flegend'; if ($f) $u['bag']['fr'][] = $f; $u['xp'] = (int)$u['xp'] + 1000; $rw = array('type' => 'legend', 'xp' => 1000, 'id' => $f, 'rar' => 'legend'); }
    elseif ($r > 820) { $f = $pick(array_diff(frames_rare(), array('flegend')), $u['bag']['fr']); if ($f) { $u['bag']['fr'][] = $f; $rw = array('type' => 'frame', 'id' => $f, 'rar' => 'epic'); } }
    elseif ($r > 570) { $c = $pick(nick_rare(), $u['bag']['nc']); if ($c) { $u['bag']['nc'][] = $c; $rw = array('type' => 'nick', 'id' => $c, 'rar' => 'rare'); } }
    if (!$rw) { $x = mt_rand(10, 30) * 10; $u['xp'] = (int)$u['xp'] + $x; $rw = array('type' => 'xp', 'xp' => $x, 'rar' => 'common'); }
    save_user($u);
    out(array('ok' => true, 'rw' => $rw, 'chests' => chests_avail($u), 'xp' => (int)$u['xp'], 'level' => level($u['xp']), 'lvlxp' => (int)$u['xp'] % XP_PER_LEVEL, 'inv' => $u['bag']));
case 'equip':
    lock();
    $u = auth();
    $inv = inv_of($u);
    if (p('nc', '-') !== '-') { $c = p('nc');
        if ($c === '') unset($u['nc']);
        elseif ((in_array($c, nick_colors(), true) && level($u['xp']) >= 10) || in_array($c, $inv['nc'], true)) $u['nc'] = $c;
        else fail('lock', 'Rangli nik 10-darajadan ochiladi (maxsus ranglar - sandiqdan)'); }
    if (p('frame', '-') !== '-') { $f = p('frame');
        if ($f === '') unset($u['frame']); elseif (in_array($f, $inv['fr'], true)) $u['frame'] = $f; else fail('lock', 'Bu ramka sizda yo\'q'); }
    save_user($u);
    out(array('ok' => true, 'me' => pub($u, true)));

/* ---------- reyting TOP ---------- */
case 'toprp':
    $l = array();
    foreach ((array)glob(XC_DIR . '/users/*.php') as $f) { $x = user(basename($f, '.php')); if ($x && !empty($x['rp'])) $l[] = array('name' => $x['name'], 'login' => $x['login'], 'rp' => (int)$x['rp'], 'rank' => rank_of((int)$x['rp']), 'nc' => isset($x['nc']) ? $x['nc'] : ''); }
    usort($l, function ($a, $b) { return $b['rp'] - $a['rp']; });
    out(array('ok' => true, 'top' => array_slice($l, 0, 20)));

/* ---------- do'st profili: daraja, statistika, yutuqlar, oxirgi faollik ---------- */
case 'uinfo':
    $u = auth();
    $t = user(strtolower(p('login')));
    if (!$t) fail('bad', 'Topilmadi');
    $r = pub($t, false);
    $st = isset($t['st']) ? $t['st'] : array(); $w = isset($st['wpn']) ? $st['wpn'] : array(); arsort($w);
    $r['wpn'] = array_slice($w, 0, 3, true);
    $r['created'] = isset($t['created']) ? (int)$t['created'] : 0;
    $r['nfr'] = isset($t['friends']) ? count($t['friends']) : 0;
    $r['isfr'] = !empty($u['friends']) && in_array(strtolower($t['login']), array_map('strtolower', $u['friends']));
    $r['wall'] = array_reverse(isset($t['wall']) ? array_slice($t['wall'], -20) : array());
    out(array('ok' => true, 'u' => $r));

/* ---------- profil devori: do'stlar profilingizga izoh qoldiradi (Steam'dagidek) ---------- */
case 'wall_add':
    lock();
    if (!feat_on('wall')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    $u = auth();
    $to = strtolower(p('to')); $txt = trim(clean_str(p('text'), 200));
    if (mb_strlen($txt, 'UTF-8') < 1) fail('bad', 'Matn bo\'sh');
    $t = preg_match('/^[a-z0-9_]{3,20}$/', $to) ? user($to) : null;
    if (!$t) fail('bad', 'Topilmadi');
    $mine = strtolower($u['login']) === $to;
    if (!$mine && (empty($u['friends']) || !in_array($to, array_map('strtolower', $u['friends'])))) fail('bad', 'Faqat do\'stlar profiliga yozish mumkin');
    if (rl_count('wall' . strtolower($u['login']), 3600) >= 20) fail('limit', 'Juda ko\'p. Keyinroq yozing');
    rl_add('wall' . strtolower($u['login']), 3600);
    if (!isset($t['wall'])) $t['wall'] = array();
    $t['wall'][] = array('id' => substr(md5(microtime() . mt_rand()), 0, 8), 'from' => $u['login'], 'name' => $u['name'], 'text' => $txt, 't' => time());
    $t['wall'] = array_slice($t['wall'], -30);
    if (!$mine) $t['wallnew'] = (isset($t['wallnew']) ? (int)$t['wallnew'] : 0) + 1;
    if (!$mine) { $t['walln'] = (isset($t['walln']) ? (int)$t['walln'] : 0) + 1; ach_check($t); }
    save_user($t);
    out(array('ok' => true));
case 'wall_del':
    lock();
    $u = auth();
    $to = strtolower(p('to')); $id = preg_replace('/[^a-f0-9]/', '', p('id'));
    $t = preg_match('/^[a-z0-9_]{3,20}$/', $to) ? user($to) : null;
    if (!$t || empty($t['wall'])) fail('bad', 'Topilmadi');
    $me = strtolower($u['login']); $n = array();
    foreach ($t['wall'] as $w) { if ($w['id'] === $id && ($me === $to || strtolower($w['from']) === $me)) continue; $n[] = $w; }
    $t['wall'] = $n; save_user($t);
    out(array('ok' => true));

/* ---------- "Bilasizmi?": siz bilan bir serverlarda o'ynagan, lekin do'stingiz bo'lmagan o'yinchilar ---------- */
case 'suggest':
    if (!feat_on('suggest')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    $u = auth();
    $me = strtolower($u['login']);
    $mys = isset($u['st']['srv']) ? $u['st']['srv'] : array(); uasort($mys, function ($a, $b) { return $b['t'] - $a['t']; });
    $mys = array_slice($mys, 0, 15, true);
    if (!$mys) out(array('ok' => true, 'list' => array()));
    $skip = array($me => 1); foreach ((isset($u['friends']) ? $u['friends'] : array()) as $f) $skip[strtolower($f)] = 1;
    foreach ((isset($u['freq']) ? $u['freq'] : array()) as $f => $x) $skip[strtolower($f)] = 1;
    $cand = array();
    foreach ((array)glob(XC_DIR . '/users/*.php') as $f) {
        $l = basename($f, '.php'); if (isset($skip[$l])) continue;
        $x = user($l); if (!$x || empty($x['seen']) || time() - $x['seen'] > 14 * 86400) continue;
        if (isset($x['freq'][$me])) continue;                // so'rov allaqachon yuborilgan
        $sc = 0; $common = '';
        foreach ((isset($x['st']['srv']) ? $x['st']['srv'] : array()) as $ip => $sv) if (isset($mys[$ip])) { $sc += 1 + min($sv['t'], $mys[$ip]['t']) / 3600; if ($common === '') $common = $sv['n'] !== '' ? $sv['n'] : $ip; }
        if ($sc > 0) { $pp = pub($x, false); $cand[] = array('s' => $sc, 'u' => array('login' => $pp['login'], 'name' => $pp['name'], 'level' => $pp['level'], 'av' => $pp['av'], 'avc' => $pp['avc'], 'online' => $pp['online'], 'common' => $common)); }
    }
    usort($cand, function ($a, $b) { return $b['s'] < $a['s'] ? -1 : 1; });
    $out = array(); foreach (array_slice($cand, 0, 6) as $c) $out[] = $c['u'];
    out(array('ok' => true, 'list' => $out));

/* ---------- qo'ng'iroq: onlayn do'stning menyusida qo'ng'iroq oynasi chiqadi (ovoz bilan) ---------- */
case 'ring':
    lock();
    if (!feat_on('ring')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    $u = auth();
    $to = strtolower(p('to'));
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $to) || empty($u['friends']) || !in_array($to, array_map('strtolower', $u['friends']))) fail('bad', 'Faqat do\'stlarga qo\'ng\'iroq qilish mumkin');
    $t = user($to);
    if (!$t) fail('bad', 'Do\'st topilmadi');
    if (!is_online($t)) fail('off', 'Do\'stingiz hozir onlayn emas');
    if (rl_count('ring' . strtolower($u['login']) . '-' . $to, 60) >= 2) fail('limit', 'Biroz kuting');
    rl_add('ring' . strtolower($u['login']) . '-' . $to, 60);
    $srv = p('srv'); if (!preg_match('/^[\w.\-]+:\d+$/', $srv)) $srv = '';
    $t['ring'] = array('from' => $u['name'], 'login' => $u['login'], 't' => time(), 'srv' => $srv);
    save_user($t);
    out(array('ok' => true));
case 'ring_ans':
    lock();
    $u = auth();
    $to = strtolower(p('to'));
    $t = preg_match('/^[a-z0-9_]{3,20}$/', $to) ? user($to) : null;
    if (!$t) fail('bad', 'Topilmadi');
    $me = strtolower($u['login']);
    if (!in_array($to, array_map('strtolower', (array)@$u['friends'])) && !in_array($me, array_map('strtolower', (array)@$t['friends']))) fail('bad', 'Topilmadi');   // faqat do'stga
    if (rl_count('ra' . strtolower($u['login']), 60) >= 10) fail('limit', 'limit'); rl_add('ra' . strtolower($u['login']), 60);
    if (!isset($t['ringans'])) $t['ringans'] = array();
    $t['ringans'][] = array('from' => $u['name'], 'login' => $u['login'], 'ok' => p('ok') === '1' ? 1 : 0, 't' => time());
    $t['ringans'] = array_slice($t['ringans'], -5);
    save_user($t);
    out(array('ok' => true));

/* ---------- kunlik kirish mukofoti: har kuni birinchi kirishda XP, ketma-ket kunlar (streak) ko'paytiradi, 7-kuni katta bonus ---------- */
case 'daily':
    lock();
    if (!feat_on('daily')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    $u = auth();
    @date_default_timezone_set('Asia/Tashkent');
    $day = date('Y-m-d'); $yd = date('Y-m-d', time() - 86400);
    $dl = isset($u['dly']) && is_array($u['dly']) ? $u['dly'] : array('d' => '', 's' => 0);
    if ($dl['d'] === $day) out(array('ok' => true, 'got' => 0, 'streak' => (int)$dl['s']));
    $yday = isset($u['dst'][$yd]) && $u['dst'][$yd]['t'] > 0 ? $u['dst'][$yd] : null;
    if ($yday) { arsort($yday['srv']); $yday['top'] = key($yday['srv']); unset($yday['srv']); }
    $streak = $dl['d'] === $yd ? (int)$dl['s'] + 1 : 1;
    $got = $streak % 7 === 0 ? 200 : 20 + 10 * min(5, ($streak - 1) % 7);
    $u['dly'] = array('d' => $day, 's' => $streak);
    if (!empty($u['created']) && $day === date('Y-m-d', (int)$u['created'] + 86400)) $u['r2'] = 1;   // ro'yxatdan o'tgach ertasiga qaytdi (admin > Natijalar)
    $u['xp'] = (int)$u['xp'] + $got;
    if (!isset($u['wk']) || $u['wk'] !== week_id()) { $u['wk'] = week_id(); $u['wkxp'] = 0; }
    $u['wkxp'] = (int)$u['wkxp'] + $got;
    $newach = ach_check($u);
    save_user($u);
    if ($streak % 7 === 0) $u['chb'] = (int)@$u['chb'] + 1;                    // 7 kun ketma-ket - sandiq
    $d2 = 0;
    if ($streak === 2 && empty($u['d2'])) { $u['chb'] = (int)@$u['chb'] + 1; $u['d2'] = 1; $d2 = 1; }   // 2-kun mukofoti (bir marta)
    save_user($u);
    out(array('ok' => true, 'd2' => $d2, 'tmr' => ($streak === 1 && empty($u['d2'])) ? 1 : 0, 'yday' => $yday, 'chests' => chests_avail($u), 'newach' => $newach, 'got' => $got, 'streak' => $streak, 'xp' => (int)$u['xp'], 'level' => level($u['xp']), 'lvlxp' => (int)$u['xp'] % XP_PER_LEVEL));

/* ---------- "Sizni sog'indik": 3+ kun kirmagan do'stni chaqirish (u qaytganda menyuda ko'radi) ---------- */
case 'miss_call':
    lock();
    $u = auth();
    $to = strtolower(p('to'));
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $to) || empty($u['friends']) || !in_array($to, array_map('strtolower', $u['friends']))) fail('bad', 'Faqat do\'stlarni chaqirish mumkin');
    $t = user($to);
    if (!$t) fail('bad', 'Do\'st topilmadi');
    if (!empty($t['seen']) && time() - $t['seen'] < 3 * 86400) fail('bad', 'Do\'stingiz yaqinda kirgan');
    if (rl_count('call' . strtolower($u['login']) . '-' . $to, 86400) >= 1) fail('limit', 'Bugun allaqachon chaqirgansiz');
    rl_add('call' . strtolower($u['login']) . '-' . $to, 86400);
    if (!isset($t['calls'])) $t['calls'] = array();
    $t['calls'][] = array('from' => $u['name'], 'login' => $u['login'], 't' => time());
    $t['calls'] = array_slice($t['calls'], -10);
    save_user($t);
    if (!empty($t['tgid'])) tg_send($t['tgid'], $u['name'] . " sizni sog'inibdi! X CLIENT ga kiring - birga o'ynaymiz.");
    out(array('ok' => true));

/* ---------- menyudagi "Taklif / shikoyat" tugmasi -> admin panel (Fikrlar) + Telegram ---------- */
case 'feedback':
    if (!feat_on('feedback')) fail('off', 'Bu funksiya vaqtincha o\'chirilgan');
    if (rl_count('fb' . client_ip(), 3600) >= 5) fail('limit', 'Bir soatda 5 tadan ko\'p yozib bo\'lmaydi');
    $txt = trim(clean_str(p('text'), 1500));
    if (mb_strlen($txt, 'UTF-8') < 3) fail('bad', 'Matn juda qisqa');
    $kind = in_array(p('kind'), array('idea', 'bug', 'complain', 'first'), true) ? p('kind') : 'idea';
    rl_add('fb' . client_ip(), 3600);
    $who = ''; $tok = p('token');
    if (preg_match('/^[a-f0-9]{40}$/', $tok)) { $tks = rd('tokens', array()); if (!empty($tks[$tok])) $who = $tks[$tok]; }
    @mkdir(XC_DIR . '/feedback', 0755, true);
    cap_dir(XC_DIR . '/feedback', 1000);
    wr('feedback/' . date('Ymd-His') . '-' . mt_rand(1000, 9999), array('t' => time(), 'kind' => $kind, 'text' => $txt, 'who' => $who, 'nick' => clean_str(p('nick'), 40), 'ver' => clean_str(p('ver'), 20), 'ip' => client_ip()));
    $kn = array('idea' => 'Taklif', 'bug' => 'Xatolik', 'complain' => 'Shikoyat', 'first' => 'Birinchi o\'yin');
    tg_notify('feedback', 'X CLIENT - ' . $kn[$kind] . ' (' . ($who !== '' ? $who : (p('nick') !== '' ? clean_str(p('nick'), 40) : 'mehmon')) . "):\n" . $txt);
    out(array('ok' => true));

/* ---------- jang statistikasi: o'yinchining hamma serverlardagi kill/o'limi akkauntga yig'iladi (Steam statistikasidek) ----------
 * Menyu o'yin davomida (2 daqiqada bir) va chiqishda shu o'yinning JAMI qiymatlarini yuboradi: sid - o'yin boshlangan vaqt (ms).
 * Server oldingi yuborilganidan farqini qo'shadi - qayta yuborish ikki marta sanalmaydi. Konsol yozuvini soxtalashtirib
 * bo'lmasligi uchun: o'yin vaqtiga nisbatan chegara (daqiqasiga 6 kill + 5). */
case 'stat':
    lock();
    $u = auth();
    $sid = preg_replace('/[^0-9]/', '', p('sid')); $ip = p('ip');
    if ($sid === '' || strlen($sid) > 15 || !preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', $ip)) fail('bad', 'bad');
    $dur = max(0, min(6 * 3600, (int)p('dur')));
    if (p('cm') !== '') $u['cdiag'] = array('cm' => (int)p('cm'), 'ck' => (int)p('ck'), 'ks' => (int)p('ks'), 'kl' => clean_str(p('kl'), 300), 'nm' => clean_str(p('nm'), 80), 't' => time());   // tashxis: konsol qatorlari / tanilgan killlar / frag bo'yicha killlar
    $ss = isset($u['ss']) && is_array($u['ss']) ? $u['ss'] : array();
    /* soxta statistika: o'yin vaqti saytning o'z soati bilan cheklanadi (o'yin birinchi marta ko'ringan paytdan beri),
     * eski (ro'yxatdan chiqib ketgan) o'yinni qayta yuborib bo'lmaydi, daqiqasiga 10 so'rovdan ko'p emas */
    $nowms = time() * 1000.0;   // soati noto'g'ri kompyuter (klub PC) boshqa qurilmalardagi statistikani bloklamasin
    if (!isset($ss[$sid]) && isset($u['sidcut']) && (float)$sid <= (float)$u['sidcut'] && abs((float)$sid - $nowms) < 2 * 86400000) fail('old', 'old');
    if (rl_count('st' . strtolower($u['login']), 60) >= 10) fail('limit', 'limit');
    rl_add('st' . strtolower($u['login']), 60);
    $old = isset($ss[$sid]) ? $ss[$sid] : array('k' => 0, 'd' => 0, 't' => 0, 'w' => array());
    $s0 = isset($old['s0']) ? (int)$old['s0'] : time() - $dur;   // birinchi xabar (o'yin o'rtasida kirilgan bo'lsa ham) - o'zi aytgan vaqt, 6 soatgacha
    $dur = min($dur, time() - $s0 + 120);
    $cap = (int)ceil($dur / 60 * 6) + 5;
    $k = max(0, min($cap, (int)p('k'))); $d = max(0, min($cap, (int)p('d')));
    $k = max($k, (int)$old['k']); $d = max($d, (int)$old['d']); $dur = max($dur, (int)$old['t']);   // kamayib, keyin qayta qo'shilmasin
    $dk = max(0, $k - $old['k']); $dd = max(0, $d - $old['d']); $dt = max(0, $dur - $old['t']);
    $st = isset($u['st']) && is_array($u['st']) ? $u['st'] : array('k' => 0, 'd' => 0, 'g' => 0, 't' => 0, 'best' => 0, 'wpn' => array(), 'srv' => array());
    if (!isset($ss[$sid])) $st['g'] = (int)@$st['g'] + 1;
    $st['k'] = (int)@$st['k'] + $dk; $st['d'] = (int)@$st['d'] + $dd; $st['t'] = (int)@$st['t'] + $dt;
    if ($k > (int)@$st['best']) $st['best'] = $k;
    $w = json_decode(p('w'), true); $nw = array();
    if (is_array($w)) foreach ($w as $wn => $wc) {
        $wn = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$wn));
        if ($wn === '' || strlen($wn) > 20) continue;
        $nw[$wn] = min($k, max(0, (int)$wc));
        $add = $nw[$wn] - (isset($old['w'][$wn]) ? (int)$old['w'][$wn] : 0);
        if ($add > 0) { if (!isset($st['wpn'][$wn])) $st['wpn'][$wn] = 0; $st['wpn'][$wn] += $add; }
    }
    if (count($st['wpn']) > 40) { arsort($st['wpn']); $st['wpn'] = array_slice($st['wpn'], 0, 40, true); }
    $sv = isset($st['srv'][$ip]) ? $st['srv'][$ip] : array('k' => 0, 'd' => 0, 't' => 0, 'n' => '');
    $sv['k'] += $dk; $sv['d'] += $dd; $sv['t'] += $dt; if (p('name') !== '') $sv['n'] = clean_str(p('name'), 60);
    $st['srv'][$ip] = $sv;
    if (count($st['srv']) > 30) { uasort($st['srv'], function ($a, $b) { return $b['t'] - $a['t']; }); $st['srv'] = array_slice($st['srv'], 0, 30, true); }
    $u['st'] = $st;
    $ws = isset($u['wkst']) && is_array($u['wkst']) ? $u['wkst'] : array();   // haftalar bo'yicha (statistika grafigi uchun, 12 hafta)
    $wid = week_id(); if (!isset($ws[$wid])) $ws[$wid] = array('k' => 0, 'd' => 0, 't' => 0, 'g' => 0);
    $ws[$wid]['k'] += $dk; $ws[$wid]['d'] += $dd; $ws[$wid]['t'] += $dt; if (!isset($ss[$sid])) $ws[$wid]['g']++;
    ksort($ws); if (count($ws) > 12) $ws = array_slice($ws, -12, 12, true);
    $u['wkst'] = $ws;
    $rk0 = rank_of((int)@$u['rp']); $rkup = '';
    $u['rp'] = max(0, (float)@$u['rp'] + 2 * $dk - 1.5 * $dd);                 // reyting
    $rk1 = rank_of((int)$u['rp']); $rord = array('bronze', 'silver', 'gold', 'plat', 'diamond', 'legend');
    if (array_search($rk1, $rord) > array_search($rk0, $rord) && empty($u['rkmax'][$rk1])) {   // yangi daraja (birinchi marta) - Telegram'da tabrik
        if (!isset($u['rkmax']) || !is_array($u['rkmax'])) $u['rkmax'] = array(); $u['rkmax'][$rk1] = time(); $rkup = $rk1;
        $rnm = array('silver' => 'Silver', 'gold' => 'Gold', 'plat' => 'Platinum', 'diamond' => 'Diamond', 'legend' => 'Legend');
        if (!empty($u['tgid'])) $rkmsg = array($u['tgid'], "\xF0\x9F\x8F\x86 Tabriklaymiz, " . $u['name'] . "! Siz " . $rnm[$rk1] . " darajasiga chiqdingiz (" . (int)$u['rp'] . " RP).\nNikingiz oldida [" . $rnm[$rk1] . "] tegi - X CLIENT \xE2\x86\x92 Profil.");
    }
    @date_default_timezone_set('Asia/Tashkent');
    $dsa = isset($u['dst']) && is_array($u['dst']) ? $u['dst'] : array(); $td = date('Y-m-d');   // kunlik xulosa ("Kechagi o'yiningiz")
    if (!isset($dsa[$td])) $dsa[$td] = array('k' => 0, 'd' => 0, 't' => 0, 'g' => 0, 'srv' => array());
    $dsa[$td]['k'] += $dk; $dsa[$td]['d'] += $dd; $dsa[$td]['t'] += $dt; if (!isset($ss[$sid])) $dsa[$td]['g']++;
    $sn = p('name') !== '' ? clean_str(p('name'), 60) : $ip; $dsa[$td]['srv'][$sn] = (isset($dsa[$td]['srv'][$sn]) ? $dsa[$td]['srv'][$sn] : 0) + $dt;
    if (!isset($dsa[$td]['ips']) || count($dsa[$td]['ips']) < 30) $dsa[$td]['ips'][$ip] = 1;   // "serverlar" vazifasi - manzil bo'yicha (nomlari bir xil bo'lishi mumkin)
    $mp = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', p('map')));   // "xaritalar" vazifasi uchun
    if ($mp !== '' && strlen($mp) <= 40 && (!isset($dsa[$td]['maps']) || count($dsa[$td]['maps']) < 30)) $dsa[$td]['maps'][$mp] = 1;
    if ($k > (isset($dsa[$td]['best']) ? $dsa[$td]['best'] : 0)) $dsa[$td]['best'] = $k;
    ksort($dsa); if (count($dsa) > 3) $dsa = array_slice($dsa, -3, 3, true); $u['dst'] = $dsa;
    if (!empty($u['duel']) && $dk > 0) {                                       // duel davom etyapti - kill hisobga
        $dl = rd('duels/' . $u['duel'], null);
        if ($dl && $dl['st'] === 'on' && time() <= $dl['end'] + 60) { $side = strtolower($dl['a']) === strtolower($u['login']) ? 'ka' : 'kb'; $dl[$side] += $dk; wr('duels/' . $u['duel'], $dl); }
    }
    $wk = week_id(); if (!isset($u['wkkid']) || $u['wkkid'] !== $wk) { if (isset($u['wkkid'])) { $u['wkkpid'] = $u['wkkid']; $u['wkkp'] = (int)$u['wkk']; } $u['wkkid'] = $wk; $u['wkk'] = 0; } $u['wkk'] += $dk;
    if ($dk > 0) {                                        // har kill uchun XP (vaqt XP siga qo'shimcha)
        $u['xp'] = (int)$u['xp'] + $dk * XP_PER_KILL;
        if (!isset($u['wk']) || $u['wk'] !== $wk) { $u['wk'] = $wk; $u['wkxp'] = 0; }
        $u['wkxp'] = (int)$u['wkxp'] + $dk * XP_PER_KILL;
    }
    $newach = ach_check($u);
    $ss[$sid] = array('k' => $k, 'd' => $d, 't' => $dur, 'w' => $nw, 's0' => $s0);
    if (count($ss) > 8) { ksort($ss); foreach (array_slice(array_keys($ss), 0, count($ss) - 8) as $ev) $u['sidcut'] = max((float)@$u['sidcut'], min((float)$ev, $nowms)); $ss = array_slice($ss, -8, 8, true); }
    $u['ss'] = $ss;
    save_user($u);
    $pu = pub($u, true);
    if (!empty($rkmsg)) { unlock(); tg_send($rkmsg[0], $rkmsg[1]); }
    out(array('ok' => true, 'st' => $pu['st'], 'ach' => $pu['ach'], 'newach' => $newach, 'rankup' => $rkup, 'xp' => (int)$u['xp'], 'level' => level($u['xp']), 'lvlxp' => (int)$u['xp'] % XP_PER_LEVEL));

case 'stat_bf':                                          // eski o'yinlar (menyu tarixidan) - akkauntga bir marta
    lock();
    $u = auth();
    if (empty($u['bf'])) {
        $st = isset($u['st']) && is_array($u['st']) ? $u['st'] : array('k' => 0, 'd' => 0, 'g' => 0, 't' => 0, 'best' => 0, 'wpn' => array(), 'srv' => array());
        $ss = isset($u['ss']) ? $u['ss'] : array();
        $g = json_decode(p('g'), true); $n = 0;
        if (is_array($g)) foreach (array_slice($g, 0, 100) as $x) {
            if (!is_array($x) || empty($x['ip']) || !preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', $x['ip'])) continue;
            $sid = preg_replace('/[^0-9]/', '', (string)@$x['t']); if ($sid === '' || isset($ss[$sid])) continue;
            $dur = max(0, min(6 * 3600, (int)@$x['dur'])); $cap = (int)ceil($dur / 60 * 6) + 5;
            $k = max(0, min($cap, (int)@$x['k'])); $d = max(0, min($cap, (int)@$x['d']));
            $st['k'] += $k; $st['d'] += $d; $st['t'] += $dur; $st['g']++; $n++;
            if ($k > (int)@$st['best']) $st['best'] = $k;
            $sv = isset($st['srv'][$x['ip']]) ? $st['srv'][$x['ip']] : array('k' => 0, 'd' => 0, 't' => 0, 'n' => '');
            $sv['k'] += $k; $sv['d'] += $d; $sv['t'] += $dur; if (!empty($x['n'])) $sv['n'] = clean_str($x['n'], 60);
            $st['srv'][$x['ip']] = $sv;
        }
        if (count($st['srv']) > 30) { uasort($st['srv'], function ($a, $b) { return $b['t'] - $a['t']; }); $st['srv'] = array_slice($st['srv'], 0, 30, true); }
        $u['st'] = $st; $u['bf'] = time();
        $newach = ach_check($u);
        save_user($u);
    } else $newach = array();
    $pu = pub($u, true);
    out(array('ok' => true, 'st' => $pu['st'], 'ach' => $pu['ach'], 'newach' => $newach));

case 'topk':                                             // haftaning eng ko'p kill qilgan o'yinchilari
    $ch = champ_update();
    $cache = rd('topkcache', null);
    if ($cache && time() - $cache['t'] < 120) out(array('ok' => true, 'top' => $cache['top'], 'champ' => $ch));
    $top = array(); $wk = week_id();
    foreach (glob(XC_DIR . '/users/*.php') as $f) {
        $x = rd('users/' . basename($f, '.php'), null);
        if (!$x || !isset($x['wkkid']) || $x['wkkid'] !== $wk || empty($x['wkk'])) continue;
        $sx = isset($x['st']) ? $x['st'] : array();
        $top[] = array('name' => $x['name'], 'login' => $x['login'], 'k' => (int)$x['wkk'], 'kd' => !empty($sx['d']) ? round($sx['k'] / $sx['d'], 2) : (float)@$sx['k'], 'vip' => !empty($x['vip']));
    }
    usort($top, function ($a, $b) { return $b['k'] - $a['k']; });
    $top = array_slice($top, 0, 10);
    wr('topkcache', array('t' => time(), 'top' => $top));
    out(array('ok' => true, 'top' => $top, 'champ' => $ch));

case 'top':                                              // haftaning eng faol o'yinchilari (o'yin vaqti bo'yicha)
    $cache = rd('topcache', null);
    if ($cache && time() - $cache['t'] < 120) out(array('ok' => true, 'top' => $cache['top'], 'online' => $cache['online'], 'users' => $cache['users']));
    $top = array(); $online = 0; $users = 0; $wk = week_id();
    foreach (glob(XC_DIR . '/users/*.php') as $f) {
        $x = rd('users/' . basename($f, '.php'), null);
        if (!$x) continue;
        $users++;
        if (is_online($x)) $online++;
        $w = (isset($x['wk']) && $x['wk'] === $wk) ? (int)$x['wkxp'] : 0;
        if ($w > 0) $top[] = array('name' => $x['name'], 'login' => $x['login'], 'week' => $w, 'level' => level($x['xp']), 'vip' => !empty($x['vip']),
            'avc' => isset($x['avc']) ? $x['avc'] : '', 'av' => !empty($x['avt']) ? 'xc_api.php?a=av&l=' . strtolower($x['login']) . '&t=' . $x['avt'] : '');
    }
    usort($top, function ($a, $b) { return $b['week'] - $a['week']; });
    $top = array_slice($top, 0, 10);
    wr('topcache', array('t' => time(), 'top' => $top, 'online' => $online, 'users' => $users));
    out(array('ok' => true, 'top' => $top, 'online' => $online, 'users' => $users));

/* o'yin xulosasini ulashish: raqamlar saytdagi o'yin yozuvidan (stat), kartani gcard.php chizadi, Telegram kanalga rasm bo'lib tushadi */
case 'gsshare':
    lock();
    $u = auth();
    $sid = preg_replace('/[^0-9]/', '', p('sid'));
    $g = isset($u['ss'][$sid]) ? $u['ss'][$sid] : null;
    if (!$g) fail('nogame', 'Bu o\'yin hali saytga yetib kelmagan - birozdan keyin urinib ko\'ring');
    if (rl_count('gss' . strtolower($u['login']), 86400) >= 10) fail('limit', 'Bugun 10 marta ulashildi - ertaga yana');
    rl_add('gss' . strtolower($u['login']), 86400);
    $k = (int)$g['k'];
    $w = isset($g['w']) && is_array($g['w']) ? $g['w'] : array(); arsort($w); $fav = $w ? (string)key($w) : '';
    $ip = p('ip'); $sv = isset($u['st']['srv'][$ip]) ? $u['st']['srv'][$ip]['n'] : '';
    $id = substr(sha1(strtolower($u['login']) . ':' . $sid), 0, 12);
    $rec = array('login' => $u['login'], 'name' => $u['name'], 'k' => $k, 'd' => (int)$g['d'], 't' => (int)$g['t'],
        'h' => max(0, min($k, (int)p('h'))), 'bs' => max(0, min($k, (int)p('bs'))), 'a' => max(0, min(200, (int)p('as'))),
        'fav' => preg_replace('/[^a-z0-9_\-]/', '', $fav), 'srv' => clean_str($sv, 64), 'map' => preg_replace('/[^A-Za-z0-9_\-.]/', '', substr(p('map'), 0, 32)), 'ts' => time());
    @mkdir(XC_DIR . '/gs', 0755, true);
    wr('gs/' . $id, $rec); @unlink(XC_DIR . '/gcards/' . $id . '.png');
    cap_dir(XC_DIR . '/gs', 3000);
    unlock();
    $img = 'https://mmb.boost-top.com/gcard.php?g=' . $id;
    $cf = xc_cfg();
    if (!empty($cf['tg_token']) && !empty($cf['tg_clips'])) {
        $kd = $rec['d'] ? round($k / $rec['d'], 2) : $k;
        $cap = "\xF0\x9F\x8E\xAE " . $rec['name'] . ": " . $k . " kill \xC2\xB7 K/D " . $kd . ($rec['srv'] !== '' ? " \xC2\xB7 " . $rec['srv'] : '') . "\n\xF0\x9F\x93\xA5 cssborka.uz/xclient\n#xclient";   // kanaldan boshqalarga yuborilganda ham sayt ko'rinsin
        $ctx = stream_context_create(array('http' => array('method' => 'POST', 'timeout' => 20, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(array('chat_id' => $cf['tg_clips'], 'photo' => $img . '&v=' . time(), 'caption' => $cap)))));
        $r = json_decode((string)@file_get_contents('https://api.telegram.org/bot' . $cf['tg_token'] . '/sendPhoto', false, $ctx), true);
        if (empty($r['ok'])) tg_send($cf['tg_clips'], $cap . "\n" . $img);
    }
    out(array('ok' => true, 'url' => 'https://mmb.boost-top.com/g.php?g=' . $id, 'img' => $img));   // havola - sahifa (karta + cssborka.uz yuklab olish tugmasi)

case 'sdl':                                              // xclient.uz: kirish va yuklab olish tugmalari hisobi (kunlik, IP bo'yicha cheklangan)
    header('Access-Control-Allow-Origin: *');
    $k = p('k'); if (!in_array($k, array('visit', 'pc', 'apk', 'ig', 'tg'), true)) out(array('ok' => false));
    $rk = 'sdl' . $k . client_ip();
    if (rl_count($rk, 3600) >= 3) out(array('ok' => true));
    rl_add($rk, 3600);
    lock(); $sd = rd('sitedl', array()); $day = date('Y-m-d');
    if (!isset($sd[$day])) $sd[$day] = array();
    $sd[$day][$k] = (isset($sd[$day][$k]) ? (int)$sd[$day][$k] : 0) + 1;
    if ($k === 'pc' || $k === 'apk') {                    // umumiy hisob (120 kunlik jadvaldan farqli - o'chmaydi)
        $tot = rd('sitedltot', null);
        if (!$tot) { $tot = array('pc' => 0, 'apk' => 0); foreach ($sd as $dd) { $tot['pc'] += (int)@$dd['pc']; $tot['apk'] += (int)@$dd['apk']; } }
        else $tot[$k] = (int)@$tot[$k] + 1;
        wr('sitedltot', $tot);
    }
    krsort($sd); wr('sitedl', array_slice($sd, 0, 120, true)); unlock();
    out(array('ok' => true));

case 'tgbot':                                            // xclient.uz: "Telegram botga ulanish" tugmasi uchun bot nomi (ochiq ma'lumot)
    header('Access-Control-Allow-Origin: *');
    $c = xc_cfg(); out(array('ok' => true, 'bot' => !empty($c['tg_bot']) ? tg_botname() : ''));

case 'sstat':                                            // xclient.uz: ochiq hisoblagich - saytdan yuklab olishlar va akkauntlar soni (10 daqiqa kesh)
    header('Access-Control-Allow-Origin: *');
    $c = rd('sstatcache', null);
    if ($c && time() - $c['t'] < 600) out(array('ok' => true, 'dl' => $c['dl'], 'acc' => $c['acc']));
    $tot = rd('sitedltot', null);
    if (!$tot) { $tot = array('pc' => 0, 'apk' => 0); foreach (rd('sitedl', array()) as $dd) { $tot['pc'] += (int)@$dd['pc']; $tot['apk'] += (int)@$dd['apk']; } }
    $dl = (int)$tot['pc'] + (int)$tot['apk']; $acc = count((array)glob(XC_DIR . '/users/*.php'));
    wr('sstatcache', array('t' => time(), 'dl' => $dl, 'acc' => $acc));
    out(array('ok' => true, 'dl' => $dl, 'acc' => $acc));

case 'wtop':                                             // xclient.uz "hafta qahramonlari": TOP-3 kill (faqat ism, kill, K/D, daraja - login berilmaydi)
    header('Access-Control-Allow-Origin: *');
    $c = rd('wtopcache', null);
    if ($c && time() - $c['t'] < 300) out(array('ok' => true, 'top' => $c['top'], 'wk' => $c['wk']));
    $top = array(); $wk = week_id();
    foreach (glob(XC_DIR . '/users/*.php') as $f) {
        $x = rd('users/' . basename($f, '.php'), null);
        if (!$x || !isset($x['wkkid']) || $x['wkkid'] !== $wk || empty($x['wkk'])) continue;
        $sx = isset($x['st']) ? $x['st'] : array();
        $top[] = array('name' => (string)$x['name'], 'k' => (int)$x['wkk'], 'kd' => !empty($sx['d']) ? round($sx['k'] / $sx['d'], 2) : (float)@$sx['k'], 'lv' => level(isset($x['xp']) ? $x['xp'] : 0), 'vip' => !empty($x['vip']));
    }
    usort($top, function ($a, $b) { return $b['k'] - $a['k']; });
    $top = array_slice($top, 0, 3);
    wr('wtopcache', array('t' => time(), 'top' => $top, 'wk' => $wk));
    out(array('ok' => true, 'top' => $top, 'wk' => $wk));

case 'clips':                                            // ulashilgan kliplar (clips.php va yuklab olish sahifasidagi lenta)
    header('Access-Control-Allow-Origin: *');            // ochiq ma'lumot: cssborka.uz dagi yuklab olish sahifasi ham o'qiydi
    $l = rd('clips', array()); $out = array();
    foreach (array_slice($l, 0, 60) as $c) $out[] = array('id' => $c['id'], 'name' => $c['name'], 't' => $c['t'], 'sec' => $c['sec'], 'srv' => $c['srv']);
    out(array('ok' => true, 'clips' => $out));

case 'news':                                             // turnirlar / e'lonlar: xc_news.json (qo'lda tahrirlanadi)
    $f = __DIR__ . '/xc_news.json';
    $j = is_file($f) ? json_decode(file_get_contents($f), true) : null;
    $ann = array();                                      // admin paneldagi e'lonlar
    foreach ((array)rd('announce', array()) as $x) if (empty($x['until']) || $x['until'] > time()) $ann[] = array('id' => $x['id'], 'text' => $x['text'], 'type' => $x['type'], 'link' => isset($x['link']) ? $x['link'] : '', 'ip' => isset($x['ip']) ? $x['ip'] : '');
    out(array('ok' => true, 'news' => is_array($j) ? $j : array(), 'ann' => $ann));

case 'report':                                           // "Xatolik haqida xabar": konsol loglari
    if (rl_count('rep' . client_ip(), 3600) >= 5) fail('limit', 'Bir soatda 5 tadan ko\'p xabar yuborib bo\'lmaydi');
    rl_add('rep' . client_ip(), 3600);
    $log = p('log');
    if (strlen($log) > 200000) $log = substr($log, -200000);
    @mkdir(XC_DIR . '/reports', 0755, true);
    cap_dir(XC_DIR . '/reports', 500);
    $who = preg_replace('/[^\w\-]/', '', p('who', 'anon'));
    wr('reports/' . date('Ymd-His') . '-' . $who . '-' . mt_rand(100, 999), array('t' => time(), 'who' => $who, 'ver' => p('ver'), 'log' => $log, 'ua' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''));
    tg_notify('report', "X CLIENT: xatolik haqida xabar keldi (" . $who . ", v" . clean_str(p('ver'), 20) . ")");
    out(array('ok' => true));

/* ---- XClient.exe <-> menyu: bir kompyuter (bir IP) bo'yicha bog'lanadi ----
 * XClient.exe ishga tushganda 'hello' yuboradi (kompyuter id, versiya, kesh hajmi).
 * Menyu 'opts' / 'opts_set' ni id'siz chaqiradi - server shu IP dan oxirgi kelgan XClient.exe id'sini oladi. */
/* ---------- Voronka (admin > Voronka): launcher birinchi ochilish bosqichlarini bir martadan yuboradi ---------- */
case 'fn':
    $d = (string)p('d'); $st = (string)p('s');
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !in_array($st, array('inst', 'game', 'p10', 'upd', 'dl', 'dlh'), true)) out(array('ok' => true));
    if (rl_count('fn' . client_ip(), 3600) >= 30) out(array('ok' => true));
    rl_add('fn' . client_ip(), 3600);
    lock(); $o = rd('dev/' . $d, null);
    if (is_array($o)) { if (!isset($o['fn']) || !is_array($o['fn'])) $o['fn'] = array(); if (empty($o['fn'][$st])) { $o['fn'][$st] = time(); wr('dev/' . $d, $o); } }
    out(array('ok' => true));
case 'hello':
case 'opts':
case 'opts_set':
case 'opts_done':
    @mkdir(XC_DIR . '/dev', 0755, true);
    @mkdir(XC_DIR . '/ip', 0755, true);
    $ipk = 'ip/' . substr(sha1((isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . 'xc'), 0, 24);
    $d = strtolower(p('d'));
    if ($a === 'hello') {
        if (!preg_match('/^[a-z0-9]{8,40}$/', $d)) fail('dev', 'device');
        geo_cc(client_ip());                               // qulfdan oldin - keyin keshdan olinadi
        menu_watch();                                      // qulfdan oldin, 5 daqiqada bir: menyu sayti ochilyaptimi (ochilmasa - Telegram)
        lock();
        $o = rd('dev/' . $d, array());
        $isNew = empty($o['first']) && empty($o['seen']);  // birinchi marta ko'rinayotgan kompyuter = yangi o'rnatish
        if ($isNew) { if (rl_count('nd' . client_ip(), 86400) >= 30) fail('limit', 'limit'); rl_add('nd' . client_ip(), 86400); }
        unset($o['kc']);                                   // yangi ishga tushish: menyu kalitni yana bir marta olishi mumkin
        if (empty($o['k'])) $o['k'] = bin2hex(function_exists('random_bytes') ? random_bytes(16) : openssl_random_pseudo_bytes(16));
        if (empty($o['first'])) $o['first'] = time();
        day_mark('d', $d, $isNew);                         // kunlik statistika: XClient.exe ishga tushirganlar
        $o['ver'] = substr(preg_replace('/[^\w.\-]/', '', p('v')), 0, 20);
        $o['cachemb'] = (int)p('cache');
        $o['seen'] = time();
        if (p('ram') !== '') $o['hw'] = array('ram' => (int)p('ram'), 'cpu' => (int)p('cpu'), 'gpu' => substr(preg_replace('/[^\w .()\-\/]/', '', p('gpu')), 0, 80));
        /* launcher monitor o'lchamini yuboradi - 'scr' ga. 'res' = o'yinchi menyuda tanlagan o'yin o'lchami (bosib ketilmasin).
         * Eski versiya 'res' ga monitor o'lchamini yozib qo'ygan: tanlov ko'rinmasdi - bir marta tozalaymiz. */
        if (p('res') !== '' && preg_match('/^\d{3,5}x\d{3,5}$/', p('res'))) {
            if (!isset($o['scr']) && isset($o['res']) && $o['res'] === p('res')) unset($o['res']);
            $o['scr'] = p('res');
        }
        if (preg_match('/^(\d{3,5})x(\d{3,5})$/', (string)p('m43'), $mm) && (int)$mm[1] >= 640) $o['m43'] = $mm[0];   // 1.0.190+: eng katta 4:3 rejim
        if (p('os') !== '') $o['os'] = clean_str(p('os'), 80);
        if (p('safe') !== '') $o['safe'] = p('safe') === '1' ? 1 : 0;   // launcher xavfsiz rejimda (3 marta ketma-ket yiqilgan) - menyu ham yengil
        if (p('dvr') !== '') { $o['dvr'] = p('dvr') === '1' ? 1 : 0; if (!$o['dvr']) unset($o['dvroff']); }   // Windows Game Bar fon yozuvi (FPS ni tushiradi)
        if (preg_match('/^([0-9a-f]{8})~(\d{1,4})$/', p('cr'), $cm)) {   // launcher: o'yin yiqildi (Windows xato kodi ~ chetga olingan fayllar)
            $o['cr'] = array('t' => time(), 'c' => $cm[1], 'n' => (int)$cm[2]); $o['crn'] = (isset($o['crn']) ? $o['crn'] : 0) + 1;
        }
        if (isset($_GET['dm']) || isset($_POST['dm'])) {     // launcher: cstrike\*.dem fayllari (eng yangisi birinchi) - menyudagi demolar ro'yxati. 1.0.181+: nom~vaqt~KB
            $dmf = array(); $dmx = array();
            foreach (explode(',', (string)p('dm')) as $x) {
                $pp = explode('~', $x);
                if (preg_match('/^h([0-9a-f]{2,240})$/', $pp[0], $hm) && strlen($hm[1]) % 2 === 0) $pp[0] = (string)@hex2bin($hm[1]);   // 1.0.182+: nom hex (probel, vergul, kirill)
                if (!dem_ok($pp[0]) || count($dmf) >= 40) continue;
                $dmf[] = $pp[0];
                $dmx[] = array('n' => $pp[0], 't' => isset($pp[1]) ? (int)$pp[1] : 0, 'kb' => isset($pp[2]) ? (int)$pp[2] : 0, 's' => isset($pp[3]) ? max(0, min(86400, (int)$pp[3])) : 0);   // 1.0.188+: uzunligi (soniya)
            }
            $o['dmf'] = $dmf; $o['dmx'] = $dmx;
        }
        vl_apply($o);                                      // launcher: MP4 papkasidagi haqiqiy videolar va papka yo'li
        if (isset($_GET['sl']) || isset($_POST['sl'])) {     // launcher: Rasmlar\X CLIENT dagi F11 skrinshotlar (eng yangisi birinchi)
            $v = array();
            foreach (explode(',', (string)p('sl')) as $x) {
                $pp = explode('~', $x); $n = shot_name($pp[0]);
                if ($n === '' || count($v) >= 48) continue;
                $v[] = array('n' => $n, 'kb' => isset($pp[1]) ? max(0, min(200000, (int)$pp[1])) : 0);
            }
            $o['f11'] = $v;
        }
        f11_fix($o);
        if (preg_match('/^(ru|uz|en)$/', p('lang'))) $o['ilang'] = p('lang');      // o'rnatuvchida tanlangan til
        if (p('ch') !== '') $o['ch'] = preg_replace('/[^a-z]/', '', p('ch'));
        if (p('pt') !== '') $o['pt'] = clean_str(p('pt'), 60);
        $ip = client_ip();
        if (empty($o['ip']) || $o['ip'] !== $ip || !isset($o['cc'])) { $o['ip'] = $ip; $o['cc'] = geo_cc($ip); }
        $o['runs'] = (isset($o['runs']) ? $o['runs'] : 0) + 1;
        wr('dev/' . $d, $o);
        if ($isNew) tg_notify('install', "Yangi X CLIENT o'rnatish\n" . strtoupper(isset($o['cc']) ? $o['cc'] : '') . ' ' . $ip . "\n" . (isset($o['os']) ? $o['os'] : '') . (isset($o['scr']) ? ' · ' . $o['scr'] : ''));
        wr($ipk, array('d' => $d, 't' => time()));
        $ho = with_forced_packs($o, $d); unset($ho['k'], $ho['kc'], $ho['st'], $ho['fav'], $ho['ip']);   // launcherga saqlangan holat (token) kerak emas
        $ho['rsk'] = rsk_of($o);
        $cf = xc_cfg(); $ho['pf'] = !empty($cf['feat']['prefetch']) ? 1 : 0;   // admin > Funksiyalar: server fayllarini oldindan yuklash (sukut: o'chiq)
        out(array('ok' => true, 'o' => $ho));
    }
    $claim = false;
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d)) {           // menyu hali kalitsiz: shu IP dan 10 daqiqa ichida launcher ochilgan bo'lsa - bir marta beramiz
        $d = ip_dev(600);
        if ($d === '') out(array('ok' => true, 'o' => null));
        $claim = true;
    }
    lock();
    $o = rd('dev/' . $d, array());
    if (!$o) out(array('ok' => true, 'o' => null));
    if ($claim) {
        if (!empty($o['kc'])) $claim = false;   // kalit allaqachon olingan: kalitni qayta bermaymiz, lekin sozlamalar ochiladi (dev_ok - shu IP dan 10 daqiqa ichida launcher)
        else { $o['kc'] = 1; wr('dev/' . $d, $o); }
    } elseif (!dev_ok($d, $o) && !($a === 'opts_done' && ip_dev(600) === $d)) fail('nolaunch', 'XCLauncher.exe topilmadi');   // opts_done - launcherning o'zi (kalitsiz, IP bo'yicha); u faqat belgilarni o'chiradi
    if ($a === 'opts_set') {
        $in = json_decode(p('o'), true);
        if (!is_array($in)) fail('bad', 'bad');
        foreach (array('beta', 'auto', 'start', 'clean', 'verify', 'prio', 'shots', 'stretch', 'stx', 'resx', 'resl', 'ontop', 'flash') as $k) if (isset($in[$k])) $o[$k] = $in[$k] ? 1 : 0;   // stretch: yon polosalarsiz (-stretchaspect); ontop/flash: serverga ulanganda oyna tepaga / ikonka miltillaydi
        if (isset($in['win'])) $o['win'] = in_array((int)$in['win'], array(0, 1, 2), true) ? (int)$in['win'] : 0;   // 0 to'liq ekran, 1 oyna, 2 oynali to'liq ekran (chegarasiz)
        if (isset($in['packs'])) $o['packs'] = preg_match('/^[a-z0-9_,\-]{0,200}$/', $in['packs']) ? $in['packs'] : '';
        foreach (array('tune', 'macc', 'bgp', 'winx') as $k) if (isset($in[$k])) $o[$k] = $in[$k] ? 1 : 0;   // winx: ko'rinish rejimini o'yinchi o'zi tanlagan (bo'lmasa Win10+ da chegarasiz)   // o'yin paytida Windows'ni moslash (quvvat, sichqoncha, fon dasturlari)
        if (!empty($in['dvroff'])) $o['dvroff'] = 1;                                   // Game Bar fon yozuvini o'chirish - launcher keyingi ochilishda bajaradi
        foreach (array('mic', 'rb') as $k) if (isset($in[$k])) $o[$k] = $in[$k] ? 1 : 0;   // videoda mikrofon, "oxirgi 30 soniya"
        if (!empty($in['rbx'])) $o['rbx'] = 1;                                        // "oxirgi 30 soniya" ni o'yinchi o'zi tanladi (bo'lmasa - avto: oddiy kompyuterda o'chiq)
        if (isset($in['rsk'])) $o['rsk'] = max(0, min(6, (int)$in['rsk']));
        if (!empty($in['rskx'])) $o['rskx'] = 1;                                       // radar fonini o'yinchi o'zi tanladi          // klassik radar foni: 0 asl, 1 qora, 2 halqalar, 3 taktik to'r (standart), 4 neon, 5 minimal, 6 kontrast
        if (isset($in['vq'])) $o['vq'] = in_array($in['vq'], array('hi', 'mid', 'low'), true) ? $in['vq'] : 'mid';   // F10 video sifati
        if (!empty($in['vqx'])) $o['vqx'] = 1;
        if (isset($in['vf'])) $o['vf'] = in_array($in['vf'], array('src', '43', '169', '916', '11'), true) ? $in['vf'] : 'src';   // F10 video formati                                         // sifatni o'yinchi o'zi tanladi (bo'lmasa - kuchsiz kompyuterda avto 720p)
        if (isset($in['hud'])) $o['hud'] = in_array((int)$in['hud'], array(100, 150, 200)) ? (int)$in['hud'] : 100;   // HUD kattaligi, %
        if (isset($in['res'])) $o['res'] = preg_match('/^\d{3,4}x\d{3,4}$/', $in['res']) ? $in['res'] : '';
        wr('dev/' . $d, $o);
    } elseif ($a === 'opts_done') {
        $o['clean'] = 0; $o['verify'] = 0;
        if (p('cache') !== '') $o['cachemb'] = (int)p('cache');
        wr('dev/' . $d, $o);
    }
    f11_fix($o);
    $key = isset($o['k']) ? $o['k'] : '';
    unset($o['k'], $o['kc'], $o['ip'], $o['st'], $o['fav'], $o['vc']);   // saqlangan holat (token) faqat dstate orqali, kalit bilan
    $o['rsk'] = rsk_of($o);
    $gs = rd('gh_stable', null); if ($gs && !empty($gs['version'])) $o['lver'] = $gs['version'];   // oxirgi launcher (xclient/api.php keshi) - menyu eski launcherga "yangilang" kartasini ko'rsatadi
    $o['age'] = isset($o['seen']) ? max(0, time() - (int)$o['seen']) : -1;   // launcher oxirgi marta necha soniya oldin ochilgan (menyu: launchersiz kirishni aniqlaydi)
    out(array('ok' => true, 'o' => $o, 'd' => $d, 'k' => $claim ? $key : null));

/* ---------- sevimli serverlar kompyuter bo'yicha zaxirada (menyu keshi tozalansa yoki manzil o'zgarsa yo'qolmasin) ---------- */
case 'favs':
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) fail('nolaunch', 'XCLauncher.exe topilmadi');
    lock();
    $o = rd('dev/' . $d, array());
    if (!dev_ok($d, $o)) fail('nolaunch', 'XCLauncher.exe topilmadi');
    if (p('set') !== '') {
        $in = json_decode(p('set'), true);
        if (!is_array($in)) fail('bad', 'bad');
        $fav = array();
        foreach ($in as $ip) if (is_string($ip) && preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', $ip) && !in_array($ip, $fav)) $fav[] = $ip;
        $o['fav'] = array_slice($fav, 0, 100);
        wr('dev/' . $d, $o);
    }
    out(array('ok' => true, 'fav' => isset($o['fav']) ? $o['fav'] : array()));

/* menyu: F10 videosi bilan amal - launcher o'yin paytida bajaradi (ochish / o'chirish / papka) */
case 'vcmd':
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) fail('nolaunch', 'XCLauncher.exe topilmadi');
    lock();
    $o = rd('dev/' . $d, array());
    if (!dev_ok($d, $o)) fail('nolaunch', 'XCLauncher.exe topilmadi');
    $c = p('c'); $n = in_array($c, array('sopen', 'sdel'), true) ? shot_name(p('n')) : vid_name(p('n'));
    if ($c === 'nsrv') $n = preg_match('/^[a-z0-9.\-]{1,64}:\d{1,5}$/i', p('n')) ? strtolower(p('n')) : '';   // o'yinchi ulangan server (launcher lagni o'lchaydi); '' - chiqdi
    if ($c === 'dplay') {                                // oddiy demo: launcher o'yinni yopib, demoni hl.exe da ochadi - faqat launcher yuborgan ro'yxatdagi nom
        $dn = (string)p('n');                            // ro'yxatda bo'lmasa ham (shu o'yinda yozilgan) - launcher faylni o'zi tekshiradi
        if (!dem_ok($dn)) fail('bad', 'Demo nomi noto\'g\'ri');
        $n = bin2hex($dn);
    }
    if ($c === 'dfix') { $dn = (string)p('n'); $n = ($dn !== '' && dem_ok($dn)) ? bin2hex($dn) : ''; }   // demoda yo'q modellar o'rniga vaqtinchalik nusxa (nom bo'lmasa - oxirgi demolar)
    /* saytni o'yinchining brauzerida ochish (launcher faqat o'zida yozilgan manzillarni ochadi): usite - cssborka.uz, uapk - telefon ilovasi,
     * utg - Telegram bot (kod + bot nomi) */
    $ux = '';
    if ($c === 'utg') { unlock(); $bn = tg_botname(); lock(); $o = rd('dev/' . $d, array());   // bot nomi (tg_bot - faqat yoqilgan belgisi)
        if (!preg_match('/^\d{6}$/', p('n')) || strlen($bn) < 5) fail('bad', 'bad'); $n = p('n'); $ux = ' ' . substr($bn, 0, 32); }   // sopen/sdel/sfold - F11 skrinshotlar
    if (!in_array($c, array('open', 'del', 'folder', 'trim', 'clip', 'opt', 'edit', 'share', 'conn', 'lan', 'fw', 'sopen', 'sdel', 'sfold', 'usite', 'uapk', 'utg', 'dplay', 'relaunch', 'dfix', 'dclean', 'vdir', 'vdrst', 'dbar', 'relay', 'classic', 'nsrv'), true) || (in_array($c, array('open', 'del', 'trim', 'edit', 'share', 'sopen', 'sdel', 'dplay'), true) && $n === '')) fail('bad', 'bad');
    $tk = '';
    if ($c === 'share') {                                 // ulashish: faqat akkaunt bilan, kuniga 10 ta
        unlock(); $su = auth(); lock(); $o = rd('dev/' . $d, array());
        if (rl_count('share' . $su['login'], 86400) >= 10) fail('limit', 'Bugun 10 ta klip ulashildi - ertaga yana');
        rl_add('share' . $su['login'], 86400);
        $tk = function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid(mt_rand(), true) . client_ip());
        $sh = rd('shares', array());
        foreach ($sh as $k => $x) if (time() - $x['t'] > 7200) { unset($sh[$k]); @unlink(XC_DIR . '/up/' . $k . '.part'); }
        $sh[$tk] = array('d' => $d, 'n' => $n, 'login' => $su['login'], 't' => time(), 'srv' => clean_str(p('srv'), 64));
        wr('shares', $sh);
        if (isset($o['vids'])) foreach ($o['vids'] as &$vx) if (isset($vx['n']) && $vx['n'] === $n) { $vx['sh'] = 'q'; $vx['sht'] = time(); }
        unset($vx);
    }
    $ta = max(0, min(86400, (int)p('ta'))); $tb = max(0, min(86400, (int)p('tb'))); $tc = max(0, min(86400, (int)p('tc')));
    if ($c === 'trim' && $tb <= $ta) fail('bad', 'bad');
    if ($c === 'clip' && rl_count('vclip' . $d, 60) >= 3) out(array('ok' => true));   // avtomatik klip - daqiqasiga 3 tadan ko'p emas
    if ($c === 'clip') rl_add('vclip' . $d, 60);
    $q = isset($o['vc']) && is_array($o['vc']) ? $o['vc'] : array();
    $q[] = $c . ' ' . ($n !== '' ? $n : '-') . ($c === 'trim' ? ' ' . $ta . ' ' . $tb : '') . ($c === 'conn' ? ' ' . min(3, $ta) : '') . ($c === 'relay' ? ' ' . min(1, $ta) : '') . ($c === 'dbar' ? ' ' . min(2, $ta) . ' ' . min(1600, $tb) . ' ' . $tc : '') . ($c === 'share' ? ' ' . $tk : '') . $ux;
    $o['vc'] = array_slice($q, -5);
    if ($c === 'del' && isset($o['vids'])) $o['vids'] = array_values(array_filter($o['vids'], function ($x) use ($n) { return isset($x['n']) && $x['n'] !== $n; }));
    f11_fix($o);
    if ($c === 'sdel' && isset($o['f11'])) { $o['f11'] = array_values(array_filter($o['f11'], function ($x) use ($n) { return isset($x['n']) && $x['n'] !== $n; })); @unlink(XC_DIR . '/vth/' . $d . '_s_' . $n . '.jpg'); }
    wr('dev/' . $d, $o);
    out(array('ok' => true, 'vids' => isset($o['vids']) ? $o['vids'] : array(), 'f11' => isset($o['f11']) ? $o['f11'] : array()));

/* menyu holati (kirish tokeni, sevimlilar, tarix, tugmalar, til) - kompyuter bo'yicha; o'yin brauzeri localStorage ni yo'qotsa tiklanadi */
case 'rooms':                                            // menyu: internetga ochilgan o'yinchi serverlari (relay orqali)
    $rm = rd('rooms', array()); $now = time(); $l = array(); $mine = null; $d = strtolower(p('d'));
    foreach ($rm as $k => $x) {
        if ($now - (int)$x['t'] > 75) continue;
        $r = array('ip' => $x['a'], 'name' => $x['n'], 'map' => $x['m'], 'pl' => $x['pl'], 'max' => $x['mx'], 'pw' => $x['pw'], 'up' => $now - (int)$x['t0']);
        if ($k === $d) $mine = $r;
        $l[] = $r;
    }
    usort($l, function ($a, $b) { return $b['pl'] - $a['pl']; });
    out(array('ok' => true, 'list' => array_slice($l, 0, 60), 'mine' => $mine));
case 'langet':                                           // menyu: launcher topgan LAN serverlar
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) fail('nolaunch', 'XCLauncher.exe topilmadi');
    $o = rd('dev/' . $d, array());
    if (!dev_ok($d, $o)) fail('nolaunch', 'XCLauncher.exe topilmadi');
    out(array('ok' => true, 't' => isset($o['lan']['t']) ? (int)$o['lan']['t'] : 0, 'list' => isset($o['lan']['l']) ? $o['lan']['l'] : array(), 'now' => time()));
case 'dstate':
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) fail('nolaunch', 'XCLauncher.exe topilmadi');
    lock();
    $o = rd('dev/' . $d, array());
    if (!dev_ok($d, $o)) fail('nolaunch', 'XCLauncher.exe topilmadi');
    $st = isset($o['st']) && is_array($o['st']) ? $o['st'] : array();
    if (empty($st['fav']) && !empty($o['fav'])) $st['fav'] = $o['fav'];           // eski 'favs' zaxirasi
    if (p('set') !== '') {
        if (strlen(p('set')) > 40000) fail('big', 'big');
        $in = json_decode(p('set'), true);
        if (!is_array($in)) fail('bad', 'bad');
        $kv = function ($m) { $r = array(); if (is_array($m)) foreach ($m as $k => $v) if (is_string($k) && strlen($k) <= 40 && is_string($v) && strlen($v) <= 24) $r[$k] = $v; return $r ? $r : null; };
        $fav = array();
        foreach ((isset($in['fav']) && is_array($in['fav']) ? $in['fav'] : array()) as $ip) if (is_string($ip) && preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', $ip) && !in_array($ip, $fav)) $fav[] = $ip;
        $hist = array();
        foreach ((isset($in['hist']) && is_array($in['hist']) ? array_slice($in['hist'], 0, 50) : array()) as $h) if (is_array($h) && isset($h['ip']) && is_string($h['ip']) && preg_match('/^[a-z0-9.\-]{3,64}:\d{2,5}$/i', $h['ip']))
            $hist[] = array('ip' => $h['ip'], 'name' => clean_str(isset($h['name']) ? (string)$h['name'] : '', 64), 'map' => clean_str(isset($h['map']) ? (string)$h['map'] : '', 32),
                't' => (float)(isset($h['t']) ? $h['t'] : 0), 'd' => (int)(isset($h['d']) ? $h['d'] : 0), 'k' => (int)(isset($h['k']) ? $h['k'] : 0), 'x' => (int)(isset($h['x']) ? $h['x'] : 0));
        $tok = isset($in['token']) && is_string($in['token']) && preg_match('/^[a-f0-9]{40}$/', $in['token']) ? $in['token'] : '';
        $st = array('token' => $tok, 'fav' => array_slice($fav, 0, 100), 'hist' => $hist, 'binds' => $kv(isset($in['binds']) ? $in['binds'] : null), 'binds2' => $kv(isset($in['binds2']) ? $in['binds2'] : null),
            'lang' => isset($in['lang']) && is_string($in['lang']) && preg_match('/^[a-z]{2,3}$/', $in['lang']) ? $in['lang'] : '', 'wnSeen' => isset($in['wnSeen']) && is_string($in['wnSeen']) ? substr($in['wnSeen'], 0, 40) : '',
            'dnd' => empty($in['dnd']) ? 0 : 1, 'acx' => empty($in['acx']) ? 0 : max(1, min(time() * 1000 + 864e5, (float)$in['acx'])), 'acn' => isset($in['acn']) ? max(0, min(9, (int)$in['acn'])) : 0, 'pxx' => isset($in['pxx']) ? (int)$in['pxx'] : 0);
        /* demolar ro'yxati (fayllar o'yin papkasida; menyu ularni o'zi ko'ra olmaydi) - o'yin brauzeri xotirasi tozalansa yo'qolmasin */
        $dm = array();
        foreach ((isset($in['demos']) && is_array($in['demos']) ? array_slice($in['demos'], 0, 40) : array()) as $x)
            if (is_array($x) && isset($x['n']) && is_string($x['n']) && preg_match('/^[\w\-]{1,40}$/', $x['n']))
                $dm[] = array('n' => $x['n'], 's' => clean_str(isset($x['s']) ? (string)$x['s'] : '', 64), 'm' => clean_str(isset($x['m']) ? (string)$x['m'] : '', 32), 't' => (float)(isset($x['t']) ? $x['t'] : 0));
        $st['demos'] = $dm;
        $o['st'] = $st;
        wr('dev/' . $d, $o);
    }
    out(array('ok' => true, 'st' => $st));

/* ---------- spray, skrinshotlar: XClient.exe (kompyuter id) bilan bog'liq ---------- */
case 'spray':                                            // menyu: tayyor tempdecal.wad (base64) -> keyingi ishga tushishda o'rnatiladi
case 'spray_get':                                        // XClient.exe: wad faylni olish
case 'spray_reset':
case 'shot_up':                                          // XClient.exe: skrinshot (JPEG) yuklash
case 'shots':                                            // menyu: skrinshotlar ro'yxati
case 'shot':                                             // menyu: bitta skrinshot
case 'shot_del':
    $d = strtolower(p('d'));
    if (!preg_match('/^[a-z0-9]{8,40}$/', $d) || !is_file(XC_DIR . '/dev/' . $d . '.php')) fail('nolaunch', 'XCLauncher.exe topilmadi');
    if ($a === 'shot_up') { if (ip_dev(1800) !== $d) fail('nolaunch', 'XCLauncher.exe topilmadi'); }   // launcher: shu IP dan yaqinda ochilgan
    elseif ($a !== 'spray_get' && !dev_ok($d, rd('dev/' . $d, array()))) fail('nolaunch', 'XCLauncher.exe topilmadi');
    if ($a === 'spray') fail('off', 'Spray hammada X CLIENT logotipi');   // o'z rasmini qo'yish o'chirilgan
    if ($a === 'spray_reset') {                            // menyu: "X CLIENT" spray - saytdagi tiniq standart logotip
        lock();
        @unlink(XC_DIR . '/spray/' . $d . '.php');
        $o = rd('dev/' . $d, array()); unset($o['spray']); wr('dev/' . $d, $o);
        out(array('ok' => true));
    }
    if ($a === 'spray_get') {                              // hammaga X CLIENT logotipi
        if (!is_file(__DIR__ . '/spray_default.wad')) { header('HTTP/1.1 404 Not Found'); exit; }
        header('Content-Type: application/octet-stream');
        readfile(__DIR__ . '/spray_default.wad');
        exit;
    }
    $sd = XC_DIR . '/shots/' . $d;
    if ($a === 'shot_up') {
        $img = file_get_contents('php://input');
        if (!$img || strlen($img) > 2500000 || substr($img, 0, 2) !== "\xFF\xD8") fail('bad', 'JPEG kerak');
        if (rl_count('su' . client_ip(), 3600) >= 60) fail('limit', 'limit');   // bitta IP soatiga 60 ta rasm (diskni to'ldirmasin)
        rl_add('su' . client_ip(), 3600);
        @mkdir($sd, 0755, true);
        $name = time() . '_' . mt_rand(100, 999);
        file_put_contents("$sd/$name.php", XC_GUARD . $img, LOCK_EX);
        $all = glob("$sd/*.php"); sort($all);
        while (count($all) > 40) @unlink(array_shift($all));   // oxirgi 40 tasi saqlanadi
        out(array('ok' => true));
    }
    if ($a === 'shots') {
        $list = array();
        foreach (array_reverse((array)glob("$sd/*.php")) as $f) { $n = basename($f, '.php'); $list[] = array('f' => $n, 't' => (int)$n); }
        out(array('ok' => true, 'd' => $d, 'list' => $list));
    }
    $f = preg_replace('/[^0-9_]/', '', p('f'));
    if ($f === '' || !is_file("$sd/$f.php")) { header('HTTP/1.1 404 Not Found'); exit; }
    if ($a === 'shot_del') { @unlink("$sd/$f.php"); out(array('ok' => true)); }
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=604800');
    echo substr(file_get_contents("$sd/$f.php"), strlen(XC_GUARD));
    exit;

/* ---------- serverning soatlar bo'yicha gavjumligi (o'yinchilar menyusi yuborgan ma'lumotdan) ---------- */
case 'srvstat':
    if (rl_count('ss' . client_ip(), 3600) >= 60) out(array('ok' => true));
    rl_add('ss' . client_ip(), 3600);
    $in = json_decode(p('s'), true);
    if (!is_array($in)) fail('bad', 'bad');
    @date_default_timezone_set('Asia/Tashkent');
    $h = (int)date('G');
    lock();
    @mkdir(XC_DIR . '/stat', 0755, true);
    foreach (array_slice($in, 0, 40) as $x) {
        if (!is_array($x) || count($x) < 3 || !is_string($x[0]) || !preg_match('/^[\w.\-]+:\d+$/', $x[0])) continue;
        $pl = max(0, min(64, (int)$x[1])); $mx = max(1, min(64, (int)$x[2]));
        $k = 'stat/' . substr(sha1($x[0]), 0, 20);
        if (!is_file(XC_DIR . '/' . $k . '.php') && count((array)glob(XC_DIR . '/stat/*.php')) >= 3000) continue;   // yangi server soni chegarasi
        $st = rd($k, array('h' => array_fill(0, 24, array(0, 0)), 'lt' => array_fill(0, 24, 0), 'max' => $mx));
        if (time() - $st['lt'][$h] < 300) continue;      // har soatga 5 daqiqada bir marta
        $st['h'][$h][0] += $pl; $st['h'][$h][1]++;
        if ($st['h'][$h][1] > 200) { $st['h'][$h][0] /= 2; $st['h'][$h][1] /= 2; }
        $st['lt'][$h] = time(); $st['max'] = $mx;
        wr($k, $st);
    }
    out(array('ok' => true));

case 'srvhist':
    $ip = p('ip');
    if (!preg_match('/^[\w.\-]+:\d+$/', $ip)) fail('bad', 'bad');
    $st = rd('stat/' . substr(sha1($ip), 0, 20), null);
    $out = array();
    for ($i = 0; $i < 24; $i++) $out[] = ($st && $st['h'][$i][1] > 0) ? round($st['h'][$i][0] / $st['h'][$i][1], 1) : -1;
    @date_default_timezone_set('Asia/Tashkent');
    out(array('ok' => true, 'h' => $out, 'max' => $st ? $st['max'] : 32, 'now' => (int)date('G')));

default:
    fail('action', 'Noma\'lum amal');
}
