<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\User;
use App\Support\Addons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * LFEEN Pay (TAS-2824): رابط دفع جاهز لطلب ينتظر الدفع، يرسله العميل أو المتجر لمن يدفع عنه (قريب أو صديق).
 * الدافع يرى الطلب بصوره وإجماليه ويدفع بلا تسجيل دخول، بالطرق التي يسمح بها التاجر فقط، مرة واحدة.
 * الدفع نفسه رابط /pay/{token} الموحّد (StorePayments::start)، والطلب يبقى بانتظار الدفع ما دام الرابط صالحًا.
 */
class LfeenPay
{
    public const ADDON = 'store_lfeen_pay';

    /** طرق الدفع في روابط LFEEN Pay: البطاقات فقط (مدى وفيزا وماستركارد وApple Pay)، بلا تابي ولا تمارا (اتفاق حسن، BUG-4011) */
    public const METHODS = ['card'];

    /** صلاحية الرابط بالساعات (يختارها التاجر) */
    /** خيارات صلاحية الرابط بالدقائق، وأقصاها 24 ساعة (طلب حسن 05/12، TAS-3097) */
    public const MINUTES = [15, 30, 60, 180, 360, 720, 1440];

    /** وسائل إرسال الرابط من نقطة البيع (TAS-3016): واتساب من الجهاز، ورسالة نصية (من المنصة إن ضُبط مزوّدها)، ورمز QR يمسحه العميل، ونسخ الرابط */
    public const SENDS = ['whatsapp', 'sms', 'qr', 'copy'];

    /** ما يحدث في نقطة البيع بعد نجاح الدفع: نافذة الفاتورة بخيارات الطباعة، أو طباعة الإيصال تلقائيًا، أو تنبيه فقط */
    public const AFTER = ['dialog', 'print', 'notify'];

    /** «يدفع عني شخص آخر» في إتمام الطلب مطفأ حتى يفعّله التاجر (BUG-5244) */
    public const DEFAULTS = ['methods' => self::METHODS, 'minutes' => 1440, 'customer' => false, 'send' => self::SENDS, 'pos_after' => 'dialog'];

    /** @return array<string, string> */
    public static function sendLabels(): array
    {
        return ['whatsapp' => __('واتساب'), 'sms' => __('رسالة نصية'), 'qr' => __('رمز QR على الشاشة'), 'copy' => __('نسخ الرابط')];
    }

    /** @return array<string, string> */
    public static function afterLabels(): array
    {
        return ['dialog' => __('عرض الفاتورة بخيارات الطباعة'), 'print' => __('طباعة الإيصال تلقائيًا'), 'notify' => __('تنبيه فقط')];
    }

    public function __construct(private readonly StorePayments $payments) {}

    /** مدة الصلاحية للعرض */
    public static function minutesLabel(int $m): string
    {
        if ($m < 60) {
            return __(':n دقيقة', ['n' => $m]);
        }
        $h = intdiv($m, 60);

        return match (true) {
            $h === 1 => __('ساعة واحدة'),
            $h <= 10 => __(':n ساعات', ['n' => $h]),
            default => __(':n ساعة', ['n' => $h]),
        };
    }

    /** صلاحية محفوظة إلى إحدى الخيارات: minutes، أو hours القديمة (48 و72 ساعة تصير 24) */
    public static function normalizeMinutes(array $s, int $default): int
    {
        $m = isset($s['minutes']) ? (int) $s['minutes'] : (isset($s['hours']) ? min((int) $s['hours'] * 60, 1440) : $default);

        return in_array($m, self::MINUTES, true) ? $m : $default;
    }

