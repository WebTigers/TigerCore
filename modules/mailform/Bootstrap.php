<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Bootstrap — wires up the site's public contact form.
 *
 * Two seams, each guarded so the module is inert wherever the host registry is absent:
 *   - the `[mailform]` shortcode, so a page or theme drops the contact form in with no code;
 *   - the admin nav item (the inbox + the recipient setting), badged with the count of new messages.
 *
 * Nothing reaches a visitor until an admin sets a recipient: with none, the shortcode draws nothing and
 * `send` refuses — a form that cannot deliver never looks as if it can.
 */
class Mailform_Bootstrap extends Zend_Application_Module_Bootstrap
{
    /** The `[mailform]` shortcode — the contact form, no code required. */
    protected function _initMailformShortcode()
    {
        if (!class_exists('Tiger_Cms_Renderer')) { return; }

        Tiger_Cms_Renderer::registerShortcode('mailform', static function ($attrs) {
            return (new Mailform_Service_Render())->form(is_array($attrs) ? $attrs : []);
        });
    }

    /** The inbox, in the admin sidebar, with a count of messages not yet handled. */
    protected function _initMailformNav()
    {
        if (!class_exists('Tiger_Admin_Nav')) { return; }

        Tiger_Admin_Nav::register([
            'key'      => 'mailform',
            'label'    => 'mailform.nav.label',
            'icon'     => 'fa-envelope',
            'href'     => '/mailform/admin',
            'resource' => 'Mailform_AdminController',
            'order'    => 41,
            'badge'    => static function () {
                try {
                    return (new Mailform_Model_Message())->countForOrg(Tiger_Model_Config::currentOrgId());
                } catch (Throwable $e) {
                    return 0;   // a badge must never break the sidebar
                }
            },
        ]);
    }
}
