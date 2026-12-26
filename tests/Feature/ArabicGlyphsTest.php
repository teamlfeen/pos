<?php

namespace Tests\Feature;

use App\Support\ArabicGlyphs;
use Tests\TestCase;

/** اسم المتجر بخط Cairo Bold في صورة بطاقة المحفظة (بلاغ حسن 25/12): حروف متصلة بأشكالها ومرتبة للرسم من اليسار */
class ArabicGlyphsTest extends TestCase
{
    private function cps(string $s): array
    {
        return array_map(fn ($c) => sprintf('%04X', mb_ord($c)), mb_str_split($s));
    }

    public function test_letters_take_their_joined_forms_and_the_word_is_reversed(): void
    {
        // كيان: ك أول، ي وسط، ا آخر، ن منفرد (الحرف نفسه لأن Cairo لا يضم المنفرد في Forms-B)، معكوسة
        $this->assertSame(['0646', 'FE8E', 'FEF4', 'FEDB'], $this->cps(ArabicGlyphs::visual('كيان')));
        // لام ألف مدمجة، وأول الكلمة منفردة
        $this->assertSame(['FEFB'], $this->cps(ArabicGlyphs::visual('لا')));
        // الملا: ا منفردة، ل أول، م وسط، لا متصلة بما قبلها
        $this->assertSame(['FEFC', 'FEE4', 'FEDF', '0627'], $this->cps(ArabicGlyphs::visual('الملا')));
    }

    public function test_words_run_right_to_left_and_latin_keeps_its_order(): void
    {
        $this->assertSame('Cookie Me', ArabicGlyphs::visual('Cookie Me'));
        // النص العربي: الكلمات من اليمين، وV60 يبقى كما هو في طرفه الأيسر
        $this->assertStringStartsWith('V60 ', ArabicGlyphs::visual('كوفي رشا V60'));
        // النص اللاتيني أولًا: يبقى في اليسار، والعربي بعده من اليمين
        $this->assertStringStartsWith('Kyan Cafe ', ArabicGlyphs::visual('Kyan Cafe بلا شعار'));
        $this->assertStringEndsWith(ArabicGlyphs::visual('بلا'), ArabicGlyphs::visual('Kyan Cafe بلا شعار'));
    }

    /** ارتفاع نص الاسم في صورة الشعار نسبةً إلى ارتفاعها بجانب الشعار: السطر قرابة النصف، والسطران أكثر */
    private function inkHeight(string $name): float
    {
        // شعار مربع 50 نقطة (150 بكسل في @3x)، والاسم بعده
        $tile = imagecreatetruecolor(450, 450);
        ob_start();
        imagepng($tile);
        $png = (new \ReflectionMethod(\App\Wallet\Images::class, 'wordmark'))->invoke(null, (string) ob_get_clean(), $name, '#ffffff', 3);
        $im = imagecreatefromstring($png);
        $rows = [];
        for ($y = 0; $y < imagesy($im); $y++) {
            for ($x = 160; $x < imagesx($im); $x++) {
                if ((imagecolorat($im, $x, $y) >> 24 & 0x7F) < 64) {
                    $rows[] = $y;
                    break;
                }
            }
        }

        return (max($rows) - min($rows) + 1) / imagesy($im);
    }

    public function test_the_name_stays_on_one_line_before_it_breaks_at_its_separator(): void
    {
        // يصغر حتى 13 نقطة في سطر واحد قبل أن ينقسم (كان ينقسم «في اي» / «بي | VIP»)
        $this->assertLessThan(0.55, $this->inkHeight('في اي بي | VIP'));
        // والطويل ينقسم عند الفاصل، والفاصل لا يُرسم: سطران
        $this->assertGreaterThan(0.65, $this->inkHeight('مطعم السعادة - فرع الرياض'));
    }
}
