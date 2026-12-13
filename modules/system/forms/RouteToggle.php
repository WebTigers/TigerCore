<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Form_RouteToggle — switch one route on or off from its row (TIGER-569).
 *
 * The kind and name, the wanted state, and the Routes screen's shared token. Who may switch which route is the
 * service's call (System_Service_Routes::toggle).
 *
 * @api
 */
class System_Form_RouteToggle extends System_Form_RouteWrite
{
    /**
     * The declared schema.
     *
     * @return array<int,array> [type, name, options] triples
     */
    protected function elements(): array
    {
        return [
            ['hidden', 'kind', [
                'required'   => true,
                'validators' => [['InArray', false, ['haystack' => ['route', 'alias']]]],
            ]],
            ['hidden', 'name', [
                'required'   => true,
                'filters'    => ['StringTrim'],
                'validators' => [['Regex', false, ['pattern' => '/^[A-Za-z0-9_-]{1,96}$/']]],
            ]],
            ['hidden', 'enabled', [
                'required'   => true,
                'validators' => [['InArray', false, ['haystack' => ['0', '1']]]],
            ]],
        ];
    }
}
