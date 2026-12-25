<?php

namespace App\Support;

use App\Http\Controllers\TableMenuController;
use App\Models\Branch;
use App\Models\PayRequest;
use App\Models\TableRequest;
use App\Services\MenuOrderChanges;
use App\Services\MenuOrdering;
use App\Services\MenuPayments;
use App\Wallet\OrderPass;
use Illuminate\Support\Carbon;

/**
 * إيصال طلب المنيو للزبون (TAS-3140): رقم الطلب وحالته، وطريقة الاستلام والموعد، والأصناف والرسوم والضريبة،
 * وبيانات المنشأة والفرع. صفحة الإيصال وملف PDF يقرآن من هنا.
 */
class MenuReceipt
{
    /** الحالة كما يراها الزبون: [المفتاح، العنوان] */
    public static function state(TableRequest $r, bool $ready): array
    {
        $o = $r->restaurantOrder;

        return match (true) {
            // انتهت مهلة رابط الدفع (TAS-3401): لا يبقى «بانتظار الدفع» وقد صار الدفع غير ممكن
            $r->status === MenuPayments::UNPAID => self::payOpen($r) ? ['unpaid', __('بانتظار الدفع')] : ['expired', __('انتهت مهلة الدفع')],
            $r->status === 'rejected' && ! $r->handled_by && $r->pay_request_id => ['rejected', __('لم يكتمل الدفع')],
            // رفض العميل اقتراح المطعم فأُلغي الطلب (TAS-3403): الإلغاء منه لا من المطعم
            ($r->status === 'rejected' || $o?->status === 'cancelled') && MenuOrderChanges::cancelledByCustomer($r) => ['rejected', __('أُلغي الطلب برفضك التعديل')],
            $r->status === 'rejected' && filled($r->contact['reject_reason'] ?? null) => ['rejected', __('اعتذر المطعم عن الطلب: :reason', ['reason' => $r->contact['reject_reason']])],
            $r->status === 'rejected' || $o?->status === 'cancelled' => ['rejected', __('اعتذر المطعم عن الطلب')],
            $o?->status === 'paid' => ['paid', __('مدفوع ومكتمل')],
            $ready => ['ready', OrderPass::readyLabel($r->service, OrderPass::selfPickup($r->branch?->establishment))],
            $r->status === 'pending' => ['pending', __('بانتظار تأكيد المطعم')],
            $o?->held => ['held', __('مؤكد ومجدول')],
            default => ['accepted', __('مؤكد وقيد التحضير')],
        };
    }

    /**
     * تبويب الطلب في «طلباتي» (TAS-3401): الحالية (يتابعها الزبون الآن)، والقادمة (مجدولة لموعد لم يحن)، والسابقة (انتهت).
     * الطلب المفتوح منذ أكثر من 12 ساعة يُعد سابقًا، فلا يبقى معلقًا في الحالية.
     */
    public static function group(TableRequest $r, string $state): string
    {
        if (in_array($state, ['rejected', 'expired', 'paid'], true)) {
            return 'past';
        }
        $at = ! empty($r->contact['at']) ? Carbon::parse($r->contact['at'], config('app.display_timezone')) : null;
        if ($state === 'held' || ($at?->isFuture() && $state !== 'ready')) {
            return 'upcoming';
        }

        return $r->created_at->lt(now()->subHours(12)) ? 'past' : 'current';
    }

    /** تعديل مفتوح على الطلب المجدول (TAS-3403) كما يراه العميل في «طلباتي» */
    public static function changeLabel(TableRequest $r): ?string
    {
        $c = $r->service && ($r->contact['at'] ?? null) ? MenuOrderChanges::open($r) : null;

        return match (true) {
            ! $c => null,
            $c->status === 'awaiting_payment' => __('ادفع فرق التعديل'),
            $c->proposed_by === 'merchant' => __('تعديل بانتظار موافقتك'),
            default => __('تعديلك بانتظار المطعم'),
        };
    }

