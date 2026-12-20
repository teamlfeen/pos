<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Appointment;
use App\Models\BookableService;
use App\Models\Branch;
use App\Models\Establishment;
use App\Models\GymCheckin;
use App\Models\GymMembership;
use App\Models\GymMembershipLog;
use App\Models\GymPlan;
use App\Models\GymWaiver;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletPass;
use App\Platform\DemoAccounts;
use App\Support\Addons;
use App\Support\Brand;
use App\Support\CustomTheme;
use App\Support\StoreDomain;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * نشاط النادي الرياضي (TAS-3615): الباقات وأصناف بيعها، والاشتراك من نقطة البيع والمتجر ويدويًا، والتمديد (شراء باقة من الفئة نفسها
 * والعضوية قائمة يضيف مدتها بعد نهايتها)، وأيام التعويض، والتجميد وفكّه برد الأيام غير المستخدمة، والإلغاء والمرتجع، ورمز الدخول
 * المتجدد كل 30 ثانية، والدخول عند الاستقبال بزيارة واحدة محسوبة في اليوم. كل عملية على العضوية تُكتب في سجلها.
 */
class GymMemberships
{
    /** static_number: يُقبل رقم العضوية الثابت (بطاقة المحفظة) عند الاستقبال؛ member_freeze: يجمّد المشترك من البوابة؛ online: البيع والتمديد من البوابة */
    public const DEFAULTS = ['static_number' => true, 'member_freeze' => true, 'online' => true];

    /** مدة رمز الدخول بالثواني، ويُقبل الرمز السابق والتالي لتأخر الشاشة أو الساعة */
    public const CODE_STEP = 30;

    public static function on(?Establishment $est): bool
    {
        return Addons::on($est, 'gym');
    }

    /**
     * منشأة نادٍ (TAS-3620): إضافة النادي مفعّلة ونشاطها نادٍ رياضي، فيصير «العميل» عضوًا بنموذجه
     * (بلا «شركة» ولا عنوان، وفيه الجنسية وصورة الوجه والفرع والحالة وجهة العمل)
     */
    public static function club(?Establishment $est): bool
    {
        return $est && self::on($est) && Activity::where('establishment_id', $est->id)->whereIn('kind', DemoAccounts::GYM_KINDS)->exists();
    }

    /** نص إقرار التنازل وإخلاء المسؤولية (TAS-3620): فارغ = لا يُطلب */
    public static function waiver(Establishment $est): array
    {
        $w = (array) ($est->settings['gym_waiver'] ?? []);

        return ['body' => trim((string) ($w['body'] ?? '')), 'body_en' => trim((string) ($w['body_en'] ?? ''))];
    }

    /** بصمة النص الحالي: تعديله يطلب من كل عضو موافقة جديدة */
    public static function waiverVersion(Establishment $est): ?string
    {
        $w = self::waiver($est);

        return $w['body'] === '' ? null : substr(sha1($w['body']."\n".$w['body_en']), 0, 16);
    }

    /** آخر موافقة للعضو على النص الحالي، أو null إن لم يوافق بعد (أو لا إقرار مطلوب) */
    public static function waiverSigned(Party $party): ?GymWaiver
    {
        $v = $party->establishment ? self::waiverVersion($party->establishment) : null;

        return $v ? GymWaiver::where('party_id', $party->id)->where('version', $v)->latest('accepted_at')->first() : null;
    }

    /** تسجيل الموافقة بنسخة النص كما عُرض، ووقتها، والقناة (البوابة أو الاستقبال) والموظف */
    public function acceptWaiver(Party $party, string $channel, ?User $user = null, ?string $ip = null): ?GymWaiver
    {
        $est = $party->establishment;
        $v = self::waiverVersion($est);
        if (! $v) {
            return null;
        }
        $w = self::waiver($est);

        return self::waiverSigned($party) ?? GymWaiver::create(['establishment_id' => $est->id, 'party_id' => $party->id, 'version' => $v,
            'body' => $w['body'].($w['body_en'] !== '' ? "\n\n".$w['body_en'] : ''), 'channel' => $channel, 'user_id' => $user?->id, 'ip' => $ip, 'accepted_at' => now()]);
    }

    public static function settings(Establishment $est): array
    {
        $s = (array) ($est->settings['gym'] ?? []) + self::DEFAULTS;

        return array_map(fn ($v) => (bool) $v, array_intersect_key($s, self::DEFAULTS));
    }

    /** مرافق النادي والخدمات المجانية الافتراضية (TAS-3621): يعدّلها النادي، والمفاتيح ثابتة لأن الباقات والعضويات تحفظها */
    public const CATALOG = [
        'facilities' => [
            'gym' => ['name' => 'صالة الحديد', 'name_en' => 'Weights hall'],
            'cardio' => ['name' => 'صالة اللياقة', 'name_en' => 'Cardio zone'],
            'pool' => ['name' => 'المسبح', 'name_en' => 'Swimming pool'],
            'sauna' => ['name' => 'الساونا والبخار', 'name_en' => 'Sauna & steam'],
            'classes' => ['name' => 'الحصص الجماعية', 'name_en' => 'Group classes'],
        ],
        'perks' => [
            'inbody' => ['name' => 'قياس InBody', 'name_en' => 'InBody scan'],
            'diet' => ['name' => 'برنامج غذائي', 'name_en' => 'Nutrition plan'],
            'assessment' => ['name' => 'تقييم لياقة مع مدرب', 'name_en' => 'Fitness assessment'],
            'guest' => ['name' => 'دعوة صديق', 'name_en' => 'Guest pass'],
        ],
    ];

    /**
     * مرافق النادي وخدماته المجانية: ما ضبطه النادي، وإلا الافتراضي
     *
     * @return array{facilities: array<string, array{name:string,name_en:?string}>, perks: array<string, array{name:string,name_en:?string}>}
     */
    public static function catalog(Establishment $est): array
    {
        $saved = (array) ($est->settings['gym_catalog'] ?? []);
        $out = [];
        foreach (self::CATALOG as $kind => $defaults) {
            $out[$kind] = array_key_exists($kind, $saved) ? (array) $saved[$kind]
                : array_map(fn ($i) => ['name' => __($i['name']), 'name_en' => $i['name_en']], $defaults);
        }

        return $out;
    }

