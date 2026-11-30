<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** دخول تطبيق الموظف: توكن Sanctum لكل جهاز */
class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('البريد أو كلمة المرور غير صحيحة.')]);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => __('الحساب موقوف.')]);
        }
        // توكن واحد لكل جهاز: الدخول من نفس الجهاز يلغي توكنه القديم
        $user->tokens()->where('name', $data['device_name'])->delete();

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'token_type' => 'Bearer',
            'user' => self::profile($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => self::profile($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('تم تسجيل الخروج.')]);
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
