<?php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

// Client area
$_ADDONLANG['client_required'] = 'Please complete the security check before submitting.';
$_ADDONLANG['client_failed'] = 'The security check failed. Please try again.';
$_ADDONLANG['client_unavailable'] = 'The security check is unavailable right now. Please try again in a few minutes.';

// Admin page
$_ADDONLANG['admin_intro'] = 'Cloudflare Turnstile stops bots on the client area forms you protect, without puzzles for most visitors. Each submission is checked with Cloudflare on the server before WHMCS acts on it.';
$_ADDONLANG['native_captcha_warning'] = 'The WHMCS built-in captcha is also on. Turn it off in Configuration > System Settings > General Settings > Security so visitors do not get two captchas.';

$_ADDONLANG['status_title'] = 'Status';
$_ADDONLANG['site_key'] = 'Site key';
$_ADDONLANG['secret_key'] = 'Secret key';
$_ADDONLANG['configured'] = 'Configured';
$_ADDONLANG['missing'] = 'Missing';
$_ADDONLANG['protection'] = 'Protection';
$_ADDONLANG['protection_active'] = 'Active on %s form(s)';
$_ADDONLANG['protection_inactive'] = 'Inactive';
$_ADDONLANG['native_captcha'] = 'WHMCS built-in captcha';
$_ADDONLANG['on'] = 'On';
$_ADDONLANG['off'] = 'Off';
$_ADDONLANG['failmode'] = 'If Cloudflare is unreachable';
$_ADDONLANG['failmode_open'] = 'Let submissions through (logged)';
$_ADDONLANG['failmode_closed'] = 'Block submissions';
$_ADDONLANG['logging'] = 'Activity Log';
$_ADDONLANG['logging_on'] = 'Blocked submissions are recorded';
$_ADDONLANG['logging_off'] = 'Not recorded';

$_ADDONLANG['test_button'] = 'Test secret key';
$_ADDONLANG['configure_link'] = 'Settings';
$_ADDONLANG['configure_hint'] = 'Keys, forms and appearance are set in Configuration > System Settings > Addon Modules > CF Turnstile > Configure.';
$_ADDONLANG['test_no_secret'] = 'Save the secret key first.';
$_ADDONLANG['test_ok'] = 'Cloudflare accepted the secret key, and this server can reach it.';
$_ADDONLANG['test_testing_key'] = 'This is one of Cloudflare\'s testing keys: the result is fixed, whatever the visitor does. Use your real keys in production.';
$_ADDONLANG['test_bad_secret'] = 'Cloudflare rejected the secret key. Copy it again from your Turnstile widget.';
$_ADDONLANG['test_unreachable'] = 'This server could not reach Cloudflare (%s). Outbound HTTPS to challenges.cloudflare.com must be allowed.';
$_ADDONLANG['test_unexpected'] = 'Unexpected answer from Cloudflare: %s';

$_ADDONLANG['forms_title'] = 'Protected forms';
$_ADDONLANG['col_form'] = 'Form';
$_ADDONLANG['col_status'] = 'Status';
$_ADDONLANG['col_where'] = 'Checked';
$_ADDONLANG['form_login'] = 'Login';
$_ADDONLANG['form_register'] = 'Registration';
$_ADDONLANG['form_pwreset'] = 'Password reset';
$_ADDONLANG['form_contact'] = 'Contact form';
$_ADDONLANG['form_ticket'] = 'New ticket';
$_ADDONLANG['form_cart'] = 'Checkout';
$_ADDONLANG['where_login'] = 'Before the password is checked';
$_ADDONLANG['where_register'] = 'Before the account is created';
$_ADDONLANG['where_pwreset'] = 'Before the reset e-mail is sent';
$_ADDONLANG['where_contact'] = 'Before the message is sent';
$_ADDONLANG['where_ticket'] = 'Before the ticket is opened';
$_ADDONLANG['where_cart'] = 'Before the order and invoice are created';

$_ADDONLANG['recent_title'] = 'Recently blocked';
$_ADDONLANG['recent_empty'] = 'Nothing blocked yet.';
$_ADDONLANG['recent_disabled'] = 'Turn on "Log blocked submissions" in the settings to see them here.';
$_ADDONLANG['col_date'] = 'Date';
$_ADDONLANG['col_event'] = 'Event';
$_ADDONLANG['col_ip'] = 'IP';
