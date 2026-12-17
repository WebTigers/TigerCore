// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
//
// tiger.admin-nav-filter.js — the admin sidebar's "Filter menu" box. Pure client-side: it reads the
// menu already in the page and shows/hides items, so there is no request and nothing to authorize.
//
// Matching is case- and accent-insensitive and runs over top-level items AND their sublinks:
//   - a parent whose own label matches shows with ALL its sublinks (opened), so "billing" lists
//     everything under Billing;
//   - otherwise a parent shows (opened) with ONLY its matching sublinks, so "payment" gives
//     Billing › Payments;
//   - anything else is hidden.
// The matched text is highlighted with <mark>. Escape (or the clear button) restores the menu exactly
// as it was — including which submenus were open. Enter follows the first match; ArrowDown moves
// focus into the results. While a filter is active the drag-to-reorder is paused, because a drop
// inside a filtered list would save an order the user never saw.
(function (root) {
    'use strict';

    /** Fold case and accents so "Pagos" matches "pagós" and "PAYMENT" matches "Payments". */
    function fold(s) {
        s = String(s == null ? '' : s).toLowerCase();
        return s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s;
    }

    /**
     * Where `q` occurs in `label`, as [start, end) in the ORIGINAL label, or null. Folding can change
     * length (NFD splits é into two code units), so positions are mapped back char by char.
     */
    function find(label, q) {
        label = String(label == null ? '' : label);
        var fq = fold(q).trim();
        if (fq === '') { return null; }
        var folded = '', map = [];
        for (var i = 0; i < label.length; i++) {
            var f = fold(label.charAt(i));
            for (var j = 0; j < f.length; j++) { folded += f.charAt(j); map.push(i); }
        }
        var at = folded.indexOf(fq);
        if (at < 0) { return null; }
        return [map[at], map[at + fq.length - 1] + 1];
    }

    /**
     * Decide visibility for a menu tree: items = [{label, children:[{label}]}]. Returns, per item,
     * {show, open, children:[bool]} — the pure core of the filter, testable without a DOM.
     */
    function plan(items, q) {
        return items.map(function (it) {
            var kids = it.children || [];
            if (find(it.label, q)) {
                return { show: true, open: kids.length > 0, children: kids.map(function () { return true; }) };
            }
            var hits = kids.map(function (c) { return !!find(c.label, q); });
            var any  = hits.indexOf(true) >= 0;
            return { show: any, open: any, children: hits };
        });
    }

    var api = { fold: fold, find: find, plan: plan };
    root.TigerNavFilter = api;
    if (typeof module !== 'undefined' && module.exports) { module.exports = api; }
    if (typeof document === 'undefined') { return; }

    var input = document.querySelector('[data-tiger-nav-filter]');
    var nav   = document.querySelector('.tiger-nav-wrap > .tiger-nav[data-nav-group="root"]');
    if (!input || !nav) { return; }

    var box   = input.closest('.tiger-nav-filter');
    var clear = box ? box.querySelector('.tiger-nav-filter-clear') : null;
    var empty = document.querySelector('.tiger-nav-filter-empty');

    function labelOf(li) {
        var a = li.querySelector(':scope > a');
        return a ? a.querySelector('.tiger-nav-label') : null;
    }
    function childLis(li) {
        var ul = li.querySelector(':scope > .tiger-nav-children');
        return ul ? Array.prototype.filter.call(ul.children, function (c) { return c.tagName === 'LI'; }) : [];
    }
    function topLis() {
        return Array.prototype.filter.call(nav.children, function (c) { return c.tagName === 'LI'; });
    }

    /** Render a label's text with the matched span wrapped in <mark> — text nodes only, never HTML. */
    function paint(span, q) {
        if (!span) { return; }
        if (span.dataset.navText === undefined) { span.dataset.navText = span.textContent; }
        var text = span.dataset.navText;
        var hit  = q ? find(text, q) : null;
        span.textContent = '';
        if (!hit) { span.appendChild(document.createTextNode(text)); return; }
        span.appendChild(document.createTextNode(text.slice(0, hit[0])));
        var m = document.createElement('mark');
        m.className = 'tiger-nav-hit';
        m.textContent = text.slice(hit[0], hit[1]);
        span.appendChild(m);
        span.appendChild(document.createTextNode(text.slice(hit[1])));
    }

    function setSortable(disabled) {
        if (typeof Sortable === 'undefined' || !Sortable.get) { return; }
        nav.parentNode.querySelectorAll('.tiger-nav[data-nav-group]').forEach(function (ul) {
            var s = Sortable.get(ul);
            if (s) { s.option('disabled', disabled); }
        });
    }

    var filtering = false;

    function apply() {
        var q = input.value;
        var on = fold(q).trim() !== '';
        if (clear) { clear.hidden = !on; }

        if (on && !filtering) {
            // Entering filter mode: remember which submenus the user had open, to put them back.
            topLis().forEach(function (li) { li.dataset.navWasOpen = li.classList.contains('open') ? '1' : '0'; });
            setSortable(true);
        }
        filtering = on;
        nav.classList.toggle('is-filtering', on);

        var tops = topLis();
        var verdict = plan(tops.map(function (li) {
            var s = labelOf(li);
            return {
                label: s ? (s.dataset.navText !== undefined ? s.dataset.navText : s.textContent) : '',
                children: childLis(li).map(function (c) {
                    var cs = labelOf(c);
                    return { label: cs ? (cs.dataset.navText !== undefined ? cs.dataset.navText : cs.textContent) : '' };
                }),
            };
        }), on ? q : '');

        var shown = 0;
        tops.forEach(function (li, i) {
            var v = verdict[i], kids = childLis(li);
            paint(labelOf(li), on ? q : '');
            kids.forEach(function (c, k) {
                paint(labelOf(c), on ? q : '');
                c.hidden = on && !v.children[k];
            });
            if (!on) {
                li.hidden = false;
                if (li.dataset.navWasOpen !== undefined) {
                    li.classList.toggle('open', li.dataset.navWasOpen === '1');
                    delete li.dataset.navWasOpen;
                }
                return;
            }
            li.hidden = !v.show;
            if (kids.length) { li.classList.toggle('open', v.open); }
            if (v.show) { shown++; }
        });

        if (!on) { setSortable(false); }
        if (empty) { empty.hidden = !on || shown > 0; }
    }

    /** Visible links in menu order — leaves only, since a parent is a toggle, not a destination. */
    function visibleLinks() {
        return Array.prototype.filter.call(nav.querySelectorAll('li > a'), function (a) {
            if (a.getAttribute('data-tiger-toggle') === 'submenu') { return false; }
            for (var el = a.parentNode; el && el !== nav; el = el.parentNode) { if (el.hidden) { return false; } }
            return true;
        });
    }

    function reset() { input.value = ''; apply(); }

    input.addEventListener('input', apply);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && input.value !== '') { e.preventDefault(); reset(); return; }
        if (!filtering) { return; }
        if (e.key === 'Enter') {
            var first = visibleLinks()[0];
            if (first) { e.preventDefault(); first.click(); }
        } else if (e.key === 'ArrowDown') {
            var f = visibleLinks()[0];
            if (f) { e.preventDefault(); f.focus(); }
        }
    });
    // Arrow keys walk the filtered results; ArrowUp off the first one returns to the box.
    nav.addEventListener('keydown', function (e) {
        if (!filtering || (e.key !== 'ArrowDown' && e.key !== 'ArrowUp')) { return; }
        var links = visibleLinks(), at = links.indexOf(document.activeElement);
        if (at < 0) { return; }
        e.preventDefault();
        if (e.key === 'ArrowUp' && at === 0) { input.focus(); return; }
        var next = links[at + (e.key === 'ArrowDown' ? 1 : -1)];
        if (next) { next.focus(); }
    });
    if (clear) { clear.addEventListener('click', function () { reset(); input.focus(); }); }
    // Collapsing the rail to icons hides the box — never leave a filter applied that can't be seen.
    document.addEventListener('click', function (e) {
        if (filtering && e.target.closest && e.target.closest('[data-tiger-toggle="sidebar"]')) { reset(); }
    });

    // A browser that restores form state on Back may refill the box — honour it.
    if (input.value) { apply(); }
})(typeof window !== 'undefined' ? window : globalThis);
