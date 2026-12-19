<?php
/**
 * Stand-in for https://challenges.cloudflare.com/turnstile/v0/siteverify, run as a PHP built-in server router.
 *
 * secret "test-secret" is the valid one. Tokens:
 *   good-<action>[-anything]  valid once, issued for <action>; a second use gets timeout-or-duplicate
 *   no-action                 valid, without an action (like Cloudflare's testing keys)
 *   http-500                  the service fails
 *   anything else             invalid-input-response
 */

header('Content-Type: application/json');

$secret = (string) ($_POST['secret'] ?? '');
$response = (string) ($_POST['response'] ?? '');
file_put_contents((string) getenv('CFTS_MOCK_CALLS'), json_encode(['response' => $response, 'remoteip' => $_POST['remoteip'] ?? null]) . "\n", FILE_APPEND);

$reply = function (bool $success, array $codes = [], array $extra = []) {
    echo json_encode(['success' => $success, 'error-codes' => $codes] + $extra);
    exit;
};

if ($response === 'http-500') {
    http_response_code(500);
    echo 'Internal Server Error';
    exit;
}
if ($secret !== 'test-secret') {
    $reply(false, ['invalid-input-secret']);
}
if ($response === 'no-action') {
    $reply(true, [], ['hostname' => 'localhost']);
}
if (preg_match('/^good-([a-z]+)/', $response, $m)) {
    $state = (string) getenv('CFTS_MOCK_STATE');
    $used = is_file($state) ? file($state, FILE_IGNORE_NEW_LINES) : [];
    if (in_array($response, $used, true)) {
        $reply(false, ['timeout-or-duplicate']);
    }
    file_put_contents($state, $response . "\n", FILE_APPEND);
    $reply(true, [], ['action' => $m[1], 'hostname' => 'localhost']);
}

$reply(false, ['invalid-input-response']);
