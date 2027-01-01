<?php

namespace App\Wallet;

use App\Http\Controllers\TableMenuController;
use App\Jobs\RefreshWalletPass;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\WalletPass;
use App\Support\Barcode;
use App\Support\BranchBrand;
use App\Support\MenuReceipt;
use App\Support\StoreDomain;

/**
 * بطاقة الطلب في محفظة الجوال بدل البيجر (TAS-3936): يضيفها الزبون من رمز الفاتورة أو من إيصال المنيو،
 * فتعرض رقم طلبه وحالته، وحين يجهز يصله إشعار على شاشة القفل (Apple: changeMessage لحقل الحالة، Google: رسالة TEXT_AND_NOTIFY).
 * المصدر طلب نقطة البيع (restaurant_order_id) أو طلب المنيو (table_request_id)، وwallet_passes.state آخر حالة وصلت الأجهزة.
 */
class OrderPass
{
    /** الحالات التي تنتهي بها البطاقة فتنتقل إلى «البطاقات المنتهية» */
    public const DONE = ['done', 'paid', 'rejected', 'expired'];

    /** مفاتيح المحفظة مضبوطة (بلا استعلام)، فلا يُبحث عن بطاقات طلب في المنشآت ولا الاختبارات التي لا محفظة لها */
    public static function configured(): bool
    {
        return ApplePass::enabled() || GoogleWallet::enabled();
    }

    /** يعرض التاجر بطاقة الطلب لزبائنه (establishments.settings.order_pager، مفعّل افتراضيًا) */
    public static function on(Establishment $est): bool
    {
        return self::configured() && ($est->settings['order_pager'] ?? true);
    }

    /** الطلب المحلي بلا خدمة طاولات: يجلس الزبون ويستلم طلبه بنفسه من الكاونتر (establishments.settings.dine_in_pickup) */
    public static function selfPickup(?Establishment $est): bool
    {
        return (bool) ($est?->settings['dine_in_pickup'] ?? false);
    }

    /** حالة طلب نقطة البيع كما يراها الزبون: [المفتاح، العنوان] */
    public static function orderState(RestaurantOrder $o): array
    {
        if ($o->status === 'cancelled') {
            return ['rejected', __('أُلغي الطلب')];
        }
        $statuses = $o->tickets->reject(fn (KitchenTicket $t) => $t->isVoidSlip() || $t->status === KitchenTicket::CANCELLED)->pluck('status');
        if ($statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === 'served') || ($statuses->isEmpty() && $o->status === 'paid')) {
            return ['done', __('سُلّم الطلب')];
        }
        if ($statuses->isNotEmpty() && $statuses->every(fn ($s) => in_array($s, ['ready', 'served'], true))) {
            return ['ready', self::readyLabel($o->service, self::selfPickup($o->branch?->establishment))];
        }

