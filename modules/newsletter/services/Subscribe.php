<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Newsletter_Service_Subscribe — the `/api` surface for newsletter opt-in collection.
 *
 * This module COLLECTS consent-first subscribers; it does NOT own consent policy or sending. A
 * subscribe is never auto-confirmed: it stores the row `pending`, mints an opaque token, and (best
 * effort) emails a confirmation link. `confirm()` redeems that token and records consent;
 * `unsubscribe()` opts out. Only CONFIRMED rows are ever exposed as an audience
 * (Newsletter_Service_Audience) — so a consumer such as TigerList receives opt-ins only, then still
 * applies its own consent/suppression before a single message is sent.
 *
 * BOUNDARY (registry = entitlement, TigerList = consent, a send = the intersection): the double
 * opt-in here is the *collection* confirmation a free standalone install needs to have a genuine
 * opt-in at all — it is deliberately NOT campaign consent or a suppression engine, which remain
 * TigerList's.
 *
 * `subscribe`/`confirm`/`unsubscribe` are guest-allowed (public acts). The honeypot, the too-fast
 * gate and the per-IP rate limit mirror the comment service — the same cheap flood guards a public,
 * write-capable endpoint needs.
 *
 * @api
 */
class Newsletter_Service_Subscribe extends Tiger_Service_Service
{
    /** Max subscribe attempts one address (IP) may make in the window. */
    const RATE_LIMIT  = 5;
    const RATE_WINDOW = 300;   // 5 minutes

    /** A form rendered and submitted faster than this is a bot, not a reader. */
    const MIN_FILL_SECONDS = 2;

