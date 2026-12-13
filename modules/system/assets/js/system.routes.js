/* SPDX-License-Identifier: BSD-3-Clause
 * Routes (TIGER-569) — the route manager: a DataTables grid of every route, a URL tester, "add a route", and the
 * superadmin override modal, all over /api (System_Service_Routes). Every write is previewed first: the service
 * lists the routes it would compete with, the admin confirms in an in-app modal, then it saves. House UI
 * primitives only; no inline handlers. */
(function () {
    'use strict';
    if (typeof tigerDataTable !== 'function') { return; }
    var $   = jQuery;
    var esc = tigerDataTable.esc;
    var fb  = document.getElementById('system-routes-feedback');
    var SOURCE = { kernel: 'srcKernel', core: 'srcCore', app: 'srcApp', module: 'srcModule', code: 'srcCode',
                   custom: 'srcCustom', action: 'srcAction', content: 'srcContent' };
    var KIND   = { alias: 'kindAlias', fallback: 'kindFallback', action: 'kindAction', page: 'kindPage' };

    function csrf() {
        var el = document.querySelector('#system-routes-form [name="_csrf"]');
        return el ? el.value : '';
    }

    function api(method, fields) {
        var body = new URLSearchParams(fields || {});
        body.set('module', 'system'); body.set('service', 'routes'); body.set('method', method);
        body.set('_csrf', csrf());
        return fetch('/api', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body })
            .then(function (r) { return r.json().catch(function () { return {}; }); });
    }

    function notify(res) {
        (res && res.messages || []).forEach(function (m) { TigerDOM.notify(fb, m.message, { type: m.class }); });
    }

    function conflictText(res) {
        var list = (res && res.data && res.data.conflicts) || [];
        return list.length ? Tiger.t('conflicts', list.join(', ')) : Tiger.t('noConflicts');
    }

    var sourceSel = document.getElementById('system-routes-source');
    var table = tigerDataTable('#system-routes-table', {
        service: { module: 'system', service: 'routes', action: 'datatable' },
        extraData: function () { return { source: sourceSel ? sourceSel.value : '' }; },
        order: [[4, 'asc']],
        pageLength: 50,
        lengthMenu: [25, 50, 100, 500],
        language: { search: '', searchPlaceholder: Tiger.t('search') },
        columns: [
            { data: 'name', render: function (t, type, row) {
                if (type !== 'display') { return t; }
                var kind = KIND[row.kind] ? ' <span class="badge text-bg-light">' + esc(Tiger.t(KIND[row.kind])) + '</span>' : '';
                return '<code>' + esc(t) + '</code>' + kind;
            } },
            { data: 'pattern', render: function (t, type, row) {
                if (type !== 'display') { return t; }
                var was = (row.overridden && row.original && row.original.pattern !== t)
                    ? '<div class="small text-body-secondary">' + esc(Tiger.t('was', row.original.pattern)) + '</div>' : '';
                return '<code>/' + esc(t) + '</code>' + was;
            } },
            { data: 'target', render: function (t, type, row) {
                if (type !== 'display') { return t; }
                var was = (row.overridden && row.original && row.original.target !== t)
                    ? '<div class="small text-body-secondary">' + esc(Tiger.t('was', row.original.target)) + '</div>' : '';
                return '<code>' + esc(t) + '</code>' + was;
            } },
            { data: 'source', render: function (t, type, row) {
                if (type !== 'display') { return t; }
                var label = SOURCE[t] ? Tiger.t(SOURCE[t]) : t;
                return esc(label) + (row.module ? ' <span class="text-body-secondary">· ' + esc(row.module) + '</span>' : '');
            } },
            { data: 'order', render: function (t, type, row) {
                if (row.kind === 'alias') { return type === 'display' ? 'P ' + esc(String(row.priority)) : row.priority; }
                return t === null ? '—' : t;
            } },
            { data: null, orderable: false, searchable: false, className: 'text-nowrap', render: function (t, type, row) {
                if (type !== 'display') { return ''; }
                var out;
                if (row.can_toggle) {
                    // The per-route switch — the first thing to reach for when a route breaks something.
                    out = '<div class="form-check form-switch d-inline-block mb-0">' +
                          '<input class="form-check-input" type="checkbox" role="switch" data-toggle-route' +
                          ' data-kind="' + esc(row.kind) + '" data-name="' + esc(row.name) + '"' +
                          (row.enabled ? ' checked' : '') +
                          ' aria-label="' + esc(Tiger.t('toggleLabel', row.name)) + '"></div>';
                } else {
                    out = row.enabled
                        ? '<span class="badge text-bg-success">' + esc(Tiger.t('on')) + '</span>'
                        : '<span class="badge text-bg-secondary">' + esc(Tiger.t('off')) + '</span>';
                }
                if (row.overridden) { out += ' <span class="badge text-bg-warning">' + esc(Tiger.t('overridden')) + '</span>'; }
                if (row.locked) { out += ' <span class="badge text-bg-light" title="' + esc(Tiger.t('locked')) + '"><i class="fa-solid fa-lock"></i></span>'; }
                return out;
            } },
            { data: null, orderable: false, searchable: false, className: 'text-end text-nowrap', render: function (t, type, row) {
                if (type !== 'display') { return ''; }
                var b = '';
                var data = ' data-kind="' + esc(row.kind) + '" data-name="' + esc(row.name) + '"';
                if (row.can_override) {
                    b += '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-act="edit"' + data +
                         ' title="' + esc(Tiger.t('edit')) + '" aria-label="' + esc(Tiger.t('edit')) + '"><i class="fa-solid fa-pen"></i></button>';
                }
                if (row.can_revert) {
                    b += '<button type="button" class="btn btn-sm btn-outline-warning me-1" data-act="revert"' + data +
                         ' title="' + esc(Tiger.t('revert')) + '" aria-label="' + esc(Tiger.t('revert')) + '"><i class="fa-solid fa-rotate-left"></i></button>';
                }
                if (row.can_remove) {
                    b += '<button type="button" class="btn btn-sm btn-outline-danger" data-act="remove"' + data +
                         ' title="' + esc(Tiger.t('remove')) + '" aria-label="' + esc(Tiger.t('remove')) + '"><i class="fa-solid fa-trash"></i></button>';
                }
                return b || '<span class="text-body-secondary">—</span>';
            } }
        ]
    });
    if (sourceSel) { sourceSel.addEventListener('change', function () { table.ajax.reload(); }); }

    // Test a URL.
    var testBtn = document.getElementById('system-routes-test');
    var testIn  = document.getElementById('system-routes-test-path');
    var testOut = document.getElementById('system-routes-test-result');
    function runTest() {
        TigerButton.run(testBtn, function () { return api('test', { path: testIn.value }); }).then(function (res) {
            testOut.textContent = '';
            if (!res || res.result !== 1) { notify(res); return; }
            var d = res.data;
            var how = d.handled_by === 'alias' ? Tiger.t('byAlias', d.name)
                    : d.handled_by === 'cms' ? Tiger.t('byCms')
                    : Tiger.t('byRoute', d.name || '—');
            var p = document.createElement('div');
            p.textContent = how;
            testOut.appendChild(p);
            if (d.handled_by !== 'cms') {
                var c = document.createElement('code');
                c.textContent = d.module + '/' + d.controller + '/' + d.action;
                testOut.appendChild(c);
                Object.keys(d.params || {}).forEach(function (k) {
                    var s = document.createElement('div');
                    s.className = 'text-body-secondary';
                    s.textContent = k + ' = ' + d.params[k];
                    testOut.appendChild(s);
                });
            }
        }).catch(function () { TigerDOM.notify(fb, Tiger.t('netErr'), { type: 'error' }); });
    }
    if (testBtn) {
        testBtn.addEventListener('click', runTest);
        testIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); runTest(); } });
    }

    function fieldErrors(scope, res) {
        if (res && res.form) {
            Object.keys(res.form).forEach(function (f) {
                var el = scope.querySelector('[name="' + f + '"]'); if (el) { el.classList.add('is-invalid'); }
            });
        }
    }

    // Preview → confirm → save. `method` is add or override; `fields` the values; `title` the confirm heading.
    function previewThenSave(btn, method, fields, title, scope, done) {
        scope.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        var preview = Object.assign({}, fields, { preview: '1' });
        TigerButton.run(btn, function () { return api(method, preview); }).then(function (res) {
            if (!res || res.result !== 1) { fieldErrors(scope, res); notify(res); return; }
            return TigerModal.confirm({
                title: title,
                body: conflictText(res),
                confirmLabel: method === 'add' ? Tiger.t('add') : Tiger.t('save'),
                variant: method === 'add' ? 'primary' : 'danger'
            }).then(function (ok) {
                if (!ok) { return; }
                return TigerButton.run(btn, function () { return api(method, fields); }).then(function (r2) {
                    notify(r2);
                    if (r2 && r2.result === 1) { done(); table.ajax.reload(null, false); } else { fieldErrors(scope, r2); }
                });
            });
        }).catch(function () { TigerDOM.notify(fb, Tiger.t('netErr'), { type: 'error' }); });
    }

    // Add a custom route.
    var addBtn = document.getElementById('system-routes-add');
    var addScope = document.getElementById('system-routes-add-form');
    if (addBtn && addScope) {
        addBtn.addEventListener('click', function () {
            var f = {};
            ['name', 'pattern', 'target', 'priority'].forEach(function (k) {
                var el = addScope.querySelector('[name="' + k + '"]'); f[k] = el ? el.value : '';
            });
            previewThenSave(addBtn, 'add', f, Tiger.t('confirmAdd', '/' + f.pattern.replace(/^\/+/, '')), addScope, function () {
                ['name', 'pattern', 'target', 'priority'].forEach(function (k) {
                    var el = addScope.querySelector('[name="' + k + '"]'); if (el) { el.value = ''; }
                });
            });
        });
    }

    // Override (superadmin+).
    var modalEl  = document.getElementById('system-routes-edit');
    var editForm = document.getElementById('system-routes-edit-form');
    var saveBtn  = document.getElementById('system-routes-edit-save');
    var current  = null;
    function rowFor(kind, name) {
        var hit = null;
        table.rows().data().each(function (r) { if (r.kind === kind && r.name === name) { hit = r; } });
        return hit;
    }
    function setField(name, value) {
        var el = editForm.querySelector('[name="' + name + '"]'); if (el) { el.value = value; el.classList.remove('is-invalid'); }
    }
    function openEdit(row) {
        if (!modalEl || !editForm) { return; }
        current = row;
        document.getElementById('system-routes-edit-name').textContent = row.name;
        setField('kind', row.kind); setField('name', row.name);
        setField('pattern', row.pattern); setField('target', row.target);
        setField('priority', row.priority === null ? '' : String(row.priority));
        setField('enabled', row.enabled ? '1' : '0');
        var shapeFixed = row.kind === 'route' && !row.editable;
        editForm.querySelector('[name="pattern"]').disabled = shapeFixed;
        editForm.querySelector('[name="target"]').disabled = shapeFixed;
        document.getElementById('system-routes-edit-fixed').classList.toggle('d-none', !shapeFixed);
        document.getElementById('system-routes-edit-priority-wrap').classList.toggle('d-none', row.kind !== 'alias');
        var o = row.original;
        document.getElementById('system-routes-edit-was-pattern').textContent = o ? Tiger.t('was', '/' + o.pattern) : '';
        document.getElementById('system-routes-edit-was-target').textContent = o ? Tiger.t('was', o.target) : '';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    if (editForm) { editForm.addEventListener('submit', function (e) { e.preventDefault(); }); }
    if (saveBtn && editForm) {
        saveBtn.addEventListener('click', function () {
            if (!current) { return; }
            var f = {};
            ['kind', 'name', 'pattern', 'target', 'priority', 'enabled'].forEach(function (k) {
                var el = editForm.querySelector('[name="' + k + '"]'); f[k] = (el && !el.disabled) ? el.value : '';
            });
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            previewThenSave(saveBtn, 'override', f, Tiger.t('confirmSave', current.name), editForm, function () { current = null; });
        });
    }

    // The row switch: one route on/off, saved straight away. On failure the switch flips back and says why.
    $('#system-routes-table tbody').on('change', '[data-toggle-route]', function () {
        var sw = this;
        var on = sw.checked;
        sw.disabled = true;
        api('toggle', { kind: sw.getAttribute('data-kind'), name: sw.getAttribute('data-name'), enabled: on ? '1' : '0' })
            .then(function (res) {
                notify(res);
                if (!res || res.result !== 1) { sw.checked = !on; }
                table.ajax.reload(null, false);
            })
            .catch(function () {
                sw.checked = !on;
                TigerDOM.notify(fb, Tiger.t('netErr'), { type: 'error' });
            })
            .then(function () { sw.disabled = false; });
    });

    $('#system-routes-table tbody').on('click', '[data-act]', function () {
        var btn  = this;
        var kind = btn.getAttribute('data-kind');
        var name = btn.getAttribute('data-name');
        var act  = btn.getAttribute('data-act');
        if (act === 'edit') { var row = rowFor(kind, name); if (row) { openEdit(row); } return; }
        TigerModal.confirm({
            title: act === 'revert' ? Tiger.t('revert') : Tiger.t('remove'),
            body: act === 'revert' ? Tiger.t('confirmRevert', name) : Tiger.t('confirmRemove', name),
            confirmLabel: act === 'revert' ? Tiger.t('revert') : Tiger.t('remove'),
            variant: 'danger'
        }).then(function (ok) {
            if (!ok) { return; }
            TigerButton.run(btn, function () { return api(act, { kind: kind === 'alias' ? 'alias' : 'route', name: name }); })
                .then(function (res) { notify(res); table.ajax.reload(null, false); })
                .catch(function () { TigerDOM.notify(fb, Tiger.t('netErr'), { type: 'error' }); });
        });
    });
})();
