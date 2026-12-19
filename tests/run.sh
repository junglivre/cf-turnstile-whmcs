#!/usr/bin/env bash
# Integration tests for cf-turnstile.
#
# The module runs inside a small WHMCS stand-in (PHP's built-in server, tests/harness/router.php)
# and talks to a stand-in for Cloudflare's siteverify (tests/harness/siteverify.php).
# Needs PHP 7.4+ with the curl extension, and curl. Usage: tests/run.sh  (PHP=/path/to/php to pick one)

set -uo pipefail

ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
H="$ROOT/tests/harness"
PHP=${PHP:-php}
free_port() { "$PHP" -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($s, false), ":"), 1);'; }
APP_PORT=${APP_PORT:-$(free_port)}
CF_PORT=${CF_PORT:-$(free_port)}
APP="http://127.0.0.1:$APP_PORT"
WORK=$(mktemp -d)

export CFTS_SETTINGS="$WORK/settings.json" CFTS_ACTIVITY="$WORK/activity.log" CFTS_MODULELOG="$WORK/module.log"
export CFTS_MOCK_STATE="$WORK/used.txt" CFTS_MOCK_CALLS="$WORK/calls.log"
export CFTS_VERIFY_URL="http://127.0.0.1:$CF_PORT/siteverify"
touch "$CFTS_ACTIVITY" "$CFTS_MOCK_CALLS"

pids=()
cleanup() {
    for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null; done
    wait 2>/dev/null
    rm -rf "$WORK"
}
trap cleanup EXIT

"$PHP" -S "127.0.0.1:$CF_PORT" "$H/siteverify.php" >"$WORK/cf.log" 2>&1 &
pids+=($!)
"$PHP" -S "127.0.0.1:$APP_PORT" "$H/router.php" >"$WORK/app.log" 2>&1 &
pids+=($!)
up=0
for _ in $(seq 50); do
    if curl -s "$APP/login" | grep -q '<form' && curl -s -d secret=x "http://127.0.0.1:$CF_PORT/" | grep -q 'invalid-input-secret'; then
        up=1
        break
    fi
    sleep 0.1
done
if [[ $up -ne 1 ]]; then
    echo "Test servers did not start:" >&2
    cat "$WORK/app.log" "$WORK/cf.log" >&2
    exit 1
fi
: >"$CFTS_MOCK_CALLS"

# settings [key=value ...]: every form on, valid keys, logging on; arguments override.
settings() {
    "$PHP" -r '
        $s = ["site_key" => "1x00000000000000000000AA", "secret_key" => "test-secret", "log_failures" => "on",
              "enable_login" => "on", "enable_register" => "on", "enable_pwreset" => "on",
              "enable_contact" => "on", "enable_ticket" => "on", "enable_cart" => "on"];
        foreach (array_slice($argv, 1) as $arg) { $kv = explode("=", $arg, 2); $s[$kv[0]] = $kv[1] ?? ""; }
        file_put_contents(getenv("CFTS_SETTINGS"), json_encode($s));
    ' -- "$@"
}