    public static function today(): CarbonImmutable
    {
        return GymMembership::today();
    }

    // ───────────────────────── الباقات وأصناف البيع ─────────────────────────

    /** صنف البيع للباقة (خدمة بسعرها)، يُنشأ أول مرة ويتحدّث معها */
    public function syncProduct(GymPlan $plan): Product
    {
        $name = $plan->category ? $plan->category.' — '.$plan->name : $plan->name;
        $en = $plan->name_en ? ($plan->category_en ? $plan->category_en.' — '.$plan->name_en : $plan->name_en) : null;
        $attrs = ['name' => __('اشتراك').' '.$name, 'name_en' => $en ? 'Membership '.$en : null, 'price' => $plan->price,
            'description' => $plan->description, 'is_active' => (bool) ($plan->is_active ?? true), 'no_discount' => false];
        if ($plan->product_id && ($p = Product::withTemplates()->withTrashed()->find($plan->product_id))) {
            $p->trashed() && $p->restore();
            $p->fill($attrs)->isDirty() && $p->save();

            return $p;
        }
        $p = Product::create($attrs + ['establishment_id' => $plan->establishment_id, 'sku' => 'GYM-'.strtoupper(Str::random(6)), 'type' => 'service', 'cost' => 0,
            'is_sellable' => true, 'is_purchasable' => false]);
        $plan->forceFill(['product_id' => $p->id])->saveQuietly();

        return $p;
    }

    public static function planFor(Product $product): ?GymPlan
    {
        return $product->type === 'service' ? GymPlan::where('establishment_id', $product->establishment_id)->where('product_id', $product->id)->first() : null;
    }

    // ───────────────────────── الاشتراك والتمديد ─────────────────────────

    /** رقم من 10 خانات (9 عشوائية ورمز Luhn)، فريد في المنصة، يُقرأ بقارئ الباركود */
    public static function newNumber(): string
    {
        do {
            $body = (string) random_int(1, 9).str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            $number = $body.GiftCardService::luhn($body);
        } while (GymMembership::where('number', $number)->exists());

        return $number;
    }

    /**
     * عضوية المشترك (غير الملغاة) في فئة الباقة، وهي التي يمدّدها شراء باقة جديدة من الفئة. والمنتهية تتجدد بالرقم نفسه
     * وبطاقة المحفظة نفسها، فتبدأ من يوم الشراء برصيد جديد، وسجلها يحفظ ما قبلها.
     */
    public static function current(Party $party, ?string $category): ?GymMembership
    {
        return GymMembership::where('establishment_id', $party->establishment_id)->where('party_id', $party->id)->where('status', 'active')
            ->whereHas('plan', fn ($q) => $category === null ? $q->whereNull('category') : $q->where('category', $category))
            ->orderByDesc('ends_on')->first();
    }

    /**
     * اشتراك بالباقة: يمدّد العضوية القائمة في الفئة نفسها، أو يُنشئ عضوية جديدة.
     *
     * @param  array{starts_on?: ?string, branch_id?: ?int, source?: string, by?: string, note?: ?string}  $d
     * @param  array{invoice_id?: ?int, invoice_item_id?: ?int, online_order_id?: ?int, online_order_item_id?: ?int}  $ref
     */
    public function subscribe(GymPlan $plan, Party $party, array $d, ?User $user, array $ref = []): GymMembership
    {
        if ($party->establishment_id !== $plan->establishment_id) {
            throw ValidationException::withMessages(['party_id' => __('العميل من منشأة أخرى.')]);
        }
        // الفئة العمرية (TAS-3621): تُفحص قبل البيع، والبوابة تفحصها قبل الدفع فلا تُرفض عضوية دُفعت
        if (($d['source'] ?? null) !== 'online' && ($problem = $plan->ageProblem($party))) {
            throw ValidationException::withMessages(['party_id' => $problem]);
        }
        // نوع الفرع (TAS-3623): لا تُباع في فرع رجالي باقة نسائية أو لعضوة، والعكس
        if (($d['source'] ?? null) !== 'online' && ! empty($d['branch_id']) && ($branch = Branch::where('establishment_id', $plan->establishment_id)->find($d['branch_id']))
            && $plan->branchProblem($branch, $party) === 'gender') {
            throw ValidationException::withMessages(['party_id' => __('فرع :branch :type، والباقة أو العضو لا يناسبانه.', ['branch' => $branch->name, 'type' => __(Branch::CLUB_GENDERS[$branch->club_gender])])]);
        }
        if (empty($d['starts_on']) && ($m = self::current($party, $plan->category))) {
            return $this->extend($m, $plan, $user, $ref, $d['by'] ?? 'staff', $d['note'] ?? null);
        }

        return DB::transaction(function () use ($plan, $party, $d, $user, $ref) {
            $start = CarbonImmutable::parse($d['starts_on'] ?? self::today()->toDateString())->startOfDay();
            $m = GymMembership::create([
                'establishment_id' => $plan->establishment_id, 'gym_plan_id' => $plan->id, 'party_id' => $party->id, 'branch_id' => $d['branch_id'] ?? null,
                'number' => self::newNumber(), 'token' => Str::random(43),
                'starts_on' => $start->toDateString(), 'ends_on' => $plan->endFrom($start)->toDateString(), 'status' => 'active',
                'visits_total' => $plan->visits, 'freeze_days_total' => $plan->freeze_days, 'freeze_times_total' => $plan->freeze_times,
                'pt_sessions_left' => $plan->pt_sessions, 'perks' => self::addPerks(null, $plan) ?: null, 'source' => $d['source'] ?? 'manual', 'issued_by' => $user?->id,
                ...array_intersect_key($ref, array_flip(['invoice_id', 'invoice_item_id', 'online_order_id', 'online_order_item_id'])),
            ]);
            $this->log($m, 'created', $user, ['days' => null, 'ends_before' => null, 'ends_after' => $m->ends_on, 'gym_plan_id' => $plan->id,
                'invoice_id' => $ref['invoice_id'] ?? null, 'online_order_id' => $ref['online_order_id'] ?? null, 'by' => $d['by'] ?? 'staff', 'note' => $d['note'] ?? null]);

            return $m;
        });
    }