        return $o->held && $o->release_at?->isFuture() ? ['held', __('مؤكد ومجدول')] : ['accepted', __('قيد التحضير')];
    }

    /** نص «جاهز» حسب نوع الطلب، والمحلي بلا خدمة طاولات يستلمه الزبون بنفسه */
    public static function readyLabel(?string $service, bool $selfPickup = false): string
    {
        return match (true) {
            $service === 'delivery' => __('جاهز وفي الطريق إليك'), $service === 'dine_in' && ! $selfPickup => __('جاهز ويُقدَّم إليك'), default => __('جاهز للاستلام'),
        };
    }

    /** صفحة متابعة الطلب: إيصال المنيو لطلب المنيو، وصفحة البطاقة لطلب نقطة البيع */
    public static function url(WalletPass $pass): string
    {
        $r = $pass->tableRequest;

        return $r ? StoreDomain::route('branch.menu.receipt', [$r->branch->menuKey(), $r->public_id], true, $pass->establishment)
            : StoreDomain::route('wallet.member', $pass->serial, true, $pass->establishment);
    }

    /** محتوى بطاقة الطلب (WalletPass::content) */
    public static function content(WalletPass $pass): array
    {
        if ($r = $pass->tableRequest) {
            [$state, $label] = MenuReceipt::state($r, TableMenuController::ready($r));
            [$order, $branch, $service] = [$r->restaurantOrder, $r->branch, $r->service ?: 'dine_in'];
            $ref = MenuReceipt::ref($r);
        } else {
            $order = $pass->restaurantOrder->loadMissing('tickets', 'branch.establishment');
            [$state, $label] = self::orderState($order);
            [$branch, $service, $ref] = [$order->branch, $order->service, null];
        }
        $est = $pass->establishment;

        return [
            'kind' => 'order', 'title' => __('طلبك'), 'store' => $branch ? BranchBrand::name($branch, $est) : ($est->brand_name ?: $est->name),
            'holder' => null, 'code' => (string) ($order?->number ?? $ref), 'display_code' => $order?->number ? '#'.$order->number : (string) $ref,
            'number' => $order?->number, 'balance' => null, 'points' => null, 'points_value' => null,
            'expires' => null, 'voided' => in_array($state, self::DONE, true), 'state' => $state, 'status' => $label, 'message' => null,
            'service' => RestaurantOrder::serviceName($service), 'branch' => $branch?->name, 'branch_model' => $branch,
            'place' => $order?->seatName(), 'placed' => ($order ?? $pass->tableRequest)?->created_at, 'url' => self::url($pass), 'barcode' => 'none',
        ];
    }

    /** نص إشعار الجاهزية (Google، وفي Apple يظهر من changeMessage) */
    public static function notice(array $c): string
    {
        return $c['number'] ? __('طلبك رقم :n: :state', ['n' => $c['number'], 'state' => $c['status']]) : $c['status'];
    }

    /** بعد تغيّر حالة الطلب أو تذكرته أو طلب المنيو: تُحدَّث بطاقات الطلب التي تغيّرت حالتها فقط، وإشعار عند «جاهز» */
    public static function sync(?int $orderId = null, ?int $requestId = null): void
    {
        if (! self::configured() || (! $orderId && ! $requestId)) {
            return;
        }
        $passes = WalletPass::query()->where('kind', 'order')->where(function ($q) use ($orderId, $requestId) {
            if ($orderId) {
                $q->where('restaurant_order_id', $orderId)->orWhereIn('table_request_id', TableRequest::query()->select('id')->where('restaurant_order_id', $orderId));
            }
            if ($requestId) {
                $q->orWhere('table_request_id', $requestId);
            }
        })->get();
        foreach ($passes as $pass) {
            $c = $pass->content();
            if ($pass->state === $c['state']) {
                continue;
            }
            $pass->forceFill(['state' => $c['state']])->saveQuietly();
            RefreshWalletPass::dispatch($pass->id, $c['state'] === 'ready' ? self::notice($c) : null)->afterCommit();
        }
    }

    /** بطاقة الطلب (تُنشأ أول مرة) بحالتها الحالية، فلا يُرسل تحديث لحالة يعرفها الجهاز */
    public static function issue(RestaurantOrder|TableRequest $source): WalletPass
    {
        $pass = WalletPass::for($source);
        if ($pass->state === null) {
            $pass->forceFill(['state' => $pass->content()['state']])->saveQuietly();
        }

        return $pass;
    }

    /**
     * رمز «نادِني حين يجهز طلبي» في الفاتورة الحرارية: لطلب مطعم لم يُسلَّم بعد (السفري والاستلام والمحلي المدفوع مقدمًا)،
     * إن فعّل التاجر بطاقة الطلب. null = لا شيء يُطبع.
     *
     * @return array{number: int, qr: string}|null
     */
    public static function receipt(Invoice $invoice): ?array
    {
        if (! $invoice->restaurant_order_id || $invoice->kind !== 'sale' || ! self::configured()) {
            return null;
        }

        return $invoice->restaurantOrder ? self::slip($invoice->restaurantOrder) : null;
    }

    /**
     * رمز بطاقة الطلب لطلب نقطة البيع ما دام لم يُسلَّم: في الفاتورة، وفي «الحساب» قبل الدفع، وفي قسيمة «رمز التنبيه»
     * للطلب الذي يُدفع عند الاستلام أو بعد الأكل (السفري والمحلي بلا خدمة طاولات). null = لا يُطبع.
     *
     * @return array{number: int, qr: string}|null
     */
    public static function slip(RestaurantOrder $order): ?array
    {
        $order->loadMissing('tickets', 'branch.establishment');
        $est = $order->branch?->establishment;
        if (! $est || ! self::on($est) || in_array(self::orderState($order)[0], self::DONE, true)) {
            return null;
        }
        $pass = self::issue($order);

        return ['number' => $order->number, 'qr' => Barcode::qrDataUri($pass->publicUrl(), 160)];
    }

    /**
     * وجه بطاقة Apple: الشعار واسم المتجر في سطر (logo.png)، ورقم الطلب مقابلهما، والحالة كبيرة (تغيّرها يُظهر الإشعار)،
     * ونوع الطلب والفرع ووقت الطلب، وفي الخلف رابط المتابعة
     */
    public static function appleFields(array $c): array
    {
        $status = ['key' => 'status', 'label' => __('الحالة'), 'value' => $c['status'],
            'changeMessage' => $c['number'] ? __('طلبك رقم :n: %@', ['n' => $c['number']]) : '%@'];

        return [
            [['key' => 'number', 'label' => $c['number'] ? __('رقم الطلب') : __('مرجع الطلب'), 'value' => $c['display_code'], 'textAlignment' => 'PKTextAlignmentRight']],
            [$status],
            array_values(array_filter([
                ['key' => 'service', 'label' => __('نوع الطلب'), 'value' => $c['place'] ?: $c['service']],
                $c['branch'] ? ['key' => 'branch', 'label' => __('الفرع'), 'value' => $c['branch']] : null,
            ])),
            array_values(array_filter([
                $c['placed'] ? ['key' => 'placed', 'label' => __('وقت الطلب'), 'value' => $c['placed']->toIso8601String(), 'dateStyle' => 'PKDateStyleNone', 'timeStyle' => 'PKDateStyleShort'] : null,
            ])),
            [
                ['key' => 'how', 'label' => __('طريقة الاستخدام'), 'value' => __('أبقِ البطاقة في محفظتك، وسيصلك إشعار على شاشة القفل حين يجهز طلبك. لا حاجة لجهاز النداء.')],
                ['key' => 'link', 'label' => __('متابعة الطلب'), 'value' => $c['url'], 'attributedValue' => '<a href="'.e($c['url']).'">'.e(__('عرض حالة الطلب')).'</a>'],
            ],
        ];
    }
}
