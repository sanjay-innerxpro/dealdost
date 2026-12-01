<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config.php')) { header('Location: install.php'); exit; }
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','samesite'=>'Lax']);
session_start();
define('DEALNEST_BOOTSTRAPPED', true);
require __DIR__ . '/config.php';
require __DIR__ . '/common.php';

$message = '';
$error = '';
$stores = ['Amazon','Flipkart'];

if (isset($_GET['logout'])) { $_SESSION = []; session_destroy(); redirect('admin.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!csrf_ok()) $error = 'Refresh the page and try again.';
    elseif (password_verify((string)($_POST['password'] ?? ''), DEALNEST_ADMIN_HASH)) { session_regenerate_id(true); $_SESSION['admin'] = true; redirect('admin.php'); }
    else $error = 'That password did not match.';
}
$loggedIn = !empty($_SESSION['admin']);
if ($loggedIn && isset($_GET['export'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename=dealnest-products-backup.json');
    echo json_encode(load_products(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit;
}
if ($loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'login') {
    if (!csrf_ok()) $error = 'Your session expired. Refresh and try again.';
    elseif (($_POST['action'] ?? '') === 'save_api_settings') {
        $settings = api_settings();
        foreach (['amazon_client_id','amazon_client_secret','amazon_partner_tag','flipkart_affiliate_id','flipkart_api_token'] as $key) {
            $value = trim((string)($_POST[$key] ?? ''));
            if ($value !== '') $settings[$key] = $value;
            if (isset($_POST['clear_' . $key])) unset($settings[$key]);
        }
        if (isset($_POST['clear_amazon'])) foreach (['amazon_client_id','amazon_client_secret','amazon_partner_tag'] as $key) unset($settings[$key]);
        if (isset($_POST['clear_flipkart'])) foreach (['flipkart_affiliate_id','flipkart_api_token'] as $key) unset($settings[$key]);
        if (save_api_settings($settings)) $message = 'Retailer API settings saved securely on this hosting account.';
        else $error = 'Could not save API settings. Check write access to the protected data folder.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $id = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_POST['id'] ?? '')));
        $items = array_values(array_filter(load_products(), fn($p) => ($p['id'] ?? '') !== $id));
        if (save_products($items)) $message = 'Product removed from the catalog.';
        else $error = 'Could not save the catalog. Check write access to data/products.json.';
    } elseif (($_POST['action'] ?? '') === 'sync_all') {
        $items = load_products(); $updated = 0; $failures = [];
        foreach ($items as &$item) {
            if (empty($item['active'])) continue;
            foreach ($stores as $store) {
                $offer = $item['offers'][$store] ?? null;
                if (!$offer || empty($offer['source_url'])) continue;
                try {
                    $fresh = fetch_retailer_offer($store, (string)$offer['source_url']);
                    $item['offers'][$store] = array_merge($offer, $fresh, ['checked_at'=>date(DATE_ATOM)]);
                    $updated++;
                } catch (Throwable $e) { $failures[] = $store . ' · ' . ($item['name'] ?? $item['id']) . ': ' . $e->getMessage(); }
            }
        }
        unset($item);
        save_products($items);
        $message = "Price refresh finished: {$updated} retailer offer(s) updated.";
        if ($failures) $error = implode(' | ', array_slice($failures, 0, 4));
    } elseif (($_POST['action'] ?? '') === 'save_product') {
        $original = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_POST['original_id'] ?? '')));
        $items = load_products();
        $existing = null;
        foreach ($items as $row) if (($row['id'] ?? '') === $original && $original !== '') $existing = $row;
        $offers = (array)($existing['offers'] ?? []);
        $fetches = [];
        $errors = [];
        foreach ($stores as $store) {
            $url = trim((string)($_POST['link'][$store] ?? ''));
            if ($url === '') { unset($offers[$store]); continue; }
            try {
                $fresh = fetch_retailer_offer($store, $url);
                $fetches[$store] = $fresh;
                $offers[$store] = array_merge($fresh, ['source_url'=>$url,'checked_at'=>date(DATE_ATOM)]);
            } catch (Throwable $e) { $errors[] = $store . ': ' . $e->getMessage(); }
        }
        if (!$offers) $error = $errors ? implode(' ', $errors) : 'Paste at least one full Amazon.in or Flipkart product URL.';
        else {
            $primary = reset($fetches) ?: reset($offers);
            $name = (string)($fetches ? $primary['name'] : ($existing['name'] ?? ''));
            if ($name === '') $name = 'Product';
            $brand = (string)($fetches ? $primary['brand'] : ($existing['brand'] ?? ''));
            $id = $original ?: product_slug($name);
            if (!$original) {
                $candidate = $id; $suffix = 2;
                while (array_filter($items, fn($row) => ($row['id'] ?? '') === $id)) $id = $candidate . '-' . $suffix++;
            }
            $mrps = array_map(fn($offer) => (int)($offer['mrp'] ?? 0), $offers);
            $image = (string)($fetches ? ($primary['image'] ?? '') : ($existing['image'] ?? ''));
            if ($image === '') foreach ($offers as $offer) if (!empty($offer['image'])) { $image = $offer['image']; break; }
            $features = (array)($fetches ? ($primary['features'] ?? []) : ($existing['features'] ?? []));
            $item = [
                'id'=>$id, 'name'=>$name, 'brand'=>$brand ?: 'Retailer listing',
                'category'=>infer_category($name, $brand), 'type'=>infer_art_type($name), 'color'=>'#e8eee5',
                'mrp'=>$mrps ? max($mrps) : 0, 'rating'=>0, 'reviews'=>'', 'image'=>$image,
                'offers'=>$offers, 'features'=>$features, 'active'=>isset($_POST['active']), 'demo'=>false,
            ];
            if ($original) {
                foreach ($items as $index=>$row) if (($row['id'] ?? '') === $original) $items[$index] = $item;
            } else $items[] = $item;
            if (save_products($items)) {
                $message = 'Product details and current retailer prices fetched and saved.';
                if ($errors) $error = 'One link could not be refreshed: ' . implode(' ', $errors);
                $_GET['edit'] = $id;
            } else $error = 'Could not save the catalog. Check write access to data/products.json.';
        }
    }
}

$loggedIn = !empty($_SESSION['admin']);
if (!$loggedIn): ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DealNest Admin</title><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="admin.css"></head><body class="admin-body"><main class="login-card"><a class="brand" href="index.php"><span class="brand-mark">d<span>+</span></span><span>dealnest</span></a><h1>Welcome back.</h1><p>Sign in to manage products and retailer connections.</p><?php if($error):?><div class="notice error"><?=h($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="login"><label>Admin password<input type="password" name="password" autocomplete="current-password" required autofocus></label><button class="primary">Sign in</button></form><a class="back-link" href="index.php">Back to DealNest</a></main></body></html>
<?php exit; endif;

$items = load_products();
$editId = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['edit'] ?? '')));
$editing = null; foreach ($items as $p) if (($p['id'] ?? '') === $editId) $editing = $p;
$formOffers = (array)($editing['offers'] ?? []);
$settings = api_settings();
$clicks = [];
if (is_file(CLICKS_FILE) && ($fp=fopen(CLICKS_FILE,'rb'))) { fgetcsv($fp); while (($row=fgetcsv($fp)) !== false) if (count($row)>=3) { $key=$row[1].'|'.$row[2]; $clicks[$key]=($clicks[$key]??0)+1; } fclose($fp); }
$totalClicks = array_sum($clicks);
$activeProducts = count(array_filter($items, fn($p) => !empty($p['active']) && empty($p['demo'])));
$cronUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'your-domain.example') . '/sync.php?key=' . rawurlencode(sync_secret());
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manage DealNest</title><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="admin.css"></head><body class="admin-body">
<header class="admin-top"><a class="brand" href="index.php"><span class="brand-mark">d<span>+</span></span><span>dealnest</span></a><nav><a href="index.php" target="_blank">View store ↗</a><a href="admin.php?export=1">Download backup</a><a href="admin.php?logout=1">Sign out</a></nav></header>
<main class="admin-main"><div class="admin-heading"><div><div class="section-kicker">YOUR AFFILIATE STORE</div><h1>Catalog manager</h1><p>Paste retailer product links. DealNest fetches the product details and current prices through affiliate APIs.</p></div><a class="primary add-link" href="admin.php">＋ Add product</a></div>
<?php if($message):?><div class="notice success"><?=h($message)?></div><?php endif?><?php if($error):?><div class="notice error"><?=h($error)?></div><?php endif?>
<section class="stat-row"><article><span>Active products</span><b><?=$activeProducts?></b></article><article><span>Tracked store clicks</span><b><?=$totalClicks?></b></article><article><span>Retailer APIs</span><b><?=!empty($settings['amazon_client_id'])?'Amazon ✓':'Amazon ·'?> / <?=!empty($settings['flipkart_affiliate_id'])?'Flipkart ✓':'Flipkart ·'?></b></article></section>
<section class="panel api-panel"><div class="panel-head"><div><div class="section-kicker">ONE-TIME CONNECTION</div><h2>Retailer API settings</h2></div></div><p class="help">Keys are stored in the protected hosting data folder and never sent to the browser. Enter them here; don’t paste secrets into Git or chat.</p><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="save_api_settings"><div class="api-grid"><fieldset><legend>Amazon India · Creators API</legend><label>Client ID<input name="amazon_client_id" autocomplete="off" placeholder="<?=!empty($settings['amazon_client_id'])?'Saved · leave blank to keep':'Creators API client ID'?>"></label><label>Client secret<input type="password" name="amazon_client_secret" autocomplete="new-password" placeholder="<?=!empty($settings['amazon_client_secret'])?'Saved · leave blank to keep':'Creators API client secret'?>"></label><label>Partner tag<input name="amazon_partner_tag" autocomplete="off" placeholder="<?=!empty($settings['amazon_partner_tag'])?'Saved · leave blank to keep':'yourtag-21'?>"></label><label class="clear-keys"><input type="checkbox" name="clear_amazon"> Clear Amazon credentials</label></fieldset><fieldset><legend>Flipkart Affiliate API</legend><label>Affiliate ID<input name="flipkart_affiliate_id" autocomplete="off" placeholder="<?=!empty($settings['flipkart_affiliate_id'])?'Saved · leave blank to keep':'Affiliate tracking ID'?>"></label><label>API token<input type="password" name="flipkart_api_token" autocomplete="new-password" placeholder="<?=!empty($settings['flipkart_api_token'])?'Saved · leave blank to keep':'Affiliate API token'?>"></label><label class="clear-keys"><input type="checkbox" name="clear_flipkart"> Clear Flipkart credentials</label></fieldset></div><button class="primary">Save API settings</button></form><p class="api-note">Amazon price lookup requires active Creators API access. Flipkart requires an active affiliate ID and API token. Without credentials, a product link alone cannot provide an official current price.</p></section>
<div class="admin-columns"><section class="panel editor"><div class="panel-head"><div><div class="section-kicker"><?=$editing?'EDIT PRODUCT LINKS':'NEW PRODUCT'?></div><h2><?=$editing?'Refresh listing':'Add by product link'?></h2></div></div><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="save_product"><input type="hidden" name="original_id" value="<?=h($editing['id']??'')?>"><p class="help">Use the full product page URL (Amazon /dp/ link or Flipkart link with a <code>pid</code>). Prices, title, image and available specs are fetched from the retailer API. Add links from both stores for a side-by-side price comparison.</p>
<?php foreach($stores as $store):$offer=$formOffers[$store]??[];?><div class="offer-editor link-editor"><b><?=h($store)?></b><label>Product URL<input type="url" name="link[<?=h($store)?>]" value="<?=h($offer['source_url']??'')?>" placeholder="https://www.<?=strtolower($store)?>.in/..." inputmode="url"></label><?php if(!empty($offer['price'])):?><small class="current-api-price">Current API price: ₹<?=number_format((float)$offer['price'])?> · <?=!empty($offer['checked_at'])?'checked '.h(date('d M, H:i',strtotime($offer['checked_at']))):'not checked'?></small><?php endif?></div><?php endforeach?>
<label class="check-active"><input type="checkbox" name="active" <?=!$editing||!empty($editing['active'])?'checked':''?>> Show product when a current API price is available</label><button class="primary save-product">Fetch and save product</button></form></section>
<section class="panel catalog-panel"><div class="panel-head"><div><div class="section-kicker">CURRENT LISTINGS</div><h2>Your products <span class="count-pill"><?=count($items)?></span></h2></div><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="sync_all"><button class="secondary-button">Refresh prices now</button></form></div><?php if(!$items):?><p class="empty-admin">No products yet. Connect the APIs, then paste a product URL.</p><?php else:?><div class="catalog-list"><?php foreach(array_reverse($items) as $p):$best=null;foreach(($p['offers']??[]) as $st=>$offer)if(isset($offer['price'])&&(!$best||$offer['price']<$best['price']))$best=['store'=>$st,'price'=>$offer['price'],'checked_at'=>$offer['checked_at']??''];?><article class="catalog-item"><div class="catalog-item-main"><span class="catalog-swatch" style="background-image:url('<?=h($p['image']??'')?>')"></span><div><b><?=h($p['name'])?></b><small><?=h($p['brand'])?> · <?=h($p['category'])?> · <?=!empty($p['active'])?'Visible':'Hidden'?><?=!empty($p['demo'])?' · Demo (hidden from public)':''?></small><small><?= $best ? h($best['store'] . ' · ₹' . number_format((float)$best['price']) . (!empty($best['checked_at'])?' · checked '.date('d M, H:i',strtotime($best['checked_at'])):'')) : 'Waiting for a successful API price lookup' ?> · <?=array_sum(array_map(fn($s)=>$clicks[$p['id'].'|'.$s]??0,$stores))?> clicks</small></div></div><div class="catalog-actions"><a href="admin.php?edit=<?=rawurlencode($p['id'])?>">Edit links</a><form method="post" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=h($p['id'])?>"><button>Delete</button></form></div></article><?php endforeach?></div><?php endif?><div class="click-breakdown"><h3>Retailer click counts</h3><?php $shown=0;foreach($clicks as $key=>$count){[$pid,$store]=explode('|',$key,2);$pName=$pid;foreach($items as $p)if(($p['id']??'')===$pid)$pName=$p['name'];?><div><span><?=h($pName)?> <small>· <?=h($store)?></small></span><b><?=$count?></b></div><?php $shown++;}if(!$shown):?><p class="help">Outbound clicks are counted without collecting shopper identities.</p><?php endif?></div></section></div>
<section class="panel cron-panel"><div class="section-kicker">KEEP PRICES FRESH</div><h2>Hostinger scheduled refresh</h2><p class="help">Add this URL in Hostinger hPanel → Advanced → Cron Jobs. Set it to run every 6 hours. Prices older than 24 hours are automatically hidden from shoppers.</p><code class="cron-url"><?=h($cronUrl)?></code></section>
<p class="admin-footnote">Price values come from official retailer API responses, and can vary by delivery location. The site refreshes prices when products are added, when you click Refresh prices now, and through the scheduled refresh. Keep API keys private.</p></main></body></html>
