<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use System_Widget_Environment;
use Tiger\Tests\Support\UnitTestCase;
use Tiger_Environment;
use Zend_Config;
use Zend_Registry;

/**
 * Tiger_Environment + the "PHP limits" card (TIGER-586).
 *
 * The case that started it: a site on stock PHP (2 MB file / 8 MB request) took a module zip over 8 MB. PHP
 * threw the request away and the caller saw "no service was specified". These pin that such a request is
 * recognised and explained (size, the site's limit, how to raise it), that a file over upload_max_filesize is
 * too, and that the card and the agent report flag the stock limits as low.
 */
#[CoversClass(Tiger_Environment::class)]
#[CoversClass(System_Widget_Environment::class)]
final class EnvironmentTest extends UnitTestCase
{
    private $savedConfig = null;

    /** Stock PHP: what ocelot ran with when the upload failed. */
    private const STOCK = [
        'upload_max_filesize' => '2M', 'post_max_size' => '8M', 'memory_limit' => '128M',
        'max_execution_time' => '30', 'max_input_time' => '60', 'max_input_vars' => '1000', 'max_file_uploads' => '20',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedConfig = Zend_Registry::isRegistered('Zend_Config') ? Zend_Registry::get('Zend_Config') : null;
        Zend_Registry::set('Zend_Config', new Zend_Config([]));
        $this->ini(self::STOCK);
    }

    protected function tearDown(): void
    {
        Tiger_Environment::setIniReader(null);
        if ($this->savedConfig !== null) { Zend_Registry::set('Zend_Config', $this->savedConfig); }
        else { Zend_Registry::getInstance()->offsetUnset('Zend_Config'); }
        parent::tearDown();
    }

    private function ini(array $values): void
    {
        Tiger_Environment::setIniReader(static fn (string $k) => $values[$k] ?? false);
    }

    private function hosted(): void
    {
        Zend_Registry::set('Zend_Config', new Zend_Config(['tiger' => ['panel' => ['account_id' => 'a1', 'api_url' => 'https://127.0.0.1:2144/server/owner']]]));
    }

    #[Test]
    public function ini_sizes_read_as_bytes_and_zero_or_minus_one_mean_no_limit(): void
    {
        $this->assertSame(2097152, Tiger_Environment::toBytes('2M'));
        $this->assertSame(524288, Tiger_Environment::toBytes('512K'));
        $this->assertSame(1073741824, Tiger_Environment::toBytes('1G'));
        $this->assertSame(8388608, Tiger_Environment::toBytes('8388608'));
        $this->assertSame(0, Tiger_Environment::toBytes('-1'));
        $this->assertSame(0, Tiger_Environment::toBytes('0'));
        $this->assertSame(0, Tiger_Environment::toBytes(''));
        $this->assertSame('2 MB', Tiger_Environment::formatBytes(2097152));
        $this->assertSame('8.5 MB', Tiger_Environment::formatBytes(8912896));
        $this->assertSame('800 B', Tiger_Environment::formatBytes(800));
    }

    #[Test]
    public function the_upload_limit_is_the_smaller_of_file_and_request(): void
    {
        $this->assertSame(2097152, Tiger_Environment::uploadLimit());
        $this->ini(['upload_max_filesize' => '128M', 'post_max_size' => '64M']);
        $this->assertSame(67108864, Tiger_Environment::uploadLimit(), 'a request limit below the file limit is the real cap');
        $this->ini(['upload_max_filesize' => '0', 'post_max_size' => '0']);
        $this->assertSame(0, Tiger_Environment::uploadLimit());
    }

    #[Test]
    public function stock_php_upload_limits_are_flagged_low_and_raised_ones_are_not(): void
    {
        $r = Tiger_Environment::report();
        $this->assertSame(['upload_max_filesize', 'post_max_size'], $r['low']);
        $this->assertSame('2 MB', $r['upload_limit']['display']);

        $this->ini(['upload_max_filesize' => '64M', 'post_max_size' => '64M', 'memory_limit' => '-1', 'max_execution_time' => '0']
            + self::STOCK);
        $r = Tiger_Environment::report();
        $this->assertSame([], $r['low'], 'raised sizes, unlimited memory and no time limit are not low');
    }

