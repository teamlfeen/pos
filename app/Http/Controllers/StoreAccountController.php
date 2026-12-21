<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PointCashout;
use App\Services\CustomerAccounts;
use App\Services\ReferralCashouts;
use App\Services\StoreAddresses;
use App\Services\StoreCustomers;
use App\Support\Currency;
use App\Support\SplAddress;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** دخول عميل المتجر بحسابه الموحّد على المنصة (TAS-2926): برقم الجوال ورمز التحقق، أو «متابعة باسم…» لمن دخل متجرًا آخر */
class StoreAccountController extends Controller
{
    public function login(Request $request, string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        $next = $this->next($store, $request->query('next'));
        if (StoreCustomers::current($store->establishment_id)) {
            return redirect($next);
        }
        // المتجر التجريبي (TAS-3182) لا يرى حساب المنصة
        $account = StoreCustomers::sandbox($store) ? null : CustomerAccounts::current();
        // على النطاق الخاص: جلسة الحساب الموحّد على نطاق المنصة، فيُسأل عنها مرة (تحويل سريع بلا واجهة)
        if (! $account && ! StoreCustomers::sandbox($store) && StoreDomain::current() && StoreCustomers::enabled() && ! $request->has('sso')) {
            return redirect()->away(CustomerAccounts::platformUrl('customer.sso', ['s' => $store->slug, 'next' => $request->query('next')]));
        }

        return view('store.login', ['store' => $store, 'est' => $store->establishment, 'next' => $next, 'enabled' => StoreCustomers::enabled(), 'account' => $account,
            'customer' => null, 'cats' => app(StorefrontController::class)->sharedFor($store)['cats'], 'products' => [], 'cur' => Currency::symbol($store->establishment->currency), 'loginOn' => StoreCustomers::enabled(), 'checkout' => $request->query('next') === 'checkout', 'membership' => $request->query('next') === 'membership']);
    }

    public function sendCode(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        abort_unless(StoreCustomers::enabled(), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $sent = StoreCustomers::sendCode($store, $data['phone'], $request->ip());

        return response()->json(StoreCustomers::sentPayload($sent, $store));
    }

    public function verify(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(...StoreCustomers::codeRules($store));
        $account = StoreCustomers::verify($store, $data['phone'], $data['code']);
        if (! $account) {
            return response()->json(['need_name' => true]);
        }

        return $this->entered($account);
    }

    public function register(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        // الاسم والبريد عند إنشاء الحساب (طلب حسن 30/11 19:28)
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);

        return $this->entered(StoreCustomers::register($store, $data['name'], $data['email']));
    }

    /** صاحب حساب موحّد داخل في الجلسة يوافق على مشاركة اسمه وجواله مع هذا المتجر («متابعة باسم…») */
    public function continue(string $slug): JsonResponse
    {
        $store = $this->store($slug);
        abort_if(StoreCustomers::sandbox($store), 404);
        $account = CustomerAccounts::current() ?? abort(401);
        CustomerAccounts::link($account, $store->establishment_id);

        return response()->json(['ok' => true, 'name' => $account->name]);
    }

    /** «ليس أنا»: الخروج من الحساب الموحّد للدخول برقم آخر */
    public function switchAccount(): JsonResponse
    {
        CustomerAccounts::logout();

        return response()->json(['ok' => true]);
    }

    /** بعد الدخول على نطاق خاص: الجلسة تُنقل إلى نطاق المنصة أيضًا (رمز لمرة واحدة) فيعمل الحساب في المتاجر الأخرى */
    /** عميل المتجر التجريبي سجل في منشأته وحدها، فلا مزامنة مع نطاق المنصة */
    private function entered(CustomerAccount|Party $account): JsonResponse
    {
        return response()->json(['ok' => true, 'name' => $account->name]
            + ($account instanceof CustomerAccount && StoreDomain::current() ? ['sync' => CustomerAccounts::platformUrl('customer.adopt', ['t' => CustomerAccounts::issueToken($account)])] : []));
    }

