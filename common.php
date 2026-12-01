<?php
declare(strict_types=1);

if (!defined('DEALNEST_BOOTSTRAPPED')) { http_response_code(404); exit; }

const DATA_DIR = __DIR__ . '/data';
const PRODUCTS_FILE = DATA_DIR . '/products.json';
const CLICKS_FILE = DATA_DIR . '/clicks.csv';
const API_SETTINGS_FILE = DATA_DIR . '/api-settings.json';
const AMAZON_TOKEN_FILE = DATA_DIR . '/amazon-token.json';
const SYNC_SECRET_FILE = DATA_DIR . '/sync-secret';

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
        if (empty($p['active']) || !empty($p['demo'])) continue;
        $stores = [];
        foreach (($p['offers'] ?? []) as $store => $offer) {
            $checkedAt = strtotime((string)($offer['checked_at'] ?? ''));
            if (!empty($offer['price']) && (float)$offer['price'] > 0 && !empty($offer['in_stock']) && $checkedAt && $checkedAt >= time() - 86400) $stores[$store] = (int)$offer['price'];
        }
        if (!$stores) continue;
        $best = min($stores);
        $checked = array_filter(array_map(fn($offer) => $offer['checked_at'] ?? null, (array)($p['offers'] ?? [])));
        $out[] = [
            'id' => (string)$p['id'], 'name' => (string)$p['name'], 'brand' => (string)$p['brand'],
            'category' => (string)$p['category'], 'type' => (string)$p['type'], 'color' => (string)$p['color'],
            'image' => (string)($p['image'] ?? ''), 'price' => $best, 'mrp' => (int)($p['mrp'] ?? $best),
            'discount' => max(0, (int)round((1 - $best / max(1, (int)($p['mrp'] ?? $best))) * 100)),
            'rating' => (float)($p['rating'] ?? 0), 'reviews' => (string)($p['reviews'] ?? ''), 'stores' => $stores,
            'features' => (array)($p['features'] ?? []), 'checkedAt' => $checked ? max($checked) : '',
            'search' => strtolower($p['name'] . ' ' . $p['brand'] . ' ' . $p['category']),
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
        default => '',
    };
}
function safe_http_url(string $url): bool { return filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true); }

