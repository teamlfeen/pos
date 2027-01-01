<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductBranchPrice;
use App\Models\TableRequest;
use App\Services\BranchMenu;
use App\Services\MenuOrdering;
use App\Services\MenuPayments;
use App\Services\MenuSlug;
use App\Services\StorePageBlocks;
use App\Support\Addons;
use App\Support\CustomTheme;
use App\Support\MenuArt;
use App\Support\MenuDesign;
use App\Support\QrLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * صفحة «المنيو الإلكتروني»: رابط قائمة كل فرع ورمزها، وطرق الطلب منها (محلي، استلام، من السيارة، توصيل) بشروط كل طريقة.
 * المنشأة بلا نشاط مطعم ترى كيف تُفعّله بدل أن تختفي الصفحة.
 */
class MenuSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $est = $user->establishment;
        $branches = Branch::with('activity:id,mode')->where(['establishment_id' => $est->id, 'is_active' => true])->whereIn('id', $user->branchIds())->orderBy('name')->get();
        // فروع قناة «المنيو الإلكتروني» (TAS-3866)، والفرع المناسب بلا هذه القناة يُذكر ليفعّلها من نافذة الفرع
        [$food, $noMenu] = $branches->filter(fn ($b) => self::menuMode($b, $est))->partition(fn ($b) => $b->hasChannel('menu'));
        $food = $food->values();
        $branchId = $request->integer('branch') ?: $food->first()?->id;
        $branch = $food->firstWhere('id', $branchId) ?? $food->first();

        return view('settings.menu', [
            'addon' => Addons::on($est, 'restaurant') || Addons::on($est, 'digital_menu'), 'branches' => $food, 'branch' => $branch, 'noMenu' => $noMenu->pluck('name'),
            'settings' => $branch ? MenuOrdering::settings($branch) : null,
            // الطرق الإلكترونية الجاهزة في حساب الدفع (TAS-3389)
            'payReady' => $branch ? app(MenuPayments::class)->ready(app(MenuPayments::class)->store($branch)) : [],
            'payNames' => ['cards' => __('البطاقات، Apple Pay'), 'tabby' => __('تابي'), 'tamara' => __('تمارا'), 'mispay' => 'MISpay', 'neo' => 'NEO'],
            'menuDomain' => $est->domains()->where('purpose', 'menu')->first(),
            'tables' => $branch ? $branch->diningTables()->where('is_active', true)->count() : 0,
            'today' => $branch ? TableRequest::query()->where('branch_id', $branch->id)->whereNotNull('service')->where('created_at', '>=', now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone')))
                ->selectRaw('service, COUNT(*) as n')->groupBy('service')->pluck('n', 'service')->map(fn ($n) => (int) $n)->all() : [],
        ]);
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $user = $request->user();
        abort_unless($branch->establishment_id === $user->establishment_id && $user->branchIds()->contains($branch->id), 404);
        $data = $request->validate(MenuOrdering::rules(), [
            'ordering.points.required_if_accepted' => __('أضف نقطة استلام واحدة على الأقل، أو أوقف نقطة الاستلام.'),
        ], [
            'ordering.delivery.fee' => __('رسوم التوصيل'), 'ordering.delivery.min' => __('الحد الأدنى للطلب'), 'ordering.delivery.area' => __('منطقة التوصيل'),
            'ordering.point.name' => __('اسم نقطة الاستلام'), 'ordering.points.*.name' => __('اسم نقطة الاستلام'), 'ordering.points.*.photo' => __('صورة نقطة الاستلام'),
            'ordering.points.*.map' => __('رابط خرائط Google'), 'ordering.points' => __('نقاط الاستلام'),
        ]);
        // ترتيب نقاط الاستلام كما في النموذج: validate() يبني المصفوفة بترتيب القواعد فتتبدل النقاط التي تختلف حقولها (TAS-3234)
        if (isset($data['ordering']['points'])) {
            $data['ordering']['points'] = array_values(array_filter(array_map(fn ($k) => $data['ordering']['points'][$k] ?? null, array_keys((array) $request->input('ordering.points', [])))));
        }
        MenuOrdering::save($branch, $data['ordering'] ?? []);
        $on = MenuOrdering::enabled($branch->refresh());

        return redirect()->route('menu-settings.index', ['branch' => $branch->id])->with('status', $on
            ? __('حُفظت طرق الطلب في منيو «:b»: :m.', ['b' => $branch->name, 'm' => implode(__('، '), array_map(fn ($m) => MenuOrdering::label($branch, $m), $on))])
            : __('حُفظت إعدادات منيو «:b». المنيو للعرض فقط حتى تفعّل طريقة طلب.', ['b' => $branch->name]));
    }

    /** امتداد رابط المنيو (TAS-3044): menu.lfeen.com/{slug}، والفارغ يعيد الرابط بالرمز. الرابط القديم يُحوَّل إلى الجديد */
    /**
     * شعار المتجر في وسط رموز QR للعملاء (TAS-3806): إظهاره، وشكل لوحته، وشعار مقصوص خاص بالرمز (من محرر القص) أو شعار المنشأة.
     * يسري على رمز المنيو والطاولات، والانضمام لبطاقة الولاء، والرمز الترويجي في الإيصال، ورمز المتجر.
     */
    public function qrLogo(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'on' => ['nullable', 'boolean'],
            'shape' => ['required', Rule::in(array_keys(QrLogo::SHAPES))],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ], [], ['image' => __('شعار الرمز'), 'shape' => __('شكل الشعار')]);
        $old = QrLogo::settings($est);
        $image = $old['image'];
        if ($request->boolean('remove_image') || $request->hasFile('image')) {
            if ($image) {
                Storage::disk('local')->delete($image);
            }
            $image = $request->hasFile('image') ? $request->file('image')->storeAs('qr-logos', 'est-'.$est->id.'-'.time().'.'.$request->file('image')->extension(), 'local') : null;
        }
        $est->update(['settings' => array_merge($est->settings ?? [], ['qr_logo' => ['on' => $request->boolean('on'), 'shape' => $data['shape'], 'image' => $image]])]);

        return back()->with('status', $request->boolean('on') ? __('حُفظ شعار رموز QR، ويظهر في وسط رمز المنيو والطاولات والانضمام للولاء والإيصال.') : __('أُوقف الشعار في رموز QR.'));
    }

    public function link(Request $request, Branch $branch): RedirectResponse
    {
        $user = $request->user();
        abort_unless($branch->establishment_id === $user->establishment_id && $user->branchIds()->contains($branch->id), 404);
        $slug = MenuSlug::normalize($request->input('menu_slug'));
        if ($slug !== '' && ($error = MenuSlug::invalidReason($slug, $branch))) {
            return back()->withErrors(['menu_slug' => $error])->withInput(['menu_slug' => $slug]);
        }
        $branch->forceFill(['menu_slug' => $slug ?: null])->save();

        return redirect()->route('menu-settings.index', ['branch' => $branch->id])->with('status', $slug
            ? __('أصبح رابط منيو «:b»: :url. الرابط القديم ورمز QR المطبوع يحوّلان إليه.', ['b' => $branch->name, 'url' => $branch->menuUrl()])
            : __('أُزيل امتداد منيو «:b»، وعاد رابطه بالرمز.', ['b' => $branch->name]));
    }

    /**
     * أقسام المنيو ومنتجاته (TAS-2947): المنيو الافتراضي (?branch=default) يتبعه كل فرع بلا تخصيص،
     * أو منيو خاص بفرع: إخفاء أقسام ومنتجات، وترتيب الأقسام، وسعر الفرع، وساعات الطلب.
     */
    public function layout(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = $this->menuBranches($request);
        $branch = $request->query('branch') === 'default' ? null : ($branches->firstWhere('id', $request->integer('branch')) ?? null);

        $layout = $branch ? BranchMenu::for($branch) : BranchMenu::defaults($est);
        // الأقسام بترتيب المنيو، وغير المرتب بعدها بترتيبه العام، و«أخرى» آخرًا
        $rank = array_flip($layout['order']);
        $rows = collect(BranchMenu::editor($est, $branch))->values()->sortBy(fn ($r, $i) => [$r['id'] === null ? 1 : 0, $rank[$r['id']] ?? PHP_INT_MAX, $i])->values()->all();

        return view('settings.menu-layout', [
            'branches' => $branches, 'branch' => $branch, 'custom' => $branch ? BranchMenu::custom($branch) : true,
            'layout' => $layout,
            'rows' => $rows,
            'following' => $branches->filter(fn ($b) => ! BranchMenu::custom($b))->pluck('id')->all(),
        ]);
    }

    public function saveLayout(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $branch = $this->target($request);
        [$layout, $prices] = $this->layoutInput($request);
        $follow = $branch && $request->input('mode') === 'default';
        BranchMenu::save($est, $branch, $layout, $follow);
        if ($branch && ! $follow) {
            BranchMenu::savePrices($branch, $prices);
        }

        return redirect()->route('menu-settings.layout', ['branch' => $branch?->id ?? 'default'])->with('status', match (true) {
            ! $branch => __('حُفظ المنيو الافتراضي، ويتبعه كل فرع بلا منيو خاص.'),
            $follow => __('صار منيو «:b» يتبع المنيو الافتراضي.', ['b' => $branch->name]),
            default => __('حُفظ منيو «:b».', ['b' => $branch->name]),
        });
    }

    /** معاينة الإعداد قبل الحفظ: المنيو العام بالإعداد المرسل، بلا طلب */
    public function previewLayout(Request $request, TableMenuController $menu): View
    {
        $branch = $this->target($request) ?? $this->menuBranches($request)->first() ?? abort(404);
        [$layout] = $this->layoutInput($request);
        if ($request->input('mode') === 'default' && $this->target($request)) {
            $layout = BranchMenu::defaults($request->user()->establishment);
        }

        return $menu->render($branch, null, $layout);
    }

    /** نسخ إعداد المنيو (الافتراضي أو فرع) إلى فرع آخر أو إلى الافتراضي، مع أسعار الفرع */
    public function copyLayout(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $branches = $this->menuBranches($request);
        $ids = $branches->pluck('id')->map(fn ($id) => (string) $id)->push('default')->all();
        $data = $request->validate(['from' => ['required', Rule::in($ids)], 'to' => ['required', Rule::in($ids), 'different:from']], [], ['from' => __('المصدر'), 'to' => __('الوجهة')]);
        $from = $data['from'] === 'default' ? null : $branches->firstWhere('id', (int) $data['from']);
        $to = $data['to'] === 'default' ? null : $branches->firstWhere('id', (int) $data['to']);
        BranchMenu::save($est, $to, $from ? BranchMenu::for($from) : BranchMenu::defaults($est));
        if ($from && $to) {
            $prices = ProductBranchPrice::query()->where('branch_id', $from->id)->whereNull('product_unit_id')->pluck('price', 'product_id')->all();
            $old = ProductBranchPrice::query()->where('branch_id', $to->id)->whereNull('product_unit_id')->pluck('product_id')->all();
            BranchMenu::savePrices($to, array_fill_keys($old, null) + $prices);
        }

        return redirect()->route('menu-settings.layout', ['branch' => $to?->id ?? 'default'])->with('status', __('نُسخ منيو «:from» إلى «:to».', [
            'from' => $from?->name ?? __('المنيو الافتراضي'), 'to' => $to?->name ?? __('المنيو الافتراضي'),
        ]));
    }

    /**
     * تصميم المنيو (TAS-2963): قالب جاهز ثم تعديله، بمعاينة حية للجوال والكمبيوتر.
     * التصميم للمنشأة (?branch=default) يتبعه كل فرع بلا تصميم خاص، ولكل فرع تصميمه.
     */
    public function design(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = $this->menuBranches($request);
        $branch = $request->query('branch') === 'default' || ! $request->filled('branch') ? null : ($branches->firstWhere('id', $request->integer('branch')) ?? null);
        $design = $branch ? MenuDesign::for($branch) : MenuDesign::defaults($est);
        $presets = collect(MenuDesign::TEMPLATES)->map(fn ($n, $k) => MenuDesign::preset($k))->all();

        return view('settings.menu-design', [
            'branches' => $branches, 'branch' => $branch, 'custom' => $branch ? MenuDesign::custom($branch) : true,
            'design' => $design, 'presets' => $presets, 'preview' => $branch ?? $branches->first(),
            'priceNoteAuto' => ['ar' => MenuDesign::autoPriceNote($est, 'ar'), 'en' => MenuDesign::autoPriceNote($est, 'en')],
            'media' => ['image' => MenuDesign::mediaUrl($design['cover']['image']), 'video' => MenuDesign::mediaUrl($design['cover']['video']), 'bg' => MenuDesign::mediaUrl($design['bg']['image']), 'logo' => MenuDesign::mediaUrl($design['logo']['image'])],
            'following' => $branches->filter(fn ($b) => ! MenuDesign::custom($b))->pluck('name')->all(),
            // أصناف «العروض المختارة» (TAS-3166)
            'offerProducts' => Product::query()->where(['establishment_id' => $est->id, 'is_active' => true, 'is_sellable' => true])
                ->orderBy('name')->limit(1500)->get(['id', 'name', 'name_en'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->label()])->all(),
            // أقسام «اصنع علبتك» (TAS-4283)
            'builderCats' => Category::query()->where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function saveDesign(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $branch = $this->target($request);
        $follow = $branch && $request->input('mode_follow') === 'default';
        $design = $follow ? [] : $this->designInput($request, true);
        MenuDesign::save($est, $branch, $design, $follow);

        return redirect()->route('menu-settings.design', ['branch' => $branch?->id ?? 'default'])->with('status', match (true) {
            ! $branch => __('حُفظ تصميم المنيو، ويظهر في منيو كل فرع لا يملك تصميمًا خاصًا وفي رموز طاولاته.'),
            $follow => __('صار منيو «:b» يتبع تصميم المنيو العام.', ['b' => $branch->name]),
            default => __('حُفظ تصميم منيو «:b».', ['b' => $branch->name]),
        });
    }

    /** معاينة التصميم قبل الحفظ: المنيو العام بالتصميم المرسل (بلا طلب)، وبلغة المعاينة المختارة */
    public function previewDesign(Request $request, TableMenuController $menu): View
    {
        $branch = $this->target($request) ?? $this->menuBranches($request)->first() ?? abort(404);
        $design = $this->target($request) && $request->input('mode_follow') === 'default'
            ? MenuDesign::defaults($request->user()->establishment) : $this->designInput($request, false);
        if (in_array($request->input('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->input('lang'));
        }

        return $menu->render($branch, null, null, $design);
    }

    /** التصميم من النموذج. $store = يحفظ الملفات المرفوعة (وفي المعاينة يبقى الملف المحفوظ) */
    private function designInput(Request $request, bool $store): array
    {
        $est = $request->user()->establishment;
        $color = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'template' => ['required', Rule::in(array_keys(MenuDesign::TEMPLATES))],
            'mode' => ['required', Rule::in(array_keys(MenuDesign::MODES))],
            'light' => ['array'], 'dark' => ['array'],
            ...collect(MenuDesign::COLORS)->keys()->flatMap(fn ($k) => ["light.$k" => $color, "dark.$k" => $color, "light.{$k}_on" => ['nullable', 'boolean'], "dark.{$k}_on" => ['nullable', 'boolean']])->all(),
            'font' => ['required', Rule::in(array_keys(CustomTheme::FONTS))], 'font_head' => ['required', Rule::in(array_keys(MenuDesign::headFonts()))],
            'font_title' => ['nullable', Rule::in(array_keys(MenuDesign::headFonts()))],
            'radius' => ['required', Rule::in(array_keys(MenuDesign::RADII))], 'shadow' => ['required', Rule::in(array_keys(MenuDesign::SHADOWS))],
            'cover' => ['array'], 'cover.on' => ['nullable', 'boolean'], 'cover.logo' => ['nullable', 'boolean'],
            'cover.title' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX], 'cover.title_en' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX],
            'cover.tagline' => ['nullable', 'string', 'max:'.MenuDesign::TAGLINE_MAX], 'cover.tagline_en' => ['nullable', 'string', 'max:'.MenuDesign::TAGLINE_MAX],
            'cover.height' => ['required', Rule::in(array_keys(MenuDesign::COVER_HEIGHTS))], 'cover.overlay' => ['required', 'integer', 'between:0,80'],
            'cover_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB],
            'cover_video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:'.MenuDesign::VIDEO_KB],
            'cover_image_remove' => ['nullable', 'boolean'], 'cover_video_remove' => ['nullable', 'boolean'],
            'cats' => ['required', Rule::in(array_keys(MenuDesign::CATS))], 'items' => ['required', Rule::in(array_keys(MenuDesign::ITEMS))],
            'show' => ['array'], 'show.*' => ['boolean'], 'badges' => ['array'], 'badges.*' => ['boolean'],
            // المنيو الإبداعي (TAS-2973)
            'cover.style' => ['nullable', Rule::in(array_keys(MenuDesign::COVER_STYLES))], 'cover.spaced' => ['nullable', 'boolean'],
            'cover.name' => ['nullable', Rule::in(array_keys(MenuDesign::COVER_NAMES))], 'cover.logo_size' => ['nullable', Rule::in(array_keys(MenuDesign::LOGO_SIZES))],
            'cover.logo_frame' => ['nullable', Rule::in(array_keys(MenuDesign::LOGO_FRAMES))], 'cover.align' => ['nullable', Rule::in(array_keys(MenuDesign::COVER_ALIGNS))],
            'cover.fit' => ['nullable', Rule::in(array_keys(MenuDesign::COVER_FITS))],
            'art' => ['array'], 'art.frame' => ['nullable', Rule::in(array_keys(MenuDesign::FRAMES))], 'art.card' => ['nullable', Rule::in(array_keys(MenuDesign::CARD_STYLES))],
            'art.price' => ['nullable', Rule::in(array_keys(MenuDesign::PRICES))], 'art.price_pos' => ['nullable', Rule::in(array_keys(MenuDesign::PRICE_POS))],
            'art.price_size' => ['nullable', Rule::in(array_keys(MenuDesign::PRICE_SIZES))], 'art.price_cur' => ['nullable', Rule::in(array_keys(MenuDesign::PRICE_CURRENCY))],
            'art.name2' => ['nullable', 'boolean'], 'art.icons' => ['nullable', 'boolean'], 'art.strokes' => ['nullable', 'boolean'],
            'decor' => ['array'], 'decor.top' => ['nullable', Rule::in(array_keys(MenuArt::TOP))], 'decor.bottom' => ['nullable', Rule::in(array_keys(MenuArt::BOTTOM))],
            'bg' => ['array'], 'bg.kind' => ['nullable', Rule::in(array_keys(MenuDesign::BACKGROUNDS))],
            'bg_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB], 'bg_image_remove' => ['nullable', 'boolean'],
            'features' => ['array'], 'features.on' => ['nullable', 'boolean'], 'features.items' => ['nullable', 'array', 'max:'.MenuDesign::FEATURES_MAX],
            'features.items.*.icon' => ['nullable', MenuArt::iconRule()],
            'features.items.*.text' => ['nullable', 'string', 'max:'.MenuDesign::FEATURE_MAX], 'features.items.*.text_en' => ['nullable', 'string', 'max:'.MenuDesign::FEATURE_MAX],
            // تنسيق الشريط وصورة كل ميزة (TAS-3123)
            'features.items.*.image' => ['nullable', 'string', 'max:80'],
            'features_image' => ['nullable', 'array', 'max:'.MenuDesign::FEATURES_MAX], 'features_image.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB],
            'features_image_remove' => ['nullable', 'array'], 'features_image_remove.*' => ['nullable', 'boolean'],
            'features.style' => ['nullable', 'array'], 'features.style.bg' => ['nullable', Rule::in(array_keys(MenuDesign::FEATURE_BG))],
            'features.style.shape' => ['nullable', Rule::in(array_keys(MenuDesign::FEATURE_SHAPES))], 'features.style.dividers' => ['nullable', 'boolean'],
            'features.style.icon_size' => ['nullable', Rule::in(array_keys(MenuDesign::FEATURE_ICON_SIZES))], 'features.style.per_row' => ['nullable', Rule::in(array_keys(MenuDesign::FEATURE_ROWS))],
            'features.style.bg_color' => $color, ...collect(['icon_color', 'text_color'])->flatMap(fn ($k) => ["features.style.$k" => $color, "features.style.{$k}_on" => ['nullable', 'boolean']])->all(),
            'note' => ['array'], 'note.text' => ['nullable', 'string', 'max:'.MenuDesign::NOTE_MAX], 'note.text_en' => ['nullable', 'string', 'max:'.MenuDesign::NOTE_MAX],
            'search_hint' => ['array'], 'search_hint.mode' => ['nullable', Rule::in(array_keys(MenuDesign::SEARCH_HINT_MODES))], 'search_hint.source' => ['nullable', Rule::in(array_keys(MenuDesign::SEARCH_HINT_SOURCES))],
            'search_hint.effect' => ['nullable', Rule::in(array_keys(MenuDesign::SEARCH_HINT_EFFECTS))], 'search_hint.speed' => ['nullable', Rule::in(array_keys(MenuDesign::SEARCH_HINT_SPEEDS))],
            'search_hint.text' => ['nullable', 'string', 'max:'.MenuDesign::SEARCH_HINT_MAX], 'search_hint.text_en' => ['nullable', 'string', 'max:'.MenuDesign::SEARCH_HINT_MAX],
            'search_hint.phrases' => ['nullable', 'array', 'max:'.MenuDesign::SEARCH_HINT_COUNT], 'search_hint.phrases.*' => ['nullable', 'string', 'max:'.MenuDesign::SEARCH_HINT_MAX],
            'search_hint.phrases_en' => ['nullable', 'array', 'max:'.MenuDesign::SEARCH_HINT_COUNT], 'search_hint.phrases_en.*' => ['nullable', 'string', 'max:'.MenuDesign::SEARCH_HINT_MAX],
            'price_note' => ['array'], 'price_note.text' => ['nullable', 'string', 'max:'.MenuDesign::PRICE_NOTE_MAX], 'price_note.text_en' => ['nullable', 'string', 'max:'.MenuDesign::PRICE_NOTE_MAX],
            'order' => ['nullable', 'array'], 'order.*' => [Rule::in(array_keys(MenuDesign::BLOCKS))],
            // التنقل والتواصل والشعار (TAS-3046)
            'cats_mode' => ['nullable', Rule::in(array_keys(MenuDesign::CAT_MODES))], 'search' => ['nullable', Rule::in(array_keys(MenuDesign::SEARCH_POS))], 'ways_pos' => ['nullable', Rule::in(array_keys(MenuDesign::WAYS_POS))], 'ways_icon' => ['nullable', Rule::in(array_keys(MenuDesign::WAYS_ICON))],
            'add_button' => ['nullable', Rule::in(array_keys(MenuDesign::ADD_BUTTONS))],
            'layout' => ['nullable', Rule::in(array_keys(MenuDesign::LAYOUTS))], 'tabs' => ['nullable', 'array'], 'tabs.*' => [Rule::in(array_keys(MenuDesign::TABS))],
            'contact' => ['array'], 'contact.pos' => ['nullable', Rule::in(array_keys(MenuDesign::CONTACT_POS))], 'contact.style' => ['nullable', Rule::in(array_keys(MenuDesign::CONTACT_STYLES))], 'contact.map' => ['nullable', 'boolean'],
            ...collect(MenuDesign::CONTACTS)->mapWithKeys(fn ($c, $k) => ["contact.$k" => ['nullable', 'string', 'max:200']])->all(),
            'logo' => ['array'], 'logo.src' => ['nullable', Rule::in(array_keys(MenuDesign::LOGO_SOURCES))],
            'logo_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB], 'logo_image_remove' => ['nullable', 'boolean'],
            // الشريط العلوي والتبويبات وكتل الرئيسية وبطاقة الصنف (TAS-3166)
            'art.image' => ['nullable', Rule::in(array_keys(MenuDesign::CARD_IMAGES))], 'art.add_pos' => ['nullable', Rule::in(array_keys(MenuDesign::ADD_POS))],
            'header' => ['nullable', 'array'], 'header.items' => ['nullable', 'array'], 'header.items.*' => [Rule::in(array_keys(MenuDesign::HEADER_ITEMS))],
            'header.style' => ['nullable', Rule::in(array_keys(MenuDesign::HEADER_STYLES))], 'header.logo_frame' => ['nullable', Rule::in(array_keys(MenuDesign::HEADER_LOGO_FRAMES))],
            // العبارة والهوية والأزرار والحقول (TAS-3392)
            'header.bg' => $color, 'header.text' => $color, 'header.text_on' => ['nullable', 'boolean'],
            'tagline' => ['nullable', 'array'], 'tagline.pos' => ['nullable', Rule::in(array_keys(MenuDesign::TAGLINE_POS))], 'tagline.style' => ['nullable', Rule::in(array_keys(MenuDesign::TAGLINE_STYLES))],
            'tagline.shape' => ['nullable', Rule::in(array_keys(MenuDesign::TAGLINE_SHAPES))], 'tagline.icon' => ['nullable', 'boolean'],
            'ui' => ['nullable', 'array'], 'ui.buttons' => ['nullable', Rule::in(array_keys(MenuDesign::BUTTON_SHAPES))], 'ui.btn_style' => ['nullable', Rule::in(array_keys(MenuDesign::BUTTON_STYLES))],
            'ui.chips' => ['nullable', Rule::in(array_keys(MenuDesign::CHIP_STYLES))], 'ui.lang' => ['nullable', Rule::in(array_keys(MenuDesign::LANG_STYLES))], 'ui.fields' => ['nullable', Rule::in(array_keys(MenuDesign::FIELD_STYLES))],
            'tab_icons' => ['nullable', 'array'], 'tab_icons.*' => ['nullable', MenuArt::iconRule()], 'tabs_style' => ['nullable', Rule::in(array_keys(MenuDesign::TABS_STYLES))],
            // الشريط السفلي (TAS-3412): خيارات شريط المتجر نفسها، والأسماء بالعربية والإنجليزية لكل تبويب
            'bottomnav' => ['nullable', 'array'], 'bottomnav.style' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_STYLES))], 'bottomnav.active' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_ACTIVE))],
            'bottomnav.height' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_HEIGHTS))], 'bottomnav.icon_size' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_ICON_SIZES))],
            'bottomnav.shadow' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_SHADOWS))], 'bottomnav.center' => ['nullable', Rule::in(array_keys(MenuDesign::NAV_CENTER))],
            'bottomnav.opacity' => ['nullable', 'integer', 'min:30', 'max:100'], 'bottomnav.radius' => ['nullable', 'integer', 'min:0', 'max:32'], 'bottomnav.inset' => ['nullable', 'integer', 'min:0', 'max:32'],
            'bottomnav.border' => ['nullable', 'boolean'], 'bottomnav.raised' => ['nullable', 'boolean'],
            'bottomnav.bg' => $color, 'bottomnav.accent' => $color, 'bottomnav.fg' => $color, 'bottomnav.bg_on' => ['nullable', 'boolean'], 'bottomnav.accent_on' => ['nullable', 'boolean'], 'bottomnav.fg_on' => ['nullable', 'boolean'],
            'bottomnav.names' => ['nullable', 'array'], 'bottomnav.names.*' => ['nullable', 'array'],
            'bottomnav.names.*.ar' => ['nullable', 'string', 'max:'.MenuDesign::NAV_LABEL_MAX], 'bottomnav.names.*.en' => ['nullable', 'string', 'max:'.MenuDesign::NAV_LABEL_MAX],
            'slides' => ['nullable', 'array'], 'slides.shape' => ['nullable', Rule::in(array_keys(MenuDesign::SLIDE_SHAPES))],
            'slides.items' => ['nullable', 'array', 'max:'.MenuDesign::SLIDES_MAX], 'slides.items.*.image' => ['nullable', 'string', 'max:80'], 'slides.items.*.remove' => ['nullable', 'boolean'],
            'slides_add' => ['nullable', 'array', 'max:'.MenuDesign::SLIDES_MAX], 'slides_add.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.MenuDesign::IMAGE_KB],
            'offers' => ['nullable', 'array'], 'offers.title' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX], 'offers.title_en' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX],
            'offers.ids' => ['nullable', 'array', 'max:'.MenuDesign::OFFERS_MAX], 'offers.ids.*' => ['integer', Rule::exists('products', 'id')->where('establishment_id', $est->id)],
            // «اصنع علبتك» (TAS-4283)
            'builder' => ['nullable', 'array'], 'builder.category' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $est->id)],
            'builder.title' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX], 'builder.title_en' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX],
            'builder.text' => ['nullable', 'string', 'max:'.MenuDesign::BUILDER_TEXT_MAX], 'builder.text_en' => ['nullable', 'string', 'max:'.MenuDesign::BUILDER_TEXT_MAX],
            'builder.shape' => ['nullable', Rule::in(array_keys(StorePageBlocks::BUILDER_SHAPES))], 'builder.stage' => ['nullable', Rule::in(array_keys(StorePageBlocks::BUILDER_STAGES))],
            'builder.slots' => ['nullable', 'integer', Rule::in(StorePageBlocks::BUILDER_SLOTS)], 'builder.till' => ['nullable', Rule::in(array_keys(StorePageBlocks::BUILDER_TILLS))], 'builder.fill' => ['nullable', Rule::in(array_keys(StorePageBlocks::BUILDER_FILLS))],
            // «الأكثر طلبًا» (TAS-3636)
            'popular' => ['nullable', 'array'], 'popular.as' => ['nullable', Rule::in(array_keys(MenuDesign::POPULAR_AS))], 'popular.source' => ['nullable', Rule::in(array_keys(MenuDesign::POPULAR_SOURCES))], 'popular.limit' => ['nullable', 'integer', 'min:1', 'max:'.MenuDesign::POPULAR_MAX],
            'popular.title' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX], 'popular.title_en' => ['nullable', 'string', 'max:'.MenuDesign::TEXT_MAX],
            'popular.ids' => ['nullable', 'array', 'max:'.MenuDesign::POPULAR_MAX], 'popular.ids.*' => ['integer', Rule::exists('products', 'id')->where('establishment_id', $est->id)],
            'block_style' => ['nullable', 'array'], ...collect(MenuDesign::STYLED_BLOCKS)->mapWithKeys(fn ($k) => ["block_style.$k" => ['nullable', Rule::in(array_keys(MenuDesign::BLOCK_STYLES))]])->all(),
        ], [], [
            'slides_add.*' => __('صورة الشريحة'), 'offers.ids' => __('العروض المختارة'), 'offers.title' => __('عنوان العروض'), 'offers.title_en' => __('عنوان العروض بالإنجليزية'), 'builder.category' => __('قسم «اصنع علبتك»'), 'builder.title' => __('عنوان «اصنع علبتك»'), 'builder.text' => __('وصف «اصنع علبتك»'),
            ...collect(MenuDesign::CONTACTS)->mapWithKeys(fn ($c, $k) => ["contact.$k" => __($c[0])])->all(), 'logo_image' => __('شعار المنيو'),
            'cover.title' => __('اسم الغلاف'), 'cover.title_en' => __('اسم الغلاف بالإنجليزية'), 'cover.tagline' => __('العبارة'), 'cover.tagline_en' => __('العبارة بالإنجليزية'),
            'cover_image' => __('صورة الغلاف'), 'cover_video' => __('فيديو الغلاف'), 'cover.overlay' => __('تعتيم الغلاف'),
            'bg_image' => __('صورة الخلفية'), 'features.items.*.text' => __('نص الميزة'), 'features.items.*.text_en' => __('نص الميزة بالإنجليزية'), 'note.text' => __('النص الحر'), 'note.text_en' => __('النص الحر بالإنجليزية'),
        ]);
        $branch = $this->target($request);
        $saved = $branch ? MenuDesign::for($branch) : MenuDesign::defaults($est);
        foreach (['light', 'dark'] as $m) {
            foreach (MenuDesign::COLORS as $k => $_) {
                $data[$m][$k] = ! empty($data[$m]["{$k}_on"]) ? ($data[$m][$k] ?? null) : null;
                unset($data[$m]["{$k}_on"]);
            }
        }
        foreach (['image', 'video'] as $kind) {
            $path = $request->boolean("cover_{$kind}_remove") ? null : $saved['cover'][$kind];
            if ($store && $request->hasFile("cover_$kind")) {
                $path = MenuDesign::storeMedia($est, $request->file("cover_$kind"), $kind);
            }
            $data['cover'][$kind] = $path;
        }
        $bg = $request->boolean('bg_image_remove') ? null : $saved['bg']['image'];
        if ($store && $request->hasFile('bg_image')) {
            $bg = MenuDesign::storeMedia($est, $request->file('bg_image'), 'image');
        }
        $data['bg']['image'] = $bg;
        $logo = $request->boolean('logo_image_remove') ? null : $saved['logo']['image'];
        if ($store && $request->hasFile('logo_image')) {
            $logo = MenuDesign::storeMedia($est, $request->file('logo_image'), 'logo');
        }
        $data['logo']['image'] = $logo;
        // صورة الميزة: الحالية من الحقل المخفي (من ملفات المنشأة فقط)، أو المرفوعة، أو تُحذف
        foreach ((array) ($data['features']['items'] ?? []) as $i => $f) {
            $img = is_string($f['image'] ?? null) && str_starts_with($f['image'], 'menu-media/'.$est->id.'-') ? $f['image'] : null;
            if ($request->boolean("features_image_remove.$i")) {
                $img = null;
            }
            if ($store && $request->hasFile("features_image.$i")) {
                $img = MenuDesign::storeMedia($est, $request->file("features_image.$i"), 'icon');
            }
            $data['features']['items'][$i]['image'] = $img;
        }
        // الشريط العلوي بلا عناصر مختارة يبقى فارغًا (لا يعود إلى الافتراضي)، والعروض بلا أصناف كذلك
        if ($request->has('header')) {
            $data['header']['items'] = $data['header']['items'] ?? [];
            // لون نص الشريط بلا اختيار = تلقائي حسب الخلفية
            $data['header']['text'] = ! empty($data['header']['text_on']) ? ($data['header']['text'] ?? null) : null;
            unset($data['header']['text_on']);
        }
        // ألوان الشريط السفلي بلا اختيار = ألوان المنيو
        if (isset($data['bottomnav'])) {
            foreach (['bg', 'accent', 'fg'] as $k) {
                $data['bottomnav'][$k] = ! empty($data['bottomnav']["{$k}_on"]) ? ($data['bottomnav'][$k] ?? null) : null;
                unset($data['bottomnav']["{$k}_on"]);
            }
        }
        foreach (['offers', 'popular'] as $k) {
            if ($request->has($k)) {
                $data[$k]['ids'] = $data[$k]['ids'] ?? [];
            }
        }
        // الشرائح: الحالية من ملفات المنشأة فقط بترتيبها، وما عُلّم للحذف يُحذف، والمرفوعة تُضاف بعدها
        if ($request->has('slides')) {
            $slides = collect($data['slides']['items'] ?? [])->reject(fn ($x) => ! empty($x['remove']))
                ->map(fn ($x) => is_string($x['image'] ?? null) && str_starts_with($x['image'], 'menu-media/'.$est->id.'-') ? ['image' => $x['image']] : null)->filter()->values()->all();
            foreach ($store ? (array) $request->file('slides_add', []) : [] as $file) {
                if (count($slides) < MenuDesign::SLIDES_MAX) {
                    $slides[] = ['image' => MenuDesign::storeMedia($est, $file, 'image')];
                }
            }
            $data['slides']['items'] = $slides;
        }
        foreach (['icon_color', 'text_color'] as $k) { // بلا اختيار = لون المنيو
            if (isset($data['features']['style'])) {
                $data['features']['style'][$k] = ! empty($data['features']['style']["{$k}_on"]) ? ($data['features']['style'][$k] ?? null) : null;
                unset($data['features']['style']["{$k}_on"]);
            }
        }
        // الرقم أو الحساب المكتوب ولم يُفهم يُرفض برسالة بدل أن يُحذف بصمت
        $bad = collect(MenuDesign::CONTACTS)->filter(fn ($c, $k) => filled($data['contact'][$k] ?? null) && MenuDesign::clean(['contact' => [$k => $data['contact'][$k]]])['contact'][$k] === null);
        if ($bad->isNotEmpty()) {
            throw ValidationException::withMessages($bad->mapWithKeys(fn ($c, $k) => ["contact.$k" => __('«:f» غير صحيح. اكتب الرقم أو اسم الحساب أو الرابط.', ['f' => __($c[0])])])->all());
        }

        return MenuDesign::clean($data);
    }

    /** @return Collection<int, Branch> فروع المستخدم التي نشاطها مطعم */
    private function menuBranches(Request $request): Collection
    {
        $user = $request->user();

        return Branch::with('activity:id,mode')->where(['establishment_id' => $user->establishment_id, 'is_active' => true])->whereIn('id', $user->branchIds())->orderBy('name')->get()
            ->filter(fn ($b) => self::menuMode($b, $user->establishment))->values();
    }

    /** فرع له منيو: مطعم، أو تجزئة بإضافة المنيو الإلكتروني (TAS-2970) */
    private static function menuMode(Branch $b, $est): bool
    {
        return $b->activity?->mode === 'restaurant' || ($b->activity?->mode === 'retail' && Addons::on($est, 'digital_menu'));
    }

    /** الفرع الهدف من الحقل branch (فارغ أو default = المنيو الافتراضي) */
    private function target(Request $request): ?Branch
    {
        $v = (string) $request->input('branch');
        if ($v === '' || $v === 'default') {
            return null;
        }

        return $this->menuBranches($request)->firstWhere('id', (int) $v) ?? abort(404);
    }

    /** @return array{0: array, 1: array<int, ?string>} الإعداد من النموذج: المعروض = ما عُلّم، والمخفي ما سواه */
    private function layoutInput(Request $request): array
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['default', 'custom'])],
            'cats' => ['array'], 'cats.*' => ['integer'],
            'products' => ['array'], 'products.*' => ['integer'],
            'order' => ['array'], 'order.*' => ['nullable', 'integer', 'min:0', 'max:999'],
            'price' => ['array'], 'price.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ] + BranchMenu::hoursRules('hours.'), [], BranchMenu::hoursAttributes('hours.') + ['hours.days' => __('أيام الطلب')]);
        $rows = collect(BranchMenu::editor($est, null));
        $allCats = $rows->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        $allProducts = $rows->pluck('products')->flatten(1)->pluck('id')->all();
        $order = collect($data['order'] ?? [])->filter(fn ($v, $k) => in_array((int) $k, $allCats, true))->map(fn ($v) => (int) $v)->sort()->keys()->map(fn ($k) => (int) $k)->all();

        return [[
            'hidden_categories' => array_values(array_diff($allCats, array_map('intval', $data['cats'] ?? []))),
            'hidden_products' => array_values(array_diff($allProducts, array_map('intval', $data['products'] ?? []))),
            'order' => $order,
            'hours' => BranchMenu::hoursInput((array) ($data['hours'] ?? []) + ['days' => []], BranchMenu::EMPTY['hours'], 'hours.'),
        ], array_intersect_key((array) ($data['price'] ?? []), array_flip($allProducts))];
    }
}