    /** صف الطلب في المنيو (TAS-3399، TAS-3401): المرجع والوقت والحالة وتبويبها والمبلغ، ورابط الإيصال ورابط إكمال الدفع */
    public static function row(TableRequest $r, string $key, bool $ready): array
    {
        [$state, $label] = self::state($r, $ready);
        $tz = config('app.display_timezone');
        $at = ! empty($r->contact['at']) ? Carbon::parse($r->contact['at'], $tz) : null;

        return ['id' => $r->id, 'when' => $at ? MenuOrdering::dayLabel($at, now($tz)).' '.$at->format('H:i') : null, 'kind' => 'order', 'service' => $r->service, 'status' => $r->status, 'number' => $r->restaurantOrder?->number, 'ready' => $ready,
            'ref' => self::ref($r), 'state' => $state, 'state_label' => $label, 'group' => self::group($r, $state), 'way' => MenuOrdering::requestLabel($r),
            'total' => (float) $r->total, 'placed' => $r->created_at->toIso8601String(),
            'receipt' => $r->public_id ? route('branch.menu.receipt', [$key, $r->public_id], false) : null, 'pay_url' => self::payUrl($r, $state),
            'change' => self::changeLabel($r)];
    }

    private static function payOpen(TableRequest $r): bool
    {
        return ($pay = PayRequest::find($r->pay_request_id)) && $pay->state() === 'open';
    }

    /** ضارب رقم الطلب وعكسه بباقي REF_SPAN: كل معرّف له رقم واحد من 8 أرقام، والأرقام المتتالية لا تكشف عدد الطلبات ولا تُخمَّن منها روابط */
    private const REF_MUL = 15485863;

    private const REF_INV = 63835927;

    private const REF_SPAN = 90000000;

    /**
     * رقم الطلب الذي يعرفه العميل والموظف (طلب حسن 25/12، TAS-3943): رقم من 8 أرقام بدل رمز الحروف، في المنيو والإيصال والمتابعة والبحث والدفع.
     * والروابط باقية بالمعرّف العام (public_id) فلا تُخمَّن، والرقم الداخلي اليومي يُعطى عند القبول (restaurant_orders.number).
     */
    public static function ref(TableRequest $r): string
    {
        return (string) (10000000 + ($r->id * self::REF_MUL) % self::REF_SPAN);
    }

    /** طلب المنيو من رقمه (8 أرقام) أو من رمزه القديم بالحروف (آخر 8 من المعرّف العام) لمن احتفظ به قبل التغيير */
    public static function findRef(string $q): ?TableRequest
    {
        $q = strtoupper(trim(ltrim(trim($q), '#')));
        if (preg_match('/^[1-9]\d{7}$/', $q)) {
            return TableRequest::find((((int) $q - 10000000) * self::REF_INV) % self::REF_SPAN);
        }

        return preg_match('/^[0-9A-Z]{8}$/', $q) ? TableRequest::where('public_id', 'like', '%'.strtolower($q))->first() : null;
    }

