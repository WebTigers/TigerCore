<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Cms;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tiger\Tests\Support\UnitTestCase;
use Tiger_Cms_Renderer;

/**
 * Tiger_Cms_Renderer embed lines — a module registers the third-party `<script src>` line an author copies
 * from another service, and the shortcode it stands for; the builder (a SAFE, script-free format) converts
 * the line instead of silently dropping it. Pins: raw and HTML-escaped tags convert, unmatched scripts are
 * left alone (stripping is the caller's call), the src must match the anchored rule, and a capture can
 * never break out of the shortcode it builds.
 */
#[CoversClass(Tiger_Cms_Renderer::class)]
final class RendererEmbedTest extends UnitTestCase
{
    private const SR = '^https://embed\.sliderrevolution\.com/[ig]/((?:ek|gk)_[a-z0-9]{6,64})/embed\.js$';

    protected function setUp(): void
    {
        parent::setUp();
        $this->reset();
        Tiger_Cms_Renderer::registerEmbed('RevSlider', self::SR, '[revslider key="$1"]');
    }

    protected function tearDown(): void
    {
        $this->reset();
        parent::tearDown();
    }

    private function reset(): void
    {
        (new ReflectionProperty(Tiger_Cms_Renderer::class, '_embeds'))->setValue(null, []);
    }

    #[Test]
    public function a_raw_embed_line_becomes_its_shortcode(): void
    {
        $in = '<p>a</p><script src="https://embed.sliderrevolution.com/g/gk_nxsiv46krwhv2hkblnm6/embed.js" async></script><p>b</p>';
        $this->assertSame('<p>a</p>[revslider key="gk_nxsiv46krwhv2hkblnm6"]<p>b</p>', Tiger_Cms_Renderer::convertEmbeds($in));
    }

    #[Test]
    public function attribute_order_quotes_and_case_do_not_matter(): void
    {
        $in = "<SCRIPT async src='https://EMBED.sliderrevolution.com/i/ek_abc123def/embed.js'>\n</SCRIPT>";
        $this->assertSame('[revslider key="ek_abc123def"]', Tiger_Cms_Renderer::convertEmbeds($in));
    }

    #[Test]
    public function an_escaped_line_pasted_as_text_converts_too(): void
    {
        $in = '<p>&lt;script src=&quot;https://embed.sliderrevolution.com/i/ek_abc123def/embed.js&quot; async&gt;&lt;/script&gt;</p>';
        $this->assertSame('<p>[revslider key="ek_abc123def"]</p>', Tiger_Cms_Renderer::convertEmbeds($in));
    }

    #[Test]
    public function scripts_no_rule_claims_are_left_exactly_as_they_were(): void
    {
        $in = '<script src="https://evil.example/embed.js"></script>'
            . '<script src="https://embed.sliderrevolution.com.evil.example/i/ek_abc123def/embed.js"></script>'
            . '<script>alert(1)</script>';
        $this->assertSame($in, Tiger_Cms_Renderer::convertEmbeds($in));
    }

    #[Test]
    public function a_capture_that_could_break_out_of_the_shortcode_is_refused(): void
    {
        Tiger_Cms_Renderer::registerEmbed('loose', '^https://cdn\.example/(.+)\.js$', '[thing id="$1"]');
        $in = '<script src=https://cdn.example/x"]evil[x.js></script>';
        $this->assertSame($in, Tiger_Cms_Renderer::convertEmbeds($in));
    }

    #[Test]
    public function embeds_lists_the_rules_for_the_builder(): void
    {
        $this->assertSame(
            [['name' => 'revslider', 'src' => self::SR, 'shortcode' => '[revslider key="$1"]']],
            Tiger_Cms_Renderer::embeds()
        );
    }

    #[Test]
    public function with_no_rules_the_html_is_untouched(): void
    {
        $this->reset();
        $in = '<script src="https://embed.sliderrevolution.com/i/ek_abc123def/embed.js"></script>';
        $this->assertSame($in, Tiger_Cms_Renderer::convertEmbeds($in));
    }
}
