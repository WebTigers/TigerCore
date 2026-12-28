<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use System_Service_Modules;
use Tiger\Tests\Support\UnitTestCase;
use Tiger_Log;
use Tiger_Module_Installer;
use TypeError;
use ZipArchive;
use Zend_Config;
use Zend_Log;
use Zend_Log_Writer_Mock;
use Zend_Registry;
use Zend_Translate;

/**
 * A failed module install reports the installer's own reason, and logs it.
 *
 * The three install paths (URL, upload, licensed) used to catch every Throwable and answer
 * "Install failed — please try again." with nothing logged, so a customer uploading a theme whose
 * theme.json sat one folder too deep got that line twice and nobody could say why. The installer
 * already throws RuntimeExceptions written for the person installing; System_Service_Modules::
 * _installFailed() now shows that reason, hides anything that isn't one (a PHP error can carry
 * internals), and logs every failure.
 */
#[CoversClass(System_Service_Modules::class)]
final class InstallFailedMessageTest extends UnitTestCase
{
    private Zend_Log_Writer_Mock $log;
    private ?string $tmp = null;

    protected function setUp(): void
    {
        parent::setUp();
        Zend_Registry::set('Zend_Config', new Zend_Config(['tiger' => ['log' => ['writer' => 'null']]]));
        $strings = require TIGER_CORE_PATH . '/modules/system/languages/en/system.php';
        Zend_Registry::set('Zend_Translate', new Zend_Translate(['adapter' => 'array', 'content' => $strings, 'locale' => 'en']));

        // Capture Tiger_Log in memory: a Zend_Log with a mock writer in place of the built logger.
        Tiger_Log::reset();
        $this->log = new Zend_Log_Writer_Mock();
        $logger    = new Zend_Log($this->log);
        (new ReflectionProperty(Tiger_Log::class, '_log'))->setValue(null, $logger);
    }

    protected function tearDown(): void
    {
        Tiger_Log::reset();
        if (Zend_Registry::isRegistered('Zend_Translate')) { Zend_Registry::getInstance()->offsetUnset('Zend_Translate'); }
        if ($this->tmp !== null) { @unlink($this->tmp); }
        parent::tearDown();
    }

    /** Run the helper on a fresh service (no action, so nothing dispatches) and return its response. */
    private function failWith(\Throwable $e, string $source = 'upload'): object
    {
        $svc = new System_Service_Modules([]);
        (new ReflectionMethod($svc, '_installFailed'))->invoke($svc, $e, $source);
        return $svc->getResponse();
    }

    private function message(object $res): string
    {
        return (string) ($res->messages[0]->message ?? '');
    }

    #[Test]
    public function an_installer_refusal_is_shown_with_its_reason(): void
    {
        $res = $this->failWith(new RuntimeException('application/modules is not writable.'));

        $this->assertSame(0, $res->result);
        $this->assertSame('Install failed: application/modules is not writable.', $this->message($res));
        $this->assertSame('error', $res->messages[0]->class);
    }

    #[Test]
    public function a_package_with_its_manifest_too_deep_names_that_problem(): void
    {
        // The customer's case: <zip>/site/tiger/theme.json — the manifest is two folders down, so
        // neither the root nor the single top-level folder holds it.
        $this->tmp = tempnam(sys_get_temp_dir(), 'tigerzip') . '.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('site/tiger/theme.json', json_encode(['key' => 'author', 'name' => 'Author']));
        $zip->addFromString('site/README.md', 'hello');
        $zip->close();

        try {
            Tiger_Module_Installer::installFromUpload($this->tmp);
            $this->fail('the installer should refuse a package whose manifest is not at its root');
        } catch (RuntimeException $e) {
            $res = $this->failWith($e);
        }

        $this->assertSame('Install failed: Package has no valid module.json or theme.json at its root.', $this->message($res));
    }

    #[Test]
    public function an_unexpected_error_does_not_leak_its_internals(): void
    {
        $res = $this->failWith(new TypeError('Argument #1 ($x) must be of type array, string given, called in /var/www/x.php'));

        $msg = $this->message($res);
        $this->assertStringNotContainsString('/var/www', $msg);
        $this->assertSame('Install failed with an unexpected error. The details are in the system log.', $msg);
    }

    #[Test]
    public function every_failure_is_logged_with_its_source_and_reason(): void
    {
        $this->failWith(new RuntimeException('Invalid module slug \'Bad Slug\'.'), 'url');

        $events = array_values(array_filter($this->log->events, static fn ($ev) => $ev['message'] === 'module.install.failed'));
        $this->assertCount(1, $events);
        $ctx = $events[0]['context'];
        $this->assertSame('url', $ctx['source']);
        $this->assertSame(RuntimeException::class, $ctx['class']);
        $this->assertSame('Invalid module slug \'Bad Slug\'.', $ctx['error']);
        $this->assertSame(Zend_Log::ERR, $events[0]['priority']);
    }

    #[Test]
    public function an_already_installed_module_keeps_its_own_message_and_is_not_logged_as_a_failure(): void
    {
        $res = $this->failWith(new RuntimeException('exists', Tiger_Module_Installer::E_ALREADY_INSTALLED));

        $this->assertStringContainsString('already installed', $this->message($res));
        $this->assertSame([], array_filter($this->log->events, static fn ($ev) => $ev['message'] === 'module.install.failed'));
    }
}
