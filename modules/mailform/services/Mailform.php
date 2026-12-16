<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Service_Mailform — the `/api` surface for a site's public contact form.
 *
 * `send` is the one guest-allowed method: a visitor's message is STORED, then EMAILED to the recipient the
 * site owner set (`tiger.mailform.recipient`) with the visitor's address as Reply-To, so the owner simply
 * presses Reply. Nothing the visitor posts can choose the recipient, add a copy to themselves, or add a
 * second address — so the form can never be used to send mail to anyone but the site.
 *
 * Failure is never silent. With no recipient set, the form refuses (and the shortcode draws nothing). When
 * the mail does not go out, the reply is `result=0` with a plain "not sent" message — the visitor keeps
 * their text and can try again — and the stored message is flagged `mail_status=failed` in the inbox.
 *
 * Anti-bot (mirrors newsletter and comment): a `_hp` honeypot (a hit is accepted and DROPPED — telling a
 * bot it failed helps it iterate), a too-fast `_t` gate, a per-address rate limit, and the form's reCAPTCHA
 * element when the site has reCAPTCHA on.
 *
 * "Also subscribe me" (`subscribe=1`) hands the address to the newsletter module's opt-in
 * (Newsletter_Service_Optin): a PENDING subscriber plus the usual confirmation email. Mailform never
 * records consent itself. Skipped when the newsletter module is switched off.
 *
 * The rest — the inbox grid, mark handled, delete, the recipient setting — is admin-only, scoped to the
 * caller's org.
 *
 * @api
 * @since 1.83.0
 */
class Mailform_Service_Mailform extends Tiger_Service_Service
{
    /** The setting that holds who receives the messages. */
    const CONFIG_RECIPIENT = 'tiger.mailform.recipient';

    /** Max messages one address may send in the window. */
    const RATE_LIMIT  = 5;
    const RATE_WINDOW = 600;   // 10 minutes

    /** A form rendered and submitted faster than this is a bot, not a person. */
    const MIN_FILL_SECONDS = 3;

    /**
     * Send a message through the site's contact form.
     *
     * The message goes to the site owner, never to an address the caller chooses. `result=1` means it was
     * delivered to the mail transport; `result=0` means it was not sent (the reason is in `messages`).
     *
     * @param  array $params `name`, `email`, `subject`, `message`, `subscribe`, `form`, `_hp`, `_t`
     * @apiRequest Mailform_Form_Send
     * @apiParam string _hp Honeypot. Leave empty; a filled value is accepted and silently dropped.
     * @apiParam integer _t The Unix time the form was rendered (a submit under 3 seconds later is refused). Omit when there is no rendered form.
     * @return void
     */
    public function send(array $params): void
    {
        // A bot fills the invisible field: accept and drop, exactly as a real send looks.
        if (trim((string) ($params['_hp'] ?? '')) !== '') {
            $this->_success(['sent' => true], 'mailform.send.done');
            return;
        }
        if ($this->_tooFast($params)) { $this->_error('mailform.error.too_fast'); return; }

        $recipient = self::recipient();
        if ($recipient === '') { $this->_error('mailform.error.unavailable'); return; }

        $form = new Mailform_Form_Send();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $values = $form->getValues();

        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        if ($this->_rateLimited($ip)) { $this->_error('mailform.error.rate_limited'); return; }

        // Header-safe: no line breaks in anything that reaches a mail header.
        $name    = $this->_oneLine((string) $values['name']);
        $email   = strtolower(trim((string) $values['email']));
        $subject = $this->_oneLine((string) ($values['subject'] ?? ''));
        $message = trim((string) $values['message']);
        $formKey = (string) ($values['form'] ?? '') ?: 'contact';
        $wantSub = (string) ($values['subscribe'] ?? '') === '1';
        $orgId   = (string) Tiger_Model_Org::siteOrgId();
        $model   = new Mailform_Model_Message();

        try {
            $id = $this->_transaction(function () use ($model, $orgId, $formKey, $name, $email, $subject, $message, $ip) {
                return $model->insert([
                    'org_id'      => $orgId,
                    'form'        => $formKey,
                    'name'        => $name,
                    'email'       => $email,
                    'subject'     => $subject !== '' ? $subject : null,
                    'message'     => $message,
                    'mail_status' => Mailform_Model_Message::MAIL_PENDING,
                    'user_id'     => $this->_user_id ?: null,
                    'ip'          => $ip,
                    'user_agent'  => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    'status'      => Mailform_Model_Message::STATUS_NEW,
                ]);
            });
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
            return;
        }

        $error = $this->_deliver($recipient, $name, $email, $subject, $message, $formKey);
        $where = $model->getAdapter()->quoteInto('mailform_message_id = ?', (string) $id);
        $model->update($error === null
            ? ['mail_status' => Mailform_Model_Message::MAIL_SENT, 'mail_error' => null]
            : ['mail_status' => Mailform_Model_Message::MAIL_FAILED, 'mail_error' => mb_substr($error, 0, 255)], $where);

        if ($error !== null) {
            $this->_error('mailform.error.not_sent');
            return;
        }

        // The opt-in is best-effort and separate: the message is already sent, so a newsletter hiccup must
        // not turn a delivered message into a reported failure.
        if ($wantSub && $this->_subscribe($orgId, $email, $name, $ip)) {
            $model->update(['subscribed' => 1], $where);
        }

        $this->_success(['sent' => true], 'mailform.send.done');
    }

