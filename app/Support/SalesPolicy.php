<?php

namespace App\Support;

use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Platform\PosControls;

/**
 * سياسات البيع للمنشأة (TAS-2769) في establishment.settings.policies:
 * الحد الأعلى للخصم لكل المستخدمين، ومدة المرتجع والاستبدال وشروطهما، وتجاهل الكسور في نقطة البيع،
 * وسياسات المتجر الإلكتروني (الشحن، والضمان، والخصوصية) التي تظهر في صفحة «السياسات» بالمتجر.
 */
class SalesPolicy
{
    /**
     * رد مرتجع فاتورة مدفوعة بتابي أو تمارا (TAS-3200): العميل يقسّط عند المزود، فالأصل أن يُرد المبلغ عبره.
     * same_or_exchange = عبر المزود أو استبدال، وsame = عبر المزود فقط، وany = أي طريقة رد يختارها الكاشير.
     */
    /** من يتحمل شحن المرتجع (TAS-3778): [التسمية، والجملة في نص السياسة] */
    /** خطوة «تجاهل الكسور» في نقطة البيع (TAS-3280): الإجمالي يُنزَّل إلى أقرب مضاعف لها */
    public const ROUNDING_STEPS = ['1' => 'إلى أقرب 1 (بلا كسور)', '0.5' => 'إلى أقرب 0.50', '0.25' => 'إلى أقرب 0.25', '0.1' => 'إلى أقرب 0.10', '0.05' => 'إلى أقرب 0.05'];

    /** القفل التلقائي لنقطة البيع بعد الخمول بالدقائق (TAS-3280)، و0 = لا يُقفل */
    public const LOCK_MINUTES = [0, 2, 5, 10, 15, 30, 60];

    public const RETURN_SHIPPING = [
        'customer' => ['على العميل', 'وتكلفة شحن المرتجع على العميل، إلا إذا كان المنتج معيبًا أو مخالفًا للطلب.'],
        'store' => ['على المتجر', 'وتكلفة شحن المرتجع على المتجر.'],
    ];

    public const BNPL_REFUNDS = [
        'same_or_exchange' => 'عبر المزود نفسه أو استبدال',
        'same' => 'عبر المزود نفسه فقط',
        'any' => 'أي طريقة رد يختارها الكاشير',
    ];

    /**
     * مدة الضمان بعد مطالبة ضمان (TAS-3447): ask = يختار الموظف عند كل مطالبة،
     * وrestart = ضمان جديد كامل من تاريخ المطالبة دائمًا، وcontinue = إكمال المدة المتبقية دائمًا.
     */
    /** مصدر الطلب المسبق من نقطة البيع (TAS-3661): كل تاجر وطريقته */
    public const PREORDER_ROUTES = [
        'purchasing' => 'يقرر مسؤول المشتريات: من المورد أو من فرع',
        'branch_first' => 'من فرع فيه الكمية تلقائيًا، وإلا إلى مسؤول المشتريات',
    ];

    public const WARRANTY_CLAIM_TERMS = [
        'ask' => 'يختار الموظف عند كل مطالبة',
        'restart' => 'ضمان جديد من تاريخ المطالبة',
        'continue' => 'إكمال المدة المتبقية',
    ];

    /** نصوص سياسات المتجر => [العنوان، مثال] */
    public const STORE_TEXTS = [
        'shipping' => ['الشحن والتوصيل', 'نجهّز الطلب خلال يوم عمل، ويصل داخل المدينة خلال يومين.'],
        'warranty' => ['الضمان', 'تشمل الأجهزة ضمان الوكيل حسب مدة كل منتج، ويُقدَّم طلب الضمان مع الفاتورة.'],
        'privacy' => ['الخصوصية', 'نستخدم اسمك وجوالك وعنوانك لتنفيذ الطلب والتواصل بشأنه فقط.'],
    ];

