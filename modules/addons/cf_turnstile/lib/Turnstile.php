<?php
/**
 * cf-turnstile for WHMCS: Cloudflare Turnstile on client area forms.
 *
 * @author  Jung
 * @license MIT
 * @link    https://github.com/junglivre/cf-turnstile-whmcs
 */

namespace CfTurnstile;

use WHMCS\Database\Capsule;

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

final class Turnstile
{
    public const MODULE = 'cf_turnstile';
    public const VERSION = '1.0.0';
    public const FIELD = 'cf-turnstile-response';
    public const API_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=cfTurnstileOnload';
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Form id => the setting that turns its protection on. The id is also the Turnstile "action". */
    public const FORMS = [
        'login'    => 'enable_login',
        'register' => 'enable_register',
        'pwreset'  => 'enable_pwreset',
        'contact'  => 'enable_contact',
        'ticket'   => 'enable_ticket',
        'cart'     => 'enable_cart',
    ];

    /** Forms checked by a WHMCS validation hook, and the script where that hook must act. */
    public const HOOK_SCRIPTS = [
        'register' => 'register.php',
        'ticket'   => 'submitticket.php',
        'cart'     => 'cart.php',
    ];

    /** Forms checked while WHMCS loads hook files, and the page the visitor goes back to. */
    private const EARLY_RETURN = [
        'login'   => 'login.php',
        'pwreset' => 'pwreset.php',
        'contact' => 'contact.php',
    ];

    private const LOG_LABELS = [
        'login'    => 'login',
        'register' => 'registration',
        'pwreset'  => 'password reset',
        'contact'  => 'contact form',
        'ticket'   => 'new ticket',
        'cart'     => 'checkout',
    ];

    private const SESSION_PASSED = 'cf_turnstile_passed';
    private const SESSION_ERROR = 'cf_turnstile_error';
    private const REUSE_TTL = 300;
    private const REUSE_MAX = 2;
    private const TOKEN_MAX = 2048;

    /** @var array<string,string>|null */
    private static $settings;

    /** @var array<string,mixed>|null */
    private static $request;

    /** @var array<string,array> Cloudflare answers already obtained in this request, by form and token. */
    private static $results = [];

    /** @var array<string,array> Outcome of check() per form in this request. */
    private static $checks = [];

    // ------------------------------------------------------------------ settings

    /** @return array<string,string> */
    public static function settings(): array
    {
        if (self::$settings === null) {
            self::$settings = [];
            try {
                $rows = Capsule::table('tbladdonmodules')->where('module', self::MODULE)->get(['setting', 'value']);
                foreach ($rows as $row) {
                    self::$settings[(string) $row->setting] = (string) $row->value;
                }
            } catch (\Throwable $e) {
                // Without settings the module stays out of the way.
            }
        }

        return self::$settings;
    }

    public static function setting(string $name, string $default = ''): string
    {
        $value = trim(self::settings()[$name] ?? '');

        return $value === '' ? $default : $value;
    }

    public static function isConfigured(): bool
    {
        return self::setting('site_key') !== '' && self::secret() !== '';
    }

    public static function isEnabled(string $form): bool
    {
        return isset(self::FORMS[$form]) && self::isConfigured() && self::setting(self::FORMS[$form]) === 'on';
    }

    /** @return string[] */
    public static function enabledForms(): array
    {
        return array_values(array_filter(array_keys(self::FORMS), [self::class, 'isEnabled']));
    }

    /** The secret key. Decrypted first if WHMCS stored it encrypted. */
    public static function secret(): string
    {
        $secret = self::setting('secret_key');
        if ($secret !== '' && !self::looksLikeKey($secret) && function_exists('decrypt')) {
            $plain = trim((string) decrypt($secret));
            if (self::looksLikeKey($plain)) {
                return $plain;
            }
        }

        return $secret;
    }

    private static function looksLikeKey(string $value): bool
    {
        return (bool) preg_match('/^[0-9]x[A-Za-z0-9_-]{10,}$/', $value);
    }

    // ------------------------------------------------------------------ request

