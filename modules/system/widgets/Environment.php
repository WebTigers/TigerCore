<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * System_Widget_Environment — the "PHP limits" dashboard card, on every Tiger install (TIGER-586).
 *
 * Lists the PHP limits a site owner can adjust — the largest file and request, memory, script time, form
 * fields, files per upload — flags the low ones with what to raise them to, and says how to raise them on
 * THIS site (the control panel's PHP screen on TigerHosting, else php.ini / .user.ini). So the 2 MB stock
 * upload limit is visible before an upload fails, not after.
 *
 * The numbers come from Tiger_Environment, the same source as `system/overview/get` → `environment`, so a
 * person on the dashboard and an agent over /api read the same values. Reads ini values only: no DB, no network.
 *
 * @api
 */
class System_Widget_Environment
{
    /**
     * The card body HTML.
     *
     * @return string
     */
    public function render(): string
    {
        $t      = $this->_t();
        $report = Tiger_Environment::report();

        $rows = '<tr><td class="text-body-secondary">' . $this->_esc($t('system.env.php')) . '</td>'
              . '<td class="text-end"><code>' . $this->_esc($report['php']) . '</code></td></tr>';
        foreach ($report['limits'] as $key => $l) {
            $badge = $l['low']
                ? ' <span class="badge text-bg-warning ms-1" title="' . $this->_esc(vsprintf($t('system.env.suggest'), [$l['suggest']])) . '">'
                  . $this->_esc($t('system.env.low')) . '</span>'
                : '';
            $rows .= '<tr><td class="text-body-secondary">' . $this->_esc($t('system.env.label.' . $key))
                   . '<div class="small font-monospace opacity-75">' . $this->_esc($key) . '</div></td>'
                   . '<td class="text-end align-middle text-nowrap">' . $this->_esc($l['display']) . $badge . '</td></tr>';
        }

        $low     = (bool) $report['low'];
        $summary = vsprintf($t('system.env.upload'), [$report['upload_limit']['display']]);
        $status  = $low
            ? '<div class="alert alert-warning small py-2 px-3 mb-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>'
              . $this->_esc($t('system.env.some_low')) . ' ' . $this->_esc($report['how_to_raise']) . '</div>'
            : '<div class="small text-body-secondary mb-2"><i class="fa-solid fa-circle-check text-success me-1"></i>'
              . $this->_esc($t('system.env.all_ok')) . '</div>';

        return '<div class="fw-semibold mb-1"><i class="fa-solid fa-file-arrow-up me-1"></i>' . $this->_esc($summary) . '</div>'
            . $status
            . '<table class="table table-sm small mb-0"><tbody>' . $rows . '</tbody></table>';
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