    /** إعداد المتجر: methods (المسموح بها)، وminutes (الصلاحية)، وcustomer (يرسله العميل من طلبه)، وsend وpos_after لنقطة البيع */
    public static function settings(OnlineStore $store): array
    {
        $s = (array) (((array) ($store->payment_settings ?? []))['lfeen_pay'] ?? []) + self::DEFAULTS;
        $s['methods'] = array_values(array_intersect(self::METHODS, (array) $s['methods'])) ?: self::METHODS; // إعداد قديم اختار تابي أو تمارا وحدهما
        $s['minutes'] = self::normalizeMinutes((array) (((array) ($store->payment_settings ?? []))['lfeen_pay'] ?? []), self::DEFAULTS['minutes']);
        unset($s['hours']);
        $s['customer'] = (bool) $s['customer'];
        $s['send'] = array_values(array_intersect(self::SENDS, (array) $s['send'])) ?: self::SENDS;
        $s['pos_after'] = in_array($s['pos_after'], self::AFTER, true) ? $s['pos_after'] : self::DEFAULTS['pos_after'];

        return $s;
    }

    /** الطرق المتاحة الآن في روابط المتجر: ما يسمح به التاجر من الطرق الجاهزة فعلًا @return list<string> */
    public function methods(OnlineStore $store): array
    {
        if (! Addons::storeOn($store, self::ADDON)) {
            return [];
        }

        return array_values(array_intersect(self::settings($store)['methods'], $this->payments->methods($store)));
    }

    public function on(OnlineStore $store): bool
    {
        return $this->methods($store) !== [];
    }

    /**
     * بطاقات رابط نقطة البيع حين تكون إضافة LFEEN Pay للمتجر موقوفة (TAS-4033): إعداده مستقل (TAS-3008)، فيرسل به التاجر أو موظفه
     * رابط الطلب أيضًا، بالبطاقات وحدها كروابط LFEEN Pay (BUG-4011) @return list<string> أنواع البطاقة المسموحة (mada، card، applepay)
     */
    public function posBrands(OnlineStore $store): array
    {
        if ($this->on($store)) {
            return [];
        }

        return array_values(array_intersect(PosPayLinks::CARD_BRANDS, array_column(app(PosPayLinks::class)->options($store), 'key')));
    }

    /** طرق رابط الطلب حسب مرسله: العميل بإعداد LFEEN Pay وحده، والتاجر به أو برابط نقطة البيع @return list<string> */
    public function methodsFor(OnlineStore $store, string $source): array
    {
        return $this->methods($store) ?: ($source !== 'customer' && $this->posBrands($store) ? ['card'] : []);
    }

    /** يستطيع التاجر أو موظفه إرسال رابط دفع للطلب (من «طلب جديد» أو صفحة الطلب) */
    public function forStaff(OnlineStore $store): bool
    {
        return $this->methodsFor($store, 'merchant') !== [];
    }

    /** يستطيع العميل إرسال الرابط من طلبه */
    public function forCustomers(OnlineStore $store): bool
    {
        return $this->on($store) && self::settings($store)['customer'];
    }

    /** شجرة الطرق للدافع (البطاقة البنكية ← مدى / فيزا وماستركارد / Apple Pay، وادفع لاحقًا ← تابي / تمارا) مقصورة على المسموح */
    public function tree(OnlineStore $store, string $source = 'customer'): array
    {
        $allowed = $this->methodsFor($store, $source);
        // رابط نقطة البيع: الطرق الجاهزة ولو أخفاها التاجر من إتمام الطلب، بأنواع البطاقة التي سمح بها
        $pos = $this->methods($store) === [] && $allowed !== [] ? $this->posBrands($store) : null;
        $tree = array_map(fn ($g) => ['children' => array_values(array_filter($g['children'], fn ($c) => in_array($c['method'], $allowed, true)
            && ($pos === null || in_array($c['brand'] ?? null, $pos, true))))] + $g, $this->payments->methodTree($store, $pos === null ? null : $this->payments->configured($store)));

        return array_values(array_filter($tree, fn ($g) => $g['children'] !== []));
    }

    /** الرابط المفتوح للطلب (صالح ولم يُدفع) أو null */
    public static function openFor(OnlineOrder $order): ?PayRequest
    {
        return PayRequest::where('online_order_id', $order->id)->where('status', 'open')->where('expires_at', '>', now())->latest('id')->first();
    }

