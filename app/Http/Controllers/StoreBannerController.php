<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StoreBanner;
use App\Services\Preorders;
use App\Services\StoreBanners;
use App\Support\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** البنرات الإعلانية للمتجر (TAS-2838): الإضافة والتعديل والحذف والإحصاء */
class StoreBannerController extends Controller
{
    public function index(Request $request, OnlineStore $store): View
    {
        $this->own($request, $store);

        return view('online-store-banners', [
            'store' => $store,
            'banners' => StoreBanner::with('category')->where('online_store_id', $store->id)->orderBy('placement')->orderBy('sort')->orderBy('id')->get(),
            'options' => StoreBanners::options($store),
        ]);
    }

    public function store(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        if (StoreBanner::where('online_store_id', $store->id)->count() >= StoreBanner::MAX_PER_STORE) {
            return back()->with('error', __('وصلت إلى الحد الأقصى للبنرات (:n).', ['n' => StoreBanner::MAX_PER_STORE]));
        }
        StoreBanner::create($this->validated($request, $store) + ['online_store_id' => $store->id]);

        return back()->with('status', __('تمت إضافة البنر.'));
    }

    public function update(Request $request, OnlineStore $store, StoreBanner $banner): RedirectResponse
    {
        $this->own($request, $store, $banner);
        $banner->update($this->validated($request, $store, $banner));

        return back()->with('status', __('تم حفظ البنر.'));
    }

    public function destroy(Request $request, OnlineStore $store, StoreBanner $banner): RedirectResponse
    {
        $this->own($request, $store, $banner);
        Storage::disk('local')->delete(array_filter([$banner->image, $banner->image_mobile]));
        $banner->delete();

        return back()->with('status', __('تم حذف البنر.'));
    }

    /** إيقاف البنر أو تشغيله من القائمة */
    public function toggle(Request $request, OnlineStore $store, StoreBanner $banner): RedirectResponse
    {
        $this->own($request, $store, $banner);
        $banner->update(['is_active' => ! $banner->is_active]);

        return back()->with('status', $banner->is_active ? __('تم تشغيل البنر.') : __('تم إيقاف البنر.'));
    }

    /** إعادة عدّادي الظهور والنقر إلى الصفر (مثلًا بعد تغيير الصورة) */
    public function resetStats(Request $request, OnlineStore $store, StoreBanner $banner): RedirectResponse
    {
        $this->own($request, $store, $banner);
        $banner->update(['impressions' => 0, 'clicks' => 0]);

        return back()->with('status', __('تم تصفير الإحصاء.'));
    }

