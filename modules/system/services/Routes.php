<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Service_Routes — /api service for the route manager (TIGER-569).
 *
 * Every route the install answers to (Tiger_Routing_Table reads them off the live router), a "which route
 * answers this path?" tester, and the writes. All writes land in the GLOBAL config tier — no table, no deploy:
 *
 *   add      a custom route (a pretty alias)          tiger.routing.override.<name>.*   admin+
 *   remove   a custom route someone added             (the same keys, forgotten)        admin+
 *   override a shipped route (router route or alias)  tiger.routing.route.<name>.* /    superadmin+
 *                                                     tiger.routing.override.<name>.*
 *   revert   an override, back to what shipped        (the override keys, forgotten)    superadmin+
 *   toggle   switch one route on/off                  …enabled                          admin+ for a custom
 *                                                                                        route, superadmin+
 *                                                                                        for a shipped one
 *
 * The list also shows the URLs no route names — every controller page the default route reaches and every
 * public content page the sitemap registry knows — read-only, so "what does this site answer to?" has one answer.
 *
 * A custom route only claims a URL no real controller handles, which is why adding one is an admin's call while
 * changing a shipped route is a superadmin's. Locked routes (the kernel's, and anything under /api, /auth,
 * /admin, /login, /logout) can't be overridden by anyone, a target must be a real controller action, and each
 * write can be previewed (`preview=1`) to see which routes it competes with before it is saved. Every write is
 * logged with who made it and what changed. With `tiger.routing.db = 0` in local.ini the DB tier is ignored, so
 * writes are refused rather than saved to no effect.
 *
 * @api
 */
class System_Service_Routes extends Tiger_Service_Service
{
    /** The fields an override of a router route may set. */
    const ROUTE_FIELDS = ['route', 'target', 'enabled'];

    /** The fields an alias carries. */
    const ALIAS_FIELDS = ['pattern', 'target', 'priority', 'enabled'];

    /**
     * DataTables source: every route, with the per-row actions the caller may take.
     *
     * @param  array $params the DataTables request (draw/start/length/search/order) + optional `source`
     * @apiRequest datatable
     * @apiParam string source Only rows from this source (kernel, core, app, module, code, custom).
     * @return void
     */
    public function datatable(array $params): void
    {
        if (!$this->_isAllowed('datatable')) { $this->_error('core.api.error.not_allowed'); return; }
        $dt   = $this->_dtParams($params, 500);
        $rows = Tiger_Routing_Table::rows($this->_router());
        $total = count($rows);

        $source = isset($params['source']) && is_string($params['source']) ? trim($params['source']) : '';
        $q      = strtolower($dt['search']);
        $rows = array_values(array_filter($rows, function ($r) use ($source, $q) {
            if ($source !== '' && $r['source'] !== $source) { return false; }
            if ($q === '') { return true; }
            // The path is searched as it is typed in a browser — with its leading slash — so "/admin" matches.
            $hay = strtolower($r['name'] . ' /' . $r['pattern'] . ' ' . $r['target'] . ' ' . $r['source'] . ' ' . $r['module']);
            return strpos($hay, $q) !== false;
        }));
        $filtered = count($rows);

        $cols = [0 => 'name', 1 => 'pattern', 2 => 'target', 3 => 'source', 4 => 'order'];
        $ord  = $dt['order'][0] ?? null;
        $col  = ($ord !== null && isset($cols[$ord['column']])) ? $cols[$ord['column']] : 'order';
        $dir  = ($ord !== null && $ord['dir'] === 'DESC') ? -1 : 1;
        usort($rows, function ($a, $b) use ($col, $dir, $q) {
            // A search ranks by WHERE it matched first — the path starting with it, then the path containing
            // it, then a match on a name, target or module — so "admin" leads with /admin…, not every route
            // whose controller happens to be called admin. The chosen column order breaks ties.
            if ($q !== '') {
                $rel = self::_relevance($a, $q) <=> self::_relevance($b, $q);
                if ($rel !== 0) { return $rel; }
            }
            if ($col === 'order') {
                return $dir * (self::_rank($a) <=> self::_rank($b));
            }
            return $dir * strcasecmp((string) $a[$col], (string) $b[$col]);
        });

        $canOverride = $this->_isAllowed('override');
        $canRevert   = $this->_isAllowed('revert');
        $canRemove   = $this->_isAllowed('remove');
        $canToggle   = $this->_isAllowed('toggle');
        $out = [];
        foreach (array_slice($rows, $dt['start'], $dt['length']) as $r) {
            $custom = $r['kind'] === 'alias' && $r['source'] === 'custom';
            $tier   = Tiger_Routing_Table::switchTier($r);
            $r['can_toggle']   = $canToggle && ($tier === 'custom' || ($tier === 'shipped' && $canOverride));
            $r['can_override'] = $canOverride && !$r['locked'] && in_array($r['kind'], ['route', 'alias'], true);
            $r['can_revert']   = $canRevert && $r['overridden'] && !$custom;
            $r['can_remove']   = $canRemove && $custom;
            $out[] = $r;
        }
        $this->_dtResponse($dt['draw'], $total, $filtered, $out);
    }

