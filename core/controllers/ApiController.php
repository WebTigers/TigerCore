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
        $base = $this->getRequest()->getScheme() . '://' . $this->getRequest()->getHttpHost();
        $set  = ['linkset' => [[
            'anchor'       => $base . '/api',
            'service-desc' => [['href' => $base . '/api/openapi', 'type' => 'application/openapi+json']],
            'service-doc'  => [['href' => $base . '/api/guide', 'type' => 'text/markdown']],
        ]]];
        $this->getResponse()
            ->setHttpResponseCode(200)
            ->setHeader('Content-Type', 'application/linkset+json', true);
        echo json_encode($set, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
