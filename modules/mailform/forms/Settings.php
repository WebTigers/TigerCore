<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Form_Settings — the contact form's settings: who receives the messages.
 *
 * Empty clears the recipient, which takes the form off the site (it renders nothing and refuses
 * submissions) rather than accepting messages nobody receives.
 *
 * @api
 * @since 1.83.0
 */
class Mailform_Form_Settings extends Mailform_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [
            ['text', 'recipient', [
                'required'   => false,
                'filters'    => ['StringTrim', 'StringToLower'],
                'validators' => [['EmailAddress', false, [
                    'hostname' => new Zend_Validate_Hostname(['allow' => Zend_Validate_Hostname::ALLOW_DNS, 'tld' => false]),
                ]]],
                'attribs'    => ['class' => 'form-control', 'type' => 'email', 'autocomplete' => 'off'],
            ]],
        ];
    }
}
