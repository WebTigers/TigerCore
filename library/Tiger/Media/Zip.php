<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Tiger_Media_Zip — read a zip archive's files one at a time, safely, for the media library (TIGER-581).
 *
 * The media library unpacks a zip by taking each file out of it and running that file through the
 * normal store pipeline. This class is the "take each file out" half, and it is written for archives
 * from strangers:
 *
 * - **Nothing is extracted by its stored path.** Each entry is streamed into a fresh temp file
 *   (`tempnam`); the entry's name is only *returned* — as a folder and a filename for the library row —
 *   never used to build a filesystem path. A `../../etc/passwd` entry cannot write anywhere (no zip-slip).
 *   Its folder is still refused, because it is not a meaningful library path.
 * - **Zip bombs are capped three ways.** At most `$maxEntries` files; at most `$maxTotal` bytes declared
 *   across them (refused before anything is read); and while streaming, every entry is cut off at
 *   `$maxEntryBytes` and the running total at `$maxTotal` — the declared sizes are a header field the
 *   archive's author controls, so they are never trusted on their own.
 * - **Noise is skipped:** directories, macOS `__MACOSX/` resource forks, and hidden files or folders
 *   (any segment starting with a dot — `.DS_Store`, `.git/…`).
 * - **A zip inside the zip is just a file.** It is returned like any other entry; nothing here recurses.
 *
 * Entry names that aren't UTF-8 are read as CP437 (the zip format's original encoding, what Windows'
 * built-in zipper writes), so a name never reaches the database as invalid UTF-8.
 *
 * @api
 */
class Tiger_Media_Zip
{
    /** Default most files one archive may hold. */
    const MAX_ENTRIES = 1000;

    /** Default most bytes one archive may unpack to (1 GiB). */
    const MAX_TOTAL = 1073741824;

    /** Streaming chunk size. */
    const CHUNK = 65536;

    /** @var string the archive on disk */
    protected $_path;

    /** @var int one entry's byte cap */
    protected $_maxEntryBytes;

    /** @var int the file-count cap */
    protected $_maxEntries;

    /** @var int the whole-archive byte cap */
    protected $_maxTotal;

    /** @var ZipArchive|null */
    protected $_zip;

    /** @var int bytes streamed out so far */
    protected $_used = 0;

    /**
     * Prepare to read an archive (nothing is opened until open()).
     *
     * @param  string $path          the zip file on disk
     * @param  int    $maxEntryBytes the largest single file to take out (the library's upload cap)
     * @param  int    $maxEntries    the most files the archive may hold
     * @param  int    $maxTotal      the most bytes the archive may unpack to
     * @return void
     */
    public function __construct(string $path, int $maxEntryBytes, int $maxEntries = self::MAX_ENTRIES, int $maxTotal = self::MAX_TOTAL)
    {
        $this->_path          = $path;
        $this->_maxEntryBytes = max(1, $maxEntryBytes);
        $this->_maxEntries    = max(1, $maxEntries);
        $this->_maxTotal      = max(1, $maxTotal);
    }

