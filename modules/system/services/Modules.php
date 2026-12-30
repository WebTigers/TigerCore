<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Service_Modules — the /api service for the Module manager (activate / deactivate).
 *
 * Toggling flips the `module.active` flag; the activation gate
 * (Tiger_Application_Resource_Modules) picks it up on the NEXT request — a deactivated module
 * drops off routing + bootstrapping entirely. Gated to `superadmin`+ (managing modules is a
 * platform-admin privilege). A PROTECTED set can never be deactivated so you can't lock
 * yourself out of the manager, user admin, or core dispatch.
 *
 * @api
 */
class System_Service_Modules extends Tiger_Service_Service
{
    /** Modules that must always stay active. */
    const PROTECTED = ['default', 'system', 'access'];

    /**
     * The reserved license "slug" the install's ONE TigerPASS key is stored under. TigerPASS is not a
     * per-module license — one subscription key unlocks the whole WebTigers premium shelf — so every
     * PASS-covered module resolves its entitlement from this single record (not its own slug).
     */
    const PASS_SLUG = Tiger_License_Pass::SLUG;

    /** The `owner/repo` trust anchor for WebTigers-published premium modules (the TigerPASS shelf). */
    const PASS_VENDOR = Tiger_License_Pass::VENDOR;

    /** How long dismissing the TigerPASS promo banner snoozes it (days) before it may reappear. */
    const NAG_SNOOZE_DAYS = 30;

    /** Per-user option keys for the TigerPASS nag (lazy `option` tier — never the eager config tier). */
    const NAG_DISMISSED_KEY = 'tiger.pass.nag.dismissed_at';   // UTC unix stamp of the last dismiss
    const NAG_DISABLED_KEY  = 'tiger.pass.nag.disabled';       // '1' = the user turned the banner off

    /**
     * The full installed-module catalog — every module ON DISK (Tiger_Module_Discovery) joined with
     * its install row, resolved taxonomy, source, compat notice and dependents. One authority shared
     * by the controller (filter pills + counts) and datatable() (the grid feed). No ACL here — both
     * callers are superadmin surfaces that gate themselves.
     *
     * @return array<int,array<string,mixed>> the derived module rows
     */
    public static function catalog(): array
    {
        $installed   = (new Tiger_Model_Module())->bySlugMap();
        $activeTheme = (string) (new Tiger_Model_Config())->get(Tiger_Model_Config::SCOPE_GLOBAL, '', 'tiger.theme');

        $modules = [];
        foreach (Tiger_Module_Discovery::all() as $slug => $m) {
            $row     = $installed[$slug] ?? null;
            $isTheme = ($m['type'] ?? 'module') === 'theme';
            // Active is the module FLAG for everything, themes included (many themes can be active at
            // once). WHICH theme is the DEFAULT site theme is the separate `tiger.theme` config.
            $active    = $row ? ((int) $row->active === 1) : true;
            $isDefault = $isTheme && $activeTheme !== '' && $activeTheme === (string) ($m['key'] ?? $slug);
            $source    = $row ? $row->source : ($m['area'] === 'core' ? 'bundled' : 'custom');
            // Taxonomy: the value STORED at install wins; else the live manifest Discovery read.
            $rowArr = $row ? $row->toArray() : [];
            if (!empty($rowArr['type']))     { $m['type']     = (string) $rowArr['type']; }
            if (!empty($rowArr['category'])) { $m['category'] = array_values(array_filter(explode(',', (string) $rowArr['category']))); }
            $m['protected'] = !empty($m['protected']) || in_array($slug, self::PROTECTED, true);
            $modules[] = $m + [
                'active'      => $active,
                'is_default'  => $isDefault,
                'source'      => $source,
                'compat'      => Tiger_Module_Compat::check($m),
                'required_by' => $isTheme ? [] : Tiger_Module_Dependency::dependents($slug),
            ];
        }
        return $modules;
    }

    /**
     * DataTables feed for the Modules screen (client/server paradigm — the view renders an EMPTY
     * table and fetches rows here; rows are never server-rendered). Server-side search / type-filter
     * / sort / paginate over catalog(), each row carrying its display fields plus per-row action
     * flags (can_toggle / can_delete) so the client renders cells and gates controls without
     * re-deriving authority. The response also carries per-type `counts` over the WHOLE catalog, so
     * the filter pills stay accurate after an activate / delete without a page reload.
     *
     * @param  array $params the DataTables request (+ an optional `type` pill filter)
     * @apiRequest datatable
     * @apiParam string type Only modules of this type (e.g. module, theme, code).
     * @return void
     */
    public function datatable(array $params): void
    {
        if (!$this->_isAllowed('datatable')) { $this->_error('core.api.error.not_allowed'); return; }

        $dt  = $this->_dtParams($params);
        $all = self::catalog();

        // Pill counts over the whole catalog — independent of the type/search filter below.
        $counts = [];
        foreach ($all as $m) { $t = (string) ($m['type'] ?? 'module'); $counts[$t] = ($counts[$t] ?? 0) + 1; }
        $total = count($all);

        // Type-filter (the active pill) + global search, both server-side.
        $type = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($params['type'] ?? ''));
        $q    = $dt['search'] !== '' ? strtolower($dt['search']) : '';
        $list = array_values(array_filter($all, static function ($m) use ($type, $q) {
            if ($type !== '' && (string) ($m['type'] ?? 'module') !== $type) { return false; }
            if ($q === '') { return true; }
            $hay = strtolower(($m['name'] ?? '') . ' ' . ($m['slug'] ?? '') . ' ' . ($m['description'] ?? '') . ' ' . ($m['author'] ?? ''));
            return strpos($hay, $q) !== false;
        }));
        $filtered = count($list);

