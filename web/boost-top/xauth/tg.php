<?php
/* Telegram orqali kirish / akkauntga Telegram ulash.
   /xauth/tg.php?go=1        -> Telegram oynasiga yuboradi (kirish)
   /xauth/link.php -> parolli akkauntni (parol bilan tasdiqlab) Telegram'ga o'tkazish
   Telegram javobi shu faylga qaytadi va imzo tekshiriladi. */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$c = xa_cfg();
$token = (string)($c['tg_token'] ?? '');
if ($token === '' || strpos($token, ':') === false) xa_back('tg_off');
xa_session();

if (isset($_GET['go'])) {
    /* Telefonlarda Telegram oynasi ko'pincha darhol qaytib ketadi - u yerda bot (Telegram ilovasi) orqali kiramiz */
    if (!isset($_GET['web']) && is_file(__DIR__ . '/tgbot.php') && empty($c['tg_bot_off'])
        && preg_match('/Android|iPhone|iPad|iPod|Mobile/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        header('Cache-Control: no-store');
        $l = (string)($_GET['l'] ?? '');
        header('Location: /xauth/tgbot.php?go=1' . (in_array($l, ['ru', 'uz', 'en'], true) ? '&l=' . $l : ''));
        exit;
    }
    $_SESSION['xa_tg_link'] = isset($_GET['link']) ? 1 : 0;
    $origin = 'https://' . $c['domain'];
    $url = 'https://oauth.telegram.org/auth?' . http_build_query([
        'bot_id' => explode(':', $token)[0],
        'origin' => $origin,
        'embed' => 0,
        'request_access' => 'write',
        'return_to' => $origin . '/xauth/tg.php',
    ]);
    header('Cache-Control: no-store');
    header('Location: ' . $url);
    exit;
}

if (isset($_GET['diag'])) {
    /* Telegram natijasiz qaytgan holatlarni logga yozamiz (sababini bilish uchun) */
    error_log('xauth tg diag: ' . preg_replace('/[^a-z]/', '', (string)$_GET['diag']) . ' ua=' . substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120));
    xa_back('tg_cancel');
}

if (!isset($_GET['hash'])) {
    /* Telegram natijani manzilning # qismida beradi - uni brauzerda o'qib, shu faylga qayta yuboramiz */
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Telegram</title><script>(function(){try{'
       . 'var m=location.hash.match(/tgAuthResult=([^&]+)/);if(!m||m[1]==="false"){location.replace("/xauth/tg.php?diag="+(m?"false":(location.hash?"nores":"nohash"))+"&ua="+(/Android|iPhone|iPad/.test(navigator.userAgent)?"m":"d"));return}'
       . 'var s=m[1].replace(/-/g,"+").replace(/_/g,"/");while(s.length%4)s+="=";var d=JSON.parse(decodeURIComponent(escape(atob(s))));'
       . 'if(!d||!d.hash){location.replace("/account/auth/?xa=tg_cancel");return}'
       . 'var q=[];for(var k in d)if(Object.prototype.hasOwnProperty.call(d,k))q.push(encodeURIComponent(k)+"="+encodeURIComponent(d[k]));'
       . 'location.replace("/xauth/tg.php?"+q.join("&"))}catch(e){location.replace("/account/auth/?xa=tg_err")}})()</script>';
    exit;
}

/* Imzoni tekshirish (core.telegram.org/widgets/login#checking-authorization) */
$data = [];
foreach (['id', 'first_name', 'last_name', 'username', 'photo_url', 'auth_date'] as $k) {
    if (isset($_GET[$k]) && is_string($_GET[$k])) $data[$k] = $_GET[$k];
}
ksort($data);
$check = [];
foreach ($data as $k => $v) $check[] = $k . '=' . $v;
$calc = hash_hmac('sha256', implode("\n", $check), hash('sha256', $token, true));
$hash = is_string($_GET['hash']) ? $_GET['hash'] : '';
if (!hash_equals($calc, $hash)) xa_back('tg_bad');
if (!ctype_digit($data['id'] ?? '') || abs(time() - (int)($data['auth_date'] ?? 0)) > 600) xa_back('tg_old');

$puid = $data['id'];
unset($_SESSION['xa_tg_link']);

try {
    $found = xa_link_find('tg', $puid);
    $luid = xa_link_pending('tg');
    if ($luid) xa_convert($luid, 'tg', $puid, $found, '/xauth/link.php');
    if ($found) xa_login($found, 'tg');
    $uname = $data['username'] ?? '';
    $uid = xa_create_user($uname !== '' ? $uname : 'tg' . $puid, trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')), '');
    xa_link_add('tg', $puid, $uid);
    xa_login($uid, 'tg');
} catch (Throwable $e) {
    error_log('xauth tg: ' . $e->getMessage());
    xa_back('xa_err');
}
