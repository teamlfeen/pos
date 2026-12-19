<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\Party;
use App\Models\RentalItem;
use App\Models\RentalRequest;
use App\Models\User;
use App\Support\Addons;
use App\Support\Countries;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * منيو التأجير الإلكتروني (TAS-3005): رابط لكل فرع (/rent/{menu_token}) يعرض المعدات بأسعارها، ويختار العميل المدة
 * والكمية، والاستلام من الفرع أو التوصيل، وخدمات التجهيز (تركيب، إعداد موقع…)، وبيانات هويته إن طلبها التاجر.
 * الطلب لا يحجز شيئًا حتى يحمّله الكاشير في نقطة التأجير ويصدر العقد (التوفر يُفحص هناك مرة أخرى).
 */
class RentalMenu
{
    public const DEFAULTS = ['on' => false, 'pickup' => true, 'delivery' => false, 'delivery_fee' => 0, 'lead_hours' => 2, 'ask_identity' => true, 'note' => null];

    /** أكثر عدد للطلبات المعلقة لجوال واحد في الفرع */
    public const MAX_PENDING = 3;

    public static function settings(?Establishment $est): array
    {
        $s = array_merge(self::DEFAULTS, (array) ($est?->settings['rental']['menu'] ?? []));
        $s['on'] = (bool) $s['on'];
        $s['pickup'] = (bool) $s['pickup'];
        $s['delivery'] = (bool) $s['delivery'];
        $s['ask_identity'] = (bool) $s['ask_identity'];
        $s['delivery_fee'] = round(max(0, (float) $s['delivery_fee']), 2);
        $s['lead_hours'] = max(0, min(168, (int) $s['lead_hours']));
        if (! $s['pickup'] && ! $s['delivery']) {
            $s['pickup'] = true;
        }

        return $s;
    }

    public static function enabled(Branch $branch): bool
    {
        return $branch->is_active && Addons::on($branch->establishment, Rentals::ADDON) && self::settings($branch->establishment)['on'];
    }

    public static function url(Branch $branch): string
    {
        if (! $branch->menu_token) {
            $branch->renewMenuToken();
        }

        return \App\Support\StoreDomain::route('rental.menu', $branch->menu_token);
    }

    /** المعدات الظاهرة في المنيو بأسعارها (المعدة بلا سعر لا تظهر) */
    public static function catalog(Establishment $est): array
    {
        // الصور والوصف والمواصفات من بطاقة الصنف، والملحقات المقترحة من المعدات المعروضة فقط (TAS-3019)؛ ملاحظات المعدة داخلية لا تظهر للعميل
        $items = RentalItem::where('establishment_id', $est->id)->where('is_active', true)->with(['units' => fn ($x) => $x->where('status', 'available'), 'card', 'accessories'])
            ->orderBy('category')->orderBy('name')->get()
            ->filter(fn (RentalItem $i) => $i->pricing() && $i->fleet() > 0);
        $shown = $items->pluck('id')->all();

        return $items->map(fn (RentalItem $i) => ['id' => $i->id, 'name' => $i->displayName(), 'cat' => $i->category ?: '',
            'deposit' => (float) $i->deposit, 'fleet' => $i->fleet(),
            'prices' => array_values(array_map(fn ($p) => ['label' => $p['label'], 'price' => $p['price']], $i->pricing()))] + array_merge($d = RentalCatalog::details($i), [
                'accessories' => array_values(array_intersect($d['accessories'], $shown))]))
            ->values()->all();
    }

    /** أقرب بداية مسموحة للطلب */
    public static function earliest(Establishment $est): Carbon
    {
        return now()->addHours(self::settings($est)['lead_hours'])->startOfHour();
    }

