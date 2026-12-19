<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductAlert;
use App\Services\BackInStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** «بانتظار الإتاحة» (TAS-3409): الأصناف «غير المتاحة حاليًا» ومن ينتظر كلًا منها، و«أتحه الآن» يرسل التنبيه */
class ProductWaitlistController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $waiting = BackInStock::waiting($est);
        // الصنف ذو الأحجام يُعرض بأصله، ومنتظرو أحجامه معه
        $ids = $waiting->keys();
        $rows = Product::withoutGlobalScope('templates')->with('parent:id,name,unavailable_at,back_at')->where('establishment_id', $est)
            ->where(fn ($q) => $q->whereNotNull('unavailable_at')->orWhereIn('id', $ids))->get()
            ->groupBy(fn (Product $p) => $p->parent_id ?? $p->id)
            ->map(function ($group, $key) use ($waiting) {
                $head = $group->firstWhere('id', $key) ?? $group->first()->parent ?? $group->first();

                return ['product' => $head, 'sizes' => $group->where('id', '!=', $head->id)->filter(fn ($p) => $waiting->has($p->id))->map(fn ($p) => ['name' => $p->variantLabel(), 'waiting' => (int) $waiting[$p->id]->waiting])->values(),
                    'waiting' => $group->sum(fn ($p) => (int) ($waiting[$p->id]->waiting ?? 0)), 'last_at' => $group->map(fn ($p) => $waiting[$p->id]->last_at ?? null)->filter()->max(),
                    'unavailable' => BackInStock::unavailable($head) || $group->contains(fn ($p) => $p->isUnavailable())];
            })->sortByDesc('waiting')->values();

        return view('products-waitlist', [
            'rows' => $rows,
            'notified' => ProductAlert::query()->where('establishment_id', $est)->whereNotNull('notified_at')->where('notified_at', '>=', now()->subDays(30))->count(),
        ]);
    }

    /** أتحه الآن: يلغي «غير متاح حاليًا» عن الصنف وأحجامه، فيصل التنبيه لكل من ينتظره */
    public function available(Request $request, int $product): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $p = Product::withoutGlobalScope('templates')->where('establishment_id', $request->user()->establishment_id)->findOrFail($product);
        $all = Product::withoutGlobalScope('templates')->where(fn ($q) => $q->whereKey($p->id)->orWhere('parent_id', $p->id))->whereNotNull('unavailable_at')->get();
        $all->each(fn (Product $x) => $x->forceFill(['unavailable_at' => null, 'back_at' => null])->save());
        // لم يكن موقوفًا (انتظار قديم): يُرسل التنبيه مباشرة
        if ($all->isEmpty()) {
            \App\Jobs\NotifyBackInStock::dispatch($p->id);
        }

        return back()->with('status', __('أُتيح «:name»، ويصل التنبيه لمن ينتظره.', ['name' => $p->name]));
    }
}
