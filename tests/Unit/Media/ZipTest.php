<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tiger_Media_Zip;
use Tiger_Model_Media;
use ZipArchive;

/**
 * Tiger_Media_Zip + the folder normaliser (TIGER-581).
 *
 * Real archives built with ZipArchive in a temp dir. What is pinned: noise is skipped, a traversal
 * entry name is only ever RETURNED (its folder is refused by the normaliser) and never written by path,
 * each cap refuses (file count, declared total, a single over-cap entry cut off while streaming), and
 * the folder rules hold.
 */
#[CoversClass(Tiger_Media_Zip::class)]
#[CoversClass(Tiger_Model_Media::class)]
final class ZipTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class)) { $this->markTestSkipped('ext-zip not loaded'); }
        $this->dir = sys_get_temp_dir() . '/tiger-zip-test-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) { @unlink($f); }
        @rmdir($this->dir);
    }

    /** @param array<string,string> $files name => bytes (a name ending in / is a directory entry) */
    private function zip(array $files): string
    {
        $path = $this->dir . '/' . uniqid() . '.zip';
        $z = new ZipArchive();
        $z->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $bytes) {
            if (substr($name, -1) === '/') { $z->addEmptyDir(rtrim($name, '/')); } else { $z->addFromString($name, $bytes); }
        }
        $z->close();
        return $path;
    }

    #[Test]
    public function it_lists_real_files_and_skips_directories_and_noise(): void
    {
        $path = $this->zip([
            'site/'                       => '',
            'site/img/hero.png'           => 'png-bytes',
            'site/index.html'             => '<html>',
            'readme.txt'                  => 'hi',
            '__MACOSX/site/._hero.png'    => 'fork',
            'site/.DS_Store'              => 'junk',
            '.git/config'                 => 'secret',
        ]);
        $zip  = new Tiger_Media_Zip($path, 1000);
        $open = $zip->open();
        $zip->close();

        $this->assertTrue($open['ok']);
        $paths = array_column($open['entries'], 'path');
        sort($paths);
        $this->assertSame(['readme.txt', 'site/img/hero.png', 'site/index.html'], $paths);
        $this->assertSame(3, $open['skipped']);
        $hero = $open['entries'][array_search('site/img/hero.png', array_column($open['entries'], 'path'))];
        $this->assertSame('site/img', $hero['dir']);
        $this->assertSame('hero.png', $hero['name']);
    }

    #[Test]
    public function an_entry_streams_into_a_temp_file_never_its_stored_path(): void
    {
        $path = $this->zip(['../../escape.txt' => 'payload', 'ok/a.txt' => 'aaa']);
        $zip  = new Tiger_Media_Zip($path, 1000);
        $open = $zip->open();
        $this->assertTrue($open['ok']);

        $bad = $open['entries'][array_search('../../escape.txt', array_column($open['entries'], 'path'))];
        $this->assertSame('../..', $bad['dir'], 'the name is reported as-is');
        $this->assertNull(Tiger_Model_Media::normalizeFolder($bad['dir']), 'and its folder is refused');

        $got = $zip->extract($bad['index']);
        $zip->close();
        $this->assertTrue($got['ok']);
        $this->assertSame('payload', file_get_contents($got['path']));
        $this->assertStringStartsWith(realpath(sys_get_temp_dir()) ?: sys_get_temp_dir(), realpath($got['path']));
        $this->assertFileDoesNotExist(dirname($this->dir, 2) . '/escape.txt');
        @unlink($got['path']);
    }

    #[Test]
    public function too_many_files_or_too_many_declared_bytes_refuse_the_archive(): void
    {
        $files = [];
        for ($i = 0; $i < 5; $i++) { $files["f$i.txt"] = str_repeat('x', 100); }
        $path = $this->zip($files);

        $open = (new Tiger_Media_Zip($path, 1000, 4))->open();
        $this->assertSame(['ok' => false, 'error' => 'too_many'], $open);

        $open = (new Tiger_Media_Zip($path, 1000, 10, 499))->open();
        $this->assertSame(['ok' => false, 'error' => 'too_large'], $open);

        $this->assertTrue((new Tiger_Media_Zip($path, 1000, 5, 500))->open()['ok']);
    }

    #[Test]
    public function an_entry_over_the_per_file_cap_is_cut_off_while_streaming(): void
    {
        $path = $this->zip(['big.bin' => str_repeat('z', 200000), 'small.txt' => 'ok']);
        $zip  = new Tiger_Media_Zip($path, 100000);
        $open = $zip->open();
        $byPath = array_column($open['entries'], null, 'path');

        $before = glob(sys_get_temp_dir() . '/tgzip*') ?: [];
        $this->assertSame(['ok' => false, 'error' => 'too_large'], $zip->extract($byPath['big.bin']['index']));
        $this->assertSame($before, glob(sys_get_temp_dir() . '/tgzip*') ?: [], 'the partial temp file is removed');

        $small = $zip->extract($byPath['small.txt']['index']);
        $zip->close();
        $this->assertTrue($small['ok']);
        $this->assertSame(2, $small['size']);
        @unlink($small['path']);
    }

    #[Test]
    public function not_a_zip_is_recognised_by_its_bytes(): void
    {
        $txt = $this->dir . '/notes.zip';
        file_put_contents($txt, 'just text');
        $this->assertFalse(Tiger_Media_Zip::isZip($txt));
        $this->assertSame(['ok' => false, 'error' => 'invalid'], (new Tiger_Media_Zip($txt, 1000))->open());
        $this->assertTrue(Tiger_Media_Zip::isZip($this->zip(['a.txt' => 'a'])));
    }

    /** @return array<string, array{0:mixed, 1:?string}> */
    public static function folders(): array
    {
        return [
            'root'               => ['', ''],
            'null is root'       => [null, ''],
            'slashes trimmed'    => ['/assets/img/', 'assets/img'],
            'doubled slashes'    => ['assets//img', 'assets/img'],
            'backslashes'        => ['assets\\img', 'assets/img'],
            'dot segments'       => ['./assets/./img', 'assets/img'],
            'names trimmed'      => [' assets / img ', 'assets/img'],
            'unicode kept'       => ['Fotos/Été 2026', 'Fotos/Été 2026'],
            'parent refused'     => ['assets/../etc', null],
            'leading parent'     => ['../x', null],
            'control refused'    => ["a\x00b", null],
            'invalid utf8'       => ["caf\xE9", null],
            'array refused'      => [['a'], null],
            'long name refused'  => [str_repeat('a', 101), null],
            'too deep refused'   => [implode('/', array_fill(0, 21, 'd')), null],
            'too long refused'   => [implode('/', array_fill(0, 3, str_repeat('b', 90))), null],
        ];
    }

    #[Test]
    #[DataProvider('folders')]
    public function the_folder_normaliser(mixed $in, ?string $out): void
    {
        $this->assertSame($out, Tiger_Model_Media::normalizeFolder($in));
    }

    #[Test]
    public function join_folder_puts_a_relative_path_under_a_base(): void
    {
        $this->assertSame('site/img', Tiger_Model_Media::joinFolder('site', 'img'));
        $this->assertSame('img', Tiger_Model_Media::joinFolder('', 'img'));
        $this->assertSame('site', Tiger_Model_Media::joinFolder('site', ''));
        $this->assertNull(Tiger_Model_Media::joinFolder('site', '../x'));
    }
}
