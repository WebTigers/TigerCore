/* SPDX-License-Identifier: BSD-3-Clause
 * Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
 *
 * TigerNavFilter (themes/puma/assets/js/tiger.admin-nav-filter.js) — the admin sidebar's menu filter.
 * The DOM half is a thin painter; the decisions live in plan()/find(), tested here.
 *
 *   node tests/js/tiger.admin-nav-filter.test.js
 */
'use strict';

const assert = require('assert');
const F = require('../../themes/puma/assets/js/tiger.admin-nav-filter.js');

const menu = [
    { label: 'Dashboard', children: [] },
    { label: 'Billing', children: [{ label: 'Invoices' }, { label: 'Payments' }, { label: 'Plans' }] },
    { label: 'Settings', children: [{ label: 'Payment methods' }, { label: 'Mail' }] },
    { label: 'Média', children: [] },
];

// A sublink match shows its parent, opened, with ONLY the matching sublinks.
let p = F.plan(menu, 'payment');
assert.deepStrictEqual(p[1], { show: true, open: true, children: [false, true, false] });
assert.deepStrictEqual(p[2], { show: true, open: true, children: [true, false] });
assert.strictEqual(p[0].show, false);

// A parent match shows the parent with ALL its sublinks.
p = F.plan(menu, 'bill');
assert.deepStrictEqual(p[1], { show: true, open: true, children: [true, true, true] });
assert.strictEqual(p[2].show, false);

// A matching leaf shows; it has nothing to open.
p = F.plan(menu, 'dash');
assert.deepStrictEqual(p[0], { show: true, open: false, children: [] });

// Case- and accent-insensitive, both ways.
assert.strictEqual(F.plan(menu, 'MEDIA')[3].show, true);
assert.strictEqual(F.plan(menu, 'médi')[3].show, true);

// Nothing matches → nothing shows.
assert.ok(F.plan(menu, 'zzz').every((v) => !v.show));

// find() returns the span in the ORIGINAL label, so the highlight lands on the right letters.
assert.deepStrictEqual(F.find('Payment methods', 'METH'), [8, 12]);
assert.deepStrictEqual(F.find('Média library', 'dia'), [2, 5]);
assert.strictEqual(F.find('Billing', '   '), null);

console.log('tiger.admin-nav-filter: ok');
