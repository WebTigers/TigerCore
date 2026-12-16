<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Newsletter_Service_Optin — the in-process opt-in primitive: store a PENDING subscriber and email the
 * double-opt-in link.
 *
 * Shared by the public `/api` subscribe (Newsletter_Service_Subscribe::subscribe, after its honeypot,
 * too-fast, reCAPTCHA and rate-limit gates) and by other core forms that offer a "also subscribe me" box
 * (the mailform module). The CALLER owns the anti-bot gates; this class only records the request.
 * It never confirms anyone — consent is recorded at confirm(), when the person clicks the emailed link.
 *
 * Not a `Tiger_Service_Service`, so it is never reachable over `/api` (the dispatcher and the OpenAPI
 * generator only consider Tiger_Service_Service subclasses) — the same arrangement as
 * Newsletter_Service_Render.
 *
 * @api
 * @since 1.83.0
 */
class Newsletter_Service_Optin
{
    /**
     * Request a subscription for an address on one org's list.
     *
     * Never resurrects consent silently: a previously-unsubscribed address goes back to `pending` and must
     * confirm again; an already-confirmed address is left as it is (`confirmed => true` — the caller
     * decides whether to email it again).
     *
     * @param  string      $orgId  the list's org (the SITE's org on a public form — TIGER-511)
     * @param  string      $email  the address (lowercased here)
     * @param  string|null $name   optional display name
     * @param  string      $source where the signup came from (letters, digits, _ . -)
     * @param  array       $meta   optional `ip`, `user_agent`, `user_id`
     * @return array{token:string,confirmed:bool} the subscriber's token; confirmed = it already was
     */
    public function request($orgId, $email, $name = null, $source = 'form', array $meta = [])
    {
        $email  = strtolower(trim((string) $email));
        $name   = trim((string) $name) ?: null;
        $source = preg_replace('/[^a-z0-9_.\-]/i', '', (string) $source) ?: 'form';
        $orgId  = (string) $orgId;
        $model  = new Newsletter_Model_Subscriber();

        $existing = $model->forEmail($orgId, $email);
        if ($existing && $existing['status'] === Newsletter_Model_Subscriber::STATUS_CONFIRMED) {
            return ['token' => (string) $existing['token'], 'confirmed' => true];
        }

        $token = Tiger_Uuid::v4();   // opaque handle for the confirm/unsubscribe links
        $data  = [
            'email'           => $email,
            'name'            => $name,
            'status'          => Newsletter_Model_Subscriber::STATUS_PENDING,
            'consent_source'  => $source,
            'consent_at'      => null,   // consent is recorded at CONFIRM, not here
            'token'           => $token,
            'source'          => mb_substr($source, 0, 191),
            'ip'              => substr((string) ($meta['ip'] ?? ''), 0, 45),
            'user_agent'      => substr((string) ($meta['user_agent'] ?? ''), 0, 255),
            'user_id'         => ($meta['user_id'] ?? null) ?: null,
            'unsubscribed_at' => null,
        ];

        if ($existing) {
            $model->update($data, $model->getAdapter()->quoteInto('newsletter_subscriber_id = ?', $existing['newsletter_subscriber_id']));
        } else {
            $data['org_id'] = $orgId;
            $model->insert($data);
        }
        return ['token' => $token, 'confirmed' => false];
    }

    /**
     * Email the double-opt-in confirmation link. Best-effort: swallows its own send errors (the row
     * exists, and a mail hiccup must never surface as a failed signup), exactly like the signup
     * verification mail.
     *
     * @param  string      $email the address
     * @param  string|null $name  the display name
     * @param  string      $token the subscriber token
     * @return bool               whether the mail was handed to the transport
     */
    public function sendConfirmation($email, $name, $token)
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $url    = $scheme . '://' . $host . '/newsletter/confirm/token/' . rawurlencode((string) $token);

        try {
            $intro = $this->_t('newsletter.email.confirm_intro');
            $cta   = $this->_t('newsletter.email.confirm_cta');
            $html  = '<p>' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p>'
                   . '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
                   . htmlspecialchars($cta, ENT_QUOTES, 'UTF-8') . '</a></p>';

            (new Tiger_Mail())
                ->to((string) $email, (string) ($name ?? ''))
                ->subject($this->_t('newsletter.email.confirm_subject'))
                ->html($html)
                ->text($intro . "\n\n" . $url)
                ->send();
            return true;
        } catch (Throwable $e) {
            error_log('Tiger newsletter confirmation mail failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Translate a key: the active locale, else English, else the key itself (never a fatal). */
    protected function _t($key)
    {
        if (!Zend_Registry::isRegistered('Zend_Translate')) { return $key; }
        $t = Zend_Registry::get('Zend_Translate');
        if ($t->isTranslated($key)) { return $t->translate($key); }
        return $t->isTranslated($key, false, 'en') ? $t->translate($key, 'en') : $key;
    }
}
