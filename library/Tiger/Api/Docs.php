<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Api_Docs — what an AI agent reads to learn how Tiger is built (TIGER-575).
 *
 * The platform docs (AGENTS.md, ARCHITECTURE.md, CAPABILITIES.md …) ship inside tiger-core, which
 * lives under vendor/ — not web-served. This class serves a FIXED list of them, plus the AGENTS.md of
 * every active module, so an agent that can only speak HTTP can read them (`GET /api/docs`,
 * `GET /api/docs/<NAME>.md`). The list and the web links (docs sites, public GitHub repos) live in
 * `core/docs/agent-docs.json`; nothing outside that list is ever read, whatever the name asked for.
 *
 * @api
 */
class Tiger_Api_Docs
{
    /** A module guide's doc name is this prefix + the module slug (`module.blog`). */
    const MODULE_PREFIX = 'module.';

    /** ACL capability to read installed modules' guides: resource self::class, this privilege (acl.ini, admin). */
    const PRIVILEGE_MODULES = 'modules';

    /** @var array|null the decoded manifest, once per request */
    protected static $_manifest = null;

    /**
     * The manifest (`core/docs/agent-docs.json`), decoded. Empty sections when it is missing or broken.
     *
     * @return array
     */
    public static function manifest()
    {
        if (self::$_manifest === null) {
            $file = self::_corePath() . '/core/docs/agent-docs.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $data = is_array($data) ? $data : [];
            self::$_manifest = $data + ['read_first' => [], 'docs' => [], 'excluded' => [], 'source' => '',
                                        'start_skill' => [], 'web' => [], 'github' => []];
        }
        return self::$_manifest;
    }

    /**
     * The Agent Skill an agent should install before working on a Tiger site (TIGER-576). An agent that
     * can install skills learns the whole sequence before its first call; the guide is the fallback.
     *
     * @return array{name:string,about:string,url:string,raw:string,marketplace:string} empty strings when unset
     */
    public static function startSkill()
    {
        $s   = (array) self::manifest()['start_skill'];
        $out = [];
        foreach (['name', 'about', 'url', 'raw', 'marketplace'] as $k) {
            $out[$k] = (string) ($s[$k] ?? '');
        }
        return $out;
    }

    /**
     * §0 of /api/guide: install the start skill first ('' when none is configured).
     *
     * @return string
     */
    public static function startSkillMarkdown()
    {
        $s = self::startSkill();
        if ($s['name'] === '') { return ''; }
        return "## 0. Install the `" . $s['name'] . "` skill first\n\n"
             . "If you can install Agent Skills, install **" . $s['name'] . "** before you make a call. " . $s['about'] . "\n\n"
             . "- Skill: " . $s['url'] . "\n"
             . "- SKILL.md: " . $s['raw'] . "\n"
             . "- Marketplace (every Tiger skill): " . $s['marketplace'] . "\n\n"
             . "In Claude Code: `/plugin marketplace add WebTigers/Skills`, then `/plugin install " . $s['name']
             . "@webtigers-skills`. Elsewhere, read the SKILL.md above and follow it.\n\n"
             . "The rest of this guide is for agents that cannot install skills, and is what the skill tells you to read next.\n";
    }

    /**
     * The index an agent reads first: the reading order, every platform doc, every active module's
     * guide, and where Tiger lives on the web.
     *
     * Module guides are listed only with $withModules (the caller holds PRIVILEGE_MODULES): a module's
     * AGENTS.md can describe a commercial module's internals.
     *
     * @param string     $base        scheme + host of this site, no trailing slash
     * @param array|null $active      active module slugs (null = ask the module registry)
     * @param bool       $withModules include the active modules' guides
     * @return array
     */
    public static function index($base, ?array $active = null, $withModules = true)
    {
        $m        = self::manifest();
        $platform = [];
        foreach ((array) $m['docs'] as $name => $about) {
            if (self::path($name, $active) === null) { continue; }
            $platform[] = ['name' => $name, 'about' => (string) $about,
                           'href' => $base . '/api/docs/' . $name . '.md', 'source' => self::sourceUrl($name)];
        }
        $modules = [];
        foreach ($withModules ? self::moduleGuides($active) : [] as $slug => $label) {
            $name      = self::MODULE_PREFIX . $slug;
            $modules[] = ['name' => $name, 'module' => $slug, 'about' => 'How to work on the ' . $label . ' module.',
                          'href' => $base . '/api/docs/' . $name . '.md'];
        }
        return [
            'version'    => Tiger_Version::VERSION,
            'read_first' => array_map(function ($n) use ($base) { return $base . '/api/docs/' . $n . '.md'; },
                                      array_values(array_filter((array) $m['read_first'],
                                          function ($n) use ($active) { return self::path($n, $active) !== null; }))),
            'start_skill' => self::startSkill(),
            'api'        => ['guide' => $base . '/api/guide', 'catalog' => $base . '/api/openapi'],
            'platform'   => $platform,
            'modules'    => $modules,
            'web'        => array_values((array) $m['web']),
            'github'     => self::github(),
        ];
    }

