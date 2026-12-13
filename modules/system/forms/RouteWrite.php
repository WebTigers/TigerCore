<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Form_RouteWrite — the shared base for the route manager's writes (add, override, revert, remove)
 * (TIGER-569).
 *
 * The Routes screen renders ONE `_csrf` token (from System_Form_Route) and posts it to every write, so the
 * salt is pinned to `System_Form_Route`.
 */
abstract class System_Form_RouteWrite extends Tiger_Form
{
    /**
     * One token for every Routes write.
     *
     * @return string
     */
    protected function csrfSalt(): string
    {
        return 'System_Form_Route';
    }
}
