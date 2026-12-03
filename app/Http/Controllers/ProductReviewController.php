<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\ProductReview;
use App\Services\ProductReviews;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** «التقييمات» في المتجر الإلكتروني (TAS-2843): مراجعة تقييمات العملاء ونشرها وإخفاؤها والرد عليها */
class ProductReviewController extends Controller
{
    public const TABS = ['pending' => 'بانتظار المراجعة', 'published' => 'المنشورة', 'hidden' => 'المخفية', 'all' => 'الكل'];

    public function __construct(private ProductReviews $reviews) {}

    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $stores = OnlineStore::where('establishment_id', $est)->orderBy('id')->get()->keyBy('id');
        $store = $stores->get((int) $request->query('store'));
        $base = ProductReview::whereIn('online_store_id', $store ? [$store->id] : $stores->keys());
        $counts = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $tab = array_key_exists($t = (string) $request->query('tab'), self::TABS) ? $t : (($counts['pending'] ?? 0) ? 'pending' : 'all');
        $q = trim((string) $request->query('q'));
        $stars = (int) $request->query('stars');
        $rows = (clone $base)->with('product:id,public_id,name,name_en,image_path,created_at', 'variant:id,parent_id,variant_values,name,name_en', 'order:id,public_id,number', 'party:id,public_id,name')
            ->when($tab !== 'all', fn ($w) => $w->where('status', $tab))
            ->when($stars >= 1 && $stars <= 5, fn ($w) => $w->where('rating', $stars))
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('author', 'like', '%'.$q.'%')->orWhere('body', 'like', '%'.$q.'%')
                ->orWhereHas('product', fn ($p) => $p->withoutGlobalScope('templates')->where(fn ($p) => $p->where('name', 'like', '%'.$q.'%')->orWhere('name_en', 'like', '%'.$q.'%')))))
            ->latest('id')->paginate(30)->withQueryString();
        $published = (clone $base)->where('status', 'published');

        return view('online-stores-reviews', ['stores' => $stores, 'store' => $store, 'tab' => $tab, 'q' => $q, 'stars' => $stars, 'rows' => $rows,
            'counts' => $counts->all() + ['all' => (int) $counts->sum()],
            'avg' => (clone $published)->count() ? round((float) (clone $published)->avg('rating'), 1) : null, 'published' => (clone $published)->count(),
            'week' => (clone $base)->where('created_at', '>=', now()->subDays(7))->count()]);
    }

    public function settings(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $data = $request->validate([
            'on' => ['required', 'boolean'], 'auto' => ['required', 'boolean'], 'photos' => ['required', 'boolean'], 'request' => ['required', 'boolean'],
            'edit_days' => ['required', 'integer', Rule::in(ProductReviews::EDIT_DAYS)],
            'delay' => ['required', 'integer', Rule::in(ProductReviews::DELAYS)],
        ]);
        if ($data['on'] && Addons::isPaid('store_reviews') && ! Addons::subscribed($store->establishment, 'store_reviews')) {
            return back()->with('error', __('«:name» إضافة مدفوعة: اشترك فيها أولًا.', ['name' => __(Addons::name('store_reviews'))]));
        }
        $list = $store->addons ?? Addons::STORE_DEFAULT; // التشغيل هو إضافة «تقييمات المنتجات» نفسها (TAS-3008)
        $store->update(['addons' => $data['on'] ? array_values(array_unique([...$list, 'store_reviews'])) : array_values(array_diff($list, ['store_reviews'])),
            'reviews' => ['on' => (bool) $data['on'], 'auto' => (bool) $data['auto'], 'photos' => (bool) $data['photos'], 'request' => (bool) $data['request'],
                'edit_days' => (int) $data['edit_days'], 'delay' => (int) $data['delay']]]);

        return back()->with('status', __('حُفظت إعدادات التقييمات.'));
    }

    public function status(Request $request, ProductReview $review): RedirectResponse
    {
        $this->own($request, $review);
        $status = $request->validate(['status' => ['required', Rule::in(['published', 'hidden'])]])['status'];
        $this->reviews->setStatus($review, $status);

        return back()->with('status', $status === 'published' ? __('نُشر التقييم في صفحة المنتج.') : __('أُخفي التقييم من المتجر.'));
    }

    public function reply(Request $request, ProductReview $review): RedirectResponse
    {
        $this->own($request, $review);
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:1000']], [], ['reply' => __('الرد')]);
        $this->reviews->reply($review, $data['reply'] ?? null);

        return back()->with('status', filled($data['reply'] ?? null) ? __('حُفظ ردك ويظهر تحت التقييم.') : __('حُذف الرد.'));
    }

    public function photo(Request $request, ProductReview $review): BinaryFileResponse
    {
        $this->own($request, $review);
        abort_unless($review->photo && Storage::disk('local')->exists($review->photo), 404);

        return response()->file(Storage::disk('local')->path($review->photo), ['Content-Type' => 'image/webp']);
    }

    private function own(Request $request, ProductReview $review): void
    {
        abort_if($review->establishment_id !== $request->user()->establishment_id, 404);
    }
}
