<?php
/**
 * cf-turnstile for WHMCS: addon module definition and admin page.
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

function cf_turnstile_config(): array
{
    return [
        'name'        => 'CF Turnstile',
        'description' => 'Cloudflare Turnstile on the client area forms: login, registration, password reset, contact, new ticket and checkout.',
        'author'      => 'Jung',
        'language'    => 'english',
        'version'     => Turnstile::VERSION,
        'fields'      => [
            'site_key' => [
                'FriendlyName' => 'Site Key',
                'Type'         => 'text',
                'Size'         => '60',
                'Description'  => 'Cloudflare dashboard &gt; Turnstile &gt; your widget.',
            ],
            'secret_key' => [
                'FriendlyName' => 'Secret Key',
                'Type'         => 'password',
                'Size'         => '60',
                'Description'  => 'Never sent to the browser. Test it on the module page after saving.',
            ],
            'enable_login' => [
                'FriendlyName' => 'Protect login',
                'Type'         => 'yesno',
                'Description'  => 'Client area login.',
            ],
            'enable_register' => [
                'FriendlyName' => 'Protect registration',
                'Type'         => 'yesno',
                'Description'  => 'Account registration page (register.php).',
            ],
            'enable_pwreset' => [
                'FriendlyName' => 'Protect password reset',
                'Type'         => 'yesno',
                'Description'  => 'The step that asks for the e-mail address.',
            ],
            'enable_contact' => [
                'FriendlyName' => 'Protect contact form',
                'Type'         => 'yesno',
                'Description'  => 'contact.php',
            ],
            'enable_ticket' => [
                'FriendlyName' => 'Protect new tickets',
                'Type'         => 'yesno',
                'Description'  => 'Ticket submission by guests and clients. Staff and API are not affected.',
            ],
            'enable_cart' => [
                'FriendlyName' => 'Protect checkout',
                'Type'         => 'yesno',
                'Description'  => 'Order completion, including new accounts created at checkout.',
            ],
            'theme' => [
                'FriendlyName' => 'Theme',
                'Type'         => 'dropdown',
                'Options'      => 'auto,light,dark',
                'Default'      => 'auto',
                'Description'  => 'auto follows the visitor\'s light/dark preference.',
            ],
            'size' => [
                'FriendlyName' => 'Size',
                'Type'         => 'dropdown',
                'Options'      => 'flexible,normal,compact',
                'Default'      => 'flexible',
                'Description'  => 'flexible fills the form width; normal is 300px; compact is 150px.',
            ],
            'message_language' => [
                'FriendlyName' => 'Language',
                'Type'         => 'dropdown',
                'Options'      => 'auto,en,pt-br',
                'Default'      => 'auto',
                'Description'  => 'Widget and error messages. auto follows the client\'s WHMCS language.',
            ],
            'fail_open' => [
                'FriendlyName' => 'If Cloudflare is unreachable',
                'Type'         => 'yesno',
                'Description'  => 'Tick to let submissions through (logged) while Cloudflare cannot be reached or rejects the secret key. Unticked, they are blocked.',
            ],
            'log_failures' => [
                'FriendlyName' => 'Log blocked submissions',
                'Type'         => 'yesno',
                'Description'  => 'Record each blocked submission in the Activity Log.',
            ],
        ],
    ];
}

function cf_turnstile_activate(): array
{
    return [
        'status'      => 'success',
        'description' => 'CF Turnstile is active. Add your keys and choose the forms in Configure, then test the secret key on the module page.',
    ];
}

function cf_turnstile_deactivate(): array
{
    return ['status' => 'success', 'description' => 'CF Turnstile is no longer protecting any form.'];
}

function cf_turnstile_output(array $vars): void
{
    $english = Turnstile::translations('english');
    $lang = isset($vars['_lang']) && is_array($vars['_lang']) ? $vars['_lang'] + $english : $english;
    $t = function (string $key, string ...$args) use ($lang): string {
        $text = $lang[$key] ?? $key;

        return htmlspecialchars($args ? vsprintf($text, $args) : $text, ENT_QUOTES, 'UTF-8');
    };
    $e = function (string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    };
    $pill = function (string $text, string $level) {
        $colors = ['success' => '#1e7e34', 'warning' => '#a05a00', 'danger' => '#b02a37', 'muted' => '#6c757d'];

        return '<span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;font-weight:600;color:#fff;background:'
            . ($colors[$level] ?? $colors['muted']) . '">' . $text . '</span>';
    };

    $moduleLink = $e((string) ($vars['modulelink'] ?? 'addonmodules.php?module=' . Turnstile::MODULE));
    $tokenField = function_exists('generate_token') ? generate_token('form') : '';

    $test = null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['cf_turnstile_action'] ?? '') === 'test') {
        if (function_exists('check_token')) {
            check_token('WHMCS.admin.default');
        }
        $test = Turnstile::testSecret();
    }

    $siteKey = Turnstile::setting('site_key') !== '';
    $secret = Turnstile::secret() !== '';
    $active = Turnstile::enabledForms();
    $native = Turnstile::nativeCaptchaEnabled();

    echo '<p>' . $t('admin_intro') . '</p>';

    if ($test !== null) {
        $class = ['success' => 'alert-success', 'warning' => 'alert-warning', 'danger' => 'alert-danger'][$test['level']] ?? 'alert-info';
        echo '<div class="alert ' . $class . '">' . $t($test['key'], $test['detail']) . '</div>';
    }

    if ($native && $active) {
        echo '<div class="alert alert-warning">' . $t('native_captcha_warning') . '</div>';
    }

    echo '<div class="row"><div class="col-md-6">';
    echo '<div class="panel panel-default card"><div class="panel-heading card-header"><strong>' . $t('status_title') . '</strong></div>';
    echo '<table class="table table-condensed" style="margin:0"><tbody>';
    echo '<tr><td>' . $t('site_key') . '</td><td>' . ($siteKey ? $pill($t('configured'), 'success') : $pill($t('missing'), 'danger')) . '</td></tr>';
    echo '<tr><td>' . $t('secret_key') . '</td><td>' . ($secret ? $pill($t('configured'), 'success') : $pill($t('missing'), 'danger')) . '</td></tr>';
    echo '<tr><td>' . $t('protection') . '</td><td>'
        . ($active ? $pill($t('protection_active', (string) count($active)), 'success') : $pill($t('protection_inactive'), 'warning')) . '</td></tr>';
    echo '<tr><td>' . $t('native_captcha') . '</td><td>' . ($native ? $pill($t('on'), 'warning') : $pill($t('off'), 'muted')) . '</td></tr>';
    echo '<tr><td>' . $t('failmode') . '</td><td>'
        . (Turnstile::setting('fail_open') === 'on' ? $t('failmode_open') : $t('failmode_closed')) . '</td></tr>';
    echo '<tr><td>' . $t('logging') . '</td><td>'
        . (Turnstile::setting('log_failures') === 'on' ? $t('logging_on') : $t('logging_off')) . '</td></tr>';
    echo '</tbody></table>';
    echo '<div class="panel-body card-body">';
    echo '<form method="post" action="' . $moduleLink . '" style="display:inline">' . $tokenField
        . '<input type="hidden" name="cf_turnstile_action" value="test">'
        . '<button type="submit" class="btn btn-primary"' . ($secret ? '' : ' disabled') . '>' . $t('test_button') . '</button></form> ';
    echo '<a class="btn btn-default btn-secondary" href="configaddonmods.php#' . Turnstile::MODULE . '">' . $t('configure_link') . '</a>';
    echo '<p class="text-muted" style="margin:10px 0 0">' . $t('configure_hint') . '</p>';
    echo '</div></div>';
    echo '</div><div class="col-md-6">';

    echo '<div class="panel panel-default card"><div class="panel-heading card-header"><strong>' . $t('forms_title') . '</strong></div>';
    echo '<table class="table table-condensed" style="margin:0"><thead><tr><th>' . $t('col_form') . '</th><th>' . $t('col_status')
        . '</th><th>' . $t('col_where') . '</th></tr></thead><tbody>';
    foreach (array_keys(Turnstile::FORMS) as $form) {
        $on = in_array($form, $active, true);
        echo '<tr><td>' . $t('form_' . $form) . '</td><td>' . ($on ? $pill($t('on'), 'success') : $pill($t('off'), 'muted'))
            . '</td><td class="text-muted">' . $t('where_' . $form) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '</div></div>';

    $blocks = Turnstile::recentBlocks();
    echo '<div class="panel panel-default card"><div class="panel-heading card-header"><strong>' . $t('recent_title') . '</strong></div>';
    if (!$blocks) {
        echo '<div class="panel-body card-body text-muted">'
            . (Turnstile::setting('log_failures') === 'on' ? $t('recent_empty') : $t('recent_disabled')) . '</div>';
    } else {
        echo '<table class="table table-condensed" style="margin:0"><thead><tr><th>' . $t('col_date') . '</th><th>' . $t('col_event')
            . '</th><th>' . $t('col_ip') . '</th></tr></thead><tbody>';
        foreach ($blocks as $row) {
            $event = preg_replace('/^Cloudflare Turnstile:\s*/', '', (string) $row->description);
            echo '<tr><td style="white-space:nowrap">' . $e((string) $row->date) . '</td><td>' . $e((string) $event) . '</td><td>'
                . $e((string) $row->ipaddr) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</div>';

    echo '<p class="text-muted"><small>CF Turnstile ' . $e(Turnstile::VERSION)
        . ' &middot; <a href="https://github.com/junglivre/cf-turnstile-whmcs" target="_blank" rel="noopener">github.com/junglivre/cf-turnstile-whmcs</a></small></p>';
}
