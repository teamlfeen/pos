<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/** ترقيم الصفحات على الجوال (TAS-3927): أرقام الصفحات مخفية تحت sm، فلا تتجاوز الشاشة مع كثرة الصفحات */
class PaginationViewTest extends TestCase
{
    public function test_page_numbers_are_hidden_on_small_screens(): void
    {
        $html = (string) (new LengthAwarePaginator(range(1, 24), 24 * 18, 24, 5, ['path' => '/library']))->links('pagination.lfeen');
        preg_match_all('/<(?:a|span)\b[^>]*class="([^"]*h-9[^"]*)"[^>]*>\s*\d+\s*<\/(?:a|span)>/u', $html, $m);

        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $class) {
            $classes = preg_split('/\s+/', trim($class));
            $this->assertContains('hidden', $classes);
            $this->assertNotContains('inline-grid', $classes, 'inline-grid يغلب hidden فتظهر كل الأرقام على الجوال');
        }
    }
}
