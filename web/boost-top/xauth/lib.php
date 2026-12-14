<?php
/* X AUTH: boost-top.com uchun Telegram/Google orqali kirish.
   nDirect fayllariga tegmaydi: foydalanuvchini topadi/ochadi, kirishni esa dvijokning o'z auth so'rovi bajaradi.
   Kalitlar faqat serverdagi config.php da (repoda yo'q). */
declare(strict_types=1);

function xa_cfg() {
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/config.php';
        if (!is_file($f)) { http_response_code(500); exit('config yo\'q'); }
        $c = require $f;
    }
    return $c;
}

function xa_db() {
    static $p = null;
    if ($p === null) {
        $c = xa_cfg();
        $dsn = $c['dsn'] ?? ('mysql:host=localhost;dbname=' . $c['db_name'] . ';charset=utf8mb4');
        $p = new PDO($dsn, $c['db_user'] ?? null, $c['db_pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $p;
}

function xa_session() {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
}

function xa_current_user() {
    xa_session();
    $u = $_SESSION['user'] ?? '';
    return (is_scalar($u) && ctype_digit((string)$u)) ? (int)$u : 0;
}

function xa_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (in_array($ip, ['127.0.0.1', '::1'], true)) {
        $x = $_SERVER['HTTP_X_REAL_IP'] ?? (explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0] ?? '');
        $x = trim($x);
        if (filter_var($x, FILTER_VALIDATE_IP)) $ip = $x;
    }
    return $ip;
}

function xa_back(string $code, string $to = '/account/auth/') {
    header('Cache-Control: no-store');
    header('Location: ' . $to . (strpos($to, '?') === false ? '?' : '&') . 'xa=' . rawurlencode($code));
    exit;
}

/* nDirect o'z sessiyasini tekshiradi, shuning uchun kirishni dvijokning o'zi qiladi:
   vaqtinchalik parol qo'yiladi, ichki so'rov bilan "action=auth" bajariladi, asl parol qaytariladi,
   dvijok bergan cookie(lar) brauzerga uzatiladi. */
function xa_engine_req(string $path, array $cookies, string $post = '') {
    $c = xa_cfg();
    $base = rtrim($c['engine_url'] ?? 'http://127.0.0.1:81', '/');
    $ip = xa_ip();
    $h = [
        'Host: ' . ($c['domain'] ?? 'boost-top.com'),
        'X-Real-IP: ' . $ip, 'X-Forwarded-For: ' . $ip, 'X-Forwarded-Proto: https',
        'User-Agent: ' . substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0'), 0, 400),
        'Accept-Language: ' . substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'ru'), 0, 100),
    ];
    if ($cookies) {
        $kv = [];
        foreach ($cookies as $k => $v) $kv[] = $k . '=' . $v;
        $h[] = 'Cookie: ' . implode('; ', $kv);
    }
    if ($post !== '') { $h[] = 'X-Requested-With: XMLHttpRequest'; $h[] = 'Content-Type: application/x-www-form-urlencoded; charset=UTF-8'; }
    $set = [];
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$set) {
            if (stripos($line, 'Set-Cookie:') === 0) $set[] = trim(substr($line, 11));
            return strlen($line);
        },
    ]);
    if ($post !== '') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $post); }
    $body = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) throw new RuntimeException('engine: ' . $err);
    return [(string)$body, $set];
}

function xa_cookie_merge(array &$jar, array &$raw, array $set) {
    foreach ($set as $sc) {
        $nv = explode(';', $sc, 2)[0];
        $p = strpos($nv, '=');
        if ($p === false) continue;
        $jar[trim(substr($nv, 0, $p))] = trim(substr($nv, $p + 1));
        $raw[trim(substr($nv, 0, $p))] = $sc;
    }
}

function xa_dbg_cab(array $jar) {
    $kv = []; foreach ($jar as $k => $v) $kv[] = $k . '=' . $v;
    $ch = curl_init(rtrim(xa_cfg()['engine_url'] ?? 'http://127.0.0.1:81', '/') . '/cabinet/');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Host: ' . (xa_cfg()['domain'] ?? 'boost-top.com'), 'X-Real-IP: ' . xa_ip(), 'X-Forwarded-For: ' . xa_ip(), 'X-Forwarded-Proto: https', 'User-Agent: ' . substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400), 'Cookie: ' . implode('; ', $kv)]]);
    curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return (string)$code;
}

/* Dvijok sessiyasi parol hash'iga bog'langan: sessiya fayli va cookie'dagi vaqtinchalik hash izlarini asl hash izlariga almashtiradi. */
function xa_rebind(array &$jar, array &$raw, $db, int $uid, string $orig) {
    $s = $db->prepare('SELECT password FROM users WHERE id = ?');
    $s->execute([$uid]);
    $tmp = (string)$s->fetchColumn();
    $map = [];
    foreach (['raw' => null, 'md5' => 'md5', 'sha1' => 'sha1', 'sha256' => 'sha256'] as $n => $a) {
        $map[$n] = $a ? [hash($a, $tmp), hash($a, $orig)] : [$tmp, $orig];
    }
    $hit = [];
    $sid = $jar['PHPSESSID'] ?? '';
    $dir = (string)session_save_path();
    if (strpos($dir, ';') !== false) $dir = substr($dir, strrpos($dir, ';') + 1);
    if ($dir === '') $dir = sys_get_temp_dir();
    $f = rtrim($dir, '/') . '/sess_' . $sid;
    if ($sid !== '' && preg_match('/^[A-Za-z0-9,-]+$/', $sid) && is_file($f)) {
        $d = (string)file_get_contents($f);
        foreach ($map as $n => $pr) if (strpos($d, $pr[0]) !== false) { $d = str_replace($pr[0], $pr[1], $d); $hit[] = 's.' . $n; }
        if ($hit) file_put_contents($f, $d, LOCK_EX);
    } else $hit[] = 'sfayl_yoq';
    foreach ($jar as $k => $v) {
        if ($k === 'PHPSESSID') continue;
        $dv = urldecode($v); $nv = $dv;
        foreach ($map as $n => $pr) if (strpos($nv, $pr[0]) !== false) { $nv = str_replace($pr[0], $pr[1], $nv); $hit[] = 'c.' . $k . '.' . $n; }
        if ($nv !== $dv) {
            $enc = rawurlencode($nv);
            $jar[$k] = $enc;
            $raw[$k] = $k . '=' . $enc . (strpos($raw[$k], ';') !== false ? substr($raw[$k], strpos($raw[$k], ';')) : '');
        }
    }
    return $hit ? implode('+', $hit) : 'iz_topilmadi';
}

