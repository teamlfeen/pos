<?php

namespace App\Http\Controllers;

use App\Models\AddonEvent;
use App\Models\OnlineStore;
use App\Models\PaymentCard;
use App\Models\ShippingCarrier;
use App\Payments\Billing;
use App\Payments\Bnpl;
use App\Platform\PaymentEnv;
use App\Platform\PosControls;
use App\Services\LfeenPay;
use App\Services\MenuPayments;
use App\Services\PosPayLinks;
use App\Services\StoreApproval;
use App\Services\StorePayments;
use App\Shipping\Carriers;
use App\Shipping\PlatformTorod;
use App\Shipping\ShippingException;
use App\Shipping\Torod;
use App\Support\AddonPolicy;
use App\Support\Addons;
use App\Support\SaudiCities;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** متجر إضافات المتجر الإلكتروني (TAS-2741): تفعيل إضافات كل متجر، وشركات الشحن ببيانات اعتمادها وأسعارها */
class StoreAddonController extends Controller
{
    public function index(Request $request, OnlineStore $store): View
    {
        return $this->page($request, $store, 'addons');
    }

    /** الدفع الإلكتروني للمتجر (TAS-2954): صفحته في قسم المتجر بعد أن كانت أسفل الإضافات */
    public function payments(Request $request, OnlineStore $store): View
    {
        return $this->page($request, $store, 'payments');
    }

    /** صفحة الدفع في المتجر، أو «الدفع الإلكتروني» المستقلة في الإعدادات (standalone، TAS-3233) */
    public function paymentsPage(Request $request, OnlineStore $store, bool $standalone): View
    {
        return $this->page($request, $store, 'payments', $standalone);
    }

    /** الشحن والتوصيل صفحة واحدة للمنشأة (TAS-3760): رابط شحن المتجر يحوّل إليها، و#zones إلى مناطق المتجر */
    public function shipping(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);

