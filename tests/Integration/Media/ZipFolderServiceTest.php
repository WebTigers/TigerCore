<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Integration\Media;

use Media_Service_Media;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\IntegrationTestCase;
use Tiger_Media_Fetch;
use Tiger_Media_Storage;
use Tiger_Model_Media;
use Zend_Config;
use Zend_Registry;
use ZipArchive;

/**
 * Library folders + unpacking a zip into the library (TIGER-581).
 *
 * The service runs for real against the migrated `media` table (with its `folder` column) and a real
 * filesystem disk. Two seams only: the downloader answers from a table (as in FetchUrlServiceTest), and
 * `_uploadedFile` hands `upload` a file PHP didn't receive over HTTP. Everything else is the shipped
 * path: the ACL, the CSRF form, the folder normaliser, Tiger_Media_Zip, the shared store pipeline and
 * its duplicate check.
 */
#[CoversClass(Media_Service_Media::class)]
final class ZipFolderServiceTest extends IntegrationTestCase
{
    /** A 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(ZipArchive::class)) { $this->markTestSkipped('ext-zip not loaded'); }
        Zend_Registry::set('tiger.auth.stateless', true);
        $this->root = sys_get_temp_dir() . '/tiger-zip-media/' . uniqid();
        @mkdir($this->root . '/pub', 0777, true);
        Zend_Registry::set('Zend_Config', new Zend_Config([
            'media' => [
                'default_disk' => 'local',
                'max_upload'   => 52428800,
                'allow'        => ['image' => 'jpg,jpeg,png,gif', 'document' => 'pdf,txt'],
                'disks'        => ['local' => [
                    'adapter'      => 'filesystem',
                    'public_root'  => $this->root . '/pub',
                    'private_root' => $this->root . '/priv',
                    'public_url'   => '/_media',
                ]],
            ],
        ], true));
        Tiger_Media_Storage::reset();
        ZipStubFetch::$answers = [];
        ZipProbeService::$upload = null;
    }

    protected function tearDown(): void
    {
        Tiger_Media_Storage::reset();
        $reg = Zend_Registry::getInstance();
        if ($reg->offsetExists('tiger.auth.stateless')) { $reg->offsetUnset('tiger.auth.stateless'); }
        parent::tearDown();
    }

    private function asAdmin(): void
    {
        $this->loginAs('admin');
        $acl = Zend_Registry::get('Zend_Acl');
        if (!$acl->has(ZipProbeService::class)) { $acl->addResource(ZipProbeService::class, 'Media_Service_Media'); }
    }

    private function call(string $method, array $params): object
    {
        return (new ZipProbeService(['action' => $method] + $params))->getResponse();
    }

    /** @param array<string,string> $files */
    private function zipBytes(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tgtestzip');
        $z = new ZipArchive();
        $z->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) { $z->addFromString($name, $bytes); }
        $z->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);
        return $bytes;
    }

    private function rows(): int
    {
        return (int) (new Tiger_Model_Media())->getAdapter()->fetchOne('SELECT COUNT(*) FROM media WHERE deleted = 0');
    }

    #[Test]
    public function a_fetched_zip_unpacks_into_folders_and_maps_each_path(): void
    {
        $this->asAdmin();
        $png = base64_decode(self::PNG);
        ZipStubFetch::$answers['https://cdn.example/site.zip'] = ['bytes' => $this->zipBytes([
            'img/hero.png'      => $png,
            'docs/notes.txt'    => 'hello',
            'index.html'        => '<html></html>',
            '../../escape.txt'  => 'nope',
            '__MACOSX/._x'      => 'fork',
            '.DS_Store'         => 'junk',
        ]), 'filename' => 'site.zip'];

        $tmpBefore = glob(sys_get_temp_dir() . '/tgzip*') ?: [];
        $res = $this->call('fetchUrl', ['url' => 'https://cdn.example/site.zip', 'expand' => '1', 'folder' => 'Site 1']);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $this->assertSame(2, $res->data['stored']);
        $this->assertSame(2, $res->data['failed']);

        $byPath = array_column($res->data['items'], null, 'path');
        $this->assertSame(['img/hero.png', 'docs/notes.txt', 'index.html', '../../escape.txt'], array_keys($byPath),
            'noise is skipped silently; everything else is reported in archive order');
        $this->assertSame('Site 1/img', $byPath['img/hero.png']['media']['folder']);
        $this->assertSame('hero.png', $byPath['img/hero.png']['media']['filename']);
        $this->assertSame('Site 1/docs', $byPath['docs/notes.txt']['media']['folder']);
        $this->assertSame(0, $byPath['index.html']['result'], 'a refused type is reported per file');
        $this->assertSame(0, $byPath['../../escape.txt']['result'], 'a traversal path is refused per file');

        $row = (new Tiger_Model_Media())->findById($byPath['img/hero.png']['media']['media_id']);
        $this->assertSame('Site 1/img', $row->folder);
        $this->assertSame('org-test', $row->org_id);
        $this->assertFileExists($this->root . '/pub/' . $row->storage_key);
        $this->assertSame($tmpBefore, glob(sys_get_temp_dir() . '/tgzip*') ?: [], 'every extracted temp file is removed');
    }

    #[Test]
    public function an_uploaded_zip_unpacks_and_a_repeat_returns_the_existing_items(): void
    {
        $this->asAdmin();
        $bytes = $this->zipBytes(['a/one.png' => base64_decode(self::PNG), 'b/two.txt' => 'two']);

        ZipProbeService::$upload = ['name' => 'pack.zip', 'bytes' => $bytes];
        $first = $this->call('upload', ['expand' => '1']);
        $this->assertSame(1, (int) $first->result, json_encode($first->messages));
        $this->assertSame(2, $first->data['stored']);

        ZipProbeService::$upload = ['name' => 'pack.zip', 'bytes' => $bytes];
        $again = $this->call('upload', ['expand' => '1', 'folder' => 'elsewhere']);
        $this->assertSame(1, (int) $again->result);
        $this->assertSame(0, $again->data['stored']);
        $this->assertSame(2, $again->data['existing']);
        $this->assertSame('a', $again->data['items'][0]['media']['folder'], 'a duplicate keeps the folder it was first stored in');
        $this->assertSame($first->data['items'][0]['media']['media_id'], $again->data['items'][0]['media']['media_id']);
    }

    #[Test]
    public function a_zip_with_nothing_storable_fails_and_a_non_zip_is_refused(): void
    {
        $this->asAdmin();
        $before = $this->rows();

        ZipProbeService::$upload = ['name' => 'bad.zip', 'bytes' => $this->zipBytes(['page.html' => '<html>'])];
        $res = $this->call('upload', ['expand' => '1']);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('media.error.zip_none', json_encode($res->messages));
        $this->assertCount(1, $res->data['items']);

        ZipProbeService::$upload = ['name' => 'fake.zip', 'bytes' => 'not a zip at all'];
        $res = $this->call('upload', ['expand' => '1']);
        $this->assertStringContainsString('media.error.zip_invalid', json_encode($res->messages));

        ZipProbeService::$upload = ['name' => 'empty.zip', 'bytes' => $this->zipBytes(['.hidden' => 'x'])];
        $res = $this->call('upload', ['expand' => '1']);
        $this->assertStringContainsString('media.error.zip_empty', json_encode($res->messages));

        $this->assertSame($before, $this->rows());
    }

    #[Test]
    public function the_file_count_cap_refuses_the_whole_archive(): void
    {
        $this->asAdmin();
        $cfg = Zend_Registry::get('Zend_Config');
        $cfg->media->zip = ['max_entries' => 2];
        $before = $this->rows();

        ZipProbeService::$upload = ['name' => 'many.zip', 'bytes' => $this->zipBytes(['1.txt' => 'a', '2.txt' => 'b', '3.txt' => 'c'])];
        $res = $this->call('upload', ['expand' => '1']);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('media.error.zip_too_many', json_encode($res->messages));
        $this->assertSame($before, $this->rows(), 'nothing from a refused archive is stored');
    }

    #[Test]
    public function expand_is_single_url_only_and_a_bad_folder_is_refused(): void
    {
        $this->asAdmin();
        $res = $this->call('fetchUrl', ['urls' => ['https://cdn.example/a.zip'], 'expand' => '1']);
        $this->assertStringContainsString('media.error.zip_batch', json_encode($res->messages));

        $res = $this->call('fetchUrl', ['url' => 'https://cdn.example/a.png', 'folder' => '../up']);
        $this->assertStringContainsString('media.error.folder', json_encode($res->messages));
    }

    #[Test]
    public function a_single_file_lands_in_its_folder_and_can_be_moved_and_filtered(): void
    {
        $this->asAdmin();
        ZipStubFetch::$answers['https://cdn.example/logo.png'] = ['bytes' => base64_decode(self::PNG), 'filename' => 'logo.png'];
        ZipProbeService::$upload = ['name' => 'notes.txt', 'bytes' => 'root file'];

        $res = $this->call('fetchUrl', ['url' => 'https://cdn.example/logo.png', 'folder' => '/brand/']);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $id = $res->data['media']['media_id'];
        $this->assertSame('brand', $res->data['media']['folder']);
        $this->assertSame(1, (int) $this->call('upload', [])->result);

        $grid = $this->call('datatable', ['folder' => 'brand', 'length' => 50]);
        $this->assertSame([$id], array_column($grid->data['data'] ?? $grid->data, 'media_id'));
        $this->assertContains(['folder' => 'brand', 'count' => 1], $grid->data['folders']);
        $this->assertContains(['folder' => '', 'count' => 1], $grid->data['folders']);

        $root = $this->call('datatable', ['folder' => '/', 'length' => 50]);
        $this->assertSame(['notes.txt'], array_column($root->data['data'] ?? $root->data, 'filename'));

        $moved = $this->call('update', ['media_id' => $id, 'folder' => 'brand/logos']);
        $this->assertSame(1, (int) $moved->result, json_encode($moved->messages));
        $this->assertSame('brand/logos', (new Tiger_Model_Media())->findById($id)->folder);

        $bad = $this->call('update', ['media_id' => $id, 'folder' => 'a/../b']);
        $this->assertStringContainsString('media.error.folder', json_encode($bad->messages));
        $this->assertSame('brand/logos', (new Tiger_Model_Media())->findById($id)->folder);
    }

    /** Store a small text item in $folder; returns its id. */
    private function item(string $name, string $folder): string
    {
        ZipProbeService::$upload = ['name' => $name, 'bytes' => $name . ' ' . uniqid('', true)];
        $res = $this->call('upload', ['folder' => $folder]);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        return $res->data['media']['media_id'];
    }

    private function folderOf(string $id): string
    {
        return (string) (new Tiger_Model_Media())->findById($id)->folder;
    }

    #[Test]
    public function selected_items_move_together_and_a_bad_id_moves_nothing(): void
    {
        $this->asAdmin();
        $a = $this->item('a.txt', 'inbox');
        $b = $this->item('b.txt', 'inbox/old');
        $c = $this->item('c.txt', '');

        $res = $this->call('move', ['media_ids' => [$a, $b], 'folder' => 'archive/2026']);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $this->assertSame(2, $res->data['moved']);
        $this->assertSame('archive/2026', $this->folderOf($a));
        $this->assertSame('archive/2026', $this->folderOf($b));
        $this->assertSame('', $this->folderOf($c));

        $res = $this->call('move', ['media_ids' => [$a, 'no-such-id'], 'folder' => 'elsewhere']);
        $this->assertStringContainsString('media.error.move_not_found', json_encode($res->messages));
        $this->assertSame('archive/2026', $this->folderOf($a), 'all or nothing');

        $res = $this->call('move', ['media_ids' => ['static:theme:img/x.png'], 'folder' => 'x']);
        $this->assertStringContainsString('media.error.move_not_found', json_encode($res->messages));

        $res = $this->call('move', ['media_ids' => [$c, $a], 'folder' => '']);
        $this->assertSame(1, (int) $res->result);
        $this->assertSame('', $this->folderOf($a), "'' moves to the root");

        $this->assertStringContainsString('media.error.move_none', json_encode($this->call('move', ['media_ids' => [], 'folder' => 'x'])->messages));
        $this->assertStringContainsString('media.error.folder', json_encode($this->call('move', ['media_ids' => [$a]])->messages));
        $this->assertStringContainsString('media.error.folder', json_encode($this->call('move', ['media_ids' => [$a], 'folder' => '../x'])->messages));
    }

    #[Test]
    public function a_folder_moves_with_its_subfolders_and_nothing_else(): void
    {
        $this->asAdmin();
        $top   = $this->item('top.txt', 'site');
        $img   = $this->item('img.txt', 'site/img');
        $icon  = $this->item('icon.txt', 'site/img/icons');
        $other = $this->item('other.txt', 'site2');

        $res = $this->call('moveFolder', ['from' => 'site', 'to' => 'assets/web']);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $this->assertSame(3, $res->data['moved']);
        $this->assertSame('assets/web', $this->folderOf($top));
        $this->assertSame('assets/web/img', $this->folderOf($img));
        $this->assertSame('assets/web/img/icons', $this->folderOf($icon));
        $this->assertSame('site2', $this->folderOf($other), 'a folder that merely starts with the same letters stays');

        $res = $this->call('moveFolder', ['from' => 'assets/web/img', 'to' => '']);
        $this->assertSame(1, (int) $res->result);
        $this->assertSame('', $this->folderOf($img), 'moving to the root lifts the contents up');
        $this->assertSame('icons', $this->folderOf($icon));
    }

    #[Test]
    public function a_folder_move_that_cannot_work_changes_nothing(): void
    {
        $this->asAdmin();
        $deep = $this->item('deep.txt', implode('/', array_fill(0, 18, 'd')));

        $res = $this->call('moveFolder', ['from' => 'd', 'to' => 'w/x/y/z']);   // 4 + the 17 beneath 'd' = 21 levels
        $this->assertStringContainsString('media.error.folder', json_encode($res->messages));
        $this->assertSame(implode('/', array_fill(0, 18, 'd')), $this->folderOf($deep));

        $this->assertStringContainsString('media.error.folder_same', json_encode($this->call('moveFolder', ['from' => 'd', 'to' => '/d/'])->messages));
        $this->assertStringContainsString('media.error.folder', json_encode($this->call('moveFolder', ['from' => '', 'to' => 'x'])->messages));
        $this->assertStringContainsString('media.error.folder', json_encode($this->call('moveFolder', ['from' => 'd'])->messages));
        $this->assertStringContainsString('media.error.folder_empty', json_encode($this->call('moveFolder', ['from' => 'nowhere', 'to' => 'x'])->messages));
    }

    #[Test]
    public function moving_needs_the_media_acl_and_a_session_needs_the_token(): void
    {
        $this->asAdmin();
        $id = $this->item('t.txt', 'a');

        Zend_Registry::getInstance()->offsetUnset('tiger.auth.stateless');
        $res = $this->call('move', ['media_ids' => [$id], 'folder' => 'b']);
        $this->assertStringContainsString('core.api.error.csrf', json_encode($res->messages));
        $res = $this->call('moveFolder', ['from' => 'a', 'to' => 'b']);
        $this->assertStringContainsString('core.api.error.csrf', json_encode($res->messages));
        $this->assertSame('a', $this->folderOf($id));

        Zend_Registry::set('tiger.auth.stateless', true);
        $this->loginAs('user');
        $res = $this->call('move', ['media_ids' => [$id], 'folder' => 'b']);
        $this->assertStringContainsString('not_allowed', json_encode($res->messages));
        $this->assertSame('a', $this->folderOf($id));
    }

    #[Test]
    public function a_session_upload_needs_the_media_csrf_token(): void
    {
        $this->asAdmin();
        Zend_Registry::getInstance()->offsetUnset('tiger.auth.stateless');
        ZipProbeService::$upload = ['name' => 'notes.txt', 'bytes' => 'x'];

        $res = $this->call('upload', []);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('core.api.error.csrf', json_encode($res->messages));
        $this->assertSame('Media_Form_Upload', $res->data['csrf']['form']);
    }
}

