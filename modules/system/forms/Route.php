<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Form_Route — add a custom route (TIGER-569).
 *
 * A custom route is a pretty alias: a path prefix pointed at a `module/controller/action`, the rest of the path
 * handed on as `slug`. It only claims a URL no real controller handles. The form checks shape; whether the
 * prefix is reserved and whether the target exists are decided in System_Service_Routes::add (Tiger_Routing_Table).
 *
 * @api
 */
class System_Form_Route extends System_Form_RouteWrite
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
            ['text', 'name', [
                'required'   => true,
                'filters'    => ['StringTrim', 'StringToLower'],
                'validators' => [['Regex', false, ['pattern' => '/^[a-z][a-z0-9_]{0,63}$/']]],
                'attribs'    => array_merge($control, ['id' => 'system-route-name', 'maxlength' => 64, 'placeholder' => 'store']),
            ]],
            ['text', 'pattern', [
                'required'   => true,
                'filters'    => ['StringTrim'],
                'validators' => [['StringLength', false, ['max' => 191]]],
                'attribs'    => array_merge($control, ['id' => 'system-route-pattern', 'maxlength' => 191, 'placeholder' => 'store']),
            ]],
            ['text', 'target', [
                'required'   => true,
                'filters'    => ['StringTrim', 'StringToLower'],
                'validators' => [['StringLength', false, ['max' => 191]]],
                'attribs'    => array_merge($control, ['id' => 'system-route-target', 'maxlength' => 191, 'placeholder' => 'shop/index/index']),
            ]],
            ['text', 'priority', [
                'required'   => false,
                'filters'    => ['StringTrim'],
                'validators' => [['Int', false], ['Between', false, ['min' => -10000, 'max' => 10000]]],
                'attribs'    => array_merge($control, ['id' => 'system-route-priority', 'inputmode' => 'numeric', 'placeholder' => '100']),
            ]],
            ['hidden', 'preview', ['required' => false, 'filters' => [], 'validators' => []]],
        ];
    }
}
