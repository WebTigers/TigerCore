<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Form_RouteOverride — override a route that already exists (TIGER-569; superadmin+).
 *
 * `kind` says which table the name lives in: `route` (a named router route — pattern, target, on/off) or
 * `alias` (a pretty alias — pattern, target, priority, on/off). Empty pattern/target keep what the route has.
 * The checks that matter (reserved heads, a real target, a locked route) live in System_Service_Routes::override.
 *
 * @api
 */
class System_Form_RouteOverride extends System_Form_RouteWrite
{
    /**
     * The declared schema.
     *
     * @return array<int,array> [type, name, options] triples
     */
    protected function elements(): array
    {
        $control = ['class' => 'form-control'];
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
            ['text', 'pattern', [
                'required'   => false,
                'filters'    => ['StringTrim'],
                'validators' => [['StringLength', false, ['max' => 191]]],
                'attribs'    => array_merge($control, ['id' => 'system-route-edit-pattern', 'maxlength' => 191]),
            ]],
            ['text', 'target', [
                'required'   => false,
                'filters'    => ['StringTrim', 'StringToLower'],
                'validators' => [['StringLength', false, ['max' => 191]]],
                'attribs'    => array_merge($control, ['id' => 'system-route-edit-target', 'maxlength' => 191]),
            ]],
            ['text', 'priority', [
                'required'   => false,
                'filters'    => ['StringTrim'],
                'validators' => [['Int', false], ['Between', false, ['min' => -10000, 'max' => 10000]]],
                'attribs'    => array_merge($control, ['id' => 'system-route-edit-priority', 'inputmode' => 'numeric']),
            ]],
            ['select', 'enabled', [
                'required'     => true,
                'multiOptions' => ['1' => 'system.routes.on', '0' => 'system.routes.off'],   // labels translate
                'attribs'      => ['class' => 'form-select', 'id' => 'system-route-edit-enabled'],
            ]],
            ['hidden', 'preview', ['required' => false, 'filters' => [], 'validators' => []]],
        ];
    }
}
