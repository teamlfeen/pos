<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\OnlineStore;
use App\Models\StoreBadge;
use App\Support\IconLibrary;
use App\Support\StoreMarks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * شارات ذيل المتجر والعلامات التجارية (TAS-2962) من «تصميم المتجر ← التذييل»: إضافة الشارة وتعديلها وحذفها وترتيبها وإخفاؤها،
 * وشعار كل علامة واسمها الإنجليزي وظهورها وترتيبها، وإضافة علامة جديدة بشعارها.
 */
class StoreMarkController extends Controller
{
    public function saveBadge(Request $request, OnlineStore $store, ?StoreBadge $badge = null): RedirectResponse
    {
        $this->own($request, $store, $badge);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:60'],
            'title_en' => ['nullable', 'string', 'max:60'],
            'subtitle' => ['nullable', 'string', 'max:80'],
            'subtitle_en' => ['nullable', 'string', 'max:80'],
            'link' => ['nullable', 'string', 'max:300', 'regex:#^https?://#i'],
            'image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_image' => ['boolean'],
            'is_visible' => ['boolean'],
            // الأيقونة (TAS-3776): الوضع، ومفتاح المكتبة، وشركة الشحن
            'icon_mode' => ['nullable', Rule::in(array_keys(StoreMarks::BADGE_ICONS))],
            'icon_key' => ['nullable', 'required_if:icon_mode,icon', 'string', 'max:60', fn ($a, $v, $fail) => IconLibrary::has($v) || $fail(__('اختر أيقونة من المكتبة.'))],
            'carrier' => ['nullable', 'required_if:icon_mode,carrier', Rule::in(array_keys(StoreMarks::carrierChoices()))],
        ], ['link.regex' => __('الرابط يبدأ بـ https://'), 'icon_key.required_if' => __('اختر أيقونة من المكتبة.'), 'carrier.required_if' => __('اختر شركة الشحن.')],
            ['title' => __('نص الشارة'), 'image' => __('الصورة'), 'carrier' => __('شركة الشحن')]);
        $mode = $data['icon_mode'] ?? ($request->hasFile('image') ? 'image' : null);
        if (! $badge && StoreBadge::where('online_store_id', $store->id)->count() >= StoreBadge::MAX) {
            throw ValidationException::withMessages(['title' => __('الحد :n شارة لكل متجر.', ['n' => StoreBadge::MAX])]);
        }
        $badge ??= new StoreBadge(['online_store_id' => $store->id, 'sort' => (int) StoreBadge::where('online_store_id', $store->id)->max('sort') + 1]);
        $image = $badge->image;
        // وضع غير «صورة» يحذف الصورة الحالية، و«صورة» بلا صورة محفوظة يحتاج ملفًا
        if ($request->hasFile('image') || $request->boolean('remove_image') || ($mode && $mode !== 'image' && $image)) {
            StoreMarks::delete($image);
            $image = $request->hasFile('image') && in_array($mode, [null, 'image'], true) ? StoreMarks::store($store->establishment_id, $request->file('image')) : null;
        }
        if ($mode === 'image' && ! $image) {
            throw ValidationException::withMessages(['image' => __('ارفع الصورة أو اختر نوعًا آخر للأيقونة.')]);
        }
        $icon = match ($mode) {
            null => $badge->icon, // نماذج قديمة بلا الحقل تُبقي الأيقونة
            'auto', 'image' => null,
            'icon' => $data['icon_key'],
            'carrier' => 'carrier:'.$data['carrier'],
            default => $mode, // none | pickup
        };
        $badge->fill([
            'title' => trim($data['title']), 'title_en' => $this->str($data['title_en'] ?? null), 'subtitle' => $this->str($data['subtitle'] ?? null),
            'subtitle_en' => $this->str($data['subtitle_en'] ?? null), 'link' => $this->str($data['link'] ?? null), 'image' => $image, 'icon' => $icon,
            'is_visible' => $request->boolean('is_visible', true),
        ])->save();

        return $this->back($store, __('حُفظت شارة «:name».', ['name' => $badge->title]));
    }

    public function badgeAction(Request $request, OnlineStore $store, StoreBadge $badge): RedirectResponse
    {
        $this->own($request, $store, $badge);
        $action = $request->validate(['action' => ['required', Rule::in(['up', 'down', 'toggle', 'delete'])]])['action'];
        match ($action) {
            'up', 'down' => StoreMarks::move(StoreMarks::badges($store, true), $badge->id, $action === 'up' ? -1 : 1),
            'toggle' => $badge->update(['is_visible' => ! $badge->is_visible]),
            'delete' => tap($badge, fn ($b) => StoreMarks::delete($b->image))->delete(),
        };

        return $this->back($store, $action === 'delete' ? __('حُذفت الشارة.') : __('تم تحديث الشارات.'));
    }

    /** علامة جديدة (أو موجودة بالاسم نفسه) أو تعديل علامة: الشعار والاسم الإنجليزي والظهور في المتجر */
    public function saveBrand(Request $request, OnlineStore $store, ?Brand $brand = null): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($brand && $brand->establishment_id !== $store->establishment_id, 404);
        $data = $request->validate([
            'name' => [$brand ? 'nullable' : 'required', 'string', 'max:100'],
            'name_en' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:600'],
            'description_en' => ['nullable', 'string', 'max:600'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
            'in_store' => ['boolean'],
        ], [], ['name' => __('اسم العلامة'), 'logo' => __('الشعار'), 'description' => __('نبذة عن العلامة'), 'description_en' => __('النبذة بالإنجليزية')]);
        if (! $brand) {
            $known = Brand::where('establishment_id', $store->establishment_id)->pluck('id');
            $brand = Brand::findOrFail(Brand::resolve($store->establishment_id, $data['name']));
            $known->contains($brand->id) || $brand->sort = (int) Brand::where('establishment_id', $store->establishment_id)->max('sort') + 1;
        }
        $logo = $brand->logo;
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            StoreMarks::delete($logo);
            $logo = $request->hasFile('logo') ? StoreMarks::store($store->establishment_id, $request->file('logo')) : null;
        }
        $brand->fill(['name_en' => $this->str($data['name_en'] ?? null), 'description' => $this->str($data['description'] ?? null), 'description_en' => $this->str($data['description_en'] ?? null), 'logo' => $logo, 'in_store' => $request->boolean('in_store', true)])->save();

        return $this->back($store, __('حُفظت علامة «:name».', ['name' => $brand->name]));
    }

    public function moveBrand(Request $request, OnlineStore $store, Brand $brand): RedirectResponse
    {
        $this->own($request, $store);
        abort_if($brand->establishment_id !== $store->establishment_id, 404);
        $dir = $request->validate(['action' => ['required', Rule::in(['up', 'down', 'delete'])]])['action'];
        // الحذف للعلامة التي لا أصناف لها فقط (مثل علامة أُضيفت بالخطأ)، وعلامة الأصناف تُخفى من المتجر
        if ($dir === 'delete') {
            if ($brand->products()->exists()) {
                return back()->with('error', __('لا يمكن حذف علامة «:name» لأن لها أصنافًا. أخفِها من المتجر بدلًا من ذلك.', ['name' => $brand->name]));
            }
            StoreMarks::delete($brand->logo);
            $brand->delete();

            return $this->back($store, __('حُذفت علامة «:name».', ['name' => $brand->name]));
        }
        StoreMarks::move(StoreMarks::brands($store, true), $brand->id, $dir === 'up' ? -1 : 1);

        return $this->back($store, __('تم تحديث ترتيب العلامات.'));
    }

    private function own(Request $request, OnlineStore $store, ?StoreBadge $badge = null): void
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || ($badge && $badge->online_store_id !== $store->id), 404);
    }

    private function back(OnlineStore $store, string $status): RedirectResponse
    {
        return redirect()->to(route('online-stores.design', [$store, 'tab' => 'footer']).'#store-marks')->with('status', $status);
    }

    private function str(?string $v): ?string
    {
        return filled($v) ? trim($v) : null;
    }
}
