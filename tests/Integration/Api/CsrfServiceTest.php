<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Sms_Service_Settings;
use System_Form_DashboardLayout;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger_Model_Config;
use Tiger_Service_Csrf;
use Tiger_Service_Service;
use Zend_Registry;
use Zend_Session;

/** A stand-in service: a write that doesn't declare its form, a parameterless call, a token-only call. */
final class Csrfprobe_Service_Probe extends Tiger_Service_Service
{
    /**
     * Validates a form, but the docblock doesn't say which.
     *
     * @apiParam string name The name.
     */
    public function save(array $params): void { $this->_success(); }

    /**
     * Takes nothing.
     *
     * @apiRequest none
     */
    public function ping(array $params): void { $this->_success(); }

    /**
     * Posts only a token: no body fields, but the token is the SMS settings form's.
     *
     * @apiRequest none
     * @apiCsrf Sms_Form_Settings
     */
    public function tokenOnly(array $params): void { $this->_success(); }
}

/**
 * TIGER-580 — an agent in a browser session asks for the CSRF token a write needs, instead of guessing
 * which screen renders the form; and a refused token says whether it was missing or another form's.
 *
 * Pinned:
 *   - `tiger/csrf/get` returns the token of the form the operation declares, and that token lets the write
 *     through — more than once (a token is not single-use);
 *   - it refuses an operation the caller may not call, and an operation that isn't one;
 *   - a Bearer caller is told no token is needed;
 *   - a refused write reports `missing` when the session holds no token for the form, and `mismatch`
 *     (with its own message) when the caller sent another form's token.
 */
