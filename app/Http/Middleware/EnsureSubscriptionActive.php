<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يمنع استخدام النظام إذا انتهت التجربة أو الفترة المدفوعة (بعد المهلة) أو أوقف المشرف المتجر.
 * تبقى صفحة الاشتراك والخروج متاحة. المنشأة بلا اشتراك = بلا قيود.
 */
class EnsureSubscriptionActive
{
    private const ALLOWED = ['subscription.*', 'service-wallet.*', 'logout', 'welcome'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! isset($user->establishment_id) || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        $sub = Subscription::query()->with('plan')->where('establishment_id', $user->establishment_id)->first();
        $request->attributes->set('platform_sub', $sub ?? false); // يقرؤه شريط الاشتراك في القالب بلا استعلام ثانٍ
        if (! $sub || $sub->allowsAccess()) {
            return $next($request);
        }

        $message = match (true) {
            $sub->state() === 'suspended' => __('تم إيقاف حساب المتجر. تواصل مع الدعم الفني.'),
            // نهاية التجربة المجانية: طلب الدفع بدل «انتهى الاشتراك» (TAS-3386)
            $sub->status === 'trial' => __('انتهت تجربتك المجانية. ادفع الاشتراك لتتابع العمل، وبياناتك محفوظة كما هي.'),
            default => __('انتهى اشتراك المتجر. جدّد الاشتراك لمتابعة العمل.'),
        };
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'code' => 'SUBSCRIPTION_'.strtoupper($sub->state())], 402);
        }

        return redirect()->route('subscription.show')->with('error', $message);
    }
}
