<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Promotion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** أفضل عرض ساري لكل سطر بيع (بدون تراكم عروض). العرض بكود لا يدخل إلا مع كوده */
class Promotions
{
    /** الكود بحروف كبيرة وبلا مسافات (الكاشير والعميل يكتبانه كما يريدان) */
    public static function normalize(?string $code): ?string
    {
        $code = strtoupper(preg_replace('/\s+/u', '', (string) $code));

        return $code === '' ? null : $code;
    }

    /** @return Collection<int, Promotion> */
    public static function running(int $establishmentId, ?int $branchId, ?CarbonInterface $at = null, ?string $code = null): Collection
    {
        $at ??= now();
        $code = self::normalize($code);

        return Promotion::where('establishment_id', $establishmentId)->where('is_active', true)
            ->where(fn ($q) => $code ? $q->whereNull('code')->orWhere('code', $code) : $q->whereNull('code'))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $at))
            ->get()->filter(fn (Promotion $p) => $p->runsAt($at, $branchId))->values();
    }

    /**
     * العرض صاحب الكود إذا كان صالحًا الآن في هذا الفرع، وإلا رسالة تشرح السبب.
     *
     * @return array{0: ?Promotion, 1: ?string}
     */
    public static function byCode(int $establishmentId, ?int $branchId, ?string $code, ?CarbonInterface $at = null): array
    {
        $at ??= now();
        $code = self::normalize($code);
        $p = $code ? Promotion::where('establishment_id', $establishmentId)->where('code', $code)->first() : null;
        if (! $p) {
            return [null, __('كود الخصم غير صحيح.')];
        }

        return match (true) {
            $p->exhausted() => [null, __('انتهى عدد مرات استخدام كود الخصم.')],
            $p->state($at) === 'expired' => [null, __('انتهت صلاحية كود الخصم.')],
            $p->state($at) === 'scheduled' => [null, __('كود الخصم يبدأ :date.', ['date' => $p->starts_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')])],
            ! $p->runsAt($at, $branchId) => [null, __('كود الخصم لا يسري في هذا الفرع أو في هذا الوقت.')],
            default => [$p, null],
        };
    }

    /**
     * يحجز استخدامًا واحدًا لكل عرض داخل معاملة البيع (قفل صف العرض)، ويرفض إذا وصل الحد.
     *
     * @param  list<int>  $ids  العروض المطبقة فعلًا على المستند
     * @param  list<int>  $unchecked  عروض مثبتة من قبل (عرض سعر): تُحسب ولا تُرفض
     */
    public static function consume(array $ids, array $unchecked = []): void
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        if (! $ids) {
            return;
        }
        foreach (Promotion::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $p) {
            if ($p->exhausted() && ! in_array($p->id, $unchecked, true)) {
                throw ValidationException::withMessages(['promo_code' => __('انتهى عدد مرات استخدام العرض «:name» — حدّث الصفحة.', ['name' => $p->name])]);
            }
            $p->increment('uses_count');
        }
    }

    /** يعيد الاستخدام المحجوز (إلغاء طلب إلكتروني قبل فوترته) */
    public static function release(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        if ($ids) {
            Promotion::whereIn('id', $ids)->where('uses_count', '>', 0)->decrement('uses_count');
        }
    }

    /** @return array{promotion: ?Promotion, discount: float} */
    public static function best(Collection $running, Product $product, float $qty, float $price, float $factor): array
    {
        $gross = round($qty * $price, 2);
        $baseQty = $qty * $factor;
        $basePrice = $factor > 0 ? $price / $factor : $price;
        $best = ['promotion' => null, 'discount' => 0.0];
        foreach ($running as $promo) {
            if (! $promo->appliesTo($product)) {
                continue;
            }
            $d = $promo->discountFor($baseQty, $basePrice, $gross);
            if ($d > $best['discount'] + 0.0001) {
                $best = ['promotion' => $promo, 'discount' => $d];
            }
        }

        return $best;
    }

    /**
     * الكميات التي يبدأ عندها عرض كمية على الصنف (TAS-3959): أقل كمية لعرض النسبة أو المبلغ أو السعر الخاص، وشرائح الكمية،
     * و«اشترِ X واحصل على Y» بخصم جزئي (المجاني له قسم الهدية). الأصغر أولًا وثلاث على الأكثر، لبطاقات «2 بـ 159» في المتجر.
     *
     * @return list<int>
     */
    public static function qtySteps(Collection $running, Product $product): array
    {
        $steps = [];
        foreach ($running as $p) {
            if ($p->isOrder() || $p->isFreeGift() || ! $p->appliesTo($product)) {
                continue;
            }
            $steps = [...$steps, ...match ($p->type) {
                'qty_tiers' => array_column(Promotion::cleanTiers($p->tiers), 'min'),
                'bxgy' => [$p->buy_qty + $p->get_qty],
                default => [(float) $p->min_qty],
            }];
        }
        $steps = array_values(array_unique(array_filter(array_map(fn ($n) => (int) ceil($n - 0.0005), $steps), fn ($n) => $n > 1 && $n <= 100)));
        sort($steps);

        return array_slice($steps, 0, 3);
    }

    /**
     * عرض الهدية التلقائي لكل صنف (TAS-3955): «اشترِ X واحصل على Y مجانًا» بلا كود، الأقل في X أولًا.
     *
     * @param  iterable<Product>  $products
     * @return array<int, Promotion>
     */
    public static function giftsFor(int $establishmentId, ?int $branchId, iterable $products): array
    {
        $free = self::running($establishmentId, $branchId)->filter(fn (Promotion $p) => $p->isFreeGift())->sortBy('buy_qty');
        $out = [];
        if ($free->isNotEmpty()) {
            foreach ($products as $product) {
                if ($g = $free->first(fn (Promotion $p) => $p->appliesTo($product))) {
                    $out[$product->id] = $g;
                }
            }
        }

        return $out;
    }

    /**
     * يضيف قطع الهدية إلى أسطر المتجر (TAS-3955): من اشترى X من صنف عليه «اشترِ X واحصل على Y مجانًا» تُضاف له Y تلقائيًا،
     * فيدفع ما اختاره ويستلم الهدية معه (كما يفعل جرير). الكمية الكلية في quantity، والمجانية في free_qty.
     * لا تُضاف إلا إن بقي العرض هو الأفضل للسطر بعد الزيادة (فلا يدفع العميل ثمنها)، وبحدود المتوفر إن مُرّر.
     *
     * @param  array<int, float|null>|null  $stock  المتوفر لكل صنف (null للصنف = بلا حد)
     */
    public static function withGifts(int $establishmentId, ?int $branchId, array $items, ?string $code = null, ?array $stock = null): array
    {
        $running = $items ? self::running($establishmentId, $branchId, null, $code) : collect();
        $free = $running->filter(fn (Promotion $p) => $p->isFreeGift())->sortBy('buy_qty');
        if ($free->isEmpty()) {
            return $items;
        }
        $products = Product::whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $left = [];
        foreach ($items as $i) {
            $id = (int) $i['product_id'];
            if (isset($stock[$id])) {
                $left[$id] = ($left[$id] ?? (float) $stock[$id]) - (float) $i['quantity'];
            }
        }
        foreach ($items as &$i) {
            $p = $products[(int) $i['product_id']] ?? null;
            $promo = $p ? $free->first(fn (Promotion $r) => $r->appliesTo($p)) : null;
            $paid = (float) $i['quantity'];
            if (! $promo || $paid + 0.0005 < $promo->buy_qty || abs($paid - round($paid)) > 0.0005) {
                continue;
            }
            $gift = floor(($paid + 0.0005) / $promo->buy_qty) * $promo->get_qty;
            if (isset($left[$p->id])) {
                $gift = max(0, min($gift, floor($left[$p->id] + 0.0005)));
            }
            if ($gift <= 0 || self::best($running, $p, $paid + $gift, (float) $p->price, 1.0)['promotion']?->id !== $promo->id) {
                continue;
            }
            if (isset($left[$p->id])) {
                $left[$p->id] -= $gift;
            }
            $i['quantity'] = $paid + $gift;
            $i['free_qty'] = $gift;
        }
        unset($i);

        return $items;
    }
}