    /**
     * Which route answers a path — a router route, a pretty alias, or the CMS fallback — and what it resolves to.
     * Read-only.
     *
     * @param  array $params `path`
     * @apiRequest none
     * @apiParam string path required The path to resolve, e.g. /store/widget.
     * @return void
     */
    public function test(array $params): void
    {
        if (!$this->_isAllowed('test')) { $this->_error('core.api.error.not_allowed'); return; }
        $path = isset($params['path']) && is_string($params['path']) ? trim($params['path']) : '';
        $path = (string) parse_url($path, PHP_URL_PATH);   // a pasted full URL resolves by its path
        if ($path === '' || strlen($path) > 512 || preg_match('/[\x00-\x1f]/', $path)) {
            $this->_error('system.routes.error.path');
            return;
        }
        $this->_success(Tiger_Routing_Table::test($this->_router(), $path));
    }

    /**
     * Add a custom route: a path prefix pointed at a controller action (a pretty alias — it only claims a URL no
     * real controller handles). `preview=1` returns the routes it would compete with and saves nothing.
     *
     * @param  array $params the form values
     * @apiRequest System_Form_Route
     * @return void
     */
    public function add(array $params): void
    {
        if (!$this->_isAllowed('add')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new System_Form_Route();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        if (!Tiger_Routing_Table::dbEnabled()) { $this->_error('system.routes.error.db_off'); return; }
        $v = $form->getValues();

        $name    = (string) $v['name'];
        $pattern = trim((string) $v['pattern'], '/');
        $target  = trim((string) $v['target'], '/');
        if ($this->_nameTaken($name)) { $this->_error('system.routes.error.name_taken'); return; }
        if ($err = $this->_checkAlias($pattern, $target)) { $this->_error($err); return; }

        $router = $this->_router();
        if (!empty($v['preview'])) {
            $this->_success(['conflicts' => Tiger_Routing_Table::conflicts($router, $pattern)]);
            return;
        }
        $set = [
            'pattern'  => $pattern,
            'target'   => $target,
            'priority' => (string) (($v['priority'] ?? '') === '' ? 100 : (int) $v['priority']),
            'enabled'  => '1',
        ];
        if (!$this->_write('tiger.routing.override.' . $name, $set, [])) { return; }
        $this->_log('add', 'alias', $name, $set, []);
        $this->_success(['name' => $name], 'system.routes.added');
    }

    /**
     * Override a route that already exists — superadmin+. For a router route: a new pattern, a new target, or
     * off. For an alias: pattern, target, priority, on/off. Fields that match what shipped are cleared rather
     * than stored, so an override never pins a value the module may later change. `preview=1` saves nothing.
     *
     * @param  array $params the form values
     * @apiRequest System_Form_RouteOverride
     * @return void
     */
    public function override(array $params): void
    {
        if (!$this->_isAllowed('override')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new System_Form_RouteOverride();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        if (!Tiger_Routing_Table::dbEnabled()) { $this->_error('system.routes.error.db_off'); return; }
        $v = $form->getValues();
        $name    = (string) $v['name'];
        $pattern = trim((string) ($v['pattern'] ?? ''), '/');
        $target  = trim((string) ($v['target'] ?? ''), '/');
        $enabled = (string) $v['enabled'] === '0' ? '0' : '1';
        $router  = $this->_router();

        if ($v['kind'] === 'route') {
            $orig = Tiger_Routing_Table::original($name);
            if ($orig === null) {
                if (!$router->hasRoute($name)) { $this->_error('system.routes.error.not_found'); return; }
                $orig = Tiger_Routing_Table::spec($router->getRoute($name));
            }
            if (Tiger_Routing_Table::isLocked($name, $orig['pattern'])) { $this->_error('system.routes.error.locked'); return; }
            $pattern = $pattern !== '' ? $pattern : $orig['pattern'];
            $target  = $target  !== '' ? $target  : $orig['target'];
            $changesShape = $pattern !== $orig['pattern'] || $target !== $orig['target'];
            if ($changesShape && !$orig['editable']) { $this->_error('system.routes.error.not_editable'); return; }
            if ($pattern !== $orig['pattern'] && ($err = Tiger_Routing_Table::checkPattern($pattern))) { $this->_error($err); return; }
            if ($target !== $orig['target'] && ($err = Tiger_Routing_Table::checkTarget($target))) { $this->_error($err); return; }
            if (!empty($v['preview'])) {
                $this->_success(['conflicts' => Tiger_Routing_Table::conflicts($router, $pattern, $name)]);
                return;
            }
            $want = ['route' => $pattern, 'target' => $target, 'enabled' => $enabled];
            $base = ['route' => $orig['pattern'], 'target' => $orig['target'], 'enabled' => '1'];
            [$set, $clear] = $this->_diff($want, $base);
            if (!$this->_write('tiger.routing.route.' . $name, $set, $clear)) { return; }
            $this->_log('override', 'route', $name, $set, $clear);
            $this->_success(['name' => $name], 'system.routes.overridden');
            return;
        }

        // An alias: a module's shipped one, or a custom one (which has no shipped values to fall back to).
        $declared = Tiger_Routing_Overrides::declared()[$name] ?? null;
        $current  = Tiger_Routing_Overrides::get($name);
        if ($current === null) { $this->_error('system.routes.error.not_found'); return; }
        if (Tiger_Routing_Overrides::isReserved(Tiger_Routing_Table::literalPrefix($current['pattern']))) {
            $this->_error('system.routes.error.locked');
            return;
        }
        $pattern = $pattern !== '' ? $pattern : $current['pattern'];
        $target  = $target  !== '' ? $target  : $current['target'];
        if ($pattern !== $current['pattern'] || $target !== $current['target']) {
            if ($err = $this->_checkAlias($pattern, $target)) { $this->_error($err); return; }
        }
        if (!empty($v['preview'])) {
            $this->_success(['conflicts' => Tiger_Routing_Table::conflicts($router, $pattern, $name)]);
            return;
        }
        $priority = ($v['priority'] ?? '') === '' ? (string) $current['priority'] : (string) (int) $v['priority'];
        $want = ['pattern' => $pattern, 'target' => $target, 'priority' => $priority, 'enabled' => $enabled];
        if ($declared !== null) {
            $base = ['pattern' => $declared['pattern'], 'target' => $declared['target'],
                     'priority' => (string) $declared['priority'], 'enabled' => $declared['enabled'] ? '1' : '0'];
            [$set, $clear] = $this->_diff($want, $base);
        } else {
            [$set, $clear] = [$want, []];   // a custom route IS its config — every field stays
        }
        if (!$this->_write('tiger.routing.override.' . $name, $set, $clear)) { return; }
        $this->_log('override', 'alias', $name, $set, $clear);
        $this->_success(['name' => $name], 'system.routes.overridden');
    }

    /**
     * Switch one route on or off — the row switch in the list, and the first thing to reach for when a route
     * breaks something. A route added here is the admin's own to switch (admin+); a route a module or config
     * ships is an override of it (superadmin+). Locked routes, controller pages and content pages have no
     * switch. Switching a shipped route back on clears the override rather than pinning "on".
     *
     * @param  array $params `kind` (route|alias) + `name` + `enabled` (1|0)
     * @apiRequest System_Form_RouteToggle
     * @return void
     */
    public function toggle(array $params): void
    {
        if (!$this->_isAllowed('toggle')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new System_Form_RouteToggle();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        if (!Tiger_Routing_Table::dbEnabled()) { $this->_error('system.routes.error.db_off'); return; }
        $v    = $form->getValues();
        $name = (string) $v['name'];
        $on   = (string) $v['enabled'] === '1';

        $row = null;
        foreach (Tiger_Routing_Table::rows($this->_router()) as $r) {
            if ($r['kind'] === $v['kind'] && $r['name'] === $name) { $row = $r; break; }
        }
        if ($row === null) { $this->_error('system.routes.error.not_found'); return; }
        $tier = Tiger_Routing_Table::switchTier($row);
        if ($tier === null) { $this->_error('system.routes.error.not_toggleable'); return; }
        if ($tier === 'shipped' && !$this->_isAllowed('override')) { $this->_error('core.api.error.not_allowed'); return; }

        if ($v['kind'] === 'route') {
            // A shipped router route is on unless an override says otherwise: off = store 0, on = forget it.
            [$set, $clear] = $on ? [[], ['enabled']] : [['enabled' => '0'], []];
            $prefix = 'tiger.routing.route.' . $name;
        } else {
            $declared = Tiger_Routing_Overrides::declared()[$name] ?? null;
            $shipped  = $declared !== null ? ($declared['enabled'] ? '1' : '0') : null;
            $want     = $on ? '1' : '0';
            [$set, $clear] = ($shipped !== null && $want === $shipped) ? [[], ['enabled']] : [['enabled' => $want], []];
            $prefix = 'tiger.routing.override.' . $name;
        }
        if (!$this->_write($prefix, $set, $clear)) { return; }
        $this->_log($on ? 'switch_on' : 'switch_off', $v['kind'], $name, $set, $clear);
        $this->_success(['name' => $name, 'enabled' => $on], $on ? 'system.routes.switched_on' : 'system.routes.switched_off');
    }

    /**
     * Revert an override: forget it, so the route is what its module or config shipped — superadmin+. A custom
     * route has nothing to revert to (remove it instead).
     *
     * @param  array $params `kind` (route|alias) + `name`
     * @apiRequest System_Form_RouteName
     * @return void
     */
    public function revert(array $params): void
    {
        if (!$this->_isAllowed('revert')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new System_Form_RouteName();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $v = $form->getValues();
        $name = (string) $v['name'];
        if ($v['kind'] === 'alias') {
            if (!isset(Tiger_Routing_Overrides::declared()[$name])) { $this->_error('system.routes.error.custom_revert'); return; }
            $prefix = 'tiger.routing.override.' . $name;
            $fields = self::ALIAS_FIELDS;
        } else {
            $prefix = 'tiger.routing.route.' . $name;
            $fields = self::ROUTE_FIELDS;
        }
        if (!$this->_write($prefix, [], $fields)) { return; }
        $this->_log('revert', $v['kind'], $name, [], $fields);
        $this->_success(['name' => $name], 'system.routes.reverted');
    }

    /**
     * Remove a custom route (one an admin added). A route a module ships can't be removed — switch it off with
     * an override instead.
     *
     * @param  array $params `kind` (alias) + `name`
     * @apiRequest System_Form_RouteName
     * @return void
     */
    public function remove(array $params): void
    {
        if (!$this->_isAllowed('remove')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new System_Form_RouteName();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $v = $form->getValues();
        $name = (string) $v['name'];
        $custom = $v['kind'] === 'alias'
            && !isset(Tiger_Routing_Overrides::declared()[$name])
            && isset(Tiger_Routing_Overrides::configured()[$name]);
        if (!$custom) { $this->_error('system.routes.error.not_custom'); return; }
        if (!$this->_write('tiger.routing.override.' . $name, [], self::ALIAS_FIELDS)) { return; }
        $this->_log('remove', 'alias', $name, [], self::ALIAS_FIELDS);
        $this->_success(['name' => $name], 'system.routes.removed');
    }

    /** The front controller's router. */
    protected function _router()
    {
        return Zend_Controller_Front::getInstance()->getRouter();
    }

    /** Is a name already used by a router route or an alias? */
    protected function _nameTaken($name)
    {
        $router = $this->_router();
        if ($router instanceof Zend_Controller_Router_Rewrite && $router->hasRoute($name)) { return true; }
        if (Tiger_Routing_Table::original($name) !== null) { return true; }
        return isset(Tiger_Routing_Overrides::declared()[$name]) || isset(Tiger_Routing_Overrides::configured()[$name]);
    }

    /** Check an alias's pattern + target; the translation key saying why not, or null. */
    protected function _checkAlias($pattern, $target)
    {
        if ($err = Tiger_Routing_Table::checkPattern($pattern)) { return $err; }
        if (Tiger_Routing_Overrides::isReserved(Tiger_Routing_Table::literalPrefix($pattern))) { return 'system.routes.error.reserved'; }
        return Tiger_Routing_Table::checkTarget($target);
    }

    /** Split wanted values into the ones that differ from what shipped (stored) and the ones that match (cleared). */
    protected function _diff(array $want, array $base)
    {
        $set = []; $clear = [];
        foreach ($want as $k => $val) {
            if ((string) $val === (string) ($base[$k] ?? '')) { $clear[] = $k; } else { $set[$k] = (string) $val; }
        }
        return [$set, $clear];
    }

    /** Store and clear `<prefix>.<field>` keys in the global config tier, in one transaction. */
    protected function _write($prefix, array $set, array $clear)
    {
        try {
            $this->_transaction(function () use ($prefix, $set, $clear) {
                $model = new Tiger_Model_Config();
                foreach ($set as $field => $value) {
                    $model->set(Tiger_Model_Config::SCOPE_GLOBAL, '', $prefix . '.' . $field, (string) $value);
                }
                foreach ($clear as $field) {
                    $model->forget(Tiger_Model_Config::SCOPE_GLOBAL, '', $prefix . '.' . $field);
                }
            });
            return true;
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
            return false;
        }
    }

    /** Log a routing change: who, what, and the values set and cleared. */
    protected function _log($action, $kind, $name, array $set, array $clear)
    {
        Tiger_Log::info('routing.' . $action, [
            'user_id' => $this->_user_id,
            'kind'    => $kind,
            'name'    => $name,
            'set'     => $set,
            'cleared' => array_values($clear),
        ]);
    }

    /** How well a row matches a search: 0 = its path starts with it, 1 = its path contains it, 2 = elsewhere. */
    protected static function _relevance(array $r, $q)
    {
        $path = '/' . strtolower((string) $r['pattern']);
        $q    = '/' . ltrim((string) $q, '/');
        if (strpos($path, $q) === 0) { return 0; }
        return strpos($path, trim($q, '/')) !== false ? 1 : 2;
    }

    /** Default list order: router routes in match order, then aliases by priority, then the CMS fallback. */
    protected static function _rank(array $r)
    {
        if ($r['kind'] === 'route') {
            return $r['order'] === null ? 50000 : (int) $r['order'];
        }
        if ($r['kind'] === 'alias') {
            return 60000 - (int) $r['priority'];
        }
        // Controller pages, then content pages (both reached after every named route and alias), then the
        // CMS fallback. Ties keep rows() order, which is alphabetical within each group.
        return ['action' => 80000, 'page' => 90000][$r['kind']] ?? 99999;
    }
}
