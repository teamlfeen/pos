<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Branch;

/**
 * تلميح ملاحظة الصنف واقتراحاتها السريعة حسب نوع نشاط الفرع (TAS-3690): المنيو الإلكتروني وملاحظة المطبخ في نقطة البيع.
 * محل الحلويات لا يُقترح عليه «بدون بصل»، ولغير الأنواع المعروفة تلميح عام لا يذكر مكوّنًا بعينه.
 */
class NoteHints
{
    /** المجموعات: [تلميح المنيو، تلميح ملاحظة المطبخ، الاقتراحات] */
    private const GROUPS = [
        'meals' => ['مثال: بدون بصل، أو الصوص على الجانب', 'ملاحظة للمطبخ: بدون بصل، حار…', ['بدون بصل', 'حار', 'الصوص على الجانب', 'بدون ثلج', 'تغليف منفصل']],
        'pizza' => ['مثال: بدون زيتون، أو جبن إضافي', 'ملاحظة للمطبخ: بدون زيتون، مقرمشة…', ['بدون زيتون', 'جبن إضافي', 'مقرمشة', 'حار', 'تغليف منفصل']],
        'coffee' => ['مثال: سكر خفيف، أو حليب شوفان', 'ملاحظة للباريستا: سكر خفيف، ثلج قليل…', ['سكر خفيف', 'بدون سكر', 'ثلج قليل', 'ساخن جدًا', 'تغليف منفصل']],
        'juice' => ['مثال: بدون سكر، أو ثلج قليل', 'ملاحظة للتحضير: بدون سكر، ثلج قليل…', ['بدون سكر', 'سكر خفيف', 'ثلج قليل', 'بدون ثلج', 'تغليف منفصل']],
        'sweets' => ['مثال: تغليف هدية، أو عبارة على البطاقة', 'ملاحظة للتجهيز: تغليف هدية، علبة منفصلة…', ['تغليف هدية', 'علبة منفصلة', 'بطاقة إهداء', 'بدون مكسرات', 'تسخين']],
        'ice_cream' => ['مثال: في كوب، أو بدون صوص', 'ملاحظة للتجهيز: في كوب، بدون صوص…', ['في كوب', 'في بسكويت', 'بدون صوص', 'بدون مكسرات', 'تغليف منفصل']],
        'general' => ['مثال: طلب خاص بهذا الصنف أو بتغليفه', 'ملاحظة للتجهيز: طلب خاص بالصنف…', ['تغليف منفصل', 'تغليف هدية', 'بدون إضافات']],
    ];

    private const KINDS = [
        'restaurant' => 'meals', 'fast_food' => 'meals', 'grill' => 'meals', 'shawarma' => 'meals', 'seafood' => 'meals', 'food_truck' => 'meals', 'catering' => 'meals',
        'pizza' => 'pizza', 'cafe' => 'coffee', 'roastery' => 'coffee', 'juice' => 'juice',
        'sweets' => 'sweets', 'bakery' => 'sweets', 'ice_cream' => 'ice_cream',
    ];

    /** @return array{menu: string, kitchen: string, chips: list<string>} مترجمة بلغة العرض */
    public static function for(?string $kind): array
    {
        [$menu, $kitchen, $chips] = self::GROUPS[self::KINDS[$kind ?? ''] ?? 'general'];

        return ['menu' => __($menu), 'kitchen' => __($kitchen), 'chips' => array_map(fn ($c) => __($c), $chips)];
    }

    /** نوع نشاط الفرع، وإلا النشاط الأساسي للمنشأة */
    public static function forBranch(?Branch $branch): array
    {
        $kind = $branch?->activity?->kind
            ?? ($branch ? Activity::where('establishment_id', $branch->establishment_id)->where('is_primary', true)->value('kind') : null);

        return self::for($kind);
    }
}
