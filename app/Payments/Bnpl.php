<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * مزودو «اشترِ الآن وادفع لاحقًا» (تابي، وتمارا، وMISpay، وNEO، TAS-3613): جلسة دفع يُحوَّل إليها العميل، ثم التحقق من الخادم والاعتماد بعد رجوعه، والاسترداد.
 * بلا مفاتيح في البيئة المحلية أو الاختبارات يعمل المحاكي (BnplSimulator) بدل الاتصال الخارجي.
 * مزود جديد = كلاس هنا وسطر في PROVIDERS وNAMES، وكل ما يعرض الطرق أو يسترد أو يوقف يقرأ القائمة من keys().
 */
abstract class Bnpl
{
    public const PROVIDERS = ['tabby' => Tabby::class, 'tamara' => Tamara::class, 'mispay' => Mispay::class, 'neo' => Neo::class];

    public const NAMES = ['tabby' => 'تابي', 'tamara' => 'تمارا', 'mispay' => 'MISpay', 'neo' => 'NEO'];

    /** عدد الدفعات المعلن لكل مزود، والغائب لم يعلنه المزود رسميًا فلا يُذكر للعميل */
    public const INSTALMENTS = ['tabby' => 4, 'tamara' => 3];

    /** الأسماء اللاتينية (روابط الدفع في الواجهة البرمجية) */
    public const LATIN = ['tabby' => 'Tabby', 'tamara' => 'Tamara', 'mispay' => 'MISpay', 'neo' => 'NEO'];

