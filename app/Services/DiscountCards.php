<?php

namespace App\Services;

use App\Models\DiscountBenefit;
use App\Models\DiscountCard;
use App\Models\DiscountCardUse;
use App\Models\DiscountCategory;
use App\Models\DiscountPartner;
use App\Models\DiscountPartnerBranch;
use App\Models\DiscountPlan;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletPass;
use App\Support\Addons;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * نشاط بطاقات الخصم (TAS-2984): الشبكة (فئات وشركاء بفروعهم ومزاياهم)، وخطط العضوية بأصناف بيعها، وإصدار البطاقات من
 * نقطة البيع والمتجر الإلكتروني ويدويًا، والتحقق عند الشريك وتسجيل الاستخدام بحدود الميزة، والأقرب للعضو، والتقارير.
 */
class DiscountCards
{
    public const DEFAULTS = ['public' => true, 'title' => null, 'about' => null, 'terms' => null, 'require_reference' => false];

    /** الفئات الجاهزة: [الاسم، الاسم بالإنجليزية، الأيقونة، الفئات الفرعية] */
    public const STARTER = [
        ['المطاعم والمقاهي', 'Restaurants & cafés', 'food', []],
        ['المتاجر والتسوق', 'Shopping', 'store', [['الأزياء', 'Fashion', 'fashion'], ['الإلكترونيات', 'Electronics', 'electronics'], ['المنزل', 'Home', 'home']]],
        ['الطبية', 'Medical', 'medical', [['المستشفيات', 'Hospitals', 'clinic'], ['العيادات', 'Clinics', 'clinic'], ['الأسنان', 'Dental', 'dental'], ['البصريات', 'Optics', 'optics'], ['الصيدليات', 'Pharmacies', 'pharmacy'], ['المختبرات والأشعة', 'Labs & imaging', 'lab']]],
        ['الجمال والعناية', 'Beauty & care', 'beauty', []],
        ['اللياقة والرياضة', 'Fitness', 'fitness', []],
        ['السيارات', 'Automotive', 'car', []],
        ['الترفيه', 'Entertainment', 'fun', []],
        ['السفر والفنادق', 'Travel & hotels', 'travel', []],
        ['التعليم والتدريب', 'Education', 'education', []],
        ['الخدمات', 'Services', 'services', []],
    ];

    public static function on(?Establishment $est): bool
    {
        return Addons::on($est, 'discount_cards');
    }

    public static function settings(Establishment $est): array
    {
        $s = (array) ($est->settings['discount_cards'] ?? []) + self::DEFAULTS;

        return ['public' => (bool) $s['public'], 'title' => $s['title'] ?: null, 'about' => $s['about'] ?: null, 'terms' => $s['terms'] ?: null,
            'require_reference' => (bool) $s['require_reference']];
    }

    /** اسم الشبكة في الصفحات العامة */
    public static function title(Establishment $est): string
    {
        return self::settings($est)['title'] ?: $est->displayBrand();
    }

    /** الدليل العام متاح: الإضافة مفعّلة والدليل منشور */
    public static function publicOn(Establishment $est): bool
    {
        return self::on($est) && self::settings($est)['public'];
    }

    public function starter(Establishment $est): int
    {
        $n = 0;
        $sort = (int) DiscountCategory::where('establishment_id', $est->id)->max('sort');
        foreach (self::STARTER as [$name, $en, $icon, $children]) {
            $parent = DiscountCategory::firstOrCreate(['establishment_id' => $est->id, 'parent_id' => null, 'name' => $name], ['name_en' => $en, 'icon' => $icon, 'sort' => $sort += 10]);
            $n += (int) $parent->wasRecentlyCreated;
            foreach ($children as $i => [$cn, $cen, $cicon]) {
                $c = DiscountCategory::firstOrCreate(['establishment_id' => $est->id, 'parent_id' => $parent->id, 'name' => $cn], ['name_en' => $cen, 'icon' => $cicon, 'sort' => $i]);
                $n += (int) $c->wasRecentlyCreated;
            }
        }

        return $n;
    }

