<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\RentalContract;
use App\Models\RentalContractLine;
use App\Models\RentalItem;
use App\Models\RentalUnit;
use App\Models\User;
use App\Support\DocumentNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إيجار المعدات (TAS-2755): التسعير بأرخص تركيبة من أسعار الساعة واليوم والأسبوع والشهر، وتقويم توفر يمنع
 * تداخل الحجز للقطعة نفسها أو تجاوز الكمية، ودورة العقد: حجز بعربون ← تسليم بتحصيل التأمين ← تمديد ←
 * إرجاع بفحص الحالة ورسوم التأخير والتلف والنقص، ثم فاتورة إيراد الإيجار يُخصم منها العربون والتأمين ويُرد الباقي.
 */
class Rentals
{
    public const ADDON = 'rental';

    /** أطول مدة لعقد واحد (يوم) */
    public const MAX_DAYS = 366;

    /** contract_payment (طلب حسن #68): required = لا يصدر العقد إلا بدفع (الإيجار أو عربون)، optional = يصدر بدفع أو بدونه */
    public const DEFAULTS = ['grace_hours' => 1, 'late_multiplier' => 1.0, 'terms' => null, 'contract_payment' => 'optional'];

    public const CONTRACT_PAYMENT = ['required' => 'لا يصدر العقد إلا بدفع', 'optional' => 'يصدر العقد بدفع أو بدون دفع'];

    /** شروط العقد الافتراضية (تُعدَّل من الإعدادات) */
    public const DEFAULT_TERMS = [
        'يستلم المستأجر المعدات بحالة سليمة كما هو مدوّن في هذا العقد، ويلتزم بإعادتها بالحالة نفسها في الموعد المحدد.',
        'يُحتسب التأخير عن موعد الإرجاع بسعر الإيجار نفسه عن كل مدة تأخير، ويُخصم من التأمين.',
        'يتحمل المستأجر تكلفة إصلاح أي تلف، وقيمة استبدال أي قطعة مفقودة، وتُخصم من التأمين وما زاد يُحصَّل منه.',
        'يُرد التأمين أو ما تبقى منه عند إرجاع المعدات وفحصها وإصدار الفاتورة.',
        'لا يحق للمستأجر تأجير المعدات للغير أو نقلها إلى موقع غير المذكور دون موافقة المؤجر.',
    ];

    /** أصناف رسوم الفاتورة (خدمات مخفية من البيع) */
    public const FEES = ['late' => 'رسوم تأخير إرجاع المعدات', 'damage' => 'رسوم تلف ونقص المعدات', 'delivery' => 'توصيل المعدات واستلامها', 'setup' => 'تجهيز المعدات وتركيبها'];

    public function __construct(private readonly SaleService $sales, private readonly PaymentRecorder $payments, private readonly PrepaymentService $prepayments) {}

    /** raw = إعداد التاجر المحفوظ، وإلا يُطبَّق ما ثبّتته المنصة (TAS-3020) */
    public static function settings(?Establishment $est, bool $raw = false): array
    {
        $s = array_merge(self::DEFAULTS, (array) ($est?->settings['rental'] ?? []));
        $s['terms'] = is_array($s['terms']) && $s['terms'] ? $s['terms'] : self::DEFAULT_TERMS;
        $raw || $s['contract_payment'] = \App\Platform\PosControls::value($est, 'contract_payment', $s['contract_payment']);

        return $s;
    }

    /**
     * خدمات التجهيز التي يعرّفها التاجر (TAS-3005): تركيب، إعداد موقع، تشغيل… بسعر ثابت للعقد، وتظهر في نقطة التأجير والمنيو.
     *
     * @return list<array{key: string, name: string, name_en: ?string, price: float}>
     */
    public static function services(?Establishment $est): array
    {
        return array_values(array_filter(array_map(fn ($x) => is_array($x) && ! empty($x['key']) && ! empty($x['name'])
            ? ['key' => (string) $x['key'], 'name' => (string) $x['name'], 'name_en' => $x['name_en'] ?? null, 'price' => round(max(0, (float) ($x['price'] ?? 0)), 2)] : null,
            (array) ($est?->settings['rental']['services'] ?? []))));
    }

    /** الخدمات المختارة بمفاتيحها، بأسعار الإعداد (لا يُقبل سعر من الطلب) */
    public static function pickServices(?Establishment $est, mixed $keys): array
    {
        $keys = array_map('strval', array_filter((array) $keys, 'is_scalar'));

        return array_values(array_filter(self::services($est), fn ($x) => in_array($x['key'], $keys, true)));
    }

    public static function serviceName(array $x): string
    {
        return app()->getLocale() === 'en' && ! empty($x['name_en']) ? $x['name_en'] : $x['name'];
    }

    public static function tz(): string
    {
        return config('app.display_timezone');
    }

