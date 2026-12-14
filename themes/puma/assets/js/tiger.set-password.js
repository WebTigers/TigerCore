// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * tiger.set-password.js — the "Set a password" prompt in the admin/account shell (TIGER-573).
 *
 * The server renders the prompt only while the signed-in user has no password (Tiger_Auth_PasswordPrompt).
 * It starts hidden; this reveals it unless the user chose "Not now" earlier in this browser session
 * (sessionStorage, so it comes back next session). Save = Profile_Service_Security::changePassword over
 * /api — the same call as Profile → Security; server field errors render inline.
 */
(function () {
    'use strict';
    var box = document.getElementById('tiger-set-password');
    if (!box) { return; }
    var KEY  = 'tiger.setPasswordLater';
    var form = box.querySelector('form');
    var np   = form.querySelector('[name="new_password"]');
    var cp   = form.querySelector('[name="confirm_password"]');
    var fb   = form.querySelector('[data-set-pw-feedback]');

    function later() { try { return window.sessionStorage.getItem(KEY) === '1'; } catch (e) { return false; } }
    if (!later()) { box.classList.remove('d-none'); }

    function feedbackFor(el) { var w = el.closest('[class*="col-"]') || el.parentNode; return w ? w.querySelector('.invalid-feedback') : null; }
    function setError(el, msg) { el.classList.add('is-invalid'); var f = feedbackFor(el); if (f) { f.textContent = msg || ''; } }
    function clearError(el) { el.classList.remove('is-invalid'); var f = feedbackFor(el); if (f) { f.textContent = ''; } }
    [np, cp].forEach(function (el) { el.addEventListener('input', function () { clearError(el); }); });

    box.querySelector('[data-set-pw-dismiss]').addEventListener('click', function () {
        try { window.sessionStorage.setItem(KEY, '1'); } catch (e) { /* private mode: hide for this page only */ }
        box.classList.add('d-none');
    });

    box.querySelector('[data-set-pw-save]').addEventListener('click', function () {
        clearError(np); clearError(cp);
        if (np.value !== cp.value) { setError(cp, Tiger.t('setPwMismatch')); cp.focus(); return; }

        var fd = new URLSearchParams(new FormData(form));
        fd.set('module', 'profile'); fd.set('service', 'security'); fd.set('method', 'changePassword');
        TigerButton.run(this, function () {
            return fetch('/api', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd })
                .then(function (r) { return r.json().catch(function () { return {}; }); });
        }).then(function (res) {
            if (res && res.result === 1) {
                form.reset();
                form.querySelectorAll('.row, [data-set-pw-dismiss]').forEach(function (n) { n.classList.add('d-none'); });
                TigerDOM.notify(fb, Tiger.t('setPwDone'), { type: 'success' });
                return;
            }
            if (res && res.form) {
                Object.keys(res.form).forEach(function (name) {
                    var el = form.querySelector('[name="' + name + '"]'); if (!el) { return; }
                    var msgs = res.form[name];
                    setError(el, (msgs && typeof msgs === 'object') ? (Object.values(msgs)[0] || '') : (msgs || ''));
                });
            }
            (res && res.messages || []).forEach(function (m) { if (m.class !== 'success') { TigerDOM.notify(fb, m.message, { type: m.class }); } });
        }).catch(function () { TigerDOM.notify(fb, Tiger.t('setPwNetError'), { type: 'error' }); });
    });
})();