/** The real service with the downloader and the upload source swapped for stand-ins. */
final class ZipProbeService extends Media_Service_Media
{
    /** @var array{name:string, bytes:string}|null the next "uploaded" file */
    public static ?array $upload = null;

    /** @var array<int,string> temp files handed out, removed after the call */
    private array $tmps = [];

    protected function _fetcher()
    {
        return new ZipStubFetch(52428800);
    }

    protected function _uploadedFile(string $field): ?array
    {
        if ($field !== 'file' || self::$upload === null) { return null; }
        $path = tempnam(sys_get_temp_dir(), 'tgupload');
        file_put_contents($path, self::$upload['bytes']);
        $this->tmps[] = $path;
        $f = ['name' => self::$upload['name'], 'tmp_name' => $path, 'size' => strlen(self::$upload['bytes']), 'error' => UPLOAD_ERR_OK];
        self::$upload = null;
        return $f;
    }

    public function __destruct()
    {
        foreach ($this->tmps as $p) { @unlink($p); }
    }
}

/** Answers only the URLs a test queued; anything else is refused the way a private address is. */
final class ZipStubFetch extends Tiger_Media_Fetch
{
    /** @var array<string, array{bytes:string, filename:string}> */
    public static array $answers = [];

    public function fetch(string $url): array
    {
        if (!isset(self::$answers[$url])) { return ['ok' => false, 'error' => 'blocked']; }
        $path = tempnam(sys_get_temp_dir(), 'tgstub');
        file_put_contents($path, self::$answers[$url]['bytes']);
        return [
            'ok' => true, 'path' => $path, 'size' => strlen(self::$answers[$url]['bytes']),
            'filename' => self::$answers[$url]['filename'], 'content_type' => '', 'final_url' => $url,
        ];
    }
}
