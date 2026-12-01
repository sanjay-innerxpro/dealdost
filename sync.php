<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config.php')) { http_response_code(503); exit('Not installed.'); }
define('DEALNEST_BOOTSTRAPPED', true);
require __DIR__ . '/config.php';
require __DIR__ . '/common.php';
$provided = PHP_SAPI === 'cli' ? (string)($argv[1] ?? '') : (string)($_GET['key'] ?? '');
if ($provided === '' || !hash_equals(sync_secret(), $provided)) { http_response_code(403); exit('Forbidden.'); }
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$items = load_products(); $updated = 0; $failed = 0;
foreach ($items as &$item) {
    if (empty($item['active']) || empty($item['offers'])) continue;
    foreach (['Amazon','Flipkart'] as $store) {
        $offer = $item['offers'][$store] ?? null;
        if (!$offer || empty($offer['source_url'])) continue;
        try {
            $fresh = fetch_retailer_offer($store, (string)$offer['source_url']);
            $item['offers'][$store] = array_merge($offer, $fresh, ['checked_at'=>date(DATE_ATOM)]);
            if (empty($item['image']) && !empty($fresh['image'])) $item['image'] = $fresh['image'];
            if (empty($item['features']) && !empty($fresh['features'])) $item['features'] = $fresh['features'];
            $updated++;
        } catch (Throwable $e) { $failed++; }
        usleep(150000);
    }
}
unset($item);
$saved = save_products($items);
http_response_code($saved ? 200 : 500);
echo json_encode(['ok'=>$saved,'updated'=>$updated,'failed'=>$failed,'checked_at'=>date(DATE_ATOM)]);
