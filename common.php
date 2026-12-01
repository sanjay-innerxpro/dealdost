<?php
declare(strict_types=1);

if (!defined('DEALNEST_BOOTSTRAPPED')) { http_response_code(404); exit; }

const DATA_DIR = __DIR__ . '/data';
const PRODUCTS_FILE = DATA_DIR . '/products.json';
const CLICKS_FILE = DATA_DIR . '/clicks.csv';

function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function load_products(): array {
    if (!is_file(PRODUCTS_FILE)) return [];
    $rows = json_decode((string)file_get_contents(PRODUCTS_FILE), true);
    return is_array($rows) ? $rows : [];
}
function save_products(array $rows): bool {
    $json = json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $json !== false && file_put_contents(PRODUCTS_FILE, $json . "\n", LOCK_EX) !== false;
}
function current_products(): array {
    $out = [];
    foreach (load_products() as $p) {
        if (empty($p['active'])) continue;
        $stores = [];
        foreach (($p['offers'] ?? []) as $store => $offer) {
            if (!empty($offer['price']) && (float)$offer['price'] > 0) $stores[$store] = (int)$offer['price'];
        }
        if (!$stores) continue;
        $best = min($stores);
        $out[] = [
            'id' => (string)$p['id'], 'name' => (string)$p['name'], 'brand' => (string)$p['brand'],
            'category' => (string)$p['category'], 'type' => (string)$p['type'], 'color' => (string)$p['color'],
            'price' => $best, 'mrp' => (int)$p['mrp'],
            'discount' => max(0, (int)round((1 - $best / max(1, (int)$p['mrp'])) * 100)),
            'rating' => (float)$p['rating'], 'reviews' => (string)$p['reviews'], 'stores' => $stores,
            'features' => (array)$p['features'], 'search' => strtolower($p['name'] . ' ' . $p['brand'] . ' ' . $p['category']),
        ];
    }
    return $out;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}
function csrf_ok(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}
function require_admin(): void {
    if (empty($_SESSION['admin'])) { header('Location: admin.php'); exit; }
}
function redirect(string $where): never { header('Location: ' . $where); exit; }
function store_search_url(string $store, string $name): string {
    $q = rawurlencode($name);
    return match ($store) {
        'Amazon' => "https://www.amazon.in/s?k={$q}",
        'Flipkart' => "https://www.flipkart.com/search?q={$q}",
        'Croma' => "https://www.croma.com/searchB?q={$q}%3Arelevance",
        default => '',
    };
}
function safe_http_url(string $url): bool { return filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true); }
