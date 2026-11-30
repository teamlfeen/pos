<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\Party;
use App\Services\PartyAddressService;
use App\Services\StoreAddresses;
use App\Services\StoreCustomers;
use App\Support\Currency;
use App\Support\Sms;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** دخول عميل المتجر برقم الجوال ورمز التحقق، وتسجيل اسمه أول مرة */
class StoreAccountController extends Controller
{
    public function login(Request $request, string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        $next = $this->next($store, $request->query('next'));
        if (StoreCustomers::current($store->establishment_id)) {
            return redirect($next);
        }

        return view('store.login', ['store' => $store, 'est' => $store->establishment, 'next' => $next, 'enabled' => StoreCustomers::enabled(),
            'customer' => null, 'cats' => collect(), 'products' => [], 'cur' => Currency::symbol($store->establishment->currency), 'loginOn' => StoreCustomers::enabled(), 'checkout' => $request->query('next') === 'checkout']);
    }

    public function sendCode(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        abort_unless(StoreCustomers::enabled(), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $sent = StoreCustomers::sendCode($store, $data['phone'], $request->ip());

        return response()->json(['phone' => $sent['phone'], 'resend' => StoreCustomers::RESEND_SECONDS] + (Sms::exposesCode() ? ['debug_code' => $sent['code']] : []));
    }

    public function verify(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:4']], ['code.digits' => __('الرمز 4 أرقام.')]);
        $party = StoreCustomers::verify($store, $data['phone'], $data['code']);
        if (! $party) {
            return response()->json(['need_name' => true]);
        }
        StoreCustomers::login($store->establishment_id, $party);

        return response()->json(['ok' => true, 'name' => $party->name]);
    }

    public function register(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        // الاسم والبريد عند إنشاء الحساب (طلب حسن 30/11 19:28)
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);
        $party = StoreCustomers::register($store, $data['name'], $data['email']);
        StoreCustomers::login($store->establishment_id, $party);

        return response()->json(['ok' => true, 'name' => $party->name]);
    }

    /** بياناتي: العميل المسجّل يعدّل اسمه وبريده (الجوال هوية الدخول فلا يتغير) */
    public function profile(Request $request, string $slug): RedirectResponse
    {
        $store = $this->store($slug);
        $party = StoreCustomers::current($store->establishment_id);
        abort_unless($party, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);
        $party->update(['name' => trim($data['name']), 'email' => $data['email'] ?: null]);

        return redirect(StoreDomain::route('store.orders', $store->slug).'#profile')->with('status', __('حُفظت بياناتك.'));
    }

    /** العنوان الوطني لموقع الدبوس (العنوان المختصر والرقم الإضافي لا تعرفهما خرائط Google)، للضيف والمسجّل */
    public function addressLookup(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:16,33'], 'lng' => ['required', 'numeric', 'between:34,56']]);

        return response()->json(['address' => \App\Support\SplAddress::lookup((float) $data['lat'], (float) $data['lng'], app()->getLocale())]);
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
        app(PartyAddressService::class)->delete(StoreAddresses::find($customer, $address));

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
            'favorites' => StoreDomain::route('store.favorites', $store->slug),
            default => $store->url(),
        };
    }
}
