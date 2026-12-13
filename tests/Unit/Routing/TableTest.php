<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Routing;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\UnitTestCase;
use Tiger_Model_Config;
use Tiger_Routing_Overrides;
use Tiger_Routing_Table;
use Zend_Config;
use Zend_Controller_Front;
use Zend_Controller_Request_Http;
use Zend_Controller_Router_Rewrite;
use Zend_Controller_Router_Route;
use Zend_Controller_Router_Route_Static;
use Zend_Registry;

/**
 * Tiger_Routing_Table (TIGER-569) — the route list, the overrides of named router routes, and the guardrails.
 *
 * The front controller gets the real core + module controller directories, so "is this target a real page?"
 * is answered against the shipped controllers (system/routes/index and system/sites/index exist; nothing else
 * here is assumed). Config is passed explicitly where a test is about a value, and put in the registry where a
 * test is about the default read path (the off switch).
 */
#[CoversClass(Tiger_Routing_Table::class)]
final class TableTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tiger_Routing_Overrides::clear();
        Tiger_Routing_Table::reset();
        Tiger_Model_Config::setIniBase(null);
        $front = Zend_Controller_Front::getInstance();
        $front->resetInstance();
        $front->addControllerDirectory(TIGER_CORE_PATH . '/core/controllers', 'default');
        $front->addModuleDirectory(TIGER_CORE_PATH . '/modules');
    }

    protected function tearDown(): void
    {
        Tiger_Routing_Overrides::clear();
        Tiger_Routing_Table::reset();
        Tiger_Model_Config::setIniBase(null);
        Zend_Controller_Front::getInstance()->resetInstance();
        parent::tearDown();
    }

    /** A router shaped like a real one: kernel routes first, then module routes (matched newest-first). */
    private function router(): Zend_Controller_Router_Rewrite
    {
        $r = Zend_Controller_Front::getInstance()->getRouter();
        $r->addRoute('tiger_api_root', new Zend_Controller_Router_Route('api', ['module' => 'default', 'controller' => 'api', 'action' => 'index']));
        $r->addRoute('shop__store', new Zend_Controller_Router_Route_Static('store', ['module' => 'system', 'controller' => 'sites', 'action' => 'index']));
        $r->addRoute('blog__archive', new Zend_Controller_Router_Route('blog/archive/:year', ['module' => 'system', 'controller' => 'sites', 'action' => 'index'], ['year' => '\d{4}']));
        $r->addRoute('system__admin_routes', new Zend_Controller_Router_Route_Static('admin/routes', ['module' => 'system', 'controller' => 'routes', 'action' => 'index']));
        return $r;
    }

    private function config(array $routes, array $aliases = []): Zend_Config
    {
        return new Zend_Config(['tiger' => ['routing' => ['route' => $routes, 'override' => $aliases]]]);
    }

    private function matchName(Zend_Controller_Router_Rewrite $r, string $path): ?string
    {
        $req = new Zend_Controller_Request_Http();
        $req->setPathInfo($path);
        try { $r->route($req); } catch (\Throwable $e) { return null; }
        return $r->getCurrentRouteName();
    }

    #[Test]
    public function a_routes_pattern_target_and_requirements_are_read_back_off_the_router(): void
    {
        $r = $this->router();
        $spec = Tiger_Routing_Table::spec($r->getRoute('blog__archive'));
        $this->assertSame('blog/archive/:year', $spec['pattern']);
        $this->assertSame('system/sites/index', $spec['target']);
        $this->assertSame(['year' => '\d{4}'], $spec['reqs']);
        $this->assertTrue($spec['editable']);

        $static = Tiger_Routing_Table::spec($r->getRoute('shop__store'));
        $this->assertSame(['static', 'store'], [$static['type'], $static['pattern']]);
    }

    #[Test]
    public function an_override_replaces_the_route_under_its_own_name_and_place(): void
    {
        $r = $this->router();
        $before = array_keys($r->getRoutes());
        $n = Tiger_Routing_Table::apply($r, $this->config([
            'shop__store' => ['route' => 'shop', 'target' => 'system/routes/index'],
        ]));

        $this->assertSame(1, $n);
        $this->assertSame($before, array_keys($r->getRoutes()), 'same name, same place in the match order');
        $this->assertSame('shop__store', $this->matchName($r, '/shop'));
        $this->assertNotSame('shop__store', $this->matchName($r, '/store'), 'the shipped path no longer matches it');
        $spec = Tiger_Routing_Table::spec($r->getRoute('shop__store'));
        $this->assertSame(['shop', 'system/routes/index'], [$spec['pattern'], $spec['target']]);
        $this->assertSame('store', Tiger_Routing_Table::original('shop__store')['pattern'], 'the shipped spec is kept for the list');
    }

    #[Test]
    public function a_rewritten_pattern_keeps_the_routes_requirements(): void
    {
        $r = $this->router();
        Tiger_Routing_Table::apply($r, $this->config(['blog__archive' => ['route' => 'news/:year']]));
        $this->assertSame('blog__archive', $this->matchName($r, '/news/2026'));
        $this->assertNotSame('blog__archive', $this->matchName($r, '/news/latest'), 'the \d{4} requirement still applies');
    }

    #[Test]
    public function switching_a_route_off_takes_it_out_of_the_router_but_keeps_it_in_the_list(): void
    {
        $r = $this->router();
        Tiger_Routing_Table::apply($r, $this->config(['shop__store' => ['enabled' => '0']]));
        $this->assertFalse($r->hasRoute('shop__store'));

        $row = array_values(array_filter(Tiger_Routing_Table::rows($r, $this->config([])), fn($x) => $x['name'] === 'shop__store'));
        $this->assertCount(1, $row);
        $this->assertFalse($row[0]['enabled']);
        $this->assertTrue($row[0]['overridden']);
    }

    #[Test]
    public function the_kernels_routes_and_anything_under_a_reserved_head_never_change(): void
    {
        $r = $this->router();
        $n = Tiger_Routing_Table::apply($r, $this->config([
            'tiger_api_root'       => ['enabled' => '0'],
            'system__admin_routes' => ['route' => 'manage/routes'],
        ]));
        $this->assertSame(0, $n);
        $this->assertTrue($r->hasRoute('tiger_api_root'));
        $this->assertSame('admin/routes', Tiger_Routing_Table::spec($r->getRoute('system__admin_routes'))['pattern']);
    }

    #[Test]
    public function an_override_that_would_swallow_every_url_or_point_nowhere_is_skipped(): void
    {
        $r = $this->router();
        $n = Tiger_Routing_Table::apply($r, $this->config([
            'shop__store'   => ['route' => ':page'],                 // would match /api, /login, everything
            'blog__archive' => ['target' => 'not a target'],
        ]));
        $this->assertSame(0, $n);
        $this->assertSame('store', Tiger_Routing_Table::spec($r->getRoute('shop__store'))['pattern']);
        $this->assertSame('system/sites/index', Tiger_Routing_Table::spec($r->getRoute('blog__archive'))['target']);
    }

    #[Test]
    public function every_controller_page_the_default_route_reaches_is_listed(): void
    {
        $byPath = [];
        foreach (Tiger_Routing_Table::actions() as $a) { $byPath[$a['pattern']] = $a['target']; }

        $this->assertSame('system/routes/index', $byPath['system/routes'] ?? null, 'index action collapses');
        $this->assertSame('system/sites/index', $byPath['system/sites'] ?? null);
        $this->assertSame('default/auth/login', $byPath['auth/login'] ?? null, 'the default namespace has no module segment');
        $this->assertArrayNotHasKey('error/error', $byPath, 'the error handler is not a page');

        $rows = [];
        foreach (Tiger_Routing_Table::rows($this->router(), $this->config([])) as $r) { $rows[$r['kind'] . ':' . $r['pattern']] = $r; }
        $this->assertSame('action', $rows['action:system/routes']['source']);
        $this->assertTrue($rows['action:auth/login']['locked'], 'a controller page under a reserved head is locked');
    }

    #[Test]
    public function the_sitemap_registrys_content_pages_are_listed_once(): void
    {
        \Tiger_Sitemap::register('t569', fn() => [['loc' => '/about'], ['loc' => '/about'], ['loc' => '/'], ['loc' => 'system/sites']]);
        try {
            $rows = array_values(array_filter(Tiger_Routing_Table::rows($this->router(), $this->config([])), fn($r) => $r['kind'] === 'page'));
            $paths = array_column($rows, 'pattern');
            $this->assertContains('about', $paths);
            $this->assertSame(1, count(array_keys($paths, 'about')), 'listed once');
            $this->assertNotContains('', $paths, 'the home page is not a route row');
            $this->assertNotContains('system/sites', $paths, 'a URL a controller page already lists is not repeated');
            $this->assertSame('t569', $rows[array_search('about', $paths)]['module']);
        } finally {
            $p = new \ReflectionProperty(\Tiger_Sitemap::class, '_providers');
            $all = $p->getValue(); unset($all['t569']); $p->setValue(null, $all);
        }
    }

    #[Test]
    public function only_named_unlocked_routes_get_a_switch_and_an_added_one_is_the_admins(): void
    {
        $this->assertSame('custom',  Tiger_Routing_Table::switchTier(['kind' => 'alias', 'source' => 'custom', 'locked' => false]));
        $this->assertSame('shipped', Tiger_Routing_Table::switchTier(['kind' => 'alias', 'source' => 'module', 'locked' => false]));
        $this->assertSame('shipped', Tiger_Routing_Table::switchTier(['kind' => 'route', 'source' => 'module', 'locked' => false]));
        $this->assertNull(Tiger_Routing_Table::switchTier(['kind' => 'route', 'source' => 'kernel', 'locked' => true]));
        $this->assertNull(Tiger_Routing_Table::switchTier(['kind' => 'action', 'source' => 'action', 'locked' => false]));
        $this->assertNull(Tiger_Routing_Table::switchTier(['kind' => 'page', 'source' => 'content', 'locked' => false]));
    }

    #[Test]
    public function a_modules_catch_all_route_can_be_switched_off(): void
    {
        $r = $this->router();
        $r->addRoute('wiki__page', new Zend_Controller_Router_Route(':page', ['module' => 'system', 'controller' => 'sites', 'action' => 'index']));
        $this->assertFalse(Tiger_Routing_Table::isLocked('wiki__page', ':page'));
        $this->assertSame(1, Tiger_Routing_Table::apply($r, $this->config(['wiki__page' => ['enabled' => '0']])));
        $this->assertFalse($r->hasRoute('wiki__page'));
    }

    public static function patterns(): array
    {
        return [
            'plain'              => ['store', null],
            'variable'           => ['store/:slug', null],
            'wildcard at end'    => ['store/*', null],
            'empty'              => ['', 'system.routes.error.pattern'],
            'variable first'     => [':slug', 'system.routes.error.pattern_root'],
            'wildcard first'     => ['*', 'system.routes.error.pattern_root'],
            'wildcard mid'       => ['a/*/b', 'system.routes.error.pattern'],
            'space'              => ['a b', 'system.routes.error.pattern'],
            'reserved api'       => ['api/x', 'system.routes.error.reserved'],
            'reserved login'     => ['Login', 'system.routes.error.reserved'],
            'reserved admin'     => ['/admin/anything/', 'system.routes.error.reserved'],
        ];
    }

    #[Test]
    #[DataProvider('patterns')]
    public function a_typed_pattern_is_checked(string $pattern, ?string $error): void
    {
        $this->assertSame($error, Tiger_Routing_Table::checkPattern($pattern));
    }

    #[Test]
    public function a_target_must_be_a_real_controller_action(): void
    {
        $this->assertNull(Tiger_Routing_Table::checkTarget('system/routes/index'));
        $this->assertSame('system.routes.error.target_missing', Tiger_Routing_Table::checkTarget('system/routes/nope'));
        $this->assertSame('system.routes.error.target_missing', Tiger_Routing_Table::checkTarget('system/nope/index'));
        $this->assertSame('system.routes.error.target', Tiger_Routing_Table::checkTarget('system/routes'));
        $this->assertSame('system.routes.error.target', Tiger_Routing_Table::checkTarget('System/Routes/Index'));
    }

    #[Test]
    public function the_local_ini_off_switch_ignores_every_db_route_and_alias(): void
    {
        // The DB tier (folded into the registry config) carries an override and a custom alias…
        Zend_Registry::set('Zend_Config', $this->config(
            ['shop__store' => ['route' => 'shop']],
            ['promo' => ['pattern' => 'deals', 'target' => 'system/routes/index']]
        ));
        $this->assertNotEmpty(Tiger_Routing_Table::overrides());
        $this->assertNotEmpty(Tiger_Routing_Overrides::all());

        // …and the FILE tier throws the switch.
        Tiger_Model_Config::setIniBase(['tiger' => ['routing' => ['db' => '0']]]);
        $this->assertFalse(Tiger_Routing_Table::dbEnabled());
        $this->assertSame([], Tiger_Routing_Table::overrides());
        $this->assertSame([], Tiger_Routing_Overrides::all(), 'the DB alias is ignored too');
        $r = $this->router();
        $this->assertSame(0, Tiger_Routing_Table::apply($r));
        $this->assertSame('store', Tiger_Routing_Table::spec($r->getRoute('shop__store'))['pattern']);
    }

    #[Test]
    public function a_db_row_cannot_throw_or_clear_the_off_switch(): void
    {
        Zend_Registry::set('Zend_Config', new Zend_Config(['tiger' => ['routing' => ['db' => '0']]]));
        Tiger_Model_Config::setIniBase(['tiger' => ['site' => ['name' => 'x']]]);
        $this->assertTrue(Tiger_Routing_Table::dbEnabled(), 'only the file tier decides');
    }

    #[Test]
    public function a_path_resolves_to_a_route_then_an_alias_then_the_cms(): void
    {
        $r = $this->router();
        Tiger_Routing_Overrides::register('docs', ['pattern' => 'handbook', 'target' => 'system/routes/index']);
        $cfg = $this->config([]);

        $hit = Tiger_Routing_Table::test($r, '/blog/archive/2026', $cfg);
        $this->assertSame(['route', 'blog__archive', 'system', 'sites', 'index'],
            [$hit['handled_by'], $hit['name'], $hit['module'], $hit['controller'], $hit['action']]);
        $this->assertSame('2026', $hit['params']['year']);

        $alias = Tiger_Routing_Table::test($r, '/handbook/getting-started', $cfg);
        $this->assertSame(['alias', 'docs'], [$alias['handled_by'], $alias['name']]);
        $this->assertSame(['slug' => 'getting-started'], $alias['params']);

        $this->assertSame('cms', Tiger_Routing_Table::test($r, '/about-us', $cfg)['handled_by']);
    }

    #[Test]
    public function the_list_names_each_routes_source_and_what_was_overridden(): void
    {
        $r = $this->router();
        $r->addRoute('legacy_thing', new Zend_Controller_Router_Route_Static('legacy', ['module' => 'system', 'controller' => 'sites']));
        Tiger_Routing_Overrides::register('docs', ['pattern' => 'handbook', 'target' => 'system/routes/index']);
        $cfg = $this->config(
            ['blog__archive' => ['route' => 'news/:year']],
            ['docs' => ['priority' => '250'], 'deals' => ['pattern' => 'deals', 'target' => 'system/sites/index']]
        );
        Tiger_Routing_Table::apply($r, $cfg);
        $rows = [];
        foreach (Tiger_Routing_Table::rows($r, $cfg) as $row) { $rows[$row['kind'] . ':' . $row['name']] = $row; }

        $this->assertSame('kernel', $rows['route:tiger_api_root']['source']);
        $this->assertTrue($rows['route:tiger_api_root']['locked']);
        $this->assertSame(['module', 'shop'], [$rows['route:shop__store']['source'], $rows['route:shop__store']['module']]);
        $this->assertSame('code', $rows['route:legacy_thing']['source']);
        $this->assertTrue($rows['route:blog__archive']['overridden']);
        $this->assertSame('blog/archive/:year', $rows['route:blog__archive']['original']['pattern']);
        $this->assertFalse($rows['route:shop__store']['overridden']);
        $this->assertTrue($rows['route:system__admin_routes']['locked']);

        $this->assertSame(['module', true, 250], [$rows['alias:docs']['source'], $rows['alias:docs']['overridden'], $rows['alias:docs']['priority']]);
        $this->assertSame(['custom', false], [$rows['alias:deals']['source'], $rows['alias:deals']['overridden']]);
        $this->assertTrue($rows['fallback:cms_pages']['locked']);

        // Match order: the newest route is checked first.
        $this->assertGreaterThan($rows['route:shop__store']['order'], $rows['route:tiger_api_root']['order']);
    }
}