#[CoversClass(Tiger_Service_Csrf::class)]
#[CoversClass(Tiger_Service_Service::class)]
final class CsrfServiceTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Zend_Registry::set('tiger.auth.stateless', true);
    }

    protected function tearDown(): void
    {
        $reg = Zend_Registry::getInstance();
        if ($reg->offsetExists('tiger.auth.stateless')) { $reg->offsetUnset('tiger.auth.stateless'); }
        parent::tearDown();
    }

    /** Run $fn as a browser session would: CSRF applies, against an array-backed session. */
    private function cookieMode(callable $fn)
    {
        Zend_Registry::set('tiger.auth.stateless', false);
        $prior = Zend_Session::$_unitTestEnabled;
        Zend_Session::$_unitTestEnabled = true;
        $_SESSION = [];
        $w = new \ReflectionProperty(\Zend_Session_Abstract::class, '_writable');
        $priorW = (bool) $w->getValue();
        $w->setValue(null, true);
        try {
            return $fn();
        } finally {
            Zend_Registry::set('tiger.auth.stateless', true);
            Zend_Session::$_unitTestEnabled = $prior;
            $_SESSION = [];
            $w->setValue(null, $priorW);
        }
    }

    private function csrf(string $operation): object
    {
        return (new Tiger_Service_Csrf(['action' => 'get', 'operation' => $operation]))->getResponse();
    }

    private function save(string $brand, string $token): object
    {
        return (new Sms_Service_Settings(['action' => 'save', 'brand' => $brand, 'provider' => '', '_csrf' => $token]))->getResponse();
    }

    private function brand(): string
    {
        return (string) (new Tiger_Model_Config())->get(Tiger_Model_Config::SCOPE_GLOBAL, '', 'tiger.sms.brand');
    }

    #[Test]
    public function the_token_it_hands_out_lets_the_write_through_and_is_reusable(): void
    {
        $this->loginAs('admin');
        [$got, $first, $second] = $this->cookieMode(function () {
            $got = $this->csrf('sms/settings/save');
            $tok = (string) ($got->data['token'] ?? '');
            return [$got, $this->save('Acme', $tok), $this->save('Acme Two', $tok)];
        });

        $this->assertSame(1, (int) $got->result, json_encode($got->messages));
        $this->assertTrue($got->data['required']);
        $this->assertSame('_csrf', $got->data['field']);
        $this->assertSame('Sms_Form_Settings', $got->data['form']);
        $this->assertTrue($got->data['reusable']);
        $this->assertGreaterThan(0, $got->data['expires_in']);

        $this->assertSame(1, (int) $first->result, json_encode($first->messages));
        $this->assertSame(1, (int) $second->result, 'the same token works a second time: ' . json_encode($second->messages));
        $this->assertSame('Acme Two', $this->brand());
    }

    #[Test]
    public function it_refuses_an_operation_the_caller_may_not_call_or_that_is_not_one(): void
    {
        $this->loginAs('user');   // sms settings are admin-only
        $res = $this->cookieMode(fn () => $this->csrf('sms/settings/save'));
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('core.api.error.not_allowed', json_encode($res->messages));
        $this->assertNull($res->data, 'no token for an operation you may not call');

        $this->loginAs('admin');
        foreach (['sms/settings/nope', 'sms/settings/__construct', 'nope/nope/save', 'sms/settings/_formErrors'] as $op) {
            $res = $this->cookieMode(fn () => $this->csrf($op));
            $this->assertSame(0, (int) $res->result, $op);
            $this->assertStringContainsString('core.api.error.not_allowed', json_encode($res->messages), $op);
        }
        foreach (['', 'sms/settings', 'sms//save'] as $op) {
            $res = $this->cookieMode(fn () => $this->csrf($op));
            $this->assertStringContainsString('core.csrf.error.operation', json_encode($res->messages), "'$op'");
        }
    }

    #[Test]
    public function an_undeclared_form_is_unknown_not_unneeded(): void
    {
        // `/api` resolves csrfprobe/probe to the global name, so the stand-in is aliased there and the ACL
        // governs that name. loginAs() builds the ACL, so the rule goes in after it.
        if (!class_exists('Csrfprobe_Service_Probe', false)) { class_alias(Csrfprobe_Service_Probe::class, 'Csrfprobe_Service_Probe'); }
        $this->loginAs('admin');
        $acl = Zend_Registry::get('Zend_Acl');
        if (!$acl->has('Csrfprobe_Service_Probe')) { $acl->addResource('Csrfprobe_Service_Probe'); }
        $acl->allow('admin', 'Csrfprobe_Service_Probe');
        [$save, $ping, $only] = $this->cookieMode(fn () => [$this->csrf('csrfprobe/probe/save'), $this->csrf('csrfprobe/probe/ping'), $this->csrf('csrfprobe/probe/tokenOnly')]);

        $this->assertSame(1, (int) $save->result, json_encode($save->messages));
        $this->assertNull($save->data['required'], 'no @apiRequest form: unknown, never "not required"');
        $this->assertSame('undeclared', $save->data['reason']);
        $this->assertArrayNotHasKey('token', $save->data);

        $this->assertFalse($ping->data['required']);
        $this->assertSame('no_form', $ping->data['reason']);

        $this->assertTrue($only->data['required'], '@apiCsrf names the token form of a call whose body is none');
        $this->assertSame('Sms_Form_Settings', $only->data['form']);
    }

    #[Test]
    public function a_bearer_caller_needs_no_token(): void
    {
        $this->loginAs('admin');
        $res = $this->csrf('sms/settings/save');   // stateless, as setUp leaves it
        $this->assertSame(1, (int) $res->result);
        $this->assertFalse($res->data['required']);
        $this->assertSame('bearer', $res->data['reason']);
        $this->assertArrayNotHasKey('token', $res->data);
    }

    #[Test]
    public function a_refusal_says_missing_or_mismatch(): void
    {
        $this->loginAs('admin');
        [$missing, $mismatch] = $this->cookieMode(function () {
            $missing = $this->save('X', 'not-a-token');   // nothing issued for this form yet

            $this->csrf('sms/settings/save');             // issue the sms form's token...
            $el = (new System_Form_DashboardLayout())->getElement('_csrf');
            $el->initCsrfToken();
            $mismatch = $this->save('X', (string) $el->getHash());   // ...and send the dashboard's instead
            return [$missing, $mismatch];
        });

        $this->assertSame(0, (int) $missing->result);
        $this->assertSame('missing', $missing->data['csrf']['reason']);
        $this->assertSame('Sms_Form_Settings', $missing->data['csrf']['form']);
        $this->assertStringContainsString('"core.api.error.csrf"', json_encode($missing->messages));

        $this->assertSame(0, (int) $mismatch->result);
        $this->assertSame('mismatch', $mismatch->data['csrf']['reason']);
        $this->assertStringContainsString('core.api.error.csrf_mismatch', json_encode($mismatch->messages));
        $this->assertNotSame('X', $this->brand(), 'nothing written');
    }
}
