<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Cms_Service_Page — the /api service for CMS authoring (save / delete / restore).
 *
 * The only write path for the CMS admin: the editor POSTs here (module=cms,
 * service=page, method=save|delete|restore). Each action gates on admin+ via the
 * ACL, validates where a form applies, then defers the actual write to the
 * transactional Tiger_Model_Page — save() snapshots a version and leaves a 301 on
 * a slug change; restoreVersion() writes a prior version back as a new one.
 *
 * ACL resource = this class name (Cms_Service_Page), granted admin+ in
 * modules/cms/configs/acl.ini; the gateway also privilege-checks the method name.
 *
 * @api
 */
class Cms_Service_Page extends Tiger_Service_Service
{
    /**
     * DataTables server-side source for the content list. Reads the DT params
     * (search/sort/paginate), counts total + filtered, and returns one page of rows
     * as STRUCTURED DATA (no HTML). Each row carries the caller's control permissions
     * (`can_edit`/`can_delete`, privilege-checked) so the client renders ACL-correct
     * action buttons — authorization stays server-side. See AGENTS.md (client/server).
     *
     * @param  array $params the DataTables request payload (search/sort/paginate + toolbar filters)
     * @apiRequest datatable
     * @apiParam string(draft|published|archived) status Only rows in this status.
     * @apiParam string(page|layout|partial|block) type Only rows of this type.
     * @return void
     */
    public function datatable(array $params): void
    {
        if (!$this->_isAllowed('datatable')) { $this->_error('core.api.error.not_allowed'); return; }

        $dt = $this->_dtParams($params);

        // The query lives in the model; the service validates the toolbar filters and
        // formats + ACL-gates the rows. Toolbar filters define the working set (both
        // counts); the search box narrows recordsFiltered.
        $data = (new Tiger_Model_Page())->datatable([
            'search'   => $dt['search'],
            'status'   => in_array(($params['status'] ?? ''), [Tiger_Model_Page::STATUS_DRAFT, Tiger_Model_Page::STATUS_PUBLISHED, Tiger_Model_Page::STATUS_ARCHIVED], true) ? (string) $params['status'] : '',
            'type'     => in_array(($params['type']   ?? ''), [Tiger_Model_Page::TYPE_PAGE, Tiger_Model_Page::TYPE_LAYOUT, Tiger_Model_Page::TYPE_PARTIAL, Tiger_Model_Page::TYPE_BLOCK], true) ? (string) $params['type'] : '',
            'orderCol' => isset($dt['order'][0]) ? $dt['order'][0]['column'] : -1,
            'orderDir' => isset($dt['order'][0]) ? $dt['order'][0]['dir'] : '',
            'offset'   => $dt['start'],
            'limit'    => $dt['length'],
        ]);

        // Server-authoritative control permissions (per-caller, privilege-checked so
        // tightening save/delete in the ACL flows straight through to the buttons).
        $canEdit   = $this->_isAllowed('save');
        $canDelete = $this->_isAllowed('delete');

        $rows = [];
        foreach ($data['rows'] as $r) {
            $stamp = (string) ($r['updated_at'] ?: $r['created_at']);
            $rows[] = [
                'page_id'    => $r['page_id'],
                'title'      => ($r['title'] !== null && $r['title'] !== '') ? $r['title'] : '(untitled)',
                'type'       => $r['type'],
                'handle'     => ($r['slug'] !== null && $r['slug'] !== '') ? '/' . $r['slug'] : '#' . $r['page_key'],
                'locale'     => $r['locale'],
                'status'     => $r['status'],
                'scheduled'  => ($r['status'] === 'published' && $r['published_at'] && strtotime((string) $r['published_at']) > time()),
                'updated'    => substr($stamp, 0, 16),
                'can_edit'   => $canEdit,
                'can_delete' => $canDelete,
            ];
        }

        $this->_dtResponse($dt['draw'], $data['total'], $data['filtered'], $rows);
    }

