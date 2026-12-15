<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_OpenApi_Generator — an OpenAPI 3 document from the `/api` service surface.
 *
 * The TIGER gateway already knows the whole API — every `module`/`service`/`method`, each service's
 * public methods, and (via the ACL) who may call them. So discovery is "reflect what the gateway
 * knows and emit OpenAPI" — the same "describe from the code" move as the docs reference generator,
 * pointed at services + Forms.
 *
 * Each service method becomes one operation at `POST /api/{module}/{service}/{method}` (the endpoint
 * is verb-agnostic — see WEBSERVICES.md §9). The request body comes from the method's **Form** (its
 * declared `elements()`), the response is the shared TIGER envelope, and operations are tagged by
 * module.
 *
 * Phase 1: operations + envelope + form→schema + tags. Serving (a `describe` route + Swagger UI),
 * role-filtering (discovery respects the ACL), and richer `data` typing are later phases — §9.
 *
 * @api
 */
class Tiger_OpenApi_Generator
{
    const OPENAPI = '3.0.3';

    /** @var array OpenAPI `info` block. */
    protected $_info;

    /**
     * @param array $info OpenAPI `info` overrides (title, version, description)
     */
    public function __construct(array $info = [])
    {
        $this->_info = $info + [
            'title'       => 'Tiger API',
            'version'     => '1.0.0',
            'description' => 'The TIGER message API — one endpoint (`/api`), verb-agnostic. Every '
                           . 'operation is also callable as `POST /api` with `{module, service, method, …}`.',
        ];
    }

    /**
     * Discover `*_Service_*` class names under a set of module `services/` dirs (no autoload needed —
     * a light source scan; `generate()` then reflects the ones that are loadable).
     *
     * @param  array $serviceDirs absolute paths to `services/` directories
     * @return array              the discovered service class names
     */
    public function discover(array $serviceDirs)
    {
        $classes = [];
        foreach ($serviceDirs as $dir) {
            foreach ((glob(rtrim($dir, '/') . '/*.php') ?: []) as $file) {
                $src = (string) @file_get_contents($file);
                if (preg_match('/\bclass\s+([A-Za-z0-9_]+_Service_[A-Za-z0-9_]+)\b/', $src, $m)) {
                    $classes[] = $m[1];
                }
            }
        }
        return array_values(array_unique($classes));
    }

    /**
     * The `services/` dir of every discovered module (app + first-party core) — a convenience so a
     * caller can do `generate(discover(moduleServiceDirs()))` without re-deriving module paths.
     *
     * @return array absolute paths to each module's `services/` directory
     */
    public function moduleServiceDirs()
    {
        $dirs = [];
        foreach (Tiger_Module_Discovery::all() as $slug => $m) {
            $base = ($m['area'] === 'app' && defined('APPLICATION_PATH')) ? APPLICATION_PATH
                  : (defined('TIGER_CORE_PATH') ? TIGER_CORE_PATH : null);
            if ($base !== null) {
                $dirs[] = $base . '/modules/' . $slug . '/services';
            }
        }
        return $dirs;
    }

    /**
     * Build the OpenAPI 3 document (as an array) for a set of service classes.
     *
     * @param  array $serviceClasses fully-qualified `Module_Service_X` class names
     * @return array                 the OpenAPI 3 document
     */
    public function generate(array $serviceClasses)
    {
        $paths = [];
        $tags  = [];
        foreach ($serviceClasses as $class) {
            if (!$this->_isService($class)) {
                continue;
            }
            [$module, $service] = $this->_moduleService($class);
            $tags[$module] = true;
            foreach ($this->_operations($class) as $method) {
                $path = '/api/' . $module . '/' . $service . '/' . $method->getName();
                $paths[$path]['post'] = $this->_operation($module, $service, $method);
            }
        }
        ksort($paths);

        return [
            'openapi'    => self::OPENAPI,
            'info'       => $this->_info,
            'servers'    => [['url' => '/']],
            'tags'       => array_map(static fn($t) => ['name' => $t], array_keys($tags)),
            'paths'      => $paths,
            'components' => ['schemas' => ['TigerResponse' => $this->_envelopeSchema()]],
        ];
    }