function api_settings(): array {
    if (!is_file(API_SETTINGS_FILE)) return [];
    $settings = json_decode((string)file_get_contents(API_SETTINGS_FILE), true);
    return is_array($settings) ? $settings : [];
}
function save_api_settings(array $settings): bool {
    $json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false || file_put_contents(API_SETTINGS_FILE, $json . "\n", LOCK_EX) === false) return false;
    @chmod(API_SETTINGS_FILE, 0600);
    @unlink(AMAZON_TOKEN_FILE);
    return true;
}
function sync_secret(): string {
    if (is_file(SYNC_SECRET_FILE)) return trim((string)file_get_contents(SYNC_SECRET_FILE));
    $secret = bin2hex(random_bytes(32));
    $fp = @fopen(SYNC_SECRET_FILE, 'x');
    if ($fp) { fwrite($fp, $secret); fclose($fp); @chmod(SYNC_SECRET_FILE, 0600); }
    return is_file(SYNC_SECRET_FILE) ? trim((string)file_get_contents(SYNC_SECRET_FILE)) : $secret;
}
function retailer_url_id(string $store, string $url): string {
    if (!safe_http_url($url)) throw new RuntimeException("Enter a valid {$store} product URL.");
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $query = [];
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
    $path = (string)parse_url($url, PHP_URL_PATH);
    if ($store === 'Amazon') {
        if (!in_array($host, ['amazon.in','www.amazon.in'], true)) throw new RuntimeException('Use the full product URL from Amazon.in. Short links and other marketplaces are not supported.');
        if (preg_match('~/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?]|$)~i', $path, $m)) return strtoupper($m[1]);
        throw new RuntimeException('Could not find the ASIN in that Amazon URL. Paste the full /dp/ product link.');
    }
    if ($store === 'Flipkart') {
        if (!in_array($host, ['flipkart.com','www.flipkart.com','dl.flipkart.com'], true)) throw new RuntimeException('Use a Flipkart product URL.');
        $pid = (string)($query['pid'] ?? $query['PID'] ?? '');
        if ($pid !== '' && preg_match('/^[A-Z0-9]+$/i', $pid)) return strtoupper($pid);
        throw new RuntimeException('Could not find the product ID (pid) in that Flipkart URL. Paste the full product link.');
    }
    throw new RuntimeException('Live product lookup is available for Amazon.in and Flipkart only.');
}
function http_json(string $url, array $headers = [], ?array $body = null): array {
    if (!function_exists('curl_init')) throw new RuntimeException('The hosting account needs the PHP cURL extension enabled.');
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>20, CURLOPT_HTTPHEADER=>$headers];
    if ($body !== null) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES); }
    curl_setopt_array($ch, $opts);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($response === false) throw new RuntimeException('Retailer API request failed: ' . ($curlError ?: 'network error'));
    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded)) throw new RuntimeException("Retailer API returned an unreadable response (HTTP {$status}).");
    if ($status < 200 || $status >= 300) {
        $detail = $decoded['message'] ?? $decoded['errors'][0]['message'] ?? $decoded['errors'][0]['Message'] ?? "HTTP {$status}";
        throw new RuntimeException('Retailer API error: ' . mb_substr((string)$detail, 0, 220));
    }
    return $decoded;
}
function amazon_token(array $settings): string {
    if (is_file(AMAZON_TOKEN_FILE)) {
        $cached = json_decode((string)file_get_contents(AMAZON_TOKEN_FILE), true);
        if (is_array($cached) && !empty($cached['token']) && (int)($cached['expires_at'] ?? 0) > time() + 60) return (string)$cached['token'];
    }
    $clientId = trim((string)($settings['amazon_client_id'] ?? ''));
    $clientSecret = trim((string)($settings['amazon_client_secret'] ?? ''));
    if ($clientId === '' || $clientSecret === '' || trim((string)($settings['amazon_partner_tag'] ?? '')) === '') throw new RuntimeException('Set up Amazon Creators API credentials in Retailer API settings first.');
    $token = http_json('https://api.amazon.co.uk/auth/o2/token', ['Content-Type: application/json'], ['grant_type'=>'client_credentials','client_id'=>$clientId,'client_secret'=>$clientSecret,'scope'=>'creatorsapi::default']);
    if (empty($token['access_token'])) throw new RuntimeException('Amazon did not return an access token. Check the Creators API credentials.');
    $cache = ['token'=>$token['access_token'],'expires_at'=>time() + (int)($token['expires_in'] ?? 3600)];
    file_put_contents(AMAZON_TOKEN_FILE, json_encode($cache), LOCK_EX); @chmod(AMAZON_TOKEN_FILE, 0600);
    return (string)$cache['token'];
}
function fetch_amazon_offer(string $url, array $settings): array {
    $asin = retailer_url_id('Amazon', $url);
    $tag = trim((string)($settings['amazon_partner_tag'] ?? ''));
    $data = http_json('https://creatorsapi.amazon/catalog/v1/getItems', ['Authorization: Bearer ' . amazon_token($settings),'Content-Type: application/json','x-marketplace: www.amazon.in'], [
        'itemIds'=>[$asin], 'itemIdType'=>'ASIN', 'marketplace'=>'www.amazon.in', 'partnerTag'=>$tag,
        'resources'=>['itemInfo.title','itemInfo.byLineInfo','itemInfo.features','images.primary.large','offersV2.listings.price','offersV2.listings.availability'],
    ]);
    $items = $data['itemsResult']['items'] ?? $data['itemResults']['items'] ?? [];
    $item = null; foreach ($items as $candidate) if (strtoupper((string)($candidate['asin'] ?? '')) === $asin) $item = $candidate;
    if (!$item) {
        $detail = $data['errors'][0]['message'] ?? 'Product was not returned. Confirm API access and the ASIN.';
        throw new RuntimeException('Amazon lookup failed: ' . mb_substr((string)$detail, 0, 180));
    }
    $listings = $item['offersV2']['listings'] ?? [];
    usort($listings, fn($a,$b) => ((int)!empty($b['isBuyBoxWinner'])) <=> ((int)!empty($a['isBuyBoxWinner'])));
    $listing = $listings[0] ?? null;
    $price = (float)($listing['price']['money']['amount'] ?? 0);
    if ($price <= 0) throw new RuntimeException('Amazon API returned product details but no current offer price.');
    $mrp = (float)($listing['price']['savingBasis']['money']['amount'] ?? $price);
    $title = (string)($item['itemInfo']['title']['displayValue'] ?? '');
    $brand = (string)($item['itemInfo']['byLineInfo']['brand']['displayValue'] ?? '');
    $features = [];
    foreach (array_slice((array)($item['itemInfo']['features']['displayValues'] ?? []), 0, 6) as $i=>$value) $features['Feature ' . ($i+1)] = (string)$value;
    return ['retailer_id'=>$asin,'name'=>$title ?: $asin,'brand'=>$brand ?: 'Amazon','price'=>(int)round($price),'mrp'=>(int)round(max($price,$mrp)),'url'=>'https://www.amazon.in/dp/' . $asin . '?tag=' . rawurlencode($tag),'image'=>(string)($item['images']['primary']['large']['url'] ?? ''),'features'=>$features,'in_stock'=>($listing['availability']['type'] ?? '') !== 'OUTOFSTOCK'];
}
function fetch_flipkart_offer(string $url, array $settings): array {
    $pid = retailer_url_id('Flipkart', $url);
    $affiliateId = trim((string)($settings['flipkart_affiliate_id'] ?? ''));
    $token = trim((string)($settings['flipkart_api_token'] ?? ''));
    if ($affiliateId === '' || $token === '') throw new RuntimeException('Set up Flipkart Affiliate API credentials in Retailer API settings first.');
    $data = http_json('https://affiliate-api.flipkart.net/affiliate/1.0/product.json?id=' . rawurlencode($pid), ['Fk-Affiliate-Id: ' . $affiliateId,'Fk-Affiliate-Token: ' . $token,'Accept: application/json']);
    $base = $data['productBaseInfoV1'] ?? [];
    if (!$base) throw new RuntimeException('Flipkart did not return product data. Check the product ID and affiliate API access.');
    $price = (float)($base['flipkartSpecialPrice']['amount'] ?? $base['flipkartSellingPrice']['amount'] ?? 0);
    if ($price <= 0) throw new RuntimeException('Flipkart API returned product details but no current price.');
    $mrp = (float)($base['maximumRetailPrice']['amount'] ?? $price);
    $imageUrls = (array)($base['imageUrls'] ?? []);
    $image = (string)($imageUrls['400x400'] ?? $imageUrls['800x800'] ?? $imageUrls['275x275'] ?? (reset($imageUrls) ?: ''));
    $features = [];
    foreach (array_slice((array)($data['categorySpecificInfoV1']['keySpecs'] ?? []),0,6) as $i=>$value) $features['Feature ' . ($i+1)] = (string)$value;
    $affiliateUrl = html_entity_decode((string)($base['productUrl'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return ['retailer_id'=>$pid,'name'=>(string)($base['title'] ?? $pid),'brand'=>(string)($base['productBrand'] ?? 'Flipkart'),'price'=>(int)round($price),'mrp'=>(int)round(max($price,$mrp)),'url'=>$affiliateUrl ?: $url,'image'=>preg_replace('~^http://~i','https://',$image),'features'=>$features,'in_stock'=>($base['inStock'] ?? true) !== false];
}
function fetch_retailer_offer(string $store, string $url): array {
    $settings = api_settings();
    if ($store === 'Amazon') return fetch_amazon_offer($url, $settings);
    if ($store === 'Flipkart') return fetch_flipkart_offer($url, $settings);
    throw new RuntimeException('Automatic price lookup is available for Amazon.in and Flipkart.');
}
function infer_category(string $title, string $brand = ''): string {
    $s = strtolower($title . ' ' . $brand);
    if (preg_match('/headphone|earbud|speaker|soundbar|audio|airpod/', $s)) return 'Audio';
    if (preg_match('/shoe|sneaker|shirt|dress|fashion|watch|bag/', $s)) return 'Fashion';
    if (preg_match('/air fryer|kettle|vacuum|mixer|furniture|home|cookware/', $s)) return 'Home';
    if (preg_match('/fitness|treadmill|dumbbell|yoga|smart band|smartwatch/', $s)) return 'Fitness';
    return 'Electronics';
}
function infer_art_type(string $title): string {
    $s = strtolower($title);
    foreach (['headphones','airfryer','earbuds','watch','speaker','laptop','kettle','shoe','vacuum','band','camera','tablet','phone'] as $type) {
        $needle = $type === 'airfryer' ? 'air fryer' : $type;
        if (str_contains($s, $needle)) return $type;
    }
    return 'phone';
}
function product_slug(string $title): string {
    $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i','-', iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$title)), '-'));
    return $slug ?: 'product-' . bin2hex(random_bytes(3));
}