    /**
     * DataTables server-side source for the "Theme Templates" tab — the active theme's forkable
     * pages/layouts/partials (served from files). A large theme (Porto ~830) makes this a real dataset,
     * so it paginates/searches/sorts server-side like the content list. Rows are file-derived (not a SQL
     * query): scan once (Tiger_Theme::forkables), flag each with its customization id, then filter/sort/
     * slice in PHP. Each row carries `can_edit` so the client renders ACL-correct controls.
     *
     * @param  array $params the DataTables request payload
     * @apiRequest datatable
     * @return void
     */
    public function themeTemplates(array $params): void
    {
        if (!$this->_isAllowed('themeTemplates')) { $this->_error('core.api.error.not_allowed'); return; }

        $dt = $this->_dtParams($params);

        // Which theme templates are already forked — matched PRECISELY by origin (theme|kind|slug)
        // recorded in the fork's meta, so a same-named template can't cross-flag.
        $forked = $this->_forkedIndex();

        // Only the ACTIVE theme's templates surface — an installed-but-INACTIVE theme has no asset
        // symlink, so its content can't render and must not be forkable (AUTHORING.md §3.3).
        $active = Tiger_Theme::active();
        $rows   = [];
        foreach (Tiger_Theme::forkables() as $t) {
            $isPage = ($t['kind'] === 'page');
            $pageId = $forked[$active['key'] . '|' . $t['kind'] . '|' . $t['slug']] ?? '';
            $rows[] = [
                'kind'       => $t['kind'],
                'theme'      => $active['name'],
                'theme_key'  => $active['key'],
                'title'      => ($t['title'] !== '' ? $t['title'] : $t['slug']),
                'slug'       => $t['slug'],                                   // raw handle for the fork call
                'handle'     => $isPage ? '/' . $t['slug'] : '#' . $this->_slugify($t['slug']),
                'customized' => $pageId !== '',
                'page_id'    => $pageId,
            ];
        }

        $total = count($rows);

        // Search across title/slug/kind/theme.
        $search = strtolower(trim((string) $dt['search']));
        if ($search !== '') {
            $rows = array_values(array_filter($rows, static function ($r) use ($search) {
                return strpos(strtolower($r['title'] . ' ' . $r['slug'] . ' ' . $r['kind'] . ' ' . $r['theme']), $search) !== false;
            }));
        }
        $filtered = count($rows);

        // Sort by the ordered column, title as the tiebreak.
        $cols  = [0 => 'kind', 1 => 'theme', 2 => 'title', 3 => 'handle', 4 => 'customized'];
        $field = $cols[(int) ($dt['order'][0]['column'] ?? 1)] ?? 'theme';
        $dir   = (strtolower((string) ($dt['order'][0]['dir'] ?? 'asc')) === 'desc') ? -1 : 1;
        $val   = static function ($r) use ($field) {
            return $field === 'customized' ? ($r['customized'] ? '1' : '0') : (string) $r[$field];
        };
        usort($rows, static function ($a, $b) use ($val, $dir) {
            $c = strcmp($val($a), $val($b));
            if ($c === 0) { $c = strcasecmp((string) $a['title'], (string) $b['title']); }
            return $c * $dir;
        });

        // Paginate.
        $page = array_slice($rows, (int) $dt['start'], ((int) $dt['length'] > 0) ? (int) $dt['length'] : null);

        $canEdit = $this->_isAllowed('save');
        foreach ($page as &$r) { $r['can_edit'] = $canEdit; }
        unset($r);

        $this->_dtResponse($dt['draw'], $total, $filtered, $page);
    }