    /**
     * Clip a generated document to what ONE role may call — discovery equals authorization (WEBSERVICES.md §9).
     *
     * Each operation is kept only when the ACL allows `$role` on the service class + method, the same check
     * the `/api` dispatcher makes, so the document can never list a call the caller would be refused. Every
     * kept operation is stamped with two extensions an agent can rely on:
     *
     *   - `x-tiger-message` — the `{module, service, method}` to send in the `POST /api` body;
     *   - `x-tiger-read-only` — true when the method is a read by the dispatcher's own rule
     *     (`Tiger_Ajax_ServiceFactory::isMutation`, fail-closed: an unknown verb is a write).
     *
     * Tags with no remaining operation are dropped.
     *
     * @param  array        $doc  a document from generate()
     * @param  string       $role the caller's role (`guest` for an anonymous caller)
     * @param  Zend_Acl|null $acl the ACL (default: the registered one); none → nothing is allowed
     * @return array              the clipped document
     */
    public function forRole(array $doc, $role, $acl = null)
    {
        if ($acl === null && Zend_Registry::isRegistered('Zend_Acl')) {
            $acl = Zend_Registry::get('Zend_Acl');
        }
        $paths = [];
        $tags  = [];
        foreach ((array) ($doc['paths'] ?? []) as $path => $ops) {
            $parts = explode('/', trim((string) $path, '/'));
            if (count($parts) !== 4 || $parts[0] !== 'api' || !isset($ops['post'])) {
                continue;
            }
            [, $module, $service, $method] = $parts;
            $class = Tiger_Service_Locator::className($module, $service);
            if (!$acl || !$acl->has($class) || !$acl->isAllowed((string) $role, $class, $method)) {
                continue;
            }
            $op = $ops['post'];
            $op['x-tiger-message']   = ['module' => $module, 'service' => $service, 'method' => $method];
            $op['x-tiger-read-only'] = !Tiger_Ajax_ServiceFactory::isMutation($method);
            $paths[$path] = ['post' => $op];
            $tags[$module] = true;
        }
        $doc['paths'] = $paths;
        $doc['tags']  = array_values(array_filter((array) ($doc['tags'] ?? []),
            static fn($t) => isset($tags[$t['name'] ?? ''])));
        return $doc;
    }

    /**
     * Request (input) JSON Schemas keyed by `<module>/<service>/<method>` — the same Form-derived schemas
     * `generate()` puts in each operation's `requestBody`, extracted for reuse (e.g. MCP `tools/list`
     * `inputSchema`). A method with an `@apiRequest <FormClass>` gets a typed object schema; a form-less
     * method gets a generic permissive object. See TIGERMCP.md §4.
     *
     * @param  array $serviceClasses the discovered @api service class names
     * @return array<string,array> op key => JSON Schema
     */
    public function schemasByOp(array $serviceClasses)
    {
        $out = [];
        foreach ($serviceClasses as $class) {
            if (!$this->_isService($class)) {
                continue;
            }
            [$module, $service] = $this->_moduleService($class);
            foreach ($this->_operations($class) as $method) {
                $schema = $this->_requestSchema($this->_docblock($method));
                if ($schema !== null) {
                    $out[$module . '/' . $service . '/' . $method->getName()] = $schema;
                }
            }
        }
        return $out;
    }

    /**
     * The Form class a service method validates, as its `@apiRequest` names it — or '' when the method
     * names none (or `none` / `datatable`). Used to hand out that form's CSRF token (Tiger_Service_Csrf).
     *
     * @param  string $class  a service class name
     * @param  string $method the method name
     * @return string the form class, or ''
     */
    public function requestForm($class, $method)
    {
        $req = $this->requestDeclaration($class, $method);
        return ($req !== '' && $req !== 'none' && $req !== 'datatable' && class_exists($req)) ? $req : '';
    }

    /**
     * The form whose CSRF token a call needs: its `@apiCsrf <FormClass>` when it has one — for a call that
     * checks a form's token without taking that form's fields (e.g. a button that posts only `_csrf`), so its
     * `@apiRequest` stays `none` — else its `@apiRequest` form. '' when neither names a form.
     *
     * @param  string $class  a service class name
     * @param  string $method the method name
     * @return string the form class, or ''
     */
    public function csrfForm($class, $method)
    {
        try {
            if (!$this->_isService($class) || !method_exists($class, $method)) { return ''; }
            $csrf = (string) $this->_docblock(new ReflectionMethod($class, $method))['apiCsrf'];
        } catch (Throwable $e) {
            return '';
        }
        return ($csrf !== '' && class_exists($csrf)) ? $csrf : $this->requestForm($class, $method);
    }

