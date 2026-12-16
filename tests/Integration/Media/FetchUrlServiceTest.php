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

/**
 * media/media/fetchUrl — an agent puts a file into the library by URL (TIGER-579).
 *
 * The download is replaced by a stand-in (the downloader's own guard and transfer are pinned in
 * `Unit/Media/FetchTest`); everything after it is real: the ACL, the CSRF form, the shared store
 * pipeline (`_ingest`, the same one `upload` runs), the row in the caller's org, the bytes on the disk,
 * the retry-safe duplicate check, the naming fallback for a URL with no usable extension, and the batch
 * form. The stand-in service is registered as a CHILD resource of Media_Service_Media, so it is gated
 * by the real media rule and nothing added for the test.
 */
#[CoversClass(Media_Service_Media::class)]
final class FetchUrlServiceTest extends IntegrationTestCase
{
    /** A 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private string $publicRoot;

    protected function setUp(): void
    {
        parent::setUp();
        Zend_Registry::set('tiger.auth.stateless', true);
        $this->publicRoot = sys_get_temp_dir() . '/tiger-fetch-media/pub-' . uniqid();
        @mkdir($this->publicRoot, 0777, true);
        Zend_Registry::set('Zend_Config', new Zend_Config([
            'media' => [
                'default_disk' => 'local',
                'max_upload'   => 52428800,
                'allow'        => ['image' => 'jpg,jpeg,png,gif,webp,svg', 'document' => 'pdf,txt'],
                'disks'        => ['local' => [
                    'adapter'      => 'filesystem',
                    'public_root'  => $this->publicRoot,
                    'private_root' => $this->publicRoot . '-priv',
                    'public_url'   => '/_media',
                ]],
            ],
        ], true));
        Tiger_Media_Storage::reset();
        StubFetch::$answers = [];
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
        if (!$acl->has(FetchProbeService::class)) { $acl->addResource(FetchProbeService::class, 'Media_Service_Media'); }
    }

    private function call(array $params): object
    {
        return (new FetchProbeService(['action' => 'fetchUrl'] + $params))->getResponse();
    }

    /** Queue what the stand-in downloader returns for $url. */
    private function serve(string $url, string $bytes, string $filename): void
    {
        StubFetch::$answers[$url] = ['bytes' => $bytes, 'filename' => $filename];
    }

    #[Test]
    public function a_url_becomes_a_library_item_in_the_callers_org(): void
    {
        $this->asAdmin();
        $this->serve('https://cdn.example/cover.png', base64_decode(self::PNG), 'cover.png');

        $res = $this->call(['url' => 'https://cdn.example/cover.png']);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $media = $res->data['media'];
        $this->assertSame('image', $media['kind']);
        $this->assertSame('cover.png', $media['filename']);
        $this->assertSame(1, $media['width']);
        $this->assertFalse($res->data['existing']);

        $row = (new Tiger_Model_Media())->findById($media['media_id']);
        $this->assertSame('org-test', $row->org_id);
        $this->assertFileExists($this->publicRoot . '/' . $row->storage_key);
        $this->assertSame([], glob(sys_get_temp_dir() . '/tgstub*') ?: [], 'the download temp file is removed');
    }

    #[Test]
    public function fetching_the_same_bytes_again_returns_the_existing_item(): void
    {
        $this->asAdmin();
        $this->serve('https://cdn.example/a.png', base64_decode(self::PNG), 'a.png');
        $this->serve('https://cdn.example/again.png', base64_decode(self::PNG), 'again.png');

        $first  = $this->call(['url' => 'https://cdn.example/a.png']);
        $second = $this->call(['url' => 'https://cdn.example/again.png']);
        $this->assertSame(1, (int) $second->result);
        $this->assertTrue($second->data['existing']);
        $this->assertSame($first->data['media']['media_id'], $second->data['media']['media_id']);
    }

    #[Test]
    public function a_url_without_a_usable_extension_is_named_by_what_it_serves(): void
    {
        $this->asAdmin();
        $this->serve('https://img.example/render.php?id=3', base64_decode(self::PNG), 'render.php');

        $res = $this->call(['url' => 'https://img.example/render.php?id=3']);
        $this->assertSame(1, (int) $res->result, json_encode($res->messages));
        $this->assertSame('render.png', $res->data['media']['filename']);
        $this->assertSame('png', $res->data['media']['extension']);
    }