    /** رابط فريد للشريك داخل الشبكة */
    public static function slug(int $establishmentId, string $name, ?int $except = null): string
    {
        $base = Str::slug($name) ?: 'p';
        $base = Str::limit($base, 50, '');
        $slug = $base;
        for ($i = 2; DiscountPartner::where('establishment_id', $establishmentId)->where('slug', $slug)->when($except, fn ($q) => $q->whereKeyNot($except))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    // ───────────────────────── الخطط وأصناف البيع ─────────────────────────

    /** صنف البيع للخطة (خدمة بسعرها)، يُنشأ أول مرة ويتحدّث مع الخطة */
    public function syncProduct(DiscountPlan $plan): Product
    {
        $attrs = ['name' => __('بطاقة خصم').' — '.$plan->name, 'name_en' => $plan->name_en ? 'Discount card — '.$plan->name_en : null, 'price' => $plan->price,
            'description' => $plan->description, 'is_active' => (bool) ($plan->is_active ?? true), 'no_discount' => true];
        if ($plan->product_id && ($p = Product::withTemplates()->withTrashed()->find($plan->product_id))) {
            $p->trashed() && $p->restore();
            $p->fill($attrs)->isDirty() && $p->save();

            return $p;
        }
        $p = Product::create($attrs + ['establishment_id' => $plan->establishment_id, 'sku' => 'DCP-'.strtoupper(Str::random(6)), 'type' => 'service', 'cost' => 0,
            'is_sellable' => true, 'is_purchasable' => false]);
        $plan->forceFill(['product_id' => $p->id])->saveQuietly();

        return $p;
    }

    public static function planFor(Product $product): ?DiscountPlan
    {
        return $product->type === 'service' ? DiscountPlan::where('establishment_id', $product->establishment_id)->where('product_id', $product->id)->first() : null;
    }

    // ───────────────────────── الإصدار ─────────────────────────

    /** رقم من 16 خانة: 15 عشوائية ورمز Luhn، فريد في المنصة */
    public static function newNumber(): string
    {
        do {
            $body = (string) random_int(1, 9).str_pad((string) random_int(0, 99999999999999), 14, '0', STR_PAD_LEFT);
            $number = $body.GiftCardService::luhn($body);
        } while (DiscountCard::where('number', $number)->exists());

        return $number;
    }

    public static function validNumber(string $number): bool
    {
        return (bool) preg_match('/^\d{16}$/', $number) && GiftCardService::luhn(substr($number, 0, 15)) === (int) $number[15];
    }

    /**
     * يصدر بطاقات الخطة ($count اشتراكات × عدد بطاقات الخطة): العضو الأول باسم العميل، والباقي بلا اسم يُكتب لاحقًا.
     *
     * @param  array{party_id?: ?int, holder_name?: ?string, holder_phone?: ?string, starts_on?: ?string, source?: string}  $d
     * @return Collection<int, DiscountCard>
     */
    public function issue(DiscountPlan $plan, int $count, array $d, ?User $user, array $ref = []): Collection
    {
        $party = ! empty($d['party_id']) ? Party::where('establishment_id', $plan->establishment_id)->find($d['party_id']) : null;
        $start = CarbonImmutable::parse($d['starts_on'] ?? now(config('app.display_timezone'))->toDateString());
        $end = $start->addMonthsNoOverflow(max(1, (int) $plan->months))->subDay();
        $out = collect();
        for ($i = 0; $i < $count * max(1, (int) $plan->members); $i++) {
            $first = $i === 0;
            $out->push(DiscountCard::create([
                'establishment_id' => $plan->establishment_id, 'discount_plan_id' => $plan->id, 'party_id' => $party?->id,
                'number' => self::newNumber(), 'token' => Str::random(43),
                'holder_name' => $first ? (($d['holder_name'] ?? null) ?: $party?->name) : null,
                'holder_phone' => $first ? (($d['holder_phone'] ?? null) ?: $party?->phone) : null,
                'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'status' => 'active',
                'source' => $d['source'] ?? 'manual', 'issued_by' => $user?->id, ...$ref,
            ]));
        }

        return $out;
    }

    /** سطر فاتورة لصنف خطة: بطاقات بعدد الكمية، أو ربط بطاقات طلب المتجر المصدرة عند الدفع بالفاتورة */
    public function fromSale(Invoice $invoice, InvoiceItem $item, Product $product, ?User $user): Collection
    {
        if (! ($plan = self::planFor($product))) {
            return collect();
        }
        if ($invoice->online_order_id) {
            $issued = DiscountCard::where('online_order_id', $invoice->online_order_id)->where('discount_plan_id', $plan->id)->whereNull('invoice_id');
            if ((clone $issued)->exists()) {
                (clone $issued)->update(['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id]);

                return $issued->get();
            }
        }

        return $this->issue($plan, max(1, (int) round((float) $item->quantity)), ['party_id' => $invoice->party_id, 'source' => $invoice->online_order_id ? 'online' : 'pos'], $user,
            ['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id, 'online_order_id' => $invoice->online_order_id]);
    }

    /** طلب المتجر بعد تأكيد الدفع: البطاقة تصل العميل فورًا، وتُربط بفاتورته عند الفوترة */
    public function fromOrder(OnlineOrder $order): Collection
    {
        $order->loadMissing('items.product');
        $out = collect();
        foreach ($order->items as $item) {
            if (! $item->product || ! ($plan = self::planFor($item->product)) || DiscountCard::where('online_order_item_id', $item->id)->exists()) {
                continue;
            }
            $out = $out->concat($this->issue($plan, max(1, (int) round((float) $item->quantity)), ['party_id' => $order->party_id, 'source' => 'online'], null,
                ['online_order_id' => $order->id, 'online_order_item_id' => $item->id]));
        }

        return $out;
    }

    /** مرتجع سطر الخطة: تُلغى بطاقات الكمية المرتجعة (الأحدث، والأقل استخدامًا أولًا) */
    public function returnItem(InvoiceItem $item, float $quantity, ?User $user): int
    {
        $plan = DiscountPlan::where('product_id', $item->product_id)->first();
        $per = max(1, (int) ($plan?->members ?? 1));
        $cards = DiscountCard::where('invoice_item_id', $item->id)->where('status', 'active')->orderBy('uses_count')->latest('id')->limit((int) round($quantity) * $per)->get();
        $cards->each(fn (DiscountCard $c) => $this->cancel($c, __('مرتجع الفاتورة :n', ['n' => $item->invoice?->number])));

        return $cards->count();
    }

    public function cancel(DiscountCard $card, string $reason): DiscountCard
    {
        $card->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 200)]);
        $this->refreshPass($card);

        return $card;
    }

    /** تجديد البطاقة بمدة خطتها من نهايتها (أو من اليوم إن انتهت) */
    public function renew(DiscountCard $card, ?int $months = null): DiscountCard
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $from = $card->ends_on->toDateString() >= $today->toDateString() ? CarbonImmutable::parse($card->ends_on->toDateString())->addDay() : $today;
        $card->update(['ends_on' => $from->addMonthsNoOverflow($months ?? max(1, (int) $card->plan->months))->subDay()->toDateString(),
            'status' => 'active', 'cancelled_at' => null, 'cancel_reason' => null]);
        $this->refreshPass($card);

        return $card;
    }

    private function refreshPass(DiscountCard $card): void
    {
        if ($pass = WalletPass::where('discount_card_id', $card->id)->first()) {
            \App\Jobs\RefreshWalletPass::dispatch($pass->id)->afterCommit();
        }
    }

    // ───────────────────────── التحقق والاستخدام عند الشريك ─────────────────────────

    /** البطاقة من رقمها (بمسافات أو بلا) أو من رابط صفحتها الممسوح بالـ QR، داخل شبكة الشريك فقط */
    public function find(DiscountPartner $partner, string $input): ?DiscountCard
    {
        $input = trim($input);
        $query = DiscountCard::with('plan')->where('establishment_id', $partner->establishment_id);
        if (preg_match('~/dc/([A-Za-z0-9]{43})~', $input, $m)) {
            return $query->where('token', $m[1])->first();
        }
        $digits = preg_replace('/\D/', '', strtr($input, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));

        return self::validNumber($digits) ? $query->where('number', $digits)->first() : null;
    }

    /** بداية فترة حد الميزة (null = بلا حد) */
    private function periodStart(DiscountBenefit $b, DiscountCard $card): ?CarbonImmutable
    {
        $tz = config('app.display_timezone');
        $now = CarbonImmutable::now($tz);

        $start = match ($b->limit_period) {
            'day' => $now->startOfDay(),
            'month' => $now->startOfMonth(),
            'year' => $now->startOfYear(),
            'card' => CarbonImmutable::parse($card->starts_on->toDateString(), $tz)->startOfDay(),
            default => null,
        };

        return $start?->setTimezone(config('app.timezone'));
    }

    /** المتبقي من مرات الميزة لهذه البطاقة (null = بلا حد) */
    public function remaining(DiscountBenefit $b, DiscountCard $card): ?int
    {
        if (! $b->limit_count) {
            return null;
        }
        $used = DiscountCardUse::where('discount_card_id', $card->id)->where('discount_benefit_id', $b->id)->whereNull('voided_at')
            ->when($this->periodStart($b, $card), fn ($q, $from) => $q->where('created_at', '>=', $from))->count();

        return max(0, $b->limit_count - $used);
    }

    /** مزايا الشريك السارية لخطة البطاقة، مع المتبقي من كل ميزة */
    public function benefitsFor(DiscountPartner $partner, DiscountCard $card): Collection
    {
        return $partner->benefits->filter(fn (DiscountBenefit $b) => $b->running() && $b->forPlan($card->discount_plan_id))
            ->map(fn (DiscountBenefit $b) => ['benefit' => $b, 'remaining' => $this->remaining($b, $card)])->values();
    }

    /**
     * يسجل استخدام البطاقة عند الشريك ويعيد الاستخدام بالخصم المحسوب من الميزة.
     *
     * @param  array{benefit: string, bill: float|string, discount?: float|string|null, branch?: ?string, reference?: ?string, note?: ?string}  $d
     */
    public function record(DiscountPartner $partner, DiscountCard $card, array $d): DiscountCardUse
    {
        return DB::transaction(function () use ($partner, $card, $d) {
            $card = DiscountCard::whereKey($card->id)->lockForUpdate()->first();
            $fail = fn (string $field, string $m) => throw ValidationException::withMessages([$field => $m]);
            if ($card->establishment_id !== $partner->establishment_id) {
                $fail('card', __('البطاقة ليست من هذه الشبكة.'));
            }
            if (! $card->usable()) {
                $fail('card', __('البطاقة :s، فلا يُطبق الخصم.', ['s' => __(DiscountCard::STATUSES[$card->state()])]));
            }
            if (! $partner->listed()) {
                $fail('card', __('الشراكة موقوفة. تواصل مع إدارة الشبكة.'));
            }
            $benefit = $partner->benefits()->where('public_id', $d['benefit'] ?? '')->first();
            if (! $benefit || ! $benefit->running() || ! $benefit->forPlan($card->discount_plan_id)) {
                $fail('benefit', __('الميزة غير متاحة لهذه البطاقة.'));
            }
            $bill = round((float) $d['bill'], 2);
            if ($benefit->min_spend !== null && $bill < (float) $benefit->min_spend) {
                $fail('bill', __('الحد الأدنى للفاتورة لهذه الميزة :n.', ['n' => rtrim(rtrim(number_format((float) $benefit->min_spend, 2), '0'), '.')]));
            }
            if ($this->remaining($benefit, $card) === 0) {
                $fail('benefit', __('استُخدمت هذه الميزة بالحد المسموح للبطاقة في هذه الفترة.'));
            }
            if (self::settings($partner->establishment)['require_reference'] && blank($d['reference'] ?? null)) {
                $fail('reference', __('رقم الفاتورة مطلوب.'));
            }
            $branch = ! empty($d['branch']) ? $partner->branches()->where('public_id', $d['branch'])->first() : null;
            $discount = $benefit->discountOn($bill, isset($d['discount']) && $d['discount'] !== '' ? (float) $d['discount'] : null);
            $use = DiscountCardUse::create([
                'establishment_id' => $partner->establishment_id, 'discount_card_id' => $card->id, 'discount_partner_id' => $partner->id,
                'discount_partner_branch_id' => $branch?->id, 'discount_benefit_id' => $benefit->id,
                'bill_amount' => $bill, 'discount_amount' => $discount, 'reference' => $d['reference'] ?? null, 'note' => $d['note'] ?? null,
            ]);
            $card->increment('uses_count');
            $card->increment('saved_total', $discount);

            return $use;
        });
    }

    /** إلغاء استخدام (خطأ في الإدخال) خلال 24 ساعة من الشريك، أو في أي وقت من إدارة الشبكة */
    public function void(DiscountCardUse $use): void
    {
        if ($use->voided_at) {
            return;
        }
        DB::transaction(function () use ($use) {
            $use->update(['voided_at' => now()]);
            DiscountCard::whereKey($use->discount_card_id)->where('uses_count', '>', 0)->decrement('uses_count');
            DiscountCard::whereKey($use->discount_card_id)->decrement('saved_total', (float) $use->discount_amount);
        });
    }

    // ───────────────────────── الدليل والتقارير ─────────────────────────

    /** المسافة بالكيلومتر (Haversine) — تُحسب في PHP لتعمل على MySQL وSQLite */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = fn ($x) => $x * M_PI / 180;
        $h = sin($r($lat2 - $lat1) / 2) ** 2 + cos($r($lat1)) * cos($r($lat2)) * sin($r($lng2 - $lng1) / 2) ** 2;

        return 12742 * atan2(sqrt($h), sqrt(1 - $h));
    }

    /** الشركاء الظاهرون في الدليل بفئاتهم وفروعهم ومزاياهم السارية */
    public function listed(Establishment $est): Collection
    {
        return DiscountPartner::with(['category.parent', 'branches', 'benefits'])->where('establishment_id', $est->id)->where('is_active', true)
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('name')->get()
            ->filter(fn (DiscountPartner $p) => $p->listed())
            ->each(fn (DiscountPartner $p) => $p->setRelation('benefits', $p->benefits->filter(fn ($b) => $b->running())->values()))->values();
    }

    /** ترتيب الشركاء بالأقرب: أقرب فرع لكل شريك (والشريك بلا إحداثيات في الآخر) */
    public static function nearest(Collection $partners, float $lat, float $lng): Collection
    {
        return $partners->map(function (DiscountPartner $p) use ($lat, $lng) {
            $best = $p->branches->filter(fn (DiscountPartnerBranch $b) => $b->located())
                ->map(fn ($b) => ['branch' => $b, 'km' => self::km($lat, $lng, $b->lat, $b->lng)])->sortBy('km')->first();
            $p->setAttribute('distance_km', $best ? round($best['km'], 1) : null);

            return $p;
        })->sortBy(fn ($p) => $p->distance_km ?? PHP_INT_MAX)->values();
    }

    /**
     * أرقام التقرير لفترة (تواريخ محلية).
     *
     * @return array{sold: int, revenue: float, active: int, expiring: int, uses: int, bills: float, saved: float, plans: Collection, partners: Collection, months: Collection}
     */
    public function report(Establishment $est, string $from, string $to): array
    {
        $tz = config('app.display_timezone');
        $start = CarbonImmutable::parse($from, $tz)->startOfDay()->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($to, $tz)->endOfDay()->setTimezone(config('app.timezone'));
        $cards = DiscountCard::where('establishment_id', $est->id);
        $sold = (clone $cards)->whereBetween('created_at', [$start, $end]);
        $uses = DiscountCardUse::where('establishment_id', $est->id)->whereNull('voided_at')->whereBetween('created_at', [$start, $end]);
        $revenue = (float) InvoiceItem::whereIn('id', (clone $sold)->whereNotNull('invoice_item_id')->select('invoice_item_id'))->sum('line_total');

        $plans = DiscountPlan::where('establishment_id', $est->id)->orderBy('sort')->orderBy('id')->get()->map(fn (DiscountPlan $p) => [
            'plan' => $p,
            'sold' => (clone $sold)->where('discount_plan_id', $p->id)->count(),
            'active' => (clone $cards)->where('discount_plan_id', $p->id)->activeToday()->count(),
        ]);
        $byPartner = (clone $uses)->reorder()->selectRaw('discount_partner_id, COUNT(*) as n, SUM(bill_amount) as bills, SUM(discount_amount) as saved, COUNT(DISTINCT discount_card_id) as cards')
            ->groupBy('discount_partner_id')->get()->keyBy('discount_partner_id');
        $partners = DiscountPartner::where('establishment_id', $est->id)->whereIn('id', $byPartner->keys())->get()
            ->map(fn ($p) => ['partner' => $p, 'uses' => (int) $byPartner[$p->id]->n, 'cards' => (int) $byPartner[$p->id]->cards,
                'bills' => round((float) $byPartner[$p->id]->bills, 2), 'saved' => round((float) $byPartner[$p->id]->saved, 2)])
            ->sortByDesc('uses')->values();
        // الأشهر في PHP (لا دوال تاريخ خاصة بقاعدة)
        $months = (clone $uses)->get(['created_at', 'discount_amount'])->groupBy(fn ($u) => $u->created_at->timezone($tz)->format('Y-m'))
            ->map(fn ($g) => ['uses' => $g->count(), 'saved' => round((float) $g->sum('discount_amount'), 2)])->sortKeys();

        return [
            'sold' => (clone $sold)->count(), 'revenue' => round($revenue, 2),
            'active' => (clone $cards)->activeToday()->count(),
            'expiring' => (clone $cards)->expiringWithin(30)->count(),
            'uses' => (clone $uses)->count(), 'bills' => round((float) (clone $uses)->sum('bill_amount'), 2), 'saved' => round((float) (clone $uses)->sum('discount_amount'), 2),
            'plans' => $plans, 'partners' => $partners, 'months' => $months,
        ];
    }
}