    /**
     * Subscribe an email to the site's newsletter.
     *
     * Consent-first: the row is stored `pending` and a confirmation link is emailed. The response is
     * deliberately IDENTICAL whether the address is new, already pending or already confirmed, so the
     * endpoint can never be used to enumerate who is on the list.
     *
     * @param  array $params `email`, `name`, `source`, `_hp` (honeypot), `_t` (render timestamp)
     * @apiRequest Newsletter_Form_Subscribe
     * @apiParam string source Where the signup came from (letters, digits, _ . -); default form.
     * @return void
     */
    public function subscribe(array $params): void
    {
        // Bots fill the invisible field and submit instantly.
        if (trim((string) ($params['_hp'] ?? '')) !== '') { $this->_error('newsletter.error.rejected'); return; }
        if ($this->_tooFast($params)) { $this->_error('newsletter.error.too_fast'); return; }

        $form = new Newsletter_Form_Subscribe();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $values = $form->getValues();

        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        if ($this->_rateLimited($ip)) { $this->_error('newsletter.error.rate_limited'); return; }

        $email  = strtolower(trim((string) $values['email']));
        $name   = trim((string) ($values['name'] ?? '')) ?: null;
        // The SITE's list — a guest has no authenticated org, and a signed-in visitor subscribing on
        // this site joins this site's list, not their own org's (TIGER-511). Never '' (the shared tier
        // every org's audience used to read).
        $orgId  = (string) Tiger_Model_Org::siteOrgId();
        $source = (string) ($params['source'] ?? 'form');
        $optin  = new Newsletter_Service_Optin();

        try {
            // The opt-in primitive is shared with other public forms (mailform's "also subscribe me" box);
            // the anti-bot gates above stay here, with the caller.
            $req = $this->_transaction(function () use ($optin, $orgId, $email, $name, $source, $ip) {
                return $optin->request($orgId, $email, $name, $source, [
                    'ip'         => $ip,
                    'user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                    'user_id'    => $this->_user_id ?? null,
                ]);
            });

            // Mail is best-effort I/O AFTER commit — the row exists, so a mail hiccup must never
            // surface as failure (the confirm link can always be re-sent from the admin later).
            $optin->sendConfirmation($email, $name, $req['token']);

            $this->_success(['pending' => true], 'newsletter.subscribe.pending');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Confirm a pending subscription by its token — this is where consent is recorded.
     *
     * @param  array $params `token`
     * @apiParam string token required The confirmation token from the email link.
     * @return void
     */
    public function confirm(array $params): void
    {
        $model = new Newsletter_Model_Subscriber();
        $row   = $model->byToken((string) ($params['token'] ?? ''));
        if (!$row) { $this->_error('newsletter.error.token'); return; }

        try {
            if ($row['status'] !== Newsletter_Model_Subscriber::STATUS_UNSUBSCRIBED) {
                $model->update(
                    ['status' => Newsletter_Model_Subscriber::STATUS_CONFIRMED, 'consent_at' => gmdate('Y-m-d H:i:s')],
                    $model->getAdapter()->quoteInto('newsletter_subscriber_id = ?', $row['newsletter_subscriber_id'])
                );
            }
            $this->_success(['confirmed' => true], 'newsletter.confirm.done');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Unsubscribe by token — one click, no confirmation needed (opting out must always be easy).
     *
     * @param  array $params `token`
     * @apiParam string token required The subscriber token from the email link.
     * @return void
     */
    public function unsubscribe(array $params): void
    {
        $model = new Newsletter_Model_Subscriber();
        $row   = $model->byToken((string) ($params['token'] ?? ''));
        if (!$row) { $this->_error('newsletter.error.token'); return; }

        try {
            $model->update(
                ['status' => Newsletter_Model_Subscriber::STATUS_UNSUBSCRIBED, 'unsubscribed_at' => gmdate('Y-m-d H:i:s')],
                $model->getAdapter()->quoteInto('newsletter_subscriber_id = ?', $row['newsletter_subscriber_id'])
            );
            $this->_success(['unsubscribed' => true], 'newsletter.unsubscribe.done');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * The subscriber grid (DataTables server-side). Admin only.
     *
     * @param  array $params the DataTables request + an optional `status` filter
     * @apiRequest datatable
     * @apiParam string(pending|confirmed|unsubscribed) status Only subscribers in this status; empty for all.
     * @return void
     */
    public function datatable(array $params): void
    {
        if (!$this->_isAllowed('datatable')) { $this->_error('core.api.error.not_allowed'); return; }

        $dt     = $this->_dtParams($params);
        $status = (string) ($params['status'] ?? '');
        if ($status !== '' && !in_array($status, Newsletter_Model_Subscriber::STATUSES, true)) { $status = ''; }

        $rows = (new Newsletter_Model_Subscriber())->forOrg((string) ($this->_org_id ?? ''), $status, 1000);

        $data = [];
        foreach (array_slice($rows, (int) $dt['start'], max(1, (int) $dt['length'])) as $row) {
            $data[] = [
                'newsletter_subscriber_id' => $row['newsletter_subscriber_id'],
                'email'      => (string) $row['email'],
                'name'       => (string) ($row['name'] ?? ''),
                'status'     => (string) $row['status'],
                'source'     => (string) ($row['source'] ?? ''),
                'consent_at' => $row['consent_at'],
                'created_at' => $row['created_at'],
            ];
        }

        $this->_dtResponse((int) $dt['draw'], count($rows), count($rows), $data);
    }

    // ---- internals ---------------------------------------------------------

    /** Was this submitted implausibly fast for a human? */
    protected function _tooFast(array $params)
    {
        $rendered = (int) ($params['_t'] ?? 0);
        return $rendered > 0 && (time() - $rendered) < self::MIN_FILL_SECONDS;
    }

    /** Has this address (IP) tried to subscribe too much, too fast? */
    protected function _rateLimited($ip)
    {
        return (string) $ip !== '' && (new Newsletter_Model_Subscriber())->recentCountByIp($ip, self::RATE_WINDOW) >= self::RATE_LIMIT;
    }

    /** Translate a key: the active locale, else English, else the key itself (never a fatal). */
    protected function _t($key)
    {
        if (!$this->_translate) { return $key; }
        if ($this->_translate->isTranslated($key)) { return $this->_translate->translate($key); }
        return $this->_translate->isTranslated($key, false, 'en') ? $this->_translate->translate($key, 'en') : $key;   // English, never a raw key
    }
}