    #[Test]
    public function a_file_of_a_disallowed_type_is_refused_and_nothing_is_stored(): void
    {
        $this->asAdmin();
        $this->serve('https://evil.example/page.html', '<html><body>not media</body></html>', 'page.html');
        $before = (int) (new Tiger_Model_Media())->getAdapter()->fetchOne('SELECT COUNT(*) FROM media');

        $res = $this->call(['url' => 'https://evil.example/page.html']);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('media.error.type', json_encode($res->messages));
        $this->assertSame($before, (int) (new Tiger_Model_Media())->getAdapter()->fetchOne('SELECT COUNT(*) FROM media'));
    }

    #[Test]
    public function a_downloader_refusal_reaches_the_caller_as_its_own_message(): void
    {
        $this->asAdmin();
        $res = $this->call(['url' => 'http://169.254.169.254/latest/meta-data/']);   // not served → blocked
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('media.error.fetch_blocked', json_encode($res->messages));

        $res = $this->call(['url' => '']);
        $this->assertStringContainsString('media.error.fetch_url', json_encode($res->messages));
    }

    #[Test]
    public function a_batch_reports_each_url_in_order(): void
    {
        $this->asAdmin();
        $png = base64_decode(self::PNG);
        $this->serve('https://cdn.example/one.png', $png, 'one.png');
        $this->serve('https://cdn.example/two.gif', $png . 'x', 'two.png');

        $res = $this->call(['urls' => ['https://cdn.example/one.png', 'http://10.0.0.1/x.png', 'https://cdn.example/two.gif']]);
        $this->assertSame(1, (int) $res->result);
        $items = $res->data['items'];
        $this->assertSame([1, 0, 1], array_column($items, 'result'));
        $this->assertSame('http://10.0.0.1/x.png', $items[1]['url']);
        $this->assertNotEmpty($items[1]['message']);
        $this->assertSame('one.png', $items[0]['media']['filename']);
    }

    #[Test]
    public function a_batch_that_fetches_nothing_fails_and_an_oversize_batch_is_refused(): void
    {
        $this->asAdmin();
        $res = $this->call(['urls' => ['http://10.0.0.1/a.png']]);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('media.error.fetch_none', json_encode($res->messages));
        $this->assertCount(1, $res->data['items']);

        $res = $this->call(['urls' => array_fill(0, 11, 'https://cdn.example/a.png')]);
        $this->assertStringContainsString('media.error.fetch_batch', json_encode($res->messages));
    }

    #[Test]
    public function the_media_acl_gates_it(): void
    {
        $this->loginAs('user');
        $acl = Zend_Registry::get('Zend_Acl');
        if (!$acl->has(FetchProbeService::class)) { $acl->addResource(FetchProbeService::class, 'Media_Service_Media'); }
        $this->serve('https://cdn.example/cover.png', base64_decode(self::PNG), 'cover.png');

        $res = $this->call(['url' => 'https://cdn.example/cover.png']);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('not_allowed', json_encode($res->messages));
    }

    #[Test]
    public function a_session_caller_needs_the_media_csrf_token(): void
    {
        $this->asAdmin();
        Zend_Registry::getInstance()->offsetUnset('tiger.auth.stateless');
        $this->serve('https://cdn.example/cover.png', base64_decode(self::PNG), 'cover.png');

        $res = $this->call(['url' => 'https://cdn.example/cover.png']);
        $this->assertSame(0, (int) $res->result);
        $this->assertStringContainsString('core.api.error.csrf', json_encode($res->messages));
        $this->assertSame('Media_Form_Fetch', $res->data['csrf']['form']);
    }
}

/** The real service with the downloader swapped for a stand-in. */
final class FetchProbeService extends Media_Service_Media
{
    protected function _fetcher()
    {
        return new StubFetch(52428800);
    }
}

/** Answers only the URLs a test queued; anything else is refused the way a private address is. */
final class StubFetch extends Tiger_Media_Fetch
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
