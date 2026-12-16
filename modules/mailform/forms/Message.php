<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Form_Message — an admin action on one inbox message (mark handled / new, delete).
 *
 * @api
 * @since 1.83.0
 */
class Mailform_Form_Message extends Mailform_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [
            ['hidden', 'mailform_message_id', [
                'required'   => true,
                'validators' => [['Regex', false, ['pattern' => '/^[0-9a-f-]{36}$/i']]],
            ]],
            ['hidden', 'status', [
                'required'   => false,
                'validators' => [['InArray', false, ['haystack' => Mailform_Model_Message::STATUSES]]],
            ]],
        ];
    }
}
