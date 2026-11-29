<?php

namespace App\Http\Middleware;

use App\Support\StoreDomain;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** على نطاق متجر لا تعمل إلا جلسات مستخدمي منشأته: مستخدم منشأة أخرى يُسجَّل خروجه */
class EnsureDomainUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $est = StoreDomain::current();
        $user = $request->user();
        if ($est && $user && $user->establishment_id !== $est->id) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', __('هذا الحساب لا يتبع هذا المتجر. سجّل الدخول بحساب من المتجر نفسه.'));
        }

        return $next($request);
    }
}
