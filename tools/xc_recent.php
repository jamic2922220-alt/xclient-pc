<?php
/* X CLIENT: oxirgi N soatdagi qotish/yiqilish hisobotlari (faqat o'qiydi).
   Ishlatish: php xc_recent.php /.../mmb/xc_data [soat=3] */
$D = isset($argv[1]) ? rtrim($argv[1], '/') : '.';
$H = isset($argv[2]) ? (float)$argv[2] : 3;
$G = "<?php exit; ?>\n";
date_default_timezone_set('Asia/Tashkent');
function rdj($f) { global $G; $s = @file_get_contents($f); return $s ? json_decode(substr($s, strlen($G)), true) : array(); }
function clean($s) { return preg_replace('/\b(pass|pwd|token|secret|key|rcon|mail|phone)\w*=[^ &|;]*/i', '$1=***', $s); }
$now = time(); $from = $now - $H * 3600;
echo "=== Oxirgi {$H} soat (" . date('H:i', $from) . " - " . date('H:i') . ") ===\n";

echo "\n--- Hisobotlar (probs_x) ---\n";
$px = rdj("$D/probs_x.php"); $cnt = array();
foreach ($px as $r) {
    if (!isset($r['t']) || $r['t'] < $from) continue;
    $cnt[$r['k']] = (isset($cnt[$r['k']]) ? $cnt[$r['k']] : 0) + 1;
    if (in_array($r['k'], array('menu_lite', 'mob_lite', 'mob_scope'), true)) continue;
    echo date('H:i:s', $r['t']) . " " . $r['k'] . " n=" . (isset($r['n']) ? $r['n'] : 1) . " v=" . (isset($r['v']) ? $r['v'] : '') . "\n   " . substr(clean(urldecode($r['x'])), 0, 900) . "\n";
}
echo "Jami: " . json_encode($cnt) . "\n";

echo "\n--- Bugungi muammolar soni (kompyuterlar) ---\n";
$p = rdj("$D/probs/" . date('Y-m-d') . ".php"); $o = array();
foreach ((array)$p as $k => $v) $o[] = "$k=" . count((array)$v);
echo implode(' ', $o) . "\n";

echo "\n--- Shu vaqtda faol kompyuterlar va yiqilishlar ---\n";
foreach ((array)glob("$D/dev/*.php") as $f) {
    $d = rdj($f); if (!$d || !isset($d['seen']) || $d['seen'] < $from) continue;
    $line = substr(basename($f, '.php'), 0, 8) . " v=" . (isset($d['ver']) ? $d['ver'] : '?') . " seen=" . date('H:i', $d['seen']);
    foreach (array('os', 'gpu', 'ram', 'cpu', 'fps', 'runs', 'days') as $k) if (isset($d[$k]) && !is_array($d[$k])) $line .= " $k=" . substr((string)$d[$k], 0, 60);
    if (!empty($d['cr']['t']) && $d['cr']['t'] >= $from) $line .= "\n   YIQILISH " . date('H:i:s', $d['cr']['t']) . " " . substr(clean(json_encode($d['cr'], JSON_UNESCAPED_UNICODE)), 0, 600);
    echo $line . "\n";
}

echo "\n--- Lag aniqlagich (nm/, oxirgi fayllar) ---\n";
$nm = (array)glob("$D/nm/*.php"); usort($nm, function ($a, $b) { return filemtime($b) - filemtime($a); });
foreach (array_slice($nm, 0, 6) as $f) { if (filemtime($f) < $from) break; $s = @file_get_contents($f); echo date('H:i:s', filemtime($f)) . " " . substr(clean(substr($s, strlen($G))), 0, 700) . "\n"; }

echo "\n--- Menyu JS xatolari ---\n";
foreach (rdj("$D/jserr.php") as $e) if (isset($e['last']) && $e['last'] >= $from) echo date('H:i', $e['last']) . " n=" . $e['n'] . " " . $e['src'] . ":" . $e['line'] . " " . substr($e['msg'], 0, 160) . "\n";
