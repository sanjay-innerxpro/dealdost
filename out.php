<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
define('DEALNEST_BOOTSTRAPPED', true);
require __DIR__ . '/config.php';
require __DIR__ . '/common.php';
$id = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['product'] ?? '')));
$store = (string)($_GET['store'] ?? '');
$allowedStores = ['Amazon', 'Flipkart', 'Croma'];
if (!$id || !in_array($store, $allowedStores, true)) { http_response_code(400); echo 'Invalid product or store.'; exit; }
$product = null;
foreach (load_products() as $row) if (($row['id'] ?? '') === $id && !empty($row['active'])) { $product = $row; break; }
if (!$product || empty($product['offers'][$store])) { http_response_code(404); echo 'This offer is no longer available.'; exit; }
$offer = $product['offers'][$store];
$destination = trim((string)($offer['url'] ?? ''));
if (!safe_http_url($destination)) $destination = store_search_url($store, (string)$product['name']);
if (is_file(CLICKS_FILE)) {
    $fp = fopen(CLICKS_FILE, 'ab');
    if ($fp) { flock($fp, LOCK_EX); fputcsv($fp, [gmdate('c'), $id, $store]); flock($fp, LOCK_UN); fclose($fp); }
}
header('Cache-Control: no-store');
header('Location: ' . $destination, true, 302);
exit;
