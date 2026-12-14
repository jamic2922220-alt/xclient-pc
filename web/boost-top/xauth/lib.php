<?php
/* X AUTH: boost-top.com uchun Telegram/Google orqali kirish.
   nDirect fayllariga tegmaydi: foydalanuvchini topadi/ochadi va nDirect kabi sessiyaga user=id yozadi.
   Kalitlar faqat serverdagi config.php da (repoda yo'q). */
declare(strict_types=1);

function xa_cfg(): array {
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/config.php';
        if (!is_file($f)) { http_response_code(500); exit('config yo\'q'); }
        $c = require $f;
    }
    return $c;
}

function xa_db(): PDO {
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

function xa_session(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
}

function xa_current_user(): int {
    xa_session();
    $u = $_SESSION['user'] ?? '';
    return (is_scalar($u) && ctype_digit((string)$u)) ? (int)$u : 0;
}

function xa_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (in_array($ip, ['127.0.0.1', '::1'], true)) {
        $x = $_SERVER['HTTP_X_REAL_IP'] ?? (explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0] ?? '');
        $x = trim($x);
        if (filter_var($x, FILTER_VALIDATE_IP)) $ip = $x;
    }
    return $ip;
}

function xa_back(string $code, string $to = '/account/auth/'): void {
    header('Cache-Control: no-store');
    header('Location: ' . $to . (strpos($to, '?') === false ? '?' : '&') . 'xa=' . rawurlencode($code));
    exit;
}

function xa_login(int $uid): void {
    xa_session();
    session_regenerate_id(true);
    $_SESSION['user'] = (string)$uid;
    xa_db()->prepare('UPDATE users SET auth_date = ?, auth_ip = ? WHERE id = ?')->execute([time(), xa_ip(), $uid]);
    header('Cache-Control: no-store');
    header('Location: /cabinet/');
    exit;
}

function xa_link_find(string $prov, string $puid): int {
    $s = xa_db()->prepare('SELECT l.user_id FROM xauth_links l JOIN users u ON u.id = l.user_id WHERE l.provider = ? AND l.puid = ?');
    $s->execute([$prov, $puid]);
    return (int)($s->fetchColumn() ?: 0);
}

function xa_link_add(string $prov, string $puid, int $uid): void {
    xa_db()->prepare('INSERT INTO xauth_links (provider, puid, user_id, created) VALUES (?, ?, ?, ?)')->execute([$prov, $puid, $uid, time()]);
}

function xa_login_free(string $login): bool {
    $s = xa_db()->prepare('SELECT COUNT(*) FROM users WHERE login = ?');
    $s->execute([$login]);
    return (int)$s->fetchColumn() === 0;
}

/* Yangi akkaunt: oddiy ro'yxatdan o'tish yozadigan qator kabi. Parol tasodifiy (keyin "Parolni unutdingizmi" orqali o'zgartiriladi). */
function xa_create_user(string $loginBase, string $name, string $email): int {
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
