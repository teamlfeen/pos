<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\Passkeys;
use App\Security\WebAuthn;
use App\Security\WebAuthnException;
use App\Services\AccountSecurity;
use App\Services\LoginSecurity;
use App\Support\Brand;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * مفاتيح المرور لمستخدمي المتاجر (TAS-3783): الإضافة والتسمية والحذف من «حسابي ← أمان الحساب»، و«الدخول بمفتاح المرور» في صفحة الدخول.
 * المفتاح الذي تحقق صاحبه (UV) دخول قوي فلا يُطلب بعده رمز التحقق بخطوتين، وبلا UV يكمل الدخول بالتحقق بخطوتين كالمعتاد.
 * الحذف بكلمة المرور الحالية مثل باقي إجراءات الأمان في الصفحة.
 */
class PasskeyController extends Controller
{
    use CompletesLogin;

    private const LOGIN = 'login.web';

    private const REGISTER = 'register.web';

    // ── صفحة الدخول ─────────────────────────────────────────────────────

    public function loginOptions(Request $request): JsonResponse
    {
        return response()->json(WebAuthn::requestOptions($request, self::LOGIN));
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['credential' => ['required', 'array'], 'remember' => ['nullable', 'boolean']]);
        $credential = $data['credential'];
        try {
            [$row, $count, $uv] = WebAuthn::verifyAssertion($request, self::LOGIN, $credential,
                fn (string $hash, string $rp) => DB::table(Passkeys::USERS)->where('rp_id', $rp)->where('credential_hash', $hash)->first());
        } catch (WebAuthnException $e) {
            $this->failed($request, $credential, $e);

            return response()->json(['message' => $e->userMessage(), 'reason' => $e->reason], 422);
        }

        $u = User::query()->find($row->user_id);
        $domain = StoreDomain::current();
        $error = match (true) {
            ! $u || ! $u->is_active => __('الحساب موقوف.'),
            $domain && $u->establishment_id !== $domain->id => __('هذا الحساب لا يتبع هذا المتجر. سجّل الدخول بحساب من المتجر نفسه.'),
            default => null,
        };
        if ($error) {
            LoginSecurity::log('web', $u, 'passkey_failed', $request, 'web', 'passkey');

            return response()->json(['message' => $error], 422);
        }
        Passkeys::used(Passkeys::USERS, $row, $count);
        $remember = (bool) ($data['remember'] ?? false);
        // مفتاح تحقق صاحبه ببصمة أو رمز الجهاز = دخول قوي، وإلا فالتحقق بخطوتين كما بعد كلمة المرور
        $response = $uv ? $this->finish($request, $u, $remember, 'passkey') : $this->proceed($request, $u, $remember);

        return response()->json(['ok' => true, 'redirect' => $response->getTargetUrl()]);
    }

    private function failed(Request $request, array $credential, WebAuthnException $e): void
    {
        $rp = WebAuthn::rpId($request);
        if ($e->reason === 'counter') {
            Passkeys::flag(Passkeys::USERS, $rp, $credential);
        }
        if (in_array($e->reason, ['expired', 'unknown'], true)) {
            return;
        }
        try {
            $userId = DB::table(Passkeys::USERS)->where('rp_id', $rp)->where('credential_hash', WebAuthn::credentialHash($credential))->value('user_id');
        } catch (WebAuthnException) {
            $userId = null;
        }
        if ($userId && ($u = User::query()->find($userId))) {
            LoginSecurity::log('web', $u, 'passkey_failed', $request, 'web', 'passkey');
        }
    }

    // ── «حسابي» ─────────────────────────────────────────────────────────

    public function options(Request $request): JsonResponse
    {
        $u = $request->user();
        if (Passkeys::count(Passkeys::USERS, $this->owner($u)) >= Passkeys::MAX) {
            return response()->json(['message' => __('وصلت إلى الحد الأعلى لمفاتيح المرور (:max). احذف مفتاحًا لا تستعمله أولًا.', ['max' => Passkeys::MAX])], 422);
        }
        $domain = StoreDomain::current();

        return response()->json(WebAuthn::creationOptions($request, self::REGISTER, [
            'id' => Passkeys::handle('user:'.$u->id),
            'name' => (string) ($u->email ?: $u->phone ?: $u->name),
            'displayName' => (string) $u->name,
        ], $domain ? $domain->brandLabel() : Brand::name(), Passkeys::idsOn(Passkeys::USERS, $this->owner($u), WebAuthn::rpId($request))));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['credential' => ['required', 'array'], 'name' => ['nullable', 'string', 'max:'.Passkeys::NAME_MAX]], [], ['name' => __('اسم المفتاح')]);
        $u = $request->user();
        if (Passkeys::count(Passkeys::USERS, $this->owner($u)) >= Passkeys::MAX) {
            return response()->json(['message' => __('وصلت إلى الحد الأعلى لمفاتيح المرور (:max). احذف مفتاحًا لا تستعمله أولًا.', ['max' => Passkeys::MAX])], 422);
        }
        try {
            $verified = WebAuthn::verifyRegistration($request, self::REGISTER, $data['credential']);
            $row = Passkeys::add(Passkeys::USERS, $this->owner($u), $verified, Passkeys::cleanName($data['name'] ?? null, $request));
        } catch (WebAuthnException $e) {
            return response()->json(['message' => $e->userMessage(), 'reason' => $e->reason], 422);
        }
        AccountSecurity::log($u, 'passkey', new: $row->name, request: $request);
        $request->session()->flash('status', __('أُضيف مفتاح المرور «:name». ادخل به في المرة القادمة بلا كلمة مرور.', ['name' => $row->name]));

        return response()->json(['ok' => true, 'id' => $row->public_id, 'redirect' => route('me.account')], 201);
    }

    public function update(Request $request, string $passkey): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:'.Passkeys::NAME_MAX]], [], ['name' => __('اسم المفتاح')]);
        $row = Passkeys::find(Passkeys::USERS, $this->owner($request->user()), $passkey) ?? abort(404);
        $name = Passkeys::cleanName($data['name'], $request);
        Passkeys::rename(Passkeys::USERS, $row, $name);
        AccountSecurity::log($request->user(), 'passkey_renamed', $row->name, $name, request: $request);

        return redirect()->route('me.account')->with('status', __('حُفظ اسم مفتاح المرور.'));
    }

    /** الحذف بكلمة المرور الحالية */
    public function destroy(Request $request, string $passkey): RedirectResponse
    {
        $u = $request->user();
        $request->validate(['current_password' => ['required', 'string']], [], ['current_password' => __('كلمة المرور الحالية')]);
        if (! Hash::check((string) $request->input('current_password'), (string) $u->password)) {
            throw ValidationException::withMessages(['current_password' => __('كلمة المرور الحالية غير صحيحة.')]);
        }
        $row = Passkeys::find(Passkeys::USERS, $this->owner($u), $passkey) ?? abort(404);
        Passkeys::remove(Passkeys::USERS, $row);
        AccountSecurity::log($u, 'passkey_removed', $row->name, request: $request);

        return redirect()->route('me.account')->with('status', __('حُذف مفتاح المرور «:name»، ولن يُقبل للدخول بعد الآن.', ['name' => $row->name]));
    }

    private function owner(User $u): array
    {
        return ['user_id' => $u->id];
    }
}