        // Sort — only Module (col 0, by name) and Status (col 4, by active flag) are orderable.
        $col = isset($dt['order'][0]) ? $dt['order'][0]['column'] : 0;
        $dir = (isset($dt['order'][0]) && $dt['order'][0]['dir'] === 'DESC') ? -1 : 1;
        usort($list, static function ($a, $b) use ($col, $dir) {
            $cmp = ($col === 4)
                ? (((int) !empty($a['active'])) <=> ((int) !empty($b['active'])))
                : 0;
            if ($cmp === 0) { $cmp = strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')); }
            return $cmp * $dir;
        });

        $page          = array_slice($list, $dt['start'], $dt['length']);
        $defaultExists = (string) (new Tiger_Model_Config())->get(Tiger_Model_Config::SCOPE_GLOBAL, '', 'tiger.theme') !== '';
        $bySlug        = []; foreach ($all as $mm) { $bySlug[$mm['slug']] = $mm; }
        $tokenOf = static function (array $m) {
            $v = trim((string) ($m['author'] ?? '')); $n = trim((string) ($m['name'] ?? ''));
            return $v !== '' ? ($v . '/' . $n) : $n;
        };

        $rows = [];
        foreach ($page as $m) {
            $slug      = (string) $m['slug'];
            $modType   = (string) ($m['type'] ?? 'module');
            $protected = !empty($m['protected']);
            $active    = !empty($m['active']);
            $area      = (string) ($m['area'] ?? '');
            $compat    = $m['compat'] ?? null;
            $deps      = array_values($m['required_by'] ?? []);
            $depTokens = array_map(static function ($s) use ($bySlug, $tokenOf) { return $tokenOf($bySlug[$s] ?? ['name' => $s]); }, $deps);
            $rows[] = [
                'slug'           => $slug,
                'name'           => (string) ($m['name'] ?? $slug),
                'description'    => (string) ($m['description'] ?? ''),
                'author'         => (string) ($m['author'] ?? ''),
                'license'        => (string) ($m['license'] ?? ''),
                'license_short'  => self::_licenseShort((string) ($m['license'] ?? '')),
                'version'        => ($m['version'] ?? null) !== null ? (string) $m['version'] : '',
                'type'           => $modType,
                'type_label'     => self::_typeLabel($modType),
                'type_icon'      => self::_typeIcon($modType),
                'source'         => (string) ($m['source'] ?? 'custom'),   // bundled | custom
                'active'         => $active,
                'is_default'     => !empty($m['is_default']),
                'is_theme'       => $modType === 'theme',
                'protected'      => $protected,
                'default_exists' => $defaultExists,
                'required_by'    => $deps,
                'dep_tokens'     => implode(', ', $depTokens),
                'token'          => $tokenOf($m),
                'compat_message' => (is_array($compat) && empty($compat['ok']) && !empty($compat['message'])) ? (string) $compat['message'] : '',
                'can_toggle'     => !$protected,
                'can_delete'     => !$protected && $area !== 'core' && !$active,
                // WordPress-style per-module auto-update opt-in (off by default). Shown for every module
                // except bundled/core ones (those update with the platform, not individually).
                'auto_update'    => Tiger_Update_AutoUpdate::isOn($slug),
                'can_autoupdate' => (string) ($m['source'] ?? 'custom') !== 'bundled' && $area !== 'core',
            ];
        }

        $this->_success([
            'draw'            => $dt['draw'],
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'data'            => $rows,
            'counts'          => $counts,
        ]);
    }

    /** Human label for a module type id — the registry taxonomy (cached, best-effort), humanized fallback. */
    protected static function _typeLabel(string $type): string
    {
        static $labels = null;
        if ($labels === null) {
            $labels = [];
            try {
                $tax = Tiger_Module_Registry::taxonomy();
                foreach (($tax['types'] ?? []) as $t) {
                    if (!empty($t['id'])) { $labels[(string) $t['id']] = (string) ($t['label'] ?? $t['id']); }
                }
            } catch (Throwable $e) {
            }
        }
        return $labels[$type] ?? ucwords(str_replace(['-', '_'], ' ', $type));
    }

    /** Font Awesome icon class for a module type (mirrors the Add Module screen). */
    protected static function _typeIcon(string $type): string
    {
        switch ($type) {
            case 'theme':  return 'fa-palette';
            case 'code':   return 'fa-code';
            case 'app':    return 'fa-cubes';
            case 'plugin': return 'fa-plug';
            default:       return 'fa-cube';
        }
    }

    /** A short license tag from an SPDX-ish string. */
    protected static function _licenseShort(string $lic): string
    {
        if ($lic === '') { return ''; }
        if (preg_match('/\bMIT\b/i', $lic)) { return 'MIT'; }
        if (preg_match('/BSD-3/i', $lic))   { return 'BSD-3'; }
        if (preg_match('/BSD-2/i', $lic))   { return 'BSD-2'; }
        if (preg_match('/proprietary|licenseref|commercial/i', $lic)) { return 'Commercial'; }
        return $lic;
    }

    /**
     * Activate a module (by `slug`), publishing its assets.
     *
     * @param  array $params the /api payload (expects `slug`)
     * @apiRequest System_Form_ModuleState
     * @apiParam string slug required The module to activate.
     * @apiParam string(1) confirm Send 1 to also deactivate any active module it conflicts with.
     * @apiParam string(1) make_default For a theme: send 1 to make it the site's default theme.
     * @return void
     */
    public function activate(array $params): void   { $this->_toggle($params, true); }

    /**
     * Deactivate a module (by `slug`), unpublishing its assets.
     *
     * @param  array $params the /api payload (expects `slug`)
     * @apiRequest System_Form_ModuleState
     * @apiParam string slug required The module to deactivate.
     * @return void
     */
    public function deactivate(array $params): void { $this->_toggle($params, false); }

