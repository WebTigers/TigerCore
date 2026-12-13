<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\System;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use System_Form_Route;
use System_Service_Routes;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger\Tests\Support\StatelessApi;
use Tiger_Model_Config;
use Tiger_Routing_Overrides;
use Tiger_Routing_Table;
use Zend_Config;
use Zend_Controller_Front;
use Zend_Controller_Router_Route;
use Zend_Controller_Router_Route_Static;
use Zend_Registry;

/**
 * System_Service_Routes (TIGER-569) — the route manager's /api surface against the real config table and the
 * shipped ACL.
 *
 * Who may do what is the point of this test: admin+ sees every route, tests a path, adds a custom route and
 * removes one; only superadmin+ overrides or reverts a shipped route. Then the write rules: a reserved path or a
 * target that isn't a real page is refused, a locked route can't be overridden, a field set back to what shipped
 * is cleared rather than pinned, a preview writes nothing, and with the local.ini off switch nothing is written.
 */
#[CoversClass(System_Service_Routes::class)]
final class RoutesServiceTest extends IntegrationTestCase
{
    use StatelessApi;

    /** @var Zend_Config|null the registry config this test replaced */
    private $priorConfig = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatelessApi();
        Tiger_Routing_Overrides::clear();
        Tiger_Routing_Table::reset();
        Tiger_Model_Config::setIniBase(null);
        $this->priorConfig = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;

