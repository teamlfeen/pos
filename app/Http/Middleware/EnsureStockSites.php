<?php

namespace App\Http\Middleware;

use App\Support\StockSites;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * شاشات تحويل المخزون وطلباته لمنشأة ليس لها إلا فرع فعلي واحد (TAS-3532): تحوّل إلى الفروع أو اللوحة برسالة توضح متى تظهر.
 * عرض مستند قائم وطباعته (show وvoucher وprint وpdf) يبقى متاحًا للسجل القديم والقيود المرتبطة به.
 */
class EnsureStockSites
{
    private const DOCUMENT = ['show', 'voucher', 'print', 'pdf'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route()?->getName();
        if ($user?->establishment_id && StockSites::isRoute($route) && ! in_array(last(explode('.', $route)), self::DOCUMENT, true)
            && ! StockSites::canTransfer($user->establishment)) {
            $message = __('تحويل المخزون يظهر عندما يكون لمنشأتك فرعان فعليان أو أكثر (محل أو مستودع) لكلٍّ منهما موقع مخزني، والفروع السحابية لا تُحسب.');
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return $user->can('settings')
                ? redirect()->route('branches.index')->with('warning', $message.' '.__('أضف فرعًا أو مستودعًا من هنا.'))
                : redirect()->route('dashboard')->with('warning', $message);
        }

        return $next($request);
    }
}