    /**
     * What a service method's `@apiRequest` says, verbatim: a form class, `none`, `datatable`, or '' when the
     * method has no `@apiRequest` line (it may still validate a form — the docblock just doesn't say).
     *
     * @param  string $class  a service class name
     * @param  string $method the method name
     * @return string
     */
    public function requestDeclaration($class, $method)
    {
        try {
            if (!$this->_isService($class) || !method_exists($class, $method)) { return ''; }
            return (string) $this->_docblock(new ReflectionMethod($class, $method))['apiRequest'];
        } catch (Throwable $e) {
            return '';
        }
    }

    // ============================================================================= operations

    /** One OpenAPI operation from a reflected service method. */
    protected function _operation($module, $service, ReflectionMethod $method)
    {
        $doc = $this->_docblock($method);
        $op  = [
            'operationId' => $module . '.' . $service . '.' . $method->getName(),
            'tags'        => [$module],
            'summary'     => $doc['summary'] !== '' ? $doc['summary'] : ($service . ' · ' . $method->getName()),
            'description' => trim($doc['description'] . "\n\nAlso callable as `POST /api` with "
                           . "`{module: \"$module\", service: \"$service\", method: \"{$method->getName()}\", …}`."),
            'responses'   => [
                '200' => [
                    'description' => 'TIGER response envelope',
                    'content'     => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/TigerResponse']]],
                ],
            ],
        ];
        $schema = $this->_requestSchema($doc);
        if ($schema !== null) {
            // An upload is a multipart body; everything else is the urlencoded message.
            $type = self::takesFile($schema) ? 'multipart/form-data' : 'application/x-www-form-urlencoded';
            $op['requestBody'] = ['content' => [$type => ['schema' => $schema]]];
        }
        return $op;
    }

