<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
define('DEALNEST_BOOTSTRAPPED', true);
require __DIR__ . '/config.php';
require __DIR__ . '/common.php';
$rows = load_products();
$hasDemo = false;
foreach ($rows as $row) if (!empty($row['active']) && !empty($row['demo'])) $hasDemo = true;
$products = current_products();
$json = json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$html = (string)file_get_contents(__DIR__ . '/template.html');
$html = str_replace('<span class="demo-chip">DEMO OFFERS</span>', '<span class="demo-chip">' . ($hasDemo ? 'SAMPLE OFFERS' : 'CURATED PICKS') . '</span>', $html);
$html = str_replace('Prices shown are sample data for this demo. Always confirm the final price and availability at the store.', 'Prices and availability can change. Confirm the current details with the retailer.', $html);
$html = str_replace('Demo experience · Sample prices · Not affiliated with Amazon, Flipkart or listed retailers.', 'Some links may earn DealNest a commission at no extra cost to you. Retailer names and marks belong to their respective owners.', $html);
$html = str_replace('<a href="mailto:hello@dealnest.in">Contact</a>', '<a href="mailto:hello@dealnest.in">Contact</a><a href="admin.php">Manage catalog</a>', $html);
$html = str_replace('<script src="./app.js" defer></script>', '<script>window.DEALNEST_PRODUCTS=' . ($json ?: '[]') . ';</script><script src="./app.js" defer></script>', $html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
