<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
define('DEALNEST_BOOTSTRAPPED', true);
require __DIR__ . '/config.php';
require __DIR__ . '/common.php';
$products = current_products();
$json = json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$html = (string)file_get_contents(__DIR__ . '/template.html');
$statusLabel = $products ? 'LIVE RETAILER PRICES' : 'ADD YOUR FIRST DEAL';
$html = str_replace('<span class="demo-chip">LIVE RETAILER PRICES</span>', '<span class="demo-chip">' . $statusLabel . '</span>', $html);
$html = str_replace('<a href="mailto:hello@dealnest.in">Contact</a>', '<a href="mailto:hello@dealnest.in">Contact</a><a href="admin.php">Manage catalog</a>', $html);
$html = str_replace('<script src="./app.js" defer></script>', '<script>window.DEALNEST_PRODUCTS=' . ($json ?: '[]') . ';</script><script src="./app.js" defer></script>', $html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