    /**
     * Turn per-module auto-update on/off — the WordPress "Enable auto-updates" toggle. Opt-in and OFF by
     * default; the daily update job then applies new versions for opted-in modules only, leaving every
     * other module manual ("Update now" on the Updates screen). Admin+ (same gate as activate). Works for
     * any module regardless of its update channel (GitHub, provider, …) — it only records the opt-in.
     *
     * @param  array $params the /api payload (expects `slug`, `on`)
     * @apiRequest System_Form_ModuleState
     * @apiParam string slug required The module to set.
     * @apiParam boolean on Turn auto-update on (true) or off (false).
     * @return void
     */
    public function autoUpdate(array $params): void
    {
        if (!$this->_isAllowed('autoUpdate')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleState(), $params)) { return; }
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($params['slug'] ?? ''));
        if ($slug === '') { $this->_error('core.api.error.general'); return; }
        if (!isset(Tiger_Module_Discovery::all()[$slug])) { $this->_error('system.error.unknown'); return; }

        $on    = filter_var($params['on'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $state = Tiger_Update_AutoUpdate::set($slug, $on);
        $this->_success(
            ['slug' => $slug, 'auto_update' => $state],
            $state ? 'system.modules.autoupdate_on' : 'system.modules.autoupdate_off'
        );
    }

    /**
     * NUCLEAR delete of a NON-CORE module (by `slug`): drops its tables + data, then removes its files,
     * assets, and install row. **Irreversible.** Guarded four ways: superadmin-only (the service ACL);
     * never a bundled/core or PROTECTED module; a typed-confirmation `confirm` token that must match the
     * module's `<vendor>/<name>`; and a dependency gate — refused while another ACTIVE module requires it.
     *
     * @param  array $params the /api payload (expects `slug` + `confirm`)
     * @apiRequest System_Form_ModuleState
     * @apiParam string slug required The module to delete (must be deactivated first).
     * @apiParam string confirm required The module's vendor/name, typed to confirm.
     * @return void
     */
    public function delete(array $params): void
    {
        if (!$this->_isAllowed('delete')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleState(), $params)) { return; }

        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($params['slug'] ?? ''));
        if ($slug === '') { $this->_error('core.api.error.general'); return; }
        if (in_array($slug, self::PROTECTED, true)) { $this->_error('system.error.protected'); return; }

        $all = Tiger_Module_Discovery::all();
        if (!isset($all[$slug])) { $this->_error('system.error.unknown'); return; }
        $d = $all[$slug];

        // Only NON-CORE (app) modules are deletable — never a bundled platform module.
        if (($d['area'] ?? '') === 'core') { $this->_error('system.error.not_deletable'); return; }

        // Must be DEACTIVATED first — delete is the second, deliberate step after the non-destructive one.
        if ($this->_isModuleActive($slug, $d)) { $this->_error('system.error.delete_active'); return; }

        // The typed confirmation must match exactly (defense-in-depth; the UI enforces it too).
        if ((string) ($params['confirm'] ?? '') !== self::_deleteToken($d)) { $this->_error('system.error.delete_confirm'); return; }

        // Refuse while an ACTIVE module depends on this one (it would break). Deactivating/deleting it unblocks.
        $dependents = Tiger_Module_Dependency::dependents($slug);
        if ($dependents) {
            $names = [];
            foreach ($dependents as $s) { $names[] = self::_deleteToken($all[$s] ?? ['name' => $s]); }
            $this->_error('system.error.delete_dependents', ['dependents' => $names]);
            return;
        }

        try {
            // A deactivated theme keeps its asset symlink (inert, per THEMES.md §5a) — drop it on delete.
            if (($d['type'] ?? '') === 'theme') {
                $key  = (string) ($d['key'] ?? preg_replace('/^theme-/', '', $slug));
                $base = (string) ($d['asset_base'] ?? '');
                if ($base === '') { $base = '/_' . $key; }
                if (defined('PUBLIC_PATH')) { $link = PUBLIC_PATH . '/' . ltrim($base, '/'); if (is_link($link)) { @unlink($link); } }
            }
            Tiger_Module_Installer::purge($slug);
            $this->_success(['slug' => $slug, 'deleted' => true], 'system.module.deleted', '/system/modules');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /** Whether a module is currently active — the registry flag, themes included (multiple can be active). */
    private function _isModuleActive(string $slug, array $d): bool
    {
        $row = (new Tiger_Model_Module())->bySlug($slug);
        return $row ? ((int) $row->active === 1) : true;
    }

    /** The delete-confirmation token a user must type: "<vendor>/<name>" (else just the name). */
    private static function _deleteToken(array $d): string
    {
        $vendor = trim((string) ($d['author'] ?? ''));
        $name   = trim((string) ($d['name'] ?? ''));
        return $vendor !== '' ? ($vendor . '/' . $name) : $name;
    }

    /**
     * Validate a module-manager write through its form — above all the screen's shared `_csrf` token
     * (System_Form_ModuleWrite). On failure the field/CSRF errors are already on the response.
     *
     * @param  Tiger_Form $form   the method's System_Form_Module* form
     * @param  array      $params the /api payload
     * @return bool               true when the write may proceed
     */
    protected function _validForm(Tiger_Form $form, array $params): bool
    {
        if ($form->isValid($params)) { return true; }
        $this->_formErrors($form);
        return false;
    }

    protected function _toggle(array $params, $on): void
    {
        if (!$this->_isAllowed('_toggle')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleState(), $params)) { return; }

        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($params['slug'] ?? ''));
        if ($slug === '') { $this->_error('core.api.error.general'); return; }
        if (in_array($slug, self::PROTECTED, true)) { $this->_error('system.error.protected'); return; }

        $discovered = Tiger_Module_Discovery::all();
        if (!isset($discovered[$slug])) { $this->_error('system.error.unknown'); return; }

        // A module can declare itself always-on with `"protected": true` in its manifest (beyond the
        // hardcoded core set above) — an install that must not run without it (e.g. TigerPanel inside a
        // hosted account). It can be installed/updated, never deactivated.
        if (!$on && !empty($discovered[$slug]['protected'])) { $this->_error('system.error.protected'); return; }

        try {
            $d = $discovered[$slug];

            // Mutual exclusion (module.json "conflict"): a module can't run alongside a declared
            // conflict — e.g. two cloud-SDK providers that each bundle their own copy of a shared HTTP
            // library. On activation, deactivate any ACTIVE conflict first, but only after an explicit
            // confirm so the admin knows exactly what's being turned off.
            if ($on) {
                $conflicts = Tiger_Module_Dependency::conflicts($slug);
                if ($conflicts) {
                    if ((string) ($params['confirm'] ?? '') !== '1') {
                        $this->_error('system.error.conflict', ['slug' => $slug, 'conflicts' => array_map(
                            fn ($c) => ['slug' => $c, 'name' => (string) ($discovered[$c]['name'] ?? $c)],
                            $conflicts
                        )]);
                        return;
                    }
                    $cm = new Tiger_Model_Module();
                    foreach ($conflicts as $c) {
                        $cm->setActive($c, false, ['name' => $discovered[$c]['name'] ?? $c, 'version' => $discovered[$c]['version'] ?? null]);
                        Tiger_Module_Installer::unpublishAssets($c);
                    }
                }
            }

            // Capability detection, not a declared type: activating anything that ships a
            // migrations/ folder applies its schema now (idempotent; no-op without one). This is
            // why `type` stays a mere label — a theme that owns tables migrates just like a module.
            if ($on) { Tiger_Module_Installer::migrateModule($slug); }

            // Themes activate differently (THEMES.md §5a): not the module.active flag, but the
            // `tiger.theme` config (one active per scope) + the asset-base symlink. No build/deploy.
            if (($d['type'] ?? 'module') === 'theme') {
                $this->_toggleTheme($slug, $d, $on, $params);
                return;
            }

            $model = new Tiger_Model_Module();
            if ($on) {
                $model->setActive($slug, $on, ['name' => $d['name'], 'version' => $d['version']]);
                Tiger_Module_Installer::publishAssets($slug);   // symlink assets/ into public/_modules/<slug> if present
                // Convenience alert (non-blocking): required modules absent, inactive, or too old.
                $data = ['slug' => $slug, 'active' => $on, 'requires_missing' => Tiger_Module_Dependency::missingReport($slug)];
            } else {
                $data = ['slug' => $slug, 'active' => $on, 'dependents' => Tiger_Module_Dependency::dependents($slug)];
                $model->setActive($slug, $on, ['name' => $d['name'], 'version' => $d['version']]);
                Tiger_Module_Installer::unpublishAssets($slug);
            }
            $this->_success(
                $data,
                $on ? 'system.module.activated' : 'system.module.deactivated',
                '/system/modules'
            );
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Activate/deactivate a THEME (THEMES.md §5a). Multiple themes can be active at once — activation is
     * the module active FLAG plus publishing the theme's assets. Making it the DEFAULT site theme
     * (`tiger.theme`) is opt-in: only when `make_default` is set (the Module manager's checkbox), so
     * activating a theme never silently hijacks the site. Deactivation clears the flag and, if this was
     * the default, `Tiger_Theme::deactivate` clears `tiger.theme` (home falls back to blank).
     *
     * @param  string $slug   the theme slug
     * @param  array  $d       its discovery row (name/version for the module row)
     * @param  bool   $on      activate (true) or deactivate (false)
     * @param  array  $params  the /api payload (reads `make_default`)
     * @return void
     */
    protected function _toggleTheme($slug, array $d, $on, array $params = []): void
    {
        $model = new Tiger_Model_Module();
        $meta  = ['name' => $d['name'] ?? $slug, 'version' => $d['version'] ?? null];
        if ($on) {
            $makeDefault = ((string) ($params['make_default'] ?? '')) === '1';
            $model->setActive($slug, true, $meta);
            Tiger_Theme::activate($slug, $makeDefault);
        } else {
            $model->setActive($slug, false, $meta);
            Tiger_Theme::deactivate($slug);
        }
        $this->_success(
            ['slug' => $slug, 'theme' => true, 'active' => (bool) $on],
            $on ? 'system.theme.activated' : 'system.theme.deactivated',
            '/system/modules'
        );
    }

    /**
     * Search the Vendor Registry (empty + available=false when the registry isn't reachable). Each result
     * is annotated with its Add-screen `availability` (free|freemium|pass|paid) so the client renders the
     * right badge + button without re-interpreting the pricing block; the payload also carries this
     * install's TigerPASS `pass` state so PASS listings show "Get TigerPASS" vs a plain "Install".
     *
     * @param  array $params the /api payload (expects `q`; optional `sort`, `refresh`)
     * @apiParam string q Search text; empty lists everything.
     * @apiParam string(featured|title|latest) sort Result order (default featured).
     * @apiParam boolean refresh Bypass the directory cache.
     * @return void
     */
    public function search(array $params): void
    {
        if (!$this->_isAllowed('search')) { $this->_error('core.api.error.not_allowed'); return; }
        $sort    = (string) ($params['sort'] ?? 'featured');
        $refresh = !empty($params['refresh']);   // "Refresh directory" — bypass the 3h cache

        $results = Tiger_Module_Registry::search((string) ($params['q'] ?? ''), $sort, $refresh);
        foreach ($results as &$m) { $m['availability'] = self::_availabilityOf($m); }
        unset($m);

        $this->_success([
            'results'   => $results,
            'available' => Tiger_Module_Registry::available(),   // reads the copy search() just refreshed
            'taxonomy'  => Tiger_Module_Registry::taxonomy(),    // data-driven type/category filters
            'sort'      => $sort,
            'pass'      => self::_passState(),                   // {has, state} — no network (cached verdict)
            'nag'       => self::_passNagState(),                // {show, disabled} — whether to show the promo banner
        ]);
    }

    /**
     * PASS status + nag preference for this user (the TigerPASS tab reads this directly, independent of a
     * registry search — so the tab works even when the registry is unreachable).
     *
     * @param  array $params the /api payload (no fields)
     * @apiRequest none
     * @return void
     */
    public function passInfo(array $params): void
    {
        if (!$this->_isAllowed('passInfo')) { $this->_error('core.api.error.not_allowed'); return; }
        // `seats` — per-domain coverage for a multi-domain install ("N of M domains covered", TIGER-505).
        // Cached verdicts only; never the network.
        $this->_success(['pass' => self::_passState(), 'nag' => self::_passNagState(), 'seats' => Tiger_License_Seats::coverage()]);
    }

    /**
     * Snooze the TigerPASS promo banner for this user (NAG_SNOOZE_DAYS). Records `dismissed_at = now` in
     * the per-user `option` tier; the banner self-corrects — it reappears once the interval elapses, with
     * no reset logic. A brand-new subscription hides it anyway (see _passNagState).
     *
     * @param  array $params the /api payload (no fields beyond the screen's `_csrf`)
     * @apiRequest System_Form_ModulePass
     * @return void
     */
    public function snoozePassNag(array $params): void
    {
        if (!$this->_isAllowed('snoozePassNag')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModulePass(), $params)) { return; }
        $uid = self::_currentUserId();
        if ($uid !== '') {
            (new Tiger_Model_Option())->set(Tiger_Model_Option::SCOPE_USER, $uid, self::NAG_DISMISSED_KEY, (string) time());
        }
        $this->_success(['nag' => self::_passNagState()], 'system.pass.nag_snoozed');
    }

    /**
     * Turn the TigerPASS promo banner off (or back on) for this user — the "Disable TigerPASS nag alert"
     * switch. A per-user preference in the `option` tier, so one admin's choice never blinds another.
     *
     * @param  array $params the /api payload (expects `disabled` = 1|0)
     * @apiRequest System_Form_ModulePass
     * @apiParam boolean disabled Hide the TigerPASS banner (1) or show it again (0).
     * @return void
     */
    public function setPassNag(array $params): void
    {
        if (!$this->_isAllowed('setPassNag')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModulePass(), $params)) { return; }
        $uid = self::_currentUserId();
        if ($uid === '') { $this->_error('core.api.error.general'); return; }
        $disabled = in_array((string) ($params['disabled'] ?? ''), ['1', 'true', 'on'], true);
        (new Tiger_Model_Option())->set(Tiger_Model_Option::SCOPE_USER, $uid, self::NAG_DISABLED_KEY, $disabled ? '1' : '0');
        $this->_success(['nag' => self::_passNagState()], 'system.pass.nag_updated');
    }

    // ---- marketplace sources (the "Connect a marketplace" surface) --------------------------------

    /** The config-tier subtree an admin-connected/overridden source lives under. */
    const SOURCE_KEY_PREFIX = 'tiger.modules.sources.';
    /** The per-source config fields the Connect UI writes/removes. */
    const SOURCE_FIELDS = ['kind', 'url', 'label', 'priority', 'enabled', 'removable', 'default'];

    /**
     * List every catalog source the Add screen aggregates — shipped defaults, module-contributed
     * (register()), and admin-connected — with provenance so the UI can show who owns each and what may be
     * removed vs. only disabled.
     *
     * @param  array $params the /api payload (no fields)
     * @apiRequest none
     * @return void
     */
    public function sources(array $params): void
    {
        if (!$this->_isAllowed('sources')) { $this->_error('core.api.error.not_allowed'); return; }
        $this->_success(['sources' => self::_sourceList()]);
    }

    /**
     * Connect a new marketplace/directory: an admin pastes a label + an index URL (a `git-index` static
     * `index.json`, or a `live-api` endpoint). Stored in the config tier so it survives updates and the
     * admin owns it. The source just has to return `{modules, taxonomy}` — everything else is automatic.
     *
     * @param  array $params the /api payload (expects `label`, `url`; optional `kind`, `priority`)
     * @apiRequest System_Form_ModuleSource
     * @apiParam string label required The source's display name.
     * @apiParam string url required The index URL (http or https).
     * @apiParam string(git-index|live-api) kind The source type (default live-api).
     * @apiParam integer priority Lower wins a slug collision (default 5).
     * @return void
     */
    public function connectSource(array $params): void
    {
        if (!$this->_isAllowed('connectSource')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleSource(), $params)) { return; }

        $label = trim((string) ($params['label'] ?? ''));
        $url   = trim((string) ($params['url'] ?? ''));
        if ($label === '') { $this->_error('system.source.err_label'); return; }
        if (!preg_match('#^https?://#i', $url)) { $this->_error('system.source.err_url'); return; }

        $kind     = ($params['kind'] ?? '') === Tiger_Module_Source::KIND_GIT_INDEX
            ? Tiger_Module_Source::KIND_GIT_INDEX : Tiger_Module_Source::KIND_LIVE_API;
        $priority = max(0, (int) ($params['priority'] ?? 5));

        // A fresh id from the label; never collide with an existing source (default/module/connected).
        $existing = [];
        foreach (Tiger_Module_Registry::sources() as $s) { $existing[$s->id] = true; }
        $base = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($label)), '-') ?: 'source';
        $id   = $base; $n = 2;
        while (isset($existing[$id])) { $id = $base . '-' . $n++; }

        try {
            $cfg = new Tiger_Model_Config();
            $write = [
                'kind' => $kind, 'url' => $url, 'label' => $label,
                'priority' => (string) $priority, 'enabled' => '1', 'removable' => '1', 'default' => '0',
            ];
            foreach ($write as $field => $value) {
                $cfg->set(Tiger_Model_Config::SCOPE_GLOBAL, '', self::SOURCE_KEY_PREFIX . $id . '.' . $field, $value);
            }
            $this->_success(['id' => $id, 'sources' => self::_sourceList(true)], 'system.source.connected');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Enable/disable or reorder any source (works for defaults + module sources too — it writes a config
     * override that wins over what shipped/registered). Only the fields present are changed.
     *
     * @param  array $params the /api payload (expects `id`; optional `enabled`, `priority`)
     * @apiRequest System_Form_ModuleSource
     * @apiParam string id required The source to change.
     * @apiParam boolean enabled Enable or disable the source; omit to leave it.
     * @apiParam integer priority The new priority; omit to leave it.
     * @return void
     */
    public function updateSource(array $params): void
    {
        if (!$this->_isAllowed('updateSource')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleSource(), $params)) { return; }

        $id = self::_slugId((string) ($params['id'] ?? ''));
        if ($id === '' || !self::_sourceExists($id)) { $this->_error('system.source.err_unknown'); return; }

        try {
            $cfg = new Tiger_Model_Config();
            if (array_key_exists('enabled', $params)) {
                $on = in_array((string) $params['enabled'], ['1', 'true', 'on'], true);
                $cfg->set(Tiger_Model_Config::SCOPE_GLOBAL, '', self::SOURCE_KEY_PREFIX . $id . '.enabled', $on ? '1' : '0');
            }
            if (array_key_exists('priority', $params) && $params['priority'] !== '') {
                $cfg->set(Tiger_Model_Config::SCOPE_GLOBAL, '', self::SOURCE_KEY_PREFIX . $id . '.priority', (string) max(0, (int) $params['priority']));
            }
            $this->_success(['sources' => self::_sourceList(true)], 'system.source.updated');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Remove a CONNECTED marketplace (deletes its config subtree). A shipped default or a module-provided
     * source can't be removed here — disable it instead (or deactivate the owning module).
     *
     * @param  array $params the /api payload (expects `id`)
     * @apiRequest System_Form_ModuleSource
     * @apiParam string id required The connected source to remove.
     * @return void
     */
    public function removeSource(array $params): void
    {
        if (!$this->_isAllowed('removeSource')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleSource(), $params)) { return; }

        $id = self::_slugId((string) ($params['id'] ?? ''));
        $src = null;
        foreach (Tiger_Module_Registry::sources() as $s) { if ($s->id === $id) { $src = $s; break; } }
        if (!$src) { $this->_error('system.source.err_unknown'); return; }
        if ($src->origin !== 'connected') { $this->_error('system.source.err_not_removable'); return; }

        try {
            $cfg = new Tiger_Model_Config();
            foreach (self::SOURCE_FIELDS as $field) {
                $cfg->forget(Tiger_Model_Config::SCOPE_GLOBAL, '', self::SOURCE_KEY_PREFIX . $id . '.' . $field);
            }
            // Drop its per-source cache too, so a re-connect with the same id starts clean.
            $cache = defined('APPLICATION_ROOT') ? APPLICATION_ROOT . '/storage/cache/registry-' . $id . '.json' : '';
            if ($cache && is_file($cache)) { @unlink($cache); }
            $this->_success(['sources' => self::_sourceList(true)], 'system.source.removed');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /** The resolved source list as plain arrays (optionally refreshing the merged index so counts are live). */
    protected static function _sourceList(bool $refresh = false): array
    {
        if ($refresh) { Tiger_Module_Registry::available(true); }   // re-fetch so a just-connected source is live
        $out = [];
        foreach (Tiger_Module_Registry::sources() as $s) { $out[] = $s->toArray(); }
        return $out;
    }

    /** Whether a source id currently exists (any origin). */
    protected static function _sourceExists(string $id): bool
    {
        foreach (Tiger_Module_Registry::sources() as $s) { if ($s->id === $id) { return true; } }
        return false;
    }

    /** Reduce an id to the `[a-z0-9-]` shape a source id is allowed to take. */
    protected static function _slugId(string $id): string
    {
        return trim(strtolower(preg_replace('/[^a-zA-Z0-9-]+/', '-', $id)), '-');
    }

    /**
     * Activate a TigerPASS subscription key on this install. Validates the key shape, remembers it under
     * the reserved pass slug, and verifies it against the pass authority. Activation requires a POSITIVE,
     * SIGNED `valid` verdict — an unprovable key (a definitive `lapsed`, OR an `unknown` from an
     * unreachable/untrusted authority — e.g. an unsigned reply, or one whose signature doesn't match the
     * pinned public key) is refused and the key forgotten, so a random UUID can never unlock the premium
     * shelf. This is deliberately STRICTER than the ongoing nag-never-disable gate: that fail-open keeps an
     * ALREADY-active install running through an authority outage (renewal), but you can't ACTIVATE off a
     * key we couldn't prove in the first place. The heavy commerce (buy/renew) lives on webtigers.com; this
     * endpoint only accepts the resulting key.
     *
     * @param  array $params the /api payload (expects `key`)
     * @apiRequest System_Form_ModulePass
     * @apiParam string key required The TigerPASS license key (a UUID).
     * @return void
     */
    public function activatePass(array $params): void
    {
        if (!$this->_isAllowed('activatePass')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModulePass(), $params)) { return; }

        // A TigerPASS key is the license key TigerLicense mints — a lowercase v7 UUID (not a branded
        // "TPASS-…" string). Tiger_License_Pass::activate shape-checks it before any authority call.
        try {
            $state = Tiger_License_Pass::activate((string) ($params['key'] ?? ''));
            if ($state !== Tiger_License_Checker::VALID) {
                // Only a reached-home, signature-verified `valid` unlocks. `lapsed` = told no; anything else
                // (`unknown`) = we couldn't prove it — either way the key was forgotten and nothing unlocks.
                $this->_error($state === Tiger_License_Checker::LAPSED ? 'system.pass.lapsed' : 'system.pass.unverified');
                return;
            }
            $this->_success(['pass' => self::_passState()], 'system.pass.activated');
        } catch (InvalidArgumentException $e) {
            $this->_error($e->getMessage() === 'not_configured' ? 'system.pass.not_configured' : 'system.pass.invalid_format');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Remove the stored TigerPASS key from this install (a manage/troubleshoot action; the subscription
     * itself is cancelled on webtigers.com — this only forgets the key locally).
     *
     * @param  array $params the /api payload (no fields beyond the screen's `_csrf`)
     * @apiRequest System_Form_ModulePass
     * @return void
     */
    public function deactivatePass(array $params): void
    {
        if (!$this->_isAllowed('deactivatePass')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModulePass(), $params)) { return; }
        Tiger_License_Checker::forget(self::PASS_SLUG);
        $this->_success(['pass' => self::_passState()], 'system.pass.removed');
    }

    /**
     * This install's TigerPASS entitlement, read from the CACHED verdict (no network — safe to call on
     * every search). `has` is true when we hold a key and home has not definitively said `lapsed`
     * (`valid` = confirmed, `unknown` = couldn't reach home → assume-current, the fail-open rule).
     *
     * @return array{has:bool,state:string}
     */
    protected static function _passState(): array
    {
        $verdict = Tiger_License_Checker::status(self::PASS_SLUG);
        $state   = (string) $verdict['state'];
        $has     = !in_array($state, [Tiger_License_Checker::UNLICENSED, Tiger_License_Checker::LAPSED], true);
        return ['has' => $has, 'state' => $state];
    }

    /**
     * Whether to show the TigerPASS promo banner for the current user, and whether they've disabled it.
     * An active PASS suppresses it outright (nothing to promote); otherwise it's hidden while the user's
     * "disable" switch is on OR their dismiss is still inside the NAG_SNOOZE_DAYS window.
     *
     * @return array{show:bool,disabled:bool}
     */
    protected static function _passNagState(): array
    {
        if (self::_passState()['has']) { return ['show' => false, 'disabled' => false]; }   // subscribers never see it

        $uid = self::_currentUserId();
        if ($uid === '') { return ['show' => true, 'disabled' => false]; }

        $opt      = new Tiger_Model_Option();
        $disabled = (string) $opt->get(Tiger_Model_Option::SCOPE_USER, $uid, self::NAG_DISABLED_KEY) === '1';
        if ($disabled) { return ['show' => false, 'disabled' => true]; }

        $dismissedAt = (int) $opt->get(Tiger_Model_Option::SCOPE_USER, $uid, self::NAG_DISMISSED_KEY);
        $snoozed     = $dismissedAt > 0 && (time() - $dismissedAt) < (self::NAG_SNOOZE_DAYS * 86400);
        return ['show' => !$snoozed, 'disabled' => false];
    }

    /** The authenticated user's id (for per-user option scoping), or '' when there's no identity. */
    protected static function _currentUserId(): string
    {
        if (class_exists('Zend_Auth') && Zend_Auth::getInstance()->hasIdentity()) {
            $id = Zend_Auth::getInstance()->getIdentity();
            return (string) ($id->user_id ?? '');
        }
        return '';
    }

    /**
     * The Add-screen acquisition path for a listing: free | freemium | pass | paid. `pass` = a `licensed`
     * module covered by the TigerPASS subscription (marked by `pricing.plan = "tigerpass"` or a
     * `pricing.authority` matching this install's configured pass authority); any other `licensed` module
     * is a per-vendor paid one.
     *
     * @param  array $m a registry listing
     * @return string one of free|freemium|pass|paid
     */
    protected static function _availabilityOf(array $m): string
    {
        $p     = Tiger_Module_Pricing::of($m);
        $model = $p['model'];
        if ($model === Tiger_Module_Pricing::FREE)     { return 'free'; }
        if ($model === Tiger_Module_Pricing::FREEMIUM) { return 'freemium'; }
        if ($model === Tiger_Module_Pricing::LICENSED) {
            $pricing = (isset($m['pricing']) && is_array($m['pricing'])) ? $m['pricing'] : [];
            $plan    = strtolower((string) ($pricing['plan'] ?? ''));
            if ($plan === 'tigerpass' || self::_isPassAuthority((string) $p['authority'])) { return 'pass'; }
            return 'paid';   // a generic per-vendor licensed module (its own authority/key)
        }
        return 'paid';
    }

    /** The configured TigerPASS authority URL (`tiger.pass.authority`), or '' when unset. */
    protected static function _passAuthority(): string
    {
        return self::_passConfig('authority');
    }

    /** The pinned Ed25519 public key for the pass authority (`tiger.pass.public_key`), or '' (unsigned/dev). */
    protected static function _passPublicKey(): string
    {
        return self::_passConfig('public_key');
    }

    /** Whether an authority URL is this install's configured TigerPASS authority. */
    protected static function _isPassAuthority(string $authority): bool
    {
        $pa = self::_passAuthority();
        return $pa !== '' && rtrim($authority, '/') === rtrim($pa, '/');
    }

    /** Read a `tiger.pass.<key>` value from the resolved config, or '' when absent. */
    protected static function _passConfig(string $key): string
    {
        $cfg  = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        $t    = $cfg ? $cfg->get('tiger') : null;
        $pass = $t ? $t->get('pass') : null;
        return $pass ? (string) $pass->get($key) : '';
    }

    /**
     * Preview a module before install: pull module.json + TIGER.md from the repo and return the
     * manifest + rendered description. No side effects — the "review before you install" step.
     *
     * Authenticates first, exactly as {@see Tiger_Module_Installer::installFromUrl()} does. Without
     * it the preview reached GitHub anonymously, so a PRIVATE repo under a covered org 404'd twice
     * over — `releases/latest` and then the `/repos/{org}/{repo}` fallback latestRef() uses for the
     * default branch — leaving latestRef() null and this method reporting `repo_no_release`. The
     * message said the repo had no release; the truth was that we could not see the repo. The
     * install that follows was always going to succeed with the same token, which is why installing
     * such a module worked from the CLI (straight to installFromUrl) and failed in the UI.
     *
     * @param  array $params the /api payload (expects `url`, optional `ref`)
     * @apiParam string url The module's GitHub repo URL (required unless slug + a marketplace source are given).
     * @apiParam string ref The tag or branch to preview; empty uses the latest release.
     * @apiParam string slug A marketplace listing's slug (with source, previews the marketplace's copy).
     * @apiParam string source The marketplace source id the slug comes from.
     * @return void
     */
    public function inspect(array $params): void
    {
        if (!$this->_isAllowed('inspect')) { $this->_error('core.api.error.not_allowed'); return; }

        Tiger_Module_Registry::ensureAuth();   // private company repos resolve + preview (idempotent)

        // A marketplace (live-api) listing serves its OWN review copy: a paid/PASS module's code repo is
        // private, so its "View more" detail comes from the index (the marketplace vouches for + serves
        // the metadata), never a GitHub fetch. The Directory (git-index / public repos) path is below.
        $slug   = trim((string) ($params['slug'] ?? ''));
        $source = trim((string) ($params['source'] ?? ''));
        if ($slug !== '' && $source !== '' && Tiger_Module_Registry::sourceKind($source) === Tiger_Module_Source::KIND_LIVE_API) {
            $this->_inspectMarketplace($slug, $source);
            return;
        }

        $r = Tiger_Module_Github::parseRepo((string) ($params['url'] ?? ''));
        if (!$r) { $this->_error('system.error.repo_url'); return; }

        $ref = trim((string) ($params['ref'] ?? ''));
        if ($ref === '') { $ref = Tiger_Module_Github::latestRef($r['org'], $r['repo']); }
        if (!$ref) { $this->_error('system.error.repo_no_release'); return; }

        // A code module ships module.json; a theme ships theme.json (slug = 'theme-' + key).
        $mj = Tiger_Module_Github::fetchRaw($r['org'], $r['repo'], $ref, 'module.json');
        if ($mj !== null) {
            $m = json_decode($mj, true);
            if (!is_array($m) || empty($m['slug'])) { $this->_error('system.error.module_json_invalid'); return; }
        } else {
            $tj = Tiger_Module_Github::fetchRaw($r['org'], $r['repo'], $ref, 'theme.json');
            if ($tj === null) { $this->_error('system.error.no_manifest'); return; }
            $t = json_decode($tj, true);
            if (!is_array($t) || empty($t['key'])) { $this->_error('system.error.theme_json_invalid'); return; }
            $m = [
                'slug'        => 'theme-' . $t['key'],
                'name'        => $t['name'] ?? $t['key'],
                'version'     => $t['version'] ?? null,
                'author'      => $t['vendor'] ?? '',
                'license'     => $t['license'] ?? '',
                'description' => $t['description'] ?? '',
                'requires'    => $t['requires'] ?? new stdClass(),
                'type'        => 'theme',
            ];
        }

        $tigerMd  = Tiger_Module_Github::fetchRaw($r['org'], $r['repo'], $ref, 'TIGER.md');
        $descHtml = $tigerMd !== null ? Tiger_Module_Longform::render($tigerMd) : '';

        // "Installed" = recorded by the installer OR simply present on disk (discovered) — the
        // latter covers a theme/module placed manually or activated without an installer row.
        $row        = (new Tiger_Model_Module())->bySlug($m['slug']);
        $discovered = Tiger_Module_Discovery::all();
        $present    = $row || isset($discovered[$m['slug']]);
        $instVer    = $row ? $row->version : ($discovered[$m['slug']]['version'] ?? null);
        $author     = $m['author'] ?? '';
        if (is_array($author)) { $author = $author['name'] ?? ''; }

        $this->_success([
            'repo'             => "https://github.com/{$r['org']}/{$r['repo']}",
            'ref'              => $ref,
            'manifest'         => [
                'slug'        => $m['slug'],
                'name'        => $m['name'] ?? $m['slug'],
                'version'     => $m['version'] ?? null,
                'author'      => (string) $author,
                'license'     => $m['license'] ?? '',
                'description' => $m['description'] ?? '',
                'requires'    => $m['requires'] ?? new stdClass(),
                'pricing'     => $m['pricing']['model'] ?? null,
                // Advisory: has this module been tested for the Tiger version running here? (never blocks)
                'compat'      => Tiger_Module_Compat::check($m),
            ],
            'description_html' => $descHtml,
            'installed'        => (bool) $present,
            'installed_version'=> $instVer,
        ]);
    }

    /**
     * Preview a marketplace (live-api) listing from the index — the review path for a module whose code
     * repo is private (a PASS/paid module). Builds the manifest + rendered marketing readme from the
     * aggregated listing (the marketplace is the source of the review copy), through the same safe
     * render+scrub as a public TIGER.md. Mirrors inspect()'s response shape so renderDetail is unchanged.
     *
     * @param  string $slug   the listing slug
     * @param  string $source the live-api source id the listing came from
     * @return void
     */
    protected function _inspectMarketplace(string $slug, string $source): void
    {
        $listing = Tiger_Module_Registry::listing($slug, $source);
        if (!$listing) { $this->_error('system.error.listing_gone'); return; }

        // Resolved through the shared component: `readme` inline (a paid module's repo is private, so
        // its marketplace serves the copy) or a `tiger_md` URL — the SAME resolution and the SAME safe
        // render a marketplace's own listing page uses, so one listing can never look different here.
        $descHtml = Tiger_Module_Longform::html($listing);

        $row        = (new Tiger_Model_Module())->bySlug($slug);
        $discovered = Tiger_Module_Discovery::all();
        $present    = $row || isset($discovered[$slug]);
        $instVer    = $row ? $row->version : ($discovered[$slug]['version'] ?? null);

        $this->_success([
            // A paid module's repo is private — no public GitHub link to offer (the client hides the badge).
            'repo'             => '',
            'ref'              => (string) ($listing['ref'] ?? ''),
            'manifest'         => [
                'slug'        => $slug,
                'name'        => (string) ($listing['module'] ?? $listing['name'] ?? $slug),
                'version'     => $listing['version'] ?? $listing['ref'] ?? null,
                'author'      => (string) ($listing['vendor'] ?? ''),
                'license'     => (string) ($listing['license'] ?? ''),
                'description' => (string) ($listing['description'] ?? ''),
                'requires'    => $listing['requires'] ?? new stdClass(),
                'pricing'     => $listing['pricing']['model'] ?? null,
                'compat'      => Tiger_Module_Compat::check($listing),
            ],
            'description_html' => $descHtml,
            'installed'        => (bool) $present,
            'installed_version'=> $instVer,
        ]);
    }

    /**
     * Install (or update, with force) a module from a public GitHub URL.
     *
     * @param  array $params the /api payload (expects `url`, optional `ref`, `force`)
     * @apiRequest System_Form_ModuleInstall
     * @apiParam string url required The module's public GitHub repo URL.
     * @apiParam string ref The tag or branch to install; empty uses the latest release.
     * @apiParam boolean force Update in place when the module is already installed.
     * @return void
     */
    public function install(array $params): void
    {
        if (!$this->_isAllowed('install')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleInstall(), $params)) { return; }

        $url = (string) ($params['url'] ?? '');
        if (!Tiger_Module_Github::parseRepo($url)) { $this->_error('system.error.repo_url'); return; }
        $ref = trim((string) ($params['ref'] ?? ''));

        try {
            $r = Tiger_Module_Installer::installFromUrl($url, $ref !== '' ? $ref : null, ['force' => !empty($params['force'])]);
            $this->_success($r, !empty($r['updated']) ? 'system.module.updated' : 'system.module.installed', '/system/modules');
        } catch (Throwable $e) {
            $this->_installFailed($e, 'url');
        }
    }

    /**
     * Install a module from an uploaded .zip. Multipart POST to /api; the archive rides in
     * $_FILES['archive'] (not the JSON message body), so we read it directly. Same extract →
     * validate → place → migrate → publish → record path as a URL install (source=upload).
     *
     * @param  array $params the /api payload (optional `force` to update in place)
     * @apiRequest System_Form_ModuleInstall
     * @apiParam file archive required The module's .zip.
     * @apiParam boolean force Update in place when the module is already installed.
     * @return void
     */
    public function upload(array $params): void
    {
        if (!$this->_isAllowed('upload')) { $this->_error('core.api.error.not_allowed'); return; }
        // Multipart: the token rides in the same FormData as the archive (TigerUpload's `csrf` option).
        if (!$this->_validForm(new System_Form_ModuleInstall(), $params)) { return; }

        $f = $_FILES['archive'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $this->_error('system.error.upload_choose'); return;
        }
        if (($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            // Too large → the site's actual limit + how to raise it (TIGER-586), not a bare "too large".
            $this->_error(Tiger_Environment::uploadErrorMessage((int) $f['error']) ?? 'system.error.upload_failed');
            return;
        }
        if (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) { $this->_error('system.error.upload_invalid'); return; }
        if (!preg_match('/\.zip$/i', (string) ($f['name'] ?? ''))) { $this->_error('system.error.upload_not_zip'); return; }

        try {
            $r = Tiger_Module_Installer::installFromUpload($f['tmp_name'], ['force' => !empty($params['force'])]);
            $this->_success($r, !empty($r['updated']) ? 'system.module.updated' : 'system.module.installed', '/system/modules');
        } catch (Throwable $e) {
            $this->_installFailed($e, 'upload');
        }
    }

    // ----- per-vendor paid modules (single-module direct-buy; MARKETPLACE.md §6a) --------------------

    /**
     * CONNECT step: fetch a paid module vendor's `tigervendor.json` and return the consent payload
     * (api_base + key fingerprint + pin/changed state) the Add-screen gate shows before trusting it.
     * This does NOT pin — that's the deliberate second click (pinVendor).
     *
     * @param  array $params the /api payload (expects `vendor` = "owner/repo")
     * @apiRequest System_Form_ModuleInstall
     * @apiParam string vendor required The vendor's TigerVendor repo, as owner/repo.
     * @return void
     */
    public function connectVendor(array $params): void
    {
        if (!$this->_isAllowed('connectVendor')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleInstall(), $params)) { return; }
        $vendor = trim((string) ($params['vendor'] ?? ''));
        if ($vendor === '') { $this->_error('system.vendor.required'); return; }

        $consent = Tiger_License_Vendor::connect($vendor);
        if ($consent === null) { $this->_error('system.vendor.unreachable'); return; }
        $this->_success($consent, 'system.vendor.connected');
    }

    /**
     * Pin (trust) a vendor after the buyer consents. Re-fetches the manifest server-side and pins THAT
     * (never a client-supplied key), so a tampered payload can't install trust. Idempotent — overwrites
     * a prior pin (the re-consent path after a reviewed key change).
     *
     * @param  array $params the /api payload (expects `vendor` = "owner/repo")
     * @apiRequest System_Form_ModuleInstall
     * @apiParam string vendor required The vendor's TigerVendor repo to trust, as owner/repo.
     * @return void
     */
    public function pinVendor(array $params): void
    {
        if (!$this->_isAllowed('pinVendor')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleInstall(), $params)) { return; }
        $vendor = trim((string) ($params['vendor'] ?? ''));
        if ($vendor === '') { $this->_error('system.vendor.required'); return; }

        $m = Tiger_License_Vendor::manifest($vendor);
        if ($m === null) { $this->_error('system.vendor.unreachable'); return; }
        Tiger_License_Vendor::pin($vendor, $m);
        $this->_success(
            ['vendor' => $m['vendor'], 'fingerprint' => Tiger_License_Vendor::fingerprint($m['public_key'])],
            'system.vendor.pinned'
        );
    }

    /**
     * Install a `licensed` module from its vendor's authority with a bought key: resolves the PINNED
     * vendor key (the vendor must be connected first), asks the authority for a signed download, verifies
     * the artifact signature, installs, and remembers the license so update-gating works. This is the
     * per-vendor paid path (distinct from the TigerPASS subscription in activatePass).
     *
     * @param  array $params the /api payload (expects `vendor`, `product`|`slug`, `key` — optional for a TigerPASS module when the install has TigerPASS activated; optional `repository`, `force`)
     * @apiRequest System_Form_ModuleInstall
     * @apiParam string vendor required The vendor (owner/repo); it must be connected and pinned first.
     * @apiParam string product The product slug to install (required unless slug is given).
     * @apiParam string slug An alias for product.
     * @apiParam string key The license key; optional for a TigerPASS module when TigerPASS is active.
     * @apiParam string repository The release repository, when the authority needs it.
     * @apiParam boolean force Update in place when the module is already installed.
     * @return void
     */
    public function installLicensed(array $params): void
    {
        if (!$this->_isAllowed('installLicensed')) { $this->_error('core.api.error.not_allowed'); return; }
        if (!$this->_validForm(new System_Form_ModuleInstall(), $params)) { return; }

        $vendor  = trim((string) ($params['vendor'] ?? ''));
        $product = trim((string) ($params['product'] ?? $params['slug'] ?? ''));
        $key     = trim((string) ($params['key'] ?? ''));
        // A TigerPASS module installs under the install's activated TigerPASS key when no key is typed in —
        // one subscription covers the whole shelf. The key is read here, in-process; it never reaches the client.
        if ($key === '' && $vendor === self::PASS_VENDOR) {
            $key = (string) ((Tiger_License_Checker::get(self::PASS_SLUG) ?? [])['key'] ?? '');
        }
        if ($vendor === '' || $product === '' || $key === '') { $this->_error('system.license.incomplete'); return; }

        $pin = Tiger_License_Vendor::pinned($vendor);
        if ($pin === null) { $this->_error('system.vendor.not_connected'); return; }

        try {
            $r = Tiger_Module_Installer::installFromAuthority(
                (string) $pin['api_base'],
                $key,
                [
                    'product'    => $product,
                    'vendor'     => $vendor,
                    'public_key' => (string) $pin['public_key'],
                    'domain'     => $this->_installDomain(),
                    'repository' => ($params['repository'] ?? null) !== '' ? ($params['repository'] ?? null) : null,
                ],
                ['force' => !empty($params['force'])]
            );
            $this->_success($r, 'system.module.installed', '/system/modules');
        } catch (Throwable $e) {
            $this->_installFailed($e, 'licensed');
        }
    }

    /**
     * Report a failed install with the reason the installer gave, and log it.
     *
     * The installer and its guards (Tiger_Module_Installer, Tiger_Module_TableGuard,
     * Tiger_Module_Pricing) refuse a package with a RuntimeException whose message is written for
     * the person installing: no manifest at the package root, an invalid slug, a PHP requirement,
     * an unsigned licensed package, a table-prefix problem, a folder the web server can't write.
     * Swallowing that behind "please try again" left an admin with nothing to fix and nothing in
     * any log. So a RuntimeException's message is shown after the translated prefix; anything
     * else (a PHP error, which can carry internals) gets a generic line pointing at the system
     * log. Every failure is logged with its source, class and message. An already-installed
     * module keeps its own message.
     *
     * @param  Throwable $e      what the install threw
     * @param  string    $source which install path failed (url | upload | licensed)
     * @return void
     */
    protected function _installFailed(Throwable $e, string $source): void
    {
        if ($e->getCode() === Tiger_Module_Installer::E_ALREADY_INSTALLED) {
            $this->_error('system.error.module_exists');
            return;
        }

        Tiger_Log::error('module.install.failed', [
            'source' => $source,
            'class'  => get_class($e),
            'error'  => $e->getMessage(),
            'at'     => basename($e->getFile()) . ':' . $e->getLine(),
        ]);

        $reason = trim($e->getMessage());
        if (!($e instanceof RuntimeException) || $reason === '') {
            $this->_error('system.error.install_failed_unexpected');
            return;
        }
        $format = ($this->_translate && $this->_translate->isTranslated('system.error.install_failed_reason'))
            ? (string) $this->_translate->translate('system.error.install_failed_reason')
            : 'Install failed: %1$s';
        $this->_error(sprintf($format, $reason));
    }

    /** This install's domain (for the domain-bound license); the authority normalizes subdomains. */
    protected function _installDomain(): string
    {
        return Tiger_License_Pass::installDomain();
    }
}
