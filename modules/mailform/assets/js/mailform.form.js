// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * mailform.form.js — the public contact form the [mailform] shortcode renders.
 *
 * Intercepts submit and POSTs the form to /api (Mailform_Service_Mailform::send), then shows the server's
 * message. The fields are cleared ONLY on success: a message that did not send stays in the box so the
 * visitor can try again. Without JS the form still works as a plain POST to /api.
 */
(function () {
    function notify(box, message, cls) {
        if (window.TigerDOM && TigerDOM.notify) { TigerDOM.notify(box, message, { type: cls }); return; }
        if (box) {
            box.innerHTML = '<div class="alert alert-' + (cls === 'success' ? 'success' : 'danger') + '" role="alert"></div>';
            box.firstChild.textContent = message;
        }
    }

    function markFields(form, errors) {
        var fields = form.querySelectorAll('.is-invalid');
        for (var i = 0; i < fields.length; i++) { fields[i].classList.remove('is-invalid'); }
        Object.keys(errors || {}).forEach(function (name) {
            var el = form.querySelector('[name="' + name + '"]');
            if (el) { el.classList.add('is-invalid'); }
        });
    }

    function wire(form) {
        if (form.__tgMailform) { return; }
        form.__tgMailform = true;

        var section = form.closest('.tiger-mailform') || document;
        var box     = section.querySelector('.tiger-mailform-feedback');

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var btn  = form.querySelector('button[type="submit"]');
            var body = new URLSearchParams(new FormData(form));

            var run = function () {
                return fetch('/api', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: body
                }).then(function (r) { return r.json().catch(function () { return {}; }); });
            };

            var after = function (res) {
                markFields(form, res && res.form);
                (res && res.messages || []).forEach(function (m) { notify(box, m.message, m.class); });
                if (res && res.result === 1) {
                    var keep = ['module', 'service', 'method', 'form', '_t'];
                    Array.prototype.forEach.call(form.elements, function (el) {
                        if (keep.indexOf(el.name) !== -1 || el.type === 'submit') { return; }
                        if (el.type === 'checkbox') { el.checked = false; } else { el.value = ''; }
                    });
                }
                // A v2 checkbox token is single-use, so re-arm it for the next try.
                if (form.querySelector('.g-recaptcha') && window.grecaptcha && grecaptcha.reset) {
                    try { grecaptcha.reset(); } catch (e) {}
                }
            };

            var fail = function () { notify(box, form.getAttribute('data-network-error') || 'Network error — your message was not sent.', 'error'); };

            if (btn && window.TigerButton && TigerButton.run) {
                TigerButton.run(btn, run).then(after).catch(fail);
            } else {
                run().then(after).catch(fail);
            }
        });
    }

    function boot() {
        var forms = document.querySelectorAll('.tiger-mailform-form');
        for (var i = 0; i < forms.length; i++) { wire(forms[i]); }
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
