<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Mailform_Service_Render — the server-rendered contact form the `[mailform]` shortcode emits.
 *
 * Renders a real `<form>` (present for a crawler, and a progressive-enhancement target); mailform.form.js
 * intercepts submit, POSTs to Mailform_Service_Mailform::send over `/api`, and shows the server's message —
 * clearing the fields only on success, so a failed send keeps the visitor's text.
 *
 * Draws NOTHING while the site has no recipient set: a form that cannot deliver must not look as if it
 * can. Two anti-bot fields ride along, as in the newsletter form: a `_t` render timestamp and a `_hp`
 * honeypot hidden with the standard `hidden` attribute.
 *
 * Not a `Tiger_Service_Service`: shortcodes call this in-process; the browser talks to the /api service.
 *
 * @api
 * @since 1.83.0
 */
class Mailform_Service_Render
{
    /**
     * The contact form.
     *
     * @param  array $options `title`, `intro`, `button`, `subject` ("no" hides it), `subscribe` ("yes" shows
     *                        the newsletter box), `form` (a name stored on each message)
     * @return string         the HTML, or '' when the site has no recipient set
     */
    public function form(array $options = [])
    {
        if (Mailform_Service_Mailform::recipient() === '') { return ''; }

        $view   = $this->_view();
        $e      = fn($s) => $view->escape((string) $s);
        $title  = (string) ($options['title']  ?? $this->_t('mailform.form.title'));
        $intro  = (string) ($options['intro']  ?? '');
        $button = (string) ($options['button'] ?? $this->_t('mailform.form.submit'));
        $formId = preg_replace('/[^a-z0-9_.\-]/i', '', (string) ($options['form'] ?? 'contact')) ?: 'contact';
        $withSubject   = strtolower((string) ($options['subject'] ?? 'yes')) !== 'no';
        $withSubscribe = strtolower((string) ($options['subscribe'] ?? 'no')) === 'yes' && $this->_newsletterActive();
        $uid    = 'tiger-mailform-' . substr(md5($formId), 0, 6);

        $field = function ($name, $label, $input) use ($e, $uid) {
            return '<div class="mb-3">'
                 .   '<label class="form-label" for="' . $e($uid . '-' . $name) . '">' . $e($label) . '</label>'
                 .   $input
                 . '</div>';
        };

        $html = '<section class="tiger-mailform">'
              . ($title !== '' ? '<h2 class="h5 mb-2">' . $e($title) . '</h2>' : '')
              . ($intro !== '' ? '<p class="mb-3">' . $e($intro) . '</p>' : '')
              . '<div class="tiger-mailform-feedback" aria-live="polite"></div>'
              . '<form class="tiger-mailform-form" method="post" action="/api" novalidate>'
              .   '<input type="hidden" name="module" value="mailform">'
              .   '<input type="hidden" name="service" value="mailform">'
              .   '<input type="hidden" name="method" value="send">'
              .   '<input type="hidden" name="form" value="' . $e($formId) . '">'
              .   '<input type="hidden" name="_t" value="' . $e((string) time()) . '">'
              .   '<input type="text" name="_hp" hidden tabindex="-1" autocomplete="off" aria-hidden="true">'
              .   $field('name', $this->_t('mailform.form.name'),
                      '<input type="text" class="form-control" id="' . $e($uid . '-name') . '" name="name" autocomplete="name" maxlength="191" required>')
              .   $field('email', $this->_t('mailform.form.email'),
                      '<input type="email" class="form-control" id="' . $e($uid . '-email') . '" name="email" autocomplete="email" maxlength="191" required>')
              .   ($withSubject ? $field('subject', $this->_t('mailform.form.subject'),
                      '<input type="text" class="form-control" id="' . $e($uid . '-subject') . '" name="subject" maxlength="191">') : '')
              .   $field('message', $this->_t('mailform.form.message'),
                      '<textarea class="form-control" id="' . $e($uid . '-message') . '" name="message" rows="6" maxlength="'
                      . Mailform_Form_Send::MESSAGE_MAX . '" required></textarea>')
              .   ($withSubscribe
                      ? '<div class="form-check mb-3">'
                      .   '<input class="form-check-input" type="checkbox" id="' . $e($uid . '-subscribe') . '" name="subscribe" value="1">'
                      .   '<label class="form-check-label" for="' . $e($uid . '-subscribe') . '">' . $e($this->_t('mailform.form.subscribe')) . '</label>'
                      . '</div>'
                      : '')
              // The form's reCAPTCHA element, rendered here because this form is hand-built markup. Empty when
              // reCAPTCHA is off; for v3 the helper mints the token on this form's real submit event.
              .   $view->formRecaptcha('g-recaptcha-response', null, ['action' => 'mailform_send'])
              .   '<button type="submit" class="btn btn-primary">' . $e($button) . '</button>'
              . '</form>'
              . '<script src="' . $e($this->_asset($view, '/_modules/mailform/js/mailform.form.js')) . '" defer></script>'
              . '</section>';

        return $html;
    }

    /** Is the newsletter module switched on (so the "also subscribe me" box can do something)? */
    protected function _newsletterActive()
    {
        if (!class_exists('Newsletter_Service_Optin')) { return false; }
        try {
            return !in_array('newsletter', (new Tiger_Model_Module())->inactiveSlugs(), true);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** The themed view (helpers + escaping), or a bare one outside a request (CLI, test). */
    protected function _view()
    {
        if (Zend_Registry::isRegistered('Tiger_View')) { return Zend_Registry::get('Tiger_View'); }

        $view = new Zend_View();
        if (defined('TIGER_CORE_PATH')) {
            $view->addHelperPath(TIGER_CORE_PATH . '/library/Tiger/View/Helper', 'Tiger_View_Helper');
        }
        return $view;
    }

    /** The cache-busted asset URL, or the bare path outside a booted app (no docroot to stat). */
    protected function _asset($view, $path)
    {
        return defined('PUBLIC_PATH') ? $view->asset($path) : $path;
    }

    /** Translate a key: the active locale, else English, else the key itself. */
    protected function _t($key)
    {
        if (!Zend_Registry::isRegistered('Zend_Translate')) { return $key; }
        $t = Zend_Registry::get('Zend_Translate');
        if ($t->isTranslated($key)) { return $t->translate($key); }
        return $t->isTranslated($key, false, 'en') ? $t->translate($key, 'en') : $key;
    }
}
