<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\StoreTheme;
use App\Models\StoreThemeVersion;
use App\Services\CategoryTree;
use App\Services\OnlineOrderService;
use App\Services\StoreLook;
use App\Services\StorePageBlocks;
use App\Services\StoreThemes;
use App\Support\CustomTheme;
use App\Support\HelpCenterSeed;
use App\Support\StoreDomain;
use App\Support\StoreMotion;
use App\Support\StorePresets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/**
 * محرر المتجر المرئي والثيمات (TAS-3757): صفحة الثيمات، والمحرر بملء الشاشة (معاينة حية للمتجر الحقيقي ولوحة جانبية)،
 * والحفظ في نسخة العمل، والنشر، والاستعادة. المنطق في StoreThemes، والتحقق هنا.
 */
class StoreThemeController extends Controller
{
    public function index(Request $request, OnlineStore $store): View
    {
        $this->own($request, $store);
        StoreThemes::ensure($store, $request->user());
        $themes = StoreTheme::where('online_store_id', $store->id)->withCount('versions')->with('creator:id,name')
            ->orderByRaw("case when status = 'published' then 0 else 1 end")->orderByDesc('updated_at')->get();

        return view('online-store-themes', ['store' => $store, 'themes' => $themes, 'max' => StoreThemes::MAX_THEMES,
            'unpublished' => $themes->firstWhere('status', 'published') ? StoreThemes::hasUnpublished($themes->firstWhere('status', 'published')->setRelation('store', $store)) : false]);
    }

    public function store(Request $request, OnlineStore $store): RedirectResponse
    {
        $this->own($request, $store);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']], [], ['name' => __('اسم الثيم')]);
        $theme = StoreThemes::create($store, trim($data['name']), $request->user());

        return redirect()->route('online-stores.editor', [$store, $theme])->with('status', __('أُنشئ الثيم «:name» نسخة من التصميم المنشور.', ['name' => $theme->name]));
    }

    public function update(Request $request, OnlineStore $store, StoreTheme $theme): RedirectResponse|JsonResponse
    {
        $this->own($request, $store, $theme);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']], [], ['name' => __('اسم الثيم')]);
        $theme->update(['name' => trim($data['name'])]);

        return $this->done($request, __('تغيّر اسم الثيم.'), ['name' => $theme->name]);
    }

    public function duplicate(Request $request, OnlineStore $store, StoreTheme $theme): RedirectResponse
    {
        $this->own($request, $store, $theme);
        $copy = StoreThemes::duplicate($theme, $request->user());

        return redirect()->route('online-stores.themes.index', $store)->with('status', __('أُنشئ «:name».', ['name' => $copy->name]));
    }

    public function destroy(Request $request, OnlineStore $store, StoreTheme $theme): RedirectResponse
    {
        $this->own($request, $store, $theme);
        StoreThemes::delete($theme);

        return redirect()->route('online-stores.themes.index', $store)->with('status', __('حُذف الثيم.'));
    }

    public function publish(Request $request, OnlineStore $store, StoreTheme $theme): RedirectResponse|JsonResponse
    {
        $this->own($request, $store, $theme);
        StoreThemes::publish($theme, $request->user());

        return $this->done($request, __('نُشر «:name»، ويراه عملاؤك الآن.', ['name' => $theme->name]), ['versions' => $this->versions($theme)]);
    }

    public function restore(Request $request, OnlineStore $store, StoreTheme $theme, StoreThemeVersion $version): RedirectResponse|JsonResponse
    {
        $this->own($request, $store, $theme);
        abort_if($version->store_theme_id !== $theme->id, 404);
        StoreThemes::restore($theme, $version, $request->user());

        return $this->done($request, $theme->isPublished() ? __('استُعيدت النسخة ونُشرت.') : __('استُعيدت النسخة في المسودة.'),
            ['state' => StoreThemes::editorState($store, (array) $theme->settings), 'versions' => $this->versions($theme)]);
    }

