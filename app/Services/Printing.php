<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * إعدادات الطباعة (TAS-2886): لكل صندوق ولكل مستند الطابعة والمقاس وعدد النسخ والطريقة (مباشرة أو معاينة)،
 * وطابور تذاكر أقسام المطبخ على طابعاتها، وسجل الطباعة بنتيجة كل عملية.
 * الطباعة نفسها في المتصفح (resources/js/printing.js): وسيط الطباعة QZ Tray إن وُجد، وإلا الإطار المخفي، وعند الفشل نافذة المتصفح.
 */
class Printing
{
    /** المستندات: الاسم، وهل لها مقاس يُختار (روابطها تقبل format/width)، والطريقة الافتراضية كما كانت قبل الإعداد */
    public const DOCS = [
        'invoice' => ['الفاتورة', true, 'direct'],
        'refund' => ['المرتجع', true, 'direct'],
        'voucher' => ['سندات القبض والصرف والعربون', true, 'preview'],
        'release_slip' => ['ورقة الفسح وسند الاستلام', true, 'direct'],
        'kitchen' => ['تذكرة المطبخ', false, 'direct'],
        'restaurant_bill' => ['فاتورة الطاولة قبل الدفع', false, 'direct'],
        'label' => ['الملصقات', false, 'preview'],
        // طلبات المتجر (TAS-3779): ورقة التجهيز بمقاسها، والبوليصة على طابعتها كالفاتورة
        'pick_list' => ['قائمة تجهيز طلب المتجر', true, 'preview'],
        'waybill' => ['بوليصة الشحن', false, 'direct'],
        'z_report' => ['تقرير الوردية', false, 'preview'],
    ];

    public const MODES = ['direct' => 'مباشرة بلا معاينة', 'preview' => 'معاينة قبل الطباعة'];

    public const FORMATS = ['auto' => 'حسب الطابعة', '80' => 'حراري 80 ملم', '58' => 'حراري 58 ملم', 'a4' => 'A4'];

    public const RECEIVE = ['screen' => 'الشاشة', 'printer' => 'الطابعة', 'both' => 'الشاشة والطابعة'];

    /** محاولات الطابور قبل اعتبار التذكرة فاشلة، ومهلة الجهاز الذي أخذها قبل أن يأخذها غيره */
    public const MAX_ATTEMPTS = 3;

    public const CLAIM_TTL = 60;

    /** إعداد مستندات الصندوق كاملًا (المحفوظ فوق الافتراضي) */
    public static function settings(CashRegister $register): array
    {
        $saved = (array) ($register->print_settings ?? []);
        $out = [];
        foreach (self::DOCS as $doc => [, , $mode]) {
            $s = (array) ($saved[$doc] ?? []);
            // الفاتورة بلا إعداد: كما كانت (الطباعة الفورية حسب الصندوق، والمعاينة بغيرها)
            $out[$doc] = [
                'printer_id' => isset($s['printer_id']) ? (int) $s['printer_id'] : null,
                'format' => isset(self::FORMATS[$s['format'] ?? '']) ? $s['format'] : 'auto',
                'copies' => max(1, min(5, (int) ($s['copies'] ?? 1))),
                'mode' => isset(self::MODES[$s['mode'] ?? '']) ? $s['mode'] : $mode,
            ];
        }

        return $out;
    }

