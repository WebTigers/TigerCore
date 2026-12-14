<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Auth_PasswordPrompt — does the signed-in user still need to set a password?
 *
 * Several flows create an account with NO password and sign the person straight in: a guest checkout
 * (TigerShop, TigerHosting), a magic link, an emailed one-time code. Once that session ends, the only way
 * back is another emailed code — so the app shell asks them to set one (TIGER-573). This class is the one
 * place that decides whether to ask:
 *
 *   - true  only for an ACTIVE user with no password credential;
 *   - false when a credential provider owns this user's password (e.g. TigerServer's system credential,
 *     or an external identity provider) — their password lives elsewhere, there is nothing to set here;
 *   - false for no identity, an unknown user, or any error (a prompt must never break a page).
 *
 * "Has a password" is remembered in the session once seen, so a user who has one costs one lookup per
 * session, not one per page.
 *
 * @api
 */
class Tiger_Auth_PasswordPrompt
{
    /** Session namespace holding the user ids already known to have a password. */
    const SESSION_NS = 'Tiger_Auth_PasswordPrompt';

    /**
     * Should the user be asked to set a password?
     *
     * @param  string|null $userId the user to check; null = the signed-in identity
     * @return bool
     */
    public static function needed(?string $userId = null): bool
    {
        try {
            if ($userId === null) {
                $idn    = Zend_Auth::getInstance()->hasIdentity() ? Zend_Auth::getInstance()->getIdentity() : null;
                $userId = ($idn && isset($idn->user_id)) ? (string) $idn->user_id : '';
            }
            if ($userId === '') { return false; }
            if (self::_known($userId)) { return false; }

            $user = (new Tiger_Model_User())->findById($userId);
            if (!$user || (string) $user->status !== 'active') { return false; }

            if (Tiger_Auth_Credential::providerFor($user) !== null
                || (new Tiger_Model_UserCredential())->passwordCredential($userId)) {
                self::_remember($userId);
                return false;
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Is this user already known (this session) to have a password? */
    protected static function _known(string $userId): bool
    {
        $ns = self::_ns();
        return $ns !== null && is_array($ns->has ?? null) && !empty($ns->has[$userId]);
    }

    /** Remember, for this session, that the user has a password. */
    protected static function _remember(string $userId): void
    {
        $ns = self::_ns();
        if ($ns === null) { return; }
        $has = is_array($ns->has ?? null) ? $ns->has : [];
        $has[$userId] = true;
        $ns->has = $has;
    }

    /** The session namespace, or null when no session is available (CLI, tests). */
    protected static function _ns(): ?Zend_Session_Namespace
    {
        if (PHP_SAPI === 'cli' || !Zend_Session::isStarted()) { return null; }
        try { return new Zend_Session_Namespace(self::SESSION_NS); } catch (Throwable $e) { return null; }
    }
}
