<?php
/**
 * A small stand-in for WHMCS's front controllers, for PHP's built-in server:
 *
 *     php -S 127.0.0.1:8080 tests/harness/router.php
 *
 * It loads the module the way WHMCS does (hooks.php while the request initialises), then plays the page:
 * GET shows a fixture form with the footer hook output, POST runs the validation hook WHMCS would run there.
 * Without CFTS_VERIFY_URL the module talks to the real Cloudflare (use Cloudflare's testing keys).
 */

define('WHMCS', true);

$module = dirname(__DIR__, 2) . '/modules/addons/cf_turnstile';
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (strpos($path, '/admin/') === 0) {
    define('ADMINAREA', true);
    $script = '/admin/' . basename($path);
} elseif (substr($path, -4) === '.php') {
    $script = $path;
} else {
    $script = '/index.php'; // routed URL, such as /login or /password/reset
}
$_SERVER['SCRIPT_NAME'] = $script;
$_SERVER['PHP_SELF'] = $script;

if (getenv('CFTS_VERIFY_URL')) {
    define('CF_TURNSTILE_VERIFY_URL', getenv('CFTS_VERIFY_URL'));
}

session_name('CFTSTEST');
session_start();

require __DIR__ . '/whmcs.php';
require $module . '/hooks.php';
require_once $module . '/cf_turnstile.php';

$name = basename($script);
header('Content-Type: text/html; charset=utf-8');

if (defined('ADMINAREA') && $name === 'addonmodules.php') {
    $language = ($_GET['adminlang'] ?? '') === 'portuguese-br' ? 'portuguese-br' : 'english';
    echo '<!doctype html><html><head><meta charset="utf-8"><title>CF Turnstile admin</title></head><body>';
    cf_turnstile_output([
        'modulelink' => 'addonmodules.php?module=cf_turnstile',
        '_lang'      => CfTurnstile\Turnstile::translations($language),
    ]);
    echo '</body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    $apiAction = $_POST['action'] ?? '';
    if ($name === 'register.php' || (defined('ADMINAREA') && $name === 'clients.php') || ($name === 'api.php' && $apiAction === 'AddClient')) {
        $errors = cfts_run_hook('ClientDetailsValidation', $_POST);
    } elseif ($name === 'submitticket.php' || ($name === 'api.php' && $apiAction === 'OpenTicket')) {
        $errors = cfts_run_hook('TicketOpenValidation', ['isAdmin' => !empty($_POST['isadmin'])] + $_POST);
    } elseif ($name === 'cart.php') {
        $errors = cfts_run_hook('ShoppingCartValidateCheckout', $_POST);
    }
    echo $errors ? 'ERRORS: ' . json_encode($errors, JSON_UNESCAPED_UNICODE) : 'PROCESSED ' . $script;
    exit;
}

$pages = [
    'login.php'        => 'login',
    'pwreset.php'      => 'pwreset',
    'register.php'     => 'register',
    'contact.php'      => 'contact',
    'submitticket.php' => 'ticket',
    'cart.php'         => 'cart',
];
$routes = ['/login' => 'login', '/password/reset' => 'pwreset'];
$page = $name === 'index.php' ? ($routes[rtrim($path, '/')] ?? null) : ($pages[$name] ?? null);

if ($page === null) {
    http_response_code(404);
    echo 'not found';
    exit;
}

$html = (string) file_get_contents(__DIR__ . "/pages/{$page}.html");
$footer = implode("\n", cfts_run_hook('ClientAreaFooterOutput', [
    'language'     => $_GET['lang'] ?? 'english',
    'filename'     => pathinfo($name, PATHINFO_FILENAME),
    'templatefile' => $page,
]));
echo str_replace('</body>', $footer . "\n</body>", $html);
