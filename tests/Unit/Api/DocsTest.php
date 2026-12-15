<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tiger_Api_Docs;

/**
 * TIGER-575 — the docs an agent is pointed at. The manifest must account for every platform doc
 * (a new root *.md can't silently go missing from agents), and path() must never read anything
 * that isn't on the list.
 */
#[CoversClass(Tiger_Api_Docs::class)]
final class DocsTest extends TestCase
{
    protected function setUp(): void
    {
        Tiger_Api_Docs::reset();
    }

    #[Test]
    public function every_root_doc_is_either_served_or_deliberately_excluded(): void
    {
        $m      = Tiger_Api_Docs::manifest();
        $listed = array_merge(array_keys($m['docs']), $m['excluded']);
        $onDisk = array_map(function ($f) { return basename($f, '.md'); }, glob(TIGER_CORE_PATH . '/*.md'));
        sort($listed);
        sort($onDisk);
        $this->assertSame($onDisk, $listed, 'add a new root doc to core/docs/agent-docs.json — docs or excluded');
        $this->assertSame([], array_intersect(array_keys($m['docs']), $m['excluded']), 'a doc is served or excluded, not both');
    }

    #[Test]
    public function the_reading_order_names_served_docs_and_every_link_is_https(): void
    {
        $m = Tiger_Api_Docs::manifest();
        $this->assertNotEmpty($m['read_first']);
        foreach ($m['read_first'] as $name) {
            $this->assertArrayHasKey($name, $m['docs']);
            $this->assertNotNull(Tiger_Api_Docs::path($name), $name . ' ships');
        }
        $g    = Tiger_Api_Docs::github();
        $urls = array_merge(array_column($m['web'], 'url'), [$g['org'], $g['all_public_repos']], array_column($g['repos'], 'url'));
        foreach ($urls as $u) {
            $this->assertStringStartsWith('https://', $u);
        }
        $names = array_column($g['repos'], 'name');
        $this->assertSame(count($names), count(array_unique($names)), 'no repo listed twice');
        $this->assertContains('TigerCore', $names);
    }

    #[Test]
    public function path_serves_only_listed_docs(): void
    {
        $this->assertSame(TIGER_CORE_PATH . '/AGENTS.md', Tiger_Api_Docs::path('AGENTS'));
        $this->assertSame(TIGER_CORE_PATH . '/AGENTS.md', Tiger_Api_Docs::path('AGENTS.md'));
        $this->assertNull(Tiger_Api_Docs::path('BACKLOG'), 'excluded');
        $this->assertNull(Tiger_Api_Docs::path('CLAUDE.md'), 'excluded');
        $this->assertNull(Tiger_Api_Docs::path('../composer.json'));
        $this->assertNull(Tiger_Api_Docs::path('composer'));
        $this->assertNull(Tiger_Api_Docs::path('/etc/passwd'));
        $this->assertNull(Tiger_Api_Docs::path(''));
    }

    #[Test]
    public function a_module_guide_is_served_only_for_an_active_module(): void
    {
        $this->assertSame(TIGER_CORE_PATH . '/modules/blog/AGENTS.md', Tiger_Api_Docs::path('module.blog', ['blog']));
        $this->assertNull(Tiger_Api_Docs::path('module.blog', ['cms']), 'inactive');
        $this->assertNull(Tiger_Api_Docs::path('module.nope', ['nope']), 'no such module');
        $this->assertNull(Tiger_Api_Docs::path('module.../system', ['blog']));
        $this->assertNull(Tiger_Api_Docs::path('module.blog', ['blog'], false), 'not without the modules capability');
        $this->assertSame([], Tiger_Api_Docs::index('https://site.test', ['blog'], false)['modules']);
    }

    #[Test]
    public function module_guides_are_an_admin_capability_in_the_shipped_acl(): void
    {
        \Zend_Registry::set('Zend_Acl', new \Tiger_Acl_Acl());
        try {
            foreach (['admin' => true, 'superadmin' => true, 'developer' => true,
                      'supermanager' => false, 'manager' => false, 'user' => false, 'guest' => false, '' => false] as $role => $may) {
                $this->assertSame($may, Tiger_Api_Docs::roleMayReadModules($role), 'role ' . $role);
            }
        } finally {
            \Zend_Registry::getInstance()->offsetUnset('Zend_Acl');
        }
        $this->assertFalse(Tiger_Api_Docs::roleMayReadModules('admin'), 'fails closed with no ACL');
    }

    #[Test]
    public function the_index_links_the_reading_order_platform_modules_and_the_web(): void
    {
        $i = Tiger_Api_Docs::index('https://site.test', ['blog']);
        $this->assertSame('https://site.test/api/docs/WHY-TIGER.md', $i['read_first'][0]);
        $names = array_column($i['platform'], 'name');
        $this->assertContains('CAPABILITIES', $names);
        $this->assertNotContains('BACKLOG', $names);
        $this->assertSame(['module.blog'], array_column($i['modules'], 'name'));
        $agents = $i['platform'][array_search('AGENTS', $names, true)];
        $this->assertSame('https://github.com/WebTigers/TigerCore/blob/v' . \Tiger_Version::VERSION . '/AGENTS.md', $agents['source']);
        $this->assertNotEmpty($i['web']);
        $this->assertSame('https://github.com/WebTigers', $i['github']['org']);
    }

    #[Test]
    public function the_guide_sections_carry_the_reading_order_and_the_web(): void
    {
        $md = Tiger_Api_Docs::guideMarkdown('https://site.test');
        $this->assertStringContainsString('## 6. How Tiger is built', $md);
        $this->assertStringContainsString('/api/docs/AGENTS.md', $md);
        $this->assertStringContainsString('https://webtigers.com/docs', $md);
        $this->assertStringContainsString('https://api.github.com/orgs/WebTigers/repos', $md);
    }

    #[Test]
    public function the_start_skill_is_named_with_https_links_and_heads_the_guide(): void
    {
        $s = Tiger_Api_Docs::startSkill();
        $this->assertSame('tiger-authoring', $s['name']);
        foreach (['url', 'raw', 'marketplace'] as $k) {
            $this->assertStringStartsWith('https://', $s[$k], $k);
        }
        $this->assertStringEndsWith('/skills/tiger-authoring/SKILL.md', $s['raw']);
        $this->assertSame($s, Tiger_Api_Docs::index('https://site.test', ['blog'])['start_skill']);

        $md = Tiger_Api_Docs::startSkillMarkdown();
        $this->assertStringStartsWith('## 0. Install the `tiger-authoring` skill first', $md);
        $this->assertStringContainsString($s['raw'], $md);

        // The guide marks where §0 goes, above §1.
        $guide = (string) file_get_contents(TIGER_CORE_PATH . '/core/docs/api-guide.md');
        $mark  = strpos($guide, '<!-- tiger:start-skill -->');
        $this->assertNotFalse($mark, 'api-guide.md carries the start-skill marker');
        $this->assertLessThan(strpos($guide, '## 1.'), $mark);
    }
}