    private function validated(Request $request, OnlineStore $store, ?StoreBanner $banner = null): array
    {
        $image = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];
        $d = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['nullable', Rule::in(array_keys(StoreBanner::KINDS))],
            'advertiser' => ['nullable', 'required_if:kind,paid', 'string', 'max:80'],
            'ad_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'placement' => ['required', Rule::in(array_keys(StoreBanner::PLACEMENTS))],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $store->establishment_id)],
            'after_row' => ['nullable', 'integer', 'min:1', 'max:20'],
            'target_type' => ['required', Rule::in(array_keys(StoreBanner::TARGETS))],
            'target_id' => ['nullable', 'integer'],
            'target_url' => ['nullable', 'required_if:target_type,url', 'string', 'max:300', 'regex:#^(https://|/)#'],
            'image_file' => $banner ? $image : ['required', ...array_slice($image, 1)], // الإضافة تحتاج صورة
            'mobile_file' => $image,
            'remove_mobile' => ['nullable', 'boolean'],
            'title' => ['nullable', 'string', 'max:80'],
            'title_en' => ['nullable', 'string', 'max:80'],
            'subtitle' => ['nullable', 'string', 'max:140'],
            'subtitle_en' => ['nullable', 'string', 'max:140'],
            'button' => ['nullable', 'string', 'max:30'],
            'button_en' => ['nullable', 'string', 'max:30'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'image_file.required' => __('اختر صورة البنر.'),
            'target_url.regex' => __('الرابط يبدأ بـ https:// أو /.'),
            'target_url.required_if' => __('اكتب الرابط.'),
            'advertiser.required_if' => __('اكتب اسم المعلن.'),
            'image_file.max' => __('الصورة أكبر من 8 ميغابايت.'),
            'mobile_file.max' => __('الصورة أكبر من 8 ميغابايت.'),
        ]);

        $kind = $d['kind'] ?? 'free';
        // إعلان الشراء المسبق يفتح منتجًا مفعّلًا له الشراء المسبق
        if ($kind === 'preorder') {
            $d['target_type'] = 'product';
            $pre = Product::where('establishment_id', $store->establishment_id)->find((int) ($d['target_id'] ?? 0));
            if (! $pre || ! Preorders::on($pre)) {
                throw ValidationException::withMessages(['target_id' => __('اختر منتجًا مفعّلًا له الشراء المسبق (من نافذة الصنف ← المتجر الإلكتروني).')]);
            }
        }
        $type = $d['target_type'];
        $targetId = in_array($type, ['none', 'url'], true) ? null : (int) ($d['target_id'] ?? 0);
        if (! StoreBanners::validTarget($store, $type, $targetId)) {
            throw ValidationException::withMessages(['target_id' => __('اختر وجهة البنر.')]);
        }
        $starts = $this->riyadhTime($d['starts_at'] ?? null);
        $ends = $this->riyadhTime($d['ends_at'] ?? null);
        if ($starts && $ends && $ends <= $starts) {
            throw ValidationException::withMessages(['ends_at' => __('نهاية المدة يجب أن تكون بعد بدايتها.')]);
        }

        $out = [
            'name' => trim($d['name']),
            'kind' => $kind,
            'advertiser' => $kind === 'paid' ? trim($d['advertiser']) : null,
            'ad_price' => $kind === 'paid' && isset($d['ad_price']) ? round((float) $d['ad_price'], 2) : null,
            'placement' => $d['placement'],
            // القسم لأماكن الأقسام وصفحة المنتج فقط
            'category_id' => in_array($d['placement'], StoreBanner::CATEGORY_PLACEMENTS, true) ? ($d['category_id'] ?? null) : null,
            'after_row' => (int) ($d['after_row'] ?? 2),
            'target_type' => $type,
            'target_id' => $targetId,
            'target_url' => $type === 'url' ? $d['target_url'] : null,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'sort' => (int) ($d['sort'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
        foreach (['title', 'title_en', 'subtitle', 'subtitle_en', 'button', 'button_en'] as $k) {
            $out[$k] = filled($d[$k] ?? null) ? trim($d[$k]) : null;
        }

        // الصور: الجديدة تحل محل القديمة وتُحذف القديمة من القرص
        $old = [];
        if ($file = $request->file('image_file')) {
            $out['image'] = ProductImage::storeBanner($store->establishment_id, $file);
            $old[] = $banner?->image;
        }
        if ($file = $request->file('mobile_file')) {
            $out['image_mobile'] = ProductImage::storeBanner($store->establishment_id, $file);
            $old[] = $banner?->image_mobile;
        } elseif ($request->boolean('remove_mobile')) {
            $out['image_mobile'] = null;
            $old[] = $banner?->image_mobile;
        }
        if ($old = array_filter($old)) {
            Storage::disk('local')->delete($old);
        }

        return $out;
    }

    private function riyadhTime(?string $v): ?string
    {
        return filled($v) ? Carbon::parse($v, 'Asia/Riyadh')->format('Y-m-d H:i') : null;
    }

    private function own(Request $request, OnlineStore $store, ?StoreBanner $banner = null): void
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        abort_if($banner && $banner->online_store_id !== $store->id, 404);
    }
}
