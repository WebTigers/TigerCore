<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Environment — the PHP limits a site owner can adjust, read once, explained in plain words (TIGER-586).
 *
 * Stock PHP takes at most a 2 MB file and an 8 MB request. A module zip, a theme or a big image goes past that,
 * and past `post_max_size` PHP throws the whole request away before Tiger sees it: no file, no CSRF token, no
 * `module`/`service`, so the caller got a generic "no service" error with nothing to say what was wrong. This
 * class is the one place that knows those limits and how to raise them on this site:
 *
 *  - `limits()` / `report()` — every adjustable directive, its value, and whether it is low (the dashboard
 *    widget and `system/overview/get` both read these, so a person and an agent see the same numbers);
 *  - `oversizedRequest()` — the message for a request PHP discarded (checked by the `/api` gateway first);
 *  - `uploadErrorMessage()` — the message for one file over `upload_max_filesize` (each upload handler);
 *  - `howToRaise()` — the fix: the control panel's PHP screen on TigerHosting, else php.ini / .user.ini.
 *
 * Reads ini values and config only: no DB, no network. Safe to call from any request.
 *
 * @api
 */
class Tiger_Environment
{
    /** Where a TigerHosting site changes its PHP settings (TigerPanel's PHP configuration screen). */
    const PANEL_PHP_PATH = '/panel/php';

    /**
     * The adjustable directives, in display order. `kind` says how to read the value; `low` is the value below
     * which the directive is flagged (a size in bytes, a count, or seconds), `suggest` what to raise it to.
     */
    const DIRECTIVES = [
        'upload_max_filesize' => ['kind' => 'size',    'low' => 33554432,  'suggest' => '64M'],
        'post_max_size'       => ['kind' => 'size',    'low' => 33554432,  'suggest' => '64M'],
        'memory_limit'        => ['kind' => 'size',    'low' => 134217728, 'suggest' => '256M'],
        'max_execution_time'  => ['kind' => 'seconds', 'low' => 30,        'suggest' => '120'],
        'max_input_time'      => ['kind' => 'seconds', 'low' => 30,        'suggest' => '120'],
        'max_input_vars'      => ['kind' => 'count',   'low' => 1000,      'suggest' => '3000'],
        'max_file_uploads'    => ['kind' => 'count',   'low' => 20,        'suggest' => '20'],
    ];

    /** @var callable|null test seam: fn(string $directive): string|false, replacing ini_get */
    protected static $_ini = null;

    /**
     * Replace how directives are read (tests). Pass null to restore ini_get.
     *
     * @param  callable|null $reader fn(string $directive): string|false
     * @return void
     */
    public static function setIniReader(?callable $reader): void
    {
        self::$_ini = $reader;
    }

    /**
     * Every adjustable directive with its raw value, a readable form, and whether it is low.
     *
     * A size reads `0` or `-1` as unlimited; a time reads `0` (and `-1` for max_input_time, which then follows
     * max_execution_time) as no limit. Neither is ever flagged low.
     *
     * @return array<string,array{value:string,display:string,bytes:?int,low:bool,suggest:string,kind:string}>
     */
    public static function limits(): array
    {
        $out = [];
        foreach (self::DIRECTIVES as $key => $def) {
            $raw   = self::_ini($key);
            $bytes = null;
            $low   = false;
            if ($def['kind'] === 'size') {
                $bytes   = self::toBytes($raw);
                $display = $bytes > 0 ? self::formatBytes($bytes) : self::_t('core.env.unlimited');
                $low     = $bytes > 0 && $bytes < $def['low'];
            } elseif ($def['kind'] === 'seconds') {
                $n       = (int) $raw;
                $display = $n > 0 ? self::_t('core.env.seconds', $n) : self::_t('core.env.no_limit');
                $low     = $n > 0 && $n < $def['low'];
            } else {
                $n       = (int) $raw;
                $display = (string) $n;
                $low     = $n > 0 && $n < $def['low'];
            }
            $out[$key] = ['value' => $raw, 'display' => $display, 'bytes' => $bytes, 'low' => $low,
                          'suggest' => $def['suggest'], 'kind' => $def['kind']];
        }
        return $out;
    }

    /**
     * The largest file this site accepts: the smaller of upload_max_filesize and post_max_size. 0 = unlimited.
     *
     * @return int bytes
     */
    public static function uploadLimit(): int
    {
        $file = self::toBytes(self::_ini('upload_max_filesize'));
        $post = self::toBytes(self::_ini('post_max_size'));
        $set  = array_filter([$file, $post], static fn ($n) => $n > 0);
        return $set ? min($set) : 0;
    }

    /**
     * Whether this site runs on TigerHosting, where its control panel has a PHP configuration screen.
     *
     * @return bool
     */
    public static function isHosted(): bool
    {
        $cfg = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        if (!($cfg instanceof Zend_Config) || !$cfg->get('tiger') || !$cfg->get('tiger')->get('panel')) {
            return false;
        }
        $panel = $cfg->get('tiger')->get('panel');
        return (string) $panel->get('account_id', '') !== '' && (string) $panel->get('api_url', '') !== '';
    }

    /**
     * How to raise the limits on THIS site, in one sentence.
     *
     * @return string
     */
    public static function howToRaise(): string
    {
        return self::isHosted() ? self::_t('core.env.raise_hosted', self::PANEL_PHP_PATH) : self::_t('core.env.raise_other');
    }

