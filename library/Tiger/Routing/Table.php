<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Routing_Table — every route the install answers to, and the admin's overrides of them (TIGER-569).
 *
 * Routes reach the router from several places: the kernel (`/api`, `/login`, `/logout`, ZF1's default
 * `:module/:controller/:action` route), core and app `configs/routes.ini`, each module's `configs/routes.ini`
 * (Tiger_Routing_ModuleRoutes, named `<slug>__<name>`), and a module Bootstrap's own `addRoute()` call. Pretty
 * aliases (Tiger_Routing_Overrides) sit beside them and only claim a URL no real controller handles. This class
 * reads them all off the LIVE router — so what it shows is what the install actually matches — and applies the
 * admin's overrides of named router routes from the config DB tier:
 *
 *   tiger.routing.route.<name>.route   = "store/:slug"          ; a new pattern
 *   tiger.routing.route.<name>.target  = "shop/index/view"      ; a new module/controller/action
 *   tiger.routing.route.<name>.enabled = 0                      ; take the route out of the router
 *
 * The override replaces the route under the SAME name, so it keeps its place in the match order and its
 * requirements. Applied once per router, at routeStartup (Tiger_Controller_Plugin_RouteOverride), after every
 * module has registered its routes and the config cascade is built.
 *
 * Guardrails, enforced here as well as at save time (a hand-edited config row gets the same checks):
 *   - LOCKED routes are never changed: the kernel's own (`default`, `tiger_*`) and any route whose path starts
 *     with a reserved head (/api, /auth, /admin, /login, /logout), so no override can lock the admin out;
 *   - a pattern must start with a literal segment — a `:var` or `*` first would swallow every URL, /api included;
 *   - `tiger.routing.db = 0` in local.ini ignores every DB route override AND every DB pretty alias — the
 *     recovery switch when an override has broken the site. Only the file tier can set it.
 *
 * @api
 */
class Tiger_Routing_Table
{
    /** Path heads no override may take or change — the surfaces an admin needs to get back in. */
    const LOCKED_HEADS = ['api', 'auth', 'admin', 'login', 'logout'];

    /** A router route name an override may address (module routes are `<slug>__<name>`). */
    const NAME_PATTERN = '/^[A-Za-z0-9_-]{1,96}$/';

    /** One literal path segment. */
    const SEGMENT_PATTERN = '/^[A-Za-z0-9._~@-]+$/';

    /** One `module/controller/action` part. */
    const MCA_PATTERN = '/^[a-z][a-z0-9-]{0,63}$/';

    /** @var array<string,array> name => the shipped route's spec, for every route an override changed or removed */
    protected static $_originals = [];

    /** @var int|null the router apply() last ran against (once per router) */
    protected static $_appliedTo = null;

    /**
     * May the DB tier change routing? False only when the FILE tier sets `tiger.routing.db = 0` (local.ini) —
     * a DB row can never switch the recovery switch back on.
     *
     * @return bool
     */
    public static function dbEnabled()
    {
        $v = class_exists('Tiger_Model_Config') ? Tiger_Model_Config::iniValue('tiger.routing.db') : null;
        if ($v === null || is_array($v) || trim((string) $v) === '') {
            return true;
        }
        return (bool) (int) $v;
    }

    /**
     * The admin's router-route overrides (`tiger.routing.route.*`) as name => partial spec. With the off
     * switch thrown, only the file tier's entries count.
     *
     * @param  Zend_Config|null $config the config to read (defaults to the registry)
     * @return array<string,array>
     */
    public static function overrides($config = null)
    {
        if ($config === null) {
            if (!self::dbEnabled()) {
                $ini = Tiger_Model_Config::iniValue('tiger.routing.route');
                return is_array($ini) ? $ini : [];
            }
            if (!Zend_Registry::isRegistered('Zend_Config')) {
                return [];
            }
            $config = Zend_Registry::get('Zend_Config');
        }
        if (!$config instanceof Zend_Config) {
            return [];
        }
        foreach (['tiger', 'routing', 'route'] as $seg) {
            $config = $config->get($seg);
            if (!$config instanceof Zend_Config) {
                return [];
            }
        }
        $out = [];
        foreach ($config->toArray() as $name => $spec) {
            if (is_array($spec) && preg_match(self::NAME_PATTERN, (string) $name)) {
                $out[(string) $name] = $spec;
            }
        }
        return $out;
    }

