<?php
/* boost-top: monitoringdagi hamma serverlarning onlaynini 5 daqiqada bir yozib boradi (faqat CLI, cron).
 * Shunda kartochkadagi 24 soatlik grafik har soat to'la bo'ladi - avval nuqta faqat kimdir
 * kartochkani ochganda yozilardi, hech kim ochmagan soatlar bo'sh qolardi.
 * cron: /etc/cron.d/boosttop_srvtick */
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 404 Not Found'); exit; }
error_reporting(0);
require __DIR__ . '/srvlib.php';
$f = dirname(__DIR__) . '/engine_cache/sitemap_servers.json';
if (!is_file($f)) $f = sys_get_temp_dir() . '/boosttop_sitemap_servers.json';
$list = @json_decode((string)@file_get_contents($f), true);
if (!is_array($list) || empty($list['servers'])) exit(1);
$n = 0; $t0 = time();
foreach ($list['servers'] as $a) {
    if (bt_srv_addr($a) === null) continue;
    bt_srv_get($a, false);
    $n++;
    if (time() - $t0 > 240) break;   // keyingi cron bilan ustma-ust tushmasin
}
echo date('H:i') . " ok=$n\n";
