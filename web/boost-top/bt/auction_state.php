<?php
/* boost-top: faol TOP auksionlari holati (tepadagi lenta uchun). Faqat o'qiydi.
   nDirect auksion sahifalarini (/auction/N/) o'qib, 15 s keshlaydi.
   Javob: {"ok":1,"list":[{"pos":3,"sum":400,"left":512,"leader":"...","url":"/auction/3/"}]} */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=10');
$POS  = 10;                                                 /* TOP joylar soni */
$PAT  = getenv('BT_AUC_PAT') ?: '/auction/%d/';             /* sahifa manzili namunasi */
$BASE = getenv('BT_AUC_BASE') ?: ('https://' . (isset($_SERVER['HTTP_HOST']) && preg_match('/^[a-z0-9.\-]+$/i', $_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'boost-top.com'));
$TTL  = 15;
$cf = sys_get_temp_dir() . '/bt_auction_state.json';
function bt_fresh($cf, $TTL) { if (!is_file($cf)) return false; $age = time() - filemtime($cf); $off = strpos((string)@file_get_contents($cf, false, null, 0, 64), '"off":1') !== false; return $age < ($off ? 300 : $TTL); }   /* auksion o'chiq (hamma sahifa 404) - 5 daqiqada bir tekshiradi */
if (bt_fresh($cf, $TTL)) { readfile($cf); exit; }
$lk = @fopen($cf . '.lock', 'c'); if ($lk) flock($lk, LOCK_EX);
if (bt_fresh($cf, $TTL)) { readfile($cf); exit; }

function bt_dt($s) { if (preg_match('~(\d{2})\.(\d{2})\.(\d{4})\s+(\d{1,2}):(\d{2})(?::(\d{2}))?~', $s, $m)) return gmmktime((int)$m[4], (int)$m[5], isset($m[6]) ? (int)$m[6] : 0, (int)$m[2], (int)$m[1], (int)$m[3]); return 0; }
function bt_parse($html, $pos, $url) {
    if (!$html || stripos($html, 'id="auctionSum"') === false) return null;
    if (preg_match('~<h1[^>]*>(.*?)</h1>~is', $html, $h) && mb_stripos(strip_tags($h[1]), 'отключен') !== false) return null;
    $now = 0; if (preg_match('~Текущее время:\s*(?:<br\s*/?>)?\s*([^<]+)~u', $html, $m)) $now = bt_dt($m[1]);
    $end = 0; if (preg_match_all('~Время окончания аукциона:</b>\s*([^<]+)~u', $html, $mm)) foreach ($mm[1] as $v) { $t = bt_dt($v); if ($t) { $end = $t; break; } }
    if (!$now || !$end) return null;
    $left = $end - $now; if ($left <= 0) return null;
    $sum = 0; if (preg_match('~id="auctionSum"[^>]*data-sum="([\d.]+)"~', $html, $m)) $sum = (float)$m[1];
    $start = 0; if (preg_match('~Начальная ставка:</b>\s*([\d.]+)~u', $html, $m)) $start = (float)$m[1];
    $lead = ''; if (preg_match('~Претендент на место:</b>\s*<a[^>]*>(.*?)</a>~isu', $html, $m)) $lead = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
    return array('pos' => $pos, 'sum' => $sum, 'start' => $start, 'left' => $left, 'leader' => mb_substr($lead, 0, 80), 'url' => $url);
}
$mh = curl_multi_init(); $hs = array();
for ($i = 1; $i <= $POS; $i++) {
    $u = sprintf($PAT, $i); $c = curl_init($BASE . $u);
    curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => 0, CURLOPT_USERAGENT => 'bt-auction-state'));
    curl_multi_add_handle($mh, $c); $hs[$i] = array($c, $u);
}
do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1); } while ($run && $st == CURLM_OK);
$list = array(); $n404 = 0;
foreach ($hs as $i => $p) {
    $code = curl_getinfo($p[0], CURLINFO_HTTP_CODE); if ($code == 404) $n404++;
    if ($code == 200) { $r = bt_parse(curl_multi_getcontent($p[0]), $i, $p[1]); if ($r) $list[] = $r; }
    curl_multi_remove_handle($mh, $p[0]); curl_close($p[0]);
}
curl_multi_close($mh);
usort($list, function ($a, $b) { return $a['left'] - $b['left']; });
$out = json_encode(array('ok' => 1, 'off' => ($n404 == $POS ? 1 : 0), 't' => time(), 'list' => $list), JSON_UNESCAPED_UNICODE);
@file_put_contents($cf . '.tmp', $out); @rename($cf . '.tmp', $cf);
if ($lk) { flock($lk, LOCK_UN); fclose($lk); }
echo $out;
