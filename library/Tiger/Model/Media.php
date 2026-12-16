<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Media — the file store's metadata (see migration 0018 + MEDIA.md).
 *
 * The bytes live behind a Tiger_Media_Storage adapter (by `disk` + `storage_key`); this
 * model is the queryable metadata gateway: it classifies uploads by kind, owns the library
 * query, and resolves URLs (a public object's direct/CDN URL, else the ACL-checked streamer
 * route). Variants (thumbnails, previews) are a JSON map of derivative keys.
 *
 * @api
 */
class Tiger_Model_Media extends Tiger_Model_Table
{
    protected $_name    = 'media';
    protected $_primary = 'media_id';

    const KIND_IMAGE    = 'image';
    const KIND_DOCUMENT = 'document';
    const KIND_PDF      = 'pdf';
    const KIND_VIDEO    = 'video';
    const KIND_AUDIO    = 'audio';
    const KIND_ARCHIVE  = 'archive';
    const KIND_OTHER    = 'other';

    /** Storage sub-folder per kind (tenant path grouping) — see kindFolder(). */
    const KIND_FOLDERS = [
        self::KIND_IMAGE    => 'images',
        self::KIND_VIDEO    => 'videos',
        self::KIND_AUDIO    => 'audio',
        self::KIND_PDF      => 'docs',
        self::KIND_DOCUMENT => 'docs',
        self::KIND_ARCHIVE  => 'files',
        self::KIND_OTHER    => 'files',
    ];

    const VISIBILITY_PUBLIC  = 'public';
    const VISIBILITY_PRIVATE = 'private';

    // Filename obfuscation (config, org-scoped). '1' = random storage key; '0' = readable slug.
    // Default: private obfuscated, public readable (obfuscateDefault()).
    const CFG_OBFUSCATE = 'tiger.media.obfuscate.';   // + 'public' | 'private'

    const SCAN_SKIPPED   = 'skipped';
    const SCAN_PENDING   = 'pending';
    const SCAN_CLEAN     = 'clean';
    const SCAN_INFECTED  = 'infected';
    const SCAN_REJECTED  = 'rejected';
    const SCAN_IN_REVIEW = 'in_review';
    const SCAN_APPROVED  = 'approved';

    /**
     * The config scope for a tenant's media settings: per-org when the identity acts in an org,
     * else global (single-tenant / org-less install).
     *
     * @param  string $orgId the acting org id ('' = global)
     * @return array [scope, scopeId]
     */
    public static function settingScope($orgId)
    {
        return ($orgId !== '' && $orgId !== null)
            ? [Tiger_Model_Config::SCOPE_ORG, (string) $orgId]
            : [Tiger_Model_Config::SCOPE_GLOBAL, ''];
    }

    /**
     * Default obfuscation when nothing is stored: private files are obfuscated (random key, no
     * info leak), public files are readable (SEO / shareable).
     *
     * @param  string $visibility 'public' | 'private'
     * @return bool true = obfuscate, false = readable slug
     */
    public static function obfuscateDefault($visibility)
    {
        return $visibility === self::VISIBILITY_PRIVATE;
    }

    /**
     * Whether new uploads of this visibility get an obfuscated (random) storage key. Resolves the
     * org config, then the global config, then the built-in default.
     *
     * @param  string $visibility 'public' | 'private'
     * @param  string $orgId      the uploader's org id
     * @return bool
     */
    public static function obfuscateEnabled($visibility, $orgId)
    {
        $key = self::CFG_OBFUSCATE . ($visibility === self::VISIBILITY_PRIVATE ? 'private' : 'public');
        $cfg = new Tiger_Model_Config();
        list($scope, $sid) = self::settingScope($orgId);
        $val = $cfg->get($scope, $sid, $key);
        if ($val === null && $scope !== Tiger_Model_Config::SCOPE_GLOBAL) {
            $val = $cfg->get(Tiger_Model_Config::SCOPE_GLOBAL, '', $key);   // org falls back to global
        }
        if ($val === null) {
            return self::obfuscateDefault($visibility);
        }
        return $val === '1' || $val === 1 || $val === 'true';
    }

