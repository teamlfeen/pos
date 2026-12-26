<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** عرض ترويجي: خصم نسبة/مبلغ/سعر ثابت أو اشترِ X واحصل على Y، بفترة وأيام وساعات وفروع */
class Promotion extends Model
{
    use HasPublicId;

    public const TYPES = ['percent' => 'خصم نسبة %', 'amount' => 'خصم مبلغ لكل وحدة', 'fixed_price' => 'سعر خاص للوحدة', 'bxgy' => 'اشترِ X واحصل على Y',
        'qty_tiers' => 'خصم بالكمية (شرائح)',
        'order_percent' => 'خصم نسبة % على الفاتورة', 'order_amount' => 'خصم مبلغ على الفاتورة'];

    /** خصم الفاتورة كاملة (TAS-3702): بكود فقط، ويتوزع على الأصناف المشمولة بنسبة قيمتها، بحد أدنى للفاتورة وسقف للنسبة */
    public const ORDER_TYPES = ['order_percent', 'order_amount'];

    public const SCOPES = ['all' => 'كل الأصناف', 'categories' => 'تصنيفات محددة', 'products' => 'أصناف محددة'];

    public const WEEKDAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'float', 'max_uses' => 'integer', 'uses_count' => 'integer', 'get_percent' => 'float', 'min_qty' => 'float', 'min_total' => 'float', 'max_discount' => 'float', 'is_active' => 'boolean',
            'product_ids' => 'array', 'category_ids' => 'array', 'tiers' => 'array', 'branch_ids' => 'array', 'weekdays' => 'array',
            'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    /** وصل حد الاستخدام */
    public function exhausted(): bool
    {
        return $this->max_uses !== null && $this->uses_count >= $this->max_uses;
    }

    /** المتبقي من مرات الاستخدام (null = بلا حد) */
    public function remainingUses(): ?int
    {
        return $this->max_uses === null ? null : max(0, $this->max_uses - $this->uses_count);
    }

    /** الحالة الآن: active | scheduled | expired | exhausted | paused */
    public function state(?CarbonInterface $at = null): string
    {
        $at ??= now();
        if (! $this->is_active) {
            return 'paused';
        }
        if ($this->ends_at && $this->ends_at->lt($at)) {
            return 'expired';
        }
        if ($this->exhausted()) {
            return 'exhausted';
        }
        if ($this->starts_at && $this->starts_at->gt($at)) {
            return 'scheduled';
        }

        return 'active';
    }

    /** ساري الآن في هذا الفرع (الفترة + اليوم + الساعة بتوقيت العرض) */
    public function runsAt(CarbonInterface $at, ?int $branchId): bool
    {
        if ($this->state($at) !== 'active') {
            return false;
        }
        if ($this->branch_ids && $branchId && ! in_array($branchId, array_map('intval', $this->branch_ids), true)) {
            return false;
        }
        $local = $at->copy()->timezone(config('app.display_timezone'));
        if ($this->weekdays && ! in_array($local->dayOfWeek, array_map('intval', $this->weekdays), true)) {
            return false;
        }
        if ($this->time_from && $this->time_to) {
            $t = $local->format('H:i:s');
            $from = strlen($this->time_from) === 5 ? $this->time_from.':00' : $this->time_from;
            $to = strlen($this->time_to) === 5 ? $this->time_to.':59' : $this->time_to;

            // نافذة تعدّي منتصف الليل (مثلًا 22:00 → 02:00)
            return $from <= $to ? ($t >= $from && $t <= $to) : ($t >= $from || $t <= $to);
        }

        return true;
    }

    public function appliesTo(Product $product): bool
    {
        return match ($this->scope) {
            'all' => true,
            // بأي تصنيف من تصنيفات الصنف أو أسلافها (TAS-3751)
            'categories' => array_intersect($product->categoryTreeIds(), array_map('intval', $this->category_ids ?? [])) !== [],
            default => in_array($product->id, array_map('intval', $this->product_ids ?? []), true),
        };
    }

    /** «اشترِ X واحصل على Y مجانًا» (TAS-3955): تظهر هديةً في المتجر وتُضاف قطعها المجانية تلقائيًا */
    public function isFreeGift(): bool
    {
        return $this->type === 'bxgy' && $this->buy_qty > 0 && $this->get_qty > 0 && $this->get_percent >= 100;
    }