    /** الدخول القادم من نطاق المنصة إلى النطاق الخاص للمتجر */
    public function sso(Request $request, string $slug): RedirectResponse
    {
        $store = $this->store($slug);
        if ($account = CustomerAccounts::consumeToken($request->query('t'))) {
            CustomerAccounts::login($account);
        }

        return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => $request->query('next'), 'sso' => 1]));
    }

    /** بياناتي: العميل المسجّل يعدّل اسمه وبريده في حسابه الموحّد (الجوال هوية الدخول فلا يتغير)، والمتجر يرى الاسم الجديد */
    public function profile(Request $request, string $slug): RedirectResponse
    {
        $store = $this->store($slug);
        $party = StoreCustomers::current($store->establishment_id);
        abort_unless($party, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);
        if (! StoreCustomers::sandbox($store) && ($account = CustomerAccounts::current())) {
            $account->update(['name' => trim($data['name']), 'email' => $data['email'] ? strtolower($data['email']) : null]);
            $party->update(['name' => trim($data['name'])]);
        } else {
            $party->update(['name' => trim($data['name']), 'email' => $data['email'] ?: null]);
        }

        return redirect(StoreDomain::route('store.orders', $store->slug).'#profile')->with('status', __('حُفظت بياناتك.'));
    }

    /** إزالة جهاز من أجهزة الحساب الموحّد (TAS-3761) */
    public function endDevice(string $slug, string $device): RedirectResponse
    {
        $store = $this->store($slug);
        $account = $this->deviceAccount($store);
        $name = \App\Services\CustomerDevices::end($account, $device);

        return redirect(StoreDomain::route('store.orders', $store->slug).'#profile')
            ->with('status', $name ? __('أُزيل الجهاز :device، وسيُطلب منه تسجيل الدخول من جديد.', ['device' => $name]) : __('هذا الجهاز لم يعد مسجّلًا.'));
    }

    /** الخروج من كل الأجهزة الأخرى، ويبقى هذا الجهاز (TAS-3761) */
    public function endOtherDevices(string $slug): RedirectResponse
    {
        $store = $this->store($slug);
        $n = \App\Services\CustomerDevices::endOthers($this->deviceAccount($store));

        return redirect(StoreDomain::route('store.orders', $store->slug).'#profile')
            ->with('status', $n ? __('سجّلنا الخروج من أجهزتك الأخرى.') : __('لا أجهزة أخرى مسجّلة.'));
    }

    private function deviceAccount(OnlineStore $store): CustomerAccount
    {
        abort_if(StoreCustomers::sandbox($store), 403);
        $account = CustomerAccounts::current();
        abort_unless($account, 403);

        return $account;
    }

    /** تحويل نقاط الإحالة: رصيد شراء فوري أو طلب سحب يعتمده المتجر (TAS-2974) */
    public function cashout(Request $request, string $slug, ReferralCashouts $service): RedirectResponse
    {
        $store = $this->store($slug);
        $party = StoreCustomers::current($store->establishment_id);
        abort_unless($party, 403);
        $data = $request->validate([
            'kind' => ['required', 'in:credit,cash'],
            'points' => ['required', 'integer', 'min:1', 'max:100000000'],
            'iban' => ['nullable', 'string', 'regex:/^\s*SA\s*(\d\s*){22}$/i'],
            'holder' => ['nullable', 'string', 'max:120'],
        ], ['iban.regex' => __('الآيبان سعودي يبدأ بـ SA ويليه 22 رقمًا.')], ['points' => __('النقاط'), 'iban' => __('الآيبان')]);
        $c = $service->request($party, $data);
        $back = StoreDomain::route('store.orders', $store->slug).'#profile';
        $amount = number_format((float) $c->amount, 2).' '.Currency::symbol($store->establishment->currency);

        return redirect($back)->with('status', $c->kind === 'credit'
            ? __('أُضيف :amount رصيد شراء باسمك. استخدمه عند الشراء من المحل برقم البطاقة.', ['amount' => $amount])
            : __('أُرسل طلب سحب :amount إلى المتجر، وتُخصم النقاط عند الدفع.', ['amount' => $amount]));
    }

    public function cancelCashout(string $slug, string $cashout, ReferralCashouts $service): RedirectResponse
    {
        $store = $this->store($slug);
        $party = StoreCustomers::current($store->establishment_id);
        abort_unless($party, 403);
        $service->cancel(PointCashout::where('party_id', $party->id)->where('public_id', $cashout)->firstOrFail());

        return redirect(StoreDomain::route('store.orders', $store->slug).'#profile')->with('status', __('أُلغي طلب السحب.'));
    }

    /** العنوان الوطني لموقع الدبوس (العنوان المختصر والرقم الإضافي لا تعرفهما خرائط Google)، للضيف والمسجّل */
    public function addressLookup(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:16,33'], 'lng' => ['required', 'numeric', 'between:34,56']]);

        return response()->json(['address' => SplAddress::lookup((float) $data['lat'], (float) $data['lng'], app()->getLocale())]);
    }

    /** إضافة عنوان إلى دفتر العميل (من «عناويني» أو من نافذة العنوان في الإتمام) */
    public function addressStore(Request $request, string $slug): JsonResponse
    {
        $customer = $this->customer($slug);
        $address = StoreAddresses::save($customer, $this->addressData($request));

        return response()->json(['address' => $address->payload(), 'addresses' => $this->addresses($customer)], 201);
    }

    public function addressUpdate(Request $request, string $slug, string $address): JsonResponse
    {
        $customer = $this->customer($slug);
        $row = StoreAddresses::save($customer, $this->addressData($request), StoreAddresses::find($customer, $address));

        return response()->json(['address' => $row->payload(), 'addresses' => $this->addresses($customer)]);
    }

    public function addressDestroy(string $slug, string $address): JsonResponse
    {
        $customer = $this->customer($slug);
        StoreAddresses::delete(StoreAddresses::find($customer, $address));

        return response()->json(['addresses' => $this->addresses($customer)]);
    }

    public function addressDefault(string $slug, string $address): JsonResponse
    {
        $customer = $this->customer($slug);
        StoreAddresses::save($customer, ['is_default' => true], StoreAddresses::find($customer, $address));

        return response()->json(['addresses' => $this->addresses($customer)]);
    }

    private function customer(string $slug): Party
    {
        $store = $this->store($slug);

        return StoreCustomers::current($store->establishment_id) ?? abort(401);
    }

    private function addressData(Request $request): array
    {
        return $request->validate(StoreAddresses::rules() + ['is_default' => ['nullable', 'boolean']], StoreAddresses::messages(), StoreAddresses::attributes());
    }

    private function addresses(Party $customer): array
    {
        return StoreAddresses::list($customer)->map->payload()->values()->all();
    }

    public function logout(string $slug): RedirectResponse
    {
        $store = $this->store($slug);
        StoreCustomers::logout($store->establishment_id);

        return redirect($store->url())->with('status', __('سجّلت الخروج.'));
    }

    private function store(string $slug): OnlineStore
    {
        return OnlineStore::with('establishment', 'branch')->where('slug', $slug)->firstOrFail();
    }

    /** وجهة ما بعد الدخول: إتمام الطلب أو طلباتي أو الرئيسية (لا روابط خارجية) */
    private function next(OnlineStore $store, ?string $next): string
    {
        return match ($next) {
            'checkout' => StoreDomain::route('store.checkout', $store->slug),
            'orders' => StoreDomain::route('store.orders', $store->slug),
            'digital' => StoreDomain::route('store.digital', $store->slug),
            'balance' => StoreDomain::route('store.balance', $store->slug),
            'favorites' => StoreDomain::route('store.favorites', $store->slug),
            'messages' => StoreDomain::route('store.messages', $store->slug),
            'membership' => StoreDomain::route('store.membership', $store->slug),
            default => $store->url(),
        };
    }
}
