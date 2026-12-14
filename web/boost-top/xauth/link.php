<?php
/* Parolli akkauntni Telegram yoki Google'ga o'tkazish.
   Egasi login + parolni kiritadi va "parol bilan kira olmayman" degan shartga rozilik beradi.
   Keyin Telegram/Google tasdig'idan so'ng akkaunt faqat shu usul bilan kiriladi. */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$c = xa_cfg();
xa_session();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$L = ['ru', 'uz', 'en'];
$l = (string)($_GET['l'] ?? $_POST['l'] ?? ($_SESSION['xa_l'] ?? ''));
if (!in_array($l, $L, true)) $l = stripos((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 'uz') === 0 ? 'uz' : 'ru';
$_SESSION['xa_l'] = $l;

$TX = [
'uz' => [
  'title' => "Akkauntni Telegram yoki Google'ga ulash",
  'lead' => "Mavjud akkauntingizni Telegram yoki Gmail orqali kirishga o'tkazing.",
  'warn_t' => "Diqqat! Buni qaytarib bo'lmaydi",
  'warn' => ["Ulangandan keyin bu akkauntga <b>faqat tanlangan usul bilan</b> (Telegram yoki Gmail) kiriladi.", "<b>Login va parol bilan kirib bo'lmaydi</b>: eski parolingiz ishlamay qoladi.", "Balans, serverlar va to'lovlar tarixi o'zgarmaydi."],
  'login' => 'Login', 'pass' => 'Joriy parol',
  'agree' => "Tushundim va tasdiqlayman: ulangandan keyin akkauntimga faqat Telegram yoki Gmail orqali kiraman, parol bilan kirib bo'lmaydi.",
  'tg' => "Telegram'ga ulash", 'g' => "Gmail'ga ulash", 'back' => 'Orqaga',
  'e_csrf' => "Sahifa eskirgan. Qayta urinib ko'ring.", 'e_agree' => "Avval shartga rozilik belgisini qo'ying.",
  'e_bad' => "Login yoki parol noto'g'ri.", 'e_many' => "Juda ko'p urinish. 15 daqiqadan keyin qayta urinib ko'ring.",
  'e_admin' => "Administrator akkauntini ulab bo'lmaydi.", 'e_off' => "Bu usul hozircha yoqilmagan.",
  'tg_other' => "Bu Telegram boshqa akkauntga ulangan.", 'g_other' => "Bu Gmail boshqa akkauntga ulangan.",
  'tg_bad' => "Telegram tasdig'i bajarilmadi. Qayta urinib ko'ring.", 'g_bad' => "Google tasdig'i bajarilmadi. Qayta urinib ko'ring.",
],
'ru' => [
  'title' => 'Привязать аккаунт к Telegram или Google',
  'lead' => 'Переведите существующий аккаунт на вход через Telegram или Gmail.',
  'warn_t' => 'Внимание! Это действие нельзя отменить',
  'warn' => ['После привязки вход в этот аккаунт будет возможен <b>только выбранным способом</b> (Telegram или Gmail).', '<b>Войти по логину и паролю будет нельзя</b>: старый пароль перестанет работать.', 'Баланс, серверы и история платежей не изменятся.'],
  'login' => 'Логин', 'pass' => 'Текущий пароль',
  'agree' => 'Я понимаю и подтверждаю: после привязки я буду входить в аккаунт только через Telegram или Gmail, вход по паролю будет невозможен.',
  'tg' => 'Привязать к Telegram', 'g' => 'Привязать к Gmail', 'back' => 'Назад',
  'e_csrf' => 'Страница устарела. Попробуйте ещё раз.', 'e_agree' => 'Сначала отметьте согласие с условием.',
  'e_bad' => 'Неверный логин или пароль.', 'e_many' => 'Слишком много попыток. Попробуйте через 15 минут.',
  'e_admin' => 'Аккаунт администратора привязать нельзя.', 'e_off' => 'Этот способ пока не включён.',
  'tg_other' => 'Этот Telegram уже привязан к другому аккаунту.', 'g_other' => 'Этот Gmail уже привязан к другому аккаунту.',
  'tg_bad' => 'Подтверждение Telegram не прошло. Попробуйте ещё раз.', 'g_bad' => 'Подтверждение Google не прошло. Попробуйте ещё раз.',
],
'en' => [
  'title' => 'Link your account to Telegram or Google',
  'lead' => 'Switch your existing account to sign-in with Telegram or Gmail.',
  'warn_t' => 'Warning! This cannot be undone',
  'warn' => ['After linking, this account can be accessed <b>only with the chosen method</b> (Telegram or Gmail).', '<b>Signing in with login and password will no longer work</b>: your old password stops working.', 'Your balance, servers and payment history stay the same.'],
  'login' => 'Login', 'pass' => 'Current password',
  'agree' => 'I understand and confirm: after linking I will sign in only with Telegram or Gmail, and password sign-in will not be possible.',
  'tg' => 'Link to Telegram', 'g' => 'Link to Gmail', 'back' => 'Back',
  'e_csrf' => 'The page has expired. Please try again.', 'e_agree' => 'Please tick the agreement first.',
  'e_bad' => 'Wrong login or password.', 'e_many' => 'Too many attempts. Try again in 15 minutes.',
  'e_admin' => 'An administrator account cannot be linked.', 'e_off' => 'This method is not enabled yet.',
  'tg_other' => 'This Telegram is already linked to another account.', 'g_other' => 'This Gmail is already linked to another account.',
  'tg_bad' => 'Telegram confirmation failed. Please try again.', 'g_bad' => 'Google confirmation failed. Please try again.',
],
];
$T = $TX[$l];
$tg_on = strpos((string)($c['tg_token'] ?? ''), ':') !== false;
$g_on = ($c['g_id'] ?? '') !== '' && ($c['g_secret'] ?? '') !== '';

/* urinishlar chegarasi: IP bo'yicha 15 daqiqada 6 ta xato */
function xa_rl_file() { return rtrim(sys_get_temp_dir(), '/') . '/xa_rl_' . md5(xa_ip()); }
function xa_rl_get() { $d = @json_decode((string)@file_get_contents(xa_rl_file()), true); return (is_array($d) && time() - (int)($d['t'] ?? 0) < 900) ? $d : ['n' => 0, 't' => time()]; }
function xa_rl_fail() { $d = xa_rl_get(); $d['n']++; @file_put_contents(xa_rl_file(), json_encode($d), LOCK_EX); }

$err = '';
$code = (string)($_GET['xa'] ?? '');
if (isset($T[$code]) && in_array($code, ['tg_other', 'g_other', 'tg_bad', 'g_bad'], true)) $err = $T[$code];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prov = (string)($_POST['prov'] ?? '');
    if (!hash_equals((string)($_SESSION['xa_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) $err = $T['e_csrf'];
    elseif (empty($_POST['agree'])) $err = $T['e_agree'];
    elseif (!($prov === 'tg' && $tg_on) && !($prov === 'google' && $g_on)) $err = $T['e_off'];
    elseif (xa_rl_get()['n'] >= 6) $err = $T['e_many'];
    else {
        try {
            $s = xa_db()->prepare('SELECT id, password, is_admin FROM users WHERE login = ?');
            $s->execute([trim((string)($_POST['login'] ?? ''))]);
            $u = $s->fetch();
            if (!$u || !password_verify((string)($_POST['pass'] ?? ''), (string)$u['password'])) { xa_rl_fail(); usleep(400000); $err = $T['e_bad']; }
            elseif ((int)$u['is_admin'] !== 0) $err = $T['e_admin'];
            else {
                $_SESSION['xa_link_uid'] = (int)$u['id'];
                $_SESSION['xa_link_prov'] = $prov;
                $_SESSION['xa_link_t'] = time();
                header('Location: ' . ($prov === 'tg' ? '/xauth/tg.php?go=1&l=' . $l : '/xauth/google.php?go=1'));
                exit;
            }
        } catch (Throwable $e) { error_log('xauth link: ' . $e->getMessage()); $err = $T['e_csrf']; }
    }
}
$_SESSION['xa_csrf'] = bin2hex(random_bytes(16));
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
?><!doctype html>
<html lang="<?= $l ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= $h($T['title']) ?> — Boost Top</title>
<style>
:root{--bg:#f6f7f9;--card:#fff;--fg:#111827;--mut:#5b6472;--ac:#dc2626;--ln:#e5e7eb;--in:#f1f4f9;--wb:#fef2f2;--wl:#fecaca}
@media (prefers-color-scheme:dark){:root{--bg:#0d1016;--card:#151a23;--fg:#e8ebf1;--mut:#9aa3b2;--ac:#f05252;--ln:#262d3a;--in:#1c2230;--wb:#2a1416;--wl:#5b1d22;color-scheme:dark}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.w{max-width:560px;margin:0 auto;padding:24px max(16px,env(safe-area-inset-left,0px)) 48px max(16px,env(safe-area-inset-right,0px))}
header{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:16px}
.logo{font-weight:800;letter-spacing:.04em;color:var(--fg);text-decoration:none}.logo b{background:var(--ac);color:#fff;padding:1px 7px;border-radius:5px;margin-left:4px}
nav a{display:inline-block;margin-left:4px;padding:4px 10px;border:1px solid var(--ln);border-radius:8px;color:var(--fg);text-decoration:none;font-size:13px}nav a.on{background:var(--ac);border-color:var(--ac);color:#fff}
main{background:var(--card);border:1px solid var(--ln);border-radius:18px;padding:24px clamp(16px,4vw,30px)}
h1{margin:0 0 6px;font-size:22px;line-height:1.25;text-wrap:balance}.lead{margin:0 0 16px;color:var(--mut)}
.warn{border:1px solid var(--wl);background:var(--wb);border-radius:14px;padding:14px 16px;margin:0 0 18px}.warn strong{display:block;color:var(--ac);margin-bottom:6px}.warn ul{margin:0;padding-left:18px}.warn li{margin:3px 0}
.err{background:var(--ac);color:#fff;border-radius:12px;padding:11px 14px;margin:0 0 14px;font-weight:600}
label.f{display:block;font-weight:600;font-size:13px;margin:12px 0 6px}
input[type=text],input[type=password]{width:100%;height:48px;border:1px solid var(--ln);background:var(--in);color:var(--fg);border-radius:12px;padding:0 14px;font:inherit}
.ag{display:flex;gap:10px;align-items:flex-start;margin:16px 0;padding:12px 14px;border:1px solid var(--wl);border-radius:12px;font-size:14px;cursor:pointer}.ag input{margin-top:3px;width:18px;height:18px;flex:none;accent-color:var(--ac)}
.bt{display:grid;gap:10px}.bt button{height:50px;border:0;border-radius:12px;font:700 15px/1 inherit;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:10px;color:#fff}
.bt .tg{background:#29A9EB}.bt .g{background:#fff;color:#1f2937;border:1px solid var(--ln)}.bt button:disabled{opacity:.45;cursor:not-allowed}
.bk{display:inline-block;margin-top:16px;color:var(--mut)}
</style>
</head>
<body>
<div class="w">
<header><a class="logo" href="/">BOOST<b>TOP</b></a><nav><?php foreach ($L as $x): ?><a href="?l=<?= $x ?>" class="<?= $x === $l ? 'on' : '' ?>"><?= strtoupper($x) ?></a><?php endforeach; ?></nav></header>
<main>
<h1><?= $h($T['title']) ?></h1>
<p class="lead"><?= $h($T['lead']) ?></p>
<div class="warn" role="note"><strong>⚠ <?= $h($T['warn_t']) ?></strong><ul><?php foreach ($T['warn'] as $x): ?><li><?= $x ?></li><?php endforeach; ?></ul></div>
<?php if ($err !== ''): ?><div class="err" role="alert"><?= $h($err) ?></div><?php endif; ?>
<form method="post" autocomplete="off" id="f">
<input type="hidden" name="csrf" value="<?= $h($_SESSION['xa_csrf']) ?>"><input type="hidden" name="l" value="<?= $l ?>">
<label class="f" for="lg"><?= $h($T['login']) ?></label><input type="text" id="lg" name="login" required maxlength="64" autocomplete="off" autocapitalize="off" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')" value="<?= $h($_POST['login'] ?? '') ?>">
<label class="f" for="pw"><?= $h($T['pass']) ?></label><input type="password" id="pw" name="pass" required maxlength="128" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')">
<label class="ag"><input type="checkbox" name="agree" value="1" id="ag" required><span><?= $h($T['agree']) ?></span></label>
<div class="bt">
<?php if ($tg_on): ?><button class="tg" name="prov" value="tg" disabled><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#fff"/><path fill="#29A9EB" d="M5.4 11.8 16.9 7.4c.5-.2 1 .1.8.9l-2 9.3c-.1.7-.5.8-1.1.5l-3-2.2-1.4 1.4c-.2.2-.3.3-.6.3l.2-3.1 5.6-5.1c.2-.2 0-.3-.4-.1l-6.9 4.4-3-.9c-.6-.2-.6-.6.3-1z"/></svg><?= $h($T['tg']) ?></button><?php endif; ?>
<?php if ($g_on): ?><button class="g" name="prov" value="google" disabled><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5a5.6 5.6 0 0 1-2.4 3.6v3h3.9c2.2-2.1 3.5-5.1 3.5-8.7z"/><path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1A12 12 0 0 0 12 24z"/><path fill="#FBBC05" d="M5.3 14.3a7.2 7.2 0 0 1 0-4.6V6.6H1.3a12 12 0 0 0 0 10.8z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4A12 12 0 0 0 1.3 6.6l4 3.1c.9-2.9 3.6-4.9 6.7-4.9z"/></svg><?= $h($T['g']) ?></button><?php endif; ?>
</div>
</form>
<a class="bk" href="/cabinet/">← <?= $h($T['back']) ?></a>
</main>
</div>
<script>(function(){setTimeout(function(){var p=document.getElementById('pw');if(p&&p.value&&document.activeElement!==p)p.value='';},600);var a=document.getElementById('ag'),b=document.querySelectorAll('.bt button');function u(){for(var i=0;i<b.length;i++)b[i].disabled=!a.checked}a.addEventListener('change',u);u();})();</script>
</body>
</html>
