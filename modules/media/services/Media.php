<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Media_Service_Media — the /api service for the Media Library (upload / list / update /
 * delete). Thin + ACL-gated (admin+); the storage and metadata live in the engine
 * (Tiger_Media_Storage, Tiger_Model_Media). See MEDIA.md for the upload pipeline.
 *
 * Uploads are multipart POSTs to /api (module=media, service=media, method=upload) — one
 * file per request so the client can show per-file progress; the file rides in $_FILES.
 * Scan hooks (ClamAV / AI) are P4 and config-gated; here uploads are stored + recorded.
 *
 * @api
 */
class Media_Service_Media extends Tiger_Service_Service
{
    /**
     * Receive one uploaded file: validate -> store -> record. Returns the media row.
     *
     * @param  array $params the upload message ($_FILES carries the file; may set `visibility`)
     * @apiParam file file required The file to store.
     * @apiParam file thumbnail An optional client-made thumbnail image.
     * @apiParam string(public|private) visibility Who may fetch the file; default public.
     * @return void
     */
    public function upload(array $params): void
    {
        if (!$this->_isAllowed('upload')) { $this->_error('core.api.error.not_allowed'); return; }

        $file = isset($_FILES['file']) ? $_FILES['file'] : null;
        if (!$file || !is_uploaded_file((string) $file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            $this->_error('media.error.upload'); return;
        }

        $thumb = (isset($_FILES['thumbnail']) && is_uploaded_file((string) $_FILES['thumbnail']['tmp_name']))
            ? (string) $_FILES['thumbnail']['tmp_name'] : null;

        $out = $this->_ingest((string) $file['tmp_name'], (string) $file['name'], (int) $file['size'], $params, $thumb);
        if (isset($out['error'])) { $this->_error($out['error']); return; }
        $this->_success(['media' => $out['media']], 'media.uploaded');
    }

    /**
     * Download a file from a public URL into the library — the agent's upload path (TIGER-579).
     *
     * An agent working in a browser, or holding only a Bearer token, has no way to put a local file into
     * a multipart `upload`. This takes a URL instead: the server downloads it and runs it through the
     * same pipeline as `upload` — the size cap, the type allow-list, the MIME sniff, scanning, the org's
     * storage key, variants — and returns the same `{media}` envelope. The fetch itself refuses anything
     * that is not a public http(s) address on port 80/443 (loopback, private, link-local and the cloud
     * metadata service included), re-checks every redirect, pins the connection to the checked address,
     * and stops the download the moment it passes the size cap (`Tiger_Media_Fetch`).
     *
     * Retry-safe: the same bytes already in this org's library come back as that row with
     * `existing: true`, not a second copy.
     *
     * Send `urls` (up to 10) instead of `url` to fetch several in one call; the reply is then
     * `{items: [{url, result, media | message}]}`, one per URL, in order.
     *
     * @param  array $params `url` or `urls[]`, optional `visibility`
     * @apiRequest Media_Form_Fetch
     * @apiParam string url An absolute http(s) URL to download.
     * @apiParam array urls Up to 10 URLs to download in one call (instead of `url`).
     * @apiParam string(public|private) visibility Who may fetch the stored file; default public.
     * @return void
     */
    public function fetchUrl(array $params): void
    {
        if (!$this->_isAllowed('fetchUrl')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new Media_Form_Fetch();   // downloads + stores a file — CSRF like every media write
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        if (isset($params['urls'])) {
            $urls = array_values(array_filter(array_map('strval', (array) $params['urls']),
                static function ($u) { return trim($u) !== ''; }));
            if (!$urls) { $this->_error('media.error.fetch_url'); return; }
            if (count($urls) > self::FETCH_BATCH_MAX) { $this->_error('media.error.fetch_batch'); return; }

            $items = [];
            $ok    = 0;
            foreach ($urls as $url) {
                $out = $this->_fetchOne(trim($url), $params);
                if (isset($out['error'])) {
                    $items[] = ['url' => $url, 'result' => 0, 'message' => $this->_translate($out['error'])];
                } else {
                    $ok++;
                    $items[] = ['url' => $url, 'result' => 1, 'media' => $out['media'], 'existing' => $out['existing']];
                }
            }
            if ($ok === 0) { $this->_error('media.error.fetch_none', ['items' => $items]); return; }
            $this->_success(['items' => $items], 'media.fetched');
            return;
        }

        $url = trim((string) ($params['url'] ?? ''));
        if ($url === '') { $this->_error('media.error.fetch_url'); return; }
        $out = $this->_fetchOne($url, $params);
        if (isset($out['error'])) { $this->_error($out['error']); return; }
        $this->_success(['media' => $out['media'], 'existing' => $out['existing']], 'media.fetched');
    }

    /** Most URLs one fetchUrl call takes — each is a download of up to the size cap. */
    const FETCH_BATCH_MAX = 10;

    /** Fetch reasons (Tiger_Media_Fetch) → the message key the caller sees. */
    const FETCH_ERRORS = [
        'url'       => 'media.error.fetch_url',
        'blocked'   => 'media.error.fetch_blocked',
        'dns'       => 'media.error.fetch_dns',
        'redirects' => 'media.error.fetch_redirects',
        'too_large' => 'media.error.too_large',
        'http'      => 'media.error.fetch_http',
        'network'   => 'media.error.fetch_network',
    ];

    /** A sniffed MIME type → the extension to store it under, when the URL's own name has none usable. */
    const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'image/avif' => 'avif', 'image/svg+xml' => 'svg', 'image/bmp' => 'bmp', 'image/tiff' => 'tif',
        'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/webm' => 'webm',
        'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg', 'audio/wav' => 'wav', 'application/zip' => 'zip',
    ];

    /**
     * Download one URL and ingest it.
     *
     * @return array ['media' => presented row, 'existing' => bool] or ['error' => message key]
     */
    protected function _fetchOne(string $url, array $params): array
    {
        $got = $this->_fetcher()->fetch($url);
        if (empty($got['ok'])) {
            return ['error' => self::FETCH_ERRORS[$got['error'] ?? ''] ?? 'media.error.fetch_network'];
        }

        $tmp = (string) $got['path'];
        try {
            // Name the file: the URL's (or Content-Disposition's) name when its extension is allowed, else
            // the base name plus the extension of what the bytes actually are (a `photo.php?id=3` that
            // serves a JPEG is stored as `photo.jpg`; one that serves HTML is refused as a type).
            $name = (string) $got['filename'];
            $ext  = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            if ($ext === '' || !Tiger_Model_Media::classify($ext)['allowed']) {
                $sniffed = self::MIME_EXTENSIONS[$this->_mime($tmp, $ext)] ?? '';
                if ($sniffed === '') { return ['error' => 'media.error.type']; }
                $base = (string) pathinfo($name, PATHINFO_FILENAME);
                $name = ($base !== '' ? $base : 'download') . '.' . $sniffed;
            }

            // Retry-safe: the same bytes already in this org's library → that row, not a duplicate.
            $checksum = @hash_file('sha256', $tmp) ?: '';
            if ($checksum !== '') {
                $existing = (new Tiger_Model_Media())->getByChecksum($checksum, $this->_orgId());
                if ($existing) { return ['media' => $this->_present($existing), 'existing' => true]; }
            }

            $out = $this->_ingest($tmp, $name, (int) $got['size'], $params, null);
            if (isset($out['error'])) { return $out; }
            return ['media' => $out['media'], 'existing' => false];
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * The downloader (a seam: tests substitute one that never touches the network).
     *
     * @return Tiger_Media_Fetch
     */
    protected function _fetcher()
    {
        return new Tiger_Media_Fetch($this->_cfgInt('max_upload', 52428800));
    }

    /** A message key in the caller's language (for per-item batch results). */
    protected function _translate(string $key): string
    {
        try {
            return Zend_Registry::isRegistered('Zend_Translate')
                ? (string) Zend_Registry::get('Zend_Translate')->translate($key) : $key;
        } catch (Throwable $e) {
            return $key;
        }
    }

    /**
     * The one store pipeline behind `upload` and `fetchUrl`: size cap → type allow-list → MIME sniff →
     * scan → storage key → put → row → variants. The caller owns `$path` (and deletes a temp file).
     *
     * @param  string      $path     the file on disk
     * @param  string      $original its original name (drives the extension, the title and the key)
     * @param  int         $size     its size in bytes
     * @param  array       $params   the message (`visibility`)
     * @param  string|null $thumb    a client-made thumbnail on disk (upload's no-GD fallback)
     * @return array       ['media' => presented row] or ['error' => message key]
     */
    protected function _ingest(string $path, string $original, int $size, array $params, ?string $thumb): array
    {
        $tmp = $path;
        $ext = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));

        $max = $this->_cfgInt('max_upload', 52428800);
        if ($size > $max) { return ['error' => 'media.error.too_large']; }

        $class = Tiger_Model_Media::classify($ext);
        if (!$class['allowed']) { return ['error' => 'media.error.type']; }

        $mime = $this->_mime($tmp, $ext);

        // Optional pre-store scanning (ClamAV virus + AI image review) — config-gated, off
        // by default. Infected / over-threshold rejects the file; nothing is stored.
        $scan       = (new Tiger_Media_Scan())->preStore($tmp, $mime, $class['kind']);
        if (!$scan['ok']) { return ['error' => $scan['message']]; }
        $scanStatus = $scan['status'];
        $scanMeta   = $scan['meta'] ?: null;

        $visibility = (($params['visibility'] ?? 'public') === Tiger_Model_Media::VISIBILITY_PRIVATE)
            ? Tiger_Model_Media::VISIBILITY_PRIVATE : Tiger_Model_Media::VISIBILITY_PUBLIC;

        // Video AI review is async: hold it private + in_review until a webhook approves it.
        if ($class['kind'] === Tiger_Model_Media::KIND_VIDEO && (new Tiger_Media_Scan())->videoReview()) {
            $visibility = Tiger_Model_Media::VISIBILITY_PRIVATE;
            $scanStatus = Tiger_Model_Media::SCAN_IN_REVIEW;
        }

        // Tenant-namespaced storage key: <org>/<kind>/<base>.<ext>. The base is a random hex when
        // this org obfuscates files of this visibility, else a slugified original filename + a short
        // random suffix (readable/SEO URL, still collision-safe). Keyed by the IMMUTABLE org_id — a
        // slug can be renamed, which would orphan stored files. (Adapter prepends the visibility root.)
        $org       = preg_replace('/[^a-zA-Z0-9-]/', '', $this->_orgId()) ?: '_shared';
        $folder    = Tiger_Model_Media::kindFolder($class['kind']);
        $obfuscate = Tiger_Model_Media::obfuscateEnabled($visibility, $this->_orgId());
        $key       = $org . '/' . $folder . '/'
                   . Tiger_Model_Media::storageBase($original, $obfuscate) . ($ext !== '' ? '.' . $ext : '');
        $disk   = Tiger_Media_Storage::defaultDisk();

        try {
            Tiger_Media_Storage::disk($disk)->put($key, $tmp, $visibility, $mime);
        } catch (Throwable $e) {
            return ['error' => APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general'];
        }

        $dims = ($class['kind'] === Tiger_Model_Media::KIND_IMAGE) ? @getimagesize($tmp) : false;

        $model = new Tiger_Model_Media();
        try {
            $id = $model->insert([
                'org_id'      => $this->_orgId(),
                'locale'      => '',
                'disk'        => $disk,
                'storage_key' => $key,
                'visibility'  => $visibility,
                'kind'        => $class['kind'],
                'mime_type'   => $mime,
                'extension'   => $ext,
                'file_size'   => $size,
                'checksum'    => @hash_file('sha256', $tmp) ?: null,
                'width'       => $dims ? (int) $dims[0] : null,
                'height'      => $dims ? (int) $dims[1] : null,
                'filename'    => $original,
                'title'       => (string) pathinfo($original, PATHINFO_FILENAME),
                'scan_status' => $scanStatus,
                'scan_meta'   => $scanMeta ? json_encode($scanMeta) : null,
            ]);
        } catch (Throwable $e) {
            Tiger_Media_Storage::disk($disk)->delete($key, $visibility);   // don't orphan the bytes
            return ['error' => APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general'];
        }

        // Variants: server-side (GD) when available + enabled, else a browser-made thumbnail.
        // Failure here is non-fatal — the original is safe.
        try {
            $media = $model->findById($id)->toArray();
            if (Tiger_Media_Image::supports($mime) && $this->_serverEnabled()) {
                $this->_makeServerVariants($model, $id, $media, $tmp, $mime);
            } elseif ($thumb !== null) {
                $this->_storeThumbnail($model, $id, $media, $thumb);
            }
        } catch (Throwable $e) {
            // keep the file; variants are best-effort
        }

        return ['media' => $this->_present($model->findById($id))];
    }

    /**
     * DataTables source for the Library grid (thumbnails + metadata).
     *
     * @param  array $params the DataTables request (draw/start/length/search/order) plus a `kind` filter
     * @apiRequest datatable
     * @apiParam string(image|document|pdf|video|audio|archive|other) kind Only media of this kind.
     * @apiParam string sources Comma list of `uploads` and/or module slugs to include; `none` for nothing; empty for everything.
     * @return void
     */
    public function datatable(array $params): void
    {
        if (!$this->_isAllowed('datatable')) { $this->_error('core.api.error.not_allowed'); return; }

        $dt   = $this->_dtParams($params);
        $kinds = [Tiger_Model_Media::KIND_IMAGE, Tiger_Model_Media::KIND_DOCUMENT, Tiger_Model_Media::KIND_PDF,
                  Tiger_Model_Media::KIND_VIDEO, Tiger_Model_Media::KIND_AUDIO, Tiger_Model_Media::KIND_ARCHIVE, Tiger_Model_Media::KIND_OTHER];
        $kindFilter = in_array(($params['kind'] ?? ''), $kinds, true) ? (string) $params['kind'] : '';

        // Source filter (the dropdown): '' / absent = everything; a comma list of 'uploads' + module
        // slugs = only those; 'none' = nothing checked. Uploads are all-or-nothing (managed rows carry
        // no source); static entries filter by their owning module.
        $srcRaw = trim((string) ($params['sources'] ?? ''));
        $srcSet = $srcRaw !== '' ? array_flip(array_filter(array_map('trim', explode(',', $srcRaw)))) : null;
        $includeUploads = ($srcSet === null) || isset($srcSet['uploads']);

        // Static (module-shipped) media are always images, so they merge in only for image browsing.
        // They lead the feed (a starter palette); managed rows fill the rest of the page. Because the
        // static set is discovered (never inserted), pagination is a simple two-segment slice.
        $allStatic = ($kindFilter === '' || $kindFilter === Tiger_Model_Media::KIND_IMAGE) ? Tiger_Media_Manifest::entries() : [];
        if ($srcSet !== null) {
            $allStatic = array_values(array_filter($allStatic, static function ($e) use ($srcSet) { return isset($srcSet[$e['module']]); }));
        }
        $needle = strtolower(trim((string) $dt['search']));
        $static = ($needle === '') ? $allStatic : array_values(array_filter($allStatic, static function ($e) use ($needle) {
            return strpos(strtolower($e['filename']), $needle) !== false || strpos(strtolower($e['moduleName']), $needle) !== false;
        }));
        $sAll = count($allStatic);
        $sFil = count($static);

        $staticSlice = array_slice($static, (int) $dt['start'], (int) $dt['length']);
        $need        = $includeUploads ? ((int) $dt['length'] - count($staticSlice)) : 0;
        $managedOff  = max(0, (int) $dt['start'] - $sFil);

        // datatable() always returns total+filtered (separate COUNTs), so we always get the managed totals
        // even on a page that's entirely static (we just discard the one row we had to ask for). Skip it
        // entirely when Uploads is filtered out.
        $data = $includeUploads
            ? (new Tiger_Model_Media())->datatable([
                'org_scope' => $this->_orgScope(),   // the caller's READ scope — never a caller-supplied value
                'search'   => $dt['search'],
                'kind'     => $kindFilter,
                'orderCol' => isset($dt['order'][0]) ? $dt['order'][0]['column'] : -1,
                'orderDir' => isset($dt['order'][0]) ? $dt['order'][0]['dir'] : '',
                'offset'   => $managedOff,
                'limit'    => max(1, $need),
            ])
            : ['rows' => [], 'total' => 0, 'filtered' => 0];

        $canDelete = $this->_isAllowed('delete');
        $rows = [];
        foreach ($staticSlice as $e) { $rows[] = $this->_presentStatic($e); }
        if ($need > 0) {
            $taken = 0;
            foreach ($data['rows'] as $r) {
                if ($taken >= $need) { break; }
                $rows[] = $this->_present($r) + ['can_delete' => $canDelete, 'is_static' => false];
                $taken++;
            }
        }
        $this->_dtResponse($dt['draw'], $sAll + (int) $data['total'], $sFil + (int) $data['filtered'], $rows);
        // The write token rides the grid read (TIGER-528): the shared media picker opens on pages owned by
        // other modules, which render their OWN token, so it takes the media salt's token from here — the
        // same per-view hand-off Comment_Service_Comment::list uses. A cross-site page cannot read this reply.
        $this->_response->data['csrf'] = $this->_csrfToken();
    }

    /**
     * A CSRF token for the media write salt, armed in this session; '' where there is no session to arm
     * (a stateless Bearer call, which the CSRF check does not apply to). Reuses a live token so a second
     * fetch never invalidates one a page is already holding.
     *
     * @return string
     */
    protected function _csrfToken(): string
    {
        try {
            $el = (new Media_Form_Item())->getElement('_csrf');
            if (!$el) { return ''; }
            $live = (string) ($el->getSession()->hash ?? '');
            if ($live !== '') { return $live; }
            $el->initCsrfToken();
            return (string) $el->getHash();
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Copy a static (module/theme-shipped) image into managed media — an ordinary `media` row the admin
     * then owns (durable, editable, survives the source module's deactivation). Idempotent: the same bytes
     * already copied by this org return the existing row instead of a duplicate.
     *
     * @param  array $params must carry `media_id` = a static entry id (`static:<slug>:<relpath>`)
     * @apiRequest Media_Form_Item
     * @apiParam string media_id required A static entry id (`static:<slug>:<relpath>`).
     * @apiParam string ref Alias for media_id.
     * @return void
     */
    public function copyToLibrary(array $params): void
    {
        if (!$this->_isAllowed('copyToLibrary')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new Media_Form_Item();   // writes a file + a row — CSRF (TIGER-528)
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        $src = Tiger_Media_Manifest::file((string) ($params['media_id'] ?? $params['ref'] ?? ''));
        if ($src === '') { $this->_error('media.error.static_missing'); return; }

        $original = basename($src);
        $ext      = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
        $class    = Tiger_Model_Media::classify($ext);
        if (!$class['allowed']) { $this->_error('media.error.type'); return; }

        $checksum = @hash_file('sha256', $src) ?: null;
        $model    = new Tiger_Model_Media();

        // Idempotent: same bytes already in THIS org's library -> return it, don't duplicate the file.
        if ($checksum) {
            $existing = $model->getByChecksum($checksum, $this->_orgId());
            if ($existing) {
                $this->_success(['media' => $this->_present($existing), 'existing' => true], 'media.copied');
                return;
            }
        }

        $mime       = $this->_mime($src, $ext);
        $visibility = Tiger_Model_Media::VISIBILITY_PUBLIC;
        $org        = preg_replace('/[^a-zA-Z0-9-]/', '', $this->_orgId()) ?: '_shared';
        $folder     = Tiger_Model_Media::kindFolder($class['kind']);
        $obfuscate  = Tiger_Model_Media::obfuscateEnabled($visibility, $this->_orgId());
        $key        = $org . '/' . $folder . '/'
                    . Tiger_Model_Media::storageBase($original, $obfuscate) . ($ext !== '' ? '.' . $ext : '');
        $disk       = Tiger_Media_Storage::defaultDisk();

        try {
            Tiger_Media_Storage::disk($disk)->put($key, $src, $visibility, $mime);
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general'); return;
        }

        $dims = ($class['kind'] === Tiger_Model_Media::KIND_IMAGE) ? @getimagesize($src) : false;
        try {
            $id = $model->insert([
                'org_id'      => $this->_orgId(),
                'locale'      => '',
                'disk'        => $disk,
                'storage_key' => $key,
                'visibility'  => $visibility,
                'kind'        => $class['kind'],
                'mime_type'   => $mime,
                'extension'   => $ext,
                'file_size'   => (int) @filesize($src),
                'checksum'    => $checksum,
                'width'       => $dims ? (int) $dims[0] : null,
                'height'      => $dims ? (int) $dims[1] : null,
                'filename'    => $original,
                'title'       => (string) pathinfo($original, PATHINFO_FILENAME),
            ]);
        } catch (Throwable $e) {
            Tiger_Media_Storage::disk($disk)->delete($key, $visibility);   // don't orphan the bytes
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general'); return;
        }

        try {   // variants best-effort, same as upload()
            $media = $model->findById($id)->toArray();
            if (Tiger_Media_Image::supports($mime) && $this->_serverEnabled()) {
                $this->_makeServerVariants($model, $id, $media, $src, $mime);
            }
        } catch (Throwable $e) {}

        $this->_success(['media' => $this->_present($model->findById($id))], 'media.copied');
    }

    /** Shape a discovered static (module-shipped) media entry as a read-only, copyable Library row. */
    protected function _presentStatic(array $e)
    {
        return [
            'media_id'    => $e['id'],
            'kind'        => Tiger_Model_Media::KIND_IMAGE,
            'mime_type'   => '',
            'extension'   => $e['ext'],
            'file_size'   => (int) ($e['size'] ?? 0),
            'filename'    => $e['filename'],
            'title'       => $e['title'] !== '' ? $e['title'] : (string) pathinfo($e['filename'], PATHINFO_FILENAME),
            'caption'     => null,
            'alt_text'    => $e['alt'] !== '' ? $e['alt'] : null,
            'description' => null,
            'visibility'  => Tiger_Model_Media::VISIBILITY_PUBLIC,
            'width'       => !empty($e['w']) ? (int) $e['w'] : null,
            'height'      => !empty($e['h']) ? (int) $e['h'] : null,
            'scan_status' => null,
            'url'         => $e['url'],
            'thumb'       => $e['url'],
            'small'       => $e['url'],
            'medium'      => $e['url'],
            'large'       => $e['url'],
            'is_static'   => true,
            'can_copy'    => true,
            'can_delete'  => false,
            'source_name' => $e['moduleName'],
            'in_library'  => false,
        ];
    }

    /**
     * Edit editorial fields (title / caption / alt / visibility).
     *
     * @param  array $params must carry `media_id`; optional `title`/`caption`/`alt_text`/`visibility`
     * @apiRequest Media_Form_Update
     * @apiParam string media_id required The media item to edit.
     * @apiParam string title Title.
     * @apiParam string caption Caption.
     * @apiParam string alt_text Alt text for images.
     * @apiParam string description Description.
     * @apiParam string(public|private) visibility Who may fetch the file.
     * @return void
     */
    public function update(array $params): void
    {
        if (!$this->_isAllowed('update')) { $this->_error('core.api.error.not_allowed'); return; }
        // A partial update: isValidPartial() checks only the keys sent, so seed the token first or a
        // request that simply omits `_csrf` would skip the check (AGENTS.md, TIGER-528). '' not null.
        $params['_csrf'] = !empty($params['_csrf']) ? $params['_csrf'] : '';
        $form = new Media_Form_Update();
        if (!$form->isValidPartial($params)) { $this->_formErrors($form); return; }
        $id = (string) ($params['media_id'] ?? '');
        $model = new Tiger_Model_Media();
        // Ownership, not just role: the ACL says this caller is an admin, not that this row is theirs.
        if (!$this->_ownedMedia($id)) { $this->_error('core.api.error.general'); return; }

        $data = [];
        foreach (['title', 'caption', 'alt_text', 'description'] as $f) {
            if (array_key_exists($f, $params)) { $data[$f] = trim((string) $params[$f]); }
        }
        if (isset($params['visibility'])) {
            $data['visibility'] = ($params['visibility'] === Tiger_Model_Media::VISIBILITY_PRIVATE)
                ? Tiger_Model_Media::VISIBILITY_PRIVATE : Tiger_Model_Media::VISIBILITY_PUBLIC;
        }
        if (!$data) { $this->_error('core.api.error.general'); return; }

        try {
            $model->update($data, $model->getAdapter()->quoteInto('media_id = ?', $id));
            $this->_success(['media' => $this->_present($model->findById($id))], 'media.saved');
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
        }
    }

    /**
     * Soft-delete the row AND remove the stored bytes (+ variants).
     *
     * @param  array $params must carry `media_id`
     * @apiRequest Media_Form_Item
     * @apiParam string media_id required The media item to delete.
     * @return void
     */
    public function delete(array $params): void
    {
        if (!$this->_isAllowed('delete')) { $this->_error('core.api.error.not_allowed'); return; }
        $form = new Media_Form_Item();   // destroys stored bytes — CSRF (TIGER-528)
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }
        $id  = (string) ($params['media_id'] ?? '');
        $model = new Tiger_Model_Media();
        // Ownership FIRST — below this point the stored bytes are destroyed, which is not undoable by
        // the soft delete that follows it.
        $row = $this->_ownedMedia($id);
        if (!$row) { $this->_error('core.api.error.general'); return; }
        $media = $row->toArray();

        try {
            $adapter = Tiger_Media_Storage::disk($media['disk']);
            $adapter->delete($media['storage_key'], $media['visibility']);
            foreach ($model->variants($media) as $v) {
                if (!empty($v['key'])) { $adapter->delete($v['key'], $media['visibility']); }
            }
        } catch (Throwable $e) {
            // bytes may already be gone — proceed to soft-delete the row regardless
        }
        $model->softDelete($model->getAdapter()->quoteInto('media_id = ?', $id));
        $this->_success(['media_id' => $id], 'media.deleted');
    }

    /** Generate + store the configured image variants (GD) and record the variants JSON. */
    protected function _makeServerVariants(Tiger_Model_Media $model, $id, array $media, $sourcePath, $mime)
    {
        $variants = Tiger_Media_Image::variants($sourcePath, $mime, $this->_presets(), $this->_quality());
        if (!$variants) {
            return;
        }
        $adapter = Tiger_Media_Storage::disk($media['disk']);
        $stored  = [];
        foreach ($variants as $name => $v) {
            $key = $this->_variantKey($media['storage_key'], $name, (string) $media['extension']);
            try {
                $adapter->put($key, $v['path'], $media['visibility'], $v['mime']);
                $stored[$name] = ['key' => $key, 'w' => $v['width'], 'h' => $v['height']];
            } catch (Throwable $e) {
                // skip this variant
            }
            @unlink($v['path']);
        }
        if ($stored) {
            $model->update(['variants' => json_encode($stored)], $model->getAdapter()->quoteInto('media_id = ?', $id));
        }
    }

    /** Store a browser-generated thumbnail as the single 'thumbnail' variant (no-GD fallback). */
    protected function _storeThumbnail(Tiger_Model_Media $model, $id, array $media, $thumbPath)
    {
        $info = @getimagesize($thumbPath);
        $key  = $this->_variantKey($media['storage_key'], 'thumbnail', 'jpg');
        Tiger_Media_Storage::disk($media['disk'])->put($key, $thumbPath, $media['visibility'], 'image/jpeg');
        $entry = ['key' => $key, 'w' => $info ? (int) $info[0] : null, 'h' => $info ? (int) $info[1] : null];
        $model->update(
            ['variants' => json_encode(['thumbnail' => $entry])],
            $model->getAdapter()->quoteInto('media_id = ?', $id)
        );
    }

    /** Variant storage key: `<base>.<preset>.<ext>` alongside the original. */
    protected function _variantKey($storageKey, $preset, $ext)
    {
        $base = preg_replace('/\.[^.\/]+$/', '', (string) $storageKey);
        return $base . '.' . $preset . '.' . ($ext !== '' ? strtolower($ext) : 'img');
    }

    /** Configured presets as [name => longest-edge px], only the positive ones. */
    protected function _presets()
    {
        $node = $this->_variantsCfg();
        $out  = [];
        foreach (['thumbnail', 'small', 'medium', 'large'] as $p) {
            $v = $node ? (int) $node->get($p) : 0;
            if ($v > 0) { $out[$p] = $v; }
        }
        return $out;
    }

    /** JPEG/WebP quality (default 90). */
    protected function _quality()
    {
        $node = $this->_variantsCfg();
        $q = $node ? (int) $node->get('quality') : 0;
        return $q > 0 ? $q : 90;
    }

    /** Use GD server-side when available? (media.variants.server; default on.) */
    protected function _serverEnabled()
    {
        $node = $this->_variantsCfg();
        if (!$node) { return true; }
        $s = $node->get('server');
        return ($s === null) ? true : ((int) $s !== 0);
    }

    protected function _variantsCfg()
    {
        $cfg = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        return ($cfg && $cfg->get('media') && $cfg->media->get('variants')) ? $cfg->media->variants : null;
    }

    /** Shape a media row for the client (adds URLs; hides storage internals). */
    protected function _present($row)
    {
        $m = is_array($row) ? $row : $row->toArray();
        $model = new Tiger_Model_Media();
        return [
            'media_id'   => $m['media_id'],
            'kind'       => $m['kind'],
            'mime_type'  => $m['mime_type'],
            'extension'  => $m['extension'],
            'file_size'  => (int) $m['file_size'],
            'filename'   => $m['filename'],
            'title'      => $m['title'],
            'caption'    => $m['caption'] ?? null,
            'alt_text'   => $m['alt_text'] ?? null,
            'description'=> $m['description'] ?? null,
            'visibility' => $m['visibility'],
            'width'      => isset($m['width']) ? (int) $m['width'] : null,
            'height'     => isset($m['height']) ? (int) $m['height'] : null,
            'scan_status'=> $m['scan_status'] ?? null,
            'url'        => $model->url($m),
            'thumb'      => $model->thumbUrl($m),
            // Per-size sources (each falls back to the original when that variant wasn't made).
            'small'      => $model->url($m, 'small'),
            'medium'     => $model->url($m, 'medium'),
            'large'      => $model->url($m, 'large'),   // also the lightbox source
        ];
    }

    /**
     * A media row the caller is entitled to act on, or null.
     *
     * `update()` and `delete()` used to take a `media_id` and act on whatever `findById()` returned,
     * with no ownership test at all — so an admin in org A could modify or delete org B's media, and
     * delete destroys the stored bytes before soft-deleting the row (TIGER-64). The ACL granted the
     * admin ROLE; it said nothing about the target row.
     *
     * The test is the caller's READ SCOPE (`_inOrgScope`), not "is this my org" — an app-wide role
     * administers every org (ACL.md §1a), so comparing against the caller's own org would let that
     * role LIST a row it is then refused permission to edit. Global rows (`org_id = ''`, e.g.
     * module-shipped media) stay reachable for everyone, as elsewhere in the library.
     *
     * @param  string $id media_id
     * @return Zend_Db_Table_Row_Abstract|null
     */
    protected function _ownedMedia($id)
    {
        if ((string) $id === '') { return null; }
        $row = (new Tiger_Model_Media())->findById((string) $id);
        if (!$row) { return null; }

        return $this->_inOrgScope((string) $row->org_id) ? $row : null;
    }

    /** Best-effort MIME from the file (finfo), falling back to the extension map. */
    protected function _mime($tmp, $ext)
    {
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $m  = $fi ? finfo_file($fi, $tmp) : false;
            // No finfo_close(): finfo is an object since PHP 8.1 (freed on GC), and finfo_close() is
            // deprecated in 8.5.
            if ($m) { return (string) $m; }
        }
        return 'application/octet-stream';
    }

    protected function _cfgInt($key, $default)
    {
        $cfg = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        $media = $cfg ? $cfg->get('media') : null;
        return ($media && $media->get($key) !== null) ? (int) $media->get($key) : $default;
    }
}
