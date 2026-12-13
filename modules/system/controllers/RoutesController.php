<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_RoutesController — the route manager (TIGER-569), at /system/routes and /admin/routes.
 *
 * Thin: renders the grid shell, the "add a route" form, the URL tester and the override modal. The list and
 * every write are /api calls (System_Service_Routes). ACL: admin+ sees the screen; the override and revert
 * controls only render for a role that holds those privileges (superadmin+), and the service refuses them
 * for anyone else regardless.
 */
class System_RoutesController extends Tiger_Controller_Admin_Action
{
    /** Admin shell (layout) comes from the base; keep the explicit init cascade. */
    public function init()
    {
        parent::init();
    }

    /** `/admin/routes` — every route in use, plus the add / test / override tools. */
    public function indexAction()
    {
        $this->view->title         = 'Routes — Tiger Admin';
        $this->view->useDataTables = true;
        $this->view->form          = new System_Form_Route();
        $this->view->editForm      = new System_Form_RouteOverride();
        $this->view->canAdd        = Tiger_Acl_Acl::identityIsAllowed('System_Service_Routes', 'add');
        $this->view->canOverride   = Tiger_Acl_Acl::identityIsAllowed('System_Service_Routes', 'override');
        $this->view->dbOff         = !Tiger_Routing_Table::dbEnabled();
    }
}