    /**
     * Apply the overrides to a router: replace each overridden route under its own name, or remove a disabled
     * one. Runs once per router; a locked route, an unknown name, or an override that fails the pattern/target
     * checks is skipped and the shipped route stands.
     *
     * @param  Zend_Controller_Router_Interface $router the front controller's router
     * @param  Zend_Config|null                 $config the config to read (defaults to the registry)
     * @return int how many routes were changed or removed
     */
    public static function apply($router, $config = null)
    {
        if (!$router instanceof Zend_Controller_Router_Rewrite) {
            return 0;
        }
        $id = spl_object_id($router);
        if (self::$_appliedTo === $id) {
            return 0;
        }
        self::$_appliedTo = $id;

        $n = 0;
        foreach (self::overrides($config) as $name => $o) {
            if (!$router->hasRoute($name)) {
                continue;
            }
            $spec = self::spec($router->getRoute($name));
            if (self::isLocked($name, $spec['pattern'])) {
                continue;
            }
            $built = self::_build($spec, $o);
            if ($built === false) {
                continue;
            }
            self::$_originals[$name] = $spec;
            if ($built === null) {
                $router->removeRoute($name);
            } else {
                $router->addRoute($name, $built);
            }
            $n++;
        }
        return $n;
    }

    /**
     * The shipped spec of a route an override changed or removed this request, or null.
     *
     * @param  string $name the route name
     * @return array|null
     */
    public static function original($name)
    {
        return self::$_originals[(string) $name] ?? null;
    }

    /**
     * Forget what apply() recorded (tests).
     *
     * @return void
     */
    public static function reset()
    {
        self::$_originals = [];
        self::$_appliedTo = null;
    }

    /**
     * Describe one router route: its type, pattern, defaults, requirements, `module/controller/action` target,
     * and whether its pattern and target can be overridden (plain and static routes; a regex, hostname, chain
     * or the default module route can only be switched off).
     *
     * @param  Zend_Controller_Router_Route_Interface $route the route
     * @return array{type:string,pattern:string,defaults:array,reqs:array,target:string,editable:bool}
     */
    public static function spec($route)
    {
        $pattern  = '';
        $reqs     = [];
        $editable = false;
        if ($route instanceof Zend_Controller_Router_Route_Static) {
            $pattern  = (string) self::_prop($route, '_route');
            $editable = true;
        } elseif ($route instanceof Zend_Controller_Router_Route) {
            $parts = (array) self::_prop($route, '_parts');
            $vars  = (array) self::_prop($route, '_variables');
            ksort($parts);
            $segs = [];
            foreach ($parts as $pos => $part) {
                $segs[] = isset($vars[$pos]) ? ':' . $vars[$pos] : (string) $part;
            }
            $pattern  = implode('/', $segs);
            $reqs     = (array) self::_prop($route, '_requirements');
            $editable = true;
        } elseif ($route instanceof Zend_Controller_Router_Route_Regex) {
            $pattern = (string) self::_prop($route, '_regex');
        } elseif ($route instanceof Zend_Controller_Router_Route_Module) {
            $pattern = ':module/:controller/:action/*';
        } elseif ($route instanceof Zend_Controller_Router_Route_Hostname) {
            $pattern = (string) self::_prop($route, '_route');
        }

        $defaults = [];
        try {
            $defaults = (array) $route->getDefaults();
        } catch (Throwable $e) {
            // a chain with an unusual member — no defaults to show
        }

        return [
            'type'     => self::_typeName($route),
            'pattern'  => trim($pattern, '/'),
            'defaults' => $defaults,
            'reqs'     => $reqs,
            'target'   => ($route instanceof Zend_Controller_Router_Route_Module) ? '' : self::_target($defaults),
            'editable' => $editable,
        ];
    }

