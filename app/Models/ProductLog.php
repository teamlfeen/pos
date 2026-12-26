<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل المنتج (TAS-3752): الإنشاء والتعديلات بالحقول التي تغيرت ومن غيّرها، للوحة «تتبع المنتج» */
class ProductLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** الحقول التي يُسجَّل تغيرها ← تسميتها */
    public const FIELDS = [
        'name' => 'الاسم', 'name_en' => 'الاسم بالإنجليزية', 'sku' => 'رقم الصنف', 'type' => 'النوع', 'category_id' => 'التصنيف',
        'brand_id' => 'الماركة', 'price' => 'السعر', 'min_price' => 'أقل سعر', 'cost' => 'التكلفة', 'tax_rate_id' => 'الضريبة',
        'is_active' => 'الحالة', 'is_sellable' => 'للبيع', 'is_purchasable' => 'للشراء', 'no_discount' => 'سعر نهائي بلا خصم',
        'hidden_channels' => 'قنوات العرض', 'unavailable_at' => 'غير متاح حاليًا', 'preferred_supplier_id' => 'المورد', 'description' => 'الوصف',
        // بيانات الشحن الدولي (TAS-3759)
        'description_en' => 'الوصف بالإنجليزية', 'weight' => 'الوزن', 'hs_code' => 'رمز التنسيق الجمركي', 'origin_country' => 'بلد المنشأ',
    ];

    public const ACTIONS = ['created' => 'إنشاء', 'updated' => 'تعديل', 'duplicated' => 'تكرار', 'bulk' => 'تعديل جماعي',
        'intl_row' => 'الشحن الدولي', 'intl_bulk' => 'الشحن الدولي: تعبئة جماعية', 'intl_import' => 'الشحن الدولي: استيراد'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** تعديل الصنف: الحقول المسجَّلة التي تغيرت فعلًا (القيم قبل وبعد)، ولا شيء إن لم يتغير منها شيء */
    public static function recordUpdate(Product $p, string $action = 'updated'): void
    {
        $changes = [];
        foreach (array_keys(self::FIELDS) as $f) {
            if ($p->wasChanged($f)) {
                $before = $p->getOriginal($f);
                $after = $p->getAttribute($f);
                if ($f === 'hidden_channels') {
                    [$before, $after] = [array_values((array) $before), array_values((array) $after)];
                }
                // رمز التنسيق الجمركي نص بأصفاره (090121)، لا رقم
                $changes[$f] = $f === 'hs_code' ? [$before, $after] : [self::plain($before), self::plain($after)];
            }
        }
        if ($changes) {
            self::write($p, $action, $changes);
        }
    }

    public static function write(Product $p, string $action, ?array $changes = null, ?string $note = null): void
    {
        // ترحيلات البيانات القديمة تنشئ أصنافًا قبل الجدول؛ النتيجة الإيجابية فقط تُحفظ
        static $ready = false;
        if (! $ready && ! ($ready = \Illuminate\Support\Facades\Schema::hasTable('product_logs'))) {
            return;
        }
        // في لوحة المنصة (حارس platform) المستخدم أدمن لا مستخدم منشأة، فلا يُنسب إليه
        $user = auth()->user();
        self::query()->create(['establishment_id' => $p->establishment_id, 'product_id' => $p->id, 'user_id' => $user instanceof User ? $user->id : null,
            'action' => $action, 'changes' => $changes, 'note' => $note !== null ? mb_substr($note, 0, 190) : null]);
    }

    /** قيمة قابلة للحفظ في JSON (التاريخ نصًا، والعشري رقمًا) */
    private static function plain(mixed $v): mixed
    {
        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('Y-m-d H:i'),
            is_string($v) && is_numeric($v) => (float) $v,
            default => $v,
        };
    }

    /** قيمة الحقل للعرض: التصنيف والماركة والمورد بأسمائها، والقنوات بتسمياتها */
    public function display(string $field, mixed $v, array $names): string
    {
        return match (true) {
            // القنوات بالمخفي منها (القائمة الفارغة = يظهر في كل القنوات)
            $field === 'hidden_channels' => $v ? __('مخفي من: :list', ['list' => collect(Product::CHANNELS)->only($v)->map(fn ($c) => __($c[0]))->join('، ')]) : __('كل القنوات'),
            $v === null || $v === [] => '—',
            is_bool($v) || in_array($field, ['is_active', 'is_sellable', 'is_purchasable', 'no_discount'], true) => $field === 'is_active' ? ($v ? __('مفعّل') : __('موقوف')) : ($v ? __('نعم') : __('لا')),
            isset($names[$field][$v]) => $names[$field][$v],
            $field === 'type' => __(Product::TYPES[$v][0] ?? $v),
            default => is_float($v) ? rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') : mb_strimwidth((string) $v, 0, 80, '…'),
        };
    }
}
