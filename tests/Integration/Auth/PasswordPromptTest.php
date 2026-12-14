<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger_Auth_PasswordPrompt;
use Tiger_Model_User;
use Tiger_Model_UserCredential;
use Zend_Config;
use Zend_Registry;

/**
 * Tiger_Auth_PasswordPrompt (TIGER-573) — who is asked to set a password. Only an ACTIVE user with no
 * password credential; never someone who already has one, an inactive or unknown user, or no identity.
 */
#[CoversClass(Tiger_Auth_PasswordPrompt::class)]
final class PasswordPromptTest extends IntegrationTestCase
{
    private const KEY = 'ERERERERERERERERERERERERERERERERERERERERERE=';   // 32 × 0x11, base64
    private const PEP = 'cGVwcGVyLUEtMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=';

    protected function setUp(): void
    {
        parent::setUp();
        Zend_Registry::set('Zend_Config', new Zend_Config([
            'tiger' => ['crypto' => ['key' => self::KEY], 'security' => ['pepper' => self::PEP]],
        ], true));
    }

    private function makeUser(string $status = 'active'): string
    {
        return (string) (new Tiger_Model_User())->insert([
            'email'  => 'pwp-' . bin2hex(random_bytes(8)) . '@example.test',
            'status' => $status,
        ]);
    }

    #[Test]
    public function an_active_user_with_no_password_is_asked(): void
    {
        $this->assertTrue(Tiger_Auth_PasswordPrompt::needed($this->makeUser()));
    }

    #[Test]
    public function a_user_who_sets_a_password_is_no_longer_asked(): void
    {
        $user = $this->makeUser();
        $this->assertTrue(Tiger_Auth_PasswordPrompt::needed($user));

        (new Tiger_Model_UserCredential())->setPassword($user, 'a-Long-enough-passw0rd!');
        $this->assertFalse(Tiger_Auth_PasswordPrompt::needed($user));
    }

    #[Test]
    public function an_inactive_or_unknown_user_or_no_identity_is_never_asked(): void
    {
        $this->assertFalse(Tiger_Auth_PasswordPrompt::needed($this->makeUser('disabled')));
        $this->assertFalse(Tiger_Auth_PasswordPrompt::needed('01a00000-0000-7000-8000-000000000000'));
        $this->assertFalse(Tiger_Auth_PasswordPrompt::needed(''));
        $this->assertFalse(Tiger_Auth_PasswordPrompt::needed(null), 'no signed-in identity');
    }
}
