<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** TAS-3918: اسم النظام الظاهر «نظام لفين | LFEEN System»، فلا يعود الاسم القديم إلى أي نص يصل المستخدم */
class BrandNameTest extends TestCase
{
    public function test_no_user_facing_text_names_the_system_the_cashier_system(): void
    {
        $files = Finder::create()->files()->in([app_path(), resource_path('views'), resource_path('js'), lang_path()])->name(['*.php', '*.js', '*.json']);
        $hits = [];
        foreach ($files as $f) {
            if (preg_match('/نظام الكاشير|cashier system|कैशियर सिस्टम|ক্যাশিয়ার সিস্টেম/iu', $f->getContents())) {
                $hits[] = $f->getRelativePathname();
            }
        }
        $this->assertSame([], $hits);
    }
}
