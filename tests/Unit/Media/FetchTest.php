<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\UnitTestCase;
use Tiger_Media_Fetch;

/**
 * Tiger_Media_Fetch — the server-side URL download behind media/media/fetchUrl (TIGER-579).
 *
 * Two halves. The address guard is pure: which IPs a fetch may reach, which URLs are refused before
 * any connection, and that ONE private answer among several refuses the host. The transfer is run
 * against a real `php -S` server on loopback, through a subclass that lets 127.0.0.1 and the server's
 * port through and nothing else — so the redirect re-check, the redirect cap, the declared and the
 * streamed size cap, a non-2xx answer and the naming rules are each exercised on a real socket.
 */
#[CoversClass(Tiger_Media_Fetch::class)]
final class FetchTest extends UnitTestCase
{
    /** @var resource|null */
    private static $server;
    private static int $port = 0;
    private static string $docroot = '';

    public static function setUpBeforeClass(): void
    {
        self::$docroot = sys_get_temp_dir() . '/tiger-fetch-' . uniqid();
        mkdir(self::$docroot, 0777, true);
        file_put_contents(self::$docroot . '/router.php', <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
switch ($path) {
    case '/photo.png':   header('Content-Type: image/png'); echo str_repeat('a', 1000); break;
    case '/named':       header('Content-Disposition: attachment; filename="cover art.jpg"'); echo 'x'; break;
    case '/big':         header('Content-Type: application/octet-stream');   // no Content-Length: chunked
                         for ($i = 0; $i < 64; $i++) { echo str_repeat('b', 1024); flush(); } break;
    case '/declared':    header('Content-Length: 999999'); echo 'short'; break;
    case '/hop':         header('Location: /photo.png', true, 302); break;
    case '/loop':        header('Location: /loop', true, 302); break;
    case '/to-private':  header('Location: http://10.0.0.5/secret', true, 302); break;
    case '/to-metadata': header('Location: http://169.254.169.254/latest/meta-data/', true, 301); break;
    default:             http_response_code(404); echo 'nope';
}
PHP);
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
        fclose($sock);
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, self::$docroot . '/router.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes
        );
        for ($i = 0; $i < 50; $i++) {   // wait for it to listen
            $c = @fsockopen('127.0.0.1', self::$port);
            if ($c) { fclose($c); break; }
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) { proc_terminate(self::$server); proc_close(self::$server); }
        @unlink(self::$docroot . '/router.php');
        @rmdir(self::$docroot);
    }

    /** A fetcher that may reach only the loopback test server. */
    private function local(int $max = 4096): Tiger_Media_Fetch
    {
        return new LoopbackFetch($max, null, self::$port);
    }

    private function url(string $path): string
    {
        return 'http://127.0.0.1:' . self::$port . $path;
    }

    // ----- the address guard ---------------------------------------------------------------------

    public static function addresses(): array
    {
        return [
            'loopback'            => ['127.0.0.1', false],
            'loopback range'      => ['127.8.9.10', false],
            'this network'        => ['0.0.0.0', false],
            'private 10'          => ['10.1.2.3', false],
            'private 172.16'      => ['172.20.0.1', false],
            'private 192.168'     => ['192.168.1.1', false],
            'cloud metadata'      => ['169.254.169.254', false],
            'cgnat (alibaba md)'  => ['100.100.100.200', false],
            'benchmark'           => ['198.18.0.1', false],
            'documentation'       => ['203.0.113.7', false],
            'multicast'           => ['224.0.0.1', false],
            'broadcast'           => ['255.255.255.255', false],
            'v6 loopback'         => ['::1', false],
            'v6 unspecified'      => ['::', false],
            'v6 link-local'       => ['fe80::1', false],
            'v6 unique-local'     => ['fd00::1', false],
            'aws v6 metadata'     => ['fd00:ec2::254', false],
            'v4-mapped loopback'  => ['::ffff:127.0.0.1', false],
            'v4-mapped metadata'  => ['::ffff:169.254.169.254', false],
            'nat64 loopback'      => ['64:ff9b::7f00:1', false],
            'v6 documentation'    => ['2001:db8::1', false],
            '6to4'                => ['2002:7f00:1::', false],
            'garbage'             => ['not-an-ip', false],
            'public v4'           => ['8.8.8.8', true],
            'public v4 edge'      => ['172.32.0.1', true],
            'public v6'           => ['2606:4700:4700::1111', true],
            'v4-mapped public'    => ['::ffff:8.8.8.8', true],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function only_public_unicast_addresses_pass(string $ip, bool $public): void
    {
        $this->assertSame($public, Tiger_Media_Fetch::isPublicIp($ip), $ip);
    }

    #[Test]
    public function a_url_is_refused_before_any_connection_unless_it_is_plain_http_on_a_web_port(): void
    {
        $f = new Tiger_Media_Fetch(1024, static function () { return ['93.184.216.34']; });
        $this->assertSame('url', $f->target('ftp://example.com/a.png')['error'] ?? null);
        $this->assertSame('url', $f->target('file:///etc/passwd')['error'] ?? null);
        $this->assertSame('url', $f->target('gopher://example.com/')['error'] ?? null);
        $this->assertSame('url', $f->target('http://example.com:8080/a.png')['error'] ?? null, 'no port scanning');
        $this->assertSame('url', $f->target('http://user:pw@example.com/a.png')['error'] ?? null);
        $this->assertSame('url', $f->target('not a url')['error'] ?? null);
        $this->assertSame('93.184.216.34', $f->target('https://example.com/a.png')['ip'] ?? null);
    }

    #[Test]
    public function one_private_answer_among_several_refuses_the_host(): void
    {
        $f = new Tiger_Media_Fetch(1024, static function () { return ['93.184.216.34', '10.0.0.7']; });
        $this->assertSame('blocked', $f->target('https://rebind.example/a.png')['error'] ?? null);
    }

    #[Test]
    public function literal_and_bracketed_internal_addresses_are_refused(): void
    {
        $f = new Tiger_Media_Fetch(1024, static function () { return []; });
        $this->assertSame('blocked', $f->target('http://127.0.0.1/a.png')['error'] ?? null);
        $this->assertSame('blocked', $f->target('http://169.254.169.254/latest/meta-data/')['error'] ?? null);
        $this->assertSame('blocked', $f->target('http://[::1]/a.png')['error'] ?? null);
        $this->assertSame('blocked', $f->target('http://[fd00:ec2::254]/')['error'] ?? null);
        $this->assertSame('dns', $f->target('http://does-not-resolve.invalid/')['error'] ?? null);
    }

    #[Test]
    public function the_real_fetcher_refuses_loopback_without_connecting(): void
    {
        // The loopback test server is up; an unmodified fetcher must still never reach it.
        $res = (new Tiger_Media_Fetch(4096))->fetch($this->url('/photo.png'));
        $this->assertSame(['ok' => false, 'error' => 'url'], $res, 'non-web port');
        $res = (new Tiger_Media_Fetch(4096))->fetch('http://127.0.0.1/photo.png');
        $this->assertSame(['ok' => false, 'error' => 'blocked'], $res);
    }

    // ----- the transfer --------------------------------------------------------------------------

    #[Test]
    public function a_file_is_downloaded_with_its_name_and_type(): void
    {
        $res = $this->local()->fetch($this->url('/photo.png'));
        $this->assertTrue($res['ok']);
        $this->assertSame(1000, $res['size']);
        $this->assertSame(1000, filesize($res['path']));
        $this->assertSame('photo.png', $res['filename']);
        $this->assertSame('image/png', $res['content_type']);
        unlink($res['path']);
    }

    #[Test]
    public function content_disposition_names_the_file(): void
    {
        $res = $this->local()->fetch($this->url('/named'));
        $this->assertSame('cover art.jpg', $res['filename']);
        unlink($res['path']);
    }

    #[Test]
    public function a_redirect_is_followed_and_rechecked(): void
    {
        $res = $this->local()->fetch($this->url('/hop'));
        $this->assertTrue($res['ok']);
        $this->assertSame($this->url('/photo.png'), $res['final_url']);
        unlink($res['path']);

        $this->assertSame(['ok' => false, 'error' => 'blocked'], $this->local()->fetch($this->url('/to-private')));
        $this->assertSame(['ok' => false, 'error' => 'blocked'], $this->local()->fetch($this->url('/to-metadata')));
    }

    #[Test]
    public function redirects_are_capped(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'redirects'], $this->local()->fetch($this->url('/loop')));
    }

    #[Test]
    public function the_size_cap_holds_whether_or_not_the_server_declares_a_length(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'too_large'], $this->local(4096)->fetch($this->url('/declared')),
            'a declared Content-Length over the cap is refused before the body');
        $this->assertSame(['ok' => false, 'error' => 'too_large'], $this->local(4096)->fetch($this->url('/big')),
            'a chunked body is cut off mid-stream at the cap');
        $res = $this->local(70000)->fetch($this->url('/big'));
        $this->assertTrue($res['ok'], 'the same body under a larger cap downloads');
        unlink($res['path']);
    }

    #[Test]
    public function a_non_success_answer_is_an_error_and_leaves_no_file(): void
    {
        $before = glob(sys_get_temp_dir() . '/tgfetch*') ?: [];
        $this->assertSame(['ok' => false, 'error' => 'http'], $this->local()->fetch($this->url('/missing')));
        $this->assertSame(count($before), count(glob(sys_get_temp_dir() . '/tgfetch*') ?: []), 'temp file removed');
    }
}

/** Lets exactly the loopback test server through; every other rule is the real one. */
final class LoopbackFetch extends Tiger_Media_Fetch
{
    private static int $testPort = 0;

    public function __construct(int $maxBytes, ?callable $resolver, int $port)
    {
        parent::__construct($maxBytes, $resolver);
        self::$testPort = $port;
    }

    public static function allowedPort(int $port): bool
    {
        return $port === self::$testPort || parent::allowedPort($port);
    }

    public static function isPublicIp(string $ip): bool
    {
        return $ip === '127.0.0.1' || parent::isPublicIp($ip);
    }
}