    /** مزودون يبدؤون موقوفين بحساب المنصة حتى تُدخل المنصة مفاتيحها وتشغّلهم، فلا يظهر زر بلا حساب (TAS-3613) */
    public const OFF_BY_DEFAULT = ['mispay', 'neo'];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::PROVIDERS);
    }

    public static function is(?string $provider): bool
    {
        return $provider !== null && isset(self::PROVIDERS[$provider]);
    }

    /** حقول الحساب السرية (تُحفظ مشفّرة، والفارغ يُبقي المحفوظ) @return list<string> */
    public static function secrets(): array
    {
        return array_values(array_diff(static::fields(), static::plain()));
    }

    /** حقول الحساب الظاهرة (معرّفات ومفاتيح عامة) @return list<string> */
    public static function plain(): array
    {
        return [];
    }

    /** يولّد المتجر سرًّا لإشعارات حسابه الخاص (تابي في ترويسة، وNEO في الرابط) */
    public static function ownWebhookSecret(): bool
    {
        return false;
    }

    /** رابط الإشعارات كما يُسجَّل لدى المزود (NEO يحمل السر في الرابط نفسه) */
    public static function hookUrl(string $url, ?string $secret): string
    {
        return $url;
    }

    /** ما يعرّف الدفعة في الإشعار: [العمود في online_payments، القيمة]، أو null */
    public static function notified(\Illuminate\Http\Request $request): ?array
    {
        $id = (string) $request->input('id');

        return $id !== '' ? ['gateway_id', $id] : null;
    }

    /** الإشعار عن استرداد تم من لوحة المزود، فيُطابق المسترد مع المسجّل */
    public static function refundNotice(\Illuminate\Http\Request $request): bool
    {
        return false;
    }

    /** يفحص المزود أهلية العميل قبل الدفع (تابي وتمارا) */
    public static function prescreens(): bool
    {
        return false;
    }

    /** @param  array{secret_key?:string, token?:string, merchant_code?:string, live?:bool}  $creds */
    /** الإنتاج دائمًا (طلب حسن 05/12)، إلا sandbox=true حين تثبّت المنصة بيئة التجربة لمتجر (StorePayments::sandbox) */
    public function __construct(protected array $creds = [])
    {
        $this->creds['live'] = empty($creds['sandbox']) && ! config('platform.sandbox'); // بيئة التجربة: التجربة دائمًا
        foreach (['token', 'secret_key', 'notification_key'] as $k) {
            if (is_string($this->creds[$k] ?? null)) {
                $this->creds[$k] = self::cleanKey($this->creds[$k]);
            }
        }
    }

    /** المفتاح كما يقبله المزود: بلا مسافات ولا أسطر داخله ولا بادئة «Bearer» نُسخت معه من لوحة المزود */
    public static function cleanKey(string $key): string
    {
        return (string) preg_replace('/\s+/u', '', preg_replace('/^\s*bearer\s+/i', '', $key));
    }

    public static function make(string $provider, array $creds): self
    {
        $class = self::PROVIDERS[$provider] ?? throw new \InvalidArgumentException($provider);

        return new $class($creds);
    }

    abstract public function key(): string;

    /** المفاتيح الإلزامية للحساب @return list<string> */
    abstract public static function fields(): array;

    /**
     * ينشئ جلسة الدفع → [رقم الجلسة أو الطلب لدى المزود، رابط صفحة الدفع]
     *
     * @param  array{name:string, phone:string, email:?string, city:?string, address:?string, items:list<array{name:string, sku:string, quantity:float, price:float}>, success:string, cancel:string, failure:string, notify:string}  $order
     *
     * @throws GatewayException
     */
    abstract public function start(OnlinePayment $p, array $order): array;

    /**
     * بعد رجوع العميل أو الإشعار: يسأل المزود عن الحالة ويعتمد الدفعة ويحصّلها.
     *
     * @return array{status:string, id:?string, message:?string, amount:?float}  status = paid | pending | failed
     */
    abstract public function confirm(OnlinePayment $p, ?string $id = null): array;

    abstract public function refund(OnlinePayment $p, float $amount, string $reason): bool;

    /** فحص الأهلية قبل الدفع (TAS-3070): غير المؤهل تظهر له الطريقة معطّلة. الافتراضي مؤهل */
    public function eligible(float $amount, ?string $phone, string $currency = 'SAR'): bool
    {
        return true;
    }

    /** سبب عدم إتاحة الطريقة لهذا العميل بهذا المبلغ، أو null إن كان مؤهلًا (تابي تُرجع سبب الرفض الرسمي) */
    public function rejection(float $amount, ?string $phone, string $currency = 'SAR'): ?string
    {
        return $this->eligible($amount, $phone, $currency) ? null : __(':provider غير متاحة لهذا الرقم الآن. اختر طريقة دفع أخرى.', ['provider' => __(self::NAMES[$this->key()])]);
    }

    /** المبلغ المسترد لدى المزود (يشمل ما استُرد من لوحته)، أو null إن تعذّر السؤال أو لم يدعمه المزود */
    public function refunded(OnlinePayment $p): ?float
    {
        return null;
    }

    /**
     * «تحقق من المفاتيح» للحساب الخاص (TAS-3011): يسأل المزود بالمفاتيح، ويسجّل رابط الإشعارات حين يتطلب المزود تسجيله.
     *
     * @return array{ok:bool, message:?string, webhook_id?:?string}
     */
    abstract public function check(string $webhookUrl, ?string $webhookSecret): array;

    /** يتحقق من إشعار وصل إلى رابط المتجر الخاص: السر المسجّل أو التوقيع حسب المزود */
    abstract public function authentic(\Illuminate\Http\Request $request): bool;

    /** إشعار حساب المنصة: يُرفض غير الموثّق متى أمكن توثيقه، وإلا فهو تنبيه فقط والحالة تُسأل من المزود */
    public function platformAuthentic(\Illuminate\Http\Request $request): bool
    {
        return true;
    }

    public function simulated(): bool
    {
        return ! empty($this->creds['simulate']) // المنشأة التجريبية (TAS-3043) على أي خادم
            || (app()->environment('local', 'testing') || config('platform.sandbox')) && collect(static::fields())->every(fn ($f) => blank($this->creds[$f] ?? null));
    }

    public function configured(): bool
    {
        return $this->simulated() || collect(static::fields())->every(fn ($f) => filled($this->creds[$f] ?? null));
    }

    protected function http(string $token): PendingRequest
    {
        $client = Http::withToken($token)->acceptJson()->asJson()->timeout(30)->connectTimeout(10);

        return $this->simulated() ? $client->stub([fn ($request) => app(BnplSimulator::class)->handle($request)]) : $client;
    }

    protected static function money(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    /** الجوال بالصيغة الدولية بلا + (9665xxxxxxxx) */
    protected static function intlPhone(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone);

        return str_starts_with($d, '05') ? '966'.substr($d, 1) : $d;
    }
}
