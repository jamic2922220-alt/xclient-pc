<?php
/* Google orqali kirish / ro'yxatdan o'tish.
   /xauth/google.php?go=1 -> Google oynasiga yuboradi; Google shu faylga ?code=&state= bilan qaytaradi.
   Faqat Google orqali ochilgan akkauntlarga kiradi (parolli akkauntlarga tegmaydi). */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$c = xa_cfg();
$cid = (string)($c['g_id'] ?? '');
$sec = (string)($c['g_secret'] ?? '');
if ($cid === '' || $sec === '') xa_back('g_off');
xa_session();
$redir = 'https://' . $c['domain'] . '/xauth/google.php';

if (isset($_GET['go'])) {
    $st = bin2hex(random_bytes(16));
    $_SESSION['xa_g_state'] = $st;
    header('Cache-Control: no-store');
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => $cid,
        'redirect_uri' => $redir,
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $st,
        'prompt' => 'select_account',
    ]));
    exit;
}

if (isset($_GET['error'])) xa_back('g_cancel');
$st = (string)($_SESSION['xa_g_state'] ?? '');
unset($_SESSION['xa_g_state']);
$code = (string)($_GET['code'] ?? '');
if ($st === '' || !hash_equals($st, (string)($_GET['state'] ?? '')) || $code === '') xa_back('g_bad');

try {
    $ch = curl_init((string)($c['g_token_url'] ?? 'https://oauth2.googleapis.com/token'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $code, 'client_id' => $cid, 'client_secret' => $sec,
            'redirect_uri' => $redir, 'grant_type' => 'authorization_code',
        ]),
    ]);
    $res = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = json_decode((string)$res, true);
    if ($http !== 200 || !is_array($j) || empty($j['id_token'])) throw new RuntimeException('token http ' . $http);
    /* id_token Google'dan to'g'ridan-to'g'ri TLS orqali olindi; maydonlarni tekshiramiz */
    $parts = explode('.', (string)$j['id_token']);
    $p = json_decode((string)base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
    if (!is_array($p)
        || !in_array($p['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
        || ($p['aud'] ?? '') !== $cid
        || (int)($p['exp'] ?? 0) < time()
        || !ctype_digit((string)($p['sub'] ?? ''))) xa_back('g_bad');
    $sub = (string)$p['sub'];
    $found = xa_link_find('google', $sub);
    $luid = xa_link_pending('google');
    if ($luid) xa_convert($luid, 'google', $sub, $found, '/xauth/link.php');
    if ($found) xa_login($found, 'google');
    $email = strtolower(trim((string)($p['email'] ?? '')));
    $verified = ($p['email_verified'] ?? false) === true || ($p['email_verified'] ?? '') === 'true';
    if ($email === '' || !$verified || !filter_var($email, FILTER_VALIDATE_EMAIL)) xa_back('g_bad');
    $s = xa_db()->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $s->execute([$email]);
    if ((int)$s->fetchColumn() > 0) xa_back('g_pw');
    $uid = xa_create_user(explode('@', $email)[0], (string)($p['name'] ?? ''), $email);
    xa_link_add('google', $sub, $uid);
    xa_login($uid, 'google');
} catch (Throwable $e) {
    error_log('xauth google: ' . $e->getMessage());
    xa_back('xa_err');
}
