<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Form_Send — the public contact form's input contract.
 *
 * Name, email and message are required; subject and the "also subscribe me" box are optional. There is
 * deliberately NO recipient field: who receives the message is a server setting
 * (`tiger.mailform.recipient`), so the form can never be aimed at someone else's inbox.
 *
 * The email check skips the hostname validator's TLD list (`tld => false`): ZF1's list predates most of
 * today's TLDs, and refusing a real sender's `.studio` or `.agency` address on a contact form is the
 * failure that matters. The domain must still have a dot and valid labels.
 *
 * CSRF is DISABLED on purpose (csrf() => false), for the same reason as Newsletter_Form_Subscribe: the form
 * sits on a cached, anonymously-served page where a session-bound token is absent or stale. Its
 * protection is server-side — the fixed recipient, the honeypot, the too-fast gate, the per-address rate
 * limit, and reCAPTCHA when the site has it on.
 *
 * @api
 * @since 1.83.0
 */
class Mailform_Form_Send extends Tiger_Form
{
    /** Longest message accepted, in characters. */
    const MESSAGE_MAX = 5000;

    /** Public and cache-served — a session CSRF token adds friction, not safety. */
    protected function csrf(): bool
    {
        return false;
    }

    /** @return array the element schema */
    protected function elements(): array
    {
        return [
            ['text', 'name', [
                'required'   => true,
                'filters'    => ['StringTrim'],
                'validators' => [['StringLength', false, ['max' => 191]]],
                'attribs'    => ['class' => 'form-control', 'autocomplete' => 'name', 'placeholder' => $this->_t('mailform.form.name')],
            ]],
            ['text', 'email', [
                'required'   => true,
                'filters'    => ['StringTrim', 'StringToLower'],
                'validators' => [['EmailAddress', false, [
                    'hostname' => new Zend_Validate_Hostname(['allow' => Zend_Validate_Hostname::ALLOW_DNS, 'tld' => false]),
                ]]],
                'attribs'    => ['class' => 'form-control', 'type' => 'email', 'autocomplete' => 'email', 'placeholder' => $this->_t('mailform.form.email')],
            ]],
            ['text', 'subject', [
                'required'   => false,
                'filters'    => ['StringTrim'],
                'validators' => [['StringLength', false, ['max' => 191]]],
                'attribs'    => ['class' => 'form-control', 'placeholder' => $this->_t('mailform.form.subject')],
            ]],
            ['textarea', 'message', [
                'required'   => true,
                'filters'    => ['StringTrim'],
                'validators' => [['StringLength', false, ['max' => self::MESSAGE_MAX]]],
                'attribs'    => ['class' => 'form-control', 'rows' => 6, 'placeholder' => $this->_t('mailform.form.message')],
            ]],
            ['hidden', 'subscribe', [
                'required'   => false,
                'validators' => [['InArray', false, ['haystack' => ['0', '1', ''], 'strict' => false]]],
            ]],
            ['hidden', 'form', [
                'required'   => false,
                'validators' => [['Regex', false, ['pattern' => '/^[a-z0-9_.\-]{0,64}$/i']]],
            ]],
            // A contact message lands in a real inbox, so a script could flood it. Self-attaches
            // Tiger_Validate_Recaptcha — a pass-through while reCAPTCHA is off.
            ['recaptcha', 'recaptcha', ['action' => 'mailform_send']],
        ];
    }
}
