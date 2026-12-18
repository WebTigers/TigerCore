<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\License;

use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger_License_Checker;
use Tiger_License_Pass;
use Zend_Config;
use Zend_Registry;

/**
 * Tiger_License_Pass::activate / install — the primitives behind "Activate TigerPASS" and `tiger pass:*`
 * (TIGER-584). A control plane provisioning a hosted site names the authority that issued the key and the
 * site it belongs to; both must be what the authority is asked about, and only a `valid` verdict keeps it.
 */
final class PassActivateTest extends IntegrationTestCase
{
    private $priorConfig;

    protected function setUp(): void
    {
        parent::setUp();
        $this->priorConfig = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        Zend_Registry::set('Zend_Config', new Zend_Config([
            'tiger' => ['pass' => ['authority' => 'https://default-authority.test', 'public_key' => '']],
        ], true));
    }

    protected function tearDown(): void
    {
        Tiger_License_Checker::setTransport(null);
        Tiger_License_Checker::forget(Tiger_License_Pass::SLUG);
        if ($this->priorConfig !== null) { Zend_Registry::set('Zend_Config', $this->priorConfig); }
        parent::tearDown();
    }

    #[Test]
    public function an_explicit_authority_and_domain_are_what_the_authority_is_asked_and_what_is_kept(): void
    {
        $asked = [];
        Tiger_License_Checker::setTransport(static function (string $url, array $payload) use (&$asked) {
            $asked[] = ['url' => $url] + $payload;
            return ['valid' => true, 'ttl' => 3600];
        });

        $state = Tiger_License_Pass::activate(' 019F88B1-7CE7-7467-95B3-DB7A7433342C ', 'Author.Example.com',
            'https://issuer.test/shop/authority', '');

        $this->assertSame(Tiger_License_Checker::VALID, $state);
        $this->assertCount(1, $asked, 'one deliberate network check');
        $this->assertStringStartsWith('https://issuer.test/shop/authority', $asked[0]['url'], 'the issuing authority, not the default');
        $this->assertSame('019f88b1-7ce7-7467-95b3-db7a7433342c', $asked[0]['key'], 'the key is normalized');
        $this->assertSame('author.example.com', $asked[0]['domain'], 'the named site, not the (empty) CLI host');

        $kept = Tiger_License_Checker::get(Tiger_License_Pass::SLUG);
        $this->assertSame('https://issuer.test/shop/authority', $kept['authority']);
        $this->assertSame('author.example.com', $kept['domain']);
    }

    #[Test]
    public function a_key_the_authority_does_not_confirm_is_forgotten(): void
    {
        foreach ([['valid' => false], null] as $reply) {   // lapsed, then unreachable (unknown)
            Tiger_License_Checker::setTransport(static fn() => $reply);
            $state = Tiger_License_Pass::activate('019f88b1-7ce7-7467-95b3-db7a7433342c', 'a.example.com');
            $this->assertNotSame(Tiger_License_Checker::VALID, $state);
            $this->assertNull(Tiger_License_Checker::get(Tiger_License_Pass::SLUG), 'an unproven key is not kept');
        }
    }

    #[Test]
    public function a_malformed_key_is_refused_before_any_authority_call(): void
    {
        $called = false;
        Tiger_License_Checker::setTransport(static function () use (&$called) { $called = true; return ['valid' => true]; });
        try {
            Tiger_License_Pass::activate('TPASS-1234', 'a.example.com');
            $this->fail('a non-UUID key must be refused');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('format', $e->getMessage());
        }
        $this->assertFalse($called);
    }

    #[Test]
    public function install_refuses_when_no_tigerpass_is_activated(): void
    {
        $this->expectException(\RuntimeException::class);
        Tiger_License_Pass::install('author');
    }
}
