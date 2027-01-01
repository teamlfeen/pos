<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_show_app_name_logo_and_favicon(): void
    {
        // الاسم والشعار من config/brand (لفين، TAS-2915)، والشعار SVG يتبع الوضعين الفاتح والداكن
        foreach (['/', '/login', '/signup'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('aria-label="لفين"', $html, $url);
            $this->assertStringContainsString('fill="currentColor"', $html, $url);
            $this->assertStringContainsString('brand/favicon.png', $html, $url);
            $this->assertStringNotContainsStringIgnoringCase('roydigi', $html, $url);
        }
    }

    public function test_brand_assets_exist(): void
    {
        foreach (['mark.png', 'logo.png', 'logo-dark.png', 'favicon.png', 'favicon-32.png', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png', 'lfeen.svg', 'lfeen-white.svg', 'lfeen-mark.svg', 'lfeen-mark-white.svg'] as $f) {
            $this->assertFileExists(public_path('brand/'.$f));
        }
    }
}