    /** @return array{admin:bool,cli:bool,method:string,script:string,base:string,route:string} */
    public static function request(): array
    {
        if (self::$request === null) {
            $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $base = rtrim(str_replace('\\', '/', dirname($scriptName)), '/') . '/';

            self::$request = [
                'admin'  => defined('ADMINAREA') && ADMINAREA,
                'cli'    => PHP_SAPI === 'cli',
                'method' => strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
                'script' => strtolower(basename($scriptName)),
                'base'   => $base,
                'route'  => self::route($base),
            ];
        }

        return self::$request;
    }

    /** The WHMCS route of the request: "/login" for /login, /index.php/login or index.php?rp=/login. */
    private static function route(string $base): string
    {
        $rp = $_GET['rp'] ?? '';
        if (is_string($rp) && $rp !== '') {
            $path = $rp;
        } else {
            $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            if ($base !== '/' && strpos($path, $base) === 0) {
                $path = substr($path, strlen($base) - 1);
            }
            if (strpos($path, '/index.php') === 0) {
                $path = substr($path, strlen('/index.php'));
            }
        }

        return '/' . trim(strtolower(rawurldecode($path)), '/');
    }

    private static function post(string $name): string
    {
        $value = $_POST[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    // ------------------------------------------------------------------ server-side gates

    /**
     * Login, password reset and contact have no WHMCS hook that runs before the POST is acted on,
     * so they are checked here, while WHMCS loads hook files, before the page itself runs.
     */
    public static function guardEarlyForms(): void
    {
        try {
            $request = self::request();
            if ($request['cli'] || $request['admin'] || $request['method'] !== 'POST') {
                return;
            }

            $form = self::earlyForm($request);
            if ($form === null || !self::isEnabled($form)) {
                return;
            }

            $result = self::check($form);
            if ($result['success']) {
                return;
            }

            self::flash($form, $result['key']);
            self::redirect($request['base'] . self::EARLY_RETURN[$form]);
        } catch (\Throwable $e) {
            // Never break a page because of this module.
        }
    }

    /** @param array{script:string,route:string} $request */
    private static function earlyForm(array $request): ?string
    {
        $script = $request['script'];
        $route = $request['route'];

        if (self::post('username') !== '' && self::post('password') !== ''
            && ($script === 'dologin.php' || ($script === 'index.php' && in_array($route, ['/login', '/login/validate'], true)))
        ) {
            return 'login';
        }

        if (self::post('action') === 'reset' && self::post('email') !== ''
            && ($script === 'pwreset.php' || ($script === 'index.php' && strpos($route, '/password/reset') === 0))
        ) {
            return 'pwreset';
        }

        if ($script === 'contact.php' && self::post('action') === 'send') {
            return 'contact';
        }

        return null;
    }

    /**
     * For WHMCS validation hooks. Returns the error to show, or null to let WHMCS go on.
     * Acts only in the client area, on the form's own page, so the admin area and the API are left alone.
     */
    public static function validateHook(string $form): ?string
    {
        try {
            $request = self::request();
            if ($request['cli'] || $request['admin'] || !isset(self::HOOK_SCRIPTS[$form])
                || $request['script'] !== self::HOOK_SCRIPTS[$form] || !self::isEnabled($form)
            ) {
                return null;
            }

            $result = self::check($form);

            return $result['success'] ? null : $result['message'];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return array{success:bool,reason:string,key:string,message:string} */
    public static function check(string $form): array
    {
        if (isset(self::$checks[$form])) {
            return self::$checks[$form];
        }

        $token = self::post(self::FIELD);
        if ($token === '') {
            $result = ['success' => false, 'reason' => 'missing token', 'key' => 'required'];
        } elseif (strlen($token) > self::TOKEN_MAX) {
            $result = ['success' => false, 'reason' => 'token too long', 'key' => 'failed'];
        } else {
            $answer = self::verify($token, $form);
            $result = [
                'success' => $answer['success'],
                'reason'  => $answer['reason'],
                'key'     => $answer['unavailable'] ? 'unavailable' : 'failed',
            ];
        }

        if ($result['success']) {
            $result['key'] = '';
        } else {
            self::log($form, 'blocked', $result['reason']);
        }
        $result['message'] = $result['success'] ? '' : self::message($result['key']);

        return self::$checks[$form] = $result;
    }

    /** @return array{success:bool,reason:string,unavailable:bool} */
    private static function verify(string $token, string $form): array
    {
        $key = hash('sha256', $form . "\n" . $token);
        if (isset(self::$results[$key])) {
            return self::$results[$key];
        }
        if (self::reusePassed($key)) {
            return self::$results[$key] = ['success' => true, 'reason' => 'verified earlier in this session', 'unavailable' => false];
        }

        $fields = ['secret' => self::secret(), 'response' => $token];
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $fields['remoteip'] = $ip;
        }

        $reply = self::httpPost(self::verifyUrl(), $fields);
        self::moduleLog($fields, $reply);

        $data = json_decode($reply['body'], true);
        $codes = is_array($data) && isset($data['error-codes']) && is_array($data['error-codes'])
            ? array_map('strval', $data['error-codes'])
            : [];

        if (!is_array($data) || !array_key_exists('success', $data)
            || array_intersect($codes, ['missing-input-secret', 'invalid-input-secret', 'internal-error'])
        ) {
            // Cloudflare could not give an answer: down, unreachable, or the secret key is wrong.
            $reason = $codes ? implode(', ', $codes) : ($reply['error'] !== '' ? $reply['error'] : 'HTTP ' . $reply['status']);
            $open = self::setting('fail_open') === 'on';
            if ($open) {
                self::log($form, 'allowed', 'Cloudflare unavailable: ' . $reason);
            }
            $result = ['success' => $open, 'reason' => 'Cloudflare unavailable: ' . $reason, 'unavailable' => true];
        } elseif ($data['success'] !== true) {
            $result = ['success' => false, 'reason' => $codes ? implode(', ', $codes) : 'rejected', 'unavailable' => false];
        } elseif (isset($data['action']) && $data['action'] !== '' && $data['action'] !== $form) {
            // A token solved on another form (Cloudflare's testing keys send no action, so only a present one is compared).
            $result = ['success' => false, 'reason' => 'token issued for "' . $data['action'] . '"', 'unavailable' => false];
        } else {
            self::rememberPassed($key);
            $result = ['success' => true, 'reason' => 'ok', 'unavailable' => false];
        }

        return self::$results[$key] = $result;
    }

    /**
     * Tokens are single-use at Cloudflare. If WHMCS runs the same validation again in a later request
     * of the same session (a checkout step, say), the token already verified is accepted a couple more times.
     */
    private static function reusePassed(string $key): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION[self::SESSION_PASSED][$key])) {
            return false;
        }

        $entry = $_SESSION[self::SESSION_PASSED][$key];
        if (!is_array($entry) || time() - (int) ($entry['at'] ?? 0) > self::REUSE_TTL || (int) ($entry['uses'] ?? 0) >= self::REUSE_MAX) {
            unset($_SESSION[self::SESSION_PASSED][$key]);

            return false;
        }

        $_SESSION[self::SESSION_PASSED][$key]['uses'] = (int) $entry['uses'] + 1;

        return true;
    }

