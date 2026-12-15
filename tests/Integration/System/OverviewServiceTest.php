<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\System;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use System_Service_Overview;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger_Model_Media;
use Tiger_Model_Menu;
use Tiger_Model_Page;
use Tiger_Overview;
use Tiger_Version;

/**
 * TIGER-578 — `system/overview/get`, the one read an agent makes first on a site it doesn't know.
 *
 * Pinned: admin+ only; it carries the version, theme, locales and the agent surfaces; its counts move when
 * pages, menus and media are added; a module's section (the way ComingSoon adds `holding_page`) appears, a
 * throwing or null section is left out without failing the call, and a section can't replace a core key.
 */
#[CoversClass(System_Service_Overview::class)]
#[CoversClass(Tiger_Overview::class)]
final class OverviewServiceTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tiger_Overview::reset();
    }

    protected function tearDown(): void
    {
        Tiger_Overview::reset();
        parent::tearDown();
    }

    private function overview(): object
    {
        return (new System_Service_Overview(['action' => 'get']))->getResponse();
    }

    #[Test]
    public function it_is_refused_below_admin(): void
    {
        foreach (['user', 'manager'] as $role) {
            $this->loginAs($role);
            $res = $this->overview();
            $this->assertSame(0, (int) $res->result, $role);
            $this->assertNull($res->data, "$role sees nothing");
        }
    }

    #[Test]
    public function it_describes_the_site(): void
    {
        $this->loginAs('admin');
        $res = $this->overview();
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $d = $res->data;
        $this->assertSame(Tiger_Version::VERSION, $d['tiger']['version']);
        $this->assertArrayHasKey('key', $d['theme']);
        $this->assertNotSame('', $d['locales']['default']);
        $this->assertContains($d['locales']['default'], $d['locales']['supported']);
        $this->assertIsBool($d['agents']['mcp']);
        $this->assertIsBool($d['agents']['in_app']);
        $this->assertSame('/api/guide', $d['next']['guide']);
        foreach (['site', 'counts'] as $k) { $this->assertArrayHasKey($k, $d); }
    }

    #[Test]
    public function its_counts_follow_the_content(): void
    {
        $this->loginAs('admin');
        $before = $this->overview()->data['counts'];

        $page = static fn (string $status) => (new Tiger_Model_Page())->insert([
            'type' => Tiger_Model_Page::TYPE_PAGE, 'locale' => 'en', 'title' => 'Seed', 'body' => '',
            'format' => Tiger_Model_Page::FORMAT_HTML, 'status' => $status, 'slug' => 'ov-' . uniqid(),
        ]);
        $page(Tiger_Model_Page::STATUS_PUBLISHED);
        $page(Tiger_Model_Page::STATUS_DRAFT);
        $page(Tiger_Model_Page::STATUS_DRAFT);
        foreach (['ov-menu-a', 'ov-menu-a', 'ov-menu-b'] as $key) {
            (new Tiger_Model_Menu())->insert(['org_id' => '', 'menu_key' => $key, 'parent_id' => null,
                'sort_order' => 0, 'label' => 'Item', 'status' => 'published']);
        }
        (new Tiger_Model_Media())->insert([
            'org_id' => 'org-test', 'disk' => 'local', 'storage_key' => 'org-test/images/' . uniqid() . '.png',
            'visibility' => Tiger_Model_Media::VISIBILITY_PUBLIC, 'kind' => Tiger_Model_Media::KIND_IMAGE,
            'mime_type' => 'image/png', 'extension' => 'png', 'file_size' => 70, 'filename' => 'a.png', 'title' => 'A',
        ]);

        $after = $this->overview()->data['counts'];
        $n = static fn (array $m, string $k) => (int) ($m[$k] ?? 0);
        $this->assertSame(1, $n($after['pages'], 'published') - $n($before['pages'], 'published'));
        $this->assertSame(2, $n($after['pages'], 'draft') - $n($before['pages'], 'draft'));
        $this->assertSame(2, $after['menus']['menus'] - $before['menus']['menus']);
        $this->assertSame(3, $after['menus']['items'] - $before['menus']['items']);
        $this->assertSame(1, $n($after['media'], 'image') - $n($before['media'], 'image'));
    }

    #[Test]
    public function a_modules_section_appears_and_a_bad_one_does_not_break_the_call(): void
    {
        Tiger_Overview::register('holding_page', static fn () => ['showing' => true]);
        Tiger_Overview::register('broken', static function () { throw new \RuntimeException('boom'); });
        Tiger_Overview::register('silent', static fn () => null);
        Tiger_Overview::register('tiger', static fn () => ['version' => '0.0.0']);   // may not replace core's

        $this->loginAs('admin');
        $res = $this->overview();
        $this->assertSame(1, (int) $res->result);
        $this->assertSame(['showing' => true], $res->data['holding_page']);
        $this->assertArrayNotHasKey('broken', $res->data);
        $this->assertArrayNotHasKey('silent', $res->data);
        $this->assertSame(Tiger_Version::VERSION, $res->data['tiger']['version']);
    }
}