    #[Test]
    public function a_post_php_discarded_for_size_is_explained_with_the_limit_and_the_fix(): void
    {
        $server = ['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => (string) (12 * 1048576)];

        $msg = Tiger_Environment::oversizedRequest($server, [], []);

        $this->assertNotNull($msg);
        $this->assertStringContainsString('12 MB', $msg, 'names the upload size');
        $this->assertStringContainsString('2 MB', $msg, 'names the largest file the site takes');
        $this->assertStringContainsString('upload_max_filesize', $msg, 'says what to raise');
    }

    #[Test]
    public function an_ordinary_request_is_never_reported_as_too_large(): void
    {
        $big = (string) (12 * 1048576);
        $this->assertNull(Tiger_Environment::oversizedRequest(['REQUEST_METHOD' => 'GET', 'CONTENT_LENGTH' => $big], [], []));
        $this->assertNull(Tiger_Environment::oversizedRequest(['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '4096'], [], []));
        $this->assertNull(Tiger_Environment::oversizedRequest(['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => $big], ['module' => 'x'], []),
            'a body PHP kept was not discarded');
        $this->ini(['post_max_size' => '0'] + self::STOCK);
        $this->assertNull(Tiger_Environment::oversizedRequest(['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => $big], [], []),
            'no request limit means nothing was discarded for size');
    }

    #[Test]
    public function a_file_over_the_limit_gets_the_limit_and_other_upload_errors_do_not(): void
    {
        $msg = Tiger_Environment::uploadErrorMessage(UPLOAD_ERR_INI_SIZE);
        $this->assertNotNull($msg);
        $this->assertStringContainsString('2 MB', $msg);
        $this->assertNotNull(Tiger_Environment::uploadErrorMessage(UPLOAD_ERR_FORM_SIZE));
        $this->assertNull(Tiger_Environment::uploadErrorMessage(UPLOAD_ERR_PARTIAL));
        $this->assertNull(Tiger_Environment::uploadErrorMessage(UPLOAD_ERR_NO_FILE));
    }

    #[Test]
    public function on_tigerhosting_the_fix_points_at_the_control_panel_php_screen(): void
    {
        $this->assertStringNotContainsString(Tiger_Environment::PANEL_PHP_PATH, Tiger_Environment::howToRaise());
        $this->hosted();
        $this->assertTrue(Tiger_Environment::isHosted());
        $this->assertStringContainsString(Tiger_Environment::PANEL_PHP_PATH, Tiger_Environment::howToRaise());
        $this->assertStringContainsString(Tiger_Environment::PANEL_PHP_PATH, (string) Tiger_Environment::uploadErrorMessage(UPLOAD_ERR_INI_SIZE));
    }

    #[Test]
    public function the_card_lists_every_limit_and_warns_when_some_are_low(): void
    {
        $html = (new System_Widget_Environment())->render();
        foreach (array_keys(Tiger_Environment::DIRECTIVES) as $key) {
            $this->assertStringContainsString($key, $html, $key . ' is listed');
        }
        $this->assertStringContainsString('alert-warning', $html, 'stock upload limits warn');
        $this->assertSame(2, substr_count($html, 'text-bg-warning'), 'exactly the two low limits are badged');
        $this->assertStringContainsString(PHP_VERSION, $html);

        $this->ini(['upload_max_filesize' => '64M', 'post_max_size' => '64M'] + self::STOCK);
        $html = (new System_Widget_Environment())->render();
        $this->assertStringNotContainsString('alert-warning', $html);
        $this->assertStringNotContainsString('text-bg-warning', $html);
    }
}