    /** إعداد الطباعة للمتصفح: المستندات والطابعات المستعملة فيها وروابط السجل والطابور */
    public static function client(CashRegister $register, User $user): array
    {
        $docs = self::settings($register);
        $printers = Printer::forUser($user)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $register->branch_id))->get();
        $known = $printers->keyBy('id');
        foreach ($docs as $doc => $s) {
            if ($s['printer_id'] && ! $known->has($s['printer_id'])) {
                $docs[$doc]['printer_id'] = null; // طابعة حُذفت أو عُطّلت: طابعة الجهاز
            }
            if ($docs[$doc]['format'] === 'auto') {
                $docs[$doc]['format'] = $docs[$doc]['printer_id'] ? $known[$docs[$doc]['printer_id']]->format() : $register->printFormat();
            }
        }

        return [
            'register' => $register->public_id, 'branch' => $register->branch_id, 'docs' => $docs,
            'printers' => $printers->mapWithKeys(fn (Printer $p) => [$p->id => $p->client()])->all(),
            // الجهاز يطبع طابور الفرع متى وُجد فيه طابعة تحتاج الوسيط أو موصولة بجهاز
            'agent' => $printers->contains(fn (Printer $p) => $p->queues()),
        ] + self::urls();
    }

    /** إعداد شاشة المطبخ: طابور الفرع فقط (بلا صندوق) */
    public static function kitchenClient(User $user, int $branchId): array
    {
        $printers = Printer::forUser($user)->where('is_active', true)->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))->get();

        return ['register' => null, 'branch' => $branchId, 'docs' => [], 'printers' => $printers->mapWithKeys(fn (Printer $p) => [$p->id => $p->client()])->all(),
            'agent' => $printers->contains(fn (Printer $p) => $p->queues())] + self::urls();
    }

    public static function urls(): array
    {
        return ['log_url' => route('print-jobs.log'), 'claim_url' => route('print-jobs.claim'), 'config_url' => route('print-jobs.config'), 'cert_url' => route('print-jobs.qz-cert'), 'sign_url' => route('print-jobs.qz-sign')];
    }

    /** حفظ إعداد مستندات الصندوق (المرسل فقط، والطابعة من طابعات المنشأة) */
    public static function save(CashRegister $register, array $docs): void
    {
        $est = $register->branch->establishment_id;
        $ids = Printer::query()->where('establishment_id', $est)->pluck('id')->all();
        $cur = self::settings($register);
        foreach ($docs as $doc => $s) {
            if (! isset(self::DOCS[$doc])) {
                continue;
            }
            $pid = (int) ($s['printer_id'] ?? 0);
            $cur[$doc] = [
                'printer_id' => in_array($pid, $ids, true) ? $pid : null,
                'format' => self::DOCS[$doc][1] && isset(self::FORMATS[$s['format'] ?? '']) ? $s['format'] : 'auto',
                'copies' => max(1, min(5, (int) ($s['copies'] ?? 1))),
                'mode' => isset(self::MODES[$s['mode'] ?? '']) ? $s['mode'] : self::DOCS[$doc][2],
            ];
        }
        $register->update(['print_settings' => $cur]);
    }

    /** طريقة استلام المطبخ العام (تذاكر بلا قسم) من إعدادات المنشأة */
    public static function mainKitchen(Establishment $est): array
    {
        $k = (array) ($est->settings['kitchen_main'] ?? []);

        return ['receive' => isset(self::RECEIVE[$k['receive'] ?? '']) ? $k['receive'] : 'screen', 'printer_id' => isset($k['printer_id']) ? (int) $k['printer_id'] : null];
    }

    /** طابعة القسم إن كان يستلم عليها: [Printer|null, يستلم على الشاشة أيضًا] */
    public static function stationTarget(?KitchenStation $station, Establishment $est): array
    {
        [$receive, $pid] = $station ? [$station->receive ?: 'screen', $station->printer_id] : array_values(self::mainKitchen($est));
        if ($receive === 'screen' || ! $pid) {
            return [null, true];
        }
        $printer = Printer::query()->where('establishment_id', $est->id)->where('is_active', true)->find($pid);

        return [$printer, ! $printer || $receive === 'both'];
    }

    /**
     * تذاكر الإرسال على طابعات الأقسام: تذكرة في الطابور لكل قسم يستلم على طابعة، والقسم الذي يستلم على الطابعة وحدها
     * تُعلَّم تذكرته «قُدّمت» فلا تبقى في شاشة المطبخ. تُرجع أرقام التذاكر التي دخلت الطابور (لا يطبعها الكاشير مرة ثانية).
     *
     * @param  list<KitchenTicket>  $tickets
     * @return list<int>
     */
    public static function queueTickets(array $tickets, ?User $user = null): array
    {
        if (! $tickets) {
            return [];
        }
        $est = Establishment::find($tickets[0]->establishment_id);
        $stations = KitchenStation::query()->whereIn('id', array_filter(array_map(fn ($t) => $t->kitchen_station_id, $tickets)))->get()->keyBy('id');
        $queued = [];
        foreach ($tickets as $t) {
            [$printer, $screen] = self::stationTarget($t->kitchen_station_id ? $stations[$t->kitchen_station_id] ?? null : null, $est);
            if (! $printer) {
                continue;
            }
            PrintJob::create([
                'establishment_id' => $t->establishment_id, 'branch_id' => $t->branch_id, 'printer_id' => $printer->id, 'kitchen_ticket_id' => $t->id,
                'user_id' => $user?->id, 'document' => 'kitchen', 'title' => __('تذكرة المطبخ :station', ['station' => $stations[$t->kitchen_station_id]->name ?? __('المطبخ العام')]),
                'url' => route('restaurant.tickets.print', $t, false), 'status' => 'queued',
            ]);
            if (! $screen) {
                $t->update(['status' => 'served', 'served_at' => now()]);
            }
            $queued[] = $t->id;
        }

        return $queued;
    }

    /**
     * جهاز في الفرع يأخذ ما في الطابور ليطبعه: طابعات الشبكة إن كان فيه الوسيط، والطابعات المحلية التي عليه بأسمائها،
     * والطابعات الموصولة به (أرقامها في $deviceIds). الأخذ ذري: لا يأخذ جهازان العملية نفسها، وما أخذه جهاز ولم يرد بعد دقيقة يعود متاحًا.
     */
    public static function claim(User $user, int $branchId, array $localNames, int $limit = 5, array $deviceIds = [], bool $agent = true)
    {
        $deviceIds = array_map('intval', $deviceIds);
        $printers = Printer::forUser($user)->where('is_active', true)->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->get()->filter(fn (Printer $p) => match ($p->connection) {
                'network' => $agent, 'local' => $agent && in_array($p->device_name, $localNames, true), 'device' => in_array($p->id, $deviceIds, true), default => false,
            });
        if ($printers->isEmpty()) {
            return collect();
        }
        $stale = now()->subSeconds(self::CLAIM_TTL);
        $ids = PrintJob::query()->where('establishment_id', $user->establishment_id)->where('branch_id', $branchId)->whereIn('printer_id', $printers->pluck('id'))
            ->where(fn ($q) => $q->where('status', 'queued')->orWhere(fn ($w) => $w->where('status', 'printing')->where('claimed_at', '<', $stale)))
            ->orderBy('id')->limit($limit)->pluck('id');
        $mine = [];
        foreach ($ids as $id) {
            $won = PrintJob::query()->whereKey($id)
                ->where(fn ($q) => $q->where('status', 'queued')->orWhere(fn ($w) => $w->where('status', 'printing')->where('claimed_at', '<', $stale)))
                ->update(['status' => 'printing', 'claimed_at' => now(), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
            if ($won) {
                $mine[] = $id;
            }
        }

        return PrintJob::with('printer')->whereIn('id', $mine)->orderBy('id')->get();
    }

    /** نتيجة الطباعة من الجهاز: تُحدّث العملية وحالة الطابعة، والفاشلة في الطابور تُعاد حتى MAX_ATTEMPTS */
    public static function report(PrintJob $job, string $status, ?string $error, ?string $via): PrintJob
    {
        $ok = in_array($status, ['printed', 'sent'], true);
        $retry = ! $ok && $status === 'failed' && $job->kitchen_ticket_id && $job->attempts < self::MAX_ATTEMPTS;
        $job->update([
            'status' => $retry ? 'queued' : $status, 'via' => $via ?? $job->via, 'error' => $ok ? null : (mb_substr((string) $error, 0, 255) ?: null),
            'printed_at' => $ok ? now() : $job->printed_at, 'claimed_at' => null,
        ]);
        if ($job->printer && in_array($status, ['printed', 'failed', 'fallback'], true)) {
            $job->printer->update($status === 'printed'
                ? ['last_ok_at' => now()]
                : ['last_error' => mb_substr((string) ($error ?: __('تعذرت الطباعة المباشرة.')), 0, 255), 'last_error_at' => now()]);
        }

        return $job;
    }

    /** إعادة طباعة عملية من السجل: نسخة جديدة في الطابور (طابعة تحتاج الوسيط أو موصولة بجهاز) */
    public static function requeue(PrintJob $job, User $user): PrintJob
    {
        return PrintJob::create($job->only(['establishment_id', 'branch_id', 'printer_id', 'cash_register_id', 'kitchen_ticket_id', 'document', 'title', 'url', 'copies'])
            + ['user_id' => $user->id, 'status' => 'queued']);
    }

    /** الطابعات المتعطلة في فروع المستخدم (للتنبيهات) */
    public static function failing(User $user)
    {
        return Printer::forUser($user)->where('is_active', true)->whereNotNull('last_error_at')->get()->filter(fn (Printer $p) => $p->failing())->values();
    }

    public static function branchOf(int $branchId, User $user): ?Branch
    {
        return $user->canAccessBranch($branchId) ? Branch::query()->where('establishment_id', $user->establishment_id)->find($branchId) : null;
    }
}
