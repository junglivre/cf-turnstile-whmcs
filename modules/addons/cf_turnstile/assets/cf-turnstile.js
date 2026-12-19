/*!
 * cf-turnstile for WHMCS - https://github.com/junglivre/cf-turnstile-whmcs
 * Puts a Cloudflare Turnstile widget in the client area forms enabled in the module.
 * Forms are recognised by their fields, so any theme works; the server checks the same forms.
 */
(function (window, document) {
    'use strict';

    var cfg = window.CfTurnstileConfig;
    if (!cfg || !cfg.siteKey || !cfg.forms || window.CfTurnstile) {
        return;
    }

    var SUBMIT = 'button[type="submit"], input[type="submit"]';
    var FIELDS = 'input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="image"]), select, textarea';
    var PREFERRED_SUBMIT = { ticket: '#openTicketSubmit', cart: '#btnCompleteOrder' };

    var widgets = [];
    var apiRequested = false;
    var errorShown = false;

    function field(form, name) {
        return form.querySelector('[name="' + name + '"]');
    }

    function fieldValue(form, name) {
        var el = field(form, name);
        return el ? String(el.value) : null;
    }

    function target(form) {
        return (form.getAttribute('action') || '').toLowerCase();
    }

    // Each test matches a request the module checks on the server (see lib/Turnstile.php).
    var detectors = {
        login: function (form) {
            return !!(field(form, 'username') && field(form, 'password')) &&
                /(dologin\.php|[\/=]login\/?)([?#]|$)/.test(target(form));
        },
        register: function (form) {
            return cfg.script === 'register.php' && fieldValue(form, 'register') === 'true';
        },
        pwreset: function (form) {
            return fieldValue(form, 'action') === 'reset' && !!field(form, 'email');
        },
        contact: function (form) {
            return cfg.script === 'contact.php' && fieldValue(form, 'action') === 'send';
        },
        ticket: function (form) {
            return cfg.script === 'submitticket.php' && !!(form.querySelector('#openTicketSubmit') ||
                (field(form, 'subject') && form.querySelector('textarea[name="message"]')));
        },
        cart: function (form) {
            return cfg.script === 'cart.php' && (form.id === 'frmCheckout' || !!form.querySelector('#btnCompleteOrder'));
        }
    };

    // Right above the submit button, outside any wrapper that holds only buttons.
    function place(form, type, box) {
        var slot = form.querySelector('[data-cf-turnstile]');
        if (slot) {
            slot.appendChild(box);
            return;
        }

        var submit = (PREFERRED_SUBMIT[type] && form.querySelector(PREFERRED_SUBMIT[type])) ||
            form.querySelector(SUBMIT) || form.querySelector('button:not([type])');
        if (!submit) {
            form.appendChild(box);
            return;
        }

        var anchor = submit;
        while (anchor.parentElement && anchor.parentElement !== form && !anchor.parentElement.querySelector(FIELDS)) {
            anchor = anchor.parentElement;
        }
        anchor.parentElement.insertBefore(box, anchor);
    }

    // A message from the server (why the visitor is back on this page) stays until the next submit;
    // the "complete the check first" one goes away as soon as Turnstile has a token.
    function message(entry, text, fromServer) {
        entry.fromServer = !!(text && fromServer);
        if (!text) {
            if (entry.message) {
                entry.message.parentNode.removeChild(entry.message);
                entry.message = null;
            }
            return;
        }

        if (!entry.message) {
            entry.message = document.createElement('div');
            entry.message.className = 'cf-turnstile-message alert alert-danger';
            entry.message.setAttribute('role', 'alert');
            entry.box.parentNode.insertBefore(entry.message, entry.box.nextSibling);
        }
        entry.message.textContent = text;
    }

    function hasToken(entry) {
        var input = entry.form.querySelector('input[name="' + cfg.field + '"]');
        return !!(input && input.value);
    }

    // Blocks a submit made before Turnstile has a token, and undoes the theme's "disable on click".
    function guard(entry) {
        entry.form.addEventListener('click', function (event) {
            var button = event.target && event.target.closest ? event.target.closest('button, input[type="submit"]') : null;
            if (button && entry.form.contains(button)) {
                entry.clicked = button;
                entry.clickedWasDisabled = button.disabled || button.classList.contains('disabled');
            }
        }, true);

        entry.form.addEventListener('submit', function (event) {
            if (hasToken(entry)) {
                message(entry, '');
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            message(entry, cfg.messages.required);
            window.setTimeout(function () {
                if (entry.clicked && !entry.clickedWasDisabled) {
                    entry.clicked.disabled = false;
                    entry.clicked.classList.remove('disabled');
                }
            }, 0);
        }, true);
    }

    function render(entry) {
        if (entry.widgetId !== undefined || !window.turnstile) {
            return;
        }
        entry.widgetId = window.turnstile.render(entry.box, {
            sitekey: cfg.siteKey,
            action: entry.type,
            theme: cfg.theme,
            size: cfg.size,
            language: cfg.language,
            'response-field-name': cfg.field,
            callback: function () {
                if (!entry.fromServer) {
                    message(entry, '');
                }
            },
            'error-callback': function () {
                message(entry, cfg.messages.failed);
            }
        });
    }

    // Turnstile never draws narrower than 300px (150px when compact). In a
    // narrower form, like the Lagom login card, the widget would stick out past
    // the fields, so it is scaled down to the width the form has.
    function fit(entry) {
        var box = entry.box;
        var parent = box.parentNode;
        if (!parent || !parent.clientWidth) {
            return;
        }
        var min = cfg.size === 'compact' ? 150 : 300;
        var css = window.getComputedStyle(parent);
        var room = parent.clientWidth - parseFloat(css.paddingLeft) - parseFloat(css.paddingRight);
        var scale = room < min ? room / min : 1;
        var rtl = window.getComputedStyle(box).direction === 'rtl';
        var side = scale < 1 ? Math.round(room - min) + 'px' : '0';
        var bottom = 12 - (scale < 1 ? box.offsetHeight * (1 - scale) : 0);
        box.style.width = scale < 1 ? min + 'px' : '';
        box.style.transform = scale < 1 ? 'scale(' + scale.toFixed(4) + ')' : '';
        box.style.transformOrigin = rtl ? 'right top' : 'left top';
        box.style.margin = '12px ' + (rtl ? '0' : side) + ' ' + bottom.toFixed(1) + 'px ' + (rtl ? side : '0');
    }

    function watchWidth(entry) {
        var queued = false;
        var queue = function () {
            if (queued) {
                return;
            }
            queued = true;
            window.requestAnimationFrame(function () {
                queued = false;
                fit(entry);
            });
        };
        if (window.ResizeObserver) {
            var observer = new window.ResizeObserver(queue);
            observer.observe(entry.box.parentNode);
            observer.observe(entry.box);
        } else {
            window.addEventListener('resize', queue);
        }
        queue();
    }

    function renderAll() {
        for (var i = 0; i < widgets.length; i++) {
            render(widgets[i]);
        }
    }

    function loadApi() {
        if (window.turnstile) {
            renderAll();
            return;
        }
        window.cfTurnstileOnload = renderAll;
        if (apiRequested) {
            return;
        }
        apiRequested = true;
        var script = document.createElement('script');
        script.src = cfg.apiUrl;
        script.async = true;
        script.defer = true;
        document.head.appendChild(script);
    }

    function attach(form, type) {
        form.setAttribute('data-cf-turnstile-form', type);
        var box = document.createElement('div');
        box.className = 'cf-turnstile-widget';
        box.style.margin = '12px 0';
        place(form, type, box);

        var entry = { form: form, type: type, box: box, message: null };
        widgets.push(entry);
        guard(entry);
        watchWidth(entry);
        render(entry);
    }

    function showServerError() {
        if (errorShown || !cfg.error || !cfg.error.message) {
            return;
        }
        for (var i = 0; i < widgets.length; i++) {
            if (widgets[i].type === cfg.error.form) {
                message(widgets[i], cfg.error.message, true);
                errorShown = true;
                return;
            }
        }
    }

    // Safe to call again (for forms added later); a form gets one widget at most.
    function scan() {
        var forms = document.getElementsByTagName('form');
        for (var i = 0; i < forms.length; i++) {
            var form = forms[i];
            if (form.hasAttribute('data-cf-turnstile-form')) {
                continue;
            }
            for (var t = 0; t < cfg.forms.length; t++) {
                var type = cfg.forms[t];
                if (detectors[type] && detectors[type](form)) {
                    attach(form, type);
                    break;
                }
            }
        }
        if (widgets.length) {
            loadApi();
        }
        showServerError();
    }

    window.CfTurnstile = { scan: scan };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})(window, document);
