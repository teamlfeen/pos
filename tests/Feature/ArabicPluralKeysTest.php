<?php

namespace Tests\Feature;

use Tests\TestCase;

class ArabicPluralKeysTest extends TestCase
{
    /**
     * TAS-3101: ‏trans_choice بمفتاح عربي غير موجود في lang/ar.json يرجع إلى fallback_locale (en)،
     * فتظهر الجملة بالإنجليزية في الواجهة العربية («7 recovery codes left.»). كل مفتاح عربي يجب أن يكون في ar.json.
     */
    public function test_every_arabic_trans_choice_key_is_in_ar_json(): void
    {
        $ar = json_decode(file_get_contents(lang_path('ar.json')), true);
        $files = new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path(), \FilesystemIterator::SKIP_DOTS)), '#/(app|resources/views)/.+\.php$#');
        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/trans_choice\(\s*'((?:[^'\\\\]|\\\\.)*)'/u", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $key = str_replace("\\'", "'", $key);
                if (preg_match('/\p{Arabic}/u', $key) && ! isset($ar[$key])) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertSame([], $missing);
        app()->setLocale('ar');
        $this->assertSame('بقيت 7 رموز استرداد.', trans_choice('{1} بقي رمز استرداد واحد.|{2} بقي رمزا استرداد.|[3,*] بقيت :count رموز استرداد.', 7));
    }
}
