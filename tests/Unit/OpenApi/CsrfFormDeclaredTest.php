<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\OpenApi;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tiger_OpenApi_Generator;

/**
 * Every core `/api` method that validates a form names it (TIGER-580).
 *
 * `tiger/csrf/get` finds an operation's token form from its docblock — `@apiCsrf <Form>`, else
 * `@apiRequest <Form>`. A method that builds `new X_Form_Y` in its body but names neither leaves an agent
 * with "unknown"; one that says `@apiRequest none` and still checks a form's token would be answered
 * "no token needed" and then refused. This scans core's services and fails on either.
 */
#[CoversClass(Tiger_OpenApi_Generator::class)]
final class CsrfFormDeclaredTest extends TestCase
{
    #[Test]
    public function every_method_that_validates_a_form_names_it(): void
    {
        $root  = dirname(__DIR__, 3);
        $files = array_merge(glob($root . '/modules/*/services/*.php') ?: [], glob($root . '/library/Tiger/Service/*.php') ?: []);
        $this->assertNotEmpty($files);

        $missing = [];
        foreach ($files as $file) {
            $src = (string) file_get_contents($file);
            preg_match_all('/(\/\*\*(?:(?!\*\/).)*?\*\/)?\s*public function (\w+)\s*\(array \$params\)[^{]*\{/s', $src, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($ms as $m) {
                $doc  = $m[1][0] ?? '';
                $name = $m[2][0];
                $rest = substr($src, $m[0][1] + strlen($m[0][0]));
                $body = preg_split('/\n    (?:public|protected|private) function /', $rest, 2)[0];
                if (!preg_match_all('/new\s+([A-Z]\w*_Form_\w+)\s*\(/', $body, $f)) { continue; }
                $forms = array_unique($f[1]);

                $named = [];
                if (preg_match('/@apiCsrf\s+(\S+)/', $doc, $c))    { $named[] = $c[1]; }
                if (preg_match('/@apiRequest\s+(\S+)/', $doc, $r)) { $named[] = $r[1]; }
                if (!array_intersect($forms, $named)) {
                    $missing[] = str_replace($root . '/', '', $file) . '::' . $name . ' validates ' . implode(', ', $forms)
                        . ' but names ' . ($named ? implode(', ', $named) : 'no form');
                }
            }
        }

        $this->assertSame([], $missing, "Name the form with @apiRequest <Form>, or @apiCsrf <Form> for a token-only call:\n" . implode("\n", $missing));
    }
}