    /** تمديد بباقة: مدتها تبدأ بعد نهاية العضوية (أو من اليوم إن انتهت)، ويُضاف رصيدها، وتصير الباقة الحالية للعضوية */
    public function extend(GymMembership $m, GymPlan $plan, ?User $user, array $ref = [], string $by = 'staff', ?string $note = null): GymMembership
    {
        if ($m->status === 'cancelled') {
            throw ValidationException::withMessages(['membership' => __('العضوية ملغاة.')]);
        }

        return DB::transaction(function () use ($m, $plan, $user, $ref, $by, $note) {
            $m = GymMembership::lockForUpdate()->findOrFail($m->id);
            $today = self::today();
            $before = CarbonImmutable::parse($m->ends_on->toDateString());
            $expired = $before->lessThan($today);
            $from = $expired ? $today : $before->addDay();
            $after = $plan->endFrom($from);
            $m->fill([
                'gym_plan_id' => $plan->id, 'ends_on' => $after->toDateString(),
                // منتهية: يبدأ رصيد جديد؛ قائمة: يُضاف رصيد الباقة إلى ما بقي (بلا حد في أيٍّ منهما = بلا حد)
                'visits_total' => $plan->visits === null || (! $expired && $m->visits_total === null) ? null : ($expired ? $plan->visits : $m->visits_total + $plan->visits),
                'visits_used' => $expired ? 0 : $m->visits_used,
                'freeze_days_total' => ($expired ? 0 : $m->freeze_days_total) + $plan->freeze_days,
                'freeze_days_used' => $expired ? 0 : $m->freeze_days_used,
                'freeze_times_total' => ($expired ? 0 : $m->freeze_times_total) + $plan->freeze_times,
                'freezes_used' => $expired ? 0 : $m->freezes_used,
                'pt_sessions_left' => $m->pt_sessions_left + $plan->pt_sessions,
                // الخدمات المجانية تُضاف إلى ما بقي، والمنتهية تبدأ رصيدًا جديدًا
                'perks' => self::addPerks($expired ? null : $m->perks, $plan) ?: null,
                ...($expired ? ['starts_on' => $today->toDateString()] : []),
            ])->save();
            $days = $expired ? (int) $today->diffInDays($after) + 1 : (int) $before->diffInDays($after);
            $this->log($m, 'extended', $user, ['days' => $days, 'ends_before' => $before, 'ends_after' => $after, 'gym_plan_id' => $plan->id,
                'invoice_id' => $ref['invoice_id'] ?? null, 'online_order_id' => $ref['online_order_id'] ?? null, 'by' => $by, 'note' => $note]);
            $this->refreshPass($m);

            return $m;
        });
    }

    /** أيام تعويض بقرار الإدارة (عطل في النادي، إغلاق، شكوى) تُضاف إلى النهاية */
    public function compensate(GymMembership $m, int $days, string $note, ?User $user): GymMembership
    {
        if ($days < 1 || $days > 365) {
            throw ValidationException::withMessages(['days' => __('أيام التعويض بين 1 و365.')]);
        }
        if ($m->status === 'cancelled') {
            throw ValidationException::withMessages(['membership' => __('العضوية ملغاة.')]);
        }
        $before = CarbonImmutable::parse($m->ends_on->toDateString());
        $m->update(['ends_on' => $before->addDays($days)->toDateString()]);
        $this->log($m, 'compensated', $user, ['days' => $days, 'ends_before' => $before, 'ends_after' => $m->ends_on, 'note' => $note]);
        $this->refreshPass($m);

        return $m;
    }

    // ───────────────────────── التجميد ─────────────────────────

    /**
     * تجميد من تاريخ بعدد أيام: النهاية تتأخر بقدرها، وفي حدود رصيد الأيام والمرات (الإدارة تتجاوز الحد بـ $override).
     */
    public function freeze(GymMembership $m, string $from, int $days, ?User $user, string $by = 'staff', ?string $note = null, bool $override = false): GymMembership
    {
        $today = self::today();
        $start = CarbonImmutable::parse($from)->startOfDay();
        $fail = fn (string $msg) => throw ValidationException::withMessages(['days' => $msg]);
        if ($m->status === 'cancelled' || $m->ends_on->toDateString() < $today->toDateString()) {
            $fail(__('لا يمكن تجميد عضوية منتهية أو ملغاة.'));
        }
        if ($m->hasFreeze()) {
            $fail(__('على العضوية تجميد قائم. فكّه أولًا.'));
        }
        if ($days < 1) {
            $fail(__('أيام التجميد يوم واحد على الأقل.'));
        }
        if ($start->lessThan($today) || $start->toDateString() > $m->ends_on->toDateString()) {
            $fail(__('يبدأ التجميد من اليوم حتى نهاية العضوية.'));
        }
        if (! $override) {
            if ($m->freezesLeft() < 1) {
                $fail(__('استُخدمت كل مرات التجميد في هذا الاشتراك.'));
            }
            if ($days > $m->freezeDaysLeft()) {
                $fail(__('المتاح للتجميد :n فقط.', ['n' => GymPlan::countLabel($m->freezeDaysLeft(), 'day')]));
            }
        }
        $before = CarbonImmutable::parse($m->ends_on->toDateString());
        $m->update(['frozen_from' => $start->toDateString(), 'frozen_until' => $start->addDays($days - 1)->toDateString(), 'ends_on' => $before->addDays($days)->toDateString(),
            'freeze_days_used' => $m->freeze_days_used + $days, 'freezes_used' => $m->freezes_used + 1]);
        $this->log($m, 'frozen', $user, ['days' => $days, 'ends_before' => $before, 'ends_after' => $m->ends_on, 'by' => $by,
            // التواريخ بلا نص مترجم: الملاحظة محفوظة وتظهر بلغة من يقرؤها
            'note' => $m->frozen_from->format('Y-m-d').' – '.$m->frozen_until->format('Y-m-d').($note ? ' · '.$note : '')]);
        $this->refreshPass($m);

        return $m;
    }

