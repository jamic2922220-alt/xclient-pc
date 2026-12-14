<?php
/* Telegram ilovasi (bot) orqali kirish - telefonlar uchun ishonchli usul.
   /xauth/tgbot.php?go=1   -> sahifa: "Telegram'ni ochish" tugmasi (t.me/<bot>?start=<kod>), holatni kutadi
   ?poll=1                 -> JSON holat (wait / ok / exp)
   ?fin=1                  -> tasdiqlangan bo'lsa kirish (tg.php bilan bir xil mantiq)
   ?hook=1 (POST)          -> Telegram webhook: /start <kod> -> "Tasdiqlash" tugmasi -> tasdiq
   CLI: php tgbot.php setup -> webhookni o'rnatadi (bot boshqa joyda band bo'lsa o'rnatmaydi) */
declare(strict_types=1);
require __DIR__ . '/lib.php';

define('XB_TTL', 300);

function xb_tok() { $c = xa_cfg(); return (string)($c['tg_token'] ?? ''); }
function xb_secret() { return substr(hash_hmac('sha256', 'xa-tgbot-hook', xb_tok()), 0, 48); }
function xb_dir() { return rtrim(sys_get_temp_dir(), '/') . '/xa_tgb'; }
function xb_file(string $k) { return xb_dir() . '/' . $k . '.json'; }
function xb_get(string $k) {
    if (!preg_match('/^[a-f0-9]{32}$/', $k)) return null;
    $s = @file_get_contents(xb_file($k));
    $d = $s ? json_decode($s, true) : null;
    return is_array($d) ? $d : null;
}
function xb_put(string $k, array $d) {
    if (!is_dir(xb_dir())) @mkdir(xb_dir(), 0700, true);
    file_put_contents(xb_file($k), json_encode($d), LOCK_EX);
}
function xb_api(string $m, array $p) {
    $ch = curl_init('https://api.telegram.org/bot' . xb_tok() . '/' . $m);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($p), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    $r = curl_exec($ch);
    curl_close($ch);
    $j = $r ? json_decode($r, true) : null;
    return is_array($j) ? $j : [];
}
function xb_botname() {
    $c = xa_cfg();
    if (!empty($c['tg_bot'])) return ltrim((string)$c['tg_bot'], '@');
    $f = rtrim(sys_get_temp_dir(), '/') . '/xa_tgb_name.txt';
    $n = @file_get_contents($f);
    if ($n && preg_match('/^[A-Za-z0-9_]{5,64}$/', $n)) return $n;
    $r = xb_api('getMe', []);
    $n = (string)($r['result']['username'] ?? '');
    if ($n !== '') @file_put_contents($f, $n);
    return $n;
}
function xb_gc() {
    foreach ((array)glob(xb_dir() . '/*.json') as $f) if (is_string($f) && @filemtime($f) < time() - 3600) @unlink($f);
}
function xb_lang() {
    $l = (string)($_GET['l'] ?? ($_COOKIE['boost_lang'] ?? ''));
    if (in_array($l, ['ru', 'uz', 'en'], true)) return $l;
    $a = strtolower((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    return strpos($a, 'uz') === 0 ? 'uz' : (strpos($a, 'en') === 0 ? 'en' : 'ru');
}

/* ---------- CLI: webhook o'rnatish ---------- */
if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== 'setup') { echo "php tgbot.php setup\n"; exit; }
    if (strpos(xb_tok(), ':') === false) { echo "XATO: tg_token yo'q\n"; exit(1); }
    $c = xa_cfg();
    $me = xb_api('getMe', []);
    echo 'bot: @' . ($me['result']['username'] ?? '?') . "\n";
    $hook = 'https://' . $c['domain'] . '/xauth/tgbot.php?hook=1';
    $wi = xb_api('getWebhookInfo', []);
    $cur = (string)($wi['result']['url'] ?? '');
    if ($cur !== '' && $cur !== $hook) { echo "BAND: bot boshqa webhookda ishlayapti, o'zgartirmadim\n"; exit(1); }
    $r = xb_api('setWebhook', ['url' => $hook, 'secret_token' => xb_secret(), 'allowed_updates' => ['message', 'callback_query'],
        'max_connections' => 4, 'drop_pending_updates' => true]);
    echo 'setWebhook: ' . (!empty($r['ok']) ? 'OK' : ('XATO ' . ($r['description'] ?? ''))) . "\n";
    $n = (string)($me['result']['username'] ?? '');
    if ($n !== '') { @file_put_contents(rtrim(sys_get_temp_dir(), '/') . '/xa_tgb_name.txt', $n); @chmod(rtrim(sys_get_temp_dir(), '/') . '/xa_tgb_name.txt', 0644); }
    exit;
}

