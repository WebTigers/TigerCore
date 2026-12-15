<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Service_Csrf — hands an agent the CSRF token a given `/api` write needs (TIGER-580).
 *
 * In a browser session, a write that validates a Tiger_Form needs that form's `_csrf` value. Each form has
 * its own (the salt is the form class, unless a set of forms shares one), and the only way to get one used to
 * be rendering the screen that holds the form — so an agent had to guess which screen that was, and a token
 * scraped from the wrong screen was refused with "your security token expired". Ask this instead:
 *
 *     module=tiger&service=csrf&method=get&operation=cms/page/save
 *
 * It looks up the form the method declares (`@apiCsrf`, else `@apiRequest`), arms that form's token in your session exactly as
 * rendering the form would, and returns it. A token is NOT single-use: it stays valid for the form's timeout
 * (Tiger_Form::CSRF_TIMEOUT) within the session, for every write that validates that form.
 *
 * `data.required` is true (here is the token), false (this write needs none), or null (the method doesn't
 * declare its form with `@apiRequest`, so this can't tell — use a Bearer token for that call).
 *
 * It hands out a token only for an operation the caller may call — asking about anything else is answered
 * `not_allowed`, the same as calling it would be — so it grants nothing the caller didn't already have.
 * A Bearer-token caller needs no CSRF token at all, and is told so.
 *
 * @api
 */
class Tiger_Service_Csrf extends Tiger_Service_Service
{
    /**
     * The CSRF token for one operation's form, armed in your session.
     *
     * @param  array $params {operation: "module/service/method"}
     * @apiParam string operation required The operation you will call, as module/service/method (e.g. cms/page/save).
     * @return void
     */
    public function get(array $params): void
    {
        if (!$this->_isAllowed('get')) { $this->_error('core.api.error.not_allowed'); return; }

        $parts = explode('/', trim((string) ($params['operation'] ?? ''), '/'));
        if (count($parts) !== 3 || in_array('', $parts, true)) {
            $this->_error('core.csrf.error.operation');
            return;
        }
        [$module, $service, $asked] = $parts;
        $class  = Tiger_Service_Locator::className($module, $service);
        $method = $this->_operation($class, $asked);   // the method's real name: the ACL privilege is case-sensitive
        if ($method === '' || !$this->_isAllowed($method, $class)) {
            $this->_error('core.api.error.not_allowed');
            return;
        }

        if (Zend_Registry::isRegistered('tiger.auth.stateless') && Zend_Registry::get('tiger.auth.stateless')) {
            $this->_success(['operation' => $module . '/' . $service . '/' . $method, 'required' => false, 'reason' => 'bearer']);
            return;
        }

        $operation = $module . '/' . $service . '/' . $method;
        $gen       = new Tiger_OpenApi_Generator();
        $formClass = $gen->csrfForm($class, $method);
        $declared  = $gen->requestDeclaration($class, $method);
        if ($formClass === '' && ($declared === 'none' || $declared === 'datatable')) {
            // A read or a parameterless call that names no token form: no form, no token.
            $this->_success(['operation' => $operation, 'required' => false, 'reason' => 'no_form']);
            return;
        }
        if ($formClass === '') {
            // The method doesn't name its form (no `@apiRequest <Form>`), so this can't tell. It may still
            // validate one, and answering "not required" would send the caller into a refusal — so say
            // "unknown". The fix is the missing `@apiRequest` in that module; a Bearer token sidesteps it.
            $this->_success(['operation' => $operation, 'required' => null, 'reason' => 'undeclared']);
            return;
        }
        try { $form = new $formClass(); } catch (Throwable $e) { $form = null; }
        $el = ($form instanceof Zend_Form) ? $form->getElement('_csrf') : null;
        if (!$el instanceof Zend_Form_Element_Hash) {
            // Its form carries no token (csrf() off): nothing to send.
            $this->_success(['operation' => $operation, 'required' => false, 'reason' => 'no_form_token']);
            return;
        }

        $el->initCsrfToken();
        $this->_success([
            'operation'  => $operation,
            'required'   => true,
            'field'      => '_csrf',
            'token'      => (string) $el->getHash(),
            'form'       => $formClass,
            'expires_in' => (int) $el->getTimeout(),
            'reusable'   => true,
        ]);
    }

    /**
     * The real name of `$method` when it is an `/api` operation of `$class` (public, own, not a helper, not
     * excluded), else ''.
     */
    protected function _operation($class, $method)
    {
        if (!is_string($class) || !class_exists($class) || !is_subclass_of($class, 'Tiger_Service_Service')) {
            return '';
        }
        try {
            $m = new ReflectionMethod($class, $method);
        } catch (Throwable $e) {
            return '';
        }
        $ok = $m->isPublic() && !$m->isStatic() && $m->getName()[0] !== '_'
            && $m->getDeclaringClass()->getName() !== 'Tiger_Service_Service'
            && !$m->isConstructor() && !self::isApiExcluded($m);
        return $ok ? $m->getName() : '';
    }
}