    /**
     * The inbox grid (DataTables server-side). Admin only.
     *
     * @param  array $params the DataTables request + an optional `status` filter
     * @apiRequest datatable
     * @apiParam string(new|handled) status Only messages in this state; empty for all.
     * @return void
     */
    public function datatable(array $params): void
    {
        if (!$this->_isAllowed('datatable')) { $this->_error('core.api.error.not_allowed'); return; }

        $dt     = $this->_dtParams($params);
        $status = (string) ($params['status'] ?? '');
        if (!in_array($status, Mailform_Model_Message::STATUSES, true)) { $status = ''; }

        $rows = (new Mailform_Model_Message())->forOrg(Tiger_Model_Config::currentOrgId(), $status);

        $data = [];
        foreach (array_slice($rows, (int) $dt['start'], max(1, (int) $dt['length'])) as $row) {
            $data[] = [
                'mailform_message_id' => $row['mailform_message_id'],
                'name'        => (string) $row['name'],
                'email'       => (string) $row['email'],
                'subject'     => (string) ($row['subject'] ?? ''),
                'message'     => (string) $row['message'],
                'form'        => (string) $row['form'],
                'subscribed'  => (int) $row['subscribed'] === 1,
                'mail_status' => (string) $row['mail_status'],
                'status'      => (string) $row['status'],
                'created_at'  => $row['created_at'],
            ];
        }

        $this->_dtResponse((int) $dt['draw'], count($rows), count($rows), $data);
    }