if (strpos(xb_tok(), ':') === false) xa_back('tg_off');

/* ---------- Webhook ---------- */
if (isset($_GET['hook'])) {
    header('Content-Type: application/json');
    if (!hash_equals(xb_secret(), (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) { http_response_code(403); exit('{}'); }
    $u = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($u)) exit('{}');
    $T = [
        'uz' => ['ask' => "boost-top.com saytiga Telegram orqali kirishni tasdiqlaysizmi?\nQurilma: %s\n\nAgar tugmani o'zingiz bosmagan bo'lsangiz - tasdiqlamang.", 'yes' => '✅ Tasdiqlash', 'no' => '❌ Bekor qilish',
                 'ok' => "✅ Tasdiqlandi. Brauzerga qayting - sayt o'zi ochiladi.", 'cancel' => '❌ Bekor qilindi.', 'old' => "Kod eskirgan. Saytda «Telegram orqali kirish» ni qayta bosing.", 'hi' => "Kirish uchun boost-top.com saytida «Telegram orqali kirish» tugmasini bosing."],
        'ru' => ['ask' => "Подтвердить вход на boost-top.com через Telegram?\nУстройство: %s\n\nЕсли вы не нажимали кнопку входа - не подтверждайте.", 'yes' => '✅ Подтвердить', 'no' => '❌ Отмена',
                 'ok' => "✅ Подтверждено. Вернитесь в браузер - сайт откроется сам.", 'cancel' => '❌ Отменено.', 'old' => "Код устарел. Нажмите «Войти через Telegram» на сайте ещё раз.", 'hi' => "Чтобы войти, нажмите «Войти через Telegram» на сайте boost-top.com."],
        'en' => ['ask' => "Confirm signing in to boost-top.com with Telegram?\nDevice: %s\n\nIf you did not press the sign-in button, do not confirm.", 'yes' => '✅ Confirm', 'no' => '❌ Cancel',
                 'ok' => "✅ Confirmed. Go back to the browser - the site will open by itself.", 'cancel' => '❌ Cancelled.', 'old' => "The code has expired. Press “Sign in with Telegram” on the site again.", 'hi' => "To sign in, press “Sign in with Telegram” on boost-top.com."],
    ];
    $pick = function ($from) use ($T) {
        $lc = strtolower(substr((string)($from['language_code'] ?? ''), 0, 2));
        return $T[isset($T[$lc]) ? $lc : 'ru'];
    };
    if (isset($u['message']['text'], $u['message']['from']['id']) && empty($u['message']['from']['is_bot'])) {
        $m = $u['message']; $t = $pick($m['from']); $chat = $m['chat']['id'] ?? $m['from']['id'];
        if (($m['chat']['type'] ?? '') !== 'private') exit('{}');
        if (preg_match('/^\/start\s+([a-f0-9]{32})\s*$/', (string)$m['text'], $mm)) {
            $d = xb_get($mm[1]);
            if (!$d || time() - (int)$d['t'] > XB_TTL || !empty($d['done'])) { xb_api('sendMessage', ['chat_id' => $chat, 'text' => $t['old']]); exit('{}'); }
            xb_api('sendMessage', ['chat_id' => $chat, 'text' => sprintf($t['ask'], (string)($d['dev'] ?? '?')),
                'reply_markup' => ['inline_keyboard' => [[['text' => $t['yes'], 'callback_data' => 'y' . $mm[1]], ['text' => $t['no'], 'callback_data' => 'n' . $mm[1]]]]]]);
        } else {
            xb_api('sendMessage', ['chat_id' => $chat, 'text' => $t['hi']]);
        }
        exit('{}');
    }
    if (isset($u['callback_query']['data'], $u['callback_query']['from']['id'])) {
        $q = $u['callback_query']; $f = $q['from']; $t = $pick($f);
        $res = $t['old'];
        if (preg_match('/^([yn])([a-f0-9]{32})$/', (string)$q['data'], $mm) && empty($f['is_bot'])) {
            $d = xb_get($mm[2]);
            if ($d && time() - (int)$d['t'] <= XB_TTL && empty($d['done']) && empty($d['id'])) {
                if ($mm[1] === 'y') {
                    $d['id'] = (string)(int)$f['id']; $d['un'] = (string)($f['username'] ?? '');
                    $d['nm'] = trim((string)($f['first_name'] ?? '') . ' ' . (string)($f['last_name'] ?? ''));
                    $res = $t['ok'];
                } else { $d['no'] = 1; $res = $t['cancel']; }
                xb_put($mm[2], $d);
            }
        }
        xb_api('answerCallbackQuery', ['callback_query_id' => $q['id']]);
        if (isset($q['message']['chat']['id'], $q['message']['message_id']))
            xb_api('editMessageText', ['chat_id' => $q['message']['chat']['id'], 'message_id' => $q['message']['message_id'], 'text' => $res]);
        exit('{}');
    }
    exit('{}');
}

xa_session();

/* ---------- Holat ---------- */
if (isset($_GET['poll'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    $k = (string)($_SESSION['xa_tgb'] ?? '');
    session_write_close();
    $d = $k !== '' ? xb_get($k) : null;
    $s = 'exp';
    if ($d && time() - (int)$d['t'] <= XB_TTL + 60) $s = !empty($d['no']) ? 'no' : (!empty($d['id']) ? 'ok' : 'wait');
    echo json_encode(['s' => $s]);
    exit;
}

/* ---------- Kirish ---------- */
if (isset($_GET['fin'])) {
    $k = (string)($_SESSION['xa_tgb'] ?? '');
    $d = $k !== '' ? xb_get($k) : null;
    if (!$d || empty($d['id']) || !empty($d['done']) || time() - (int)$d['t'] > XB_TTL + 60) xa_back(($d && !empty($d['no'])) ? 'tg_cancel' : 'tg_old');
    $d['done'] = 1; xb_put($k, $d); @unlink(xb_file($k));
    unset($_SESSION['xa_tgb']);
    $puid = (string)$d['id'];
    try {
        $found = xa_link_find('tg', $puid);
        $luid = xa_link_pending('tg');
        if ($luid) xa_convert($luid, 'tg', $puid, $found, '/xauth/link.php');
        if ($found) xa_login($found, 'tg');
        $uid = xa_create_user($d['un'] !== '' ? $d['un'] : 'tg' . $puid, (string)$d['nm'], '');
        xa_link_add('tg', $puid, $uid);
        xa_login($uid, 'tg');
    } catch (Throwable $e) {
        error_log('xauth tgbot: ' . $e->getMessage());
        xa_back('xa_err');
    }
    exit;
}

/* ---------- Sahifa ---------- */
$bot = xb_botname();
if ($bot === '') { header('Location: /xauth/tg.php?go=1&web=1'); exit; }
xb_gc();
$k = bin2hex(random_bytes(16));
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$os = preg_match('/Android/i', $ua) ? 'Android' : (preg_match('/iPhone|iPad|iOS/i', $ua) ? 'iPhone' : (preg_match('/Windows/i', $ua) ? 'Windows' : (preg_match('/Mac OS/i', $ua) ? 'Mac' : (preg_match('/Linux/i', $ua) ? 'Linux' : '?'))));
$br = preg_match('/YaBrowser/i', $ua) ? 'Yandex' : (preg_match('/OPR\//', $ua) ? 'Opera' : (preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/Firefox|FxiOS/', $ua) ? 'Firefox' : (preg_match('/CriOS|Chrome/', $ua) ? 'Chrome' : (preg_match('/Safari/', $ua) ? 'Safari' : '')))));
xb_put($k, ['t' => time(), 'dev' => trim($os . ' · ' . $br, ' ·'), 'ip' => xa_ip()]);
$_SESSION['xa_tgb'] = $k;
session_write_close();

$l = xb_lang();
$S = [
    'uz' => ['t' => 'Telegram orqali kirish', 'd' => "Pastdagi tugmani bosing - Telegram ochiladi. U yerda <b>Start</b>, keyin <b>✅ Tasdiqlash</b> ni bosing va shu sahifaga qayting.", 'b' => "Telegram'ni ochish", 'w' => 'Tasdiq kutilmoqda…', 'ok' => 'Tasdiqlandi, kirilmoqda…',
             'exp' => "Vaqt tugadi. Qayta urinib ko'ring.", 'no' => 'Bekor qilindi.', 'r' => 'Qayta urinish', 'alt' => 'Telefon raqami orqali kirish', 'back' => 'Orqaga'],
    'ru' => ['t' => 'Вход через Telegram', 'd' => "Нажмите кнопку ниже - откроется Telegram. Там нажмите <b>Start</b>, затем <b>✅ Подтвердить</b> и вернитесь на эту страницу.", 'b' => 'Открыть Telegram', 'w' => 'Ждём подтверждения…', 'ok' => 'Подтверждено, входим…',
             'exp' => 'Время истекло. Попробуйте ещё раз.', 'no' => 'Отменено.', 'r' => 'Попробовать снова', 'alt' => 'Войти по номеру телефона', 'back' => 'Назад'],
    'en' => ['t' => 'Sign in with Telegram', 'd' => "Tap the button below - Telegram will open. Tap <b>Start</b>, then <b>✅ Confirm</b>, and come back to this page.", 'b' => 'Open Telegram', 'w' => 'Waiting for confirmation…', 'ok' => 'Confirmed, signing in…',
             'exp' => 'Time is up. Please try again.', 'no' => 'Cancelled.', 'r' => 'Try again', 'alt' => 'Sign in with phone number', 'back' => 'Back'],
][$l];
$link = 'https://t.me/' . rawurlencode($bot) . '?start=' . $k;
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
?><!doctype html>
<html lang="<?= $h($l) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= $h($S['t']) ?> - BOOST TOP</title>
<style>
:root{--bg:#0b0f1a;--card:#121a2b;--fg:#e8edf7;--mut:#93a0b8;--ac:#2aabee;--bd:#24304a}
@media (prefers-color-scheme:light){:root{--bg:#f3f6fb;--card:#fff;--fg:#111827;--mut:#5b6476;--bd:#dbe2ee}}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--bg);color:var(--fg);font:16px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;padding:20px max(16px,env(safe-area-inset-left))}
.c{width:100%;max-width:420px;background:var(--card);border:1px solid var(--bd);border-radius:20px;padding:28px 22px;text-align:center}
.i{width:64px;height:64px;margin:0 auto 14px;border-radius:50%;background:var(--ac);display:flex;align-items:center;justify-content:center}
h1{font-size:21px;margin:0 0 10px}p{margin:0 0 20px;color:var(--mut)}p b{color:var(--fg)}
.b{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;padding:15px;border-radius:14px;background:var(--ac);color:#fff;font-weight:700;font-size:17px;text-decoration:none;border:0}
.s{margin:18px 0 0;font-size:14px;color:var(--mut);min-height:21px}.s.ok{color:#22c55e}.s.er{color:#ef4444}
.sp{display:inline-block;width:12px;height:12px;border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:r 1s linear infinite;vertical-align:-1px;margin-right:6px}
@keyframes r{to{transform:rotate(360deg)}}
.l{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:22px;font-size:14px}.l a{color:var(--mut)}
</style></head><body>
<div class="c">
  <div class="i"><svg width="34" height="34" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M21.9 4.3 18.7 19.4c-.2 1.1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.3-5 9.1-8.2c.4-.4-.1-.6-.6-.2L6.2 13.1l-4.8-1.5c-1-.3-1.1-1 .2-1.5L20.5 3c.9-.3 1.6.2 1.4 1.3z"/></svg></div>
  <h1><?= $h($S['t']) ?></h1>
  <p><?= $S['d'] ?></p>
  <a class="b" id="go" href="<?= $h($link) ?>" rel="noopener"><?= $h($S['b']) ?></a>
  <div class="s" id="st"></div>
  <div class="l"><a href="/account/auth/"><?= $h($S['back']) ?></a><a href="/xauth/tg.php?go=1&amp;web=1"><?= $h($S['alt']) ?></a></div>
</div>
<script>
(function(){var st=document.getElementById('st'),go=document.getElementById('go'),T=<?= json_encode(['w' => $S['w'], 'ok' => $S['ok'], 'exp' => $S['exp'], 'no' => $S['no'], 'r' => $S['r']], JSON_UNESCAPED_UNICODE) ?>,n=0,done=0,timer;
function set(c,t,sp){st.className='s '+c;st.innerHTML=(sp?'<span class="sp"></span>':'')+t}
function again(){go.textContent=T.r;go.href='/xauth/tgbot.php?go=1';go.removeAttribute('rel')}
go.addEventListener('click',function(){if(go.getAttribute('href').indexOf('t.me/')>0){set('',T.w,1);if(!timer)poll()}});
function poll(){timer=1;if(done)return;var x=new XMLHttpRequest();x.open('GET','/xauth/tgbot.php?poll=1&_='+Date.now());x.onload=function(){var s='';try{s=JSON.parse(x.responseText).s}catch(e){}
 if(s==='ok'){done=1;set('ok',T.ok,1);location.replace('/xauth/tgbot.php?fin=1');return}
 if(s==='no'){done=1;set('er',T.no);again();return}
 if(s==='exp'){done=1;set('er',T.exp);again();return}
 if(++n<200)setTimeout(poll,document.hidden?3000:1500)};x.onerror=function(){setTimeout(poll,3000)};x.send()}
document.addEventListener('visibilitychange',function(){if(!document.hidden&&timer&&!done){n=Math.min(n,150);}});
setTimeout(function(){if(!timer)poll()},1500);
})();
</script>
</body></html>
