<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Service_Overview — one read that tells an agent what site it is on (TIGER-578).
 *
 * The questions every agent asks first — what is this site, which version, which theme, which languages,
 * how much is here, is the holding page up, can I reach MCP or the in-app agent — used to take five
 * datatable calls and a signed-out fetch of the home page. `/api/guide` now says "call this first".
 *
 * Counts are read in the caller's org scope (`_orgScope()`), the same scope the admin lists use. Modules add
 * sections through `Tiger_Overview` (ComingSoon adds `holding_page`). ACL: admin+ (modules/system/configs/acl.ini).
 *
 * @api
 */
class System_Service_Overview extends Tiger_Service_Service
{
    /**
     * The site at a glance: name, host, Tiger version, theme, locales, home page, counts, agent surfaces,
     * plus any module sections (e.g. `holding_page`). Read-only.
     *
     * @param  array $params (none)
     * @apiRequest none
     * @return void
     */
    public function get(array $params): void
    {
        if (!$this->_isAllowed('get')) { $this->_error('core.api.error.not_allowed'); return; }

        $scope = $this->_orgScope();
        $theme = ['key' => '', 'name' => ''];
        try { $t = Tiger_Theme::active(); $theme = ['key' => $t['key'], 'name' => $t['name']]; } catch (Throwable $e) {}

        $supported = array_values(array_filter(array_map('trim', explode(',', $this->_cfg('tiger.i18n.locales')))));
        if (!$supported) { $supported = ['en']; }
        $default = $this->_cfg('tiger.i18n.default') ?: $supported[0];

        $data = [
            'site' => [
                'name'      => $this->_cfg('tiger.site.name'),
                'host'      => (string) ($_SERVER['HTTP_HOST'] ?? ''),
                'home_page' => $this->_cfg('tiger.site.home_page'),
            ],
            'tiger'   => ['version' => Tiger_Version::VERSION],
            'theme'   => $theme,
            'locales' => ['default' => $default, 'supported' => $supported],
            'counts'  => [
                'pages' => $this->_try(fn () => (new Tiger_Model_Page())->countByStatus($scope)),
                'menus' => $this->_try(fn () => (new Tiger_Model_Menu())->countLive($scope)),
                'media' => $this->_try(fn () => (new Tiger_Model_Media())->countByKind($scope)),
            ],
            // The PHP limits an owner can adjust (TIGER-586) — read these before an upload or an install:
            // `upload_limit` is the largest file the site takes, `low` names any limit worth raising, and
            // `how_to_raise` says where on THIS site. The dashboard's "PHP limits" card shows the same values.
            'environment' => $this->_try(fn () => Tiger_Environment::report(), null),
            'agents'  => [
                'mcp'      => $this->_try(fn () => class_exists('Tiger_Mcp') && Tiger_Mcp::isEnabled(), false),
                'in_app'   => $this->_try(fn () => class_exists('Tiger_Agent') && Tiger_Agent::isConnected(), false),
            ],
            'next'    => [
                'guide'   => '/api/guide',
                'catalog' => '/api/openapi',
                'csrf'    => 'tiger/csrf/get — the token a form-validated write needs in a browser session',
            ],
        ];

        foreach (Tiger_Overview::sections() as $key => $section) {
            if (!isset($data[$key])) { $data[$key] = $section; }
        }

        $this->_success($data);
    }

    /** A config value as a string ('' when unset or not a scalar). */
    protected function _cfg(string $path): string
    {
        try {
            $node = Zend_Registry::get('Zend_Config');
            foreach (explode('.', $path) as $part) {
                if (!is_object($node) || !isset($node->$part)) { return ''; }
                $node = $node->$part;
            }
            return is_scalar($node) ? (string) $node : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    /** Run a read; a failure gives `$fallback` instead of failing the whole overview. */
    protected function _try(callable $fn, $fallback = null)
    {
        try { return $fn(); } catch (Throwable $e) { return $fallback; }
    }
}
