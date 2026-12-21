<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\DevicePrint;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * صفحة الإيصال لطابعة الجهاز (TAS-3284) برابط موقّع من API v1 (DevicePrint::url): تعرض صفحة الطباعة نفسها في الموقع
 * باسم المستخدم صاحب الرابط وبصلاحياته (الفاتورة والبطاقة والفرع)، بمقاس 58 ملم وبلا شريط الأدوات.
 */
class DevicePrintController extends Controller
{
    public function __invoke(Request $request, string $kind, string $key): SymfonyResponse
    {
        [$class] = DevicePrint::KINDS[$kind] ?? abort(404);
        $user = User::where('public_id', (string) $request->query('u'))->first();
        abort_unless($user && ($user->is_active ?? true), 403);
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $model = $class::where('public_id', $key)->firstOrFail();

        $page = match ($kind) {
            'invoice' => app(InvoiceController::class)->print($request, $model),
            'gift-card' => app(GiftCardController::class)->print($request, $model),
            'kitchen' => app(RestaurantController::class)->ticket($request, $model),
            'session' => app(RegisterSessionController::class)->report($request, $model),
            'test' => app(RegisterSessionController::class)->testPrint($request, $model),
            'pick-list' => app(OnlineOrderController::class)->pickList($request, $model),
            'waybill' => app(OnlineOrderController::class)->label($request, $model),
        };
        // ملف البوليصة من شركة الشحن (PDF أو تحويل إلى رابطها) يُرسل كما هو، فيرسمه التطبيق
        if (! $page instanceof View && ($page->isRedirection() || str_contains((string) $page->headers->get('Content-Type'), 'pdf'))) {
            return $page->header('Cache-Control', 'no-store');
        }
        $html = $page instanceof View ? $page->render() : (string) $page->getContent();

        return response(DevicePrint::html($html, DevicePrint::size($kind, $request->query('size')), $kind))
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