    /**
     * The file behind a doc name, or null when the name isn't on the list. Accepts `AGENTS` or
     * `AGENTS.md`; a module guide is `module.<slug>` and resolves only for an ACTIVE module.
     *
     * @param string     $name
     * @param array|null $active      active module slugs (null = ask the module registry)
     * @param bool       $withModules resolve module guides (the caller holds PRIVILEGE_MODULES)
     * @return string|null absolute path
     */
    public static function path($name, ?array $active = null, $withModules = true)
    {
        $name = preg_replace('/\.md$/i', '', (string) $name);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name)) { return null; }

        if (strpos($name, self::MODULE_PREFIX) === 0) {
            if (!$withModules) { return null; }
            $slug   = substr($name, strlen(self::MODULE_PREFIX));
            $guides = self::moduleGuides($active, true);
            return $guides[$slug] ?? null;
        }
        if (!array_key_exists($name, (array) self::manifest()['docs'])) { return null; }
        $file = self::_corePath() . '/' . $name . '.md';
        return is_file($file) ? $file : null;
    }

    /**
     * Active modules that ship an AGENTS.md: slug => display name (or slug => path with $paths).
     *
     * @param array|null $active active module slugs (null = ask the module registry)
     * @param bool       $paths  return the file path instead of the name
     * @return array<string,string>
     */
    public static function moduleGuides(?array $active = null, $paths = false)
    {
        $out = [];
        try {
            $all = Tiger_Module_Discovery::all();
        } catch (Throwable $e) {
            return [];
        }
        if ($active === null) {
            $inactive = [];
            try { $inactive = array_flip((array) (new Tiger_Model_Module())->inactiveSlugs()); } catch (Throwable $e) {}
            $active = array_values(array_filter(array_keys($all), function ($s) use ($inactive) { return !isset($inactive[$s]); }));
        }
        $active = array_flip($active);
        foreach ($all as $slug => $meta) {
            if (!isset($active[$slug])) { continue; }
            $root = (($meta['area'] ?? '') === 'app' && defined('APPLICATION_PATH'))
                  ? APPLICATION_PATH . '/modules' : self::_corePath() . '/modules';
            $file = $root . '/' . $slug . '/AGENTS.md';
            if (is_file($file)) {
                $out[$slug] = $paths ? $file : (string) ($meta['name'] ?? $slug);
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * A platform doc's copy on GitHub at this release's tag — public, so an agent with no account here
     * can read it too. '' for a module guide or when no source repo is set.
     *
     * @param string $name
     * @return string
     */
    public static function sourceUrl($name)
    {
        $src  = rtrim((string) self::manifest()['source'], '/');
        $name = preg_replace('/\.md$/i', '', (string) $name);
        if ($src === '' || strpos($name, self::MODULE_PREFIX) === 0) { return ''; }
        return $src . '/blob/v' . Tiger_Version::VERSION . '/' . $name . '.md';
    }

    /**
     * The public GitHub organization: its page, a machine-readable list of every public repo (always
     * current), and the curated list with a line about each.
     *
     * @return array
     */
    public static function github()
    {
        $g    = (array) self::manifest()['github'];
        $org  = rtrim((string) ($g['org'] ?? ''), '/');
        $list = [];
        foreach ((array) ($g['repos'] ?? []) as $r) {
            $list[] = ['name' => (string) $r['name'], 'url' => $org . '/' . $r['name'], 'about' => (string) ($r['about'] ?? '')];
        }
        return ['org' => $org, 'all_public_repos' => (string) ($g['all_public_repos'] ?? ''), 'repos' => $list];
    }

    /**
     * The "How Tiger is built" + "Tiger on the web" sections of /api/guide, as markdown.
     *
     * @param string $base scheme + host of this site
     * @return string
     */
    public static function guideMarkdown($base)
    {
        $m     = self::manifest();
        $lines = ['## 6. How Tiger is built — read these', '',
                  '`GET ' . $base . '/api/docs` lists every platform doc and the guide (AGENTS.md) of each active '
                  . 'module, as JSON. Each one is at `/api/docs/<NAME>.md` (signed in). The same platform docs are '
                  . 'public on GitHub at this site\'s version — use those if you have no account here.', '',
                  'Read in this order before you build anything:', ''];
        $i = 1;
        foreach ((array) $m['read_first'] as $name) {
            if (self::path($name) === null) { continue; }
            $lines[] = $i++ . '. **' . $name . '.md** — ' . ($m['docs'][$name] ?? '')
                     . ' (`/api/docs/' . $name . '.md` · ' . self::sourceUrl($name) . ')';
        }
        $lines[] = '';
        $lines[] = '## 7. Tiger on the web';
        $lines[] = '';
        foreach ((array) $m['web'] as $w) {
            $lines[] = '- [' . $w['title'] . '](' . $w['url'] . ') — ' . $w['about'];
        }
        $g = self::github();
        if ($g['org'] !== '') {
            $lines[] = '- [Source on GitHub](' . $g['org'] . ') — every public repo, always current: '
                     . $g['all_public_repos'];
            foreach ($g['repos'] as $r) {
                $lines[] = '  - [' . $r['name'] . '](' . $r['url'] . ') — ' . $r['about'];
            }
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * May this role read installed modules' guides? Answered by the ACL (resource self::class, privilege
     * PRIVILEGE_MODULES — granted at `admin` in core acl.ini). Fails closed.
     *
     * @param string $role
     * @return bool
     */
    public static function roleMayReadModules($role)
    {
        try {
            if ((string) $role === '' || !Zend_Registry::isRegistered('Zend_Acl')) { return false; }
            $acl = Zend_Registry::get('Zend_Acl');
            return $acl->has(self::class) && $acl->hasRole((string) $role)
                && $acl->isAllowed((string) $role, self::class, self::PRIVILEGE_MODULES);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Forget the cached manifest (tests). */
    public static function reset()
    {
        self::$_manifest = null;
    }

    /** tiger-core's root. */
    protected static function _corePath()
    {
        return defined('TIGER_CORE_PATH') ? TIGER_CORE_PATH : dirname(__DIR__, 3);
    }
}