    /**
     * Mark a message handled, or back to new. Admin only, own org only.
     *
     * @param  array $params `mailform_message_id`, `status`, `_csrf` (session callers)
     * @apiRequest Mailform_Form_Message
     * @return void
     */
    public function setStatus(array $params): void
    {
        if (!$this->_isAllowed('setStatus')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Mailform_Form_Message();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $status = (string) $form->getValue('status');
        if ($status === '') {
            $form->getElement('status')->addError('mailform.error.status');
            $this->_formErrors($form);
            return;
        }

        $model = new Mailform_Model_Message();
        $row   = $model->forOrgById(Tiger_Model_Config::currentOrgId(), (string) $form->getValue('mailform_message_id'));
        if (!$row) { $this->_error('mailform.error.not_found'); return; }

        try {
            $this->_transaction(function () use ($model, $row, $status) {
                $model->update(['status' => $status], $model->getAdapter()->quoteInto('mailform_message_id = ?', $row['mailform_message_id']));
            });
            $this->_success(['status' => $status], 'mailform.admin.updated');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Delete a message from the inbox (soft delete). Admin only, own org only.
     *
     * @param  array $params `mailform_message_id`, `_csrf` (session callers)
     * @apiRequest Mailform_Form_Message
     * @return void
     */
    public function delete(array $params): void
    {
        if (!$this->_isAllowed('delete')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Mailform_Form_Message();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        $model = new Mailform_Model_Message();
        $row   = $model->forOrgById(Tiger_Model_Config::currentOrgId(), (string) $form->getValue('mailform_message_id'));
        if (!$row) { $this->_error('mailform.error.not_found'); return; }

        try {
            $this->_transaction(function () use ($model, $row) {
                $model->softDelete($model->getAdapter()->quoteInto('mailform_message_id = ?', $row['mailform_message_id']));
            });
            $this->_success(['deleted' => true], 'mailform.admin.deleted');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Read the contact form's settings for the caller's site. Admin only.
     *
     * @param  array $params none
     * @apiRequest none
     * @return void
     */
    public function getSettings(array $params): void
    {
        if (!$this->_isAllowed('getSettings')) { $this->_error('core.api.error.not_allowed'); return; }

        $recipient = trim((string) Tiger_Model_Config::currentValue(self::CONFIG_RECIPIENT, ''));
        $this->_success(['recipient' => $recipient, 'live' => $recipient !== ''], 'core.api.success');
    }

    /**
     * Set who receives the contact form's messages. Empty takes the form off the site. Admin only.
     *
     * @param  array $params `recipient`, `_csrf` (session callers)
     * @apiRequest Mailform_Form_Settings
     * @return void
     */
    public function saveSettings(array $params): void
    {
        if (!$this->_isAllowed('saveSettings')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Mailform_Form_Settings();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $recipient = strtolower(trim((string) $form->getValue('recipient')));

        try {
            $this->_transaction(function () use ($recipient) {
                // At the caller's org (TIGER-511): one site's inbox never changes another's.
                [$scope, $sid] = Tiger_Model_Config::settingScope();
                (new Tiger_Model_Config())->set($scope, $sid, self::CONFIG_RECIPIENT, $recipient);
            });
            $this->_success(['recipient' => $recipient, 'live' => $recipient !== ''], 'mailform.admin.saved');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Who receives this site's contact messages ('' = the form is off). Read for the SITE being served,
     * so a signed-in visitor from another org still reaches this site's owner.
     *
     * @apiExclude
     * @return string the address, or ''
     */
    public static function recipient()
    {
        return strtolower(trim((string) Tiger_Model_Config::siteValue(self::CONFIG_RECIPIENT, '')));
    }

    // ---- internals ---------------------------------------------------------

    /**
     * Email one message to the site owner. Returns null when the transport accepted it, else the error.
     */
    protected function _deliver($recipient, $name, $email, $subject, $message, $formKey)
    {
        $site  = trim((string) Tiger_Model_Config::siteValue('tiger.site.name', '')) ?: (string) ($_SERVER['HTTP_HOST'] ?? 'your site');
        $title = $subject !== '' ? $subject : sprintf($this->_t('mailform.email.subject'), $name);
        $esc   = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        $intro = sprintf($this->_t('mailform.email.intro'), $site);
        $html  = '<p>' . $esc($intro) . '</p>'
               . '<p><strong>' . $esc($this->_t('mailform.form.name')) . ':</strong> ' . $esc($name) . '<br>'
               . '<strong>' . $esc($this->_t('mailform.form.email')) . ':</strong> ' . $esc($email)
               . ($subject !== '' ? '<br><strong>' . $esc($this->_t('mailform.form.subject')) . ':</strong> ' . $esc($subject) : '')
               . '</p>'
               . '<p>' . nl2br($esc($message)) . '</p>'
               . '<p><small>' . $esc($this->_t('mailform.email.reply_hint')) . '</small></p>';
        $text  = $intro . "\n\n"
               . $this->_t('mailform.form.name') . ': ' . $name . "\n"
               . $this->_t('mailform.form.email') . ': ' . $email . "\n"
               . ($subject !== '' ? $this->_t('mailform.form.subject') . ': ' . $subject . "\n" : '')
               . "\n" . $message . "\n\n" . $this->_t('mailform.email.reply_hint');

        try {
            (new Tiger_Mail())
                ->to($recipient)
                ->replyTo($email, $name)
                ->subject('[' . $site . '] ' . $title)
                ->html($html)
                ->text($text)
                ->send();
            return null;
        } catch (Throwable $e) {
            Tiger_Log::warn('mailform.delivery_failed', ['form' => $formKey, 'error' => $e->getMessage()]);
            return $e->getMessage() ?: 'send failed';
        }
    }

    /** Hand the address to the newsletter opt-in. True when a subscription was requested. */
    protected function _subscribe($orgId, $email, $name, $ip)
    {
        if (!class_exists('Newsletter_Service_Optin') || !$this->_newsletterActive()) { return false; }
        try {
            $optin = new Newsletter_Service_Optin();
            $req   = $optin->request($orgId, $email, $name, 'mailform', [
                'ip'         => $ip,
                'user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'user_id'    => $this->_user_id ?? null,
            ]);
            if (empty($req['confirmed'])) {
                $optin->sendConfirmation($email, $name, $req['token']);
            }
            return true;
        } catch (Throwable $e) {
            Tiger_Log::warn('mailform.optin_failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /** Is the newsletter module switched on for this install? */
    protected function _newsletterActive()
    {
        try {
            return !in_array('newsletter', (new Tiger_Model_Module())->inactiveSlugs(), true);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Was this submitted implausibly fast for a person? */
    protected function _tooFast(array $params)
    {
        $rendered = (int) ($params['_t'] ?? 0);
        return $rendered > 0 && (time() - $rendered) < self::MIN_FILL_SECONDS;
    }

    /** Has this address sent too much, too fast? */
    protected function _rateLimited($ip)
    {
        return (string) $ip !== '' && (new Mailform_Model_Message())->recentCountByIp($ip, self::RATE_WINDOW) >= self::RATE_LIMIT;
    }

    /** Collapse a value to one line: nothing that reaches a mail header may carry a line break. */
    protected function _oneLine($s)
    {
        return trim((string) preg_replace('/[\r\n\t]+/', ' ', (string) $s));
    }

    /** Translate a key: the active locale, else English, else the key itself (never a fatal). */
    protected function _t($key)
    {
        if (!$this->_translate) { return $key; }
        if ($this->_translate->isTranslated($key)) { return $this->_translate->translate($key); }
        return $this->_translate->isTranslated($key, false, 'en') ? $this->_translate->translate($key, 'en') : $key;
    }
}
