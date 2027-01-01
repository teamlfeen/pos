<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CustomerGroup;
use App\Models\GymPlan;
use App\Models\Party;
use App\Models\PriceList;
use App\Services\GymMemberships;
use App\Support\CustomTheme;
use App\Support\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** باقات النادي الرياضي وإعداداته (TAS-3615): كل باقة صنف خدمة يُباع من نقطة البيع وبوابة المشتركين */
class GymPlanController extends Controller
{
    public function __construct(private readonly GymMemberships $gym) {}

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $today = GymMemberships::today()->toDateString();

        return view('gym.plans', [
            'plans' => GymPlan::withCount(['memberships', 'memberships as active_count' => fn ($q) => $q->where('status', 'active')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)])
                ->with('product')->where('establishment_id', $est->id)->ordered()->get(),
            'categories' => GymPlan::where('establishment_id', $est->id)->whereNotNull('category')->ordered()->pluck('category')->unique()->values(),
            'branches' => Branch::where('establishment_id', $est->id)->orderBy('id')->get(['id', 'name', 'contact_info']),
            'settings' => GymMemberships::settings($est), 'est' => $est, 'look' => GymMemberships::look($est),
            'waiver' => GymMemberships::waiver($est), 'corporates' => CustomerGroup::with('priceList:id,adjust_pct,is_active')->withCount('parties')->where('establishment_id', $est->id)->orderBy('name')->get(),
            'portalStore' => GymMemberships::portal($est), 'catalog' => GymMemberships::catalog($est),
        ]);
    }

    private function data(Request $request): array
    {
        $est = $request->user()->establishment_id;
        $catalog = GymMemberships::catalog($request->user()->establishment);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'category_en' => ['nullable', 'string', 'max:60'],
            'gender' => ['required', Rule::in(array_keys(GymPlan::GENDERS))],
            'period' => ['required', 'integer', 'min:1', 'max:730'],
            'period_unit' => ['required', Rule::in(array_keys(GymPlan::UNITS))],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'visits' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'freeze_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'freeze_times' => ['nullable', 'integer', 'min:0', 'max:20'],
            'pt_sessions' => ['nullable', 'integer', 'min:0', 'max:500'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->where('establishment_id', $est)],
            'description' => ['nullable', 'string', 'max:500'],
            'description_en' => ['nullable', 'string', 'max:500'],
            'features' => ['nullable', 'string', 'max:1200'],
            'features_en' => ['nullable', 'string', 'max:1200'],
            'badge' => ['nullable', Rule::in(array_keys(GymPlan::BADGES))],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'online' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'min_age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'max_age' => ['nullable', 'integer', 'min:1', 'max:120', 'gte:min_age'],
            'facilities' => ['nullable', 'array'],
            'facilities.*' => [Rule::in(array_keys($catalog['facilities']))],
            'perks' => ['nullable', 'array'],
            'tiers' => ['nullable', 'array'],
            'tiers.*' => [Rule::in(array_keys(Branch::CLUB_TIERS))],
            'perks.*' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], ['max_age.gte' => __('الحد الأعلى للعمر أصغر من الحد الأدنى.')]);
        $perks = array_filter(array_map('intval', array_intersect_key($data['perks'] ?? [], $catalog['perks'])));

        // المزايا سطر لكل ميزة، حتى 8 مزايا
        $lines = fn (?string $t) => array_slice(array_values(array_filter(array_map(fn ($l) => Str::limit(trim($l), 120, ''), preg_split('/\R/u', (string) $t)), 'filled')), 0, 8) ?: null;

        return [
            'features' => $lines($data['features'] ?? null), 'features_en' => $lines($data['features_en'] ?? null), 'badge' => ($data['badge'] ?? null) ?: null,
            'category' => ($data['category'] ?? null) ?: null, 'freeze_days' => (int) ($data['freeze_days'] ?? 0), 'freeze_times' => (int) ($data['freeze_times'] ?? 0),
            'pt_sessions' => (int) ($data['pt_sessions'] ?? 0), 'sort' => (int) ($data['sort'] ?? 0), 'online' => (bool) ($data['online'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? false), 'branch_ids' => array_values(array_map('intval', $data['branch_ids'] ?? [])) ?: null,
            'min_age' => ($data['min_age'] ?? null) ?: null, 'max_age' => ($data['max_age'] ?? null) ?: null,
            // كل المرافق مختارة = بلا قيد، فيشمل المرافق التي يضيفها النادي لاحقًا
            'facilities' => ($f = array_values(array_unique($data['facilities'] ?? []))) && count($f) < count($catalog['facilities']) ? $f : null,
            'perks' => $perks ?: null,
            // كل الفئات مختارة = بلا قيد (TAS-3623)
            'tiers' => ($t = array_values(array_unique($data['tiers'] ?? []))) && count($t) < count(Branch::CLUB_TIERS) ? $t : null,
        ] + $data;
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = GymPlan::create($this->data($request) + ['establishment_id' => $request->user()->establishment_id]);
        $this->gym->syncProduct($plan);
        GymMemberships::ensurePortal($request->user()->establishment); // النادي القائم بلا متجر: تُفتح بوابته مع أول باقة

        return back()->with('status', __('أُضيفت الباقة، وصنفها جاهز للبيع في نقطة البيع وبوابة المشتركين.'));
    }

    public function update(Request $request, GymPlan $plan): RedirectResponse
    {
        abort_unless($plan->establishment_id === $request->user()->establishment_id, 404);
        $plan->update($this->data($request));
        $this->gym->syncProduct($plan);

        return back()->with('status', __('حُفظت الباقة. العضويات القائمة تبقى على رصيدها وقت الشراء.'));
    }

    public function destroy(Request $request, GymPlan $plan): RedirectResponse
    {
        abort_unless($plan->establishment_id === $request->user()->establishment_id, 404);
        if ($plan->memberships()->exists()) {
            $plan->update(['is_active' => false]);
            $plan->product?->update(['is_active' => false]);

            return back()->with('warning', __('عليها اشتراكات، فأُوقفت بدل الحذف.'));
        }
        $plan->product?->delete();
        $plan->delete();

        return back()->with('status', __('حُذفت الباقة.'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['static_number' => ['nullable', 'boolean'], 'member_freeze' => ['nullable', 'boolean'], 'online' => ['nullable', 'boolean']]);
        $est = $request->user()->establishment;
        $settings = (array) $est->settings;
        $settings['gym'] = array_map(fn ($k) => (bool) ($data[$k] ?? false), array_combine(array_keys(GymMemberships::DEFAULTS), array_keys(GymMemberships::DEFAULTS)));
        $est->update(['settings' => $settings]);

        return back()->with('status', __('حُفظت الإعدادات.'));
    }

    /** إقرار التنازل وإخلاء المسؤولية (TAS-3620): فارغ = لا يُطلب، وتعديله يطلب موافقة جديدة من كل عضو */
    public function waiver(Request $request): RedirectResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:6000'], 'body_en' => ['nullable', 'string', 'max:6000']]);
        $est = $request->user()->establishment;
        $settings = (array) $est->settings;
        $settings['gym_waiver'] = ['body' => trim((string) ($data['body'] ?? '')), 'body_en' => trim((string) ($data['body_en'] ?? ''))];
        $est->update(['settings' => $settings]);

        return back()->with('status', $settings['gym_waiver']['body'] === '' ? __('أُوقف طلب الإقرار.') : __('حُفظ نص الإقرار، ويُطلب من كل عضو لم يوافق على هذه النسخة.'));
    }

    /**
     * مرافق النادي وخدماته المجانية (TAS-3621): صفوف بالاسم العربي والإنجليزي، والصف الفارغ يُحذف.
     * المفتاح يبقى للصف القائم، فلا تتأثر الباقات والعضويات بتعديل الاسم
     */
    public function catalog(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(GymMemberships::CATALOG) as $kind) {
            $rules += [$kind => ['nullable', 'array', 'max:16'], "$kind.*.key" => ['nullable', 'string', 'max:16', 'regex:/^[a-z0-9_]+$/'],
                "$kind.*.name" => ['nullable', 'string', 'max:60'], "$kind.*.name_en" => ['nullable', 'string', 'max:60']];
        }
        $d = $request->validate($rules);
        $est = $request->user()->establishment;
        $settings = (array) $est->settings;
        foreach (array_keys(GymMemberships::CATALOG) as $kind) {
            $rows = [];
            foreach ($d[$kind] ?? [] as $row) {
                if (! filled($row['name'] ?? null)) {
                    continue;
                }
                $key = filled($row['key'] ?? null) && ! isset($rows[$row['key']]) ? $row['key'] : 'c'.strtolower(Str::random(7));
                $rows[$key] = ['name' => trim($row['name']), 'name_en' => filled($row['name_en'] ?? null) ? trim($row['name_en']) : null];
            }
            $settings['gym_catalog'][$kind] = $rows;
        }
        $est->update(['settings' => $settings]);

        return back()->with('status', __('حُفظت المرافق والخدمات.'));
    }

    /** خصم جهة عمل (TAS-3620): مجموعة عملاء باسم الجهة لها قائمة أسعار بخصم على كل الباقات */
    public function corporate(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'pct' => ['required', 'numeric', 'min:0', 'max:90']]);
        $group = CustomerGroup::firstOrNew(['establishment_id' => $estId, 'name' => trim($data['name'])]);
        DB::transaction(function () use ($group, $data, $estId) {
            $list = $group->priceList ?? new PriceList(['establishment_id' => $estId]);
            $list->fill(['name' => __('خصم :name', ['name' => $group->name]), 'adjust_pct' => -round((float) $data['pct'], 2), 'is_active' => true])->save();
            $group->price_list_id = $list->id;
            $group->save();
        });

        return back()->with('status', __('حُفظ خصم «:name».', ['name' => $group->name]));
    }

    public function corporateRemove(Request $request, CustomerGroup $group): RedirectResponse
    {
        abort_unless($group->establishment_id === $request->user()->establishment_id, 404);
        DB::transaction(function () use ($group) {
            $list = $group->priceList;
            Party::where('customer_group_id', $group->id)->update(['customer_group_id' => null]);
            $group->delete();
            $list?->delete();
        });

        return back()->with('status', __('حُذفت الجهة، وأُزيل خصمها من أعضائها.'));
    }

    /** واجهة البوابة (TAS-3619): صورة الغلاف، والعبارة الرئيسية والفرعية بالعربية والإنجليزية */
    public function look(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'cover' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_cover' => ['nullable', 'boolean'],
            'headline' => ['nullable', 'string', 'max:80'],
            'headline_en' => ['nullable', 'string', 'max:80'],
            'subline' => ['nullable', 'string', 'max:200'],
            'subline_en' => ['nullable', 'string', 'max:200'],
            'mark' => ['nullable', 'string', 'max:40'],
            'mark_en' => ['nullable', 'string', 'max:40'],
        ], ['cover.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        $est = $request->user()->establishment;
        $look = GymMemberships::look($est);
        foreach (['headline', 'headline_en', 'subline', 'subline_en', 'mark', 'mark_en'] as $k) {
            $look[$k] = filled($d[$k] ?? null) ? trim($d[$k]) : null;
        }
        if ($file = $request->file('cover')) {
            $this->drop($look['cover']);
            $look['cover'] = ProductImage::storePageImage($est->id, $file);
        } elseif ($request->boolean('remove_cover')) {
            $this->drop($look['cover']);
            $look['cover'] = null;
        }
        GymMemberships::saveLook($est, $look);

        return back()->with('status', __('حُفظت واجهة البوابة.'));
    }

    /** صورة الفئة وعبارتها في البوابة (TAS-3619)، والفئة باسمها كما في الباقات */
    public function category(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $d = $request->validate([
            'category' => ['required', 'string', 'max:60', Rule::exists('gym_plans', 'category')->where('establishment_id', $est->id)],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_image' => ['nullable', 'boolean'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'tagline_en' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', Rule::in(array_keys(GymMemberships::AUDIENCES))],
        ], ['image.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        $look = GymMemberships::look($est);
        $meta = (array) ($look['categories'][$d['category']] ?? []);
        foreach (['tagline', 'tagline_en'] as $k) {
            $meta[$k] = filled($d[$k] ?? null) ? trim($d[$k]) : null;
        }
        $meta['audience'] = $d['audience'] ?? null;
        if ($file = $request->file('image')) {
            $this->drop($meta['image'] ?? null);
            $meta['image'] = ProductImage::storePageImage($est->id, $file);
        } elseif ($request->boolean('remove_image')) {
            $this->drop($meta['image'] ?? null);
            $meta['image'] = null;
        }
        $look['categories'][$d['category']] = $meta;
        GymMemberships::saveLook($est, $look);

        return back()->with('status', __('حُفظت الفئة.'));
    }

    /**
     * تصميم البوابة (TAS-3619): مظهر صفحة الزائر لكل نادٍ كالمتجر الإلكتروني: اللون والوضع والخط والزوايا وشكل الغلاف،
     * وعبارته بكلمتها الملونة، ونقاط التميز، والفئات، وصور المرافق، وترتيب الأقسام، مع معاينة البوابة نفسها
     */
    public function design(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('gym.portal', [
            'est' => $est, 'look' => GymMemberships::look($est), 'portalStore' => GymMemberships::portal($est), 'portalUrl' => GymMemberships::portalUrl($est),
            'categories' => GymPlan::where('establishment_id', $est->id)->whereNotNull('category')->ordered()->get()->unique('category')->mapWithKeys(fn (GymPlan $p) => [$p->category => $p->displayCategory()]),
        ]);
    }

    public function theme(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'mode' => ['required', Rule::in(array_keys(GymMemberships::MODES))],
            'font' => ['nullable', Rule::in(array_keys(CustomTheme::FONTS))],
            'radius' => ['required', Rule::in(array_keys(GymMemberships::RADII))],
            'hero' => ['required', Rule::in(['full', 'card'])],
            'sections' => ['required', 'array'],
            'sections.*' => [Rule::in(array_keys(GymMemberships::SECTIONS))],
            'shown' => ['nullable', 'array'],
            'shown.*' => [Rule::in(array_keys(GymMemberships::SECTIONS))],
        ], ['accent.regex' => __('اختر لونًا صحيحًا.')]);
        $est = $request->user()->establishment;
        $look = GymMemberships::look($est);
        $look['theme'] = ['accent' => $request->boolean('no_accent') ? null : ($d['accent'] ?? null), 'mode' => $d['mode'], 'font' => $d['font'] ?? null,
            'radius' => $d['radius'], 'hero' => $d['hero']];
        $look['sections'] = array_values(array_unique($d['sections']));
        $look['hidden'] = array_values(array_diff(array_keys(GymMemberships::SECTIONS), $d['shown'] ?? []));
        GymMemberships::saveLook($est, $look);

        return back()->with('status', __('حُفظ مظهر البوابة.'));
    }

    /** نقاط التميز: حتى 6، لكل منها أيقونة وعنوان ووصف بالعربية والإنجليزية، والفارغة تُحذف */
    public function features(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'features' => ['nullable', 'array', 'max:6'],
            'features.*.icon' => ['nullable', Rule::in(array_keys(GymMemberships::FEATURE_ICONS))],
            'features.*.title' => ['nullable', 'string', 'max:60'],
            'features.*.title_en' => ['nullable', 'string', 'max:60'],
            'features.*.text' => ['nullable', 'string', 'max:160'],
            'features.*.text_en' => ['nullable', 'string', 'max:160'],
        ]);
        $est = $request->user()->establishment;
        $look = GymMemberships::look($est);
        $look['features'] = collect($d['features'] ?? [])->filter(fn ($f) => filled($f['title'] ?? null))
            ->map(fn ($f) => ['icon' => $f['icon'] ?? 'star'] + collect(['title', 'title_en', 'text', 'text_en'])->mapWithKeys(fn ($k) => [$k => filled($f[$k] ?? null) ? trim($f[$k]) : null])->all())
            ->values()->all();
        GymMemberships::saveLook($est, $look);

        return back()->with('status', __('حُفظت نقاط التميز.'));
    }

    /** صور المرافق: حتى 8، الأولى كبيرة في المعرض */
    public function gallery(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $look = GymMemberships::look($est);
        $request->validate([
            'images' => ['required', 'array', 'max:'.max(1, 8 - count($look['gallery']))],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], ['images.max' => __('المعرض يتسع لثماني صور.'), 'images.*.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        abort_if(count($look['gallery']) >= 8, 422, __('المعرض يتسع لثماني صور.'));
        foreach ($request->file('images') as $file) {
            $look['gallery'][] = ProductImage::storePageImage($est->id, $file);
        }
        GymMemberships::saveLook($est, $look);

        return back()->with('status', __('أُضيفت الصور.'));
    }

    public function galleryRemove(Request $request, int $index): RedirectResponse
    {
        $est = $request->user()->establishment;
        $look = GymMemberships::look($est);
        abort_unless(isset($look['gallery'][$index]), 404);
        $this->drop($look['gallery'][$index]);
        array_splice($look['gallery'], $index, 1);
        GymMemberships::saveLook($est, $look);

        return back()->with('status', __('حُذفت الصورة.'));
    }

    private function drop(?string $path): void
    {
        if ($path && str_starts_with($path, 'store-pages/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