    /**
     * The message for a request PHP threw away for being over post_max_size, or null when this request is fine.
     *
     * PHP signals it only by leaving `$_POST` and `$_FILES` empty on a POST whose Content-Length is over the
     * limit, so that is exactly what is checked.
     *
     * @param  array|null $server defaults to $_SERVER
     * @param  array|null $post   defaults to $_POST
     * @param  array|null $files  defaults to $_FILES
     * @return string|null
     */
    public static function oversizedRequest(?array $server = null, ?array $post = null, ?array $files = null): ?string
    {
        $server = $server ?? $_SERVER;
        if (strtoupper((string) ($server['REQUEST_METHOD'] ?? '')) !== 'POST') { return null; }
        $length = (int) ($server['CONTENT_LENGTH'] ?? 0);
        $limit  = self::toBytes(self::_ini('post_max_size'));
        if ($limit <= 0 || $length <= $limit) { return null; }
        if (($post ?? $_POST) || ($files ?? $_FILES)) { return null; }
        return self::_t('core.env.too_large', self::formatBytes($length), self::formatBytes(self::uploadLimit() ?: $limit))
            . ' ' . self::howToRaise();
    }

    /**
     * The message for one uploaded file's PHP error code when it means "too large", else null.
     *
     * Over upload_max_filesize PHP keeps the request but drops the file (UPLOAD_ERR_INI_SIZE), and reports its
     * size as 0, so the message names the limit rather than the file's size.
     *
     * @param  int $code the `$_FILES[...]['error']` value
     * @return string|null
     */
    public static function uploadErrorMessage(int $code): ?string
    {
        if ($code !== UPLOAD_ERR_INI_SIZE && $code !== UPLOAD_ERR_FORM_SIZE) { return null; }
        $limit = self::uploadLimit();
        return self::_t('core.env.file_too_large', $limit > 0 ? self::formatBytes($limit) : self::_t('core.env.unlimited'))
            . ' ' . self::howToRaise();
    }

    /**
     * Everything an agent (or the dashboard) needs in one array: the PHP version, each limit, the effective
     * upload limit, which limits are low, and how to raise them on this site.
     *
     * @return array
     */
    public static function report(): array
    {
        $limits = self::limits();
        $upload = self::uploadLimit();
        return [
            'php'          => PHP_VERSION,
            'sapi'         => PHP_SAPI,
            'limits'       => $limits,
            'upload_limit' => ['bytes' => $upload, 'display' => $upload > 0 ? self::formatBytes($upload) : self::_t('core.env.unlimited')],
            'low'          => array_keys(array_filter($limits, static fn ($l) => $l['low'])),
            'hosted'       => self::isHosted(),
            'how_to_raise' => self::howToRaise(),
        ];
    }

    /**
     * An ini size ("2M", "512K", "1G", "8388608") in bytes. 0 or a negative value means no limit and returns 0.
     *
     * @param  string|int|false|null $value
     * @return int
     */
    public static function toBytes($value): int
    {
        $v = strtolower(trim((string) $value));
        if ($v === '' || !preg_match('/^(-?\d+)\s*([kmg]?)/', $v, $m)) { return 0; }
        $n = (int) $m[1];
        if ($n <= 0) { return 0; }
        switch ($m[2]) {
            case 'g': $n *= 1024;   // fall through
            case 'm': $n *= 1024;   // fall through
            case 'k': $n *= 1024;
        }
        return $n;
    }

    /**
     * Bytes as a short readable size: "2 MB", "1.5 GB", "512 KB", "800 B".
     *
     * @param  int $bytes
     * @return string
     */
    public static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $n = (float) $bytes;
        while ($n >= 1024 && $i < count($units) - 1) { $n /= 1024; $i++; }
        $txt = ($i === 0 || $n >= 10 || floor($n) == $n) ? (string) round($n) : rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
        return $txt . ' ' . $units[$i];
    }

    /** One directive's raw value (the seam, else ini_get). */
    protected static function _ini(string $key): string
    {
        $v = self::$_ini ? (self::$_ini)($key) : ini_get($key);
        return $v === false ? '' : (string) $v;
    }

    /** Translate a core key and fill its numbered placeholders; English when the locale lacks it. */
    protected static function _t(string $key, ...$args): string
    {
        $tr  = Zend_Registry::isRegistered('Zend_Translate') ? Zend_Registry::get('Zend_Translate') : null;
        $txt = $key;
        if ($tr) {
            if ($tr->isTranslated($key)) { $txt = $tr->translate($key); }
            elseif ($tr->isTranslated($key, false, 'en')) { $txt = $tr->translate($key, 'en'); }
        }
        if ($txt === $key && isset(self::FALLBACK[$key])) { $txt = self::FALLBACK[$key]; }
        return $args ? vsprintf($txt, $args) : $txt;
    }

    /** English text when no translator is loaded (CLI, early boot, tests). Mirrors core/languages/en. */
    const FALLBACK = [
        'core.env.too_large'      => 'That upload is %1$s, more than this site accepts (%2$s).',
        'core.env.file_too_large' => 'That file is larger than this site accepts (%1$s).',
        'core.env.raise_hosted'   => 'To raise the limit, set "Upload max filesize" and "Post max size" in your control panel\'s PHP configuration (%1$s). Changes apply within about 5 minutes.',
        'core.env.raise_other'    => 'To raise the limit, increase upload_max_filesize and post_max_size in php.ini or the site\'s .user.ini, or ask your host.',
        'core.env.unlimited'      => 'no limit',
        'core.env.no_limit'       => 'no limit',
        'core.env.seconds'        => '%1$s s',
    ];
}
