<?php
/* boost-top: TOP auksioni - admin sahifasi (faqat is_admin=1 akkauntlar).
   Auksion boshlash, bekor qilish (yetakchiga pul qaytadi), g'olibga TOP berilganini belgilash. */
declare(strict_types=1);
require __DIR__ . '/auc.php';

header('Cache-Control: no-store');
date_default_timezone_set('Europe/Moscow');   /* sayt vaqti (UTC+3) */
header('X-Frame-Options: DENY');
$me = auc_user(xa_current_user());
if (!auc_is_admin($me)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit("Faqat admin uchun. Avval saytga admin akkaunt bilan kiring.\n"); }
try { auc_finalize(); } catch (Throwable $e) { error_log('bt auc fin: ' . $e->getMessage()); }
$db = xa_db(); $msg = '';
$csrf = auc_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { $msg = 'Xato: sahifani yangilang.'; }
    else {
        $act = (string)($_POST['act'] ?? ''); $id = (int)($_POST['id'] ?? 0);
        if ($act === 'start') {
            $pos = max(1, min(20, (int)($_POST['pos'] ?? 1)));
            $delay = max(0, min(1440, (int)($_POST['delay'] ?? 0)));
            $dur = max(1, min(120, (int)($_POST['dur'] ?? 15)));
            $min = max(1, (float)($_POST['min'] ?? AUC_MIN));
            $test = !empty($_POST['test']) ? 1 : 0;
            $s = $db->prepare('SELECT COUNT(*) FROM bt_auc WHERE status = 0 AND pos = ?'); $s->execute([$pos]);
            if ((int)$s->fetchColumn() > 0) $msg = "TOP-$pos uchun auksion allaqachon bor.";
            else {
                $st = time() + $delay * 60;
            $at = trim((string)($_POST['at'] ?? ''));          /* aniq boshlanish vaqti (joy tugaydigan vaqt) */
            if ($at !== '') { $t = strtotime($at); if ($t && $t > time() - 60 && $t < time() + 30 * 86400) $st = $t; }
                $db->prepare('INSERT INTO bt_auc (pos, start_at, end_at, min_sum, test, created_by, created) VALUES (?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$pos, $st, $st + $dur * 60, $min, $test, (int)$me['id'], time()]);
                $msg = "TOP-$pos auksioni qo'shildi" . ($test ? ' (TEST - faqat adminlarga ko\'rinadi)' : '') . '.';
            }
        } elseif ($act === 'cancel' && $id) {
            $db->beginTransaction();
            $s = $db->prepare('SELECT * FROM bt_auc WHERE id = ? FOR UPDATE'); $s->execute([$id]); $a = $s->fetch();
            if ($a && (int)$a['status'] === 0) {
                if ((int)$a['lead_uid']) {
                    $db->prepare('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?')->execute([(float)$a['lead_sum'], (int)$a['lead_uid']]);
                    $db->prepare('UPDATE bt_auc_bid SET refunded = 1 WHERE auc_id = ? AND uid = ? AND refunded = 0')->execute([$id, (int)$a['lead_uid']]);
                }
                $db->prepare('UPDATE bt_auc SET status = 2 WHERE id = ?')->execute([$id]);
                $msg = 'Auksion bekor qilindi' . ((int)$a['lead_uid'] ? ", yetakchiga {$a['lead_sum']} ₽ qaytarildi." : '.');
            }
            $db->commit();
        } elseif ($act === 'refund' && $id) {   /* tugagan auksion: TOP berib bo'lmasa, g'olibga pulni qaytarish */
            $db->beginTransaction();
            $s = $db->prepare('SELECT * FROM bt_auc WHERE id = ? FOR UPDATE'); $s->execute([$id]); $a = $s->fetch();
            if ($a && (int)$a['status'] === 1 && (int)$a['lead_uid'] && !(int)$a['given']) {
                $db->prepare('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?')->execute([(float)$a['lead_sum'], (int)$a['lead_uid']]);
                $db->prepare('UPDATE bt_auc_bid SET refunded = 1 WHERE auc_id = ? AND uid = ? AND refunded = 0')->execute([$id, (int)$a['lead_uid']]);
                $db->prepare('UPDATE bt_auc SET status = 2 WHERE id = ?')->execute([$id]);
                $msg = "G'olibga {$a['lead_sum']} ₽ qaytarildi.";
            }
            $db->commit();
        } elseif ($act === 'bid_del' && !empty($_POST['bid'])) {
            $bid = (int)$_POST['bid'];
            $bu = $db->prepare('SELECT uid, srv FROM bt_auc_bid WHERE id = ?'); $bu->execute([$bid]); $bu = $bu->fetch();
            $msg = auc_bid_remove($bid);
            if ($bu && !empty($_POST['ban']) && auc_ban_ok()) {
                $db->prepare("INSERT IGNORE INTO bt_auc_ban (kind, val, note, by_uid, created) VALUES ('u', ?, ?, ?, ?)")->execute([(string)$bu['uid'], 'taklif bekor qilindi', (int)$me['id'], time()]);
                $msg .= ' Akkaunt qora ro\'yxatga qo\'shildi.';
            }
        } elseif ($act === 'ban_add' && auc_ban_ok()) {
            $kind = ($_POST['kind'] ?? '') === 's' ? 's' : 'u'; $val = trim((string)($_POST['val'] ?? '')); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 180);
            if ($kind === 's') { if (!preg_match('~^(\d{1,3}\.){3}\d{1,3}:\d{2,5}$~', $val)) $msg = 'Server manzili IP:port ko\'rinishida bo\'lsin.'; }
            else {
                $q = $db->prepare('SELECT id, login FROM users WHERE ' . (ctype_digit($val) ? 'id = ?' : 'login = ?')); $q->execute([$val]); $u = $q->fetch();
                if (!$u) $msg = 'Bunday akkaunt topilmadi.'; elseif (auc_is_admin(auc_user((int)$u['id']))) $msg = 'Adminni bloklab bo\'lmaydi.'; else $val = (string)$u['id'];
            }
            if ($msg === '') {
                $db->prepare('INSERT INTO bt_auc_ban (kind, val, note, by_uid, created) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE note = VALUES(note)')->execute([$kind, $val, $note, (int)$me['id'], time()]);
                $msg = 'Qora ro\'yxatga qo\'shildi. Endi auksionda taklif bera olmaydi (oldingi takliflari o\'z holicha qoladi).';
            }
        } elseif ($act === 'ban_del' && auc_ban_ok()) {
            $db->prepare('DELETE FROM bt_auc_ban WHERE kind = ? AND val = ?')->execute([($_POST['kind'] ?? '') === 's' ? 's' : 'u', (string)($_POST['val'] ?? '')]);
            $msg = 'Qora ro\'yxatdan olib tashlandi.';
        } elseif ($act === 'given' && $id) {
            $db->prepare('UPDATE bt_auc SET given = 1 WHERE id = ? AND status = 1')->execute([$id]);
            $msg = 'Belgilandi: TOP berildi.';
        }
    }
}
$rows = $db->query('SELECT a.*, u.login FROM bt_auc a LEFT JOIN users u ON u.id = a.lead_uid ORDER BY a.id DESC LIMIT 50')->fetchAll();
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$now = time();
/* statistika (test auksionlarsiz; daromad = tugagan va bekor qilinmagan auksionlar g'olib summasi) */
$S = $db->query("SELECT COUNT(*) n, COALESCE(SUM(lead_sum),0) rev, COALESCE(AVG(lead_sum),0) av, COALESCE(MAX(lead_sum),0) mx, COALESCE(SUM(nbids),0) nb FROM bt_auc WHERE test = 0 AND status = 1 AND nbids > 0")->fetch();
$S['users'] = (int)$db->query("SELECT COUNT(DISTINCT b.uid) FROM bt_auc_bid b JOIN bt_auc a ON a.id = b.auc_id WHERE a.test = 0 AND b.refunded <> 3")->fetchColumn();
$S['srv'] = (int)$db->query("SELECT COUNT(DISTINCT b.srv) FROM bt_auc_bid b JOIN bt_auc a ON a.id = b.auc_id WHERE a.test = 0 AND b.refunded <> 3")->fetchColumn();
$S['cancel'] = (int)$db->query("SELECT COUNT(*) FROM bt_auc WHERE test = 0 AND status = 2")->fetchColumn();
$S['given'] = (int)$db->query("SELECT COUNT(*) FROM bt_auc WHERE test = 0 AND status = 1 AND nbids > 0 AND given = 1")->fetchColumn();
$MON = []; for ($i = 11; $i >= 0; $i--) { $k = date('Y-m', strtotime(date('Y-m-01') . " -$i month")); $MON[$k] = ['n' => 0, 'rev' => 0.0, 'av' => 0.0]; }
$q = $db->query("SELECT end_at, lead_sum FROM bt_auc WHERE test = 0 AND status = 1 AND nbids > 0 AND end_at >= " . strtotime(date('Y-m-01') . ' -11 month'));
foreach ($q as $r) { $k = date('Y-m', (int)$r['end_at']); if (isset($MON[$k])) { $MON[$k]['n']++; $MON[$k]['rev'] += (float)$r['lead_sum']; } }
foreach ($MON as $k => $m) $MON[$k]['av'] = $m['n'] ? $m['rev'] / $m['n'] : 0;
$POS = $db->query("SELECT pos, COUNT(*) n, SUM(lead_sum) rev, AVG(lead_sum) av, MAX(lead_sum) mx, AVG(nbids) nb FROM bt_auc WHERE test = 0 AND status = 1 AND nbids > 0 GROUP BY pos ORDER BY pos")->fetchAll();
$LIVE = $db->query("SELECT b.*, u.login, a.pos, a.lead_uid FROM bt_auc_bid b JOIN bt_auc a ON a.id = b.auc_id LEFT JOIN users u ON u.id = b.uid WHERE a.status = 0 ORDER BY b.auc_id DESC, b.id DESC LIMIT 100")->fetchAll();
$BAN = auc_ban_ok() ? $db->query("SELECT x.*, u.login FROM bt_auc_ban x LEFT JOIN users u ON x.kind = 'u' AND u.id = x.val ORDER BY x.created DESC")->fetchAll() : null;
$rub = function ($v) { return number_format((float)$v, 0, '.', ' ') . ' ₽'; };
?><!doctype html><html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>TOP auksioni - admin</title>
<style>
body{margin:0;background:#0b1020;color:#e6ebf5;font:15px/1.5 system-ui,sans-serif;padding:20px max(16px,env(safe-area-inset-left))}
h1{font-size:22px;margin:0 0 14px}h2{font-size:17px;margin:24px 0 10px}
.box{background:#121a30;border:1px solid #24314f;border-radius:14px;padding:16px;max-width:1000px}
form.st{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}label{display:flex;flex-direction:column;gap:4px;font-size:13px;color:#9fb0cf}
input[type=datetime-local]{height:38px;border-radius:9px;border:1px solid #2c3b5e;background:#0b1020;color:#fff;padding:0 10px;font-size:15px;color-scheme:dark}
input[type=number]{width:110px;height:38px;border-radius:9px;border:1px solid #2c3b5e;background:#0b1020;color:#fff;padding:0 10px;font-size:15px}
label.ck{flex-direction:row;align-items:center;gap:8px;height:38px}
button{height:38px;border:0;border-radius:9px;padding:0 16px;font-weight:700;cursor:pointer;background:#3b82f6;color:#fff}
button.r{background:#b91c1c}button.g{background:#15803d}button.o{background:#a16207}
.msg{background:#14532d;border-radius:10px;padding:10px 14px;margin-bottom:14px;max-width:1000px}
.tw{overflow-x:auto;max-width:1000px}table{border-collapse:collapse;width:100%;min-width:760px}th,td{text-align:left;padding:8px;border-bottom:1px solid #24314f;font-size:14px;vertical-align:top}
th{color:#9fb0cf;font-size:12px;text-transform:uppercase;letter-spacing:.05em}.t{color:#fbbf24;font-weight:700}small{color:#9fb0cf}
td form{display:inline}td button{height:32px;padding:0 10px;font-size:13px;margin:2px 0}
p.h{color:#9fb0cf;max-width:1000px;font-size:14px}
.kp{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;max-width:1000px}
.kp div{background:#121a30;border:1px solid #24314f;border-radius:12px;padding:12px 14px}.kp b{display:block;font-size:22px;color:#fff}.kp span{font-size:12.5px;color:#9fb0cf}
.kp .g b{color:#4ade80}.kp .y b{color:#fbbf24}
.ch{display:flex;align-items:flex-end;gap:6px;height:190px;padding:14px 12px 0;max-width:1000px;background:#121a30;border:1px solid #24314f;border-radius:14px;overflow-x:auto}
.ch .c{flex:1 0 52px;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;gap:4px}
.ch .c i{display:block;width:70%;min-height:2px;border-radius:6px 6px 0 0;background:linear-gradient(180deg,#f59e0b,#dc2626)}
.ch .c em{font-style:normal;font-size:11px;color:#fff;white-space:nowrap}.ch .c small{font-size:11px;padding-bottom:8px;white-space:nowrap}
.bar{display:inline-block;height:8px;border-radius:4px;background:linear-gradient(90deg,#22c55e,#3b82f6);vertical-align:middle;margin-right:6px}
select,input[type=text]{height:38px;border-radius:9px;border:1px solid #2c3b5e;background:#0b1020;color:#fff;padding:0 10px;font-size:15px}
tr.rm td{opacity:.45;text-decoration:line-through}tr.ld td{background:rgba(251,191,36,.07)}
</style></head><body>
<h1>⚡ TOP auksioni</h1>
<?php if ($msg) echo '<div class="msg">' . $e($msg) . '</div>'; ?>
<div class="box"><form method="post" class="st">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="start">
<label>TOP joy №<input type="number" name="pos" min="1" max="20" value="1" required></label>
<label>Boshlanish vaqti (Moskva vaqti, bo'sh = hozir)<input type="datetime-local" name="at"></label>
<input type="hidden" name="delay" value="0">
<label>Davomiyligi (daqiqa)<input type="number" name="dur" min="1" max="120" value="15"></label>
<label>Eng kam narx (₽)<input type="number" name="min" min="1" step="1" value="<?= AUC_MIN ?>"></label>
<label class="ck"><input type="checkbox" name="test" value="1" checked> Test (faqat adminlar ko'radi)</label>
<button>Auksionni boshlash</button></form></div>
<p class="h">Taymer birinchi taklif kelganda boshlanadi (davomiylik, odatda 15 daqiqa); taklif bo'lmasa auksion tugamaydi, kutib turadi. Har keyingi taklif +2 daqiqa qo'shadi. Taklif summasi balansdan darrov yechiladi, taklifi oshirilgan odamga qaytadi. Auksion tugagach g'olib serverga admin panelda (Серверы → услуги) TOP joyni <?= AUC_DAYS ?> kunga bering va bu yerda "TOP berildi" ni bosing.</p>
<h2>TOP joylar (avto-auksion: <?= is_file(__DIR__ . '/auc_auto_off.txt') ? "o'chirilgan" : (auc_cdir() === '' ? "ishlamayapti - kesh papkasi yo'q" : 'yoqilgan') ?>)</h2>
<?php $SL = auc_slots(false); ?><div class="tw"><table><tr><th>Joy</th><th>Server</th><th>Bo'shaydi</th></tr>
<?php foreach (($SL['list'] ?? []) as $x): ?><tr><td>TOP-<?= (int)$x['pos'] ?></td><td><?= !empty($x['free']) ? "<b>Bo'sh</b>" : $e(($x['name'] ?? '') . ' (' . ($x['srv'] ?? '') . ')') ?></td><td><?= !empty($x['exp']) ? date('d.m.Y H:i', (int)$x['exp']) : '—' ?></td></tr>
<?php endforeach; if (empty($SL['list'])): ?><tr><td colspan="3">Ma'lumot hali yig'ilmagan (sayt ochilgach 5 daqiqada paydo bo'ladi)</td></tr><?php endif; ?></table></div>
<p style="opacity:.75;font-size:13px">Band joy muddati tugashiga 2 soat qolganda auksion o'zi yaratiladi (boshlanishi = tugash vaqti). Egasi uzaytirsa va taklif bo'lmasa, boshlanish suriladi. Bo'sh joylar uchun auksionni yuqoridagi forma orqali qo'lda boshlang.</p>
<h2>🔴 Jonli auksionlardagi takliflar</h2>
<p class="h">Xato yoki firibgar taklifni bekor qilish mumkin. Yetakchi taklif bekor qilinsa: egasiga butun summa qaytadi, oldingi eng katta taklif (balansi yetsa) yana yetakchi bo'ladi va undan o'sha summa yechiladi; hech kim qolmasa auksion yana birinchi taklifni kutadi. Oshirib ketilgan taklif faqat tarixdan olib tashlanadi (puli avval qaytgan).</p>
<div class="tw"><table><tr><th>Auksion</th><th>Vaqt</th><th>Akkaunt</th><th>Server</th><th>Taklif</th><th>Holat</th><th></th></tr>
<?php foreach ($LIVE as $b): $r = (int)$b['refunded']; $isLead = $r === 0 && (int)$b['uid'] === (int)$b['lead_uid']; ?>
<tr class="<?= $r === 3 ? 'rm' : ($isLead ? 'ld' : '') ?>"><td>#<?= (int)$b['auc_id'] ?> · TOP-<?= (int)$b['pos'] ?></td><td><small><?= date('d.m H:i:s', (int)$b['t']) ?></small></td><td><?= $e($b['login']) ?> <small>(ID <?= (int)$b['uid'] ?>)</small></td>
<td><?= $e($b['srv_name']) ?><br><small><?= $e($b['srv']) ?></small></td><td><?= $rub($b['sum']) ?></td>
<td><?= $r === 3 ? 'Bekor qilingan' : ($isLead ? '<span class="t">👑 Yetakchi</span>' : ($r === 2 ? "<small>yetakchining oldingi taklifi</small>" : '<small>oshirib ketilgan, puli qaytgan</small>')) ?></td>
<td><?php if ($r === 1 || $isLead): ?><form method="post" onsubmit="return this.querySelector('[name=ok]').checked"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="bid_del"><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>">
<label class="ck" style="height:auto"><input type="checkbox" name="ok"> tasdiq</label><?php if ($BAN !== null): ?><label class="ck" style="height:auto"><input type="checkbox" name="ban" value="1"> + bloklash</label><?php endif; ?><button class="r">Taklifni bekor qilish</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$LIVE) echo '<tr><td colspan="7"><small>Hozir jonli auksionda taklif yo\'q</small></td></tr>'; ?></table></div>

<h2>⛔ Qora ro'yxat</h2>
<?php if ($BAN === null): ?><p class="h">Qora ro'yxat jadvali (bt_auc_ban) hali yaratilmagan - serverda root buyrug'ini ishga tushiring.</p>
<?php else: ?><div class="box"><form method="post" class="st"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="ban_add">
<label>Turi<select name="kind"><option value="u">Akkaunt (login yoki ID)</option><option value="s">Server (IP:port)</option></select></label>
<label>Login / ID / IP:port<input type="text" name="val" required maxlength="64"></label><label>Sabab (ixtiyoriy)<input type="text" name="note" maxlength="180"></label>
<button class="r">Bloklash</button></form></div>
<div class="tw" style="margin-top:10px"><table><tr><th>Turi</th><th>Kim</th><th>Sabab</th><th>Qachon</th><th></th></tr>
<?php foreach ($BAN as $x): ?><tr><td><?= $x['kind'] === 's' ? 'Server' : 'Akkaunt' ?></td><td><?= $x['kind'] === 's' ? $e($x['val']) : $e($x['login'] ?? '?') . ' <small>(ID ' . $e($x['val']) . ')</small>' ?></td><td><small><?= $e($x['note']) ?></small></td><td><small><?= date('d.m.Y H:i', (int)$x['created']) ?></small></td>
<td><form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="ban_del"><input type="hidden" name="kind" value="<?= $e($x['kind']) ?>"><input type="hidden" name="val" value="<?= $e($x['val']) ?>"><button class="g">Blokdan chiqarish</button></form></td></tr>
<?php endforeach; if (!$BAN) echo '<tr><td colspan="5"><small>Ro\'yxat bo\'sh</small></td></tr>'; ?></table></div><?php endif; ?>

<h2>📊 Daromad statistikasi <small>(test auksionlarsiz)</small></h2>
<div class="kp"><div class="g"><b><?= $rub($S['rev']) ?></b><span>Jami daromad</span></div><div><b><?= (int)$S['n'] ?></b><span>Sotilgan joylar</span></div><div><b><?= $rub($S['av']) ?></b><span>O'rtacha narx</span></div>
<div class="y"><b><?= $rub($S['mx']) ?></b><span>Rekord narx</span></div><div><b><?= (int)$S['nb'] ?></b><span>Takliflar</span></div><div><b><?= (int)$S['users'] ?> / <?= (int)$S['srv'] ?></b><span>Qatnashchi akkaunt / server</span></div>
<div><b><?= (int)$S['given'] ?> / <?= (int)$S['n'] ?></b><span>TOP berilgan</span></div><div><b><?= (int)$S['cancel'] ?></b><span>Bekor qilingan</span></div></div>
<h2 style="font-size:15px">Oylar bo'yicha daromad (oxirgi 12 oy)</h2>
<?php $mx = max(1, max(array_column($MON, 'rev'))); $MN = ['01'=>'Yan','02'=>'Fev','03'=>'Mar','04'=>'Apr','05'=>'May','06'=>'Iyn','07'=>'Iyl','08'=>'Avg','09'=>'Sen','10'=>'Okt','11'=>'Noy','12'=>'Dek']; ?>
<div class="ch"><?php foreach ($MON as $k => $m): ?><div class="c" title="<?= $e($k . ': ' . $m['n'] . ' ta, ' . $rub($m['rev']) . ', o\'rtacha ' . $rub($m['av'])) ?>"><em><?= $m['rev'] ? $rub($m['rev']) : '' ?></em><i style="height:<?= round($m['rev'] / $mx * 130) ?>px"></i><small><?= $MN[substr($k, 5)] . ' ' . substr($k, 2, 2) ?><br><?= (int)$m['n'] ?> ta</small></div><?php endforeach; ?></div>
<h2 style="font-size:15px">TOP joylar bo'yicha</h2>
<?php $px = max(1, max(array_map(function ($r) { return (float)$r['rev']; }, $POS ?: [['rev' => 0]]))); ?>
<div class="tw"><table><tr><th>Joy</th><th>Sotilgan</th><th>Daromad</th><th>O'rtacha</th><th>Rekord</th><th>O'rtacha taklif soni</th></tr>
<?php foreach ($POS as $r): ?><tr><td>TOP-<?= (int)$r['pos'] ?></td><td><?= (int)$r['n'] ?></td><td><span class="bar" style="width:<?= round((float)$r['rev'] / $px * 120) ?>px"></span><?= $rub($r['rev']) ?></td><td><?= $rub($r['av']) ?></td><td><?= $rub($r['mx']) ?></td><td><?= number_format((float)$r['nb'], 1) ?></td></tr>
<?php endforeach; if (!$POS) echo '<tr><td colspan="6"><small>Hali sotilgan joy yo\'q</small></td></tr>'; ?></table></div>

<h2>Auksionlar</h2><div class="tw"><table><tr><th>#</th><th>Joy</th><th>Vaqt</th><th>Holat</th><th>Yetakchi / g'olib</th><th>Narx</th><th></th></tr>
<?php foreach ($rows as $a):
    $st = (int)$a['status']; $live = $st === 0 && (int)$a['start_at'] <= $now;
    $hol = $st === 2 ? 'Bekor qilingan' : ($st === 1 ? ((int)$a['given'] ? '✅ TOP berildi' : ((int)$a['lead_uid'] ? '<span class="t">⏳ TOP berish kerak</span>' : 'Taklif bo\'lmadi')) : ($live ? ((int)$a['nbids'] === 0 ? '🔴 Jonli: birinchi taklif kutilmoqda' : '🔴 Jonli: ' . gmdate('i:s', max(0, (int)$a['end_at'] - $now)) . ' qoldi') : 'Kutilmoqda: ' . ceil(((int)$a['start_at'] - $now) / 60) . ' daq'));
?>
<tr><td><?= (int)$a['id'] ?><?= (int)$a['test'] ? ' <small>test</small>' : '' ?></td><td>TOP-<?= (int)$a['pos'] ?></td>
<td><small><?= date('d.m H:i', (int)$a['start_at']) ?><?= (int)$a['nbids'] ? ' – ' . date('H:i', (int)$a['end_at']) : '' ?></small></td><td><?= $hol ?></td>
<td><?= (int)$a['lead_uid'] ? $e($a['lead_name']) . '<br><small>' . $e($a['lead_srv']) . ' · ' . $e($a['login']) . ' · ' . (int)$a['nbids'] . ' taklif</small>' : '—' ?></td>
<td><?= (int)$a['lead_uid'] ? $e($a['lead_sum']) . ' ₽' : '<small>min ' . $e($a['min_sum']) . '</small>' ?></td>
<td><?php if ($st === 0): ?><form method="post" onsubmit="return this.querySelector('[name=ok]').checked"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><label class="ck" style="height:auto"><input type="checkbox" name="ok"> tasdiq</label><button class="r">Bekor qilish</button></form>
<?php elseif ($st === 1 && (int)$a['lead_uid'] && !(int)$a['given']): ?><form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="given"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="g">TOP berildi</button></form>
<form method="post" onsubmit="return this.querySelector('[name=ok]').checked"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="refund"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><label class="ck" style="height:auto"><input type="checkbox" name="ok"> tasdiq</label><button class="o">Pulni qaytarish</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="7"><small>Hali auksion yo\'q</small></td></tr>'; ?>
</table></div>
<script>setInterval(function(){ if(document.querySelector('input:focus,select:focus,td input[type=checkbox]:checked') || [].some.call(document.querySelectorAll('input[type=text]'),function(i){return i.value;})) return; location.reload(); }, 30000);</script>
</body></html>
