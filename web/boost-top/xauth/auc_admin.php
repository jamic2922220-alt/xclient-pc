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
        } elseif ($act === 'given' && $id) {
            $db->prepare('UPDATE bt_auc SET given = 1 WHERE id = ? AND status = 1')->execute([$id]);
            $msg = 'Belgilandi: TOP berildi.';
        }
    }
}
$rows = $db->query('SELECT a.*, u.login FROM bt_auc a LEFT JOIN users u ON u.id = a.lead_uid ORDER BY a.id DESC LIMIT 50')->fetchAll();
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$now = time();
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
<script>setTimeout(function(){ if(!document.querySelector('input:focus')) location.reload(); }, 30000);</script>
</body></html>
