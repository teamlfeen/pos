<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * القفل التلقائي لنقطة البيع بعد الخمول (TAS-3280): المدة من «البيع والسياسات»، والقفل يُحفظ في الجلسة
 * فلا يفتحه تحديث الصفحة، ويفتحه المستخدم نفسه برمزه السري، أو بكلمة مروره إن لم يكن له رمز.
 */
class PosLockController extends Controller
{
    public function lock(Request $request): JsonResponse
    {
        $request->session()->put('pos_locked', now()->timestamp);

        return response()->json(['locked' => true]);
    }

    public function unlock(Request $request): JsonResponse
    {
        $data = $request->validate(['secret' => ['required', 'string', 'max:128']]);
        $user = $request->user();
        $key = 'pos-unlock:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['secret' => __('محاولات كثيرة — انتظر :seconds ثانية.', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        $hash = $user->pos_pin ?: $user->password;
        if (! $hash || ! Hash::check($data['secret'], $hash)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['secret' => $user->pos_pin ? __('الرمز غير صحيح.') : __('كلمة المرور غير صحيحة.')]);
        }
        RateLimiter::clear($key);
        $request->session()->forget('pos_locked');

        return response()->json(['locked' => false]);
    }
}
