<?php
/* X CLIENT: kunlik tekshiruv (faqat o'qiydi). Ishlatish: php xc_stats.php /.../mmb/xc_data */
$D = isset($argv[1]) ? rtrim($argv[1], '/') : '.';
$G = "<?php exit; ?>\n";
date_default_timezone_set('Asia/Tashkent');
function rdj($f) { global $G; $s = @file_get_contents($f); return $s ? json_decode(substr($s, strlen($G)), true) : array(); }
$now = time();

echo "=== Kunlar: ochilish / muammolar (kompyuter soni) ===\n";
$keys = array('netmon', 'hitch', 'game_crash', 'start_fail', 'proc_fail', 'join_fail', 'join_stuck', 'menu_wd', 'menu_lite', 'classic', 'classic_back', 'tb_fix', 'pman_fix', 'mob_join', 'mob_rc', 'mob_crash', 'mob_anr', 'mob_lowmem', 'upd_fail', 'safe_mode', 'autover', 'tls12_on', 'rl_busy', 'relay', 'demo_bar');
for ($i = 0; $i < 7; $i++) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $p = rdj("$D/probs/$d.php"); $dd = rdj("$D/daily/$d.php");
    $o = array(); foreach ($keys as $k) if (!empty($p[$k])) $o[] = "$k=" . count($p[$k]);
    echo "$d launch=" . (isset($dd['d']) ? count($dd['d']) : 0) . " mob=" . (isset($dd['m']) ? count($dd['m']) : 0) . " | " . implode(' ', $o) . "\n";
}

echo "\n=== Launcher versiyalari (24 soat) ===\n";
$ver = array(); $cr = array();
foreach ((array)glob("$D/dev/*.php") as $f) {
    $o = rdj($f); if (!$o) continue;
    if (isset($o['seen']) && $now - $o['seen'] < 86400) { $v = isset($o['ver']) ? $o['ver'] : '?'; $ver[$v] = (isset($ver[$v]) ? $ver[$v] : 0) + 1; }
    if (!empty($o['cr']['t']) && $now - $o['cr']['t'] < 2 * 86400) $cr[] = array($o['cr']['t'], isset($o['ver']) ? $o['ver'] : '', $o['cr']);
}
arsort($ver); $n = 0; $tot = array_sum($ver); foreach ($ver as $v => $c) { if ($n++ > 8) break; echo "$v: $c (" . ($tot ? round($c * 100 / $tot) : 0) . "%)\n"; }
echo "jami 24 soatda: $tot kompyuter\n";

echo "\n=== netmon (lag aniqlagich, oxirgilari) ===\n";
$px = rdj("$D/probs_x.php");
$agg = array('ok' => 0, 'lan' => 0, 'isp' => 0, 'srv' => 0, 'band' => 0, 'lag' => 0, 'wfix' => 0, 'gpup1' => 0, 'n' => 0); $gpus = array();
foreach ($px as $r) if ($r['k'] === 'netmon') {
    $agg['n']++;
    foreach (array('ok', 'lan', 'isp', 'srv', 'band', 'lag') as $k) if (preg_match('/\b' . $k . '=(\d+)/', $r['x'], $m)) $agg[$k] += (int)$m[1];
    if (preg_match('/wfix=([1-9])/', $r['x'])) $agg['wfix']++;
    if (preg_match('/gpup=1/', $r['x'])) $agg['gpup1']++;
    if (preg_match('/gpu=([^;]*?)(?:\s+\w+=|$)/', $r['x'], $m) && $m[1] !== '') $gpus[] = $m[1];
}
echo json_encode($agg) . "\nGPU: " . implode(' | ', array_slice(array_unique($gpus), 0, 10)) . "\n";

echo "\n=== Boshqa tafsilotlar (oxirgi 2 kun) ===\n";
foreach ($px as $r) {
    if ($now - $r['t'] > 2 * 86400 || in_array($r['k'], array('netmon', 'mob_lite', 'mob_scope', 'menu_lite'), true)) continue;
    echo date('m-d H:i', $r['t']) . " " . $r['k'] . " n=" . (isset($r['n']) ? $r['n'] : 1) . " v=" . $r['v'] . " " . substr($r['x'], 0, 260) . "\n";
}

echo "\n=== O'yin yiqilishlari (2 kun) ===\n";
usort($cr, function ($a, $b) { return $b[0] - $a[0]; });
foreach (array_slice($cr, 0, 12) as $c) echo date('m-d H:i', $c[0]) . " v=" . $c[1] . " " . substr(json_encode($c[2], JSON_UNESCAPED_UNICODE), 0, 220) . "\n";

echo "\n=== Menyu JS xatolari (2 kun) ===\n";
$js = rdj("$D/jserr.php"); usort($js, function ($a, $b) { return $b['last'] - $a['last']; });
foreach ($js as $e) if ($now - $e['last'] < 2 * 86400) echo date('m-d H:i', $e['last']) . " n=" . $e['n'] . " ver=" . $e['ver'] . " " . $e['src'] . ":" . $e['line'] . " " . substr($e['msg'], 0, 140) . "\n";

echo "\n=== Lag aniqlagich fayllari (nm/) ===\n";
$nm = (array)glob("$D/nm/*.php"); $fresh = 0; $v = array();
foreach ($nm as $f) if ($now - filemtime($f) < 86400) { $fresh++; $o = @file_get_contents($f); if (preg_match('/v=(\w+)/', (string)$o, $m)) $v[$m[1]] = (isset($v[$m[1]]) ? $v[$m[1]] : 0) + 1; }
echo "jami=" . count($nm) . " 24s=" . $fresh . " " . json_encode($v) . "\n";