    /**
     * سعر الطلب ومتاحه لكل معدة في الفترة. يُرجع السطور والإجمالي التقديري، ورسالة لكل معدة لا تكفي كميتها.
     *
     * @return array{lines: list<array>, rent: float, delivery: float, setup: float, total: float, deposit: float, hours: int}
     */
    public static function quote(Branch $branch, array $data): array
    {
        $est = $branch->establishment;
        $s = self::settings($est);
        [$from, $to] = self::window($est, $data['starts_at'] ?? null, $data['ends_at'] ?? null);
        $want = collect($data['items'] ?? [])->filter(fn ($l) => ! empty($l['item_id']) && (int) ($l['quantity'] ?? 0) > 0)
            ->groupBy(fn ($l) => (int) $l['item_id'])->map(fn ($g) => (int) $g->sum('quantity'));
        if ($want->isEmpty()) {
            throw ValidationException::withMessages(['items' => __('اختر معدة واحدة على الأقل.')]);
        }
        $items = RentalItem::where('establishment_id', $est->id)->where('is_active', true)->whereIn('id', $want->keys())->get()->keyBy('id');
        $lines = [];
        foreach ($want as $id => $qty) {
            $item = $items[$id] ?? throw ValidationException::withMessages(['items' => __('إحدى المعدات لم تعد متاحة. حدّث الصفحة.')]);
            $q = Rentals::quote($item, $from, $to);
            $free = Rentals::available($item, $from, $to)['count'];
            $lines[] = ['item_id' => $item->id, 'name' => $item->displayName(), 'quantity' => min(999, $qty), 'unit_rent' => $q['amount'], 'amount' => round($q['amount'] * $qty, 2),
                'breakdown' => Rentals::describe($q['parts'], $item), 'deposit' => round((float) $item->deposit * $qty, 2), 'free' => $free,
                'short' => $free < $qty ? __('المتاح من «:name» في هذه الفترة :n فقط.', ['name' => $item->displayName(), 'n' => $free]) : null];
        }
        $delivery = ($data['fulfilment'] ?? 'pickup') === 'delivery' && $s['delivery'] ? $s['delivery_fee'] : 0.0;
        $setup = round(array_sum(array_column(Rentals::pickServices($est, $data['services'] ?? []), 'price')), 2);
        $rent = round(array_sum(array_column($lines, 'amount')), 2);

        return ['lines' => $lines, 'rent' => $rent, 'delivery' => $delivery, 'setup' => $setup, 'total' => round($rent + $delivery + $setup, 2),
            'deposit' => round(array_sum(array_column($lines, 'deposit')), 2), 'hours' => Rentals::hours($from, $to)];
    }

    /** طلب العميل من المنيو: يُحفظ بانتظار نقطة التأجير */
    public function place(Branch $branch, array $data): RentalRequest
    {
        $est = $branch->establishment;
        $s = self::settings($est);
        $phone = OnlineOrderService::phone((string) $data['phone']) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        $ful = ($data['fulfilment'] ?? 'pickup') === 'delivery' ? 'delivery' : 'pickup';
        if (! $s[$ful]) {
            throw ValidationException::withMessages(['fulfilment' => $ful === 'delivery' ? __('التوصيل غير متاح. اختر الاستلام من الفرع.') : __('الاستلام من الفرع غير متاح. اختر التوصيل.')]);
        }
        $q = self::quote($branch, ['fulfilment' => $ful] + $data);
        if ($short = collect($q['lines'])->pluck('short')->filter()->first()) {
            throw ValidationException::withMessages(['items' => $short]);
        }
        if ($ful === 'delivery' && ! filled(trim((string) ($data['address'] ?? '')))) {
            throw ValidationException::withMessages(['address' => __('اكتب موقع التوصيل.')]);
        }
        $identity = $s['ask_identity'] ? self::identity($est, (array) ($data['identity'] ?? [])) : null;
        if (RentalRequest::where(['branch_id' => $branch->id, 'phone' => $phone, 'status' => 'pending'])->count() >= self::MAX_PENDING) {
            throw ValidationException::withMessages(['phone' => __('لديك طلبات بانتظار التأكيد. انتظر قليلًا أو اتصل بنا.')]);
        }
        [$from, $to] = self::window($est, $data['starts_at'], $data['ends_at']);

        return RentalRequest::create([
            'establishment_id' => $est->id, 'branch_id' => $branch->id, 'name' => mb_substr(trim($data['name']), 0, 120), 'phone' => $phone,
            'starts_at' => $from, 'ends_at' => $to,
            'items' => array_map(fn ($l) => array_intersect_key($l, array_flip(['item_id', 'name', 'quantity', 'unit_rent', 'amount', 'breakdown'])), $q['lines']),
            'fulfilment' => $ful, 'address' => $ful === 'delivery' ? mb_substr(trim($data['address']), 0, 500) : null,
            'lat' => $ful === 'delivery' ? ($data['lat'] ?? null) : null, 'lng' => $ful === 'delivery' ? ($data['lng'] ?? null) : null,
            'delivery_fee' => $q['delivery'], 'services' => Rentals::pickServices($est, $data['services'] ?? []) ?: null,
            'identity' => $identity ?: null, 'estimate' => $q['total'], 'notes' => filled($data['notes'] ?? null) ? mb_substr(trim($data['notes']), 0, 500) : null,
        ]);
    }

