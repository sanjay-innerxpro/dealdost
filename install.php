<?php
declare(strict_types=1);
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','samesite'=>'Lax']);
session_start();
define('DEALNEST_BOOTSTRAPPED', true);
require __DIR__ . '/common.php';
$lock = DATA_DIR . '/installed.lock';
$error = '';
if (is_file($lock)) { $installed = true; }
else {
    $installed = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');
        if (!csrf_ok()) $error = 'Your setup session expired. Refresh and try again.';
        elseif (strlen($password) < 12) $error = 'Use a password with at least 12 characters.';
        elseif (!hash_equals($password, $confirm)) $error = 'The passwords do not match.';
        elseif (!is_writable(DATA_DIR)) $error = 'The data folder must be writable by PHP. Set its permissions to 755 or 775.';
        else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $config = "<?php\nif (!defined('DEALNEST_BOOTSTRAPPED')) { http_response_code(404); exit; }\ndefine('DEALNEST_ADMIN_HASH', " . var_export($hash, true) . ");\n";
            $seed = [
                ['id'=>'space-one','name'=>'Soundcore Space One Wireless Headphones','brand'=>'SOUNDCORE','category'=>'Audio','type'=>'headphones','color'=>'#e8eee5','mrp'=>9999,'rating'=>4.4,'reviews'=>'2.1k','offers'=>['Amazon'=>['price'=>6799,'url'=>''],'Flipkart'=>['price'=>6999,'url'=>'']],'features'=>['Noise cancellation'=>'Adaptive ANC','Battery life'=>'Up to 40 hours','Connectivity'=>'Bluetooth 5.3'],'active'=>true,'demo'=>true],
                ['id'=>'pixel-8a','name'=>'Google Pixel 8a 5G Smartphone','brand'=>'GOOGLE','category'=>'Electronics','type'=>'phone','color'=>'#ecefe7','mrp'=>52999,'rating'=>4.5,'reviews'=>'8.4k','offers'=>['Flipkart'=>['price'=>37999,'url'=>''],'Amazon'=>['price'=>38999,'url'=>'']],'features'=>['Display'=>'6.1” OLED, 120 Hz','Camera'=>'64 MP + 13 MP','Storage'=>'128 GB'],'active'=>true,'demo'=>true],
                ['id'=>'airfryer','name'=>'Philips Essential Air Fryer HD9200','brand'=>'PHILIPS','category'=>'Home','type'=>'airfryer','color'=>'#eeeee8','mrp'=>11995,'rating'=>4.4,'reviews'=>'12k','offers'=>['Amazon'=>['price'=>7499,'url'=>''],'Flipkart'=>['price'=>7799,'url'=>'']],'features'=>['Capacity'=>'4.1 L','Power'=>'1400 W','Technology'=>'Rapid Air'],'active'=>true,'demo'=>true],
                ['id'=>'sneakers','name'=>'Puma Softride Enzo Evo Running Shoes','brand'=>'PUMA','category'=>'Fashion','type'=>'shoe','color'=>'#eeeee9','mrp'=>5999,'rating'=>4.2,'reviews'=>'1.7k','offers'=>['Amazon'=>['price'=>3299,'url'=>''],'Flipkart'=>['price'=>3399,'url'=>'']],'features'=>['Use'=>'Road running','Upper'=>'Mesh','Cushioning'=>'Softride foam'],'active'=>true,'demo'=>true],
            ];
            $json = json_encode($seed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json === false || file_put_contents(__DIR__ . '/config.php', $config, LOCK_EX) === false || file_put_contents(PRODUCTS_FILE, $json . "\n", LOCK_EX) === false || file_put_contents(CLICKS_FILE, "time,product_id,store\n", LOCK_EX) === false || file_put_contents($lock, "installed\n", LOCK_EX) === false) {
                @unlink(__DIR__ . '/config.php'); $error = 'Setup could not write its files. Check folder permissions and try again.';
            } else { @chmod(__DIR__ . '/config.php', 0640); @chmod(PRODUCTS_FILE, 0640); @chmod(CLICKS_FILE, 0640); redirect('admin.php'); }
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Set up DealNest</title><link rel="stylesheet" href="styles.css"><style>body{min-height:100vh;display:grid;place-items:center;padding:24px}.setup{width:min(480px,100%);background:#fff;border:1px solid #e4e9e1;border-radius:18px;padding:32px;box-shadow:0 20px 60px #1c35241a}.setup h1{font:800 28px Manrope,sans-serif;letter-spacing:-1px;margin:8px 0}.setup p{color:#758176;font-size:14px;line-height:1.6}.setup label{display:block;font-weight:700;font-size:12px;margin:17px 0 7px}.setup input{width:100%;padding:13px;border:1px solid #dce4da;border-radius:9px;font:inherit}.setup button{width:100%;margin-top:20px;background:#20372a;border:0;border-radius:9px;padding:14px;color:white;font-weight:700}.error{background:#fff1ed;color:#9a503a;padding:11px;border-radius:8px;font-size:12px}.info{background:#f0f5eb;color:#64734f;padding:12px;border-radius:8px;font-size:12px}.setup a{color:#527244}</style></head><body><main class="setup"><a class="brand" href="index.php"><span class="brand-mark">d<span>+</span></span><span>dealnest</span></a><?php if ($installed): ?><h1>Setup is complete</h1><p>DealNest has already been installed. Sign in to manage it.</p><a href="admin.php">Open admin</a><?php else: ?><h1>Make it yours.</h1><p>Create the administrator password for your DealNest product catalog. Your starter catalog is labelled as demo data; replace prices and add your own tracked links before promoting it.</p><?php if ($error): ?><div class="error"><?=h($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><label for="password">Admin password (12 characters minimum)</label><input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required><label for="confirm">Confirm password</label><input id="confirm" name="confirm" type="password" minlength="12" autocomplete="new-password" required><button type="submit">Install DealNest</button></form><p class="info">Setup can run once. It stores product records and click counts in the protected <code>data/</code> folder. No database setup is needed.</p><?php endif; ?></main></body></html>
