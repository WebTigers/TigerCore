<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Model_Message — the contact-form message store (migration 0070).
 *
 * A message is stored first and emailed second, so `mail_status` says whether it reached the site's
 * inbox. `status` is the owner's triage (`new` / `handled`). Every finder is scoped to ONE org (the site
 * the message was sent to) and excludes soft-deleted rows via activeSelect().
 *
 * @api
 * @since 1.83.0
 */
class Mailform_Model_Message extends Tiger_Model_Table
{
    protected $_name    = 'mailform_message';
    protected $_primary = 'mailform_message_id';

    const STATUS_NEW     = 'new';
    const STATUS_HANDLED = 'handled';

    /** The triage states a message may hold. */
    const STATUSES = [self::STATUS_NEW, self::STATUS_HANDLED];

    const MAIL_PENDING = 'pending';
    const MAIL_SENT    = 'sent';
    const MAIL_FAILED  = 'failed';

    /**
     * Messages for the admin inbox, newest first.
     *
     * @param  string $orgId  the site's org
     * @param  string $status '' for all, else one of STATUSES
     * @param  int    $limit  max rows
     * @return array<int,array> the rows
     */
    public function forOrg($orgId, $status = '', $limit = 1000)
    {
        $select = $this->activeSelect()
            ->where('org_id = ?', (string) $orgId)
            ->order('created_at DESC')
            ->limit(max(1, (int) $limit));
        if ((string) $status !== '') {
            $select->where('status = ?', (string) $status);
        }
        return $this->fetchAll($select)->toArray();
    }

    /**
     * One message, only if it belongs to the org — the ownership check every admin write makes.
     *
     * @param  string $orgId the caller's org
     * @param  string $id    the message id
     * @return array|null    the row
     */
    public function forOrgById($orgId, $id)
    {
        if ((string) $id === '') { return null; }
        $row = $this->fetchRow(
            $this->activeSelect()
                ->where('org_id = ?', (string) $orgId)
                ->where('mailform_message_id = ?', (string) $id)
        );
        return $row ? $row->toArray() : null;
    }

    /**
     * How many messages an org has in a triage state — the admin nav badge.
     *
     * @param  string $orgId  the site's org
     * @param  string $status one of STATUSES
     * @return int
     */
    public function countForOrg($orgId, $status = self::STATUS_NEW)
    {
        $db = $this->getAdapter();
        return (int) $db->fetchOne(
            $db->select()
                ->from($this->_name, ['n' => new Zend_Db_Expr('COUNT(*)')])
                ->where('org_id = ?', (string) $orgId)
                ->where('deleted = ?', 0)
                ->where('status = ?', (string) $status)
        );
    }

    /**
     * Count recent messages from an address — the flood-guard read (a guest has no user id, so the
     * address is the only handle a rate limit has).
     *
     * @param  string $ip      the address
     * @param  int    $seconds the window
     * @return int
     */
    public function recentCountByIp($ip, $seconds)
    {
        if ((string) $ip === '') { return 0; }
        $db = $this->getAdapter();
        return (int) $db->fetchOne(
            $db->select()
                ->from($this->_name, ['n' => new Zend_Db_Expr('COUNT(*)')])
                ->where('ip = ?', (string) $ip)
                ->where('created_at >= ?', date('Y-m-d H:i:s', time() - max(1, (int) $seconds)))
        );
    }
}