    private static function rememberPassed(string $key): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        $passed = isset($_SESSION[self::SESSION_PASSED]) && is_array($_SESSION[self::SESSION_PASSED]) ? $_SESSION[self::SESSION_PASSED] : [];
        $now = time();
        foreach ($passed as $k => $entry) {
            if (!is_array($entry) || $now - (int) ($entry['at'] ?? 0) > self::REUSE_TTL) {
                unset($passed[$k]);
            }
        }
        $passed[$key] = ['at' => $now, 'uses' => 0];
        $_SESSION[self::SESSION_PASSED] = array_slice($passed, -10, null, true);
    }

    private static function verifyUrl(): string
    {
        return defined('CF_TURNSTILE_VERIFY_URL') ? (string) CF_TURNSTILE_VERIFY_URL : self::VERIFY_URL;
    }

    /** @return array{status:int,body:string,error:string} */
    private static function httpPost(string $url, array $fields): array
    {
        $body = http_build_query($fields, '', '&');
        $agent = 'cf-turnstile-whmcs/' . self::VERSION;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_HTTPHEADER     => ['Accept: application/json'],
                CURLOPT_USERAGENT      => $agent,
            ]);
            $response = curl_exec($ch);
            $result = [
                'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                'body'   => is_string($response) ? $response : '',
                'error'  => $response === false ? curl_error($ch) : '',
            ];
            unset($ch);

            return $result;
        }

        $context = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\nUser-Agent: {$agent}\r\n",
            'content'       => $body,
            'timeout'       => 8,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0] . ' ', $m)) {
            $status = (int) $m[1];
        }

        return [
            'status' => $status,
            'body'   => is_string($response) ? $response : '',
            'error'  => $response === false ? 'request failed' : '',
        ];
    }

    // ------------------------------------------------------------------ feedback

    /** Remembers why the visitor is sent back; the message is translated on the page that shows it. */
    private static function flash(string $form, string $key): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_ERROR] = ['form' => $form, 'key' => $key, 'at' => time()];
        }
    }

    /** @return array{form:string,key:string}|null */
    private static function pullFlash(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION[self::SESSION_ERROR])) {
            return null;
        }

        $error = $_SESSION[self::SESSION_ERROR];
        unset($_SESSION[self::SESSION_ERROR]);
        if (!is_array($error) || time() - (int) ($error['at'] ?? 0) > self::REUSE_TTL) {
            return null;
        }

        return ['form' => (string) ($error['form'] ?? ''), 'key' => (string) ($error['key'] ?? 'failed')];
    }

    private static function redirect(string $location): void
    {
        header('Location: ' . $location, true, 303);
        exit;
    }

    private static function log(string $form, string $outcome, string $reason): void
    {
        if (self::setting('log_failures') !== 'on' || !function_exists('logActivity')) {
            return;
        }

        logActivity(sprintf('Cloudflare Turnstile: %s %s (%s)', $outcome, self::LOG_LABELS[$form] ?? $form, $reason));
    }

    private static function moduleLog(array $fields, array $reply): void
    {
        if (!function_exists('logModuleCall')) {
            return;
        }

        $masked = array_filter([$fields['secret'] ?? '', $fields['response'] ?? '']);
        logModuleCall(self::MODULE, 'siteverify', $fields, $reply['body'] !== '' ? $reply['body'] : $reply['error'], null, array_values($masked));
    }

    // ------------------------------------------------------------------ language

    /** Language of client-facing text: "pt-br", "en", or "" when WHMCS does not say. */
    private static function clientLanguage(array $vars = []): string
    {
        $choice = self::setting('message_language', 'auto');
        if ($choice === 'pt-br' || $choice === 'en') {
            return $choice;
        }

        $whmcs = self::whmcsLanguage($vars);
        if (strpos($whmcs, 'portuguese') === 0) {
            return 'pt-br';
        }

        return $whmcs === 'english' ? 'en' : '';
    }

    /** The client's WHMCS language name ("english", "portuguese-br"...), or "" when unknown. */
    private static function whmcsLanguage(array $vars): string
    {
        if (!empty($vars['language']) && is_string($vars['language'])) {
            return strtolower($vars['language']);
        }

        try {
            if (class_exists('Lang') && is_callable(['Lang', 'getName'])) {
                $name = (string) \Lang::getName();
                if ($name !== '') {
                    return strtolower($name);
                }
            }
        } catch (\Throwable $e) {
            // Not available this early in the request.
        }

        $locale = $GLOBALS['_LANG']['locale'] ?? '';
        if (is_string($locale) && stripos($locale, 'pt') === 0) {
            return 'portuguese-br';
        }

        return isset($_SESSION['Language']) && is_string($_SESSION['Language']) ? strtolower($_SESSION['Language']) : '';
    }

    private static function message(string $key, array $vars = []): string
    {
        $lang = self::translations(self::clientLanguage($vars) === 'pt-br' ? 'portuguese-br' : 'english');

        return $lang['client_' . $key] ?? $key;
    }

    /** @return array<string,string> */
    public static function translations(string $language): array
    {
        static $cache = [];

        $file = dirname(__DIR__) . '/lang/' . ($language === 'portuguese-br' ? 'portuguese-br' : 'english') . '.php';
        if (!isset($cache[$file])) {
            $_ADDONLANG = [];
            include $file;
            $cache[$file] = $_ADDONLANG;
        }

        return $cache[$file];
    }

    // ------------------------------------------------------------------ client area output

    public static function footer(array $vars): string
    {
        try {
            $request = self::request();
            $forms = $request['admin'] ? [] : self::enabledForms();
            if (!$forms) {
                return '';
            }

            $script = @file_get_contents(dirname(__DIR__) . '/assets/cf-turnstile.js');
            if (!is_string($script) || $script === '') {
                return '';
            }

            $language = self::clientLanguage($vars);
            $flash = self::pullFlash();
            $theme = self::setting('theme', 'auto');
            $size = self::setting('size', 'flexible');
            $config = [
                'siteKey'  => self::setting('site_key'),
                'theme'    => in_array($theme, ['auto', 'light', 'dark'], true) ? $theme : 'auto',
                'size'     => in_array($size, ['normal', 'flexible', 'compact'], true) ? $size : 'flexible',
                'language' => $language !== '' ? $language : 'auto',
                'field'    => self::FIELD,
                'apiUrl'   => self::API_URL,
                'forms'    => $forms,
                'script'   => $request['script'],
                'messages' => [
                    'required'    => self::message('required', $vars),
                    'failed'      => self::message('failed', $vars),
                    'unavailable' => self::message('unavailable', $vars),
                ],
                'error'    => $flash ? ['form' => $flash['form'], 'message' => self::message($flash['key'], $vars)] : null,
            ];

            $json = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return "<script>window.CfTurnstileConfig = {$json};</script>\n<script>\n{$script}</script>\n";
        } catch (\Throwable $e) {
            return '';
        }
    }

    // ------------------------------------------------------------------ admin page helpers

    /** Sends a dummy token with the saved secret: Cloudflare's error code tells whether the secret is valid. */
    public static function testSecret(): array
    {
        $secret = self::secret();
        if ($secret === '') {
            return ['level' => 'danger', 'key' => 'test_no_secret', 'detail' => ''];
        }

        $reply = self::httpPost(self::verifyUrl(), ['secret' => $secret, 'response' => 'cf-turnstile-connection-test']);
        $data = json_decode($reply['body'], true);
        if (!is_array($data) || !array_key_exists('success', $data)) {
            return ['level' => 'danger', 'key' => 'test_unreachable', 'detail' => $reply['error'] !== '' ? $reply['error'] : 'HTTP ' . $reply['status']];
        }

        $codes = isset($data['error-codes']) && is_array($data['error-codes']) ? array_map('strval', $data['error-codes']) : [];
        if (!empty($data['metadata']['result_with_testing_key'])) {
            return ['level' => 'warning', 'key' => 'test_testing_key', 'detail' => ''];
        }
        if (array_intersect($codes, ['missing-input-secret', 'invalid-input-secret'])) {
            return ['level' => 'danger', 'key' => 'test_bad_secret', 'detail' => ''];
        }
        if (in_array('invalid-input-response', $codes, true)) {
            return ['level' => 'success', 'key' => 'test_ok', 'detail' => ''];
        }

        return ['level' => 'warning', 'key' => 'test_unexpected', 'detail' => $codes ? implode(', ', $codes) : substr($reply['body'], 0, 200)];
    }

    public static function nativeCaptchaEnabled(): bool
    {
        try {
            return (string) Capsule::table('tblconfiguration')->where('setting', 'CaptchaSetting')->value('value') !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<int,object> */
    public static function recentBlocks(int $limit = 10): array
    {
        try {
            $rows = Capsule::table('tblactivitylog')
                ->where('description', 'like', 'Cloudflare Turnstile:%')
                ->orderBy('id', 'desc')
                ->limit($limit)
                ->get(['date', 'description', 'ipaddr']);
            $list = [];
            foreach ($rows as $row) {
                $list[] = $row;
            }

            return $list;
        } catch (\Throwable $e) {
            return [];
        }
    }
}
