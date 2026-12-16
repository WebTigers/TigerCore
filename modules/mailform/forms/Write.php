<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Form_Write — the shared base for every admin write on the inbox screen (settings, mark
 * handled, delete).
 *
 * Its only job is ONE CSRF salt for the set: the screen renders a single token and every action validates
 * against it. Per-class salts would mint one token per form in separate session slots, and the second
 * action would fail as "token expired".
 *
 * @api
 * @since 1.83.0
 */
abstract class Mailform_Form_Write extends Tiger_Form
{
    /** One salt for every mailform admin write. */
    protected function csrfSalt(): string
    {
        return 'mailform';
    }
}
