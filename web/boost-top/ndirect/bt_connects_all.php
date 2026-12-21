<?php
/* Ro'yxat sahifasida konnektlar (bugun / kecha) HAMMAGA ko'rinishi uchun.
 * NDirect connects moduli ro'yxatda faqat kirgan foydalanuvchining o'z serverlarini beradi.
 * Bu qo'shimcha sahifadagi barcha serverlar uchun modulning o'z "getModalConnectsServer" javobini
 * (har bir server sahifasida hammaga chiqadigan javob) bitta so'rovda yig'adi va 2 daqiqa saqlaydi.
 * actions.php dagi ob_start(...) qatoridan oldin: require __DIR__ . '/bt_connects_all.php'; */
if (!isset($_POST['action']) || $_POST['action'] !== 'btConnectsAll') return;

header('Content-Type: application/json');
$raw = isset($_POST['addresses']) ? (string) $_POST['addresses'] : '';
$list = array();
foreach (explode(',', $raw) as $a) {
    $a = trim($a);
    if (preg_match('~^[a-z0-9.\-]{3,64}:\d{2,5}$~i', $a) && !in_array($a, $list, true)) $list[] = $a;
    if (count($list) >= 80) break;
}
$dir = __DIR__ . '/../owner_cache';
if (!is_dir($dir)) { @mkdir($dir, 0755, true); @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
$out = array(); $need = array();
foreach ($list as $a) {
    $f = $dir . '/cn_' . sha1($a) . '.json';
    if (is_file($f) && time() - filemtime($f) < 120) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (is_array($j)) { $out[$a] = $j; continue; }
    }
    $need[] = $a;
}
if ($need) {
    $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('~[^a-z0-9.\-:]~i', '', $_SERVER['HTTP_HOST']) : 'boost-top.com';
    $base = getenv('BT_CN_BASE') ? getenv('BT_CN_BASE') : 'https://' . $host;
    $mh = curl_multi_init(); $hs = array();
    foreach ($need as $a) {
        $ch = curl_init($base . '/NDirectModules/connects/ajax/actions.php');
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => array('action' => 'getModalConnectsServer', 'address' => $a),
            CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => array('User-Agent: Mozilla/5.0 (bt-connects)', 'Accept: application/json'),
        ));
        curl_multi_add_handle($mh, $ch); $hs[$a] = $ch;
    }
    do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1); } while ($run && $st == CURLM_OK);
    foreach ($hs as $a => $ch) {
        $r = json_decode((string) curl_multi_getcontent($ch), true);
        curl_multi_remove_handle($mh, $ch); curl_close($ch);
        if (is_array($r) && !empty($r['status']) && isset($r['data']['stats'])) {
            $out[$a] = $r['data'];
            @file_put_contents($dir . '/cn_' . sha1($a) . '.json', json_encode($r['data']));
        }
    }
    curl_multi_close($mh);
}
exit(json_encode(array('status' => 1, 'data' => (object) $out, 'message' => 'Коннектов нет.')));
