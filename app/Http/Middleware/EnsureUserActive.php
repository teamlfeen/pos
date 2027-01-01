<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** المستخدم الموقوف يخرج من جلسته المفتوحة عند أول طلب، فلا يرى لوحة التحكم ولا «حسابي» (BUG-4574) */
class EnsureUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if ($user && ! ($user->is_active ?? true)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => __('الحساب موقوف.')], 401)
                : redirect()->route('login')->with('error', __('الحساب موقوف.'));
        }

        return $next($request);
    }
}