function xa_login(int $uid) {
    xa_session();
    unset($_SESSION['xa_tg_link']);
    session_write_close();
    $db = xa_db();
    $s = $db->prepare('SELECT login, password FROM users WHERE id = ?');
    $s->execute([$uid]);
    $u = $s->fetch();
    if (!$u) throw new RuntimeException('user yo\'q');
    $tmp = bin2hex(random_bytes(16));
    $jar = []; $raw = [];
    $db->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($tmp, PASSWORD_BCRYPT), $uid]);
    try {
        list($html, $set) = xa_engine_req('/account/auth/', []);
        xa_cookie_merge($jar, $raw, $set);
        if (!preg_match('/<meta[^>]+name=["\']csrf_token["\'][^>]+content=["\']([^"\']+)/i', $html, $m)
            && !preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']csrf_token/i', $html, $m)) throw new RuntimeException('csrf topilmadi');
        $data = json_encode(['login' => $u['login'], 'password' => $tmp, 'remember' => 'true'], JSON_UNESCAPED_UNICODE);
        list($res, $set) = xa_engine_req('/account/auth/', $jar, 'action=auth&data=' . rawurlencode($data) . '&csrf_token=' . rawurlencode($m[1]));
        xa_cookie_merge($jar, $raw, $set);
        $GLOBALS['xa_dbg_pre'] = empty(xa_cfg()['debug']) ? '' : xa_dbg_cab($jar);
        $GLOBALS['xa_dbg_fix'] = xa_rebind($jar, $raw, $db, $uid, $u['password']);
    } finally {
        $db->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$u['password'], $uid]);
    }
    $j = json_decode(trim($res), true);
    if (!is_array($j) || (string)($j['status'] ?? '') !== '0') throw new RuntimeException('engine auth: ' . substr(strip_tags($res), 0, 120));
    if (!empty(xa_cfg()['debug'])) {
        $attrs = []; foreach ($raw as $k => $sc) $attrs[] = $k . '[' . preg_replace('/^[^;]*;?\s*/', '', $sc) . ']';
        error_log('xauth dbg: engine_set=' . implode(',', $attrs) . ' oldin=' . $GLOBALS['xa_dbg_pre'] . ' fix=' . $GLOBALS['xa_dbg_fix'] . ' keyin=' . xa_dbg_cab($jar) . ' res=' . substr(trim($res), 0, 60));
    }
    header_remove('Set-Cookie');
    foreach ($raw as $sc) header('Set-Cookie: ' . $sc, false);
    header('Cache-Control: no-store');
    header('Location: /cabinet/');
    exit;
}

function xa_link_find(string $prov, string $puid) {
    $s = xa_db()->prepare('SELECT l.user_id FROM xauth_links l JOIN users u ON u.id = l.user_id WHERE l.provider = ? AND l.puid = ?');
    $s->execute([$prov, $puid]);
    return (int)($s->fetchColumn() ?: 0);
}

function xa_link_add(string $prov, string $puid, int $uid) {
    xa_db()->prepare('INSERT INTO xauth_links (provider, puid, user_id, created) VALUES (?, ?, ?, ?)')->execute([$prov, $puid, $uid, time()]);
}

function xa_login_free(string $login) {
    $s = xa_db()->prepare('SELECT COUNT(*) FROM users WHERE login = ?');
    $s->execute([$login]);
    return (int)$s->fetchColumn() === 0;
}

/* Yangi akkaunt: oddiy ro'yxatdan o'tish yozadigan qator kabi. Parol tasodifiy (keyin "Parolni unutdingizmi" orqali o'zgartiriladi). */
function xa_create_user(string $loginBase, string $name, string $email) {
    $base = preg_replace('/[^A-Za-z0-9_]/', '', $loginBase);
    if (strlen($base) < 3) $base = 'user' . $base;
    $base = substr($base, 0, 24);
    $login = $base;
    for ($i = 0; !xa_login_free($login); $i++) {
        if ($i > 20) throw new RuntimeException('login');
        $login = $base . random_int(10, 9999);
    }
    $name = trim(strip_tags($name));
    if ($name === '') $name = $login;
    $name = mb_substr($name, 0, 64);
    $now = time();
    $s = xa_db()->prepare('INSERT INTO users (login, name, password, email, balance, personal_discount, reg_date, auth_date, auth_ip, remember_hash, is_admin, login_failure, login_failure_date, reset_date)
        VALUES (?, ?, ?, ?, 0, 0, ?, ?, ?, ?, 0, 0, 0, 0)');
    $s->execute([$login, $name, password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT), $email, $now, $now, xa_ip(), md5(random_bytes(32))]);
    return (int)xa_db()->lastInsertId();
}
