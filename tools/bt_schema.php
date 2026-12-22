<?php
/* boost-top bazasi tuzilishi (faqat o'qiydi). Ishlatish: php bt_schema.php /.../boost-top.com
   Foydalanuvchi qatorlari va parol/kalitga o'xshash ustunlar chiqarilmaydi. */
$R = isset($argv[1]) ? rtrim($argv[1], '/') : '.';
require $R . '/xauth/lib.php';
$db = xa_db();
$bad = '/pass|pwd|hash|token|secret|key|salt|mail|phone|ip|rcon|session|remember|cookie|card|purse|wallet/i';
$tabs = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo "== Jadvallar (" . count($tabs) . ")\n";
foreach ($tabs as $t) { $n = $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(); echo "$t ($n)\n"; }
foreach ($tabs as $t) {
    if (!preg_match('/serv|top|vip|boost|pay|balan|order|tarif|price|service|user|money|trans|log|setting|config|place|banner/i', $t)) continue;
    echo "\n== $t: ustunlar\n";
    $cols = $db->query("SHOW COLUMNS FROM `$t`")->fetchAll();
    foreach ($cols as $c) echo "  " . $c['Field'] . " " . $c['Type'] . ($c['Key'] ? " [" . $c['Key'] . "]" : "") . "\n";
    if (preg_match('/user|log|trans|pay|order/i', $t)) continue;           /* odamlarga oid qatorlar chiqmaydi */
    $n = $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(); if ($n > 60) continue;
    $keep = array(); foreach ($cols as $c) if (!preg_match($bad, $c['Field'])) $keep[] = '`' . $c['Field'] . '`';
    if (!$keep) continue;
    echo "-- qatorlar (" . $n . ", maxfiy ustunlarsiz)\n";
    foreach ($db->query("SELECT " . implode(',', $keep) . " FROM `$t` LIMIT 25") as $r) {
        foreach ($r as $k => $v) if (is_string($v) && strlen($v) > 80) $r[$k] = substr($v, 0, 80) . '…';
        echo "  " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
