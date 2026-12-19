# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-19

First release.

### Added

- Cloudflare Turnstile on six client area forms, each with its own switch: login, registration, password reset, contact, new ticket and checkout.
- Server-side checks before WHMCS acts: login, password reset and contact while WHMCS loads hooks; registration, tickets and checkout through the WHMCS validation hooks, which keep what the visitor typed.
- Forms found by their fields, so any client theme works; `data-cf-turnstile` slot and `window.CfTurnstile.scan()` for unusual layouts.
- The widget shrinks to fit forms narrower than Turnstile's 300px minimum, such as the Lagom 2 login card.
- Each widget sends its form as the Turnstile action, and the server refuses a token solved on another form.
- The admin area, the API and cron are never checked.
- **If Cloudflare is unreachable** setting, and Activity Log entries for blocked submissions.
- Module page with the setup status, a secret key test and the latest blocked submissions.
- English and Brazilian Portuguese, for both visitors and the module page.
- Integration tests and CI on PHP 7.4 to 8.4.

[1.0.0]: https://github.com/junglivre/cf-turnstile-whmcs/releases/tag/v1.0.0