    /** وقت من حقل datetime-local (بتوقيت العرض) إلى توقيت التخزين */
    public static function at(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value, self::tz())->timezone(config('app.timezone')) : null;
    }

    // ───────────────────────── التسعير ─────────────────────────

    /** ساعات المدة (تُقرَّب الساعة الناقصة إلى ساعة كاملة) */
    public static function hours(CarbonInterface $from, CarbonInterface $to): int
    {
        return max(1, (int) ceil($from->diffInMinutes($to, true) / 60));
    }

    /**
     * إيجار القطعة الواحدة عن المدة. auto = أرخص تركيبة تغطي المدة (مثل أسبوع + 3 أيام)، وإلا عدد وحدات
     * السعر المختار مقرّبًا لأعلى.
     *
     * @return array{amount: float, period: string, breakdown: string, parts: array<string,int>}
     */
    public static function quote(RentalItem $item, CarbonInterface $from, CarbonInterface $to, string $period = 'auto'): array
    {
        $pricing = $item->pricing();
        if (! $pricing) {
            throw ValidationException::withMessages(['lines' => __('«:name» بلا سعر إيجار.', ['name' => $item->name])]);
        }
        $hours = self::hours($from, $to);
        if ($period !== 'auto' && ! isset($pricing[$period]) && ! isset(RentalItem::PERIODS[$period])) {
            $period = 'auto'; // وحدة حذفها التاجر بعد العقد: التمديد والتأخير بأوفر سعر
        }
        if ($period !== 'auto') {
            if (! isset($pricing[$period])) {
                throw ValidationException::withMessages(['lines' => __('«:name» ليس له سعر بـ«:period».', ['name' => $item->name, 'period' => __(RentalItem::PERIODS[$period] ?? $period)])]);
            }
            $n = (int) ceil($hours / $pricing[$period]['hours']);

            return ['amount' => round($n * $pricing[$period]['price'], 2), 'period' => $period, 'parts' => [$period => $n], 'breakdown' => self::describe([$period => $n], $item)];
        }
        // أقل تكلفة تغطي h ساعة على الأقل: cost[h] = min(سعر الوحدة + cost[h − ساعاتها])، بكل الوحدات ومنها وحدات التاجر
        $cost = [0 => 0.0];
        $pick = [];
        for ($h = 1; $h <= $hours; $h++) {
            $cost[$h] = INF;
            foreach ($pricing as $p => $r) {
                $c = $r['price'] + $cost[max(0, $h - $r['hours'])];
                if ($c < $cost[$h] - 0.0001) {
                    [$cost[$h], $pick[$h]] = [$c, $p];
                }
            }
        }
        $parts = [];
        for ($h = $hours; $h > 0; $h = max(0, $h - $pricing[$pick[$h]]['hours'])) {
            $parts[$pick[$h]] = ($parts[$pick[$h]] ?? 0) + 1;
        }
        // الأطول أولًا: شهر ثم أسبوع ثم يوم ثم ساعة، ووحدات التاجر بترتيب ساعاتها
        uksort($parts, fn ($a, $b) => $pricing[$b]['hours'] <=> $pricing[$a]['hours']);

        return ['amount' => round($cost[$hours], 2), 'period' => 'auto', 'parts' => $parts, 'breakdown' => self::describe($parts, $item)];
    }

    /** وصف التركيبة بلغة العرض: «أسبوع و3 أيام» أو «1 week + 3 days»، ووحدة التاجر «2 × نصف يوم» */
    public static function describe(array $parts, ?RentalItem $item = null): string
    {
        $ar = app()->getLocale() !== 'en';
        $custom = $item ? $item->pricing() : [];
        $words = collect($parts)->filter()->map(function ($n, $p) use ($ar, $custom) {
            if (! isset(RentalItem::HOURS[$p])) {
                $label = $custom[$p]['label'] ?? $p;

                return $n > 1 ? $n.' × '.$label : $label;
            }

            return $ar ? self::arabicCount((int) $n, $p) : $n.' '.$p.($n > 1 ? 's' : '');
        })->values();

        return $words->implode($ar ? ' و' : ' + ');
    }

    /** العدد مع المعدود: ساعة، ساعتان، 3 ساعات، 11 ساعة */
    public static function arabicCount(int $n, string $period): string
    {
        [$one, $two, $few, $many] = ['hour' => ['ساعة', 'ساعتان', 'ساعات', 'ساعة'], 'day' => ['يوم', 'يومان', 'أيام', 'يومًا'],
            'week' => ['أسبوع', 'أسبوعان', 'أسابيع', 'أسبوعًا'], 'month' => ['شهر', 'شهران', 'أشهر', 'شهرًا']][$period];

        return match (true) { $n === 1 => $one, $n === 2 => $two, $n <= 10 => $n.' '.$few, default => $n.' '.$many };
    }

    /** التركيبة المحفوظة في السطر: week:1|day:3 */
    public static function encode(array $parts): string
    {
        return collect($parts)->filter()->map(fn ($n, $p) => $p.':'.$n)->implode('|');
    }

    public static function parts(string $code): array
    {
        $out = [];
        foreach (array_filter(explode('|', $code)) as $chunk) {
            [$p, $n] = array_pad(explode(':', $chunk), 2, 0);
            if (isset(RentalItem::HOURS[$p]) || preg_match('/^x\d{1,3}$/', $p)) {
                $out[$p] = (int) $n;
            }
        }

        return $out;
    }

    // ───────────────────────── التوفر ─────────────────────────

    /** سطور العقود القائمة التي تتداخل مع الفترة (المؤجَّر المتأخر يشغل القطعة حتى يُرجَع) */
    public static function overlapping(RentalItem $item, CarbonInterface $from, CarbonInterface $to, ?int $exceptContract = null): Collection
    {
        $stillOut = now()->gt($from);

        return RentalContractLine::query()->where('rental_item_id', $item->id)->whereNull('returned_at') // المُرجَع جزئيًا من عقد قائم صار حرًّا (TAS-3029)
            ->whereHas('contract', fn ($c) => $c->whereIn('status', RentalContract::HOLDING)
                ->when($exceptContract, fn ($q) => $q->whereKeyNot($exceptContract))
                ->where('starts_at', '<', $to)
                ->where(fn ($q) => $q->where('ends_at', '>', $from)->when($stillOut, fn ($a) => $a->orWhere('status', 'active'))))
            ->with('contract:id,public_id,number,status,starts_at,ends_at')->get();
    }

    /** أعلى عدد قطع مشغولة في لحظة واحدة داخل الفترة (لأصناف الكمية) */
    public static function peak(Collection $lines, CarbonInterface $from, CarbonInterface $to): int
    {
        $events = [];
        foreach ($lines as $l) {
            $c = $l->contract;
            $end = $c->status === 'active' && $c->ends_at->lt(now()) ? now()->max($to) : $c->ends_at;
            $events[] = [max($c->starts_at->getTimestamp(), $from->getTimestamp()), (int) $l->quantity];
            $events[] = [min($end->getTimestamp(), $to->getTimestamp()), -(int) $l->quantity];
        }
        usort($events, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]); // الخروج قبل الدخول في اللحظة نفسها
        $run = $max = 0;
        foreach ($events as [, $d]) {
            $max = max($max, $run += $d);
        }

        return $max;
    }

    /** المتاح من الصنف في الفترة: عدد القطع، وللأرقام التسلسلية القطع الحرة نفسها */
    public static function available(RentalItem $item, CarbonInterface $from, CarbonInterface $to, ?int $exceptContract = null): array
    {
        $busy = self::overlapping($item, $from, $to, $exceptContract);
        if ($item->isSerial()) {
            $taken = $busy->pluck('rental_unit_id')->filter()->all();
            $free = $item->units()->where('status', 'available')->whereNotIn('id', $taken)->get();

            return ['count' => $free->count(), 'units' => $free, 'busy' => $busy];
        }

        return ['count' => max(0, (int) $item->quantity - self::peak($busy, $from, $to)), 'units' => collect(), 'busy' => $busy];
    }

    // ───────────────────────── العقد ─────────────────────────

    /**
     * عقد جديد (محجوز). lines: [{item_id, unit_id?, quantity, period}]، والقطعة الفارغة للصنف التسلسلي تُختار تلقائيًا.
     * down_payment: {amount, cash_register_id, method, …} عربون يُستلم الآن ويُخصم من فاتورة الإرجاع.
     */
    public function create(array $data, User $user): RentalContract
    {
        $est = $user->establishment;
        $branch = $est->branches()->whereIn('id', $user->branchIds())->find($data['branch_id'] ?? 0)
            ?? throw ValidationException::withMessages(['branch_id' => __('اختر الفرع.')]);
        $party = Party::where('establishment_id', $est->id)->where('is_customer', true)->find($data['party_id'] ?? 0)
            ?? throw ValidationException::withMessages(['party_id' => __('اختر العميل.')]);
        [$from, $to] = $this->window($data['starts_at'] ?? null, $data['ends_at'] ?? null);

        return DB::transaction(function () use ($data, $user, $est, $branch, $party, $from, $to) {
            $lines = $this->buildLines($est, $data['lines'] ?? [], $from, $to, null);
            $security = isset($data['security_amount']) && $data['security_amount'] !== '' && $data['security_amount'] !== null
                ? round(max(0, (float) $data['security_amount']), 2) : round(array_sum(array_column($lines, 'deposit')), 2);
            $delivery = ($data['fulfilment'] ?? 'pickup') === 'delivery' || collect($lines)->contains('fulfilment', 'delivery');
            // العنوان من عناوين العميل المحفوظة كما في نقطة البيع (طلب حسن #116)، والنص الحر للعقود القديمة والنموذج
            $address = $delivery && ! empty($data['address_id'])
                ? (PartyAddress::where('party_id', $party->id)->where('public_id', (string) $data['address_id'])->first()
                    ?? throw ValidationException::withMessages(['address_id' => __('اختر عنوان التوصيل أو أضف عنوانًا جديدًا.')]))
                : null;
            if ($address) {
                $data['delivery_address'] = trim($address->label.' — '.$address->line(), ' —');
            }
            if ($delivery && ! trim((string) ($data['delivery_address'] ?? ''))) {
                throw ValidationException::withMessages(['delivery_address' => __('اختر عنوان التوصيل أو أضف عنوانًا جديدًا.')]);
            }
            $rent = round(array_sum(array_column($lines, 'amount')), 2);
            $lineDisc = round(array_sum(array_column($lines, 'discount')), 2);
            $services = self::pickServices($est, $data['services'] ?? []);
            $identity = RentalIdentity::apply($est, $party, isset($data['identity']) && is_array($data['identity']) ? $data['identity'] : null);
            $contract = RentalContract::create([
                'establishment_id' => $est->id, 'branch_id' => $branch->id, 'party_id' => $party->id,
                'number' => DocumentNumber::next($est->id, $branch->id, 'rental_contract', $branch->code),
                'status' => 'reserved', 'starts_at' => $from, 'ends_at' => $to,
                'fulfilment' => $delivery ? 'delivery' : 'pickup', 'delivery_address' => $delivery ? mb_substr(trim($data['delivery_address']), 0, 500) : null,
                'party_address_id' => $address?->id,
                'delivery_fee' => $delivery ? round(max(0, (float) ($data['delivery_fee'] ?? 0)), 2) : 0,
                'services' => $services ?: null, 'setup_fee' => round(array_sum(array_column($services, 'price')), 2),
                // خصم العقد كله = خصومات السطور + خصم العقد (نسبة أو مبلغ) على ما بقي بعدها (#100)
                'rent_total' => $rent, 'discount' => round($lineDisc + self::discountAmount($data['discount'] ?? 0, $data['discount_type'] ?? 'amount', $rent - $lineDisc), 2),
                'security_amount' => $security, 'notes' => $data['notes'] ?? null, 'identity' => $identity ?: null, 'user_id' => $user->id,
            ]);
            // طلب من منيو التأجير صار عقدًا
            if (! empty($data['request_id'])) {
                \App\Models\RentalRequest::where(['establishment_id' => $est->id, 'id' => (int) $data['request_id']])->whereIn('status', ['pending', 'accepted'])
                    ->update(['status' => 'done', 'rental_contract_id' => $contract->id, 'party_id' => $party->id, 'handled_by' => $user->id, 'handled_at' => now()]);
            }
            foreach ($lines as $l) {
                $contract->lines()->create($l);
            }
            $downs = $data['down_payments'] ?? (isset($data['down_payment']) ? [$data['down_payment']] : []);
            $downs = array_values(array_filter($downs, fn ($p) => is_array($p) && round((float) ($p['amount'] ?? 0), 2) > 0));
            if ($downs) {
                $this->receiveDown($contract, $this->register($user, $branch->id, $data['down_register'] ?? $downs[0]['cash_register_id'] ?? null), $downs, $user);
            }

            return $contract;
        });
    }

    /**
     * المدفوع عند إصدار العقد بطريقة أو أكثر (طلب حسن #117): يُحسب أولًا من الإيجار (عربون يُخصم من فاتورته)، والزائد على الإيجار
     * تأمين محتجز يُرد عند الإرجاع. فلا يُطبع تأمين لم يُدفع، ولا يُحصَّل التأمين مرتين عند التسليم.
     */
    private function receiveDown(RentalContract $contract, CashRegister $register, array $downs, User $user): void
    {
        $room = $this->rentDue($contract)['total'];
        $dep = $sec = 0.0;
        $first = null;
        foreach ($downs as $p) {
            $amount = round((float) $p['amount'], 2);
            $toRent = round(min($amount, max(0, $room - $dep)), 2);
            $toSec = round($amount - $toRent, 2);
            $fields = ['method' => $p['method'] ?? 'cash'] + collect($p)->only(['payment_terminal_id', 'financial_account_id', 'reference'])->all();
            if ($toRent > 0.004) {
                $deposit = $this->prepayments->receiveDeposit($register, ['party_id' => $contract->party_id, 'purpose' => 'عربون عقد إيجار '.$contract->number, 'amount' => $toRent] + $fields, $user);
                $first ??= $deposit;
                $dep = round($dep + $toRent, 2);
            }
            if ($toSec > 0.004) {
                $this->payments->record($register, 'in', ['amount' => $toSec] + $fields, 'rental_security', $user, $contract, $contract->party_id, 'تأمين عقد إيجار '.$contract->number);
                $sec = round($sec + $toSec, 2);
            }
        }
        $contract->update(['customer_deposit_id' => $first?->id, 'down_payment' => $dep, 'security_paid' => round((float) $contract->security_paid + $sec, 2)]);
    }

    /** التأمين المحصَّل مع التسليم بطريقة أو أكثر (نافذة الدفع في نقطة التأجير) */
    public function collectSecurity(RentalContract $contract, CashRegister $register, array $payments, User $user): void
    {
        $sum = 0.0;
        foreach ($payments as $p) {
            $amount = round((float) ($p['amount'] ?? 0), 2);
            if ($amount > 0.004) {
                $this->payments->record($register, 'in', ['amount' => $amount, 'method' => $p['method'] ?? 'cash'] + collect($p)->only(['payment_terminal_id', 'financial_account_id', 'reference'])->all(),
                    'rental_security', $user, $contract, $contract->party_id, 'تأمين عقد إيجار '.$contract->number);
                $sum += $amount;
            }
        }
        $contract->update(['security_paid' => round((float) $contract->security_paid + $sum, 2)]);
    }

    /** الخصم بالمبلغ أو النسبة من أساس، بحده (#100) */
    public static function discountAmount(mixed $value, ?string $type, float $base): float
    {
        $v = max(0, (float) $value);
        $base = max(0, $base);

        return round($type === 'pct' ? $base * min(100, $v) / 100 : min($base, $v), 2);
    }

    /** توزيع خصم العقد على السطور: خصم كل سطر له، والباقي على السطور بالترتيب بحد ما بقي من كل سطر */
    public static function spread(array $amounts, array $own, float $total): array
    {
        $extra = round($total - array_sum($own), 2);
        $out = [];
        foreach (array_values($amounts) as $i => $a) {
            $d = round(min((float) $a, (float) ($own[$i] ?? 0)), 2);
            $take = round(min(max(0, $extra), (float) $a - $d), 2);
            $extra = round($extra - $take, 2);
            $out[$i] = round($d + $take, 2);
        }

        return $out;
    }

    /**
     * تسليم المعدات للعميل (أو خروجها للتوصيل) مع تحصيل التأمين المتبقي. lines = أرقام السطور المسلَّمة الآن (TAS-3004)،
     * وبدونها كل ما لم يُسلَّم بعد؛ ويبقى العقد المؤجَّر مفتوحًا لتسليم الباقي لاحقًا أو من موقع آخر.
     */
    public function pickup(RentalContract $contract, array $data, User $user): RentalContract
    {
        $contract->load('lines.item', 'lines.unit');
        $pending = $contract->lines->whereNull('handed_at');
        if (! in_array($contract->status, ['reserved', 'active'], true) || $pending->isEmpty()) {
            throw ValidationException::withMessages(['status' => __('لا توجد معدات بانتظار التسليم في هذا العقد.')]);
        }
        $hand = isset($data['lines']) && is_array($data['lines']) ? $pending->whereIn('id', array_map('intval', $data['lines'])) : $pending;
        if ($hand->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('اختر المعدات المسلَّمة.')]);
        }
        foreach ($hand as $l) {
            if ($l->unit && $l->unit->status !== 'available') {
                throw ValidationException::withMessages(['lines' => __('القطعة :serial :status — بدّلها قبل التسليم.', ['serial' => $l->unit->serial, 'status' => __(RentalUnit::STATUSES[$l->unit->status])])]);
            }
        }
        $due = round((float) $contract->security_amount - (float) $contract->security_paid, 2);
        $amount = round((float) ($data['amount'] ?? $due), 2);
        if ($due > 0.004 && $amount < $due - 0.004) {
            throw ValidationException::withMessages(['amount' => __('حصّل التأمين كاملًا (:amount) قبل التسليم.', ['amount' => number_format($due, 2)])]);
        }

        // الفاتورة تصدر عند توقيع الاستلام (طلب حسن #68): أول تسليم لعقد بلا فاتورة إيجار يصدرها، ويُخصم منها العربون، والباقي بطريقة التسليم
        $bill = ! $contract->rent_invoice_id && ! $contract->invoice_id;

        return DB::transaction(function () use ($contract, $data, $user, $amount, $due, $hand, $bill) {
            // استلامان متزامنان أو إلغاء في اللحظة نفسها: يُعاد الفحص على العقد المقفول فلا يُحصَّل التأمين ولا تصدر الفاتورة مرتين
            $this->lockContract($contract, ['reserved', 'active'], __('لا توجد معدات بانتظار التسليم في هذا العقد.'));
            if (RentalContractLine::whereIn('id', $hand->pluck('id'))->whereNotNull('handed_at')->exists()
                || round((float) $contract->security_amount - (float) $contract->security_paid, 2) !== $due
                || $bill !== (! $contract->rent_invoice_id && ! $contract->invoice_id)) {
                throw ValidationException::withMessages(['status' => __('لا توجد معدات بانتظار التسليم في هذا العقد.')]);
            }
            if ($due > 0.004) {
                $register = $this->register($user, $contract->branch_id, $data['cash_register_id'] ?? null);
                $this->payments->record($register, 'in', ['method' => $data['method'] ?? 'cash', 'amount' => $amount] + collect($data)->only(['payment_terminal_id', 'financial_account_id', 'reference'])->all(),
                    'rental_security', $user, $contract, $contract->party_id, 'تأمين عقد إيجار '.$contract->number);
                $contract->security_paid = round((float) $contract->security_paid + $amount, 2);
            }
            RentalContractLine::whereIn('id', $hand->pluck('id'))->update(['handed_at' => now()]);
            $contract->fill(['status' => 'active', 'picked_up_at' => $contract->picked_up_at ?? now()])->save();
            if ($bill) {
                $register ??= $this->register($user, $contract->branch_id, $data['cash_register_id'] ?? null);
                $rent = $this->rentDue($contract);
                $payments = $rent['deposit'] > 0.004 ? [['method' => 'deposit', 'amount' => $rent['deposit']]] : [];
                if ($rent['left'] > 0.004) {
                    $payments[] = ['method' => $data['method'] ?? 'cash', 'amount' => $rent['left']] + collect($data)->only(['payment_terminal_id', 'financial_account_id', 'reference'])->all();
                }
                $this->invoiceRent($contract, $register, $payments, $user);
            }

            return $contract->load('lines');
        });
    }

    /**
     * فاتورة الإيجار قبل إصدارها: إجماليها بالضريبة، وما يُخصم من العربون (بحد رصيد العميل المفتوح)، والمتبقي على العميل.
     *
     * @return array{total: float, deposit: float, left: float}
     */
    public function rentDue(RentalContract $contract): array
    {
        $contract->loadMissing('lines.item', 'establishment', 'party');
        $items = $this->rentItems($contract);
        $total = $items ? round(array_sum(array_column($this->sales->priceLines($contract->establishment, $items, (int) $contract->branch_id), 'line_total')), 2) : 0.0;
        $dep = (float) $contract->down_payment > 0 ? round(min((float) $contract->down_payment, $this->prepayments->available($contract->party), $total), 2) : 0.0;

        return ['total' => $total, 'deposit' => $dep, 'left' => round($total - $dep, 2)];
    }

    /** سطور فاتورة الإيجار: إيجار كل سطر بصنفه، والتوصيل والتجهيز، والخصم على سطور الإيجار بالترتيب */
    private function rentItems(RentalContract $contract): array
    {
        $items = [];
        $lines = $contract->lines->values();
        $takes = self::spread($lines->map(fn ($l) => (float) $l->amount)->all(), $lines->map(fn ($l) => (float) $l->discount)->all(), (float) $contract->discount);
        foreach ($lines as $i => $l) {
            $items[] = ['product_id' => $this->productFor($l->item)->id, 'quantity' => (int) $l->quantity, 'price' => (float) $l->unit_rent, 'discount' => $takes[$i]];
        }
        if ((float) $contract->delivery_fee > 0.004) {
            $items[] = ['product_id' => $this->feeProduct($contract->establishment, 'delivery')->id, 'quantity' => 1, 'price' => (float) $contract->delivery_fee, 'discount' => 0];
        }
        if ((float) $contract->setup_fee > 0.004) {
            $items[] = ['product_id' => $this->feeProduct($contract->establishment, 'setup')->id, 'quantity' => 1, 'price' => (float) $contract->setup_fee, 'discount' => 0];
        }

        return $items;
    }

    /**
     * فاتورة الإيجار مع العقد (TAS-3004): إيجار كل سطر بصنفه، والتوصيل، والخصم على سطور الإيجار بالترتيب، وتُدفع بطرق نقطة البيع.
     * يُحفظ ما فُوتر من كل سطر، فلا تضم فاتورة الإرجاع إلا ما زاد بالتمديد والتأخير والتلف.
     */
    public function invoiceRent(RentalContract $contract, CashRegister $register, array $payments, User $user, ?string $notes = null): Invoice
    {
        if ($contract->rent_invoice_id) {
            throw ValidationException::withMessages(['status' => __('صدرت فاتورة الإيجار لهذا العقد.')]);
        }
        $contract->load('lines.item', 'establishment');
        $items = $this->rentItems($contract);
        $invoice = $this->sales->create($register, [
            'party_id' => $contract->party_id, 'items' => $items, 'payments' => array_values($payments),
            'notes' => mb_substr(trim('عقد إيجار '.$contract->number.' — من '.$contract->starts_at->timezone(self::tz())->format('Y-m-d H:i').' إلى '.$contract->ends_at->timezone(self::tz())->format('Y-m-d H:i').($notes ? "\n".$notes : '')), 0, 500),
        ], $user, ['meta' => ['rental' => $contract->id]]);
        foreach ($contract->lines as $l) {
            $l->update(['invoiced' => $l->amount]);
        }
        $contract->update(['rent_invoice_id' => $invoice->id]);

        return $invoice;
    }

    /** تمديد موعد الإرجاع: يُفحص التوفر للمدة الإضافية، ويُعاد حساب الإيجار من بداية العقد */
    public function extend(RentalContract $contract, string $endsAt, User $user): RentalContract
    {
        if (! in_array($contract->status, RentalContract::HOLDING, true)) {
            throw ValidationException::withMessages(['ends_at' => __('لا يُمدَّد عقد مُرجَع أو ملغي.')]);
        }
        $new = self::at($endsAt);
        if (! $new || $new->lte($contract->ends_at)) {
            throw ValidationException::withMessages(['ends_at' => __('الموعد الجديد بعد موعد الإرجاع الحالي.')]);
        }
        $this->window($contract->starts_at->copy()->timezone(self::tz())->format('Y-m-d H:i'), $endsAt, false);
        $contract->load('lines.item', 'lines.unit');

        return DB::transaction(function () use ($contract, $new, $user) {
            $ends = $contract->ends_at->copy();
            $this->lockContract($contract, RentalContract::HOLDING, __('لا يُمدَّد عقد مُرجَع أو ملغي.'), 'ends_at');
            if (! $contract->ends_at->eq($ends) || $new->lte($contract->ends_at)) {
                throw ValidationException::withMessages(['ends_at' => __('الموعد الجديد بعد موعد الإرجاع الحالي.')]);
            }
            $contract->load('lines.item', 'lines.unit');
            RentalItem::whereIn('id', $contract->openLines()->pluck('rental_item_id'))->orderBy('id')->lockForUpdate()->get();
            // المُرجَع جزئيًا لا يُمدَّد (TAS-3029)
            foreach ($contract->openLines() as $l) {
                $this->assertFree($l->item, $l->unit, (int) $l->quantity, $contract->ends_at, $new, $contract->id);
            }
            $before = (float) $contract->rent_total;
            foreach ($contract->openLines() as $l) {
                $q = self::quote($l->item, $contract->starts_at, $new, $l->period);
                $l->update(['unit_rent' => $q['amount'], 'amount' => round($q['amount'] * $l->quantity, 2), 'breakdown' => self::encode($q['parts'])]);
            }
            $rent = round((float) $contract->lines()->sum('amount'), 2);
            $log = $contract->extensions ?? [];
            $log[] = ['from' => $contract->ends_at->toIso8601String(), 'to' => $new->toIso8601String(), 'added' => round($rent - $before, 2), 'by' => $user->name, 'at' => now()->toIso8601String()];
            $contract->update(['ends_at' => $new, 'rent_total' => $rent, 'extensions' => $log]);

            return $contract;
        });
    }

    /** رسوم التأخير لكل سطر لم يُرجَع، لو أُرجع في وقت ما (بعد مهلة السماح، بسعر الإيجار × المعامل). المُرجَع جزئيًا حُسب تأخيره بتاريخه */
    public static function lateFees(RentalContract $contract, CarbonInterface $at): array
    {
        $out = [];
        foreach ($contract->openLines() as $l) {
            $out[$l->id] = self::lineLate($contract, $l, $at);
        }

        return $out;
    }

    public static function lineLate(RentalContract $contract, RentalContractLine $l, CarbonInterface $at): float
    {
        $s = self::settings($contract->establishment);
        $grace = $contract->ends_at->copy()->addMinutes((int) round((float) $s['grace_hours'] * 60));

        return $at->gt($grace) ? round(self::quote($l->item, $contract->ends_at, $at, $l->period)['amount'] * $l->quantity * max(0, (float) $s['late_multiplier']), 2) : 0.0;
    }

    /**
     * الإرجاع، كله أو بعضه (TAS-3029): lines[id][return] يحدد المُرجَع الآن (وبلا تحديد كل ما لم يُرجَع)، وlines[id][quantity] يُرجع
     * بعض كمية سطر الكمية فيُقسم السطر. لكل سطر حالته (سليمة/تالفة/ناقصة) ورسومها، وتأخيره حتى تاريخ إرجاعه هو. تصدر فاتورة بما يخص
     * المُرجَع: الإيجار (إن لم يُفوتر مع العقد) ثم التأخير والتلف، ويُخصم العربون ثم التأمين، والباقي بطرق الدفع. ويبقى العقد مؤجَّرًا
     * على الباقي، ويُرد التأمين المتبقي مع آخر إرجاع.
     *
     * @param  array{cash_register_id:int, lines?:array, return_notes?:string, use_security?:bool, payments?:array, refund?:array}  $data
     */
    public function return(RentalContract $contract, array $data, User $user): ?Invoice
    {
        if ($contract->status !== 'active') {
            throw ValidationException::withMessages(['status' => __('الإرجاع للعقد المؤجَّر فقط.')]);
        }
        $contract->load('lines.item.product', 'lines.unit', 'party', 'establishment');
        $register = $this->register($user, $contract->branch_id, $data['cash_register_id'] ?? null);
        $at = now();
        $input = (array) ($data['lines'] ?? []);
        $open = $contract->openLines();
        $choose = collect($input)->contains(fn ($in) => is_array($in) && array_key_exists('return', $in));
        $pick = $choose ? $open->filter(fn ($l) => filter_var($input[$l->id]['return'] ?? false, FILTER_VALIDATE_BOOLEAN)) : $open;
        if ($pick->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('اختر المعدات المُرجَعة.')]);
        }

        return DB::transaction(function () use ($contract, $data, $user, $register, $at, $input, $open, $pick) {
            // إرجاعان متزامنان: يُعاد الفحص على العقد المقفول فلا تتكرر الرسوم ورد التأمين
            $this->lockContract($contract, ['active'], __('الإرجاع للعقد المؤجَّر فقط.'));
            if (RentalContractLine::whereIn('id', $open->pluck('id'))->whereNotNull('returned_at')->exists()
                || RentalContractLine::where('rental_contract_id', $contract->id)->whereNull('returned_at')->count() !== $open->count()) {
                throw ValidationException::withMessages(['lines' => __('تغيّر العقد أثناء الإرجاع، فافتحه من جديد.')]);
            }
            // إرجاع بعض كمية السطر: يُقسم، والباقي سطر مستقل يبقى مؤجَّرًا بحصته من الإيجار والخصم والتأمين والمفوتر
            $split = false;
            foreach ($pick as $l) {
                $q = (int) ($input[$l->id]['quantity'] ?? $l->quantity);
                if (! $l->unit && $l->quantity > 1 && $q >= 1 && $q < $l->quantity) {
                    $share = fn ($v) => round((float) $v * ($l->quantity - $q) / $l->quantity, 2);
                    $rest = $l->replicate();
                    $rest->fill(['quantity' => $l->quantity - $q, 'amount' => $share($l->amount), 'deposit' => $share($l->deposit), 'invoiced' => $share($l->invoiced), 'discount' => $share($l->discount)])->save();
                    $l->update(['quantity' => $q, 'amount' => round((float) $l->amount - (float) $rest->amount, 2), 'deposit' => round((float) $l->deposit - (float) $rest->deposit, 2),
                        'invoiced' => round((float) $l->invoiced - (float) $rest->invoiced, 2), 'discount' => round((float) $l->discount - (float) $rest->discount, 2)]);
                    $split = true;
                }
            }
            $final = ! $split && $pick->count() === $open->count();
            $contract->load('lines.item.product', 'lines.unit');
            $pick = $contract->lines->whereIn('id', $pick->pluck('id'));

            $rows = [];
            foreach ($pick as $l) {
                $in = $input[$l->id] ?? [];
                $cond = isset(RentalContractLine::CONDITIONS[$in['condition'] ?? '']) ? $in['condition'] : 'ok';
                $missing = $cond === 'missing' ? (int) min($l->quantity, max(1, (int) ($in['missing_qty'] ?? $l->quantity))) : 0;
                $fee = $cond === 'ok' ? 0.0 : round(max(0, (float) ($in['damage_fee'] ?? ($cond === 'missing' ? (float) $l->item->replacement_value * $missing : 0))), 2);
                $rows[$l->id] = ['condition' => $cond, 'missing_qty' => $missing, 'damage_fee' => $fee, 'late_fee' => self::lineLate($contract, $l, $at),
                    'condition_note' => isset($in['note']) ? mb_substr(trim((string) $in['note']), 0, 255) ?: null : null, 'returned_at' => $at];
            }
            $lateTotal = round(array_sum(array_column($rows, 'late_fee')), 2);
            $damageTotal = round(array_sum(array_column($rows, 'damage_fee')), 2);
            $est = $contract->establishment;

            // سطور الفاتورة: الإيجار كله إن لم يُفوتر بعد (أول إرجاع)، وإلا ما زاد بالتمديد للمُرجَع الآن، ثم الرسوم
            $invoiced = (bool) $contract->rent_invoice_id;
            $items = [];
            if (! $invoiced) {
                $items = $this->rentItems($contract);
            } else {
                foreach ($pick as $l) {
                    $extra = round((float) $l->amount - (float) $l->invoiced, 2);
                    if ($extra > 0.004) {
                        $items[] = ['product_id' => $this->productFor($l->item)->id, 'quantity' => 1, 'price' => $extra, 'discount' => 0];
                    }
                }
            }
            foreach (['late' => $lateTotal, 'damage' => $damageTotal] as $k => $amt) {
                if ($amt > 0.004) {
                    $items[] = ['product_id' => $this->feeProduct($est, $k)->id, 'quantity' => 1, 'price' => $amt, 'discount' => 0];
                }
            }
            $total = $items ? round(array_sum(array_column($this->sales->priceLines($est, $items, (int) $contract->branch_id), 'line_total')), 2) : 0.0;

            // العربون، ثم التأمين، ثم ما يدفعه العميل الآن
            $payments = [];
            $left = $total;
            if (! $invoiced && (float) $contract->down_payment > 0 && $left > 0) {
                $dep = round(min((float) $contract->down_payment, $this->prepayments->available($contract->party), $left), 2);
                if ($dep > 0.004) {
                    $payments[] = ['method' => 'deposit', 'amount' => $dep];
                    $left = round($left - $dep, 2);
                }
            }
            $held = $contract->securityHeld();
            $useSecurity = filter_var($data['use_security'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $applied = $useSecurity ? round(min($held, max(0, $left)), 2) : 0.0;
            if ($applied > 0.004) {
                $payments[] = ['method' => 'rental_security', 'amount' => $applied];
                $left = round($left - $applied, 2);
            }
            if ($left > 0.004) {
                $payments = array_merge($payments, array_values($data['payments'] ?? []));
            }
            $refund = $final ? round($held - $applied, 2) : 0.0;

            $invoice = ! $items ? null : $this->sales->create($register, [
                'party_id' => $contract->party_id, 'items' => $items, 'payments' => $payments,
                'notes' => mb_substr('عقد إيجار '.$contract->number.' — من '.$contract->starts_at->timezone(self::tz())->format('Y-m-d H:i').' إلى '.$contract->ends_at->timezone(self::tz())->format('Y-m-d H:i')
                    .($final ? '' : ' — إرجاع جزئي'), 0, 500),
            ], $user, ['meta' => ['rental' => $contract->id], 'rental_security' => $applied]);
            if ($refund > 0.004) {
                $r = $data['refund'] ?? [];
                $this->payments->record($register, 'out', ['method' => $r['method'] ?? 'cash', 'amount' => $refund] + collect($r)->only(['payment_terminal_id', 'financial_account_id', 'reference'])->all(),
                    'rental_security_refund', $user, $contract, $contract->party_id, 'رد تأمين عقد إيجار '.$contract->number);
            }
            if (! $invoiced && $invoice) {
                RentalContractLine::where('rental_contract_id', $contract->id)->update(['invoiced' => DB::raw('amount')]);
            } else {
                foreach ($pick as $l) {
                    $l->invoiced = $l->amount;
                }
            }
            foreach ($pick as $l) {
                $l->fill($rows[$l->id] + ['return_invoice_id' => $invoice?->id])->save();
                if ($l->unit && $rows[$l->id]['condition'] !== 'ok') {
                    // التالفة تذهب للصيانة، والمفقودة تخرج من الخدمة — فلا تُحجز حتى تُعاد جاهزة
                    $l->unit->update(['status' => $rows[$l->id]['condition'] === 'missing' ? 'retired' : 'maintenance']);
                }
                if (! $l->unit && $rows[$l->id]['missing_qty'] > 0) {
                    $l->item->decrement('quantity', min((int) $l->item->quantity, $rows[$l->id]['missing_qty']));
                }
            }
            $notes = trim((string) ($data['return_notes'] ?? ''));
            $contract->update([
                'late_fee' => round((float) $contract->late_fee + $lateTotal, 2), 'damage_fee' => round((float) $contract->damage_fee + $damageTotal, 2),
                'security_applied' => round((float) $contract->security_applied + $applied, 2), 'security_refunded' => round((float) $contract->security_refunded + max(0, $refund), 2),
                'invoice_id' => $invoice?->id ?? $contract->invoice_id,
                // الإيجار فُوتر مع أول إرجاع جزئي: الإرجاعات التالية تفوتر ما زاد فقط
                'rent_invoice_id' => $contract->rent_invoice_id ?? (! $final && $invoice ? $invoice->id : null),
                'return_notes' => $notes !== '' ? trim(($contract->return_notes ? $contract->return_notes."\n" : '').$notes) : $contract->return_notes,
            ] + ($final ? ['status' => 'returned', 'returned_at' => $at] : []));

            return $invoice;
        });
    }

    /**
     * معاينة سلة نقطة التأجير (TAS-3004): سعر كل سطر بترتيب السلة، والتحقق من التوفر كما عند الإصدار، ثم فاتورة الإيجار بالضريبة.
     *
     * @return array{hours:int, lines:list<array>, rent:float, discount:float, delivery:float, vat:float, total:float, security:float}
     */
    public function preview(Establishment $est, CashRegister $register, array $data): array
    {
        [$from, $to] = $this->window($data['starts_at'] ?? null, $data['ends_at'] ?? null);
        $input = array_values($data['lines'] ?? []);
        $built = $this->buildLines($est, $input, $from, $to, null); // يرمي رسالة التوفر أو الوحدة
        $items = RentalItem::where('establishment_id', $est->id)->whereIn('id', array_column($input, 'item_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($input as $l) {
            $item = $items[(int) $l['item_id']];
            $q = self::quote($item, $from, $to, (string) ($l['period'] ?? 'auto'));
            $qty = $item->isSerial() && ! empty($l['unit_id']) ? 1 : max(1, (int) ($l['quantity'] ?? 1));
            $amount = round($q['amount'] * $qty, 2);
            $lines[] = ['unit_rent' => $q['amount'], 'amount' => $amount, 'breakdown' => $q['breakdown'], 'deposit' => round((float) $item->deposit * $qty, 2),
                'discount' => self::discountAmount($l['discount'] ?? 0, $l['discount_type'] ?? 'amount', $amount)];
        }
        $rent = round(array_sum(array_column($built, 'amount')), 2);
        $lineDisc = round(array_sum(array_column($built, 'discount')), 2);
        $discount = round($lineDisc + self::discountAmount($data['discount'] ?? 0, $data['discount_type'] ?? 'amount', $rent - $lineDisc), 2);
        $delivery = collect($built)->contains('fulfilment', 'delivery') ? round(max(0, (float) ($data['delivery_fee'] ?? 0)), 2) : 0.0;
        $rows = [];
        $takes = self::spread(array_column($built, 'amount'), array_column($built, 'discount'), $discount);
        foreach ($built as $i => $b) {
            $rows[] = ['product_id' => $this->productFor($items[$b['rental_item_id']])->id, 'quantity' => (int) $b['quantity'], 'price' => (float) $b['unit_rent'], 'discount' => $takes[$i]];
        }
        if ($delivery > 0) {
            $rows[] = ['product_id' => $this->feeProduct($est, 'delivery')->id, 'quantity' => 1, 'price' => $delivery, 'discount' => 0];
        }
        $setup = round(array_sum(array_column(self::pickServices($est, $data['services'] ?? []), 'price')), 2);
        if ($setup > 0) {
            $rows[] = ['product_id' => $this->feeProduct($est, 'setup')->id, 'quantity' => 1, 'price' => $setup, 'discount' => 0];
        }
        $priced = $this->sales->priceLines($est, $rows, (int) $register->branch_id);
        $total = round(array_sum(array_column($priced, 'line_total')), 2);
        $vat = round(array_sum(array_column($priced, 'vat')), 2);
        $depo = round(array_sum(array_column($built, 'deposit')), 2);
        $security = isset($data['security_amount']) && $data['security_amount'] !== '' && $data['security_amount'] !== null ? round(max(0, (float) $data['security_amount']), 2) : $depo;

        return ['hours' => self::hours($from, $to), 'lines' => $lines, 'rent' => $rent, 'discount' => $discount, 'line_discount' => $lineDisc, 'delivery' => $delivery, 'setup' => $setup,
            'net' => round($total - $vat, 2), 'vat' => $vat, 'total' => $total, 'deposit' => $depo, 'security' => $security];
    }

    /** إلغاء الحجز قبل التسليم: العربون يبقى رصيدًا للعميل يُرد أو يُخصم لاحقًا من «العربون والدفعات المقدمة» */
    public function cancel(RentalContract $contract): void
    {
        DB::transaction(function () use ($contract) {
            // الإلغاء أثناء التسليم لا يكتب «ملغي» فوق عقد صار مؤجَّرًا
            $this->lockContract($contract, ['reserved'], __('يُلغى العقد المحجوز فقط (قبل التسليم).'));
            $contract->update(['status' => 'cancelled']);
        });
    }

    /** يقفل صف العقد ويحدّث النسخة المحمّلة منه، ويرفض لو تغيّرت حالته عمّا تسمح به العملية */
    private function lockContract(RentalContract $contract, array $statuses, string $message, string $key = 'status'): void
    {
        $fresh = RentalContract::whereKey($contract->id)->lockForUpdate()->firstOrFail();
        $contract->setRawAttributes($fresh->getAttributes(), true);
        if (! in_array($contract->status, $statuses, true)) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }

    // ───────────────────────── المعدات ─────────────────────────

    /** صنف الخدمة الذي يصدر به إيجار المعدة في الفاتورة (مخفي من البيع والمشتريات) */
    public function productFor(RentalItem $item): Product
    {
        $attrs = ['name' => 'إيجار '.$item->name, 'name_en' => $item->name_en ? 'Rental: '.$item->name_en : null, 'is_active' => true];
        if ($item->product_id && ($p = Product::withTemplates()->withTrashed()->find($item->product_id))) {
            $p->trashed() && $p->restore();
            $p->fill($attrs)->isDirty() && $p->save();

            return $p;
        }
        $p = Product::create($attrs + ['establishment_id' => $item->establishment_id, 'sku' => 'RENT-'.$item->public_id, 'type' => 'service', 'price' => 0, 'cost' => 0,
            'is_sellable' => false, 'is_purchasable' => false]);
        $item->forceFill(['product_id' => $p->id])->saveQuietly();

        return $p;
    }

    public function feeProduct(Establishment $est, string $key): Product
    {
        $sku = 'RENT-'.strtoupper($key);

        return Product::withTemplates()->where('establishment_id', $est->id)->where('sku', $sku)->first()
            ?? Product::create(['establishment_id' => $est->id, 'sku' => $sku, 'name' => self::FEES[$key], 'type' => 'service', 'price' => 0, 'cost' => 0,
                'is_active' => true, 'is_sellable' => false, 'is_purchasable' => false]);
    }

    // ───────────────────────── مساعدات ─────────────────────────

    /** @return array{0: Carbon, 1: Carbon} */
    private function window(?string $start, ?string $end, bool $future = true): array
    {
        $from = self::at($start) ?? throw ValidationException::withMessages(['starts_at' => __('حدد بداية الإيجار.')]);
        $to = self::at($end) ?? throw ValidationException::withMessages(['ends_at' => __('حدد موعد الإرجاع.')]);
        if ($to->lte($from)) {
            throw ValidationException::withMessages(['ends_at' => __('موعد الإرجاع بعد بداية الإيجار.')]);
        }
        if ($from->diffInDays($to) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_at' => __('أطول مدة للعقد :n يومًا.', ['n' => self::MAX_DAYS])]);
        }

        return [$from, $to];
    }

    private function buildLines(Establishment $est, array $input, Carbon $from, Carbon $to, ?int $except): array
    {
        $input = array_values(array_filter($input, fn ($l) => ! empty($l['item_id'])));
        if (! $input) {
            throw ValidationException::withMessages(['lines' => __('أضف معدة واحدة على الأقل.')]);
        }
        // قفل المعدات قبل فحص التوفر (BUG-4308): عقدان متزامنان لا يحجزان القطعة نفسها أو يتجاوزان الكمية
        $items = RentalItem::where('establishment_id', $est->id)->where('is_active', true)->whereIn('id', array_column($input, 'item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $out = [];
        $picked = [];
        foreach ($input as $l) {
            $item = $items[(int) $l['item_id']] ?? throw ValidationException::withMessages(['lines' => __('تحقق من المعدات.')]);
            $period = (string) ($l['period'] ?? 'auto');
            if ($period !== 'auto' && ! isset($item->pricing()[$period])) {
                throw ValidationException::withMessages(['lines' => __('«:name» ليس له سعر بـ«:period».', ['name' => $item->name, 'period' => __(RentalItem::PERIODS[$period] ?? $period)])]);
            }
            $q = self::quote($item, $from, $to, $period);
            $ful = $this->lineFulfilment($est, $l);
            if ($item->isSerial()) {
                // كل قطعة سطر: المختارة، أو الحرة الأولى تلقائيًا بعدد الكمية
                $wanted = ! empty($l['unit_id']) ? [(int) $l['unit_id']] : [];
                $count = $wanted ? 1 : max(1, (int) ($l['quantity'] ?? 1));
                $free = self::available($item, $from, $to, $except)['units']->reject(fn ($u) => in_array($u->id, $picked, true));
                $units = $wanted ? $free->whereIn('id', $wanted) : $free->take($count);
                if ($units->count() < $count) {
                    $unit = $wanted ? RentalUnit::where('rental_item_id', $item->id)->find($wanted[0]) : null;
                    throw ValidationException::withMessages(['lines' => $unit
                        ? __('القطعة :serial من «:name» غير متاحة في هذه الفترة.', ['serial' => $unit->serial, 'name' => $item->name]) . $this->busyNote($item, $unit, $from, $to, $except)
                        : __('المتاح من «:name» في هذه الفترة :n قطعة فقط.', ['name' => $item->name, 'n' => $free->count()])]);
                }
                // خصم السطر (#100): النسبة على كل قطعة، والمبلغ يُوزَّع على القطع والأخيرة تأخذ الباقي
                $disc = self::discountAmount($l['discount'] ?? 0, $l['discount_type'] ?? 'amount', $q['amount'] * $count);
                foreach ($units->values() as $k => $u) {
                    $picked[] = $u->id;
                    $d = $k === $count - 1 ? round($disc - round($disc / $count, 2) * ($count - 1), 2) : round($disc / $count, 2);
                    $out[] = ['rental_item_id' => $item->id, 'rental_unit_id' => $u->id, 'quantity' => 1, 'period' => $period, 'breakdown' => self::encode($q['parts']),
                        'unit_rent' => $q['amount'], 'amount' => $q['amount'], 'discount' => $d, 'deposit' => (float) $item->deposit] + $ful;
                }

                continue;
            }
            $qty = max(1, (int) ($l['quantity'] ?? 1));
            $out[] = ['rental_item_id' => $item->id, 'rental_unit_id' => null, 'quantity' => $qty, 'period' => $period, 'breakdown' => self::encode($q['parts']),
                'unit_rent' => $q['amount'], 'amount' => round($q['amount'] * $qty, 2), 'discount' => self::discountAmount($l['discount'] ?? 0, $l['discount_type'] ?? 'amount', $q['amount'] * $qty),
                'deposit' => round((float) $item->deposit * $qty, 2)] + $ful;
        }
        // الكمية المطلوبة من صنف الكمية في العقد كله (لو تكرر في أكثر من سطر)
        foreach (collect($out)->whereNull('rental_unit_id')->groupBy('rental_item_id') as $id => $rows) {
            $this->assertFree($items[$id], null, (int) $rows->sum('quantity'), $from, $to, $except);
        }

        return $out;
    }

    /** استلام السطر (TAS-3004): now (الافتراضي) أو later أو delivery، أو location = موقع آخر من مواقع المنشأة */
    private function lineFulfilment(Establishment $est, array $l): array
    {
        $f = (string) ($l['fulfilment'] ?? 'now');
        if ($f === 'location') {
            $loc = \App\Models\Location::whereHas('branch', fn ($b) => $b->where('establishment_id', $est->id))->find((int) ($l['location_id'] ?? 0))
                ?? throw ValidationException::withMessages(['lines' => __('اختر موقع الاستلام.')]);

            return ['fulfilment' => 'later', 'location_id' => $loc->id];
        }

        return ['fulfilment' => in_array($f, ['later', 'delivery'], true) ? $f : null, 'location_id' => null];
    }

    private function assertFree(RentalItem $item, ?RentalUnit $unit, int $qty, CarbonInterface $from, CarbonInterface $to, ?int $except): void
    {
        $av = self::available($item, $from, $to, $except);
        if ($unit) {
            if (! $av['units']->contains('id', $unit->id)) {
                throw ValidationException::withMessages(['lines' => __('القطعة :serial من «:name» غير متاحة في هذه الفترة.', ['serial' => $unit->serial, 'name' => $item->name]).$this->busyNote($item, $unit, $from, $to, $except)]);
            }

            return;
        }
        if ($qty > $av['count']) {
            throw ValidationException::withMessages(['lines' => __('المتاح من «:name» في هذه الفترة :n قطعة فقط.', ['name' => $item->name, 'n' => $av['count']])]);
        }
    }

    /** « — محجوزة بالعقد RC-… حتى …» */
    private function busyNote(RentalItem $item, RentalUnit $unit, CarbonInterface $from, CarbonInterface $to, ?int $except): string
    {
        $c = self::overlapping($item, $from, $to, $except)->firstWhere('rental_unit_id', $unit->id)?->contract;

        return $c ? ' '.__('(العقد :number حتى :date)', ['number' => $c->number, 'date' => $c->ends_at->timezone(self::tz())->format('Y-m-d H:i')]) : '';
    }

    private function register(User $user, int $branchId, $id): CashRegister
    {
        $register = CashRegister::where('branch_id', $branchId)->where('is_active', true)->whereHas('openSession')->find((int) $id);
        if (! $register) {
            throw ValidationException::withMessages(['cash_register_id' => __('اختر صندوقًا مفتوحًا في فرع العقد.')]);
        }

        return $register;
    }
}