    /**
     * Is this route off-limits to overrides? The kernel's own routes and anything under a reserved head.
     *
     * @param  string $name    the route name
     * @param  string $pattern its pattern
     * @return bool
     */
    public static function isLocked($name, $pattern)
    {
        $name = (string) $name;
        if ($name === 'default' || strpos($name, 'tiger_') === 0) {
            return true;
        }
        return self::_lockedHead($pattern);
    }

    /**
     * Check a route pattern an admin typed. Null when it may be used, else the translation key saying why not.
     *
     * @param  string $pattern the pattern (`store/:slug`, `promo/:code`, `about`)
     * @return string|null
     */
    public static function checkPattern($pattern)
    {
        $pattern = trim((string) $pattern, '/');
        if ($pattern === '' || strlen($pattern) > 191) {
            return 'system.routes.error.pattern';
        }
        $segs = explode('/', $pattern);
        $last = count($segs) - 1;
        foreach ($segs as $i => $seg) {
            if ($seg === '*') {
                if ($i === 0) { return 'system.routes.error.pattern_root'; }
                if ($i !== $last) { return 'system.routes.error.pattern'; }
                continue;
            }
            if ($seg !== '' && $seg[0] === ':') {
                if ($i === 0) { return 'system.routes.error.pattern_root'; }
                if (!preg_match('/^:[A-Za-z_][A-Za-z0-9_]{0,63}$/', $seg)) { return 'system.routes.error.pattern'; }
                continue;
            }
            if (!preg_match(self::SEGMENT_PATTERN, $seg)) {
                return 'system.routes.error.pattern';
            }
        }
        return self::_lockedHead($pattern) ? 'system.routes.error.reserved' : null;
    }

    /**
     * Check a `module/controller/action` target: the shape, then that a real controller and action exist.
     * Null when it may be used, else the translation key saying why not.
     *
     * @param  string $target the target
     * @return string|null
     */
    public static function checkTarget($target)
    {
        $parts = explode('/', trim((string) $target, '/'));
        if (count($parts) !== 3) {
            return 'system.routes.error.target';
        }
        foreach ($parts as $p) {
            if (!preg_match(self::MCA_PATTERN, $p)) {
                return 'system.routes.error.target';
            }
        }
        return self::dispatchable($parts[0], $parts[1], $parts[2]) ? null : 'system.routes.error.target_missing';
    }

