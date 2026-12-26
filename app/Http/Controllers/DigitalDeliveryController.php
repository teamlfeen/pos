<?php

namespace App\Http\Controllers;

use App\Models\DigitalDelivery;
use App\Services\DigitalGoods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * صفحة التسليم العامة /dl/{token} (TAS-2775): الرمز يظهر بزر (ويُسجَّل أول عرض)، والملف يُحمَّل برابط موقّع
 * لعشر دقائق ويُحسب من حد التحميل. معها بقية المنتجات الرقمية في الفاتورة أو الطلب نفسه.
 */
class DigitalDeliveryController extends Controller
{
    public function show(Request $request, string $token): View|RedirectResponse
    {
        $d = DigitalDelivery::with('product', 'invoice:id,number', 'order:id,number,online_store_id', 'order.store:id,name,slug')->where('token', $token)->firstOrFail();
        // BUG-5113: زر «تحميل» في المتجر يأتي بـ ?download=1 فيبدأ التحميل مباشرة بلا صفحة وسيطة
        if ($request->boolean('download') && $d->kind === 'file' && $d->canDownload()) {
            return redirect()->to(URL::temporarySignedRoute('digital.download', now()->addMinutes(10), ['token' => $d->token]));
        }
        $siblings = DigitalDelivery::with('product')
            ->where(fn ($q) => $d->invoice_id ? $q->where('invoice_id', $d->invoice_id) : $q->where('online_order_id', $d->online_order_id))
            ->whereNull('revoked_at')->orderBy('id')->get();
        if (! $siblings->contains('id', $d->id)) {
            $siblings->prepend($d);
        }
        $est = $d->product->establishment;

        return view('digital.delivery', [
            'current' => $d, 'rows' => $siblings, 'est' => $est, 'from' => $d->order?->store?->name ?? $est->name,
            'links' => $siblings->filter->canDownload()->mapWithKeys(fn ($x) => [$x->id => URL::temporarySignedRoute('digital.download', now()->addMinutes(10), ['token' => $x->token])]),
        ]);
    }

    /** إظهار الرمز أو الترخيص (أول عرض يُسجَّل، فلا يعود الرمز إلى المخزون عند المرتجع) */
    public function open(string $token): JsonResponse
    {
        $d = DigitalDelivery::with('code')->where('token', $token)->firstOrFail();
        abort_if($d->isRevoked() || $d->kind === 'file', 410);
        $d->opened_at ?? $d->update(['opened_at' => now()]);

        return response()->json(['secret' => $d->secret()]);
    }

    public function download(string $token, DigitalGoods $digital): StreamedResponse|RedirectResponse
    {
        $d = DigitalDelivery::with('product')->where('token', $token)->firstOrFail();
        try {
            $path = $digital->download($d);
        } catch (ValidationException $e) {
            return redirect()->route('digital.show', $token)->with('error', collect($e->errors())->flatten()->first());
        }
        abort_unless($path && Storage::disk(DigitalGoods::DISK)->exists($path), 404);

        return Storage::disk(DigitalGoods::DISK)->download($path, $d->product->digital['file_name'] ?? basename($path));
    }
}
