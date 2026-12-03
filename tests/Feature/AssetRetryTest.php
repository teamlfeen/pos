<?php

namespace Tests\Feature;

use Tests\TestCase;

/** صفحة قديمة في ذاكرة المتصفح تطلب ملفات بناء محذوف: التنسيق والسكربت يعيدان تحميل الصفحة مرة واحدة عند الفشل */
class AssetRetryTest extends TestCase
{
    public function test_vite_tags_reload_the_page_once_when_an_asset_fails(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<link rel="stylesheet"[^>]*onerror="[^"]*vite-retry[^"]*location\.reload\(\)/', $html);
        $this->assertMatchesRegularExpression('/<script type="module"[^>]*onerror="[^"]*vite-retry/', $html);
    }
}