    /**
     * Does a controller action exist for this module/controller/action?
     *
     * @param  string $module     the module
     * @param  string $controller the controller
     * @param  string $action     the action
     * @return bool
     */
    public static function dispatchable($module, $controller, $action)
    {
        try {
            $dispatcher = Zend_Controller_Front::getInstance()->getDispatcher();
            $req = new Zend_Controller_Request_Http();
            $req->setModuleName($module)->setControllerName($controller)->setActionName($action);
            if (!$dispatcher->isDispatchable($req)) {
                return false;
            }
            $class = $dispatcher->loadClass($dispatcher->getControllerClass($req));
            return method_exists($class, $dispatcher->formatActionName($action));
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * The literal start of a pattern — every segment before the first `:var` or `*`.
     *
     * @param  string $pattern the pattern
     * @return string
     */
    public static function literalPrefix($pattern)
    {
        $out = [];
        foreach (explode('/', trim((string) $pattern, '/')) as $seg) {
            if ($seg === '' || $seg[0] === ':' || $seg === '*') {
                break;
            }
            $out[] = $seg;
        }
        return implode('/', $out);
    }

    /**
     * Every route the install answers to, in one list: each router route (with its source and its place in the
     * match order), each route an override switched off, each pretty alias, and the CMS fallback that catches
     * whatever is left.
     *
     * @param  Zend_Controller_Router_Rewrite $router the live router
     * @param  Zend_Config|null               $config the config to read (defaults to the registry)
     * @return array<int,array>
     */
    public static function rows($router, $config = null)
    {
        $rows    = [];
        $over    = self::overrides($config);
        $sources = self::sources();
        $routes  = ($router instanceof Zend_Controller_Router_Rewrite) ? $router->getRoutes() : [];
        $names   = array_keys($routes);
        $count   = count($names);

        foreach ($names as $i => $name) {
            $name = (string) $name;
            $spec = self::spec($routes[$name]);
            $orig = self::$_originals[$name] ?? $spec;
            $rows[] = self::_row('route', $name, $spec, $orig, $sources, [
                'order'      => $count - $i,   // ZF1 matches newest-first
                'enabled'    => true,
                'overridden' => isset($over[$name]) && isset(self::$_originals[$name]),
            ]);
        }
        foreach (self::$_originals as $name => $orig) {
            if (!isset($routes[$name])) {   // an override took it out of the router
                $rows[] = self::_row('route', $name, $orig, $orig, $sources, [
                    'order' => null, 'enabled' => false, 'overridden' => true,
                ]);
            }
        }

        $declared   = Tiger_Routing_Overrides::declared();
        $configured = Tiger_Routing_Overrides::configured($config);
        foreach (array_unique(array_merge(array_keys($declared), array_keys($configured))) as $name) {
            $s = Tiger_Routing_Overrides::get($name, $config);
            if ($s === null) {
                continue;
            }
            $shipped = $declared[$name] ?? null;
            $rows[] = [
                'kind'       => 'alias',
                'name'       => (string) $name,
                'pattern'    => $s['pattern'],
                'target'     => $s['target'],
                'type'       => 'alias',
                'source'     => $shipped !== null ? 'module' : 'custom',
                'module'     => $shipped !== null ? (string) $s['mca'][0] : '',
                'order'      => null,
                'priority'   => (int) $s['priority'],
                'enabled'    => (bool) $s['enabled'],
                'overridden' => $shipped !== null && !empty($configured[$name]),
                'original'   => $shipped !== null ? ['pattern' => $shipped['pattern'], 'target' => $shipped['target']] : null,
                'locked'     => Tiger_Routing_Overrides::isReserved(self::literalPrefix($s['pattern'])),
                'editable'   => true,
            ];
        }

        // Every controller page the default `:module/:controller/:action` route reaches — no route names them,
        // but they are most of the site's URLs (TIGER-569: "show all the routes within the app").
        $seen = [];
        foreach (self::actions() as $a) {
            $seen['/' . $a['pattern']] = true;
            $rows[] = [
                'kind' => 'action', 'name' => $a['target'], 'pattern' => $a['pattern'], 'target' => $a['target'],
                'type' => 'action', 'source' => 'action', 'module' => $a['module'], 'order' => null, 'priority' => null,
                'enabled' => true, 'overridden' => false, 'original' => null,
                'locked' => self::_lockedHead($a['pattern']), 'editable' => false,
            ];
        }

        // Every public content page the site's modules publish (CMS pages, blog articles, theme pages, docs…),
        // read from the sitemap registry they already register with. A URL already listed above is skipped.
        foreach (self::contentPages() as $p) {
            if (isset($seen[$p['loc']])) { continue; }
            $seen[$p['loc']] = true;
            $rows[] = [
                'kind' => 'page', 'name' => $p['provider'] . ':' . ltrim($p['loc'], '/'), 'pattern' => ltrim($p['loc'], '/'),
                'target' => $p['provider'], 'type' => 'page', 'source' => 'content', 'module' => $p['provider'],
                'order' => null, 'priority' => null, 'enabled' => true, 'overridden' => false, 'original' => null,
                'locked' => false, 'editable' => false,
            ];
        }

        $rows[] = [
            'kind' => 'fallback', 'name' => 'cms_pages', 'pattern' => '*', 'target' => 'cms',
            'type' => 'fallback', 'source' => 'kernel', 'module' => 'cms', 'order' => null, 'priority' => null,
            'enabled' => true, 'overridden' => false, 'original' => null, 'locked' => true, 'editable' => false,
        ];
        return $rows;
    }

    /**
     * Every controller action the default route can reach: each active module's (and the default namespace's)
     * `*Controller.php` files, read as text for their public `…Action()` methods — no class is loaded. The path
     * is the shortest one that reaches it (`index` controller / action dropped), as the default route resolves.
     *
     * @return array<int,array{module:string,pattern:string,target:string}>
     */
    public static function actions()
    {
        $out = [];
        try {
            $dirs = (array) Zend_Controller_Front::getInstance()->getControllerDirectory();
        } catch (Throwable $e) {
            return [];
        }
        foreach ($dirs as $module => $dir) {
            $module = (string) $module;
            foreach (glob(rtrim((string) $dir, '/') . '/*Controller.php') ?: [] as $file) {
                $controller = self::_dash(substr(basename($file), 0, -strlen('Controller.php')));
                if ($controller === 'error') { continue; }   // the error handler, never a page
                $src = (string) @file_get_contents($file);
                if (!preg_match_all('/public\s+function\s+([a-zA-Z0-9]+)Action\s*\(/', $src, $m)) { continue; }
                foreach (array_unique($m[1]) as $method) {
                    $action = self::_dash($method);
                    $segs = $module === 'default' ? [] : [$module];
                    if ($controller !== 'index' || $action !== 'index') { $segs[] = $controller; }
                    if ($action !== 'index') { $segs[] = $action; }
                    $pattern = implode('/', $segs);
                    if ($pattern === '') { continue; }   // `/` is the home page, shown by the content list
                    $m2 = $module === 'default' ? 'default' : $module;
                    $out[] = ['module' => $m2, 'pattern' => $pattern, 'target' => $m2 . '/' . $controller . '/' . $action];
                }
            }
        }
        usort($out, function ($a, $b) { return strcmp($a['pattern'], $b['pattern']); });
        return $out;
    }

    /**
     * The site's public content pages, from every provider in the core sitemap registry, each tagged with the
     * provider that owns it. A provider that throws is skipped.
     *
     * @return array<int,array{loc:string,provider:string}>
     */
    public static function contentPages()
    {
        $ctx = [
            'locale' => defined('LANG') ? LANG : 'en',
            'orgId'  => class_exists('Tiger_Model_Org') && method_exists('Tiger_Model_Org', 'siteOrgId') ? (string) Tiger_Model_Org::siteOrgId() : '',
        ];
        $out = [];
        foreach (Tiger_Sitemap::providers() as $key => $provider) {
            try {
                $set = $provider($ctx);
            } catch (Throwable $e) {
                continue;
            }
            foreach ((array) $set as $entry) {
                $loc = isset($entry['loc']) ? '/' . ltrim((string) $entry['loc'], '/') : '';
                if ($loc !== '/' && $loc !== '') {
                    $out[] = ['loc' => $loc, 'provider' => (string) $key];
                }
            }
        }
        return $out;
    }

    /**
     * May this row be switched on/off from the screen, and by whom? `custom` (an admin's own added route),
     * `shipped` (a module or config route — superadmin), or `null` (a controller page, a content page, the CMS
     * fallback, or a locked route — no switch).
     *
     * @param  array $row a row from rows()
     * @return string|null
     */
    public static function switchTier(array $row)
    {
        if (!empty($row['locked']) || !in_array($row['kind'], ['route', 'alias'], true)) {
            return null;
        }
        return ($row['kind'] === 'alias' && $row['source'] === 'custom') ? 'custom' : 'shipped';
    }

    /** `FooBar` / `fooBar` → `foo-bar` (ZF1's URL form of a controller or action name). */
    protected static function _dash($name)
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '-$1', (string) $name));
    }

    /**
     * Where each router route came from: `kernel` (the platform's own), `core` / `app` (a `configs/routes.ini`),
     * `module` (a module's routes.ini — `<slug>__<name>`), or `code` (a Bootstrap `addRoute()`).
     *
     * @return array<string,array{source:string,module:string}>
     */
    public static function sources()
    {
        $out = [];
        $env = defined('APPLICATION_ENV') ? APPLICATION_ENV : 'production';
        $files = [];
        if (defined('TIGER_CORE_PATH')) { $files['core'] = TIGER_CORE_PATH . '/configs/routes.ini'; }
        if (defined('APPLICATION_PATH')) { $files['app'] = APPLICATION_PATH . '/configs/routes.ini'; }
        foreach ($files as $source => $file) {
            if (!is_file($file)) { continue; }
            try {
                $routes = (new Zend_Config_Ini($file, $env))->toArray()['resources']['router']['routes'] ?? [];
                foreach (array_keys((array) $routes) as $name) {
                    $out[(string) $name] = ['source' => $source, 'module' => ''];   // app is read last → app wins
                }
            } catch (Throwable $e) {
                // an unreadable file contributes nothing here; the router already said what it could
            }
        }
        return $out;
    }

    /**
     * Which route answers a path, and what it resolves to: a router route, a pretty alias (only when no real
     * controller claims the path), or the CMS fallback (a page, or a 404). Read-only: it routes a throwaway
     * request on a copy of the router.
     *
     * @param  Zend_Controller_Router_Rewrite $router the live router
     * @param  string                         $path   the path to resolve (`/store/widget`)
     * @param  Zend_Config|null               $config the config to read (defaults to the registry)
     * @return array{path:string,handled_by:string,name:?string,module:string,controller:string,action:string,params:array}
     */
    public static function test($router, $path, $config = null)
    {
        $path = '/' . trim((string) $path, '/');
        $req  = new Zend_Controller_Request_Http();
        $req->setPathInfo($path);
        $name = null;
        if ($router instanceof Zend_Controller_Router_Rewrite) {
            $copy = clone $router;
            try {
                $copy->route($req);
                $name = $copy->getCurrentRouteName();
            } catch (Throwable $e) {
                $name = null;   // nothing matched
            }
        }
        $mca = [(string) $req->getModuleName(), (string) $req->getControllerName(), (string) $req->getActionName()];
        $params = [];
        foreach ($req->getUserParams() as $k => $v) {
            if (!in_array($k, ['module', 'controller', 'action'], true) && is_scalar($v)) {
                $params[(string) $k] = (string) $v;
            }
        }
        $out = ['path' => $path, 'handled_by' => 'route', 'name' => $name, 'module' => $mca[0],
                'controller' => $mca[1], 'action' => $mca[2], 'params' => $params];

        if ($name !== null && $mca[0] !== '' && self::dispatchable($mca[0], $mca[1] ?: 'index', $mca[2] ?: 'index')) {
            return $out;
        }

        $rel = trim($path, '/');
        foreach (Tiger_Routing_Overrides::all($config) as $o) {
            if ($rel === $o['prefix'] || strpos($rel, $o['prefix'] . '/') === 0) {
                $slug = ($rel === $o['prefix']) ? '' : substr($rel, strlen($o['prefix']) + 1);
                return ['path' => $path, 'handled_by' => 'alias', 'name' => $o['name'], 'module' => $o['mca'][0],
                        'controller' => $o['mca'][1], 'action' => $o['mca'][2],
                        'params' => $slug !== '' ? ['slug' => $slug] : []];
            }
        }
        return ['path' => $path, 'handled_by' => 'cms', 'name' => null, 'module' => 'cms', 'controller' => '',
                'action' => '', 'params' => []];
    }

    /**
     * Which existing routes a new or changed pattern would compete with: router routes with the same pattern or
     * the same literal start, and aliases with the same prefix. Shown before a save so the admin sees what moves.
     *
     * @param  Zend_Controller_Router_Rewrite $router  the live router
     * @param  string                         $pattern the pattern being saved
     * @param  string                         $except  the name being edited (not a conflict with itself)
     * @param  Zend_Config|null               $config  the config to read (defaults to the registry)
     * @return array<int,string> route names
     */
    public static function conflicts($router, $pattern, $except = '', $config = null)
    {
        $pattern = trim((string) $pattern, '/');
        $prefix  = self::literalPrefix($pattern);
        $out = [];
        $routes = ($router instanceof Zend_Controller_Router_Rewrite) ? $router->getRoutes() : [];
        foreach ($routes as $name => $route) {
            if ((string) $name === $except) { continue; }
            $p = self::spec($route)['pattern'];
            if ($p === $pattern || ($prefix !== '' && self::literalPrefix($p) === $prefix)) {
                $out[] = (string) $name;
            }
        }
        foreach (Tiger_Routing_Overrides::all($config) as $o) {
            if ($o['name'] !== $except && $prefix !== '' && $o['prefix'] === $prefix) {
                $out[] = $o['name'];
            }
        }
        return array_values(array_unique($out));
    }

    /** One router-route row. */
    protected static function _row($kind, $name, array $spec, array $orig, array $sources, array $extra)
    {
        if ($name === 'default' || strpos($name, 'tiger_') === 0) {
            $source = 'kernel'; $module = '';
        } elseif (strpos($name, '__') !== false) {
            $source = 'module'; $module = (string) strstr($name, '__', true);
        } elseif (isset($sources[$name])) {
            $source = $sources[$name]['source']; $module = '';
        } else {
            $source = 'code'; $module = '';
        }
        return array_merge([
            'kind'     => $kind,
            'name'     => $name,
            'pattern'  => $spec['pattern'],
            'target'   => $spec['target'],
            'type'     => $spec['type'],
            'source'   => $source,
            'module'   => $module,
            'priority' => null,
            'original' => ['pattern' => $orig['pattern'], 'target' => $orig['target']],
            'locked'   => self::isLocked($name, $orig['pattern']),
            'editable' => $spec['editable'],
        ], $extra);
    }

    /**
     * Build the replacement route for an override: null to remove it, false when the override can't apply (no
     * change, a route type whose pattern can't be rewritten, or a pattern/target that fails the checks).
     */
    protected static function _build(array $spec, array $o)
    {
        if (array_key_exists('enabled', $o) && !(int) $o['enabled']) {
            return null;
        }
        $pattern = isset($o['route']) && trim((string) $o['route']) !== '' ? trim((string) $o['route'], '/') : $spec['pattern'];
        $target  = isset($o['target']) && trim((string) $o['target']) !== '' ? trim((string) $o['target'], '/') : $spec['target'];
        if (!$spec['editable'] || ($pattern === $spec['pattern'] && $target === $spec['target'])) {
            return false;
        }
        if ($pattern !== $spec['pattern'] && self::checkPattern($pattern) !== null) {
            return false;
        }
        $parts = explode('/', $target);
        if (count($parts) !== 3) {
            return false;
        }
        foreach ($parts as $p) {
            if (!preg_match(self::MCA_PATTERN, $p)) { return false; }
        }
        $defaults = array_merge($spec['defaults'], ['module' => $parts[0], 'controller' => $parts[1], 'action' => $parts[2]]);
        if (strpos($pattern, ':') !== false || strpos($pattern, '*') !== false) {
            return new Zend_Controller_Router_Route($pattern, $defaults, $spec['reqs']);
        }
        return new Zend_Controller_Router_Route_Static($pattern, $defaults);
    }

    /**
     * Does the pattern start with a locked head? (A NEW pattern that starts with a variable is refused by
     * checkPattern; an EXISTING catch-all route stays overridable, so a superadmin can switch one off.)
     */
    protected static function _lockedHead($pattern)
    {
        $head = strtolower((string) strtok(trim((string) $pattern, '/'), '/'));
        return in_array($head, self::LOCKED_HEADS, true);
    }

    /** `module/controller/action` from a route's defaults. */
    protected static function _target(array $defaults)
    {
        return ($defaults['module'] ?? 'default') . '/' . ($defaults['controller'] ?? 'index') . '/'
             . ($defaults['action'] ?? 'index');
    }

    /** A short type label for the list. */
    protected static function _typeName($route)
    {
        $map = [
            'Zend_Controller_Router_Route_Static'   => 'static',
            'Zend_Controller_Router_Route_Regex'    => 'regex',
            'Zend_Controller_Router_Route_Module'   => 'module',
            'Zend_Controller_Router_Route_Hostname' => 'hostname',
            'Zend_Controller_Router_Route_Chain'    => 'chain',
            'Zend_Controller_Router_Route'          => 'route',
        ];
        foreach ($map as $class => $label) {
            if ($route instanceof $class) { return $label; }
        }
        return get_class($route);
    }

    /** Read a protected property off a ZF1 route (they expose no getter for the pattern). */
    protected static function _prop($obj, $name)
    {
        try {
            $p = new ReflectionProperty($obj, $name);
            return $p->getValue($obj);
        } catch (Throwable $e) {
            return null;
        }
    }
}