    /**
     * @param  list<array>  $lines  أصناف الطلب بلغة القائمة (name، quantity، mods، note، total)
     */
    public static function data(TableRequest $r, array $lines, bool $ready): array
    {
        $branch = $r->branch;
        $est = $branch->establishment;
        $c = $r->contact ?? [];
        $fee = (float) ($c['fee'] ?? 0);
        $vat = round(array_sum(array_map(fn ($i) => (float) ($i['vat'] ?? 0), $r->items ?? [])), 2);
        $subtotal = round(array_sum(array_column($lines, 'total')), 2);
        [$state, $stateLabel] = self::state($r, $ready);
        $invoice = $r->restaurantOrder?->invoice;
        $tz = config('app.display_timezone');
        // الموعد يُحفظ نصًا بالعربية ومعه وقته، فيُعاد بناؤه بلغة الصفحة
        $at = ! empty($c['at']) ? Carbon::parse($c['at'], $tz) : null;

        return [
            'request' => $r, 'branch' => $branch, 'est' => $est,
            // صفحة عامة (BUG-3559): العلامة التجارية وحدها، بلا الاسم القانوني ولا السجل التجاري
            'brand' => BranchBrand::name($branch, $est),
            'branchName' => $branch->name, 'address' => Branch::addressLine($branch->sellerAddress()), 'phone' => $branch->phone,
            'vatNumber' => $est->vat_number,
            // نقطة الاستلام: عنوانها وإرشاداتها ورابط الاتجاهات في خرائط Google
            'point' => $point = MenuOrdering::pointOf($branch, $c),
            'number' => $r->restaurantOrder?->number, 'ref' => self::ref($r), 'state' => $state, 'stateLabel' => $stateLabel,
            'method' => MenuOrdering::requestLabel($r), 'at' => $at ? MenuOrdering::dayLabel($at, $r->created_at->tz($tz)).' '.$at->format('H:i') : null,
            'placed' => $r->created_at->tz($tz),
            'table' => $r->diningTable ? TableMenuController::tableLabel($r->diningTable) : null, 'guests' => $r->guests,
            'details' => array_filter([
                __('الاسم') => $c['name'] ?? null, __('الجوال') => $c['phone'] ?? null,
                __('الجلوس') => implode(' · ', array_filter([$c['seating'] ?? null, $c['session'] ?? null])) ?: null,
                // اسم النقطة يظهر في قسمها مع العنوان، فلا يتكرر هنا
                __('نقطة الاستلام') => $point ? null : ($c['point'] ?? null), __('السيارة') => $c['car'] ?? null, __('موقع الوقوف') => $c['spot'] ?? null,
                __('العنوان') => $c['address'] ?? null, __('علامة مميزة') => $c['landmark'] ?? null, __('منطقة التوصيل') => $c['zone'] ?? null,
            ]),
            'gift' => ! empty($c['gift']) ? MenuOrdering::giftText($c['gift']) : null, 'notes' => $r->notes,
            'lines' => $lines, 'subtotal' => $subtotal, 'fee' => $fee, 'vat' => $vat, 'total' => (float) $r->total,
            'pricesIncludeVat' => (bool) $est->prices_include_vat,
            'invoiceUrl' => $invoice?->public_token ? StoreDomain::route('invoices.public', $invoice->public_token) : null,
            // الدفع الإلكتروني (TAS-3389): رابط الدفع ما دام مفتوحًا، ووسيلة الدفع بعد تأكيده
            'payUrl' => self::payUrl($r, $state),
            'paidLabel' => $paid = MenuPayments::paidLabel($r),
            // TAS-3397: عبارات الضريبة و«الفاتورة الضريبية» لمنشأة لها رقم ضريبي فقط، وسطر الدفع حسب الوسيلة الفعلية
            'taxed' => (bool) $est->vat_number,
            'payLine' => self::payLine($r, $state, $paid),
        ];
    }

    /** رابط إكمال الدفع ما دام الطلب بانتظار الدفع ورابطه مفتوحًا */
    public static function payUrl(TableRequest $r, string $state): ?string
    {
        return $state === 'unpaid' && ($pay = PayRequest::find($r->pay_request_id)) && $pay->state() === 'open' ? StoreDomain::route('store.lfeen', $pay->token) : null;
    }

    /** حالة الدفع كما يراها الزبون: مدفوع إلكترونيًا بوسيلته، أو بانتظار الدفع، أو في المطعم/عند الاستلام */
    public static function payLine(TableRequest $r, string $state, ?string $paidLabel): string
    {
        return match (true) {
            // أُلغي المدفوع قبل تسليمه (TAS-3398): يُرد المبلغ إلى وسيلة الدفع نفسها
            $paidLabel !== null && $state === 'rejected' => __('أُلغي الطلب ويُرد المبلغ إلى وسيلة الدفع نفسها'),
            $paidLabel !== null => $paidLabel,
            $state === 'unpaid' => __('بانتظار الدفع الإلكتروني'),
            ($state === 'rejected' || $state === 'expired') && $r->pay_request_id && ! $r->paid_at => __('لم يكتمل الدفع'),
            $state === 'paid' => __('مدفوع'),
            $r->service === 'dine_in' => __('يُدفع في المطعم'),
            $r->service === 'delivery' => __('يُدفع عند التوصيل'),
            default => __('يُدفع عند الاستلام'),
        };
    }

    /** ملاحظة أسفل الإيصال: إيصال وليس فاتورة، والفاتورة (الضريبية لمنشأة مسجلة فقط) تصدر عند تسليم الطلب أيًّا كان الدفع (TAS-3398) */
    public static function invoiceNote(bool $taxed, ?string $paidLabel = null, bool $issued = false): string
    {
        return match (true) {
            $issued && $taxed => __('هذا إيصال طلب وليس فاتورة ضريبية. صدرت الفاتورة الضريبية عند تسليم الطلب.'),
            $issued => __('هذا إيصال طلب وليس فاتورة. صدرت الفاتورة عند تسليم الطلب.'),
            $taxed => __('هذا إيصال طلب وليس فاتورة ضريبية. تصدر الفاتورة الضريبية عند تسليم الطلب.'),
            default => __('هذا إيصال طلب وليس فاتورة. تصدر الفاتورة عند تسليم الطلب.'),
        };
    }
}
