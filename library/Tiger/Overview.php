<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Overview — the registry of facts a module adds to the site overview (`system/overview/get`).
 *
 * The overview is the first call an agent makes on a site it doesn't know (TIGER-578). Core fills in what
 * core knows — name, version, theme, locales, counts. A module that changes what a visitor or an agent
 * should expect registers a section from its Bootstrap: ComingSoon adds `holding_page`, so the overview
 * says whether visitors see the site or the holding page. Core never imports the module to ask.
 *
 * A section is a callable returning an array (or null to leave the section out). It runs inside the
 * overview call, as the caller, so it may read whatever the caller may read. A throwing section is left
 * out, not fatal — one module's bad day mustn't hide the rest of the overview.
 *
 * @api
 */
class Tiger_Overview
{
    /** @var array<string,callable> section key => provider */
    protected static $_sections = [];

    /**
     * Register (or replace) an overview section. Call from a module Bootstrap.
     *
     * @param  string   $key      the section's key in the overview (e.g. 'holding_page')
     * @param  callable $provider fn(): ?array
     * @return void
     */
    public static function register($key, callable $provider)
    {
        $key = (string) $key;
        if ($key !== '') {
            self::$_sections[$key] = $provider;
        }
    }

    /**
     * Every registered section's data, keyed. Sections that return null or throw are left out.
     *
     * @return array<string,array>
     */
    public static function sections()
    {
        $out = [];
        foreach (self::$_sections as $key => $provider) {
            try {
                $data = $provider();
                if (is_array($data)) {
                    $out[$key] = $data;
                }
            } catch (Throwable $e) {
                // fail-soft: leave the section out
            }
        }
        return $out;
    }

    /** Forget every section (tests). @return void */
    public static function reset()
    {
        self::$_sections = [];
    }
}
