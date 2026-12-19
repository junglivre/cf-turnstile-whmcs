# Cloudflare Turnstile for WHMCS

[![CI](https://github.com/junglivre/cf-turnstile-whmcs/actions/workflows/ci.yml/badge.svg)](https://github.com/junglivre/cf-turnstile-whmcs/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/junglivre/cf-turnstile-whmcs?label=release)](https://github.com/junglivre/cf-turnstile-whmcs/releases/latest)
![WHMCS 8.x and 9.x](https://img.shields.io/badge/WHMCS-8.x%20%7C%209.x-1f6feb)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
[![MIT license](https://img.shields.io/badge/license-MIT-2ea44f)](LICENSE)

**English** · [Português](README.pt-BR.md)

Cloudflare Turnstile for the WHMCS client area. It stops bot sign-ups, password guessing and form spam, and most real customers never see a puzzle.

<p align="center">
  <img src="docs/login-en.png" width="380" alt="WHMCS client area login form, Lagom 2 theme, with the Cloudflare Turnstile widget above the Login button">
</p>

## Features

- **Six forms, each with its own switch:** login, registration, password reset, contact, new ticket and checkout.
- **Checked on the server before WHMCS acts.** A bot that posts straight to `/login` or `/register.php` gets no account, no e-mail and no order. Hiding the widget changes nothing.
- **Works with any client theme.** Forms are found by their fields, not by theme-specific CSS. Built against Lagom 2 on WHMCS 9.1.1. For an unusual layout, put `<div data-cf-turnstile></div>` where the widget should go.
- **Leaves staff and integrations alone.** The admin area, the API (`AddClient`, `OpenTicket`…) and cron are never checked.
- **Clear errors in the visitor's language** (English and Brazilian Portuguese). On registration, tickets and checkout, WHMCS keeps what was typed.
- **A module page** with the setup status, a button that tests the secret key against Cloudflare, and the latest blocked submissions.
- **No dependencies:** one PHP class and a small vanilla JavaScript file. The secret key never reaches the browser.

## Requirements

- WHMCS 8.x or 9.x, on PHP 7.4 or newer.
- Outbound HTTPS from the WHMCS server to `challenges.cloudflare.com`.
- A free Cloudflare account. The site does not need to use Cloudflare's proxy.

## Installation

1. **Create the widget.** In the Cloudflare dashboard, open **Turnstile › Add widget**, add your WHMCS hostname (for example `billing.example.com`), choose **Managed**, and copy the **Site Key** and the **Secret Key**.
2. **Upload the module.** Download `cf-turnstile-whmcs-<version>.zip` from [Releases](https://github.com/junglivre/cf-turnstile-whmcs/releases/latest) and extract it into your WHMCS root. You should end up with `modules/addons/cf_turnstile/`.
3. **Activate it.** In WHMCS, go to **Configuration › System Settings › Addon Modules**, activate **CF Turnstile** and click **Configure**. Paste both keys, tick the forms to protect, and give your admin role access to the module.
4. **Test the key.** Open **Addons › CF Turnstile** and click **Test secret key**.
5. **Turn off the built-in captcha** in **Configuration › System Settings › General Settings › Security**, so visitors don't get two challenges.

Then log out and try each form you turned on.

> [!NOTE]
> Keep the folder name `cf_turnstile`, with an underscore. WHMCS uses it as the prefix of the module's PHP functions.

## Settings

| Setting | What it does |
| --- | --- |
| **Site Key** / **Secret Key** | From your Turnstile widget. Until both are saved, the module does nothing. |
| **Protect …** | One switch per form. |
| **Theme** | `auto` follows the visitor's light or dark preference. `light` and `dark` force one. |
| **Size** | `flexible` fills the form width. `normal` is 300 px, `compact` is 150 px. |
| **Language** | `auto` follows the client's WHMCS language. `en` and `pt-br` force one. |
| **If Cloudflare is unreachable** | Unticked, the default: submissions are blocked while Cloudflare can't answer or rejects the secret key. Ticked: they go through, and the Activity Log says so. |
| **Log blocked submissions** | Writes each block to the Activity Log, for example `Cloudflare Turnstile: blocked login (missing token)`. |

## How each form is checked

| Form | Request | When it is checked | If the check fails |
| --- | --- | --- | --- |
| Login | POST to `/login`, `index.php?rp=/login` or `dologin.php` | While WHMCS loads hooks, before the password is checked | Back to the login page, with the message |
| Password reset | POST to `/password/reset` or `pwreset.php` (the e-mail step) | Same | Back to the reset page |
| Contact | POST to `contact.php` | Same, before the message is sent | Back to the contact page |
| Registration | `register.php` | `ClientDetailsValidation` hook | WHMCS shows the error and keeps the form filled in |
| New ticket | `submitticket.php` | `TicketOpenValidation` hook | Same |
| Checkout | `cart.php` | `ShoppingCartValidateCheckout` hook, before the order and invoice exist | Same |

Each widget sends its form's name as the Turnstile *action*, and the server refuses a token solved on a different form. A token is good for one submission. If WHMCS validates the same submission again in the same session, the token is accepted up to two more times within five minutes.

## Placing the widget yourself

The widget goes right above the form's submit button, outside any wrapper that holds only buttons. To pick the spot, add an empty element with `data-cf-turnstile` inside the form, in your theme's template:

```html
<div data-cf-turnstile></div>
```

If a form is added to the page after it loads (in a modal, for example), call `window.CfTurnstile.scan()` once it is there. Each form gets one widget at most.

## Troubleshooting

- **A form has no widget.** Check that the form is switched on and that both keys are saved. If your theme builds the form with JavaScript, call `CfTurnstile.scan()` afterwards, or add a `data-cf-turnstile` slot.
- **"The security check failed" every time.** The Turnstile widget in Cloudflare must list your WHMCS hostname.
- **"The security check is unavailable right now."** Either the server cannot reach Cloudflare (a firewall blocking outbound HTTPS, usually) or the secret key is wrong. **Test secret key** tells which. The Module Log (**Configuration › System Logs › Module Log**, once enabled) shows every call, with the keys masked.
- **Two captchas on the same form.** Turn off the WHMCS built-in captcha.
- **WHMCS as an OAuth provider.** The "Log in with WHMCS" page for third-party apps posts to `dologin.php` from a page the module can't put a widget on. If you use it, leave login protection off.

## Upgrading

Replace the `modules/addons/cf_turnstile` folder with the new one. Settings are kept in the database.

## Development

```bash
tests/run.sh
```

This runs the integration tests: the module runs inside a small WHMCS stand-in on PHP's built-in server and talks to a fake siteverify. It needs PHP 7.4 or newer with the curl extension. Set `PHP=/path/to/php` to pick a version.

To see the widget, start the stand-in and open <http://127.0.0.1:8080/login>. It uses Cloudflare's [testing keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/) from `tests/harness/demo-settings.json`, so no account is needed:

```bash
php -S 127.0.0.1:8080 tests/harness/router.php
```

The stand-in covers the module's own logic and markup. It is not WHMCS, so try a new version on a staging WHMCS before production.

## License

[MIT](LICENSE) © Jung