    /** بيانات الهوية من المنيو: الحقول الظاهرة فقط، والمطلوب منها إجباري (الصيغة تُراجع عند إصدار العقد) */
    private static function identity(Establishment $est, array $input): array
    {
        $out = [];
        $errors = [];
        foreach (RentalIdentity::visible($est) as $f) {
            $v = is_scalar($input[$f['key']] ?? null) ? mb_substr(trim((string) $input[$f['key']]), 0, 150) : '';
            if ($v === '') {
                if ($f['required']) {
                    $errors['identity.'.$f['key']] = __('أدخل :field.', ['field' => $f['label']]);
                }

                continue;
            }
            if ($f['type'] === 'date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $errors['identity.'.$f['key']] = __('قيمة «:field» غير صحيحة.', ['field' => $f['label']]);
            }
            $out[$f['key']] = $v;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * الكاشير يفتح الطلب في نقطة التأجير: العميل من جواله (أو يُنشأ)، وبيانات هويته تُحفظ في ملفه، والطلب «قيد التنفيذ».
     * يُرجع ما تحتاجه السلة: العميل والفترة والمعدات والاستلام والخدمات.
     */
    public function open(RentalRequest $r, User $user): array
    {
        if (! in_array($r->status, ['pending', 'accepted'], true)) {
            throw ValidationException::withMessages(['status' => __('عولج هذا الطلب من قبل.')]);
        }
        $est = $user->establishment;
        $party = DB::transaction(function () use ($r, $user, $est) {
            $party = Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $r->phone)->first()
                ?? Party::create(['establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true, 'name' => $r->name, 'phone' => $r->phone, 'notes' => __('من منيو التأجير')]);
            if ($r->identity) {
                try {
                    RentalIdentity::apply($est, $party, $r->identity, false);
                } catch (ValidationException) {
                    // قيمة بصيغة غير صحيحة: تبقى في الطلب ويصححها الكاشير في نافذة الدفع
                }
            }
            $r->update(['status' => 'accepted', 'party_id' => $party->id, 'handled_by' => $user->id, 'handled_at' => now()]);

            return $party;
        });
        $tz = Rentals::tz();

        return [
            'id' => $r->id, 'number' => $r->public_id,
            'party' => ['id' => $party->id, 'name' => $party->name, 'phone' => $party->phone],
            'from' => $r->starts_at->timezone($tz)->format('Y-m-d\TH:i'), 'to' => $r->ends_at->timezone($tz)->format('Y-m-d\TH:i'),
            'lines' => array_map(fn ($l) => ['item_id' => (int) $l['item_id'], 'quantity' => (int) $l['quantity']], $r->items),
            'delivery' => $r->fulfilment === 'delivery', 'address' => $r->address, 'fee' => (float) $r->delivery_fee,
            'services' => array_column((array) $r->services, 'key'), 'identity' => (array) $r->identity, 'notes' => $r->notes,
        ];
    }

    public function reject(RentalRequest $r, User $user, ?string $reason): void
    {
        if (! in_array($r->status, ['pending', 'accepted'], true)) {
            throw ValidationException::withMessages(['status' => __('عولج هذا الطلب من قبل.')]);
        }
        $r->update(['status' => 'rejected', 'reject_reason' => $reason ? mb_substr(trim($reason), 0, 300) : null, 'handled_by' => $user->id, 'handled_at' => now()]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private static function window(Establishment $est, ?string $start, ?string $end): array
    {
        $from = Rentals::at($start) ?? throw ValidationException::withMessages(['starts_at' => __('حدد بداية الإيجار.')]);
        $to = Rentals::at($end) ?? throw ValidationException::withMessages(['ends_at' => __('حدد موعد الإرجاع.')]);
        if ($from->lt(self::earliest($est)->subMinutes(5))) {
            throw ValidationException::withMessages(['starts_at' => __('أقرب موعد للاستلام :at.', ['at' => self::earliest($est)->timezone(Rentals::tz())->format('Y-m-d H:i')])]);
        }
        if ($to->lte($from)) {
            throw ValidationException::withMessages(['ends_at' => __('موعد الإرجاع بعد بداية الإيجار.')]);
        }
        if ($from->diffInDays($to) > Rentals::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_at' => __('أطول مدة للعقد :n يومًا.', ['n' => Rentals::MAX_DAYS])]);
        }

        return [$from, $to];
    }
}