    /** [theme_key|kind|slug => page_id] for theme-forked rows, from each fork's origin recorded in meta. */
    protected function _forkedIndex(): array
    {
        $pm  = new Tiger_Model_Page();
        $out = [];
        foreach ($pm->getByTypes([
            Tiger_Model_Page::TYPE_PAGE, Tiger_Model_Page::TYPE_LAYOUT, Tiger_Model_Page::TYPE_PARTIAL,
        ]) as $r) {
            if (empty($r->meta)) { continue; }
            $meta = is_array($r->meta) ? $r->meta : json_decode((string) $r->meta, true);
            if (!is_array($meta) || ($meta['source'] ?? '') !== 'theme') { continue; }
            $out[($meta['source_key'] ?? '') . '|' . ($meta['source_kind'] ?? '') . '|' . ($meta['source_slug'] ?? '')] = $r->page_id;
        }
        return $out;
    }

    /**
     * Fork an ACTIVE-theme template (served from a file) into an editable CMS row — a PAGE (by slug),
     * a LAYOUT, or a PARTIAL (by page_key). That row then transparently OVERRIDES the file (the
     * live-override tier); no theme file is ever modified. If a matching row already exists it's
     * returned (already customized). Origin is tagged in `meta` (source/source_key/source_kind) so we
     * can later offer "revert to theme default" + non-destructive theme updates (AUTHORING.md §4).
     *
     * @param  array $params `slug` (the theme content slug/key) + optional `kind` (page|layout|partial)
     * @apiRequest Cms_Form_PageFork
     * @apiParam string slug required The theme template's slug (a page) or key (a layout/partial).
     * @apiParam string(page|layout|partial) kind What kind of template to fork. Defaults to page.
     * @apiParam string theme The theme key; only the active theme is accepted. Empty means the active theme.
     * @return void
     */
    public function forkTheme(array $params): void
    {
        if (!$this->_isAllowed('forkTheme')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Cms_Form_PageFork();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        $kind = (string) ($form->getValue('kind') ?: 'page');
        if (!in_array($kind, ['page', 'layout', 'partial'], true)) { $kind = 'page'; }
        $key  = trim((string) $form->getValue('slug'), '/');

        // Only the ACTIVE theme is forkable (its assets are symlinked/reachable). Refuse any other — a
        // crafted request could otherwise name an installed-but-inactive theme whose content is dark.
        $active     = Tiger_Theme::active();
        $themeParam = (string) $form->getValue('theme');
        if ($themeParam !== '' && $themeParam !== $active['key']) {
            $this->_error('cms.page.theme_inactive'); return;
        }
        $dir      = $active['dir'];
        $themeKey = $active['key'];

        $tpl = Tiger_Theme::template($kind, $key, $dir ?: null);
        if (!$tpl) { $this->_error('cms.page.template_unavailable'); return; }

        $type = [
            'page'    => Tiger_Model_Page::TYPE_PAGE,
            'layout'  => Tiger_Model_Page::TYPE_LAYOUT,
            'partial' => Tiger_Model_Page::TYPE_PARTIAL,
        ][$kind];
        $isPage = ($kind === 'page');

        // Re-customizing an already-forked template just reopens it — matched by ORIGIN (theme|kind|slug),
        // so the same-named template from two themes forks independently.
        $pm     = new Tiger_Model_Page();
        $forked = $this->_forkedIndex();
        $origin = $themeKey . '|' . $kind . '|' . $key;
        if (isset($forked[$origin])) {
            $id  = $forked[$origin];
            $url = '/cms/page/edit/id/' . $id;
            $this->_success(['page_id' => $id, 'edit_url' => $url, 'kind' => $kind], 'cms.page.exists', $url);
            return;
        }

        // A body with PHP must stay phtml (trusted); pure markup forks as html so it opens cleanly in the
        // visual builder. Only a PAGE carries a layout_key; layouts/partials are chrome themselves. The
        // page_key is uniquified so two themes' same-named templates don't collide on the handle.
        $hasPhp  = (strpos($tpl['body'], '<?php') !== false) || (strpos($tpl['body'], '<?=') !== false);
        $pageKey = $this->_uniqueKey($pm, $this->_slugify($key) ?: $kind);

        // Provenance (source_*) drives "already customized" + a future "revert to theme default". For a
        // PAGE, bake the origin theme's stylesheet links into the head so it SELF-LOADS its theme's CSS
        // (reachable via that theme's own symlink) — so the fork renders correctly under ANY active theme,
        // and goes dark only if that theme is deactivated and its symlink removed.
        $meta = ['source' => 'theme', 'source_key' => $themeKey, 'source_kind' => $kind, 'source_slug' => $key];
        if ($isPage) {
            $links = '';
            foreach (Tiger_Theme::stylesheets($dir ?: null) as $href) {
                $links .= '<link rel="stylesheet" href="' . htmlspecialchars($href, ENT_QUOTES) . '">' . "\n";
            }
            if ($links !== '') { $meta['head_html'] = $links; }
        }

        $data = [
            // A customized theme page IS the public site's page, so it belongs to the SITE org (what
            // PageDispatch resolves against) — never the editing admin's org, which may differ. Locale
            // is left neutral ('') so it serves every language (resolveBySlug treats '' as a fallback).
            'org_id'       => Tiger_Model_Org::siteOrgId(),
            'type'         => $type,
            'page_key'     => $pageKey,
            'slug'         => $isPage ? $key : null,
            'locale'       => '',
            'title'        => $tpl['title'],
            'body'         => $tpl['body'],
            'format'       => $hasPhp ? Tiger_Model_Page::FORMAT_PHTML : Tiger_Model_Page::FORMAT_HTML,
            'layout_key'   => ($isPage && $tpl['layout'] !== '') ? $tpl['layout'] : null,
            'status'       => Tiger_Model_Page::STATUS_PUBLISHED,
            'published_at' => null,
            'meta'         => json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
        try {
            $id  = $pm->save($data, null);
            $url = '/cms/page/edit/id/' . $id;
            $this->_success(['page_id' => $id, 'edit_url' => $url, 'kind' => $kind], 'cms.page.forked', $url);
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Create or update a page (insert when page_id is empty).
     *
     * @param  array $params the editor form payload
     * @apiRequest Cms_Form_Page
     * @apiParam string page_id Empty to create a new page.
     * @apiParam object fields Custom field values keyed by field name (only fields declared for the page type are kept).
     * @return void
     */
    public function save(array $params): void
    {
        if (!$this->_isAllowed('save')) { $this->_error('core.api.error.not_allowed'); return; }

        $form   = new Cms_Form_Page();
        $pageId = !empty($params['page_id']) ? (string) $params['page_id'] : null;
        $params = $this->_seedOmitted($params, $form, $pageId);
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $v = $form->getValues();

        // Pages route by slug; layouts/partials have none — NULL (not '') keeps the
        // UNIQUE(org_id, slug, locale) index happy for many keyless rows. A page_key
        // is always set so every row has a stable handle: from the slug, else a
        // slugified title.
        $isPage = ($v['type'] === 'page');
        $slugIn = trim((string) $v['slug']);
        $slug   = $slugIn !== '' ? $this->_slugify($slugIn) : ($isPage ? $this->_slugify($v['title']) : null);

        $key = trim((string) $v['page_key']);
        if ($key === '') {
            $key = $this->_slugify(($slug !== null && $slug !== '') ? $slug : $v['title']);
        }

        $publishedAt = trim((string) $v['published_at']);

        $data = [
            'type'         => $v['type'],
            'page_key'     => $key,
            'slug'         => $slug,
            'locale'       => $v['locale'],
            'title'        => $v['title'],
            'body'         => (string) $v['body'],
            'format'       => $v['format'],
            'layout_key'   => trim((string) $v['layout_key']) !== '' ? $v['layout_key'] : null,
            'status'       => $v['status'],
            'published_at' => $publishedAt !== '' ? $publishedAt : null,
        ];

        // SEO + head/body injection, merged into `meta` — preserving the visual-builder project blob.
        $meta = [];
        if ($pageId) {
            $existing = (new Tiger_Model_Page())->findById($pageId);
            if ($existing && !empty($existing->meta)) {
                $decoded = is_array($existing->meta) ? $existing->meta : json_decode((string) $existing->meta, true);
                if (is_array($decoded)) { $meta = $decoded; }
            }
        }
        // SEO description lives under the unified `meta.seo` shape (same as blog articles); the flat
        // legacy `meta.description` is dropped (migration 0032 moved existing rows). head_html/body_scripts
        // stay flat — they're the raw admin-authored escape hatch, not SEO metadata.
        if (!isset($meta['seo']) || !is_array($meta['seo'])) { $meta['seo'] = []; }
        $meta['seo']['description'] = trim((string) ($v['meta_description'] ?? ''));
        unset($meta['description']);
        // SEO title + share image (og:image) — MERGE, never replace: each is touched only when the
        // caller actually submitted that field, so a partial save (or an /api caller that doesn't
        // know about them) can't wipe an authored value. A submitted BLANK clears the override, and
        // Seo_Service_Head then falls back (page title / the site-wide og image).
        foreach (['seo_title' => 'title', 'og_image_id' => 'og_image_id'] as $field => $seoKey) {
            if (!array_key_exists($field, $params)) { continue; }
            $val = trim((string) ($v[$field] ?? ''));
            if ($val !== '') { $meta['seo'][$seoKey] = $val; } else { unset($meta['seo'][$seoKey]); }
        }
        $meta['head_html']    = (string) ($v['head_html'] ?? '');
        $meta['body_scripts'] = (string) ($v['body_scripts'] ?? '');
        // Custom field groups (Tiger_Fields): merge posted, declared-only values into meta.fields.
        if (class_exists('Tiger_Fields') && isset($params['fields']) && is_array($params['fields'])) {
            Tiger_Fields::applyToMeta($meta, (string) $v['type'], $params['fields']);
        }
        $data['meta'] = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        try {
            // Tiger_Model_Page::save() is itself transactional (write + version snapshot).
            $id = (new Tiger_Model_Page())->save($data, $pageId);
            $this->_success(['page_id' => $id], 'cms.page.saved', '/cms/page');
        } catch (Throwable $e) {
            // Production shows the caller a generic message, so the log is the only place the cause survives.
            Tiger_Log::error('cms.page.save_failed', ['page_id' => $pageId, 'error' => $e->getMessage()]);
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /** The fields an /api caller may leave out: the editor always posts them, so they carry a default. */
    const SEEDED_FIELDS = ['type', 'format', 'status', 'locale'];

    /**
     * Fill in the fields an /api or MCP caller left out, before the form sees them.
     *
     * The editor always posts type, format, status and locale, but an agent calling `cms/page/save`
     * may not. ZF1's `isValid()` hands a missing element `null`, which overrides the default the form
     * declares, so an omitted `locale` reached the NOT NULL column and the save failed with nothing
     * but "Something went wrong". A NEW page takes the form's declared default; an UPDATE keeps the
     * row's current value, so leaving out `status` can never quietly turn a published page into a
     * draft. Only absent keys are filled: a value the caller sent, blank included, is validated as sent.
     *
     * @param  array          $params the request payload
     * @param  Cms_Form_Page  $form   the form whose declared defaults seed a new page
     * @param  string|null    $pageId the page being updated, or null for a new one
     * @return array                  the payload with each omitted field filled
     */
    protected function _seedOmitted(array $params, $form, $pageId): array
    {
        $existing = $pageId ? (new Tiger_Model_Page())->findById($pageId) : null;
        foreach (self::SEEDED_FIELDS as $field) {
            if (array_key_exists($field, $params)) { continue; }
            $params[$field] = $existing ? $existing->{$field} : $form->getElement($field)->getValue();
        }
        return $params;
    }

    /**
     * Save a page's visual-builder design. The full-screen GrapesJS builder posts the
     * rendered HTML + CSS plus its lossless project JSON. We store a self-contained
     * `<style>` + markup body (format=builder, `<script>` stripped so it stays a SAFE
     * format) and keep the project JSON in `meta.builder` so reopening the canvas is
     * lossless. Page metadata (title/slug/status) is edited in the normal page editor —
     * this touches the design only, on an existing row.
     *
     * @param  array $params the builder payload (`page_id`, `html`, `css`, `project`)
     * @apiRequest Cms_Form_PageDesign
     * @apiParam string page_id required The page whose design is saved.
     * @apiParam string html The rendered builder markup (script tags are stripped).
     * @apiParam string css The builder's CSS, stored as a style block ahead of the markup.
     * @apiParam string layout_key For a partial, the layout it previews against. Empty clears it; omit to leave it.
     * @return void
     */
    public function saveDesign(array $params): void
    {
        if (!$this->_isAllowed('saveDesign')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Cms_Form_PageDesign();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $pageId = (string) $form->getValue('page_id');

        $model = new Tiger_Model_Page();
        $page  = $model->findById($pageId);
        if (!$page) { $this->_error('core.api.error.general'); return; }

        // Strip <script> — the builder is a SAFE format (tenant-editable), never code. A registered embed
        // line (an SR Anywhere slider, …) becomes its shortcode first, so a pasted one isn't lost.
        $html = Tiger_Cms_Renderer::convertEmbeds((string) ($params['html'] ?? ''));
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        $html = preg_replace('#<script\b[^>]*/?>#i', '', (string) $html);
        $css  = trim((string) ($params['css'] ?? ''));

        $body = ($css !== '' ? "<style>\n{$css}\n</style>\n" : '') . $html;

        // Preserve existing meta (SEO/head); replace only the builder project blob.
        $meta = [];
        if (!empty($page->meta)) {
            $decoded = is_array($page->meta) ? $page->meta : json_decode((string) $page->meta, true);
            if (is_array($decoded)) { $meta = $decoded; }
        }
        // HTML is the SOURCE OF TRUTH: we do NOT persist the GrapesJS project blob (a shadow copy that
        // drifts from the body markup — that drift corrupted widget components). Re-opening the builder
        // re-seeds from the body HTML, and each component re-parses its state from it. Drop any legacy blob.
        unset($meta['builder']);

        // A GrapesJS project can carry lone surrogates / invalid UTF-8 (JS strings), which make a strict
        // json_encode return FALSE — an empty string that fails the meta column's json_valid CHECK
        // (SQLSTATE 23000 / err 4025). Encode defensively (substitute bad bytes) so we never write invalid JSON.
        $metaJson = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($metaJson === false) {
            $metaJson = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        if ($metaJson === false) { $metaJson = '{}'; }

        $save = [
            'body'   => $body,
            'format' => Tiger_Model_Page::FORMAT_BUILDER,
            'meta'   => $metaJson,
        ];
        // Partial editing: the builder's [Layout ▾] picker persists which layout this partial previews
        // against (its layout_key). Only touched when the param is present, so a page save never clears it.
        if (array_key_exists('layout_key', $params)) {
            $lk = trim((string) $params['layout_key']);
            $save['layout_key'] = ($lk !== '') ? $lk : null;
        }

        try {
            $model->save($save, $pageId);
            $this->_success(['page_id' => $pageId], 'cms.page.saved');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Save a builder selection as a reusable BLOCK (a copy-in fragment). The visual builder posts the
     * selected component's HTML (+ its scoped CSS) and a name; we store a type=block page row that the
     * builder then offers in its "My Blocks" palette. Unlike a partial, a block is placed by COPY —
     * dropping it inlines this HTML into a page, detached — so it is a library source only, never
     * resolved at render time. Returns the new block for a live palette add.
     *
     * @param  array $params `name`, `html`, and optional `css`
     * @apiRequest Cms_Form_PageBlock
     * @apiParam string name required The block's name in the palette.
     * @apiParam string html required The block's markup (script tags are stripped).
     * @apiParam string css The block's scoped CSS.
     * @return void
     */
    public function saveBlock(array $params): void
    {
        if (!$this->_isAllowed('saveBlock')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Cms_Form_PageBlock();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        $name = (string) $form->getValue('name');
        if ($name === '') { $this->_error('cms.block.name_required'); return; }

        // Strip <script> — a block is a SAFE (tenant-editable) fragment, never code. Registered embed
        // lines become their shortcodes first (see saveDesign).
        $html = Tiger_Cms_Renderer::convertEmbeds((string) ($params['html'] ?? ''));
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        $html = preg_replace('#<script\b[^>]*/?>#i', '', (string) $html);
        if (trim((string) $html) === '') { $this->_error('cms.block.empty'); return; }
        $css  = trim((string) ($params['css'] ?? ''));
        $body = ($css !== '' ? "<style>\n{$css}\n</style>\n" : '') . $html;

        // A stable, collision-proof handle (blocks aren't referenced by key, but page_key is UNIQUE-ish
        // per the store's conventions, so uniquify against existing block/partial keys).
        $pm  = new Tiger_Model_Page();
        $key = $this->_uniqueKey($pm, $this->_slugify($name) ?: 'block');

        try {
            $id = $pm->save([
                'type'     => Tiger_Model_Page::TYPE_BLOCK,
                'page_key' => $key,
                'slug'     => null,
                'locale'   => 'en',
                'title'    => $name,
                'body'     => $body,
                'format'   => Tiger_Model_Page::FORMAT_BUILDER,
                'status'   => Tiger_Model_Page::STATUS_PUBLISHED,
            ], null);
            $this->_success(['page_id' => $id, 'page_key' => $key, 'label' => $name, 'html' => $body], 'cms.block.saved');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /** A page_key not already taken by an active row — appends -2, -3, … on collision. */
    protected function _uniqueKey(Tiger_Model_Page $pm, string $base): string
    {
        $key = $base;
        for ($i = 2; $i <= 50; $i++) {
            $hit = $pm->getByPageKey($key);
            if (!$hit) { return $key; }
            $key = $base . '-' . $i;
        }
        return $base . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
    }

    /**
     * Soft-delete a page (recoverable — the row is flagged, not dropped).
     *
     * @param  array $params the request payload (`page_id`)
     * @apiRequest Cms_Form_PageId
     * @apiParam string page_id required The page to delete.
     * @return void
     */
    public function delete(array $params): void
    {
        if (!$this->_isAllowed('delete')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new Cms_Form_PageId();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $id = (string) $form->getValue('page_id');

        try {
            (new Tiger_Model_Page())->softDelete(['page_id = ?' => $id]);
            $this->_success(['page_id' => $id], 'cms.page.deleted', '/cms/page');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Restore a page to a prior version (current content is snapshotted first).
     *
     * @param  array $params the request payload (`page_id`, `version`)
     * @apiRequest Cms_Form_PageRestore
     * @apiParam string page_id required The page to restore.
     * @apiParam integer version required The version number to restore (1 or higher).
     * @return void
     */
    public function restore(array $params): void
    {
        if (!$this->_isAllowed('restore')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new Cms_Form_PageRestore();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $id      = (string) $form->getValue('page_id');
        $version = (int) $form->getValue('version');

        try {
            (new Tiger_Model_Page())->restoreVersion($id, $version);
            $this->_success(['page_id' => $id], 'cms.page.restored', '/cms/page/edit/id/' . $id);
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /** lowercase, hyphen-joined, ascii slug (shared by slug + key derivation). */
    protected function _slugify($text): string
    {
        $text = strtolower(trim((string) $text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim((string) $text, '-');
    }
}
