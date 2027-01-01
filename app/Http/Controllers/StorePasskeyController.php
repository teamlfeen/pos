<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Models\OnlineStore;
use App\Security\Passkeys;
use App\Security\WebAuthn;
use App\Security\WebAuthnException;
use App\Services\CustomerAccounts;
use App\Services\StoreCustomers;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * مفاتيح المرور لعملاء المتجر الإلكتروني (TAS-3783): من «حسابي ← بياناتي» في المتجر، و«الدخول بمفتاح المرور» في نافذة الدخول.
 * المفتاح مربوط بالنطاق الذي سُجّل عليه (rp_id = نطاق الطلب، والمتجر قد يكون على نطاق خاص) وبالمتجر ومنشأته، فلا يدخل به متجرًا آخر
 * ولا منشأة أخرى. المتجر التجريبي لا يستعمل حساب المنصة، فلا مفاتيح فيه.
 */
class StorePasskeyController extends Controller
{
    public function loginOptions(Request $request, string $slug): JsonResponse
    {
        $store = $this->shop($slug);

        return response()->json(WebAuthn::requestOptions($request, 'login.customer.'.$store->id));
    }

    public function login(Request $request, string $slug): JsonResponse
    {
        $store = $this->shop($slug);
        $data = $request->validate(['credential' => ['required', 'array']]);
        $est = $store->establishment_id;
        try {
            [$row, $count] = WebAuthn::verifyAssertion($request, 'login.customer.'.$store->id, $data['credential'],
                fn (string $hash, string $rp) => DB::table(Passkeys::CUSTOMERS)->where('rp_id', $rp)->where('credential_hash', $hash)->where('establishment_id', $est)->where('online_store_id', $store->id)->first());
        } catch (WebAuthnException $e) {
            if ($e->reason === 'counter') {
                DB::table(Passkeys::CUSTOMERS)->where('establishment_id', $est)->where('online_store_id', $store->id)->where('rp_id', WebAuthn::rpId($request))
                    ->where('credential_hash', WebAuthn::credentialHash($data['credential']))->update(['flagged_at' => now(), 'updated_at' => now()]);
            }

            return response()->json(['message' => $e->userMessage(), 'reason' => $e->reason], 422);
        }
        $account = CustomerAccount::query()->find($row->customer_account_id) ?? abort(422);
        Passkeys::used(Passkeys::CUSTOMERS, $row, $count);
        StoreCustomers::enter($store, $account);

        // على النطاق الخاص: الجلسة تمر بنطاق المنصة أيضًا (كالدخول بالرمز) فيعمل الحساب في المتاجر الأخرى
        return response()->json(['ok' => true, 'name' => $account->name]
            + (StoreDomain::current() ? ['sync' => CustomerAccounts::platformUrl('customer.adopt', ['t' => CustomerAccounts::issueToken($account)])] : []));
    }

    public function options(Request $request, string $slug): JsonResponse
    {
        $store = $this->shop($slug);
        [$account, $owner] = $this->owner($store);
        if (Passkeys::count(Passkeys::CUSTOMERS, $owner) >= Passkeys::MAX) {
            return response()->json(['message' => __('وصلت إلى الحد الأعلى لمفاتيح المرور (:max). احذف مفتاحًا لا تستعمله أولًا.', ['max' => Passkeys::MAX])], 422);
        }

        return response()->json(WebAuthn::creationOptions($request, 'register.customer.'.$store->id, [
            'id' => Passkeys::handle('customer:'.$account->id.':'.$store->id),
            'name' => (string) $account->phone,
            'displayName' => (string) $account->name,
        ], $store->title() ?: CustomerAccounts::brand(), Passkeys::idsOn(Passkeys::CUSTOMERS, $owner, WebAuthn::rpId($request))));
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $store = $this->shop($slug);
        [, $owner] = $this->owner($store);
        $data = $request->validate(['credential' => ['required', 'array'], 'name' => ['nullable', 'string', 'max:'.Passkeys::NAME_MAX]], [], ['name' => __('اسم المفتاح')]);
        if (Passkeys::count(Passkeys::CUSTOMERS, $owner) >= Passkeys::MAX) {
            return response()->json(['message' => __('وصلت إلى الحد الأعلى لمفاتيح المرور (:max). احذف مفتاحًا لا تستعمله أولًا.', ['max' => Passkeys::MAX])], 422);
        }
        try {
            $verified = WebAuthn::verifyRegistration($request, 'register.customer.'.$store->id, $data['credential']);
            $row = Passkeys::add(Passkeys::CUSTOMERS, $owner, $verified, Passkeys::cleanName($data['name'] ?? null, $request));
        } catch (WebAuthnException $e) {
            return response()->json(['message' => $e->userMessage(), 'reason' => $e->reason], 422);
        }
        $request->session()->flash('status', __('أُضيف مفتاح المرور «:name». ادخل به في المرة القادمة بلا رمز تحقق.', ['name' => $row->name]));

        return response()->json(['ok' => true, 'id' => $row->public_id, 'redirect' => $this->back($store)], 201);
    }

    public function update(Request $request, string $slug, string $passkey): RedirectResponse
    {
        $store = $this->shop($slug);
        [, $owner] = $this->owner($store);
        $data = $request->validate(['name' => ['required', 'string', 'max:'.Passkeys::NAME_MAX]], [], ['name' => __('اسم المفتاح')]);
        $row = Passkeys::find(Passkeys::CUSTOMERS, $owner, $passkey) ?? abort(404);
        Passkeys::rename(Passkeys::CUSTOMERS, $row, Passkeys::cleanName($data['name'], $request));

        return redirect($this->back($store))->with('status', __('حُفظ اسم مفتاح المرور.'));
    }

    public function destroy(string $slug, string $passkey): RedirectResponse
    {
        $store = $this->shop($slug);
        [, $owner] = $this->owner($store);
        $row = Passkeys::find(Passkeys::CUSTOMERS, $owner, $passkey) ?? abort(404);
        Passkeys::remove(Passkeys::CUSTOMERS, $row);

        return redirect($this->back($store))->with('status', __('حُذف مفتاح المرور «:name»، ولن يُقبل للدخول بعد الآن.', ['name' => $row->name]));
    }

    /** صاحب الحساب الموحّد الداخل، وقد شارك بياناته مع هذا المتجر */
    private function owner(OnlineStore $store): array
    {
        $account = CustomerAccounts::current();
        abort_unless($account && StoreCustomers::current($store->establishment_id), 403);

        return [$account, ['customer_account_id' => $account->id, 'establishment_id' => $store->establishment_id, 'online_store_id' => $store->id]];
    }

    private function back(OnlineStore $store): string
    {
        return StoreDomain::route('store.orders', $store->slug).'#profile';
    }

    private function shop(string $slug): OnlineStore
    {
        $store = OnlineStore::with('establishment')->where('slug', $slug)->firstOrFail();
        abort_if(StoreCustomers::sandbox($store), 404);

        return $store;
    }
}
