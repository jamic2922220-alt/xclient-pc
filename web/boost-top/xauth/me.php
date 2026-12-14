<?php
/* Joriy foydalanuvchi: kirganmi va qaysi xizmatlar ulangan (faqat ha/yo'q) */
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$out = ['logged' => false, 'tg' => false, 'google' => false, 'tg_on' => false, 'g_on' => false];
try {
    $c = xa_cfg();
    $out['tg_on'] = strpos((string)($c['tg_token'] ?? ''), ':') !== false;
    $out['g_on'] = ($c['g_id'] ?? '') !== '' && ($c['g_secret'] ?? '') !== '';
    $me = xa_current_user();
    if ($me) {
        $out['logged'] = true;
        $s = xa_db()->prepare('SELECT provider FROM xauth_links WHERE user_id = ?');
        $s->execute([$me]);
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $p) { if ($p === 'tg') $out['tg'] = true; if ($p === 'google') $out['google'] = true; }
    }
} catch (Throwable $e) { error_log('xauth me: ' . $e->getMessage()); }
echo json_encode($out);
