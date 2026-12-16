// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * mailform.admin.js — the contact form inbox + its recipient setting.
 *
 * Rows come from /api (Mailform_Service_Mailform::datatable); every action posts back to the same service
 * with the screen's one CSRF token. Authorization lives on the server — this only draws.
 */
(function () {
    var grid, fb, rows = {};

    function t(k) { return (window.Tiger && Tiger.t) ? Tiger.t(k) : k; }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function csrf() {
        var el = document.querySelector('#mailform-csrf input[name="_csrf"]');
        return el ? el.value : '';
    }

    function call(method, data) {
        var body = new URLSearchParams(data || {});
        body.set('module', 'mailform'); body.set('service', 'mailform'); body.set('method', method);
        body.set('_csrf', csrf());
        return fetch('/api', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body })
            .then(function (r) { return r.json().catch(function () { return {}; }); });
    }

    function notifyAll(res) {
        (res && res.messages || []).forEach(function (m) { TigerDOM.notify(fb, m.message, { type: m.class }); });
    }

    function badge(text, tone) {
        return '<span class="badge text-bg-' + tone + '-subtle text-' + tone + '-emphasis border border-' + tone + '-subtle">' + esc(text) + '</span>';
    }

    function deliveryBadge(s) {
        if (s === 'sent')   { return badge(t('sent'), 'success'); }
        if (s === 'failed') { return badge(t('failed'), 'danger'); }
        return badge(t('pending'), 'secondary');
    }

    function btn(cls, id, label, variant, icon) {
        return '<button type="button" class="btn btn-sm btn-outline-' + variant + ' ms-1 ' + cls + '" data-id="' + esc(id) + '"'
             + ' title="' + esc(label) + '" aria-label="' + esc(label) + '"><i class="fa-solid ' + icon + '"></i></button>';
    }

    /** Expand/collapse the full message under its row (a DataTables child row — text only, line breaks kept). */
    function toggle(button, row) {
        var tr = button.closest('tr');
        var dtRow = grid.row(tr);
        if (dtRow.child.isShown()) { dtRow.child.hide(); return; }
        dtRow.child('<div class="p-2">'
            + (row.subject ? '<div class="fw-semibold mb-1">' + esc(row.subject) + '</div>' : '')
            + '<div class="text-break" style="white-space: pre-wrap">' + esc(row.message) + '</div></div>').show();
    }

    function saveSettings(button) {
        var input = document.getElementById('mailform-recipient');
        input.classList.remove('is-invalid');
        TigerButton.run(button, function () {
            return call('saveSettings', { recipient: input.value });
        }).then(function (res) {
            if (res && res.result === 1) {
                var off = document.getElementById('mailform-off');
                if (off) { off.hidden = !!(res.data && res.data.live); }
            } else if (res && res.form && res.form.recipient) {
                input.classList.add('is-invalid');
                var msg = res.form.recipient; msg = (typeof msg === 'object') ? Object.values(msg)[0] : msg;
                input.parentNode.querySelector('.invalid-feedback').textContent = msg;
            }
            notifyAll(res);
        }).catch(function () { TigerDOM.notify(fb, t('network'), { type: 'error' }); });
    }

    function boot() {
        fb = document.getElementById('mailform-feedback');
        var save = document.getElementById('mailform-save');
        if (save) { save.addEventListener('click', function () { saveSettings(this); }); }

        var table = document.getElementById('mailform-grid');
        if (!table || !window.tigerDataTable) { return; }
        var status = document.getElementById('mailform-status');

        grid = tigerDataTable('#mailform-grid', {
            service: { module: 'mailform', service: 'mailform', action: 'datatable' },
            extraData: function () { return { status: status ? status.value : '' }; },
            order: [[3, 'desc']],
            columns: [
                { data: 'name', render: function (d, type, row) {
                    rows[row.mailform_message_id] = row;
                    return '<div class="fw-semibold">' + esc(d) + '</div><div class="small text-body-secondary">' + esc(row.email) + '</div>'
                         + (row.subscribed ? ' ' + badge(t('subscribed'), 'info') : '');
                } },
                { data: 'message', render: function (d, type, row) {
                    return (row.subject ? '<div class="fw-semibold">' + esc(row.subject) + '</div>' : '')
                         + '<div class="text-body-secondary">' + esc((d || '').slice(0, 160)) + ((d || '').length > 160 ? '…' : '') + '</div>';
                } },
                { data: 'mail_status', render: function (d, type, row) {
                    return deliveryBadge(d) + (row.status === 'handled' ? ' ' + badge(t('handled'), 'secondary') : '');
                } },
                { data: 'created_at', render: function (d) { return esc((d || '').slice(0, 16)); } },
                { data: 'mailform_message_id', orderable: false, className: 'text-end text-nowrap', render: function (d, type, row) {
                    return btn('mf-view', d, t('view'), 'secondary', 'fa-eye')
                         + '<a class="btn btn-sm btn-outline-primary ms-1" href="mailto:' + esc(row.email) + '" title="' + esc(t('reply')) + '" aria-label="' + esc(t('reply')) + '"><i class="fa-solid fa-reply"></i></a>'
                         + (row.status === 'handled'
                                ? btn('mf-new', d, t('markNew'), 'secondary', 'fa-envelope')
                                : btn('mf-done', d, t('markHandled'), 'success', 'fa-check'))
                         + btn('mf-del', d, t('delete'), 'danger', 'fa-trash');
                } }
            ]
        });

        if (status) { status.addEventListener('change', function () { grid.ajax.reload(); }); }

        table.addEventListener('click', function (ev) {
            var b = ev.target.closest('button[data-id]');
            if (!b) { return; }
            var id = b.getAttribute('data-id');
            if (b.classList.contains('mf-view')) { if (rows[id]) { toggle(b, rows[id]); } return; }

            if (b.classList.contains('mf-del')) {
                TigerModal.confirm({ title: t('deleteTitle'), body: t('deleteBody'), confirmLabel: t('delete'), variant: 'danger' })
                    .then(function (ok) {
                        if (!ok) { return; }
                        TigerButton.run(b, function () { return call('delete', { mailform_message_id: id }); })
                            .then(function (res) { notifyAll(res); if (res && res.result === 1) { grid.ajax.reload(null, false); } })
                            .catch(function () { TigerDOM.notify(fb, t('network'), { type: 'error' }); });
                    });
                return;
            }

            var next = b.classList.contains('mf-done') ? 'handled' : 'new';
            TigerButton.run(b, function () { return call('setStatus', { mailform_message_id: id, status: next }); })
                .then(function (res) { if (res && res.result === 1) { grid.ajax.reload(null, false); } else { notifyAll(res); } })
                .catch(function () { TigerDOM.notify(fb, t('network'), { type: 'error' }); });
        });
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
