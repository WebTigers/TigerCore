<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * ApiController — the single TIGER webservice gateway (default namespace).
 *
 * ALL /api traffic dispatches here (see the /api routes registered in
 * Tiger_Application_Bootstrap::_initApiRoutes). It stays dumb: hand the request to
 * Tiger_Ajax_ServiceFactory, then either _forward (controller mode) or JSON-encode
 * the ResponseObject (service mode). All logic/authorization lives in the factory
 * and the services. Ported from AskLevi's Core_ApiController.
 */
class ApiController extends Zend_Controller_Action
{
    /**
     * Configure the request for a machine endpoint: no layout, no view render, JSON headers.
     *
     * @return void
     */
    public function init()
    {
        $this->_helper->layout->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);
        $this->getResponse()->setHeader('Content-Type', 'application/json; charset=UTF-8');

        // /api is a machine endpoint — the body must be pure JSON, so suppress
        // display_errors for this request (a stray notice can never leak into the
        // response). Errors still hit the log.
        @ini_set('display_errors', '0');
    }

    /**
     * Dispatch the /api message: forward in controller mode, else emit the ResponseObject as JSON.
     *
     * @return void
     */
    public function indexAction()
    {
        $factory = new Tiger_Ajax_ServiceFactory($this->getRequest());

        // Controller mode: the factory ACL-checked; the target controller owns its
        // own response. Hand off through the normal dispatch loop — no JSON here.
        if ($fwd = $factory->getForward()) {
            $this->_forward($fwd['action'], $fwd['controller'], $fwd['module'], $fwd['params']);
            return;
        }

        // Service mode: emit the resolved ResponseObject as JSON.
        $this->getResponse()->setHttpResponseCode(200);
        echo json_encode($factory->getResponse(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * GET /api/openapi — the self-describing OpenAPI 3 catalog of the `/api` surface, generated from
     * the live services (`Tiger_OpenApi_Generator`) and CLIPPED TO THE CALLER: it lists exactly the
     * operations the caller's role may call, each marked read or write (`x-tiger-read-only`) with the
     * message to send (`x-tiger-message`). Discovery equals authorization. No route needed: the default
     * `:controller/:action` route dispatches it here. See WEBSERVICES.md §9.
     *
     * Who gets it (TIGER-574):
     *   - a SIGNED-IN caller — a session, or `Authorization: Bearer <token>` — always: an agent that is
     *     logged in can read its own catalog without anyone switching discovery on;
     *   - a guest only when `tiger.api.discovery` is enabled (a SaaS publishing a public API), and then
     *     only the guest-allowed operations. Otherwise 404 — a CMS install doesn't advertise its surface.
     *
     * The Swagger UI that renders this is a separate, unbundled add-on (not shipped with base Tiger).
     *
     * @return void
     */
    public function openapiAction()
    {
        $identity = Tiger_Ajax_ServiceFactory::requestIdentity($this->getRequest());
        $role     = ($identity && isset($identity->role) && (string) $identity->role !== '') ? (string) $identity->role : 'guest';
        if ($role === 'guest' && !$this->_discoveryEnabled()) {
            $this->getResponse()->setHttpResponseCode(404);
            return;
        }
        $gen = new Tiger_OpenApi_Generator($this->_openapiInfo());
        $doc = $gen->forRole($gen->generate($gen->discover($gen->moduleServiceDirs())), $role);
        $doc['components']['securitySchemes'] = [
            'bearer'  => ['type' => 'http', 'scheme' => 'bearer',
                          'description' => 'A personal access token (`tgr_…`). Stateless and CSRF-exempt.'],
            'session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'PHPSESSID',
                          'description' => 'A signed-in browser session. Writes validated by a form also need that form\'s `_csrf`.'],
        ];
        $doc['security'] = [['bearer' => []], ['session' => []]];
        $doc['externalDocs'] = ['description' => 'How Tiger is built: the platform docs and each active module\'s guide.',
                                'url' => $this->_base() . '/api/docs'];
        $this->getResponse()
            ->setHttpResponseCode(200)
            ->setHeader('Content-Type', 'application/openapi+json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Vary', 'Authorization, Cookie', true);
        echo json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * GET /api/guide — how an AI agent drives this site (`core/docs/api-guide.md`, markdown): discovery,
     * the message format, auth (mint a Bearer token; CSRF only on the session path), and how to reach
     * TigerForge/Scout. Appends this site's live status — whether MCP and the in-app agent are switched on
     * — so the agent knows which path is open. Public, like the description it points to: it holds no
     * operations, only how to ask for them.
     *
     * @return void
     */
    public function guideAction()
    {
        $file = TIGER_CORE_PATH . '/core/docs/api-guide.md';
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        $mcp  = false;
        $ai   = false;
        try { $mcp = class_exists('Tiger_Mcp') && Tiger_Mcp::isEnabled(); } catch (Throwable $e) {}
        try { $ai  = class_exists('Tiger_Agent') && Tiger_Agent::isConnected(); } catch (Throwable $e) {}
        // §0 — the skill to install first (TIGER-576) — goes where the guide marks it, above §1.
        $text  = str_replace('<!-- tiger:start-skill -->', Tiger_Api_Docs::startSkillMarkdown(), $text);
        $text .= "\n" . Tiger_Api_Docs::guideMarkdown($this->_base());
        $text .= "\n## On this site, right now\n\n"
               . '- MCP endpoint (`/mcp`): ' . ($mcp ? 'on' : 'off — an admin can switch it on under Admin → Settings → MCP Server') . "\n"
               . '- In-app AI Agent: ' . ($ai ? 'connected' : 'not connected — needs an AI provider key under Admin → Settings → AI Agent') . "\n"
               . '- Tiger version: ' . Tiger_Version::VERSION . "\n";
        $this->getResponse()
            ->setHttpResponseCode(200)
            ->setHeader('Content-Type', 'text/markdown; charset=utf-8', true);
        echo $text;
    }

    /**
     * GET /.well-known/api-catalog — RFC 9727: where this site's API description lives, as an RFC 9264
     * linkset. It names the `/api` endpoint, its OpenAPI description (`service-desc`) and the guide for
     * driving it (`service-doc`). It reveals no operations — the description itself is clipped to the
     * caller (openapiAction) — so it is public, and it is how an agent that knows nothing finds the rest.
     *
     * @return void
     */
    public function catalogAction()
    {
        $base = $this->_base();
        $docs = [['href' => $base . '/api/guide', 'type' => 'text/markdown'],
                 ['href' => $base . '/api/docs', 'type' => 'application/json']];
        $skill = Tiger_Api_Docs::startSkill();
        if ($skill['name'] !== '') {
            $docs[] = ['href' => $skill['raw'], 'type' => 'text/markdown', 'title' => 'Start here: the ' . $skill['name'] . ' Agent Skill'];
        }
        foreach ((array) Tiger_Api_Docs::manifest()['web'] as $w) {
            $docs[] = ['href' => (string) $w['url'], 'type' => (string) $w['type'], 'title' => (string) $w['title']];
        }
        $gh   = Tiger_Api_Docs::github();
        $set  = ['linkset' => [[
            'anchor'       => $base . '/api',
            'service-desc' => [['href' => $base . '/api/openapi', 'type' => 'application/openapi+json']],
            'service-doc'  => $docs,
            'related'      => array_values(array_filter([
                $gh['org'] !== '' ? ['href' => $gh['org'], 'type' => 'text/html', 'title' => 'Tiger source on GitHub'] : null,
                $gh['all_public_repos'] !== '' ? ['href' => $gh['all_public_repos'], 'type' => 'application/json',
                                                  'title' => 'Every public Tiger repository'] : null,
            ])),
        ]]];
        $this->getResponse()
            ->setHttpResponseCode(200)
            ->setHeader('Content-Type', 'application/linkset+json', true);
        echo json_encode($set, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * GET /api/docs — how Tiger is built, for an agent (TIGER-575): a JSON index of the platform docs
     * (AGENTS.md, ARCHITECTURE.md, CAPABILITIES.md …), each active module's AGENTS.md, the reading order,
     * and where Tiger lives on the web (docs sites, public GitHub repos).
     * GET /api/docs/<NAME>.md — one of those docs, as markdown (route `api_docs` in configs/routes.ini).
     *
     * Same gate as the catalog: a signed-in caller (session or Bearer) always; a guest only when
     * `tiger.api.discovery` is on. Module guides only for a role holding `Tiger_Api_Docs`/`modules`
     * (admin+ in core acl.ini) — a module's AGENTS.md can describe a commercial module's internals. Only names on the list in `core/docs/agent-docs.json` (or an active
     * module's guide) are ever read — Tiger_Api_Docs::path() refuses anything else.
     *
     * @return void
     */
    public function docsAction()
    {
        $identity = Tiger_Ajax_ServiceFactory::requestIdentity($this->getRequest());
        $role     = ($identity && isset($identity->role) && (string) $identity->role !== '') ? (string) $identity->role : 'guest';
        $res      = $this->getResponse()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Vary', 'Authorization, Cookie', true);
        if ($role === 'guest' && !$this->_discoveryEnabled()) {
            $res->setHttpResponseCode(404);
            return;
        }
        $mods = Tiger_Api_Docs::roleMayReadModules($role);   // module guides: admin+ (acl.ini)
        $name = (string) $this->getRequest()->getParam('doc', '');
        if ($name === '') {
            $res->setHttpResponseCode(200)->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            echo json_encode(Tiger_Api_Docs::index($this->_base(), null, $mods), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        $file = Tiger_Api_Docs::path($name, null, $mods);
        if ($file === null) {
            $res->setHttpResponseCode(404)->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            echo json_encode(['result' => 0, 'data' => ['index' => $this->_base() . '/api/docs'],
                              'messages' => [['message' => 'No such doc. The index lists them all.', 'class' => 'danger']]],
                             JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        $res->setHttpResponseCode(200)->setHeader('Content-Type', 'text/markdown; charset=utf-8', true);
        echo (string) file_get_contents($file);
    }

    /** scheme://host of this request. */
    protected function _base()
    {
        return $this->getRequest()->getScheme() . '://' . $this->getRequest()->getHttpHost();
    }

    /** Opt-in gate — `tiger.api.discovery` (default off). */
    protected function _discoveryEnabled()
    {
        try {
            $node = Zend_Registry::get('Zend_Config')->tiger->api->discovery ?? null;
        } catch (Throwable $e) {
            return false;
        }
        return in_array(strtolower((string) $node), ['1', 'true', 'yes', 'on'], true);
    }

    /** OpenAPI `info` — the site name as the title when configured. */
    protected function _openapiInfo()
    {
        $title = 'Tiger API';
        try {
            $name = (string) (Zend_Registry::get('Zend_Config')->tiger->site->name ?? '');
            if ($name !== '') { $title = $name . ' API'; }
        } catch (Throwable $e) {
        }
        return ['title' => $title, 'version' => Tiger_Version::VERSION];
    }
}