    /**
     * Is a file a zip archive (by its first bytes, not its name)?
     *
     * @param  string $path the file on disk
     * @return bool
     */
    public static function isZip(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) { return false; }
        $sig = (string) fread($fh, 4);
        fclose($fh);
        // A local file header, or the end-of-central-directory record of an empty archive.
        return $sig === "PK\x03\x04" || $sig === "PK\x05\x06";
    }

    /**
     * Open the archive and list the files to take out.
     *
     * @return array{ok:bool, entries?:array<int,array{index:int,path:string,dir:string,name:string,size:int}>, skipped?:int, error?:string}
     *         `error` is `unsupported` (no zip extension), `invalid` (not a readable zip), `too_many`
     *         (over the file cap) or `too_large` (declared contents over the byte cap)
     */
    public function open(): array
    {
        if (!class_exists('ZipArchive')) { return ['ok' => false, 'error' => 'unsupported']; }
        $zip = new ZipArchive();
        if ($zip->open($this->_path, ZipArchive::RDONLY) !== true) { return ['ok' => false, 'error' => 'invalid']; }

        // A central directory far beyond the cap is refused before walking it.
        if ($zip->numFiles > $this->_maxEntries * 4) {
            $zip->close();
            return ['ok' => false, 'error' => 'too_many'];
        }

        $entries = [];
        $skipped = 0;
        $total   = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!$stat) { $skipped++; continue; }
            $path = self::_decodeName((string) $stat['name']);
            if ($path === '' || substr($path, -1) === '/' || substr($path, -1) === '\\') { continue; }   // a directory
            if (self::_isNoise($path)) { $skipped++; continue; }

            $norm = str_replace('\\', '/', $path);
            $slash = strrpos($norm, '/');
            $entries[] = [
                'index' => $i,
                'path'  => $norm,
                'dir'   => $slash === false ? '' : substr($norm, 0, $slash),
                'name'  => $slash === false ? $norm : substr($norm, $slash + 1),
                'size'  => (int) $stat['size'],
            ];
            $total += (int) $stat['size'];
        }
        if (count($entries) > $this->_maxEntries) {
            $zip->close();
            return ['ok' => false, 'error' => 'too_many'];
        }
        if ($total > $this->_maxTotal) {
            $zip->close();
            return ['ok' => false, 'error' => 'too_large'];
        }

        $this->_zip  = $zip;
        $this->_used = 0;
        return ['ok' => true, 'entries' => $entries, 'skipped' => $skipped];
    }

    /**
     * Stream one entry into a new temp file. The caller deletes `path` when done.
     *
     * @param  int $index the entry's index (from open())
     * @return array{ok:bool, path?:string, size?:int, error?:string}
     *         `error` is `too_large` (over the per-file cap), `total` (the archive's byte budget is spent —
     *         stop), or `read` (the entry couldn't be read: encrypted, corrupt, or the archive isn't open)
     */
    public function extract(int $index): array
    {
        if (!$this->_zip) { return ['ok' => false, 'error' => 'read']; }
        $name   = $this->_zip->getNameIndex($index);
        $stream = $name === false ? false
            : (method_exists($this->_zip, 'getStreamIndex') ? @$this->_zip->getStreamIndex($index) : @$this->_zip->getStream($name));
        if (!$stream) { return ['ok' => false, 'error' => 'read']; }

        $tmp = tempnam(sys_get_temp_dir(), 'tgzip');
        $out = $tmp !== false ? @fopen($tmp, 'wb') : false;
        if (!$out) {
            fclose($stream);
            if ($tmp !== false) { @unlink($tmp); }
            return ['ok' => false, 'error' => 'read'];
        }

        $size  = 0;
        $error = '';
        while (!feof($stream)) {
            $chunk = fread($stream, self::CHUNK);
            if ($chunk === false) { $error = 'read'; break; }
            $len = strlen($chunk);
            if ($len === 0) { continue; }
            $size += $len;
            if ($size > $this->_maxEntryBytes) { $error = 'too_large'; break; }
            if ($this->_used + $size > $this->_maxTotal) { $error = 'total'; break; }
            if (fwrite($out, $chunk) !== $len) { $error = 'read'; break; }
        }
        fclose($stream);
        fclose($out);

        if ($error !== '') {
            @unlink($tmp);
            if ($error === 'total') { $this->_used = $this->_maxTotal; }   // the budget is spent
            return ['ok' => false, 'error' => $error];
        }
        $this->_used += $size;
        return ['ok' => true, 'path' => $tmp, 'size' => $size];
    }

    /**
     * Release the archive.
     *
     * @return void
     */
    public function close(): void
    {
        if ($this->_zip) { $this->_zip->close(); }
        $this->_zip = null;
    }

    /** macOS resource forks and hidden files/folders: skipped, never stored. */
    protected static function _isNoise(string $path): bool
    {
        foreach (explode('/', str_replace('\\', '/', $path)) as $seg) {
            if ($seg === '__MACOSX') { return true; }
            if ($seg !== '' && $seg !== '.' && $seg !== '..' && $seg[0] === '.') { return true; }
        }
        return false;
    }

    /** An entry name as UTF-8 (CP437 when it isn't UTF-8 already), control characters removed. */
    protected static function _decodeName(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            $conv = function_exists('iconv') ? @iconv('CP437', 'UTF-8//IGNORE', $name) : false;
            $name = ($conv !== false) ? $conv : mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1');
        }
        return (string) preg_replace('/[\x00-\x1F\x7F]/', '', $name);
    }
}
