<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Form_RouteName — name a route to revert or remove (TIGER-569).
 *
 * The kind and name plus the Routes screen's shared token.
 *
 * @api
 */
class System_Form_RouteName extends System_Form_RouteWrite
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
        ];
    }
}