    /** المحرر بملء الشاشة: الثيم المنشور افتراضيًا */
    public function editor(Request $request, OnlineStore $store, ?StoreTheme $theme = null): View
    {
        $this->own($request, $store, $theme);
        $published = StoreThemes::ensure($store, $request->user());
        $theme ??= $published;
        $theme->setRelation('store', $store);
        $user = $request->user();
        $catalog = OnlineOrderService::catalogQuery($store);
        // منتج للمعاينة: صنف مخزني بصورة أولًا (الخدمات والأطقم قد لا تظهر في المتجر)
        $productId = (clone $catalog)->whereNull('parent_id')->where('type', 'stock')->orderByRaw('case when image_path is null then 1 else 0 end')->orderBy('name')->value('public_id')
            ?? (clone $catalog)->whereNull('parent_id')->orderBy('name')->value('public_id');
        $catId = (clone $catalog)->whereNotNull('category_id')->reorder()->value('category_id');
        $cat = $catId ? Category::find($catId, ['id', 'public_id', 'name']) : null;
        $pages = [
            'home' => $store->url(),
            'product' => $productId ? StoreDomain::route('store.product', [$store->slug, $productId]) : null,
            'category' => $cat ? StorefrontController::categoryUrl($store, $cat->public_id, $cat->name) : StoreDomain::route('store.products', [$store->slug]),
            'cart' => StoreDomain::route('store.cart', [$store->slug]),
        ];
        $tr = fn (array $a) => array_map(fn ($v) => is_array($v) ? array_map('__', $v) : __($v), $a);
        // بيانات روابط التذييل كما في صفحة التصميم
        $products = (clone $catalog)->with('parent:id,name')->orderBy('name')->limit(500)->get(['id', 'public_id', 'name', 'parent_id', 'variant_values']);
        $linkData = [
            'kinds' => collect(OnlineStore::LINK_KINDS)->map(fn ($l) => __($l)),
            'page' => $store->pages()->get()->map(fn ($p) => ['v' => $p->slug, 't' => $p->title.($p->is_active ? '' : ' ('.__('مخفية').')')])->values(),
            'category' => CategoryTree::flat($store->establishment_id)->map(fn ($c) => ['v' => $c->public_id, 't' => $c->path_label])->values(),
            'product' => $products->map(fn ($p) => ['v' => $p->public_id, 't' => $p->parent ? $p->parent->name.' — '.$p->variantLabel() : $p->name])->values(),
        ];

        return view('online-store-editor', [
            'store' => $store, 'theme' => $theme, 'published' => $published,
            'themes' => StoreTheme::where('online_store_id', $store->id)->orderByDesc('updated_at')->get(['id', 'public_id', 'name', 'status']),
            'state' => StoreThemes::editorState($store, (array) $theme->settings),
            'versions' => $this->versions($theme),
            'token' => StoreThemes::token($theme, $user),
            'pages' => $pages, 'linkData' => $linkData,
            'unpublished' => StoreThemes::hasUnpublished($theme),
            'canCode' => $user->can('store-code'),
            'codeHelp' => route('help.article', ['online-store', HelpCenterSeed::CODE_SLUG]),
            'blockOptions' => StorePageBlocks::editorOptions($store),
            'blockLabels' => StorePageBlocks::editorLabels(),
            'opts' => [
                'sections' => $tr(OnlineStore::SECTIONS), 'blockTypes' => collect(StoreThemes::BLOCK_TYPES)->mapWithKeys(fn ($t) => [$t => $tr(StorePageBlocks::TYPES[$t])])->all(),
                'pages' => $tr(StoreThemes::PAGES), 'main' => $tr(StoreThemes::MAIN_LABELS), 'options' => $tr(StoreThemes::OPTIONS),
                'fonts' => collect(CustomTheme::FONTS)->map(fn ($f) => __($f[0]))->all(), 'scales' => $tr(StoreLook::TEXT_SCALES), 'headings' => $tr(StoreLook::HEADING_SIZES),
                'modes' => $tr(StoreLook::THEME_MODES), 'reveals' => $tr(StoreMotion::REVEALS), 'cursors' => $tr(StoreMotion::CURSORS), 'counters' => $tr(StoreMotion::COUNTERS), 'fits' => $tr(StoreLook::CARD_FITS), 'headAligns' => $tr(StoreLook::HEAD_ALIGN),
                // الأقسام الأساسية التي لها إعدادات أوسع في صفحة التصميم
                'advanced' => collect(['banners' => 'home', 'promos' => null, 'categories' => 'categories', 'featured' => 'featured', 'steps' => 'home', 'announcement' => 'home', 'payments' => null])
                    ->map(fn ($tab, $k) => $k === 'promos' ? route('online-stores.banners', $store) : ($k === 'payments' ? route('online-stores.payments', $store) : route('online-stores.design', [$store, 'device' => in_array($tab, ['featured'], true) ? 'general' : 'desktop', 'tab' => $tab])))->all(),
                'featured' => $catalog->whereIn('id', $store->designed(null)['featured'])->pluck('public_id')->all(),
                'devices' => collect(OnlineStore::DESIGN_DEVICES)->map(fn ($l) => __($l))->all(),
                // محرر الثيم (TAS-4277)
                'weights' => $tr(StoreLook::HEAD_WEIGHTS), 'radii' => $tr(StoreLook::UI_RADIUS), 'shadows' => $tr(StoreLook::UI_SHADOWS), 'spaces' => $tr(StoreLook::SPACES),
                'gradients' => $tr(StoreLook::GRADIENTS), 'motions' => $tr(StoreLook::MOTION_LEVELS),
                'card' => collect(StoreThemes::CARD_KEYS)->map(fn ($l) => $tr($l))->all(), 'header' => collect(StoreThemes::HEADER_SHAPE)->map(fn ($l) => $tr($l))->all(),
                'navStyles' => $tr(OnlineStore::NAV_STYLES), 'pdpOpen' => $tr(OnlineStore::PDP_OPEN),
            ],
            'presets' => StorePresets::forEditor($store->establishment),
            'urls' => [
                'save' => route('online-stores.themes.save', [$store, $theme]), 'draft' => route('online-stores.themes.draft', [$store, $theme]),
                'publish' => route('online-stores.themes.publish', [$store, $theme]), 'upload' => route('online-stores.pages.image', $store), 'frames' => route('online-stores.pages.frames', $store),
                'restore' => route('online-stores.themes.restore', [$store, $theme, 0]), 'rename' => route('online-stores.themes.update', [$store, $theme]),
            ],
        ]);
    }