    /**
     * ينشئ رابط LFEEN Pay للطلب، أو يعيد المفتوح منه (رابط واحد صالح لكل طلب).
     *
     * @throws ValidationException
     */
    public function create(OnlineOrder $order, string $source, ?User $user = null, ?string $message = null): PayRequest
    {
        $store = $order->store;
        if ($this->methodsFor($store, $source) === [] || ($source === 'customer' && ! self::settings($store)['customer'])) {
            throw ValidationException::withMessages(['lfeen_pay' => __('LFEEN Pay غير متاح في هذا المتجر.')]);
        }
        if ($order->status !== 'pending_payment') {
            throw ValidationException::withMessages(['lfeen_pay' => __('هذا الطلب لا ينتظر الدفع.')]);
        }
        if (OnlinePayment::where('online_order_id', $order->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['lfeen_pay' => __('دفعة سابقة لهذا الطلب قيد التأكيد. انتظر نتيجتها قبل محاولة أخرى.')]);
        }

        return DB::transaction(function () use ($order, $store, $source, $user, $message) {
            OnlineOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($open = self::openFor($order)) {
                return $open;
            }

            return PayRequest::create([
                'establishment_id' => $order->establishment_id, 'online_store_id' => $store->id, 'online_order_id' => $order->id,
                'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => $source, 'user_id' => $user?->id,
                'sender_name' => $source === 'merchant' ? $store->title() : $order->customer_name,
                'message' => filled($message) ? mb_substr(trim(strip_tags($message)), 0, 300) : null,
                'expires_at' => now()->addMinutes(self::settings($store)['minutes']),
            ]);
        });
    }

    public static function byToken(string $token): ?PayRequest
    {
        return PayRequest::with('order.items.product.parent', 'order.store.establishment')->where('token', $token)->first();
    }

    /**
     * يبدأ دفع الدافع بالطريقة التي اختارها: تُفحص صلاحية الرابط والطريقة المسموحة، ثم رابط الدفع الموحّد.
     *
     * @throws ValidationException|\App\Payments\GatewayException
     */
    public function start(PayRequest $request, string $method, ?string $brand = null, ?string $ip = null): OnlinePayment
    {
        if ($request->state() !== 'open') {
            throw ValidationException::withMessages(['lfeen_pay' => $this->closedMessage($request)]);
        }
        if ($request->order?->awaitsAddress()) {
            throw ValidationException::withMessages(['address' => __('حدّد عنوان التوصيل أولًا.')]);
        }
        $store = $request->store;
        $pos = $this->methods($store) === [] ? $this->posBrands($store) : null;
        if (! in_array($method, $this->methodsFor($store, (string) $request->source), true) || ($pos !== null && ! in_array($brand ?? $pos[0] ?? null, $pos, true))) {
            throw ValidationException::withMessages(['payment' => __('طريقة الدفع غير متاحة الآن.')]);
        }

        return $this->payments->start($request->order, $method, $pos === null ? $brand : ($brand ?? $pos[0]), $ip, $pos !== null);
    }

    public function cancel(PayRequest $request): void
    {
        if ($request->state() === 'open') {
            $request->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        }
    }

    /** رسالة الرابط غير الصالح للدافع */
    public function closedMessage(PayRequest $request): string
    {
        return match ($request->state()) {
            'paid' => __('دُفع هذا الطلب، شكرًا لك.'),
            'expired' => __('انتهت صلاحية رابط الدفع. اطلب من المرسل رابطًا جديدًا.'),
            default => __('أُلغي رابط الدفع.'),
        };
    }

    /** تأكد الدفع: روابط الطلب المفتوحة تصير مدفوعة (من StorePayments::apply داخل معاملته) */
    public static function paid(OnlineOrder $order): void
    {
        PayRequest::where('online_order_id', $order->id)->where('status', 'open')->update(['status' => 'paid', 'paid_at' => now()]);
    }

    /** أُغلق الطلب بلا دفع: الروابط المفتوحة تُغلق (منتهية إن انتهت صلاحيتها، وإلا ملغاة) */
    public static function closed(OnlineOrder $order): void
    {
        PayRequest::where('online_order_id', $order->id)->where('status', 'open')->where('expires_at', '<=', now())->update(['status' => 'expired']);
        PayRequest::where('online_order_id', $order->id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    }
}
