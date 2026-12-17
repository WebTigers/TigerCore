<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\System;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use System_Widget_Hosting;
use Tiger\Tests\Support\UnitTestCase;
use Zend_Config;
use Zend_Registry;

/**
 * System_Widget_Hosting — the core "TigerHosting" card. A site provisioned on TigerHosting (panel account +
 * control-plane URL in its config) links to its own control panel; any other site links out to the plans.
 */
#[CoversClass(System_Widget_Hosting::class)]
final class HostingWidgetTest extends UnitTestCase
{
    private $saved = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
    }

    protected function tearDown(): void
    {
        if ($this->saved !== null) { Zend_Registry::set('Zend_Config', $this->saved); }
        else { Zend_Registry::getInstance()->offsetUnset('Zend_Config'); }
        parent::tearDown();
    }

    private function config(array $panel): void
    {
        Zend_Registry::set('Zend_Config', new Zend_Config(['tiger' => ['panel' => $panel]]));
    }

    #[Test]
    public function an_unhosted_site_is_offered_the_plans_in_a_new_tab(): void
    {
        Zend_Registry::set('Zend_Config', new Zend_Config([]));

        $html = (new System_Widget_Hosting())->render();

        $this->assertFalse(System_Widget_Hosting::isHosted());
        $this->assertStringContainsString('href="' . System_Widget_Hosting::PLANS_URL . '"', $html);
        $this->assertStringContainsString('target="_blank" rel="noopener"', $html);
        $this->assertStringNotContainsString('href="/panel"', $html);
    }

    #[Test]
    public function a_site_on_tigerhosting_links_to_its_control_panel(): void
    {
        $this->config(['account_id' => 'acct_1', 'api_url' => 'https://127.0.0.1:2144/server/owner']);

        $html = (new System_Widget_Hosting())->render();

        $this->assertTrue(System_Widget_Hosting::isHosted());
        $this->assertStringContainsString('href="/panel"', $html);
        $this->assertStringNotContainsString(System_Widget_Hosting::PLANS_URL, $html);
    }

    #[Test]
    public function a_half_configured_panel_is_not_hosted(): void
    {
        $this->config(['account_id' => 'acct_1']);
        $this->assertFalse(System_Widget_Hosting::isHosted());
    }
}