    /**
     * @return array{discount_cap: ?float, discounts: array{line: bool, invoice: bool, codes: bool}, returns: array{enabled: bool, days: ?int, exchange_days: ?int, conditions: ?string, print: bool, bnpl_refund: string}, rounding: array{fraction: bool}, warranty: array{claim_term: string}, pos: array{credit: bool, bnpl: bool, customer_prompt: string, customer_prompt_min: ?float}, store: array{show: bool, shipping: ?string, warranty: ?string, privacy: ?string}}
     */
    public static function for(?Establishment $est, bool $raw = false): array
    {
        $p = $est?->settings['policies'] ?? [];
        $int = fn ($v) => $v === null || $v === '' ? null : max(0, (int) $v);
        $text = fn ($v) => trim((string) ($v ?? '')) ?: null;

        $out = [
            'discount_cap' => isset($p['discount_cap']) && $p['discount_cap'] !== '' ? (float) $p['discount_cap'] : null,
            // أزرار الخصم في نقطة البيع (TAS-3702): ظاهرة افتراضيًا، وتبقى صلاحية «الخصم» وحد الدور فوقها
            'discounts' => ['line' => (bool) ($p['discounts']['line'] ?? true), 'invoice' => (bool) ($p['discounts']['invoice'] ?? true), 'codes' => (bool) ($p['discounts']['codes'] ?? true)],
            'returns' => [
                'enabled' => (bool) ($p['returns']['enabled'] ?? true),
                'days' => $int($p['returns']['days'] ?? null),
                'exchange_days' => $int($p['returns']['exchange_days'] ?? null),
                'conditions' => $text($p['returns']['conditions'] ?? null),
                'print' => (bool) ($p['returns']['print'] ?? false),
                'bnpl_refund' => isset(self::BNPL_REFUNDS[$p['returns']['bnpl_refund'] ?? '']) ? $p['returns']['bnpl_refund'] : 'same_or_exchange',
                // تفاصيل سياسة المتجر (TAS-3778): رسوم الاسترجاع، ومن يدفع شحن المرتجع، ومدة رد المبلغ
                'fee' => isset($p['returns']['fee']) && $p['returns']['fee'] !== '' && (float) $p['returns']['fee'] > 0 ? (float) $p['returns']['fee'] : null,
                'fee_type' => ($p['returns']['fee_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed',
                'shipping' => isset(self::RETURN_SHIPPING[$p['returns']['shipping'] ?? '']) ? $p['returns']['shipping'] : null,
                'refund_days' => $int($p['returns']['refund_days'] ?? null),
            ],
            'rounding' => ['fraction' => (bool) ($p['rounding']['fraction'] ?? true),
                'step' => isset(self::ROUNDING_STEPS[(string) ($p['rounding']['step'] ?? '')]) ? (string) $p['rounding']['step'] : '1'],
            'pos' => self::pos($p['pos'] ?? []),
            'warranty' => ['claim_term' => isset(self::WARRANTY_CLAIM_TERMS[$p['warranty']['claim_term'] ?? '']) ? $p['warranty']['claim_term'] : 'ask'],
            'day' => ['start' => BusinessDay::hour($est)],
            'preorder' => ['route' => isset(self::PREORDER_ROUTES[$p['preorder']['route'] ?? '']) ? $p['preorder']['route'] : 'purchasing'],
            'store' => ['show' => (bool) ($p['store']['show'] ?? true)] + collect(self::STORE_TEXTS)->map(fn ($l, $k) => $text($p['store'][$k] ?? null))->all(),
        ];
        if ($raw) {
            return $out;
        }
        // ما ثبّتته المنصة يُطبَّق بدل إعداد التاجر (TAS-3020)، وraw = إعداد التاجر المحفوظ نفسه
        $out['discount_cap'] = PosControls::value($est, 'discount_cap', $out['discount_cap']);
        $out['pos']['credit'] = PosControls::value($est, 'credit', $out['pos']['credit']);
        $out['pos']['bnpl'] = PosControls::value($est, 'bnpl', $out['pos']['bnpl']);

        return $out;
    }

    /** خيارات تنبيه الدفع بلا عميل (TAS-2889) */
    public const CUSTOMER_PROMPTS = ['always' => 'دائمًا', 'above' => 'للفواتير فوق مبلغ معين', 'off' => 'لا تنبيه'];

    /**
     * الدفع في نقطة البيع (TAS-2900، TAS-2889): إظهار «على الحساب» و«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)،
     * وتنبيه الكاشير حين يدفع بلا عميل. credit_days (TAS-2950): مدة السداد للبيع على الحساب لعميل بلا مدة في ملفه (null = يوم الفاتورة).
     *
     * shift_denominations (TAS-3705): الكاشير يعدّ النقد بالفئات عند إغلاق الوردية (لا يكفي كتابة المجموع).
     *
     * @return array{credit: bool, bnpl: bool, customer_prompt: string, customer_prompt_min: ?float, credit_days: ?int, shift_denominations: bool}
     */
    private static function pos(array $p): array
    {
        $mode = $p['customer_prompt'] ?? 'always';

        return [
            'credit' => (bool) ($p['credit'] ?? true),
            'bnpl' => (bool) ($p['bnpl'] ?? true),
            'customer_prompt' => isset(self::CUSTOMER_PROMPTS[$mode]) ? $mode : 'always',
            'customer_prompt_min' => isset($p['customer_prompt_min']) && $p['customer_prompt_min'] !== '' ? (float) $p['customer_prompt_min'] : null,
            'credit_days' => isset($p['credit_days']) && $p['credit_days'] !== '' ? max(0, min(365, (int) $p['credit_days'])) : null,
            'shift_denominations' => (bool) ($p['shift_denominations'] ?? false),
            'lock_minutes' => in_array((int) ($p['lock_minutes'] ?? 0), self::LOCK_MINUTES, true) ? (int) ($p['lock_minutes'] ?? 0) : 0,
        ];
    }

    /** الحد الأعلى لنسبة الخصم اليدوي لمستخدم: الأقل بين حد دوره وحد المنشأة (null = بلا حد) */
    public static function discountLimit(User $user, ?float $roleLimit): ?float
    {
        $cap = self::for($user->establishment)['discount_cap'];
        if ($cap === null) {
            return $roleLimit;
        }

        return $roleLimit === null ? $cap : min($roleLimit, $cap);
    }

    /**
     * سبب رفض المرتجع أو الاستبدال حسب السياسة، أو null. صاحب صلاحية الموافقة يتجاوزها.
     * قاعدة الصنف (TAS-3606) تسبق سياسة المنشأة: «لا يُسترجع» يرفضه، و«ضمان استرجاع خاص» يقبله خلال مدته وحدها.
     */
    public static function returnBlock(Invoice $original, bool $exchange, User $user, ?Product $product = null): ?string
    {
        if ($user->isOwner() || $user->hasPermission('approve')) {
            return null;
        }
        if ($product?->return_rule === 'none') {
            return __('«:name» لا يُسترجع ولا يُستبدل حسب إعداد الصنف. يحتاج موافقة مدير.', ['name' => $product->name]);
        }
        if ($product?->return_rule === 'days') {
            $age = self::ageInDays($original);

            return $age > (int) $product->return_days
                ? __('انتهت مدة ضمان الاسترجاع لـ«:name» (:days)، فقد صدرت الفاتورة قبل :age. يحتاج موافقة مدير.', ['name' => $product->name, 'days' => self::days((int) $product->return_days), 'age' => self::days($age)])
                : null;
        }
        $r = self::for($original->establishment)['returns'];
        if (! $r['enabled']) {
            return __('سياسة المنشأة لا تقبل المرتجع. يحتاج موافقة مدير.');
        }
        $limit = $exchange ? ($r['exchange_days'] ?? $r['days']) : $r['days'];
        $age = self::ageInDays($original);
        if ($limit !== null && $age > $limit) {
            return $exchange
                ? __('انتهت مدة الاستبدال (:days) لهذه الفاتورة، فقد صدرت قبل :age. يحتاج موافقة مدير.', ['days' => self::days($limit), 'age' => self::days($age)])
                : __('انتهت مدة الاسترجاع (:days) لهذه الفاتورة، فقد صدرت قبل :age. يحتاج موافقة مدير.', ['days' => self::days($limit), 'age' => self::days($age)]);
        }

        return null;
    }

    /** مدة بالأيام بصيغة العدد الصحيحة (يومين، 7 أيام، 14 يومًا)؛ والصفر يوم الشراء */
    public static function days(int $n): string
    {
        // trans_choice يأخذ صيغ الإنجليزية حين لا يوجد ملف ar.json، فتُبنى الصيغ بـ __()
        return match (true) {
            $n === 0 => __('يوم الشراء فقط'),
            $n === 1 => __('يوم واحد'),
            $n === 2 => __('يومين'),
            $n <= 10 => __(':n أيام', ['n' => $n]),
            default => __(':n يومًا', ['n' => $n]),
        };
    }

    /** الأيام الكاملة منذ إصدار الفاتورة بتوقيت العرض */
    public static function ageInDays(Invoice $invoice): int
    {
        $tz = config('app.display_timezone');
        $issued = ($invoice->issued_at ?? $invoice->created_at)->timezone($tz)->startOfDay();

        return (int) $issued->diffInDays(now($tz)->startOfDay());
    }

    /** نص سياسة المرتجع والاستبدال المولَّد من المدد والشروط (للفاتورة وصفحة المتجر) */
    public static function returnsText(?Establishment $est): ?string
    {
        $r = self::for($est)['returns'];
        if (! $r['enabled']) {
            return trim(__('لا تُقبل المرتجعات.').' '.($r['conditions'] ?? ''));
        }
        $parts = [];
        $parts[] = $r['days'] === null ? __('يُقبل الاسترجاع بالفاتورة.') : ($r['days'] === 0 ? __('يُقبل الاسترجاع في يوم الشراء فقط.') : __('يُقبل الاسترجاع خلال :period من تاريخ الشراء.', ['period' => self::days($r['days'])]));
        $ex = $r['exchange_days'] ?? $r['days'];
        $parts[] = $ex === null ? __('ويُقبل الاستبدال بالفاتورة.') : ($ex === 0 ? __('ويُقبل الاستبدال في يوم الشراء فقط.') : __('ويُقبل الاستبدال خلال :period.', ['period' => self::days($ex)]));
        if ($r['fee']) {
            $parts[] = $r['fee_type'] === 'percent' ? __('وتُخصم رسوم استرجاع :fee٪ من قيمة المنتج.', ['fee' => rtrim(rtrim(number_format($r['fee'], 2, '.', ''), '0'), '.')])
                : __('وتُخصم رسوم استرجاع :fee ريال.', ['fee' => rtrim(rtrim(number_format($r['fee'], 2, '.', ''), '0'), '.')]);
        }
        $r['shipping'] && $parts[] = __(self::RETURN_SHIPPING[$r['shipping']][1]);
        $r['refund_days'] !== null && $parts[] = __('ويُرد المبلغ خلال :period من استلام المرتجع، بطريقة الدفع نفسها.', ['period' => self::days(max(1, $r['refund_days']))]);
        $r['conditions'] && $parts[] = $r['conditions'];

        return implode(' ', $parts);
    }

    /** بند الاسترجاع والاستبدال في شروط الفاتورة المطبوعة حين يُختار طبعه */
    public static function invoiceTerm(?Establishment $est): ?array
    {
        return self::for($est)['returns']['print'] ? ['title' => __('الاسترجاع والاستبدال'), 'text' => self::returnsText($est)] : null;
    }
}