    /**
     * شرائح خصم الكمية (TAS-3953) مرتبة تصاعديًا بلا تكرار: [{min, percent, price}]، مثل 3 وحدات 10% و5 وحدات 15%.
     * والشريحة بسعر إجمالي (TAS-3959) price بدل النسبة: «حبتان بـ 159» = {min: 2, price: 159}.
     *
     * @return list<array{min: float, percent: float, price: ?float}>
     */
    public static function cleanTiers(?array $tiers): array
    {
        return collect($tiers ?? [])->map(function ($t) {
            $price = round((float) ($t['price'] ?? 0), 2);

            return ['min' => round((float) ($t['min'] ?? 0), 3), 'percent' => $price > 0 ? 0.0 : round(min(100, (float) ($t['percent'] ?? 0)), 2), 'price' => $price > 0 ? $price : null];
        })->filter(fn ($t) => $t['min'] > 0 && ($t['percent'] > 0 || $t['price']))->sortBy('min')->unique('min')->values()->all();
    }

    /** نسبة شريحة النسبة التي بلغتها الكمية (0 = لم تبلغ أي شريحة) */
    public function tierPercent(float $baseQty): float
    {
        $pct = 0.0;
        foreach (self::cleanTiers($this->tiers) as $t) {
            if ($t['percent'] > 0 && $baseQty + 0.0005 >= $t['min']) {
                $pct = $t['percent'];
            }
        }

        return $pct;
    }

    /**
     * خصم شرائح الكمية: نسبة الشريحة من قيمة السطر، أو الشرائح بسعر إجمالي تُجمع من الأكبر:
     * 3 حبات مع «حبتان بـ 159» = 159 + سعر حبة. والأوفر للعميل من الطريقتين. نفس الحساب في نقطة البيع (JS).
     */
    public function tierDiscount(float $baseQty, float $basePrice, float $gross): float
    {
        $best = $gross * $this->tierPercent($baseQty) / 100;
        $left = $baseQty;
        $paid = 0.0;
        foreach (array_reverse(array_filter(self::cleanTiers($this->tiers), fn ($t) => $t['price'] && $t['price'] < $t['min'] * $basePrice - 0.004)) as $t) {
            $n = floor(($left + 0.0005) / $t['min']);
            $paid += $n * $t['price'];
            $left -= $n * $t['min'];
        }

        return max($best, $gross - $paid - max(0, $left) * $basePrice);
    }

    public function isOrder(): bool
    {
        return in_array($this->type, self::ORDER_TYPES, true);
    }

    /**
     * خصم الفاتورة موزعًا على أساس كل سطر مشمول (قيمته بعد خصمه، بأساس سعر البيع): النسبة من كل سطر،
     * والمبلغ (أو سقف النسبة) يتوزع بنسبة الأساس والفرق من التقريب على أكبر سطر. نفس الحساب في نقطة البيع (JS).
     * أقل من الحد الأدنى = بلا خصم.
     *
     * @param  array<int|string, float>  $bases
     * @return array<int|string, float>
     */
    public function orderShares(array $bases): array
    {
        $bases = array_filter($bases, fn ($b) => $b > 0);
        $total = round(array_sum($bases), 2);
        if (! $bases || ! $this->isOrder() || ($this->min_total && $total + 0.004 < $this->min_total)) {
            return [];
        }
        if ($this->type === 'order_percent') {
            $shares = array_map(fn ($b) => round($b * min(100, $this->value) / 100, 2), $bases);
            if (! $this->max_discount || array_sum($shares) <= $this->max_discount + 0.004) {
                return $shares;
            }
            $amount = $this->max_discount;
        } else {
            $amount = min($this->value, $total);
        }
        $shares = array_map(fn ($b) => min($b, round($amount * $b / $total, 2)), $bases);
        $big = array_search(max($bases), $bases, true);
        $shares[$big] = round(max(0, min($bases[$big], $shares[$big] + round($amount, 2) - round(array_sum($shares), 2))), 2);

        return $shares;
    }