        $front = Zend_Controller_Front::getInstance();
        $front->resetInstance();
        $front->addControllerDirectory(TIGER_CORE_PATH . '/core/controllers', 'default');
        $front->addModuleDirectory(TIGER_CORE_PATH . '/modules');
        $r = $front->getRouter();
        $r->addRoute('tiger_api_root', new Zend_Controller_Router_Route('api', ['module' => 'default', 'controller' => 'api', 'action' => 'index']));
        $r->addRoute('shop__store', new Zend_Controller_Router_Route_Static('store', ['module' => 'system', 'controller' => 'sites', 'action' => 'index']));
        $r->addRoute('system__admin_routes', new Zend_Controller_Router_Route_Static('admin/routes', ['module' => 'system', 'controller' => 'routes', 'action' => 'index']));
        Tiger_Routing_Overrides::register('docs', ['pattern' => 'handbook', 'target' => 'system/routes/index', 'priority' => 100]);
        $this->useConfig(['deals' => ['pattern' => 'deals', 'target' => 'system/sites/index', 'priority' => '100', 'enabled' => '1']]);
    }

    protected function tearDown(): void
    {
        $this->restoreStatelessApi();
        Tiger_Routing_Overrides::clear();
        Tiger_Routing_Table::reset();
        Tiger_Model_Config::setIniBase(null);
        if ($this->priorConfig !== null) { Zend_Registry::set('Zend_Config', $this->priorConfig); }
        \Tiger_Log::reset();
        Zend_Controller_Front::getInstance()->resetInstance();
        parent::tearDown();
    }

    /** The config the request sees: the DB tier's custom aliases, as the bootstrap folds them. */
    private function useConfig(array $aliases): void
    {
        // The service logs every change; a null writer keeps the strict runner quiet.
        Zend_Registry::set('Zend_Config', new Zend_Config(['tiger' => [
            'routing' => ['override' => $aliases],
            'log'     => ['writer' => 'null'],
        ]]));
        \Tiger_Log::reset();
    }

    private function call(string $method, array $params = []): object
    {
        return (new System_Service_Routes(['action' => $method] + $params))->getResponse();
    }

    private function cfg(string $key): ?string
    {
        return (new Tiger_Model_Config())->get(Tiger_Model_Config::SCOPE_GLOBAL, '', $key);
    }

    private function ok(object $res, string $label = ''): void
    {
        $this->assertSame(1, (int) $res->result, $label . ' ' . json_encode($res->messages));
    }

    private function refused(object $res, string $key, string $label = ''): void
    {
        $this->assertSame(0, (int) $res->result, $label);
        $this->assertStringContainsString($key, json_encode($res->messages), $label);
    }

    /** @return array<string,array> rows keyed kind:name */
    private function rows(): array
    {
        $res = $this->call('datatable', ['draw' => 1, 'start' => 0, 'length' => 500]);
        $this->ok($res, 'datatable');
        $out = [];
        foreach ((array) $res->data['data'] as $r) { $out[$r['kind'] . ':' . $r['name']] = $r; }
        return $out;
    }

    #[Test]
    public function an_admin_sees_every_route_but_only_superadmin_gets_override_controls(): void
    {
        $this->loginAs('admin');
        $rows = $this->rows();
        foreach (['route:tiger_api_root', 'route:shop__store', 'alias:docs', 'alias:deals', 'fallback:cms_pages'] as $k) {
            $this->assertArrayHasKey($k, $rows);
        }
        $this->assertFalse($rows['route:shop__store']['can_override']);
        $this->assertFalse($rows['alias:docs']['can_override']);
        $this->assertTrue($rows['alias:deals']['can_remove'], 'an admin can remove a route added here');
        $this->assertFalse($rows['alias:docs']['can_remove'], 'never a shipped one');

        $this->loginAs('superadmin');
        $rows = $this->rows();
        $this->assertTrue($rows['route:shop__store']['can_override']);
        $this->assertTrue($rows['alias:docs']['can_override']);
        $this->assertFalse($rows['route:tiger_api_root']['can_override'], 'locked for everyone');
        $this->assertFalse($rows['route:system__admin_routes']['can_override']);
    }

    #[Test]
    public function a_search_leads_with_the_paths_that_start_with_it(): void
    {
        $this->loginAs('admin');
        foreach (['admin', '/admin'] as $q) {
            $res = $this->call('datatable', ['draw' => 1, 'start' => 0, 'length' => 500, 'search' => ['value' => $q]]);
            $this->ok($res);
            $paths = array_column((array) $res->data['data'], 'pattern');
            $this->assertNotEmpty($paths, "'$q' finds something");
            $lead = array_slice($paths, 0, 3);
            $this->assertContains('admin/routes', $lead, "'$q' leads with /admin/routes");
            $firstElsewhere = null;
            foreach ($paths as $i => $p) { if (strpos('/' . $p, '/admin') !== 0) { $firstElsewhere = $i; break; } }
            foreach ($paths as $i => $p) {
                if (strpos('/' . $p, '/admin') === 0) {
                    $this->assertLessThan($firstElsewhere ?? PHP_INT_MAX, $i, "/$p ranks above routes that only mention admin");
                }
            }
        }
    }

    #[Test]
    public function a_user_below_admin_gets_nothing(): void
    {
        $this->loginAs('manager');
        $this->refused($this->call('datatable'), 'not_allowed');
        $this->refused($this->call('test', ['path' => '/store']), 'not_allowed');
        $this->refused($this->call('add', ['name' => 'x', 'pattern' => 'x', 'target' => 'system/sites/index']), 'not_allowed');
    }

    #[Test]
    public function an_admin_adds_a_custom_route_and_previewing_writes_nothing(): void
    {
        $this->loginAs('admin');
        $fields = ['name' => 'store_front', 'pattern' => 'shop-front', 'target' => 'system/sites/index', 'priority' => '150'];

        $pre = $this->call('add', $fields + ['preview' => '1']);
        $this->ok($pre, 'preview');
        $this->assertSame([], $pre->data['conflicts']);
        $this->assertNull($this->cfg('tiger.routing.override.store_front.pattern'), 'a preview saves nothing');

        $this->ok($this->call('add', $fields), 'add');
        $this->assertSame('shop-front', $this->cfg('tiger.routing.override.store_front.pattern'));
        $this->assertSame('system/sites/index', $this->cfg('tiger.routing.override.store_front.target'));
        $this->assertSame('150', $this->cfg('tiger.routing.override.store_front.priority'));
        $this->assertSame('1', $this->cfg('tiger.routing.override.store_front.enabled'));
    }

    #[Test]
    public function a_preview_lists_the_routes_a_new_path_competes_with(): void
    {
        $this->loginAs('admin');
        $pre = $this->call('add', ['name' => 'store2', 'pattern' => 'store', 'target' => 'system/sites/index', 'preview' => '1']);
        $this->ok($pre);
        $this->assertSame(['shop__store'], $pre->data['conflicts']);
    }

    #[Test]
    public function an_added_route_may_not_take_a_reserved_path_a_used_name_or_a_missing_page(): void
    {
        $this->loginAs('admin');
        $this->refused($this->call('add', ['name' => 'a1', 'pattern' => 'admin/x', 'target' => 'system/sites/index']), 'error.reserved');
        $this->refused($this->call('add', ['name' => 'a2', 'pattern' => 'logout', 'target' => 'system/sites/index']), 'error.reserved');
        $this->refused($this->call('add', ['name' => 'a3', 'pattern' => ':any', 'target' => 'system/sites/index']), 'error.pattern_root');
        $this->refused($this->call('add', ['name' => 'a4', 'pattern' => 'x', 'target' => 'system/nope/index']), 'error.target_missing');
        $this->refused($this->call('add', ['name' => 'docs', 'pattern' => 'x', 'target' => 'system/sites/index']), 'error.name_taken');
        $this->refused($this->call('add', ['name' => 'shop__store', 'pattern' => 'x', 'target' => 'system/sites/index']), 'name', 'a router route name');
        $this->assertNull($this->cfg('tiger.routing.override.a1.pattern'));
    }

    #[Test]
    public function only_a_superadmin_overrides_or_reverts(): void
    {
        $this->loginAs('admin');
        $this->refused($this->call('override', ['kind' => 'route', 'name' => 'shop__store', 'pattern' => 'shop', 'enabled' => '1']), 'not_allowed');
        $this->refused($this->call('revert', ['kind' => 'route', 'name' => 'shop__store']), 'not_allowed');
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.route'));
    }

    #[Test]
    public function an_override_stores_only_what_differs_from_what_shipped(): void
    {
        $this->loginAs('superadmin');
        $this->ok($this->call('override', ['kind' => 'route', 'name' => 'shop__store', 'pattern' => 'shop',
                                           'target' => 'system/sites/index', 'enabled' => '1']));
        $this->assertSame('shop', $this->cfg('tiger.routing.route.shop__store.route'));
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.target'), 'the shipped target is not pinned');
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.enabled'));

        // Setting the pattern back to what shipped clears it.
        $this->ok($this->call('override', ['kind' => 'route', 'name' => 'shop__store', 'pattern' => 'store', 'enabled' => '0']));
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.route'));
        $this->assertSame('0', $this->cfg('tiger.routing.route.shop__store.enabled'));

        $this->ok($this->call('revert', ['kind' => 'route', 'name' => 'shop__store']));
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.enabled'));
    }

    #[Test]
    public function a_shipped_alias_is_overridden_and_reverted_by_name(): void
    {
        $this->loginAs('superadmin');
        $this->ok($this->call('override', ['kind' => 'alias', 'name' => 'docs', 'pattern' => 'help', 'priority' => '250', 'enabled' => '1']));
        $this->assertSame('help', $this->cfg('tiger.routing.override.docs.pattern'));
        $this->assertSame('250', $this->cfg('tiger.routing.override.docs.priority'));
        $this->assertNull($this->cfg('tiger.routing.override.docs.target'));

        $this->ok($this->call('revert', ['kind' => 'alias', 'name' => 'docs']));
        $this->assertNull($this->cfg('tiger.routing.override.docs.pattern'));
        $this->assertNull($this->cfg('tiger.routing.override.docs.priority'));
    }

    #[Test]
    public function a_locked_route_cannot_be_overridden_by_anyone(): void
    {
        $this->loginAs('developer');
        $this->refused($this->call('override', ['kind' => 'route', 'name' => 'tiger_api_root', 'enabled' => '0']), 'error.locked');
        $this->refused($this->call('override', ['kind' => 'route', 'name' => 'system__admin_routes', 'pattern' => 'manage', 'enabled' => '1']), 'error.locked');
        $this->refused($this->call('override', ['kind' => 'route', 'name' => 'shop__store', 'pattern' => 'api/store', 'enabled' => '1']), 'error.reserved');
        $this->assertNull($this->cfg('tiger.routing.route.tiger_api_root.enabled'));
    }

    #[Test]
    public function only_a_custom_route_can_be_removed(): void
    {
        $this->loginAs('admin');
        $this->refused($this->call('remove', ['kind' => 'alias', 'name' => 'docs']), 'error.not_custom');
        $this->refused($this->call('remove', ['kind' => 'route', 'name' => 'shop__store']), 'error.not_custom');

        $model = new Tiger_Model_Config();
        $model->set(Tiger_Model_Config::SCOPE_GLOBAL, '', 'tiger.routing.override.deals.pattern', 'deals');
        $this->ok($this->call('remove', ['kind' => 'alias', 'name' => 'deals']));
        $this->assertNull($this->cfg('tiger.routing.override.deals.pattern'));
    }

    #[Test]
    public function an_admin_switches_an_added_route_but_not_a_shipped_one(): void
    {
        $this->loginAs('admin');
        $rows = $this->rows();
        $this->assertTrue($rows['alias:deals']['can_toggle']);
        $this->assertFalse($rows['route:shop__store']['can_toggle'], 'a shipped route is a superadmin override');
        $this->assertFalse($rows['alias:docs']['can_toggle']);

        $this->ok($this->call('toggle', ['kind' => 'alias', 'name' => 'deals', 'enabled' => '0']));
        $this->assertSame('0', $this->cfg('tiger.routing.override.deals.enabled'));
        $this->refused($this->call('toggle', ['kind' => 'route', 'name' => 'shop__store', 'enabled' => '0']), 'not_allowed');
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.enabled'));
    }

    #[Test]
    public function a_superadmin_switches_a_shipped_route_off_and_back_on_without_pinning_it(): void
    {
        $this->loginAs('superadmin');
        $this->assertTrue($this->rows()['route:shop__store']['can_toggle']);

        $this->ok($this->call('toggle', ['kind' => 'route', 'name' => 'shop__store', 'enabled' => '0']));
        $this->assertSame('0', $this->cfg('tiger.routing.route.shop__store.enabled'));
        $this->ok($this->call('toggle', ['kind' => 'route', 'name' => 'shop__store', 'enabled' => '1']));
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.enabled'), 'back on = the override is gone');

        $this->ok($this->call('toggle', ['kind' => 'alias', 'name' => 'docs', 'enabled' => '0']));
        $this->assertSame('0', $this->cfg('tiger.routing.override.docs.enabled'));
        $this->ok($this->call('toggle', ['kind' => 'alias', 'name' => 'docs', 'enabled' => '1']));
        $this->assertNull($this->cfg('tiger.routing.override.docs.enabled'));
    }

    #[Test]
    public function a_locked_route_has_no_switch(): void
    {
        $this->loginAs('developer');
        $this->assertFalse($this->rows()['route:tiger_api_root']['can_toggle']);
        $this->refused($this->call('toggle', ['kind' => 'route', 'name' => 'tiger_api_root', 'enabled' => '0']), 'not_toggleable');
        $this->refused($this->call('toggle', ['kind' => 'route', 'name' => 'system__admin_routes', 'enabled' => '0']), 'not_toggleable');
        $this->assertNull($this->cfg('tiger.routing.route.tiger_api_root.enabled'));
    }

    #[Test]
    public function with_the_off_switch_nothing_is_written(): void
    {
        Tiger_Model_Config::setIniBase(['tiger' => ['routing' => ['db' => '0']]]);
        $this->loginAs('superadmin');
        $this->refused($this->call('add', ['name' => 'x1', 'pattern' => 'x1', 'target' => 'system/sites/index']), 'error.db_off');
        $this->refused($this->call('override', ['kind' => 'route', 'name' => 'shop__store', 'pattern' => 'shop', 'enabled' => '1']), 'error.db_off');
        $this->assertNull($this->cfg('tiger.routing.override.x1.pattern'));
        $this->assertNull($this->cfg('tiger.routing.route.shop__store.route'));
    }

    #[Test]
    public function the_tester_resolves_a_path_read_only(): void
    {
        $this->loginAs('admin');
        $res = $this->call('test', ['path' => 'https://example.com/handbook/intro?x=1']);
        $this->ok($res);
        $this->assertSame(['alias', 'docs', 'intro'], [$res->data['handled_by'], $res->data['name'], $res->data['params']['slug']]);
        $this->refused($this->call('test', ['path' => '']), 'error.path');
    }

    #[Test]
    public function a_browser_write_needs_the_screens_token(): void
    {
        $this->loginAs('admin');
        $this->withCookieSession(function () {
            $fields = ['name' => 'tok_route', 'pattern' => 'tok', 'target' => 'system/sites/index'];
            $this->refused($this->call('add', $fields), 'core.api.error.csrf');
            $this->assertNull($this->cfg('tiger.routing.override.tok_route.pattern'));
            $this->ok($this->call('add', $fields + ['_csrf' => $this->csrfTokenFor(new System_Form_Route())]));
        });
    }
}
