<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Widget_Hosting — the core "TigerHosting" dashboard card, shown on every Tiger install.
 *
 *  - On a site that runs on TigerHosting (the account's config carries `tiger.panel.account_id` and
 *    `tiger.panel.api_url`, injected when the account is provisioned) it says so and links to the site's
 *    control panel.
 *  - Anywhere else it offers TigerHosting, linking out to the plans page.
 *
 * On the TigerHosting control plane itself, the TigerHosting module registers its own card under the
 * same id (`hosting.account`) and replaces this one with the customer's own order state.
 *
 * Reads config only: no DB, no network.
 *
 * @api
 */
class System_Widget_Hosting
{
    /** Where the plans live (the TigerHosting storefront). */
    const PLANS_URL = 'https://www.webtigers.com/hosting';

    /** The control panel on a hosted site (TigerPanel). */
    const PANEL_PATH = '/panel';

    /**
     * The card body HTML.
     *
     * @return string
     */
    public function render(): string
    {
        $t = $this->_t();
        if (self::isHosted()) {
            return $this->_card('fa-circle-check text-success', $t('system.hosting.hosted_title'),
                $t('system.hosting.hosted_body'), self::PANEL_PATH, $t('system.hosting.hosted_link'), false);
        }
        return $this->_card('fa-server text-body-secondary', $t('system.hosting.none_title'),
            $t('system.hosting.none_body'), self::PLANS_URL, $t('system.hosting.none_link'), true);
    }

    /**
     * Whether this install runs on TigerHosting (provisioned with a control-panel account).
     *
     * @return bool
     */
    public static function isHosted(): bool
    {
        $cfg = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        if (!($cfg instanceof Zend_Config) || !$cfg->get('tiger') || !$cfg->get('tiger')->get('panel')) {
            return false;
        }
        $panel = $cfg->get('tiger')->get('panel');
        return (string) $panel->get('account_id', '') !== '' && (string) $panel->get('api_url', '') !== '';
    }

    /** One centered state: icon, title, a line, and one action (an outside link opens in a new tab). */
    private function _card(string $icon, string $title, string $body, string $href, string $label, bool $external): string
    {
        $target = $external ? ' target="_blank" rel="noopener"' : '';
        return '<div class="text-center py-2">'
            . '<i class="fa-solid ' . $this->_esc($icon) . ' fs-3 d-block mb-2"></i>'
            . '<div class="fw-semibold">' . $this->_esc($title) . '</div>'
            . '<div class="small text-body-secondary mt-1 mb-2">' . $this->_esc($body) . '</div>'
            . '<a href="' . $this->_esc($href) . '" class="btn btn-sm btn-outline-secondary"' . $target . '>' . $this->_esc($label) . '</a>'
            . '</div>';
    }

    /** Translator closure with an English fallback (a dashboard on another locale still reads). */
    private function _t(): callable
    {
        $tr = Zend_Registry::isRegistered('Zend_Translate') ? Zend_Registry::get('Zend_Translate') : null;
        return function ($k) use ($tr) {
            if (!$tr) { return $k; }
            if ($tr->isTranslated($k)) { return $tr->translate($k); }
            return $tr->isTranslated($k, false, 'en') ? $tr->translate($k, 'en') : $k;
        };
    }

    private function _esc($s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}
