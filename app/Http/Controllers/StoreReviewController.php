<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductReview;
use App\Services\ProductReviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** تقييم العميل لمشترياته من رابط طلبه، وقائمة التقييمات في صفحة المنتج (TAS-2843) */
class StoreReviewController extends Controller
{
    public function __construct(private ProductReviews $reviews) {}

    /** صفحة التقييم: كل منتج في الطلب بنجومه وتعليقه وصورته، أو ما كتبه العميل سابقًا */
    public function form(string $token): View
    {
        $order = $this->order($token);

        return view('store.review', app(StorefrontController::class)->sharedFor($order->store) + [
            'order' => $order, 'open' => ProductReviews::reviewable($order), 'set' => $set = ProductReviews::settings($order->store),
            'lines' => ProductReviews::lines($order)->map(fn ($l) => $l + ['editable' => ! $l['review'] || ProductReviews::canEdit($l['review'], $set)]),
        ]);
    }

    public function save(Request $request, string $token): RedirectResponse
    {
        $order = $this->order($token);
        $data = $request->validate([
            'r' => ['required', 'array', 'max:200'],
            'r.*.rating' => ['nullable', 'integer', 'between:1,5'],
            'r.*.body' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'array', 'max:200'],
            'photo.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
        ], [], ['r.*.body' => __('التعليق'), 'photo.*' => __('الصورة')]);
        if (! collect($data['r'])->contains(fn ($r) => ! empty($r['rating']))) {
            return back()->withInput()->with('error', __('اختر عدد النجوم لمنتج واحد على الأقل.'));
        }
        try {
            $n = $this->reviews->save($order, $data['r'], $request->file('photo', []));
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
        if (! $n) {
            return back()->with('error', __('انتهت مدة تعديل التقييم.'));
        }

        return redirect(\App\Support\StoreDomain::route('store.review', $token))
            ->with('status', ProductReviews::settings($order->store)['auto'] ? __('شكرًا لك! نُشر تقييمك في صفحة المنتج.') : __('شكرًا لك! يظهر تقييمك بعد مراجعة المتجر.'));
    }

    /** صفحة من تقييمات المنتج (ترتيب وتصفية بالنجوم و«المزيد») */
    public function list(Request $request, string $slug, string $product): JsonResponse
    {
        $store = $this->store($slug);
        $head = $this->head($store, $product);
        $stars = (int) $request->query('stars') ?: null;
        $sort = array_key_exists($s = (string) $request->query('sort'), ProductReviews::SORTS) ? $s : 'new';
        $rows = ProductReviews::page($head->id, $sort, $stars, (int) $request->query('page', 1));

        return response()->json([
            'html' => view('store.review-items', ['rows' => $rows, 'store' => $store])->render(),
            'next' => $rows->hasMorePages() ? $rows->currentPage() + 1 : null,
            'total' => $rows->total(),
        ]);
    }

    /** صورة التقييم المنشور */
    public function photo(string $slug, string $file): BinaryFileResponse
    {
        $store = $this->store($slug);
        $review = ProductReview::where('online_store_id', $store->id)->where('status', 'published')->where('photo', 'like', '%/'.$file)->first();
        abort_unless($review && Storage::disk('local')->exists($review->photo), 404);

        return response()->file(Storage::disk('local')->path($review->photo), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=86400']);
    }

    private function order(string $token): OnlineOrder
    {
        return OnlineOrder::with('store.establishment', 'items.product.parent')->where('public_token', $token)->firstOrFail();
    }

    private function store(string $slug): OnlineStore
    {
        $store = OnlineStore::with('establishment')->where('slug', $slug)->firstOrFail();
        abort_unless(ProductReviews::on($store), 404);

        return $store;
    }

    private function head(OnlineStore $store, string $product): Product
    {
        $p = Product::withTemplates()->where('establishment_id', $store->establishment_id)->where('public_id', $product)->firstOrFail();

        return $p->parent_id ? Product::withTemplates()->findOrFail($p->parent_id) : $p;
    }
}