    /** فك التجميد: الأيام غير المستخدمة تعود إلى الرصيد وتنقص من النهاية، والتجميد الذي لم يبدأ لا تُحسب مرته */
    public function unfreeze(GymMembership $m, ?User $user, string $by = 'staff'): GymMembership
    {
        if (! $m->hasFreeze()) {
            throw ValidationException::withMessages(['membership' => __('لا يوجد تجميد قائم.')]);
        }
        $today = self::today();
        $from = CarbonImmutable::parse($m->frozen_from->toDateString());
        $until = CarbonImmutable::parse($m->frozen_until->toDateString());
        $started = $from->lessThanOrEqualTo($today);
        $unused = (int) ($started ? $today : $from)->diffInDays($until) + 1;
        $before = CarbonImmutable::parse($m->ends_on->toDateString());
        $m->update([
            'ends_on' => $before->subDays($unused)->toDateString(), 'freeze_days_used' => max(0, $m->freeze_days_used - $unused),
            'freezes_used' => $started ? $m->freezes_used : max(0, $m->freezes_used - 1),
            'frozen_from' => $started && $today->greaterThan($from) ? $m->frozen_from : null, 'frozen_until' => $started && $today->greaterThan($from) ? $today->subDay()->toDateString() : null,
        ]);
        $this->log($m, 'unfrozen', $user, ['days' => -$unused, 'ends_before' => $before, 'ends_after' => $m->ends_on, 'by' => $by]);
        $this->refreshPass($m);

        return $m;
    }

    // ───────────────────────── الإلغاء والمرتجع ─────────────────────────