JAR="$WORK/jar"
request() { # request METHOD PATH [curl args...] -> CODE, LOCATION, BODY
    local method=$1 path=$2 out
    shift 2
    out=$(curl -s -X "$method" -o "$WORK/body" -w '%{http_code} %{redirect_url}' -b "$JAR" -c "$JAR" "$@" "$APP$path")
    CODE=${out%% *}
    LOCATION=${out#* }
    BODY=$(cat "$WORK/body")
}
get() { request GET "$1"; }
post() { # post PATH key=value ...
    local path=$1 args=()
    shift
    for kv in "$@"; do args+=(--data-urlencode "$kv"); done
    request POST "$path" "${args[@]}"
}

passed=0
failed=0
ok() { # ok DESCRIPTION CONDITION
    if eval "$2"; then
        passed=$((passed + 1))
        printf '  ok    %s\n' "$1"
    else
        failed=$((failed + 1))
        printf '  FAIL  %s\n        code=%s location=%s\n        body=%.300s\n' "$1" "$CODE" "$LOCATION" "$BODY"
    fi
}
section() { printf '\n%s\n' "$1"; }
calls() { wc -l <"$CFTS_MOCK_CALLS" | tr -d ' '; }
activity() { tail -n 1 "$CFTS_ACTIVITY"; }
LOGIN=(username=client@example.com password=secret)

section "Without keys the module stays out of the way"
settings site_key= secret_key=
get /login
ok "no widget on the login page" '[[ $CODE == 200 && $BODY != *CfTurnstileConfig* ]]'
post /login "${LOGIN[@]}"
ok "login is not checked" '[[ $BODY == "PROCESSED /index.php" ]]'

section "Widget"
settings
get /login
ok "login page gets the widget script" '[[ $BODY == *"window.CfTurnstileConfig"* && $BODY == *"cf-turnstile for WHMCS"* ]]'
ok "every enabled form is listed" '[[ $BODY == *"\"forms\":[\"login\",\"register\",\"pwreset\",\"contact\",\"ticket\",\"cart\"]"* ]]'
ok "site key is there, secret key is not" '[[ $BODY == *"1x00000000000000000000AA"* && $BODY != *"test-secret"* ]]'
ok "English messages by default" '[[ $BODY == *"Please complete the security check"* && $BODY == *"\"language\":\"en\""* ]]'
get "/login?lang=portuguese-br"
ok "Portuguese for a Portuguese client" '[[ $BODY == *"Conclua a verificação de segurança"* && $BODY == *"\"language\":\"pt-br\""* ]]'
settings message_language=pt-br
get /login
ok "language setting overrides the client's" '[[ $BODY == *"Conclua a verificação"* ]]'
settings enable_login= enable_register= enable_pwreset= enable_contact= enable_ticket= enable_cart=
get /login
ok "no script when no form is protected" '[[ $BODY != *CfTurnstileConfig* ]]'

section "Login (checked before WHMCS sees the password)"
settings
post /login "${LOGIN[@]}"
ok "no token: sent back to the login page" '[[ $CODE == 303 && $LOCATION == "$APP/login.php" ]]'
ok "and it is logged" '[[ $(activity) == *"blocked login (missing token)"* ]]'
get /login
ok "the error is shown on the next page" '[[ $BODY == *"\"error\":{\"form\":\"login\",\"message\":\"Please complete the security check"* ]]'
get /login
ok "only once" '[[ $BODY == *"\"error\":null"* ]]'
post /login "${LOGIN[@]}"
get "/login?lang=portuguese-br"
ok "in the language of the page that shows it" '[[ $BODY == *"\"error\":{\"form\":\"login\",\"message\":\"Conclua a verificação"* ]]'
post /login "${LOGIN[@]}" cf-turnstile-response=good-login-1
ok "valid token: WHMCS gets the login" '[[ $BODY == "PROCESSED /index.php" ]]'
ok "the visitor IP goes to Cloudflare" '[[ $(tail -n 1 "$CFTS_MOCK_CALLS") == *"\"remoteip\":\"127.0.0.1\""* ]]'
before=$(calls)
post /login "${LOGIN[@]}" cf-turnstile-response=good-login-1
ok "same token again, same session: accepted without asking Cloudflare" '[[ $BODY == "PROCESSED /index.php" && $(calls) == "$before" ]]'
post /login "${LOGIN[@]}" cf-turnstile-response=good-login-1
post /login "${LOGIN[@]}" cf-turnstile-response=good-login-1
ok "but only twice" '[[ $CODE == 303 ]]'
JAR="$WORK/jar2"
post /login "${LOGIN[@]}" cf-turnstile-response=good-login-1
ok "same token from another session: rejected" '[[ $CODE == 303 && $(activity) == *"timeout-or-duplicate"* ]]'
JAR="$WORK/jar"
post "/index.php?rp=/login" "${LOGIN[@]}"
ok "index.php?rp=/login is checked too" '[[ $CODE == 303 ]]'
post /dologin.php "${LOGIN[@]}"
ok "so is dologin.php" '[[ $CODE == 303 && $LOCATION == "$APP/login.php" ]]'
post /login "${LOGIN[@]}" cf-turnstile-response=good-register-1
ok "token solved on another form: rejected" '[[ $CODE == 303 && $(activity) == *"token issued for \\\"register\\\""* ]]'
post /login "${LOGIN[@]}" cf-turnstile-response=no-action
ok "token without action (testing keys): accepted" '[[ $BODY == "PROCESSED /index.php" ]]'
post /login "${LOGIN[@]}" cf-turnstile-response=forged
ok "forged token: rejected" '[[ $CODE == 303 && $(activity) == *"invalid-input-response"* ]]'

section "Password reset, contact form"
post /password/reset action=reset email=client@example.com
ok "reset without token: back to pwreset.php" '[[ $CODE == 303 && $LOCATION == "$APP/pwreset.php" ]]'
post /pwreset.php action=reset email=client@example.com
ok "pwreset.php is checked too" '[[ $CODE == 303 ]]'
post /password/reset action=reset email=client@example.com cf-turnstile-response=good-pwreset-1
ok "reset with token goes through" '[[ $BODY == "PROCESSED /index.php" ]]'
post /contact.php action=send name=A email=a@example.com subject=S message=M
ok "contact without token: back to contact.php" '[[ $CODE == 303 && $LOCATION == "$APP/contact.php" ]]'
post /contact.php action=send name=A email=a@example.com subject=S message=M cf-turnstile-response=good-contact-1
ok "contact with token goes through" '[[ $BODY == "PROCESSED /contact.php" ]]'

section "Registration, ticket, checkout (WHMCS validation hooks)"
post /register.php register=true firstname=A email=a@example.com
ok "registration without token: WHMCS shows the error" '[[ $BODY == "ERRORS: "*"Please complete the security check"* ]]'
post /register.php register=true firstname=A email=a@example.com cf-turnstile-response=good-register-2
ok "registration with token goes through" '[[ $BODY == "PROCESSED /register.php" ]]'
post "/submitticket.php?step=3" subject=S message=M
ok "ticket without token: error" '[[ $BODY == "ERRORS: "* ]]'
post "/submitticket.php?step=3" subject=S message=M cf-turnstile-response=good-ticket-1
ok "ticket with token goes through" '[[ $BODY == "PROCESSED /submitticket.php" ]]'
post "/cart.php?a=checkout" submit=true firstname=A
ok "checkout without token: error" '[[ $BODY == "ERRORS: "* ]]'
post "/cart.php?a=checkout" submit=true firstname=A cf-turnstile-response=good-cart-1
ok "checkout with token goes through" '[[ $BODY == "PROCESSED /cart.php" ]]'

section "Admin area and API are left alone"
post /admin/dologin.php username=admin password=secret
ok "admin login" '[[ $BODY == "PROCESSED /admin/dologin.php" ]]'
post /admin/clients.php firstname=A email=a@example.com
ok "admin creating a client" '[[ $BODY == "PROCESSED /admin/clients.php" ]]'
post /includes/api.php action=AddClient firstname=A
ok "API AddClient" '[[ $BODY == "PROCESSED /includes/api.php" ]]'
post /includes/api.php action=OpenTicket subject=S
ok "API OpenTicket" '[[ $BODY == "PROCESSED /includes/api.php" ]]'
post "/submitticket.php?step=3" subject=S message=M isadmin=1
ok "ticket flagged as opened by staff" '[[ $BODY == "PROCESSED /submitticket.php" ]]'

section "Switches"
settings enable_login=
post /login "${LOGIN[@]}"
ok "login off: not checked" '[[ $BODY == "PROCESSED /index.php" ]]'
settings log_failures=
lines=$(wc -l <"$CFTS_ACTIVITY")
post /contact.php action=send name=A email=a@example.com subject=S message=M
ok "logging off: blocked but not logged" '[[ $CODE == 303 && $(wc -l <"$CFTS_ACTIVITY") == "$lines" ]]'

section "When Cloudflare cannot answer"
settings
post /login "${LOGIN[@]}" cf-turnstile-response=http-500
ok "service error, fail closed: blocked" '[[ $CODE == 303 && $(activity) == *"Cloudflare unavailable: HTTP 500"* ]]'
get /login
ok "with the 'unavailable' message" '[[ $BODY == *"unavailable right now"* ]]'
settings fail_open=on
post /login "${LOGIN[@]}" cf-turnstile-response=http-500
ok "service error, fail open: let through and logged" '[[ $BODY == "PROCESSED /index.php" && $(activity) == *"allowed login (Cloudflare unavailable"* ]]'
settings secret_key=wrong-secret
post /login "${LOGIN[@]}" cf-turnstile-response=good-login-2
ok "wrong secret key, fail closed: blocked" '[[ $CODE == 303 && $(activity) == *"invalid-input-secret"* ]]'
ok "secret and token are masked in the module log" '[[ $(tail -n 1 "$CFTS_MODULELOG") == *"wrong-secret"*"good-login-2"* ]]'

section "Admin page"
settings
get /admin/addonmodules.php
ok "renders the status" '[[ $CODE == 200 && $BODY == *"Protected forms"* && $BODY == *"Active on 6 form(s)"* ]]'
ok "never prints the secret" '[[ $BODY != *"test-secret"* ]]'
ok "lists recent blocks" '[[ $BODY == *"blocked login (Cloudflare unavailable: invalid-input-secret)"* ]]'
post /admin/addonmodules.php cf_turnstile_action=test
ok "test without CSRF token is refused" '[[ $CODE == 403 ]]'
post /admin/addonmodules.php cf_turnstile_action=test token=test-csrf
ok "test with a good secret" '[[ $BODY == *"Cloudflare accepted the secret key"* ]]'
settings secret_key=wrong-secret
post /admin/addonmodules.php cf_turnstile_action=test token=test-csrf
ok "test with a bad secret" '[[ $BODY == *"rejected the secret key"* ]]'
settings _native_captcha=on
get "/admin/addonmodules.php?adminlang=portuguese-br"
ok "Portuguese, with the double-captcha warning" '[[ $BODY == *"Formulários protegidos"* && $BODY == *"captcha nativo do WHMCS também está ligado"* ]]'

section "Module definition"
"$PHP" -r '
    define("WHMCS", true);
    require $argv[1] . "/tests/harness/whmcs.php";
    require $argv[1] . "/modules/addons/cf_turnstile/cf_turnstile.php";
    $config = cf_turnstile_config();
    echo $config["version"], " ", count($config["fields"]);
' "$ROOT" >"$WORK/config.out" 2>&1
CODE=- LOCATION=- BODY=$(cat "$WORK/config.out")
ok "config reports the version and every setting" '[[ $BODY == "1.0.0 13" ]]'

if grep -q -i -E 'fatal|warning|notice|deprecated' "$WORK/app.log"; then
    failed=$((failed + 1))
    printf '\n  FAIL  PHP printed errors:\n'
    grep -i -E 'fatal|warning|notice|deprecated' "$WORK/app.log" | head -20
fi

printf '\n%d passed, %d failed\n' "$passed" "$failed"
[[ $failed -eq 0 ]]