    /** خصم السطر: الكمية بالوحدة الأساسية وسعر الوحدة الأساسية، ولا يتجاوز قيمة السطر */
    public function discountFor(float $baseQty, float $basePrice, float $gross): float
    {
        if ($this->type !== 'bxgy' && $this->min_qty && $baseQty + 0.0005 < $this->min_qty) {
            return 0.0;
        }
        $d = match ($this->type) {
            'percent' => $gross * min(100, $this->value) / 100,
            'qty_tiers' => $this->tierDiscount($baseQty, $basePrice, $gross),
            'amount' => $this->value * $baseQty,
            'fixed_price' => $gross - $this->value * $baseQty,
            'bxgy' => ($this->buy_qty && $this->get_qty)
                ? floor(($baseQty + 0.0005) / ($this->buy_qty + $this->get_qty)) * $this->get_qty * $basePrice * min(100, $this->get_percent) / 100
                : 0,
            default => 0,
        };

        return round(max(0, min($gross, $d)), 2);
    }

    /** وصف قصير للعرض على الشاشة والفاتورة */
    public function summary(): string
    {
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return match ($this->type) {
            'percent' => __('خصم :value%', ['value' => $n($this->value)]),
            'amount' => __('خصم :value ر.س للوحدة', ['value' => $n($this->value)]),
            'fixed_price' => __('السعر :value ر.س للوحدة', ['value' => $n($this->value)]),
            'order_percent' => __('خصم :value% على الفاتورة', ['value' => $n($this->value)]).($this->max_discount ? ' '.__('(حتى :max ر.س)', ['max' => $n($this->max_discount)]) : ''),
            'order_amount' => __('خصم :value ر.س على الفاتورة', ['value' => $n($this->value)]),
            'qty_tiers' => collect([
                ($pct = collect(self::cleanTiers($this->tiers))->where('price', null)->map(fn ($t) => __(':pct% من :qty وحدات', ['pct' => $n($t['percent']), 'qty' => $n($t['min'])]))->join('، ')) ? __('خصم :tiers', ['tiers' => $pct]) : null,
                collect(self::cleanTiers($this->tiers))->whereNotNull('price')->map(fn ($t) => __(':qty بـ :price ر.س', ['qty' => $n($t['min']), 'price' => $n($t['price'])]))->join('، '),
            ])->filter()->join('، '),
            'bxgy' => $this->get_percent >= 100 ? __('اشترِ :buy واحصل على :get مجانًا', ['buy' => $this->buy_qty, 'get' => $this->get_qty]) : __('اشترِ :buy واحصل على :get بخصم :pct%', ['buy' => $this->buy_qty, 'get' => $this->get_qty, 'pct' => $n($this->get_percent)]),
            default => '',
        }.($this->min_qty && $this->type !== 'bxgy' && ! $this->isOrder() ? ' '.__('(من :qty وحدة)', ['qty' => $n($this->min_qty)]) : '')
        .($this->min_total && $this->isOrder() ? ' '.__('(لفاتورة من :min ر.س)', ['min' => $n($this->min_total)]) : '');
    }

    /** شكل العرض في نقطة البيع (نفس الحساب في JS) */
    public function forPos(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'code' => $this->code, 'type' => $this->type, 'value' => $this->value,
            'buy' => $this->buy_qty, 'get' => $this->get_qty, 'get_pct' => $this->get_percent, 'min_qty' => $this->min_qty,
            'min_total' => $this->min_total, 'max_discount' => $this->max_discount, 'tiers' => self::cleanTiers($this->tiers),
            'scope' => $this->scope, 'products' => array_map('intval', $this->product_ids ?? []), 'categories' => array_map('intval', $this->category_ids ?? []),
            'summary' => $this->summary(),
            // الجدولة عشان الشاشة تشغّل/توقف العرض بنفسها (مثلًا ساعة الخصم) بدون تحديث الصفحة
            'starts' => $this->starts_at?->getTimestampMs(), 'ends' => $this->ends_at?->getTimestampMs(),
            'weekdays' => $this->weekdays ? array_map('intval', $this->weekdays) : null,
            'from' => $this->time_from ? substr($this->time_from, 0, 5) : null, 'to' => $this->time_to ? substr($this->time_to, 0, 5) : null,
        ];
    }
}
