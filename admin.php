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
$categories = ['Electronics','Audio','Home','Fashion','Fitness'];
$types = ['headphones','phone','earbuds','watch','airfryer','speaker','laptop','kettle','shoe','vacuum','band','camera','tablet'];
$stores = ['Amazon','Flipkart','Croma'];

if (isset($_GET['logout'])) { $_SESSION = []; session_destroy(); redirect('admin.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!csrf_ok()) $error = 'Refresh the page and try again.';
    elseif (password_verify((string)($_POST['password'] ?? ''), DEALNEST_ADMIN_HASH)) { session_regenerate_id(true); $_SESSION['admin'] = true; redirect('admin.php'); }
    else $error = 'That password did not match.';
}
$loggedIn = !empty($_SESSION['admin']);
if ($loggedIn && isset($_GET['export'])) {
    header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename=dealnest-products-backup.json');
    echo json_encode(load_products(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit;
}
if ($loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'login') {
    if (!csrf_ok()) $error = 'Your session expired. Refresh and try again.';
    elseif (($_POST['action'] ?? '') === 'delete') {
        $id = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_POST['id'] ?? '')));
        $items = array_values(array_filter(load_products(), fn($p) => ($p['id'] ?? '') !== $id));
        if (save_products($items)) $message = 'Product removed from the catalog.'; else $error = 'Could not save the catalog. Check permissions on data/products.json.';
    } elseif (($_POST['action'] ?? '') === 'save') {
        $original = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_POST['original_id'] ?? '')));
        $id = trim(strtolower((string)($_POST['id'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $brand = trim((string)($_POST['brand'] ?? ''));
        $category = (string)($_POST['category'] ?? 'Electronics');
        $type = (string)($_POST['type'] ?? 'phone');
        $mrp = (int)($_POST['mrp'] ?? 0);
        $rating = (float)($_POST['rating'] ?? 0);
        $reviews = trim((string)($_POST['reviews'] ?? ''));
        $color = (string)($_POST['color'] ?? '#e8eee5');
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $id)) $error = 'Use a simple product ID with lowercase letters, numbers and single hyphens.';
        elseif ($name === '' || mb_strlen($name) > 120) $error = 'Enter a product name up to 120 characters.';
        elseif (!in_array($category, $categories, true) || !in_array($type, $types, true)) $error = 'Choose a valid category and product illustration.';
        elseif ($mrp < 1 || $rating < 0 || $rating > 5 || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $error = 'Check the MRP, rating and background color.';
        else {
            $offers = [];
            foreach ($stores as $store) {
                $price = (int)($_POST['price'][$store] ?? 0);
                $url = trim((string)($_POST['url'][$store] ?? ''));
                if ($price > 0) {
                    if ($url !== '' && !safe_http_url($url)) { $error = "{$store} link must be a valid http or https URL."; break; }
                    $offers[$store] = ['price'=>$price, 'url'=>$url];
                }
            }
            if (!$error && !$offers) $error = 'Add at least one store price.';
            if (!$error) {
                $features = [];
                foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['features'] ?? '')) as $line) {
                    if (str_contains($line, ':')) { [$label,$value] = array_map('trim', explode(':', $line, 2)); if ($label !== '' && $value !== '') $features[mb_substr($label,0,32)] = mb_substr($value,0,90); }
                }
                $items = load_products();
                foreach ($items as $item) if (($item['id'] ?? '') === $id && $id !== $original) $error = 'That product ID is already in use.';
                if (!$error) {
                    $item = ['id'=>$id,'name'=>$name,'brand'=>mb_strtoupper($brand ?: 'DEALNEST'),'category'=>$category,'type'=>$type,'color'=>$color,'mrp'=>$mrp,'rating'=>$rating,'reviews'=>$reviews ?: '0','offers'=>$offers,'features'=>$features,'active'=>isset($_POST['active']),'demo'=>false];
                    $found = false;
                    foreach ($items as $index => $old) if (($old['id'] ?? '') === $original && $original !== '') { $items[$index] = $item; $found = true; }
                    if (!$found) $items[] = $item;
                    if (save_products($items)) { $message = 'Product saved. It is now available on the public catalog.'; $_GET['edit'] = $id; } else $error = 'Could not save the catalog. Check permissions on data/products.json.';
                }
            }
        }
    }
}
$loggedIn = !empty($_SESSION['admin']);
if (!$loggedIn): ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DealNest Admin</title><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="admin.css"></head><body class="admin-body"><main class="login-card"><a class="brand" href="index.php"><span class="brand-mark">d<span>+</span></span><span>dealnest</span></a><h1>Welcome back.</h1><p>Sign in to manage your products and store links.</p><?php if($error):?><div class="notice error"><?=h($error)?></div><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="login"><label>Admin password<input type="password" name="password" autocomplete="current-password" required autofocus></label><button class="primary">Sign in</button></form><a class="back-link" href="index.php">Back to DealNest</a></main></body></html>
<?php exit; endif;
$items = load_products();
$editId = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($_GET['edit'] ?? '')));
$editing = null; foreach ($items as $p) if (($p['id'] ?? '') === $editId) $editing = $p;
$form = $editing ?? ['id'=>'','name'=>'','brand'=>'','category'=>'Electronics','type'=>'phone','color'=>'#e8eee5','mrp'=>'','rating'=>'4.0','reviews'=>'','offers'=>[],'features'=>[],'active'=>true];
$clicks = [];
if (is_file(CLICKS_FILE) && ($fp=fopen(CLICKS_FILE,'rb'))) { fgetcsv($fp); while (($row=fgetcsv($fp)) !== false) { if (count($row)>=3) { $key=$row[1].'|'.$row[2]; $clicks[$key]=($clicks[$key]??0)+1; } } fclose($fp); }
$totalClicks=array_sum($clicks); $activeProducts=count(array_filter($items,fn($p)=>!empty($p['active'])));
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Manage DealNest</title><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="admin.css"></head><body class="admin-body"><header class="admin-top"><a class="brand" href="index.php"><span class="brand-mark">d<span>+</span></span><span>dealnest</span></a><nav><a href="index.php" target="_blank">View store ↗</a><a href="admin.php?export=1">Download backup</a><a href="admin.php?logout=1">Sign out</a></nav></header><main class="admin-main"><div class="admin-heading"><div><div class="section-kicker">YOUR AFFILIATE STORE</div><h1>Catalog manager</h1><p>Add products, enter current prices and paste your affiliate URLs.</p></div><a class="primary add-link" href="admin.php">＋ Add product</a></div>
<?php if($message):?><div class="notice success"><?=h($message)?></div><?php endif?><?php if($error):?><div class="notice error"><?=h($error)?></div><?php endif?>
<section class="stat-row"><article><span>Active products</span><b><?=$activeProducts?></b></article><article><span>Tracked store clicks</span><b><?=$totalClicks?></b></article><article><span>Store coverage</span><b><?=count($stores)?> retailers</b></article></section>
<div class="admin-columns"><section class="panel editor"><div class="panel-head"><div><div class="section-kicker"><?=$editing?'EDIT PRODUCT':'NEW PRODUCT'?></div><h2><?=$editing?'Update listing':'Add a product'?></h2></div></div><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="original_id" value="<?=h($editing['id']??'')?>"><div class="form-grid"><label>Product ID <small>Example: galaxy-a55</small><input name="id" value="<?=h($form['id'])?>" required placeholder="product-name"></label><label>Brand<input name="brand" value="<?=h($form['brand'])?>" placeholder="SAMSUNG"></label><label class="wide">Product title<input name="name" value="<?=h($form['name'])?>" maxlength="120" required></label><label>Category<select name="category"><?php foreach($categories as $c):?><option <?=$form['category']===$c?'selected':''?>><?=h($c)?></option><?php endforeach?></select></label><label>Illustration<select name="type"><?php foreach($types as $type):?><option value="<?=h($type)?>" <?=$form['type']===$type?'selected':''?>><?=h(ucfirst($type))?></option><?php endforeach?></select></label><label>MRP (₹)<input type="number" min="1" name="mrp" value="<?=h($form['mrp'])?>" required></label><label>Rating (0–5)<input type="number" min="0" max="5" step="0.1" name="rating" value="<?=h($form['rating'])?>"></label><label>Reviews label<input name="reviews" value="<?=h($form['reviews'])?>" placeholder="1.2k"></label><label>Card background<input type="color" name="color" value="<?=h($form['color'])?>"></label></div><h3 class="subhead">Store offers</h3><p class="help">Add a price and your affiliate URL. If URL is blank, the store search opens without affiliate tracking.</p><?php foreach($stores as $store):$offer=$form['offers'][$store]??[];?><div class="offer-editor"><b><?=h($store)?></b><label>Price ₹<input type="number" min="0" name="price[<?=h($store)?>]" value="<?=h($offer['price']??'')?>" placeholder="0"></label><label>Affiliate URL<input type="url" name="url[<?=h($store)?>]" value="<?=h($offer['url']??'')?>" placeholder="https://…" inputmode="url"></label></div><?php endforeach?><label class="features-label">Compare features <small>One per line, like: Battery life: 5000 mAh</small><textarea name="features" rows="4"><?php foreach((array)$form['features'] as $k=>$v):?><?=h($k . ': ' . $v) . "\n"?><?php endforeach?></textarea></label><label class="check-active"><input type="checkbox" name="active" <?=!empty($form['active'])?'checked':''?>> Show this product in the public catalog</label><button class="primary save-product">Save product</button></form></section>
<section class="panel catalog-panel"><div class="panel-head"><div><div class="section-kicker">CURRENT LISTINGS</div><h2>Your products <span class="count-pill"><?=count($items)?></span></h2></div></div><?php if(!$items):?><p class="empty-admin">No products yet. Use the form to add your first listing.</p><?php else:?><div class="catalog-list"><?php foreach(array_reverse($items) as $p):$best=null;foreach(($p['offers']??[]) as $st=>$offer)if(isset($offer['price'])&&(!$best||$offer['price']<$best['price']))$best=['store'=>$st,'price'=>$offer['price']];?><article class="catalog-item"><div class="catalog-item-main"><span class="catalog-swatch" style="background:<?=h($p['color']??'#edf1e9')?>"></span><div><b><?=h($p['name'])?></b><small><?=h($p['brand'])?> · <?=h($p['category'])?> · <?=!empty($p['active'])?'Visible':'Hidden'?><?=!empty($p['demo'])?' · Demo':''?></small><small><?= $best ? h($best['store'] . ' · ₹' . number_format((float)$best['price'])) : 'No offers' ?> · <?=array_sum(array_map(fn($s)=>$clicks[$p['id'].'|'.$s]??0,$stores))?> clicks</small></div></div><div class="catalog-actions"><a href="admin.php?edit=<?=rawurlencode($p['id'])?>">Edit</a><form method="post" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=h($p['id'])?>"><button>Delete</button></form></div></article><?php endforeach?></div><?php endif?><div class="click-breakdown"><h3>Recent retailer activity</h3><?php $shown=0;foreach($clicks as $key=>$count){[$pid,$store]=explode('|',$key,2);$pName=$pid;foreach($items as $p)if(($p['id']??'')===$pid)$pName=$p['name'];?><div><span><?=h($pName)?> <small>· <?=h($store)?></small></span><b><?=$count?></b></div><?php $shown++;}if(!$shown):?><p class="help">Outbound clicks will appear here. Clicks are counted without collecting shopper identities.</p><?php endif?></div></section></div><p class="admin-footnote">Backup stores your catalog and affiliate URLs in a downloadable JSON file. Keep it private. To replace sample offers, edit each demo item and enter your current retailer price and affiliate link.</p></main></body></html>