    /**
     * Public, own, non-`_` instance methods (skip the base's helpers + `__construct`), minus any marked
     * `@apiExclude` — public for in-process PHP callers, but not an operation (the dispatcher refuses them too).
     */
    protected function _operations($class)
    {
        $out = [];
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->isStatic() || $m->getName() === '__construct' || strpos($m->getName(), '_') === 0) {
                continue;
            }
            if (Tiger_Service_Service::isApiExcluded($m)) {
                continue;
            }
            if ($m->getDeclaringClass()->getName() === 'Tiger_Service_Service') {
                continue;   // inherited base helpers aren't operations
            }
            $out[] = $m;
        }
        usort($out, static fn($a, $b) => strcmp($a->getName(), $b->getName()));
        return $out;
    }

    // ========================================================================= request schema

    /**
     * Request body schema, from the method's docblock:
     *
     *   @apiRequest <FormClass>   the form's elements (the usual case for a write)
     *   @apiRequest datatable     the DataTables request (draw/start/length/search/order) — a grid source
     *   @apiRequest none          the method takes no parameters
 *   @apiCsrf <FormClass>      the form whose `_csrf` the call checks, when that isn't its @apiRequest form
 *                             (a token-only call); read by `tiger/csrf/get`, not part of the body schema
     *   @apiParam <type> <name> [required] [description]
     *                             one parameter; adds to (or overrides) whatever @apiRequest declared.
     *                             <type> is string|integer|number|boolean|array|object, an enum
     *                             written `string(draft|published)`, or `file` — an uploaded file
     *                             ($_FILES), which makes the body multipart and keeps the operation
     *                             out of MCP (no MCP client can send a file).
     *
     * With none of these the body is a generic object — which tells an MCP client nothing about what to
     * send, so every operation should declare one (`typed()` reports the ones that don't).
     */
    protected function _requestSchema(array $doc)
    {
        $req    = (string) $doc['apiRequest'];
        $params = (array) ($doc['apiParams'] ?? []);
        $schema = null;

        if ($req === 'none') {
            $schema = ['type' => 'object', 'properties' => new stdClass()];
        } elseif ($req === 'datatable') {
            $schema = self::datatableSchema();
        } elseif ($req !== '' && class_exists($req)) {
            try {
                $form = new $req();
                if (method_exists($form, 'getElements')) {
                    $schema = $this->_formSchema($form);
                }
            } catch (Throwable $e) {
                // fall through
            }
        }

        if ($params) {
            if ($schema === null) { $schema = ['type' => 'object', 'properties' => []]; }
            $props = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
            $required = (array) ($schema['required'] ?? []);
            foreach ($params as $p) {
                $props[$p['name']] = $p['schema'];
                if ($p['required']) { $required[] = $p['name']; }
            }
            $schema['properties'] = $props;
            if ($required) { $schema['required'] = array_values(array_unique($required)); }
        }

        return $schema ?? ['type' => 'object', 'additionalProperties' => true, 'description' => 'Service parameters.'];
    }

    /**
     * The DataTables server-side request every `datatable` operation reads (see `_dtParams()`), as a JSON
     * Schema. A grid's own filters are declared beside it with `@apiParam`.
     *
     * @return array the schema
     */
    public static function datatableSchema()
    {
        return [
            'type'       => 'object',
            'properties' => [
                'draw'   => ['type' => 'integer', 'description' => 'Request counter, echoed back.'],
                'start'  => ['type' => 'integer', 'description' => 'Row offset (0-based).'],
                'length' => ['type' => 'integer', 'description' => 'Rows to return (capped; -1 = the cap).'],
                'search' => ['description' => 'Free-text filter: a string, or {value: string}.'],
                'order'  => [
                    'type'        => 'array',
                    'description' => 'Sort: [{column: <index>, dir: asc|desc}].',
                    'items'       => ['type' => 'object', 'properties' => [
                        'column' => ['type' => 'integer'],
                        'dir'    => ['type' => 'string', 'enum' => ['asc', 'desc']],
                    ]],
                ],
            ],
        ];
    }

    /**
     * Does this request schema take an uploaded file (an `@apiParam file …` property)? Such an operation is a
     * multipart upload: OpenAPI describes it, MCP `tools/list` leaves it out.
     *
     * @param  array $schema a request schema from schemasByOp()/the operation's requestBody
     * @return bool
     */
    public static function takesFile(array $schema)
    {
        foreach ((array) ($schema['properties'] ?? []) as $prop) {
            if (is_array($prop) && ($prop['format'] ?? null) === 'binary') {
                return true;
            }
        }
        return false;
    }

    /**
     * The operations whose input is NOT declared (no `@apiRequest` and no `@apiParam`) — what an MCP client
     * would see as an untyped tool. Empty means every operation tells a caller what to send. A module's test
     * suite asserts this is empty for its own services.
     *
     * @param  array $serviceClasses service class names
     * @return string[] `<module>/<service>/<method>` keys
     */
    public function untyped(array $serviceClasses)
    {
        $out = [];
        foreach ($serviceClasses as $class) {
            if (!$this->_isService($class)) { continue; }
            [$module, $service] = $this->_moduleService($class);
            foreach ($this->_operations($class) as $method) {
                $doc = $this->_docblock($method);
                if ((string) $doc['apiRequest'] === '' && empty($doc['apiParams'])) {
                    $out[] = $module . '/' . $service . '/' . $method->getName();
                }
            }
        }
        return $out;
    }

    /** A Zend/Tiger form's declared elements → an OpenAPI object schema. */
    protected function _formSchema($form)
    {
        $props    = [];
        $required = [];
        foreach ($form->getElements() as $name => $el) {
            if ($name === '_csrf' || $name === 'csrf') {
                continue;
            }
            $props[$name] = $this->_elementSchema($el);
            if (method_exists($el, 'isRequired') && $el->isRequired()) {
                $required[] = $name;
            }
        }
        $schema = ['type' => 'object', 'properties' => $props];
        if ($required) {
            $schema['required'] = array_values(array_unique($required));
        }
        return $schema;
    }

    /** Map one form element to an OpenAPI property (type by element class; label = description). */
    protected function _elementSchema($el)
    {
        $t = strtolower(get_class($el));
        if (strpos($t, 'checkbox') !== false)                                      { $s = ['type' => 'boolean']; }
        elseif (strpos($t, 'email') !== false)                                     { $s = ['type' => 'string', 'format' => 'email']; }
        elseif (strpos($t, 'password') !== false)                                  { $s = ['type' => 'string', 'format' => 'password']; }
        elseif (strpos($t, 'number') !== false || strpos($t, 'spinner') !== false) { $s = ['type' => 'number']; }
        else                                                                       { $s = ['type' => 'string']; }
        if (method_exists($el, 'getLabel') && ($label = $el->getLabel()) !== null && $label !== '') {
            $s['description'] = (string) $label;
        }
        // A closed set (an InArray validator) becomes a JSON-Schema `enum`, so a client knows the exact
        // accepted values (a page status is draft|published|archived; an image size is one of three) —
        // it can pick a valid one instead of guessing, and an invalid call is impossible, not just
        // refused. Fail-soft: any reflection hiccup just leaves the property un-enumerated.
        try {
            if (method_exists($el, 'getValidator') && ($iv = $el->getValidator('InArray'))
                && method_exists($iv, 'getHaystack') && is_array($h = $iv->getHaystack()) && $h) {
                $s['enum'] = array_values($h);
            }
        } catch (Throwable $e) { /* leave un-enumerated */ }
        return $s;
    }

    // ======================================================================== response envelope

    protected function _envelopeSchema()
    {
        return [
            'type'        => 'object',
            'description' => 'The standard TIGER response envelope.',
            'properties'  => [
                'result'   => ['type' => 'integer', 'enum' => [0, 1], 'description' => '1 = success, 0 = failure'],
                'data'     => ['type' => 'object', 'nullable' => true, 'description' => 'Service payload (shape varies by operation).'],
                'redirect' => ['type' => 'string', 'nullable' => true, 'description' => 'Optional client-side redirect.'],
                'form'     => ['type' => 'object', 'nullable' => true, 'description' => 'Keyed field errors (Zend_Form).'],
                'messages' => [
                    'type'  => 'array',
                    'items' => ['type' => 'object', 'properties' => [
                        'message' => ['type' => 'string'],
                        'class'   => ['type' => 'string', 'enum' => ['success', 'error', 'alert', 'info']],
                        'field'   => ['type' => 'string', 'nullable' => true],
                    ]],
                ],
            ],
            'required' => ['result'],
        ];
    }

    // ================================================================================== helpers

    protected function _isService($class)
    {
        return is_string($class) && class_exists($class) && is_subclass_of($class, 'Tiger_Service_Service');
    }

    /** `Module_Service_X` → [module-slug, service-slug]. */
    protected function _moduleService($class)
    {
        $parts = explode('_Service_', $class, 2);
        return [strtolower($parts[0]), strtolower(str_replace('_', '-', $parts[1] ?? ''))];
    }

    /** Parse a method docblock → ['summary','description','apiRequest']. */
    protected function _docblock(ReflectionMethod $method)
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', (string) $method->getDocComment()) as $l) {
            $l = preg_replace('#^\s*/\*\*?#', '', $l);
            $l = preg_replace('#\*/\s*$#', '', $l);
            $l = preg_replace('/^\s*\*\s?/', '', $l);
            $lines[] = rtrim($l);
        }
        $i = 0; $n = count($lines);
        while ($i < $n && trim($lines[$i]) === '') { $i++; }
        $sum = [];
        for (; $i < $n; $i++) {
            if (trim($lines[$i]) === '' || preg_match('/^\s*@/', $lines[$i])) { break; }
            $sum[] = trim($lines[$i]);
        }
        $desc = [];
        for (; $i < $n; $i++) {
            if (preg_match('/^\s*@/', $lines[$i])) { break; }
            $desc[] = $lines[$i];
        }
        $apiRequest = '';
        $apiCsrf    = '';
        $apiParams  = [];
        for (; $i < $n; $i++) {
            $line = trim($lines[$i]);
            if (preg_match('/^@apiRequest\s+(\S+)/', $line, $m)) { $apiRequest = $m[1]; continue; }
            if (preg_match('/^@apiCsrf\s+(\S+)/', $line, $m))    { $apiCsrf = $m[1]; continue; }
            if (($p = self::parseApiParam($line)) !== null) { $apiParams[] = $p; }
        }
        return ['summary' => implode(' ', $sum), 'description' => trim(implode("\n", $desc)),
                'apiRequest' => $apiRequest, 'apiCsrf' => $apiCsrf, 'apiParams' => $apiParams];
    }

    /**
     * Parse one `@apiParam <type> <name> [required] [description]` docblock line.
     *
     * @param  string $line a trimmed docblock line
     * @return array|null {name, required, schema}, or null when the line is not a valid @apiParam
     */
    public static function parseApiParam($line)
    {
        if (!preg_match('/^@apiParam\s+([a-z]+)(?:\(([^)]*)\))?\s+\$?([A-Za-z_][\w\[\]]*)(\s+required\b)?\s*(.*)$/', (string) $line, $m)) {
            return null;
        }
        $type = $m[1];
        if (!in_array($type, ['string', 'integer', 'number', 'boolean', 'array', 'object', 'file'], true)) { return null; }
        // A file is OpenAPI's binary string (a multipart part), not a JSON type of its own.
        $schema = $type === 'file' ? ['type' => 'string', 'format' => 'binary'] : ['type' => $type];
        if ($m[2] !== '') {
            $schema['enum'] = array_values(array_filter(array_map('trim', explode('|', $m[2])), 'strlen'));
        }
        if ($type === 'array')  { $schema['items'] = new stdClass(); }
        $desc = trim($m[5]);
        if ($desc !== '') { $schema['description'] = $desc; }
        return ['name' => $m[3], 'required' => $m[4] !== '', 'schema' => $schema];
    }
}
