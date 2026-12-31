<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace Tiger\Tests\Unit\Blog;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tiger\Tests\Support\UnitTestCase;

/**
 * The article editor saves with `new FormData(#ed-form)`, so a field only reaches Blog_Service_Post::save when
 * it is INSIDE that form. The "Post settings" drawer once sat after `</form>` (with a `form=` attribute on a
 * `<div>`, which associates nothing): status, categories, tags, excerpt, slug and every SEO field were never
 * sent, so publishing silently didn't, and each save blanked the excerpt and SEO fields. These pin that every
 * form element the view renders lies between the form's open and close tags.
 */
#[CoversNothing]
final class EditorFormScopeTest extends UnitTestCase
{
    private const VIEW = 'modules/blog/views/scripts/post/edit.phtml';

    /** The view source, plus the offsets of `<form id="ed-form"` and its `</form>`. */
    private function view(): array
    {
        $src = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::VIEW);
        $open  = strpos($src, '<form id="ed-form"');
        $close = strpos($src, '</form>', (int) $open);
        $this->assertNotFalse($open, 'the editor form is rendered');
        $this->assertNotFalse($close, 'the editor form is closed');
        $this->assertSame(1, substr_count($src, '<form'), 'one form on the editor — no nested or second form');
        return [$src, $open, $close];
    }

    #[Test]
    public function every_rendered_field_is_inside_the_editor_form(): void
    {
        [$src, $open, $close] = $this->view();
        preg_match_all('/\$el\(\'([a-z_]+)\'\)/', $src, $m, PREG_OFFSET_CAPTURE);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as [$name, $at]) {
            $this->assertTrue($at > $open && $at < $close, "field '$name' is rendered outside #ed-form, so it never saves");
        }
    }

    #[Test]
    public function the_post_settings_drawer_fields_are_among_them(): void
    {
        [$src, $open, $close] = $this->view();
        $inside = substr($src, $open, $close - $open);
        $this->assertStringContainsString('id="ed-settings"', $inside, 'the Post settings drawer is inside the form');
        foreach (['status', 'published_at', 'categories', 'tags', 'excerpt', 'seo_title', 'seo_description', 'canonical', 'slug'] as $f) {
            $this->assertStringContainsString("\$el('$f')", $inside, "drawer field '$f' submits with the article");
        }
    }
}
