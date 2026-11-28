<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_show_app_name_logo_and_favicon(): void
    {
        config(['app.name' => 'roydigi.com']);

        foreach (['/', '/login', '/signup'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('roydigi.com', $html, $url);
            $this->assertStringContainsString('brand/mark.png', $html, $url);
            $this->assertStringContainsString('brand/favicon.png', $html, $url);
        }
    }

    public function test_brand_assets_exist(): void
    {
        foreach (['mark.png', 'logo.png', 'favicon.png', 'apple-touch-icon.png'] as $f) {
            $this->assertFileExists(public_path('brand/'.$f));
        }
    }
}
