<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Models\CustomerAccountLink;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Services\CustomerAccounts;
use App\Services\StoreCustomers;
use App\Support\Sms;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «حسابي» على المنصة (TAS-2926): حساب العميل الموحّد في كل المتاجر — بياناته، وعناوينه، وطلباته من كل متجر،
 * والمتاجر التي وافق على مشاركة اسمه وجواله معها (ويوقف المشاركة). ونقل الجلسة إلى النطاقات الخاصة وإليها.
 */
class CustomerAccountController extends Controller
{
    public function show(): View
    {
        $account = CustomerAccounts::current();
        if (! $account) {
            return view('customer.account', ['account' => null, 'enabled' => StoreCustomers::enabled()]);
        }
        $links = $account->links()->with('establishment')->orderByDesc('consented_at')->get();
        $stores = OnlineStore::whereIn('establishment_id', $links->pluck('establishment_id'))->get()->keyBy('establishment_id');
        $orders = OnlineOrder::with('store.establishment')->whereIn('party_id', $links->pluck('party_id'))->latest('id')->limit(30)->get();

        return view('customer.account', [
            'account' => $account, 'enabled' => true, 'links' => $links, 'stores' => $stores, 'orders' => $orders,
            'addresses' => $account->addresses()->get(), 'wallet' => \App\Wallet\CustomerWallet::for($account, $links),
        ]);
    }

    public function sendCode(Request $request): JsonResponse
    {
        abort_unless(StoreCustomers::enabled(), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $sent = StoreCustomers::sendCode(null, $data['phone'], $request->ip());

        return response()->json(['phone' => $sent['phone'], 'resend' => StoreCustomers::RESEND_SECONDS] + (Sms::exposesCode() ? ['debug_code' => $sent['code']] : []));
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:4']], ['code.digits' => __('الرمز 4 أرقام.')]);
        $account = StoreCustomers::verify(null, $data['phone'], $data['code']);

        return response()->json($account ? ['ok' => true, 'name' => $account->name] : ['need_name' => true]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);
        $account = StoreCustomers::register(null, $data['name'], $data['email']);

        return response()->json(['ok' => true, 'name' => $account->name]);
    }

    public function logout(): RedirectResponse
    {
        CustomerAccounts::logout();

        return redirect()->route('customer.account')->with('status', __('سجّلت الخروج.'));
    }

    /** الاسم يصل إلى المتاجر المرتبطة (سجل العميل فيها)، والبريد يبقى في الحساب ولا يصل المتجر إلا مع طلب */
    public function profile(Request $request): RedirectResponse
    {
        $account = $this->account();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
        ], [], ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني')]);
        $account->update(['name' => trim($data['name']), 'email' => $data['email'] ? strtolower($data['email']) : null]);
        foreach ($account->links()->with('party')->get() as $link) {
            $link->party?->update(['name' => $account->name]);
        }

        return redirect()->route('customer.account')->with('status', __('حُفظت بياناتك.'));
    }

    public function unlink(int $link): RedirectResponse
    {
        $account = $this->account();
        CustomerAccounts::unlink($account, CustomerAccountLink::findOrFail($link));

        return redirect(route('customer.account').'#stores')->with('status', __('أوقفت مشاركة بياناتك مع المتجر.'));
    }

    public function addressDestroy(string $address): RedirectResponse
    {
        CustomerAccounts::deleteAddress($this->account()->addresses()->where('public_id', $address)->firstOrFail());

        return redirect(route('customer.account').'#addresses')->with('status', __('حُذف العنوان.'));
    }

    public function addressDefault(string $address): RedirectResponse
    {
        $account = $this->account();
        CustomerAccounts::saveAddress($account, ['is_default' => true], $account->addresses()->where('public_id', $address)->firstOrFail());

        return redirect(route('customer.account').'#addresses');
    }

    /** طلب من النطاق الخاص لمتجر: إن كان العميل داخلًا هنا يعود إليه برمز دخول لمرة واحدة، وإلا يعود ليدخل هناك */
    public function sso(Request $request): RedirectResponse
    {
        $store = OnlineStore::with('establishment')->where('slug', (string) $request->query('s'))->firstOrFail();
        $next = $request->query('next');
        $account = CustomerAccounts::current();

        return redirect()->away($account
            ? StoreDomain::route('store.sso', [$store->slug, 't' => CustomerAccounts::issueToken($account), 'next' => $next], est: $store->establishment)
            : StoreDomain::route('store.login', [$store->slug, 'next' => $next, 'sso' => 0], est: $store->establishment));
    }

    /** دخول تم على النطاق الخاص لمتجر: يُنقل إلى نطاق المنصة ثم يعود العميل إلى وجهته على النطاق نفسه */
    public function adopt(Request $request): RedirectResponse
    {
        if ($account = CustomerAccounts::consumeToken($request->query('t'))) {
            CustomerAccounts::login($account);
        }
        $back = (string) $request->query('back');

        return $this->safeBack($back) ? redirect()->away($back) : redirect()->route('customer.account');
    }

    /** الوجهة: نطاق المنصة أو نطاق خاص مفعّل لمتجر (لا روابط خارجية) */
    private function safeBack(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! $host || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return false;
        }

        return StoreDomain::isMainHost($host) || StoreDomain::domainFor($host) !== null;
    }

    private function account(): CustomerAccount
    {
        return CustomerAccounts::current() ?? abort(401);
    }
}
