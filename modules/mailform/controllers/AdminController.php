<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_AdminController — the contact form's inbox + its one setting (who receives the messages).
 *
 * Thin, per ADMIN.md: it renders the screen; the grid loads from `/api`
 * (Mailform_Service_Mailform::datatable) and every action is an `/api` call. Admin-only
 * (modules/mailform/configs/acl.ini).
 */
class Mailform_AdminController extends Tiger_Controller_Admin_Action
{
    /** Admin shell comes from the base; keep the explicit cascade hook. */
    public function init()
    {
        parent::init();
    }

    /** The inbox. */
    public function indexAction()
    {
        $this->view->title         = 'Contact Form — Tiger Admin';
        $this->view->statuses      = Mailform_Model_Message::STATUSES;
        $this->view->useDataTables = true;   // the layout loads jQuery + DataTables when set
        // The tier Mailform_Service_Mailform::saveSettings writes (TIGER-511).
        $this->view->recipient     = trim((string) Tiger_Model_Config::currentValue(Mailform_Service_Mailform::CONFIG_RECIPIENT, ''));
        // One CSRF token for every action on this screen (settings, status, delete share a salt — Mailform_Form_Write).
        $this->view->csrfForm      = new Mailform_Form_Settings();
    }
}