    /** حفظ التغييرات في نسخة العمل (لا يراها العملاء قبل النشر) */
    public function save(Request $request, OnlineStore $store, StoreTheme $theme): JsonResponse
    {
        $this->own($request, $store, $theme);
        $state = $this->state($request);
        $removed = StoreThemes::sanitizeCss((string) ($state['code']['css'] ?? ''))[1];
        StoreThemes::save($theme, $state, $request->user());
        $theme->setRelation('store', $store->fresh());

        return response()->json([
            'message' => $theme->isPublished() ? __('حُفظت التغييرات في المسودة. اضغط «نشر» لتظهر لعملائك.') : __('حُفظت التغييرات.'),
            'unpublished' => StoreThemes::hasUnpublished($theme) || ! $theme->isPublished(),
            'css_removed' => $request->user()->can('store-code') ? array_map(fn ($c) => __(StoreThemes::CSS_REMOVED[$c]), $removed) : [],
            'state' => StoreThemes::editorState($store, (array) $theme->settings),
        ]);
    }

    /** المعاينة قبل الحفظ: المسودة في الذاكرة المؤقتة، والأنماط الجديدة لتطبيقها فورًا في الإطار */
    public function draft(Request $request, OnlineStore $store, StoreTheme $theme): JsonResponse
    {
        $this->own($request, $store, $theme);
        $device = $request->validate(['device' => ['nullable', 'in:desktop,mobile']])['device'] ?? 'desktop';
        $settings = StoreThemes::applyEditor((array) $theme->settings, $this->state($request), $request->user()->can('store-code'));
        StoreThemes::putDraft($theme, $request->user(), $settings);

        return response()->json(['css' => StoreThemes::cssParts($store, $settings, $device)]);
    }

    /** حالة المحرر من الطلب بعد التحقق، وروابط التذييل مطبّعة بقواعد صفحة التصميم نفسها */
    private function state(Request $request): array
    {
        $groupRules = array_filter(OnlineOrderController::footerRules(), fn ($k) => str_starts_with($k, 'footer.groups'), ARRAY_FILTER_USE_KEY);
        $data = $request->validate([
            'state' => ['required', 'array'],
            'state.sections' => ['nullable', 'array'], 'state.layouts' => ['nullable', 'array'], 'state.options' => ['nullable', 'array'],
            'state.brand' => ['nullable', 'array'], 'state.style' => ['nullable', 'array'], 'state.header' => ['nullable', 'array'],
            'state.fit' => ['nullable', 'string'], 'state.card' => ['nullable', 'array'], 'state.nav' => ['nullable', 'array'], 'state.pdp' => ['nullable', 'array'],
            'state.code' => ['nullable', 'array'],
            'state.code.css' => ['nullable', 'string', 'max:'.StoreThemes::CSS_MAX],
            'state.code.js' => ['nullable', 'string', 'max:'.StoreThemes::JS_MAX],
            'footer' => ['nullable', 'array'],
            ...$groupRules,
        ], ['state.code.css.max' => __('كود CSS أطول من 50 كيلوبايت.'), 'state.code.js.max' => __('كود JavaScript أطول من 50 كيلوبايت.')]);
        // الحالة كاملة بعد التحقق (validated يُسقط ما لا قاعدة له داخل المصفوفات)، وتطبيعها في StoreThemes
        $state = Arr::except((array) $request->input('state'), ['footer_groups']);
        if ($request->has('footer')) {
            $state['footer_groups'] = OnlineOrderController::footerFrom(['groups' => $data['footer']['groups'] ?? []])['groups'];
        }

        return $state;
    }

    private function versions(StoreTheme $theme): array
    {
        return $theme->versions()->with('creator:id,name')->orderByDesc('id')->limit(StoreThemes::KEEP_VERSIONS)->get()
            ->map(fn ($v) => ['id' => $v->id, 'note' => __(StoreThemes::NOTES[$v->note] ?? $v->note ?? ''), 'by' => $v->creator?->name, 'at' => $v->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')])->all();
    }

    private function done(Request $request, string $message, array $extra = []): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $message] + $extra) : back()->with('status', $message);
    }

    /** متجر منشأة أخرى أو ثيم متجر آخر = غير موجود */
    private function own(Request $request, OnlineStore $store, ?StoreTheme $theme = null): void
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || ($theme && $theme->online_store_id !== $store->id), 404);
    }
}