    public function cancel(GymMembership $m, string $reason, ?User $user): GymMembership
    {
        $m->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 200)]);
        $this->log($m, 'cancelled', $user, ['ends_before' => $m->ends_on, 'ends_after' => $m->ends_on, 'note' => $reason]);
        $this->refreshPass($m);

        return $m;
    }

    public function reactivate(GymMembership $m, ?User $user): GymMembership
    {
        $m->update(['status' => 'active', 'cancelled_at' => null, 'cancel_reason' => null]);
        $this->log($m, 'reactivated', $user, ['ends_before' => $m->ends_on, 'ends_after' => $m->ends_on]);
        $this->refreshPass($m);

        return $m;
    }

    /** سطر فاتورة لصنف باقة: اشتراك أو تمديد لكل وحدة من الكمية، أو ربط ما نُفّذ عند دفع طلب المتجر بالفاتورة */
    public function fromSale(Invoice $invoice, InvoiceItem $item, Product $product, ?User $user): Collection
    {
        if (! ($plan = self::planFor($product))) {
            return collect();
        }
        if ($invoice->online_order_id && GymMembershipLog::where('online_order_id', $invoice->online_order_id)->exists()) {
            GymMembershipLog::where('online_order_id', $invoice->online_order_id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id]);
            GymMembership::where('online_order_id', $invoice->online_order_id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id]);

            return collect();
        }
        $party = $invoice->party_id ? Party::where('establishment_id', $invoice->establishment_id)->find($invoice->party_id) : null;
        if (! $party) {
            throw ValidationException::withMessages(['party_id' => __('اختر المشترك (العميل) لبيع اشتراك النادي.')]);
        }
        $out = collect();
        for ($i = 0; $i < max(1, (int) round((float) $item->quantity)); $i++) {
            $out->push($this->subscribe($plan, $party, ['branch_id' => $invoice->branch_id, 'source' => 'pos'], $user,
                ['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id]));
        }

        return $out->unique('id')->values();
    }

    /** طلب المتجر (بوابة المشتركين) بعد تأكيد الدفع: الاشتراك أو التمديد فورًا، ويُربط بفاتورته عند الفوترة */
    public function fromOrder(OnlineOrder $order): Collection
    {
        if (! $order->party_id || GymMembershipLog::where('online_order_id', $order->id)->exists()) {
            return collect();
        }
        $order->loadMissing('items.product');
        $party = Party::where('establishment_id', $order->establishment_id)->find($order->party_id);
        $out = collect();
        foreach ($order->items as $item) {
            if (! $party || ! $item->product || ! ($plan = self::planFor($item->product))) {
                continue;
            }
            for ($i = 0; $i < max(1, (int) round((float) $item->quantity)); $i++) {
                $out->push($this->subscribe($plan, $party, ['branch_id' => $order->branch_id, 'source' => 'online', 'by' => 'member'], null,
                    ['online_order_id' => $order->id, 'online_order_item_id' => $item->id]));
            }
        }

        return $out->unique('id')->values();
    }

    /**
     * رصيد الخدمات المجانية بعد إضافة خدمات الباقة. الاسم يُحفظ مع الرصيد، فتبقى الخدمة ظاهرة للعضو ولو حذفها النادي لاحقًا
     *
     * @return array<string, array{name:string,name_en:?string,total:int,used:int}>
     */
    public static function addPerks(?array $current, GymPlan $plan, int $sign = 1): array
    {
        $out = (array) $current;
        $catalog = self::catalog(Establishment::findOrFail($plan->establishment_id))['perks'];
        foreach ((array) $plan->perks as $k => $qty) {
            if ((int) $qty < 1 || ! isset($catalog[$k])) { // خدمة حذفها النادي: يبقى رصيدها ولا يُضاف إليه
                continue;
            }
            $row = ($out[$k] ?? ['total' => 0, 'used' => 0]) + ($catalog[$k] ?? []);
            $row['total'] = max((int) $row['used'], (int) $row['total'] + $sign * (int) $qty);
            $out[$k] = $row;
        }

        return array_filter($out, fn ($r) => $r['total'] > 0);
    }

    /** استهلاك خدمة مجانية من ملف العضو (TAS-3621)، ويُسجَّل في سجل العضوية */
    public function usePerk(GymMembership $m, string $key, ?User $user): GymMembership
    {
        return DB::transaction(function () use ($m, $key, $user) {
            $m = GymMembership::lockForUpdate()->findOrFail($m->id);
            $perks = (array) $m->perks;
            if (! isset($perks[$key]) || $perks[$key]['used'] >= $perks[$key]['total']) {
                throw ValidationException::withMessages(['perk' => __('لا رصيد متبقٍ من هذه الخدمة.')]);
            }
            if ($m->state() === 'cancelled') {
                throw ValidationException::withMessages(['perk' => __('العضوية ملغاة.')]);
            }
            $perks[$key]['used']++;
            $m->forceFill(['perks' => $perks])->save();
            $this->log($m, 'perk_used', $user, ['ends_before' => $m->ends_on, 'ends_after' => $m->ends_on,
                'meta' => ['t' => ':name (:a من :b)', 'perk' => $key, 'name' => $perks[$key]['name'] ?? $key, 'a' => $perks[$key]['used'], 'b' => $perks[$key]['total']]]);

            return $m;
        });
    }

    /** مرتجع سطر الباقة: العضوية التي أنشأها تُلغى، والتمديد الذي أضافه يُطرح من النهاية */
    public function returnItem(InvoiceItem $item, float $quantity, ?User $user): int
    {
        $n = 0;
        $reason = __('مرتجع الفاتورة :n', ['n' => $item->invoice?->number]);
        $logs = GymMembershipLog::where('invoice_id', $item->invoice_id)->whereIn('action', ['created', 'extended'])->whereNull('reversed_at')
            ->whereHas('membership', fn ($q) => $q->where('status', 'active'))->latest('id')->limit(max(1, (int) round($quantity)))->get();
        foreach ($logs as $log) {
            $m = $log->membership;
            $log->update(['reversed_at' => now()]);
            if ($log->action === 'created') {
                $this->cancel($m, $reason, $user);
            } else {
                $before = CarbonImmutable::parse($m->ends_on->toDateString());
                $m->update(['ends_on' => $before->subDays((int) $log->days)->toDateString(),
                    'perks' => $log->plan ? (self::addPerks($m->perks, $log->plan, -1) ?: null) : $m->perks]);
                $this->log($m, 'returned', $user, ['days' => -(int) $log->days, 'ends_before' => $before, 'ends_after' => $m->ends_on, 'invoice_id' => $item->invoice_id, 'note' => $reason]);
                $this->refreshPass($m);
            }
            $n++;
        }

        return $n;
    }

    // ───────────────────────── الدخول ─────────────────────────

    /** رمز الدخول المتجدد (6 أرقام) لنافذة الوقت */
    public static function code(GymMembership $m, ?int $at = null): string
    {
        $step = intdiv($at ?? time(), self::CODE_STEP);

        return str_pad((string) (hexdec(substr(hash_hmac('sha256', $m->number.':'.$step, $m->token.config('app.key')), 0, 8)) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** محتوى رمز QR في البوابة: الرقم والرمز المتجدد */
    public static function qrPayload(GymMembership $m, ?int $at = null): string
    {
        return 'LG:'.$m->number.':'.self::code($m, $at);
    }

    public static function validCode(GymMembership $m, string $code, ?int $at = null): bool
    {
        $at ??= time();
        foreach ([-2, -1, 0, 1] as $k) {
            if (hash_equals(self::code($m, $at + $k * self::CODE_STEP), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * يقرأ ما مسحه الاستقبال: «LG:رقم:رمز» من البوابة، أو الرقم الثابت من بطاقة المحفظة، أو رابط العضوية.
     *
     * @return array{0: ?GymMembership, 1: string, 2: bool} [العضوية، الطريقة، الرمز صحيح]
     */
    public static function resolve(Establishment $est, string $input): array
    {
        $input = trim($input);
        $q = GymMembership::where('establishment_id', $est->id)->with(['plan', 'party']);
        if (preg_match('/^LG:(\d{10}):(\d{6})$/i', $input, $mm)) {
            $m = (clone $q)->where('number', $mm[1])->first();

            return [$m, 'scan', $m && self::validCode($m, $mm[2])];
        }
        if (preg_match('#/gm/([A-Za-z0-9]{43})#', $input, $mm)) {
            return [(clone $q)->where('token', $mm[1])->first(), 'scan', true];
        }
        $digits = preg_replace('/\D/', '', $input);
        if (strlen($digits) === 10 && $digits === preg_replace('/\s/', '', $input)) {
            return [(clone $q)->where('number', $digits)->first(), 'number', true];
        }

        return [null, 'number', false];
    }

    /**
     * بحث الاستقبال بأي شيء (TAS-3619): رقم العضوية، أو الجوال بأي صيغة (05… أو 5… أو ‎+966…)، أو رقم الهوية، أو رمز العميل، أو جزء من الاسم.
     * العضوية السارية أولًا، ثم الأحدث انتهاءً
     */
    public static function search(Establishment $est, string $input, int $limit = 8)
    {
        $input = trim($input);
        $digits = preg_replace('/\D/', '', $input);
        $phone = strlen($digits) >= 7 ? substr($digits, -9) : null; // آخر 9 أرقام تطابق 05… و966…
        $today = self::today()->toDateString();

        return GymMembership::where('establishment_id', $est->id)->with(['plan', 'party'])
            ->where(fn ($q) => $q->when($digits !== '', fn ($y) => $y->where('number', $digits))
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%$input%")->orWhere('code', $input)
                    ->when($phone, fn ($z) => $z->orWhere('phone', 'like', "%$phone")->orWhere('national_id', $digits))))
            ->orderByRaw("CASE WHEN status = 'active' AND ends_on >= ? THEN 0 ELSE 1 END", [$today])->orderByDesc('ends_on')
            ->limit($limit)->get();
    }

    /** محاولة دخول: تُسجَّل دائمًا، والمسموحة الأولى في اليوم تُحسب زيارة */
    public function checkin(Establishment $est, string $input, ?int $branchId, ?User $user, ?string $facility = null): GymCheckin
    {
        [$m, $method, $codeOk] = self::resolve($est, $input);
        $reason = match (true) {
            ! $m => 'unknown',
            ! $codeOk => 'code',
            $method === 'number' && ! self::settings($est)['static_number'] => 'code',
            default => null,
        };
        if ($m && ! $reason) {
            $state = $m->state();
            $reason = self::denial($m, $branchId, $facility);
        }

        return $this->record($est, $m, $branchId, $user, $method, $reason, $facility);
    }

    /** سبب رفض دخول العضوية: حالتها، ثم الفرع ونوعه وفئة صالته (TAS-3623)، ثم المرفق (TAS-3621) */
    private static function denial(GymMembership $m, ?int $branchId, ?string $facility): ?string
    {
        $state = $m->state();

        return match (true) {
            $state !== 'active' => $state,
            (bool) ($why = $m->plan?->branchProblem($branchId ? Branch::where('establishment_id', $m->establishment_id)->find($branchId) : null, $m->party)) => $why,
            ! $m->plan?->allowsFacility($facility) => 'facility',
            default => null,
        };
    }

    /** دخول يدوي من ملف المشترك (نسي الجوال) بالتحقق نفسه */
    public function manualCheckin(GymMembership $m, ?int $branchId, ?User $user, ?string $facility = null): GymCheckin
    {
        return $this->record($m->establishment, $m, $branchId, $user, 'manual', self::denial($m, $branchId, $facility), $facility);
    }

    private function record(Establishment $est, ?GymMembership $m, ?int $branchId, ?User $user, string $method, ?string $reason, ?string $facility = null): GymCheckin
    {
        return DB::transaction(function () use ($est, $m, $branchId, $user, $method, $reason, $facility) {
            $counted = false;
            if ($m && ! $reason) {
                $m = GymMembership::lockForUpdate()->find($m->id);
                $start = now(config('app.display_timezone'))->startOfDay()->timezone(config('app.timezone')); // بتوقيت التخزين: حدود UTC تُسقط زيارات ما بعد 21:00 من يومها
                $counted = ! GymCheckin::where('gym_membership_id', $m->id)->where('allowed', true)->where('created_at', '>=', $start)->exists();
                $m->forceFill(['last_checkin_at' => now(), 'visits_used' => $m->visits_used + (int) $counted])->save();
            }
            $c = GymCheckin::create(['establishment_id' => $est->id, 'gym_membership_id' => $m?->id, 'party_id' => $m?->party_id, 'branch_id' => $branchId,
                'allowed' => ! $reason, 'reason' => $reason, 'counted' => $counted, 'method' => $method, 'facility' => $facility, 'user_id' => $user?->id, 'created_at' => now()]);
            $c->setRelation('membership', $m?->loadMissing(['plan', 'party']));

            return $c;
        });
    }

    // ───────────────────────── المدربون والحصص (حجز المواعيد) ─────────────────────────

    /**
     * العضوية التي تغطي حجز الخدمة: «members» لأي عضوية نشطة يوم الموعد، و«pt» لعضوية بقيت فيها جلسات مدرب.
     * المشترك هنا موثوق فقط (الموظف اختاره، أو دخل البوابة بجواله)، لا من رقم يكتبه أي زائر.
     */
    public static function coverFor(Establishment $est, BookableService $service, ?Party $member, CarbonImmutable $at): ?GymMembership
    {
        if (! $service->gym_cover || ! $member || $member->establishment_id !== $est->id || ! self::on($est)) {
            return null;
        }
        $day = $at->setTimezone(config('app.display_timezone'))->startOfDay();

        return GymMembership::where('establishment_id', $est->id)->where('party_id', $member->id)->where('status', 'active')
            ->where('starts_on', '<=', $day->toDateString())->where('ends_on', '>=', $day->toDateString())
            ->when($service->gym_cover === 'pt', fn ($q) => $q->where('pt_sessions_left', '>', 0))
            ->with('plan')->orderBy('ends_on')->get()->first(fn (GymMembership $m) => $m->state($day) === 'active' || ($m->state($day) === 'exhausted' && $service->gym_cover === 'pt'));
    }

    /** جنس العضو: من ملفه، وإلا من باقة عضويته النشطة المخصصة لجنس (للخدمات المخصصة لجنس، TAS-3622) */
    public static function memberGender(?Party $member): ?string
    {
        if (! $member) {
            return null;
        }
        if (in_array($member->gender, ['male', 'female'], true)) {
            return $member->gender;
        }
        $g = GymMembership::where('establishment_id', $member->establishment_id)->where('party_id', $member->id)->where('status', 'active')
            ->where('ends_on', '>=', now(config('app.display_timezone'))->toDateString())->with('plan:id,gender')->get()
            ->pluck('plan.gender')->first(fn ($g) => in_array($g, ['male', 'female'], true));

        return $g ?: null;
    }

    /** هل الخدمة لا تناسب جنس هذا العضو (والجنس معروف) */
    public static function genderMismatch(BookableService $service, ?Party $member): bool
    {
        $g = ($service->gender ?? 'any') !== 'any' ? self::memberGender($member) : null;

        return $g !== null && $g !== $service->gender;
    }

    /** جلسة مدرب من رصيد العضوية لموعد (داخل معاملة الحجز) */
    public function usePt(GymMembership $m, Appointment $a, ?User $user): void
    {
        $m = GymMembership::lockForUpdate()->findOrFail($m->id);
        if ($m->pt_sessions_left < 1) {
            throw ValidationException::withMessages(['service' => __('لا جلسات مدرب متبقية في العضوية.')]);
        }
        $m->decrement('pt_sessions_left');
        $this->log($m, 'pt_used', $user, ['ends_before' => $m->ends_on, 'ends_after' => $m->ends_on, 'by' => $user ? 'staff' : 'member',
            'meta' => ['t' => 'موعد :n', 'n' => $a->number]]);
    }

    /** إلغاء موعد غطّته جلسة مدرب: تعود الجلسة إلى العضوية */
    public function returnPt(Appointment $a, ?User $user): void
    {
        if (! $a->gym_membership_id || ($m = GymMembership::find($a->gym_membership_id)) === null) {
            return;
        }
        $m->increment('pt_sessions_left');
        $this->log($m, 'pt_returned', $user, ['ends_before' => $m->ends_on, 'ends_after' => $m->ends_on, 'meta' => ['t' => 'إلغاء الموعد :n', 'n' => $a->number]]);
    }

    // ───────────────────────── مساعدات ─────────────────────────

    private function log(GymMembership $m, string $action, ?User $user, array $d = []): GymMembershipLog
    {
        return GymMembershipLog::create(['gym_membership_id' => $m->id, 'action' => $action, 'user_id' => $user?->id, 'created_at' => now(),
            'by' => $d['by'] ?? ($user ? 'staff' : 'system'), ...array_diff_key($d, ['by' => 1])]);
    }

    /** بطاقة المحفظة تتبع العضوية: النهاية والحالة تتحدثان على الجهاز */
    private function refreshPass(GymMembership $m): void
    {
        WalletPass::refreshFor($m);
    }

    /**
     * بوابة المشتركين (TAS-3617، وTAS-3618): سجل داخلي gym_portal يخدم fit.lfeen.com/{slug} بقالب البوابة، وليس متجرًا: لا يظهر
     * في متاجر التاجر ولا على نطاق المتجر، ومتجر النادي (إن وُجد) يبقى مستقلًا عنه. يصير حساب الدفع الداخلي هو البوابة إن وُجد
     * (ليحمل إعدادات الدفع كما يحدث حين ينشئ التاجر متجره)، وإلا يُنشأ على أول فرع.
     */
    public static function ensurePortal(Establishment $est): ?OnlineStore
    {
        if (! self::on($est)) {
            return null;
        }
        if ($portal = self::portal($est)) {
            return $portal;
        }
        $base = Str::limit(Str::slug((string) ($est->name_en ?: $est->brand_name ?: '')), 34, '');
        $base = strlen($base) >= 3 && ! in_array($base, MenuSlug::RESERVED, true) ? rtrim($base, '-') : 'gym';
        for ($slug = $base, $n = 2; OnlineStore::where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }
        $data = ['slug' => $slug, 'name' => $est->brand_name ?: $est->name, 'is_active' => true, 'payment_only' => false, 'gym_portal' => true,
            'pickup' => true, 'require_login' => false];
        if ($hidden = PaymentAccount::hidden($est)) {
            $hidden->update($data);

            return $hidden;
        }
        $branch = $est->branches()->orderBy('id')->first();
        $location = $branch?->locations()->orderByDesc('is_sellable')->orderBy('id')->value('id');

        return $branch && $location ? OnlineStore::create($data + ['establishment_id' => $est->id, 'branch_id' => $branch->id, 'location_id' => $location]) : null;
    }

    /**
     * واجهة البوابة (TAS-3619) في settings.gym_portal: صورة الغلاف وعبارته، ولكل فئة صورة وعبارة باسمها كما في الباقات
     *
     * @return array{cover:?string,headline:?string,headline_en:?string,subline:?string,subline_en:?string,categories:array<string,array>}
     */
    public static function look(Establishment $est): array
    {
        $l = (array) ($est->settings['gym_portal'] ?? []);
        $t = (array) ($l['theme'] ?? []);
        $order = array_values(array_intersect((array) ($l['sections'] ?? []), array_keys(self::SECTIONS)));

        return ['cover' => $l['cover'] ?? null, 'headline' => $l['headline'] ?? null, 'headline_en' => $l['headline_en'] ?? null,
            'mark' => $l['mark'] ?? null, 'mark_en' => $l['mark_en'] ?? null,
            'subline' => $l['subline'] ?? null, 'subline_en' => $l['subline_en'] ?? null, 'categories' => (array) ($l['categories'] ?? []),
            'theme' => [
                'accent' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($t['accent'] ?? '')) ? strtolower($t['accent']) : null,
                'mode' => in_array($t['mode'] ?? null, array_keys(self::MODES), true) ? $t['mode'] : 'toggle',
                'font' => isset(CustomTheme::FONTS[$t['font'] ?? '']) ? $t['font'] : null,
                'radius' => in_array($t['radius'] ?? null, array_keys(self::RADII), true) ? $t['radius'] : 'round',
                'hero' => in_array($t['hero'] ?? null, ['full', 'card'], true) ? $t['hero'] : 'full',
            ],
            'features' => array_values(array_filter((array) ($l['features'] ?? []), fn ($f) => is_array($f) && filled($f['title'] ?? null))),
            'gallery' => array_values(array_filter((array) ($l['gallery'] ?? []), 'is_string')),
            // كل الأقسام بترتيب التاجر، والجديد منها في آخره، والمخفي يبقى في مكانه
            'sections' => [...$order, ...array_diff(array_keys(self::SECTIONS), $order)],
            'hidden' => array_values(array_intersect((array) ($l['hidden'] ?? []), array_keys(self::SECTIONS))),
        ];
    }

    /** أقسام صفحة الزائر بترتيبها الافتراضي (TAS-3619) */
    public const SECTIONS = [
        'features' => 'لماذا نحن', 'categories' => 'الفئات', 'plans' => 'الباقات', 'trainers' => 'المدربون',
        'gallery' => 'المرافق والصور', 'branches' => 'الفروع', 'cta' => 'دعوة الاشتراك',
    ];

    public const MODES = ['toggle' => 'حسب الجهاز مع زر للتبديل', 'light' => 'فاتح دائمًا', 'dark' => 'داكن دائمًا'];

    /** الزوايا: [البطاقات، الأزرار] */
    public const RADII = ['sharp' => ['حادة', '0.25rem', '0.25rem'], 'soft' => ['ناعمة', '0.875rem', '0.75rem'], 'round' => ['دائرية', '1.5rem', '9999px']];

    /** جمهور الفئة: شارة على بطاقتها مثل «رجال فقط» */
    public const AUDIENCES = ['men' => 'رجال فقط', 'women' => 'نساء فقط', 'students' => 'للطلاب', 'disabled' => 'لذوي الإعاقة', 'kids' => 'للأطفال', 'family' => 'للعائلة'];

    /** أيقونات نقاط التميز (مسارات SVG بخط 24×24) */
    public const FEATURE_ICONS = [
        'dumbbell' => ['أجهزة حديثة', '<path d="M6 7v10M3 9v6M18 7v10M21 9v6M6 12h12"/>'],
        'coach' => ['مدربون معتمدون', '<circle cx="12" cy="7" r="3.5"/><path d="M5 21c0-3.9 3.1-7 7-7s7 3.1 7 7"/>'],
        'clock' => ['ساعات ممتدة', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
        'classes' => ['حصص جماعية', '<circle cx="8" cy="8" r="3"/><circle cx="16" cy="8" r="3"/><path d="M2 20c0-3.3 2.7-6 6-6s6 2.7 6 6M14.5 14.2A6 6 0 0 1 22 20"/>'],
        'pool' => ['مسبح', '<path d="M2 18c2 0 2-1.5 4-1.5S8 18 10 18s2-1.5 4-1.5 2 1.5 4 1.5 2-1.5 4-1.5M8 15V5a2 2 0 0 1 4 0M16 15V5a2 2 0 0 0-4 0M8 9h8"/>'],
        'sauna' => ['ساونا وبخار', '<path d="M8 3c-1.5 2 1.5 3 0 5M12 3c-1.5 2 1.5 3 0 5M16 3c-1.5 2 1.5 3 0 5"/><rect x="3" y="11" width="18" height="10" rx="2"/>'],
        'heart' => ['متابعة صحية', '<path d="M20.8 5.6a5 5 0 0 0-7.1 0L12 7.3l-1.7-1.7a5 5 0 0 0-7.1 7.1L12 21.5l8.8-8.8a5 5 0 0 0 0-7.1z"/>'],
        'shield' => ['خصوصية وأمان', '<path d="M12 3l8 3v6c0 5-3.4 8.3-8 9-4.6-.7-8-4-8-9V6l8-3z"/><path d="m9 12 2 2 4-4"/>'],
        'parking' => ['مواقف واسعة', '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M9 17V7h4a3 3 0 0 1 0 6H9"/>'],
        'phone' => ['دخول من الجوال', '<rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M10 18h4"/>'],
        'star' => ['تجربة مميزة', '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9L12 3z"/>'],
        'bolt' => ['نتائج أسرع', '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>'],
    ];

    /** ألوان الواجهة وخطها وزواياها في البوابة: متغيرات يستعملها قالبها (gp-*) */
    public static function themeCss(array $theme): string
    {
        $a = $theme['accent'];
        [, $card, $btn] = self::RADII[$theme['radius']];
        $out = [':root{--gp-a:'.($a ?? '#0f172a').';--gp-on:'.($a ? CustomTheme::onColor($a) : '#ffffff').';--gp-r:'.$card.';--gp-rb:'.$btn.'}'];
        if (! $a) {
            $out[] = '.dark{--gp-a:#ffffff;--gp-on:#0f172a}';
        }
        if ($theme['font']) {
            $out[] = ":root{--font-sans:'SaudiRiyal', ".CustomTheme::FONTS[$theme['font']][1].'}';
        }

        return implode('', $out);
    }

    /** العبارة مع تلوين الكلمة المميزة (نص آمن) */
    public static function headlineHtml(array $look, string $fallback): string
    {
        $h = self::localized($look, 'headline') ?? $fallback;
        $mark = self::localized($look, 'mark');
        $safe = e($h);
        if ($mark && str_contains($h, $mark)) {
            $safe = str_replace(e($mark), '<span class="gp-text">'.e($mark).'</span>', $safe);
        }

        return $safe;
    }

    public static function saveLook(Establishment $est, array $look): void
    {
        $settings = (array) $est->settings;
        $settings['gym_portal'] = $look;
        $est->update(['settings' => $settings]);
    }

    /** النص بلغة الصفحة من مفتاحين: key وkey_en */
    public static function localized(array $a, string $key): ?string
    {
        $v = app()->getLocale() === 'en' && filled($a[$key.'_en'] ?? null) ? $a[$key.'_en'] : ($a[$key] ?? null);

        return filled($v) ? $v : null;
    }

    /**
     * عرض البوابة (TAS-3619): الباقات مجمّعة بالفئة، ولكل فئة صورتها وعبارتها وأقل سعر فيها، ولكل باقة نسبة توفيرها
     * مقابل أغلى مقابل شهري في فئتها (للباقات الشهرية والسنوية، و5% فأكثر فقط)
     *
     * @return list<array{key:string,name:string,image:?string,tagline:?string,from:float,plans:list<array{plan:GymPlan,save:int}>}>
     */
    public static function showcase(Establishment $est, Collection $plans): array
    {
        $look = self::look($est);
        $out = [];
        foreach ($plans->groupBy(fn (GymPlan $p) => $p->category ?? '') as $key => $group) {
            $meta = (array) ($look['categories'][$key] ?? []);
            $top = $group->map(fn (GymPlan $p) => $p->months() ? (float) $p->price / $p->months() : null)->filter()->max();
            $out[] = [
                'key' => (string) $key,
                'name' => $key === '' ? __('باقات النادي') : $group->first()->displayCategory(),
                'image' => $meta['image'] ?? null,
                'tagline' => self::localized($meta, 'tagline'),
                'audience' => isset(self::AUDIENCES[$meta['audience'] ?? '']) ? $meta['audience'] : null,
                'from' => (float) $group->min(fn (GymPlan $p) => (float) $p->price),
                'plans' => $group->map(function (GymPlan $p) use ($top) {
                    $save = $top && $p->months() ? (int) round((1 - (float) $p->price / $p->months() / $top) * 100) : 0;

                    return ['plan' => $p, 'save' => $save >= 5 ? $save : 0];
                })->values()->all(),
            ];
        }

        return $out;
    }

    /** سجل البوابة النشط للنادي */
    public static function portal(Establishment $est): ?OnlineStore
    {
        return OnlineStore::where('establishment_id', $est->id)->where('gym_portal', true)->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * رابط البوابة: fit.lfeen.com/{slug} (TAS-3617)، والنادي الذي له نطاق خاص يبقى على نطاقه. النادي القديم بلا سجل بوابة
     * يبقى على «عضويتي» في أول متجر نشط له
     */
    public static function portalUrl(Establishment $est): ?string
    {
        $portal = self::portal($est);
        $store = $portal ?? OnlineStore::where('establishment_id', $est->id)->where('is_active', true)->where('payment_only', false)->orderBy('id')->first();
        if ($store && ($fit = Brand::root('fit')) && StoreDomain::rootFor($est, 'store') === Brand::root('store')) {
            return $fit.'/'.$store->slug;
        }

        return $store ? StoreDomain::route('store.membership', [$store->slug], true, $est) : null;
    }

    /** أرقام لوحة النادي: النشطة، والمنتهية خلال 7 أيام، والمجمّدة، ودخول اليوم */
    public function figures(Establishment $est): array
    {
        $today = self::today()->toDateString();
        $base = GymMembership::where('establishment_id', $est->id)->where('status', 'active');
        return [
            'active' => (clone $base)->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->count(),
            'expiring' => (clone $base)->whereBetween('ends_on', [$today, self::today()->addDays(7)->toDateString()])->count(),
            'frozen' => (clone $base)->where('frozen_from', '<=', $today)->where('frozen_until', '>=', $today)->count(),
            'today' => self::visitsToday($est),
        ];
    }

    /** زيارات اليوم المحسوبة: بطاقة الاستقبال ولوحة النادي، ورد الدخول يحدّثها في مكانها (TAS-3622) */
    public static function visitsToday(Establishment $est): int
    {
        $start = now(config('app.display_timezone'))->startOfDay()->timezone(config('app.timezone'));

        return GymCheckin::where('establishment_id', $est->id)->where('allowed', true)->where('counted', true)->where('created_at', '>=', $start)->count();
    }
}
