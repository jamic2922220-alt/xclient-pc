<?php
/* boost-top: TOP joy auksioni (o'zimizniki).
   Qoidalar: 15 daqiqa, har taklif +2 daqiqa qo'shadi, eng kami 250 ₽, qadam +50/+100/+150/+200/+250,
   eng katta taklif yutadi, g'olib TOP joyni 1 kunga oladi (admin panelda qo'lda beriladi).
   Pul: taklif summasi balansdan darrov yechiladi; taklifi oshirib yuborilgan odamga to'liq qaytariladi.

   GET  ?state=1            -> faol/yaqin auksionlar + joriy foydalanuvchi (lenta va oyna uchun)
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
        ];
    }
    $out = ['ok' => 1, 'list' => $list, 'steps' => AUC_STEPS, 'days' => AUC_DAYS, 'ext' => AUC_EXT,
        'me' => $me ? ['logged' => 1, 'balance' => (float)$me['balance'], 'csrf' => auc_csrf(), 'admin' => $adm ? 1 : 0] : ['logged' => 0]];
    if ($me) {   /* oxirgi taklif qilgan serveri - qayta yozmasligi uchun */
        $s = xa_db()->prepare('SELECT srv FROM bt_auc_bid WHERE uid = ? ORDER BY id DESC LIMIT 1'); $s->execute([(int)$me['id']]);
        $out['me']['srv'] = (string)($s->fetchColumn() ?: '');
    }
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
        $q = xa_db()->query('SELECT b.auc_id, b.uid, b.srv, b.srv_name, b.sum, b.t, u.login FROM bt_auc_bid b LEFT JOIN users u ON u.id = b.uid WHERE b.auc_id IN (' . implode(',', $ids) . ') ORDER BY b.id DESC');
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
    $q = xa_db()->prepare('SELECT COUNT(DISTINCT b.uid) FROM bt_auc_bid b JOIN bt_auc a ON a.id = b.auc_id WHERE a.test = 0 AND b.t >= ?');
    $q->execute([$since]); $st['users'] = (int)$q->fetchColumn();
    $st['avg'] = $st['sold'] ? round($st['total'] / $st['sold'], 2) : 0;
    auc_out(['ok' => 1, 'now' => time(), 'list' => $list, 'stats' => $st]);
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
    if (($argv[1] ?? '') === 'setup') { auc_setup(); echo "OK: bt_auc, bt_auc_bid tayyor\n"; }
    return;
}
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'auc.php') return;   /* auc_admin.php ichidan ulanganda */
try { auc_finalize(); } catch (Throwable $e) { error_log('bt auc fin: ' . $e->getMessage()); auc_out(['ok' => 0, 'list' => []]); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bid') auc_bid();
if (isset($_GET['hist'])) auc_hist();
auc_state();