        return redirect()->route($request->query('tab') === 'zones' ? 'shipping.zones' : 'shipping.index', ['store' => $store->public_id], 301);
    }

    /** صفحات المتجر الثلاث من قالب واحد: part = addons|payments|shipping */
    private function page(Request $request, OnlineStore $store, string $part, bool $standalone = false): View
    {
        $this->own($request, $store);
        $est = $store->establishment;

        return view('online-store-addons', [
            'part' => $part,
            'standalone' => $standalone,
            'store' => $store,
            'est' => $est,
            'enabled' => Addons::storeEnabled($store),
            'chosen' => $store->addons ?? Addons::STORE_DEFAULT,
            'carriers' => $store->shippingCarriers()->get(),
            'isOwner' => $request->user()->isOwner(),
            'methods' => app(Billing::class)->methods(),
            'hasCard' => PaymentCard::query()->where('establishment_id', $est->id)->exists(),
            'payments' => app(StorePayments::class),
            'reviews' => $store->paymentReviews()->latest('id')->limit(10)->get(),
        ]);
    }

    public function toggle(Request $request, OnlineStore $store, string $key): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless(isset(Addons::STORE[$key]), 404);
        $on = $request->boolean('on');
        $name = __(Addons::name($key));
        if ($on && ($error = self::cannotEnable($store, $key))) {
            return back()->with('error', $error);
        }
        self::setAddon($store, $key, $on);

        return back()->with('status', $on ? __('فُعّلت «:name» في :store.', ['name' => $name, 'store' => $store->name]) : __('أُوقفت «:name» في :store.', ['name' => $name, 'store' => $store->name]));
    }

    /** سبب منع تفعيل الإضافة: سياسة المنصة (TAS-3074)، أو قريبًا، أو مدفوعة بلا اشتراك. null = يُسمح */
    public static function cannotEnable(OnlineStore $store, string $key): ?string
    {
        $name = __(Addons::name($key));

        return match (true) {
            ! AddonPolicy::offered($store->establishment, $key) => __('«:name» غير متاحة لمنشأتك الآن.', ['name' => $name]),
            ! Addons::STORE[$key][4] => __('«:name» قريبًا.', ['name' => $name]),
            Addons::isPaid($key) && ! Addons::subscribed($store->establishment, $key) => __('«:name» إضافة مدفوعة: اشترك فيها أولًا.', ['name' => $name]),
            default => null,
        };
    }

    public static function setAddon(OnlineStore $store, string $key, bool $on): void
    {
        $list = $store->addons ?? Addons::STORE_DEFAULT;
        if ($key === StoreApproval::CARD_ADDON) {
            // إيقاف التاجر للبطاقات يبقى بعد أي تفعيل تلقائي باعتماد التوثيق (TAS-3772)، وتشغيله يرفع العلامة
            $card = (array) (((array) ($store->payment_settings ?? []))['card'] ?? []);
            if ($on === ! empty($card['merchant_off'])) {
                $store->update(['payment_settings' => ['card' => $on ? array_diff_key($card, ['merchant_off' => 1]) : ['merchant_off' => true] + $card] + (array) ($store->payment_settings ?? [])]);
            }
        }
        if (in_array($key, $list, true) === $on) {
            return;
        }
        $store->update(['addons' => $on ? array_values(array_unique([...$list, $key])) : array_values(array_diff($list, [$key]))]);
        AddonEvent::log($store->establishment_id, $key, $on ? 'activated' : 'deactivated', ['note' => $store->name]);
    }

    /**
     * شركة شحن للمتجر (TAS-3388): الشركة الفعلية فقط، وطريقة الربط (حساب المتجر لديها، أو عبر حساب المنصة بلا عقد،
     * والمزود الوسيط يُختار خلف الكواليس)، والسعر (الفعلي + هامش، أو جدول ثابت)، ومدن التغطية.
     * الربط السابق («كل شركات الشحن المتاحة» وحساب المتجر لدى طرود) يُعدَّل ولا يُضاف جديدًا.
     */
    public function saveCarrier(Request $request, OnlineStore $store, ?ShippingCarrier $carrier = null): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($carrier && $carrier->online_store_id !== $store->id, 404);
        $code = $carrier?->code ?? (string) $request->input('code');
        $sabeel = $code === PlatformTorod::CODE;
        $via = isset(Carriers::MATCH[$code]) && $request->input('settings.via') === 'platform' ? 'platform' : 'own';
        if ($via === 'platform' && ! Carriers::platformReady($code) && ! $carrier?->viaPlatform()) {
            return back()->with('error', __('الشحن عبر حساب المنصة غير متاح الآن — اختر «حسابي لدى الشركة» أو تواصل مع دعم المنصة.'));
        }
        $live = $sabeel || ($via === 'platform' && $request->input('settings.pricing', 'live') === 'live');
        $data = $request->validate([
            'code' => [$carrier ? 'exclude' : 'required', Rule::in(array_keys(Carriers::companies())), Rule::unique('shipping_carriers', 'code')->where('online_store_id', $store->id)],
            'label' => ['nullable', 'string', 'max:80'],
            'base_fee' => [$live ? 'nullable' : 'required', 'numeric', 'min:0', 'max:10000'],
            'base_weight' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'per_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'item_weight' => ['nullable', 'numeric', 'min:0.001', 'max:1000'],
            'free_over' => ['nullable', 'numeric', 'min:0'],
            'eta' => ['nullable', 'string', 'max:40'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:255'],
            'settings.via' => ['nullable', Rule::in(['own', 'platform'])],
            'settings.pricing' => ['nullable', Rule::in(['live', 'fixed'])],
            'settings.courier' => ['nullable', Rule::in(array_keys(Torod::COURIER))],
            'settings.type' => ['nullable', Rule::in(array_keys(Torod::TYPES))],
            'settings.margin' => ['nullable', 'numeric', 'min:-1000', 'max:1000'],
            'cities' => ['nullable', 'array', 'max:100'],
            'cities.*' => ['string', 'distinct', Rule::in(array_keys(SaudiCities::LIST))],
        ], ['code.unique' => __('الشركة مضافة لهذا المتجر — عدّلها من القائمة.'), 'code.in' => __('اختر شركة الشحن من القائمة.')]);
        // الحقول السرية الفارغة عند التعديل تُبقي القيمة المحفوظة، وعبر المنصة لا مفاتيح للمتجر
        $creds = $carrier?->credentials ?? [];
        foreach ($via === 'own' ? array_keys(Carriers::LIST[$code][2]) : [] as $k) {
            $v = trim((string) ($data['credentials'][$k] ?? ''));
            if ($v !== '') {
                $creds[$k] = $v;
            }
        }
        $keep = array_intersect_key($carrier?->settings ?? [], ['warehouses' => 1, 'partners' => 1, 'checked_at' => 1, 'platform_stopped' => 1]);
        $cities = array_values(array_intersect(array_keys(SaudiCities::LIST), $data['cities'] ?? []));
        $settings = match (true) {
            // «كل شركات الشحن المتاحة» (ربط سابق): هامش المتجر على سعر الشركة ونوع الشحنة
            $sabeel => ['margin' => round((float) ($data['settings']['margin'] ?? 0), 2), 'type' => $data['settings']['type'] ?? 'normal'],
            $code === 'torod' => ['courier' => $data['settings']['courier'] ?? 'cheapest', 'type' => $data['settings']['type'] ?? 'normal'],
            $via === 'platform' => ['via' => 'platform', 'pricing' => $live ? 'live' : 'fixed', 'margin' => round((float) ($data['settings']['margin'] ?? 0), 2), 'type' => $data['settings']['type'] ?? 'normal'],
            default => ['via' => 'own'] + array_diff_key($carrier?->settings ?? [], ['via' => 1, 'pricing' => 1, 'margin' => 1, 'cities' => 1]),
        } + ['cities' => $cities] + $keep;
        $data = [
            'label' => $data['label'] ?? null,
            'base_fee' => (float) ($data['base_fee'] ?? 0),
            'base_weight' => (float) ($data['base_weight'] ?? 1),
            'per_kg' => (float) ($data['per_kg'] ?? 0),
            'item_weight' => (float) ($data['item_weight'] ?? 0.5),
            'free_over' => $data['free_over'] ?? null,
            'eta' => $data['eta'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0),
            'credentials' => $creds ?: null,
            'settings' => $settings,
            'test_mode' => ! $sabeel && $via === 'own' && $request->boolean('test_mode'),
            'is_active' => $request->boolean('is_active'),
        ];
        $carrier
            ? $carrier->update($data)
            : $store->shippingCarriers()->create($data + ['establishment_id' => $store->establishment_id, 'code' => $code]);

        return redirect()->route('shipping.index', ['store' => $store->public_id])->with('status', $via === 'platform' && ! $carrier
            ? __('أُضيفت :name عبر حساب المنصة: تُخصم تكلفة كل شحنة من محفظة مدفوعاتك.', ['name' => $data['label'] ?: __(Carriers::name($code))]) : __('تم حفظ شركة الشحن.'));
    }

    /** فحص ربط الشركة بمفاتيحها (طرود: الدخول وقائمة المدن) */
    public function checkCarrier(Request $request, OnlineStore $store, ShippingCarrier $carrier): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($carrier->online_store_id !== $store->id, 404);
        $driver = Carriers::driver($carrier);
        abort_unless($driver instanceof Torod, 404);
        try {
            $res = $driver->check();
        } catch (ShippingException|ConnectionException $e) {
            return back()->with('error', $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بشركة الشحن — حاول بعد قليل.'));
        }

        return back()->with('status', __('الربط مع :name يعمل: :p شركة شحن و:n مدينة متاحة.', ['name' => $carrier->displayName(), 'p' => $res['partners'], 'n' => $res['cities']]));
    }

    public function deleteCarrier(Request $request, OnlineStore $store, ShippingCarrier $carrier): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($carrier->online_store_id !== $store->id, 404);
        if ($store->orders()->where('shipping_carrier_id', $carrier->id)->whereIn('status', ['new', 'accepted', 'ready', 'out_for_delivery'])->exists()) {
            return back()->with('error', __('للشركة طلبات مفتوحة — أوقفها بدل الحذف حتى تكتمل.'));
        }
        $carrier->delete();

        return back()->with('status', __('حُذفت شركة الشحن.'));
    }

    /**
     * إعداد طريقة دفع إلكتروني في المتجر (TAS-2771): تشغيلها، ووضعها (حساب المنصة أو حساب المتجر الخاص)، ومفاتيح الحساب الخاص.
     * الحقول السرية الفارغة تُبقي القيمة المحفوظة.
     */
    /** تشغيل وسيلة من البطاقات (مدى، فيزا وماستركارد، Apple Pay) أو إيقافها وحدها (TAS-3772)، ويبقى الإيقاف بعد أي تفعيل تلقائي */
    public function saveBrand(Request $request, OnlineStore $store, string $brand): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless(isset(StorePayments::CARD_BRANDS[$brand]), 404);
        $on = $request->boolean('on');
        $off = StorePayments::brandsOff($store);
        $off = $on ? array_values(array_diff($off, [$brand])) : array_values(array_unique([...$off, $brand]));
        if (count($off) === count(StorePayments::CARD_BRANDS)) {
            return back()->with('error', __('أبقِ وسيلة واحدة على الأقل، أو أوقف البطاقات كلها.'));
        }
        $card = (array) (((array) ($store->payment_settings ?? []))['card'] ?? []);
        $store->update(['payment_settings' => ['card' => ['brands_off' => $off] + $card] + (array) ($store->payment_settings ?? [])]);
        $name = __(StorePayments::CARD_BRANDS[$brand]);

        return back()->with('status', $on ? __('شُغّلت «:name».', ['name' => $name]) : __('أُوقفت «:name».', ['name' => $name]));
    }

    public function savePayment(Request $request, OnlineStore $store, string $method): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless(isset(StorePayments::METHODS[$method]), 404);
        abort_unless($request->user()->isOwner(), 403);
        [$secrets, $plain] = $method === 'card' ? [['token', 'webhook_secret'], ['entities.mada', 'entities.card', 'entities.applepay']]
            : [Bnpl::PROVIDERS[$method]::secrets(), Bnpl::PROVIDERS[$method]::plain()];
        $data = $request->validate(['mode' => ['required', Rule::in(['platform', 'own'])]]
            + collect([...$secrets, ...$plain])->mapWithKeys(fn ($k) => [$k => ['nullable', 'string', in_array($k, $secrets, true) ? 'max:4096' : 'max:600']])->all()); // رمز تمارا (JWT) يتجاوز 600 حرف
        $old = StorePayments::setting($store, $method);
        $new = ['on' => $request->boolean('on'), 'mode' => $data['mode'], 'live' => ! PaymentEnv::choosable($store->establishment) || $request->boolean('live')]; // الاختيار لحساب تجريبي أُتيحت له البيئتان فقط
        foreach ($plain as $k) {
            data_set($new, $k, trim((string) data_get($data, $k)) ?: null);
        }
        foreach ($secrets as $k) {
            $new[$k] = trim((string) ($data[$k] ?? '')) ?: ($old[$k] ?? null);
        }
        if ($method !== 'card' && Bnpl::PROVIDERS[$method]::ownWebhookSecret() && $new['mode'] === 'own') {
            // سرّ يرسله المزود مع كل إشعار إلى رابط المتجر (TAS-3011): تابي في ترويسة تُسجَّل عند «تحقق من المفاتيح»، وNEO في الرابط نفسه
            $new['webhook_secret'] = $old['webhook_secret'] ?? Str::random(48);
            $new['webhook_id'] = $old['webhook_id'] ?? null;
        }
        if ($method === 'tamara') {
            $new['webhook_id'] = $old['webhook_id'] ?? null; // رابط الإشعارات المسجّل لدى تمارا (TAS-3070)
        }
        // تغيير المفاتيح أو البيئة يُسقط نتيجة التحقق السابقة
        $keys = fn (array $v) => collect([...$secrets, ...$plain, 'live', 'mode'])->map(fn ($k) => data_get($v, $k))->all();
        if ($method !== 'card' && $keys($new) === $keys($old)) {
            $new['checked'] = $old['checked'] ?? null;
        }
        if ($new['mode'] === 'own' && $new['on']) {
            $missing = $method === 'card' ? (blank($new['token']) || ! array_filter((array) ($new['entities'] ?? []))) : collect(Bnpl::PROVIDERS[$method]::fields())->contains(fn ($f) => blank($new[$f] ?? null));
            if ($missing) {
                return back()->withErrors(['mode' => __('أكمل بيانات حسابك لدى :provider، أو اختر «حساب المنصة».', ['provider' => __(StorePayments::METHODS[$method][0])])])->withInput();
            }
        }
        // التفعيل التلقائي والوسائل الموقوفة لا يمسها حفظ الإعداد (TAS-3772)
        $new += array_intersect_key($old, array_flip(['auto_at', 'brands_off', 'merchant_off']));
        $store->update(['payment_settings' => [$method => $new] + (array) ($store->payment_settings ?? [])]);

        return redirect()->to($this->payPage($store))->with('status', __('تم حفظ إعداد «:name».', ['name' => __(StorePayments::METHODS[$method][0])]));
    }

    /** «تحقق من المفاتيح» لحساب تابي أو تمارا الخاص (TAS-3011): يسأل المزود، ويسجّل رابط إشعارات المتجر لدى تابي */
    public function checkPayment(Request $request, OnlineStore $store, string $method): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless($request->user()->isOwner(), 403);
        $s = StorePayments::setting($store, $method);
        $back = redirect()->to($this->payPage($store));
        if (($s['mode'] ?? 'platform') !== 'own') {
            return $back->with('error', __('التحقق للحساب الخاص فقط.'));
        }
        $provider = Bnpl::make($method, ['sandbox' => StorePayments::sandbox($store, $method)] + $s);
        if (! $provider->configured()) {
            return $back->with('error', __('أكمل بيانات حسابك لدى :provider، أو اختر «حساب المنصة».', ['provider' => __(StorePayments::METHODS[$method][0])]));
        }
        try {
            $r = $provider->check(StorePayments::hookUrl($store, $method), $s['webhook_secret'] ?? null);
        } catch (ConnectionException) {
            $r = ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider. حاول بعد قليل.', ['provider' => __(StorePayments::METHODS[$method][0])])];
        }
        $s['checked'] = ['ok' => $r['ok'], 'at' => now()->toIso8601String(), 'message' => $r['message']];
        if (! empty($r['webhook_id'])) {
            $s['webhook_id'] = $r['webhook_id'];
        }
        $store->update(['payment_settings' => [$method => $s] + (array) ($store->payment_settings ?? [])]);

        return $r['ok'] ? $back->with('status', __('مفاتيح :provider صحيحة، ورابط الإشعارات جاهز.', ['provider' => __(StorePayments::METHODS[$method][0])]))
            : $back->with('error', $r['message']);
    }

    /** قواعد طرق الدفع في المتجر (TAS-3393): حد أدنى وأعلى لمبلغ الطلب لكل طريقة، والطريقة المختارة مسبقًا للعميل */
    public function saveRules(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $keys = StorePayments::RULE_KEYS;
        $data = $request->validate([
            'limits' => ['nullable', 'array'],
            'limits.*.min' => ['nullable', 'numeric', 'min:0', 'max:'.MenuPayments::MAX_LIMIT],
            'limits.*.max' => ['nullable', 'numeric', 'min:0', 'max:'.MenuPayments::MAX_LIMIT],
            'default' => ['nullable', Rule::in($keys)],
        ]);
        $rules = ['limits' => MenuPayments::cleanLimits((array) ($data['limits'] ?? []), $keys), 'default' => $data['default'] ?? null];
        $store->update(['payment_settings' => ['rules' => $rules] + (array) ($store->payment_settings ?? [])]);

        return redirect()->route('online-stores.payments', $store)->withFragment('pay-rules')->with('status', __('تم حفظ قواعد طرق الدفع.'));
    }

    /** تفعيل الدفع عند الاستلام في المتجر أو إيقافه (TAS-3007) */
    public function saveCod(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $request->validate(['on' => ['required', 'boolean']]);
        $on = $request->boolean('on');
        $store->update(['payment_settings' => ['cod' => ['on' => $on]] + (array) ($store->payment_settings ?? [])]);
        if (! $on && ! app(StorePayments::class)->hasOnline($store)) {
            return redirect()->route('online-stores.payments', $store)->with('warning', __('أُوقف الدفع عند الاستلام، لكنه يبقى ظاهرًا لعملائك حتى تتاح في المتجر طريقة دفع إلكتروني، كي لا يتوقف استقبال الطلبات.'));
        }

        return redirect()->route('online-stores.payments', $store)->with('status', $on ? __('فُعّل الدفع عند الاستلام.') : __('أُوقف الدفع عند الاستلام، ولن يظهر لعملائك.'));
    }

    /** إعداد LFEEN Pay (TAS-2824): الطرق المسموحة في الرابط، وصلاحيته، وإرسال العميل له من طلبه، ووسائل إرساله وما بعد الدفع في نقطة البيع (TAS-3016) */
    public function saveLfeenPay(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $data = $request->validate([
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => [Rule::in(LfeenPay::METHODS)],
            'minutes' => ['required', 'integer', Rule::in(LfeenPay::MINUTES)],
            'send' => ['sometimes', 'required', 'array', 'min:1'], // غيابها يُبقي الإعداد الحالي
            'send.*' => [Rule::in(LfeenPay::SENDS)],
            'pos_after' => ['sometimes', 'required', Rule::in(LfeenPay::AFTER)],
        ], ['methods.required' => __('اختر طريقة دفع واحدة على الأقل.'), 'send.required' => __('اختر وسيلة إرسال واحدة على الأقل.')]);
        $store->update(['payment_settings' => ['lfeen_pay' => ['methods' => array_values(array_unique($data['methods'])), 'minutes' => (int) $data['minutes'], 'customer' => $request->boolean('customer'),
            'send' => array_values(array_unique($data['send'] ?? LfeenPay::settings($store)['send'])), 'pos_after' => $data['pos_after'] ?? LfeenPay::settings($store)['pos_after']]]
            + (array) ($store->payment_settings ?? [])]);

        return redirect()->to($this->payPage($store, '#lfeen-pay'))->with('status', __('تم حفظ إعداد «:name».', ['name' => 'LFEEN Pay']));
    }

    /** رابط الدفع في نقطة البيع (TAS-3008): تشغيله، وطرقه مستقلة عن إتمام طلب المتجر، وصلاحيته، ووسائل إرساله وما بعد الدفع */
    public function savePosLink(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        // المثبّت من المنصة (TAS-3020) يُطبَّق بدل هذا الاختيار، فيبقى المحفوظ ليعود عند فتح القفل
        $on = PosControls::lock($store->establishment, 'pay_link') ? (bool) (((array) ($store->payment_settings ?? []))['pos_link']['on'] ?? true) : $request->boolean('on');
        $request->merge(['on' => $on]);
        $data = $request->validate([
            'on' => ['required', 'boolean'],
            'methods' => [$on ? 'required' : 'nullable', 'array'],
            'methods.*' => [Rule::in([...PosPayLinks::METHODS, PosPayLinks::CARDS])],
            'minutes' => ['required', 'integer', Rule::in(LfeenPay::MINUTES)],
            'send' => [$on ? 'required' : 'nullable', 'array'],
            'send.*' => [Rule::in(LfeenPay::SENDS)],
            'after' => ['required', Rule::in(LfeenPay::AFTER)],
        ], ['methods.required' => __('اختر طريقة دفع واحدة على الأقل.'), 'send.required' => __('اختر وسيلة إرسال واحدة على الأقل.')]);
        $old = PosPayLinks::settings($store);
        $store->update(['payment_settings' => ['pos_link' => ['on' => $on, 'methods' => PosPayLinks::expand($data['methods'] ?? $old['methods']), 'minutes' => (int) $data['minutes'],
            'send' => array_values(array_unique($data['send'] ?? $old['send'])), 'after' => $data['after']]] + (array) ($store->payment_settings ?? [])]);

        return redirect()->to($this->payPage($store, '#pos-link'))->with('status', $on ? __('حُفظ إعداد رابط الدفع في نقطة البيع.') : __('أُوقف رابط الدفع في نقطة البيع.'));
    }

    /** طلب إعادة تشغيل الدفع بحساب المنصة بعد إيقافه أو رفضه (TAS-2774، وTAS-3500) */
    public function requestApproval(Request $request, OnlineStore $store, StoreApproval $approval): RedirectResponse
    {
        $this->own($request, $store);
        abort_unless($request->user()->isOwner(), 403);
        $approval->request($store, $request->user());

        return redirect()->to($this->payPage($store))->with('status', __('أُرسل طلب إعادة التشغيل إلى المنصة، وسيصلك تنبيه بالقرار.'));
    }

    /** بعد الحفظ: صفحة «الدفع الإلكتروني» في الإعدادات إن جاء منها أو كان حساب دفع داخليًا (TAS-3233)، وإلا صفحة دفع المتجر */
    private function payPage(OnlineStore $store, string $hash = ''): string
    {
        $fromSettings = $store->payment_only || str_contains((string) url()->previous(), parse_url(route('online-payments.index'), PHP_URL_PATH));

        return ($fromSettings ? route('online-payments.index') : route('online-stores.payments', $store)).$hash;
    }

    private function own(Request $request, OnlineStore $store): void
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
    }
}