    /**
     * The storage-key basename (no folder, no extension) for an upload: a random hex when
     * obfuscated, else a slugified original filename + a short random suffix (readable + unique).
     *
     * @param  string $original  the original upload filename
     * @param  bool   $obfuscate obfuscate (random) or readable
     * @return string the basename
     */
    public static function storageBase($original, $obfuscate)
    {
        $rand = bin2hex(random_bytes(16));
        if ($obfuscate) {
            return $rand;
        }
        $slug = substr(self::slugify((string) pathinfo($original, PATHINFO_FILENAME)), 0, 80);
        return $slug !== '' ? ($slug . '-' . substr($rand, 0, 8)) : $rand;
    }

    /**
     * Slugify to a lowercase, filesystem/URL-safe token ('' if nothing survives).
     *
     * @param  string $s the input
     * @return string the slug
     */
    public static function slugify($s)
    {
        $s = strtolower((string) $s);
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false) { $s = $t; }
        }
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return trim((string) $s, '-');
    }

    /**
     * Was this file stored with an OBFUSCATED key (a bare 32-hex basename)? The storage key is the
     * ground truth — it reflects the obfuscation choice at upload time and never drifts if the
     * setting later changes. Readable keys always carry a `-<8hex>` suffix, so they never collide
     * with this pattern.
     *
     * @param  string $storageKey the media storage key
     * @return bool
     */
    public static function isObfuscatedKey($storageKey)
    {
        $base = (string) pathinfo((string) $storageKey, PATHINFO_FILENAME);
        return $base !== '' && (bool) preg_match('/^[0-9a-f]{32}$/', $base);
    }

    /**
     * The filename to serve in Content-Disposition — obfuscated files download under their random
     * stored name (nothing about the original leaks); readable files download under the original.
     * So the download name follows the same obfuscation as the storage key / URL.
     *
     * @param  array $media the media row (needs storage_key; filename for the readable case)
     * @return string the download filename
     */
    public static function downloadName(array $media)
    {
        $key = (string) ($media['storage_key'] ?? '');
        if (self::isObfuscatedKey($key)) {
            return basename($key);                                   // e.g. 2fbb…e1.jpg
        }
        $name = (string) ($media['filename'] ?? '');
        return $name !== '' ? $name : basename($key);
    }

    /**
     * Classify an upload by extension against the configured allowlists (`media.allow.*`).
     * Returns the kind and whether it's allowed at all. `pdf` is split out of documents so
     * it gets the pdf.js preview path.
     *
     * @param  string $extension the upload's file extension (with or without leading dot)
     * @return array{kind:string, allowed:bool}
     */
    public static function classify($extension)
    {
        $ext = strtolower(ltrim((string) $extension, '.'));
        if ($ext === 'pdf') {
            return ['kind' => self::KIND_PDF, 'allowed' => self::_extAllowed('document', 'pdf')];
        }
        $groups = [
            self::KIND_IMAGE   => 'image',
            self::KIND_VIDEO   => 'video',
            self::KIND_AUDIO   => 'audio',
            self::KIND_ARCHIVE => 'archive',
        ];
        foreach ($groups as $kind => $group) {
            if (self::_extAllowed($group, $ext)) {
                return ['kind' => $kind, 'allowed' => true];
            }
        }
        if (self::_extAllowed('document', $ext)) {
            return ['kind' => self::KIND_DOCUMENT, 'allowed' => true];
        }
        return ['kind' => self::KIND_OTHER, 'allowed' => false];
    }

    /**
     * The storage sub-folder for a kind — groups a tenant's files by type under its org path
     * (`<org>/images/…`, `/videos/…`, `/docs/…`, `/files/…`): pdf+document → docs, archive+other
     * → files. Used to build the storage key; the adapter adds the visibility root (public/ |
     * private/) on top.
     *
     * @param  string $kind a KIND_* constant
     * @return string the storage sub-folder name
     */
    public static function kindFolder($kind)
    {
        return self::KIND_FOLDERS[$kind] ?? 'files';
    }

    /** Is $ext in the `media.allow.<group>` list? */
    protected static function _extAllowed($group, $ext)
    {
        $cfg = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        $allow = ($cfg && $cfg->get('media') && $cfg->media->get('allow')) ? (string) $cfg->media->allow->get($group) : '';
        if ($allow === '') {
            return false;
        }
        return in_array(strtolower($ext), array_map('trim', explode(',', strtolower($allow))), true);
    }

    /** Longest stored folder path (the `folder` column). */
    const FOLDER_MAX_BYTES = 255;

    /** Deepest folder nesting accepted. */
    const FOLDER_MAX_DEPTH = 20;

    /** Longest single folder name. */
    const FOLDER_MAX_SEGMENT = 100;

    /**
     * Normalise a library folder path, or null when it can't be one (TIGER-581).
     *
     * A folder is a `/`-separated path relative to the library root; '' is the root. Backslashes count
     * as separators (a zip made on Windows), leading/trailing/doubled slashes and `.` segments fall away,
     * and each name is trimmed. Refused (null): a `..` segment, a control character, invalid UTF-8, a
     * name over FOLDER_MAX_SEGMENT characters, more than FOLDER_MAX_DEPTH levels, or a result longer than
     * the column. The path is only ever stored and compared — nothing is written to disk under it — so
     * these rules keep it meaningful and displayable rather than guard a filesystem.
     *
     * @param  mixed $folder the caller's folder (or a zip entry's directory)
     * @return string|null the normalised folder ('' = root), or null when it is not a valid one
     */
    public static function normalizeFolder($folder)
    {
        if ($folder === null) { return ''; }
        if (!is_string($folder) && !is_int($folder)) { return null; }
        $folder = (string) $folder;
        if ($folder === '') { return ''; }
        if (!mb_check_encoding($folder, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $folder)) { return null; }

        $out = [];
        foreach (explode('/', str_replace('\\', '/', $folder)) as $seg) {
            $seg = trim($seg);
            if ($seg === '' || $seg === '.') { continue; }
            if ($seg === '..') { return null; }
            if (mb_strlen($seg, 'UTF-8') > self::FOLDER_MAX_SEGMENT) { return null; }
            $out[] = $seg;
        }
        if (count($out) > self::FOLDER_MAX_DEPTH) { return null; }
        $path = implode('/', $out);
        return strlen($path) > self::FOLDER_MAX_BYTES ? null : $path;
    }

    /**
     * Join a base folder and a relative one ('' parts drop out), then normalise.
     *
     * @param  string $base     the folder the caller chose (already normalised)
     * @param  string $relative a path inside it (e.g. a zip entry's directory)
     * @return string|null the combined folder, or null when the result is not a valid one
     */
    public static function joinFolder($base, $relative)
    {
        $rel = self::normalizeFolder($relative);
        if ($rel === null) { return null; }
        return self::normalizeFolder(trim((string) $base . '/' . $rel, '/'));
    }

    /**
     * The folders in a library, with how many live items each holds directly.
     *
     * @param  array<int,string>|null $orgIds the org scope (a service's `_orgScope()`), or null for every org
     * @return array<int,array{folder:string,count:int}> sorted by folder; the root ('') first when it has items
     */
    public function folders(?array $orgIds)
    {
        $db  = $this->getAdapter();
        $sel = $db->select()
            ->from($this->_name, ['folder', 'c' => new Zend_Db_Expr('COUNT(*)')])
            ->where('deleted = ?', 0)
            ->group('folder')
            ->order('folder ASC');
        if ($orgIds !== null) {
            $sel->where('org_id IN (?)', $orgIds ?: ['']);
        }
        $out = [];
        foreach ($db->fetchAll($sel) as $r) {
            $out[] = ['folder' => (string) $r['folder'], 'count' => (int) $r['c']];
        }
        return $out;
    }

    /**
     * Put live items into a folder (a move: only the `folder` label changes; the stored file stays put).
     *
     * @param  array<int,string> $ids    media ids — the caller has already checked each is in its scope
     * @param  string            $folder a normalised folder ('' = root)
     * @return int how many rows changed
     */
    public function moveItems(array $ids, string $folder)
    {
        $ids = array_values(array_filter(array_map('strval', $ids), 'strlen'));
        if (!$ids) { return 0; }
        $db = $this->getAdapter();
        return (int) $this->update(
            ['folder' => $folder],
            [$db->quoteInto('media_id IN (?)', $ids), $db->quoteInto('deleted = ?', 0)]
        );
    }

    /**
     * Every live item in a folder or any folder beneath it — what moving that folder carries along.
     *
     * @param  array<int,string>|null $orgIds the org scope (a service's `_orgScope()`), or null for every org
     * @param  string                 $folder a normalised, non-root folder
     * @return array<int,array{media_id:string,folder:string}>
     */
    public function folderTree(?array $orgIds, string $folder)
    {
        if ($folder === '') { return []; }
        $db   = $this->getAdapter();
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $folder) . '/%';
        $sel  = $db->select()
            ->from($this->_name, ['media_id', 'folder'])
            ->where('deleted = ?', 0)
            ->where('(' . $db->quoteInto('folder = ?', $folder) . ' OR ' . $db->quoteInto('folder LIKE ?', $like) . ')');
        if ($orgIds !== null) {
            $sel->where('org_id IN (?)', $orgIds ?: ['']);
        }
        return $db->fetchAll($sel);
    }

    /**
     * The active media row in an org's library with these exact bytes, or null.
     *
     * Identity is (org, checksum): the same file may legitimately live in two orgs' libraries, so the
     * tenant scope is part of the lookup rather than a filter the caller is trusted to remember.
     *
     * @param  string $checksum sha256 of the file's bytes
     * @param  string $orgId    the owning org
     * @return Zend_Db_Table_Row_Abstract|null the row, or null when this org has no copy
     */
    public function getByChecksum($checksum, $orgId)
    {
        $checksum = (string) $checksum;
        if ($checksum === '') { return null; }
        return $this->fetchRow(
            $this->activeSelect()
                ->where('org_id = ?', (string) $orgId)
                ->where('checksum = ?', $checksum)
                ->limit(1)
        );
    }

    /**
     * How many live media items there are, by kind — the site overview (TIGER-578).
     *
     * @param  array<int,string>|null $orgIds the org scope (a service's `_orgScope()`), or null for every org
     * @return array<string,int> kind => count (only kinds that have rows)
     */
    public function countByKind(?array $orgIds)
    {
        $db  = $this->getAdapter();
        $sel = $db->select()
            ->from($this->_name, ['kind', 'c' => new Zend_Db_Expr('COUNT(*)')])
            ->where('deleted = ?', 0)
            ->group('kind');
        if ($orgIds !== null) {
            $sel->where('org_id IN (?)', $orgIds ?: ['']);
        }
        $out = [];
        foreach ($db->fetchAll($sel) as $r) {
            $out[(string) $r['kind']] = (int) $r['c'];
        }
        return $out;
    }

    /**
     * Full-text search of the media library (the seam behind the Tiger_Search "media" provider).
     *
     * MATCH…AGAINST the ft_media index (filename/title/caption/description), with a LIKE fallback for
     * short terms / an unsynced index. Scope is the SITE's org (`$ctx['orgId']`, else
     * `Tiger_Model_Org::siteOrgId()`) plus the shared `''` tier — another org's media never surfaces,
     * public or not (TIGER-511). Within that: **public + clean** media to everyone; **private + clean**
     * media only to a signed-in member of the site's org (the authenticated org stamped on
     * `Tiger_Model_Table::org()`). Unscanned/infected/rejected/in-review items are never surfaced.
     *
     * @param  string $term the query
     * @param  array  $ctx  Tiger_Search context: orgId (the site), role, locale, limit
     * @param  int    $limit max rows (clamped 1..50)
     * @return array   matching rows (media_id, disk, storage_key, visibility, kind, mime_type, variants,
     *                 filename, title, caption, description, score)
     */
    public function search($term, array $ctx, $limit = 20)
    {
        $term = trim((string) $term);
        if ($term === '') { return []; }
        $db    = $this->getAdapter();
        $limit = max(1, min(50, (int) $limit));
        // The SITE being searched: the caller's ctx, else the current site — never "every org". Media
        // from any other org is out of scope even when public (TIGER-511).
        $siteOrg = (string) ($ctx['orgId'] ?? '');
        if ($siteOrg === '') { $siteOrg = Tiger_Model_Org::siteOrgId(); }
        $scope   = array_values(array_unique([$siteOrg, '']));
        // The VIEWER's org comes from the authenticated identity (the auth layer stamps it; a guest has
        // none) — never from a role name. Private media shows only to a member of the site's own org.
        $viewerOrg = (string) (self::org() ?? '');
        $showPriv  = $viewerOrg !== '' && $viewerOrg === $siteOrg;

        $gate = function (Zend_Db_Select $select) use ($db, $scope, $siteOrg, $showPriv) {
            $select->where('deleted = ?', 0)
                   ->where('org_id IN (?)', $scope)
                   ->where('scan_status IN (?)', [self::SCAN_CLEAN, self::SCAN_APPROVED, self::SCAN_SKIPPED]);
            // Public media is visible to everyone; private only to a signed-in member of the site's org.
            $pub = $db->quoteInto('visibility = ?', self::VISIBILITY_PUBLIC);
            if ($showPriv) {
                $priv = '(' . $db->quoteInto('visibility = ?', self::VISIBILITY_PRIVATE)
                      . ' AND ' . $db->quoteInto('org_id = ?', $siteOrg) . ')';
                $select->where('(' . $pub . ' OR ' . $priv . ')');
            } else {
                $select->where($pub);
            }
            return $select;
        };
        $cols = ['media_id', 'org_id', 'disk', 'storage_key', 'visibility', 'kind', 'mime_type',
                 'variants', 'filename', 'title', 'caption', 'description'];

        // 1) FULLTEXT
        $match = 'MATCH(`filename`,`title`,`caption`,`description`) AGAINST (' . $db->quote($term) . ' IN NATURAL LANGUAGE MODE)';
        $ft = $db->select()->from($this->_name, $cols + ['score' => new Zend_Db_Expr($match)]);
        $gate($ft)->where($match)->order('score DESC')->limit($limit);
        $rows = $db->fetchAll($ft);
        if ($rows) { return $rows; }

        // 2) LIKE fallback across the same text columns.
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
        $lk = $db->select()->from($this->_name, $cols + ['score' => new Zend_Db_Expr('0')]);
        $gate($lk)->where(
            $db->quoteInto('filename LIKE ?', $like) . ' OR ' . $db->quoteInto('title LIKE ?', $like)
            . ' OR ' . $db->quoteInto('caption LIKE ?', $like) . ' OR ' . $db->quoteInto('description LIKE ?', $like)
        )->order('created_at DESC')->limit($limit);
        return $db->fetchAll($lk);
    }

    /**
     * A usable URL for a media item (or one of its variants): the adapter's direct/CDN URL
     * for public objects, else the ACL-checked streamer route. Accepts a row array.
     *
     * @param array       $media   a media row (array)
     * @param string|null $variant a variants key (e.g. 'thumbnail'); null/'original' = the file itself
     * @return string the resolved URL (direct/CDN or streamer route), or '' if none
     */
    public function url(array $media, $variant = null)
    {
        $visibility = (string) ($media['visibility'] ?? self::VISIBILITY_PUBLIC);
        $key        = (string) ($media['storage_key'] ?? '');

        if ($variant !== null && $variant !== 'original') {
            $variants = $this->variants($media);
            if (!empty($variants[$variant]['key'])) {
                $key = (string) $variants[$variant]['key'];
            } else {
                $variant = null;   // no such variant -> fall back to the original
            }
        }
        if ($key === '') {
            return '';
        }

        try {
            $direct = Tiger_Media_Storage::disk($media['disk'] ?? null)->url($key, $visibility);
        } catch (Throwable $e) {
            $direct = '';
        }
        if ($direct !== '') {
            return $direct;
        }
        // Private (or an adapter that can't mint a URL) -> stream through the ACL route
        // (Media_FileController::serveAction; zero-config module path).
        $route = '/media/file/serve/id/' . rawurlencode((string) ($media['media_id'] ?? ''));
        if ($variant !== null && $variant !== 'original') {
            $route .= '/v/' . rawurlencode($variant);
        }
        return $route;
    }

    /**
     * Decode the variants JSON to an array.
     *
     * @param  array $media a media row (array)
     * @return array the variants map (derivative key => descriptor)
     */
    public function variants(array $media)
    {
        $v = $media['variants'] ?? null;
        if (is_array($v)) {
            return $v;
        }
        return $v ? (array) json_decode((string) $v, true) : [];
    }

    /**
     * The best display URL for a thumbnail-sized preview (thumbnail variant, else original).
     *
     * @param  array $media a media row (array)
     * @return string the thumbnail (or original) URL
     */
    public function thumbUrl(array $media)
    {
        $variants = $this->variants($media);
        return isset($variants['thumbnail']) ? $this->url($media, 'thumbnail') : $this->url($media);
    }

    /**
     * DataTables source for the Media Library: kind filter, search across filename/title/
     * caption, sort, paginate. Query lives here; the service formats + ACL-gates.
     *
     * @param  array $opts query options (search, kind, limit, offset, orderCol, orderDir)
     * @return array{total:int,filtered:int,rows:array}
     */
    /**
     * The org ids a listing reads under, from the caller's options — or null for every org.
     *
     * Accepts `org_scope` (an array of org ids, or null for app-wide) as the modern shape, and falls
     * back to a single `org_id` (resolved to that org plus the shared `''` tier) for callers that
     * still pass one. With neither, it scopes to the current request's org — the safe default, since
     * a caller that said nothing about scope has not earned app-wide reach.
     *
     * @param  array $opts the finder options
     * @return array<int,string>|null
     */
    protected static function _resolveOrgScope(array $opts)
    {
        if (array_key_exists('org_scope', $opts)) {
            $scope = $opts['org_scope'];
            if ($scope === null) { return null; }                       // app-wide: no predicate
            return array_values(array_unique(array_map('strval', (array) $scope)));
        }
        $orgId = array_key_exists('org_id', $opts) ? (string) $opts['org_id'] : (string) Tiger_Model_Table::org();
        return array_values(array_unique([$orgId, '']));
    }

    public function datatable(array $opts)
    {
        $db     = $this->getAdapter();
        $search = (string) ($opts['search'] ?? '');
        $kind   = (string) ($opts['kind'] ?? '');
        $limit  = max(1, (int) ($opts['limit'] ?? 24));
        $offset = max(0, (int) ($opts['offset'] ?? 0));

        $orderCols = [1 => 'filename', 2 => 'kind', 3 => 'file_size', 4 => 'created_at'];
        $col = (int) ($opts['orderCol'] ?? -1);
        $dir = (strtoupper((string) ($opts['orderDir'] ?? '')) === 'ASC') ? 'ASC' : 'DESC';
        $orderSql = isset($orderCols[$col]) ? ($orderCols[$col] . ' ' . $dir) : 'created_at DESC';

        // TENANT SCOPE — decided by the CALLER's service, passed in here (ACL.md §1a).
        //
        // `org_scope` is the org ids to read under, or NULL for an app-wide caller, which applies no
        // org predicate at all. Both directions of getting this wrong have shipped: with no filter
        // the listing enumerated every tenant's rows — filename, title, id and the private serving
        // URL, which is also how a caller obtained a media_id to pass to update/delete (TIGER-64);
        // hard-scoped to the caller's own org, it walled an app-wide admin out of the orgs it
        // administers. Neither is this model's call to make, so it takes the scope as a parameter.
        //
        // `org_id` (a single org) is still honoured for callers that pass one; it resolves to that
        // org plus `''`, the shared tier module-shipped rows live in.
        $orgScope = self::_resolveOrgScope($opts);
        // `folder`: absent/null = every folder; a string = only items directly in that folder ('' = root).
        $folder = array_key_exists('folder', $opts) && $opts['folder'] !== null ? (string) $opts['folder'] : null;
        $scope = function ($sel) use ($db, $kind, $orgScope, $folder) {
            $sel->where('deleted = 0');
            if ($kind !== '') { $sel->where('kind = ?', $kind); }
            if ($folder !== null) { $sel->where('folder = ?', $folder); }
            if ($orgScope !== null) { $sel->where('org_id IN (?)', $orgScope); }
        };
        $searchFn = function ($sel) use ($db, $search) {
            if ($search === '') { return; }
            $like  = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $parts = [];
            foreach (['filename', 'title', 'caption'] as $c) { $parts[] = $db->quoteInto("$c LIKE ?", $like); }
            $sel->where('(' . implode(' OR ', $parts) . ')');
        };

        $totalSel = $db->select()->from($this->_name, ['c' => new Zend_Db_Expr('COUNT(*)')]);
        $scope($totalSel);
        $total = (int) $db->fetchOne($totalSel);

        $filteredSel = $db->select()->from($this->_name, ['c' => new Zend_Db_Expr('COUNT(*)')]);
        $scope($filteredSel); $searchFn($filteredSel);
        $filtered = (int) $db->fetchOne($filteredSel);

        $rowsSel = $db->select()
            ->from($this->_name, ['media_id', 'disk', 'storage_key', 'visibility', 'kind', 'mime_type',
                'extension', 'file_size', 'width', 'height', 'filename', 'folder', 'title', 'caption', 'alt_text',
                'variants', 'scan_status', 'created_at'])
            ->order(new Zend_Db_Expr($orderSql))
            ->limit($limit, $offset);
        $scope($rowsSel); $searchFn($rowsSel);

        return ['total' => $total, 'filtered' => $filtered, 'rows' => $db->fetchAll($rowsSel)];
    }
}
