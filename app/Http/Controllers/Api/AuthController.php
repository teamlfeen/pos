<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiSessions;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** دخول تطبيق الموظف: جلسة لكل جهاز بأكسس توكن قصير ورفرش يُستبدل مع كل تجديد (TAS-3066، ApiSessions) */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'platform' => ['nullable', 'string', 'in:android,ios,web,windows,macos,linux'],
        ]);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('البريد أو كلمة المرور غير صحيحة.')]);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => __('الحساب موقوف.')]);
        }
        // جلسة لكل جهاز: الدخول من الجهاز نفسه يغلق جلسته السابقة
        [, $tokens] = ApiSessions::open($user, $request, $data['device_name'], $data['device_id'] ?? null, $data['platform'] ?? null);

        return response()->json($tokens + ['user' => self::profile($user)]);
    }

    /** تجديد الأكسس توكن بالرفرش (يُستبدل الاثنان). الرفض 401 برمز في code، والتطبيق يعود إلى شاشة الدخول */
    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string', 'max:200']]);
        try {
            [, $tokens] = ApiSessions::refresh($data['refresh_token'], $request);
        } catch (DomainException $e) {
            return response()->json(['message' => match ($e->getMessage()) {
                ApiSessions::EXPIRED => __('انتهت مدة الجلسة، سجّل الدخول من جديد.'),
                ApiSessions::REUSED => __('أُنهيت الجلسة لحمايتها لأن رمز التجديد استُخدم مرتين. سجّل الدخول من جديد.'),
                ApiSessions::INACTIVE => __('الحساب موقوف.'),
                default => __('الجلسة غير صالحة، سجّل الدخول من جديد.'),
            }, 'code' => $e->getMessage()], 401);
        }

        return response()->json($tokens);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => self::profile($request->user())]);
    }

    /** يغلق جلسة هذا الجهاز (أكسس ورفرش) */
    public function logout(Request $request): JsonResponse
    {
        $session = ApiSessions::current($request);
        $session ? ApiSessions::revoke($session, 'logout') : $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('تم تسجيل الخروج.')]);
    }

    /** الأجهزة المتصلة بحساب المستخدم في التطبيق */
    public function sessions(Request $request): JsonResponse
    {
        $current = ApiSessions::current($request)?->id;

        return response()->json(['data' => ApiSessions::list($request->user())->map(fn ($s) => [
            'id' => $s->public_id, 'device_name' => $s->device_name, 'platform' => $s->platform, 'ip' => $s->ip,
            'last_used_at' => $s->seen_at?->toIso8601String(), 'created_at' => $s->created_at->toIso8601String(),
            'expires_at' => $s->expires_at->toIso8601String(), 'current' => $s->id === $current,
        ])->all()]);
    }

    /** إنهاء جلسة جهاز من جلسات المستخدم نفسه */
    public function endSession(Request $request, string $session): JsonResponse
    {
        $row = $request->user()->apiSessions()->where('public_id', $session)->active()->firstOrFail();
        ApiSessions::revoke($row, 'user');

        return response()->json(['message' => __('أُنهيت جلسة الجهاز.')]);
    }

    /** إنهاء جلسات الأجهزة الأخرى، ويبقى هذا الجهاز */
    public function endOtherSessions(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $count = ApiSessions::revokeAll($request->user(), 'user', $token->api_session_id, $token->id);

        return response()->json(['message' => __('أُنهيت جلسات الأجهزة الأخرى.'), 'count' => $count]);
    }

    public static function profile(User $user): array
    {
        $user->loadMissing('establishment', 'branches');
        $est = $user->establishment;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roleName(),
            'permissions' => array_values(array_filter(Role::keys(), fn ($p) => $user->can($p))),
            'establishment' => ['id' => $est->id, 'name' => $est->name, 'name_en' => $est->name_en, 'brand' => $est->displayBrand(), 'vat_number' => $est->vat_number, 'prices_include_vat' => (bool) $est->prices_include_vat, 'currency' => 'SAR'],
            'branches' => Branch::whereIn('id', $user->branchIds())->orderBy('code')->get(['id', 'public_id', 'code', 'name'])->toArray(),
        ];
    }
}
