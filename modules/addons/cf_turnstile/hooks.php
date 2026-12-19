<?php
/**
 * cf-turnstile for WHMCS: hooks.
 *
 * WHMCS includes this file on every request while the addon is active.
 *
 * @author  Jung
 * @license MIT
 * @link    https://github.com/junglivre/cf-turnstile-whmcs
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Turnstile.php';

use CfTurnstile\Turnstile;

// Login, password reset and contact form: checked now, before WHMCS processes the POST.
Turnstile::guardEarlyForms();

// Registration (register.php). The hook also runs for admin and API client creation, which validateHook() skips.
add_hook('ClientDetailsValidation', 1, function (array $vars) {
    return Turnstile::validateHook('register');
});

// New ticket from the client area. Tickets opened by staff or through the API are skipped.
add_hook('TicketOpenValidation', 1, function (array $vars) {
    if (!empty($vars['isAdmin'])) {
        return null;
    }

    return Turnstile::validateHook('ticket');
});

// Checkout, before the order and the invoice are created.
add_hook('ShoppingCartValidateCheckout', 1, function (array $vars) {
    return Turnstile::validateHook('cart');
});

// The widget itself.
add_hook('ClientAreaFooterOutput', 1, function (array $vars) {
    return Turnstile::footer($vars);
});
