<?php

namespace App\Http\Controllers;

use App\Models\DiscountBenefit;
use App\Models\DiscountCardUse;
use App\Models\DiscountCategory;
use App\Models\DiscountPartner;
use App\Models\DiscountPartnerBranch;
use App\Models\DiscountPlan;
use App\Models\User;
use App\Services\DiscountCards;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * شبكة بطاقات الخصم (TAS-2984): الشركاء (البيانات والشعار والفئة والتواصل والعقد)، وفروع كل شريك على الخريطة، ومزاياه
 * بنوعها ونطاقها وحدودها وخططها، ورابط التحقق السري للشريك، والفئات بأيقوناتها، وخطط العضوية، وإعدادات الدليل العام.
 */
class DiscountNetworkController extends Controller
{
    public function __construct(private readonly DiscountCards $cards) {}

    private function partnerOf(User $u, DiscountPartner $partner): void
    {
        abort_unless($partner->establishment_id === $u->establishment_id, 404);
    }

    // ───────────────────────── الشركاء ─────────────────────────

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $cat = $request->query('category');
        $q = trim((string) $request->query('q'));
        $categories = DiscountCategory::with('children')->where('establishment_id', $est->id)->whereNull('parent_id')->orderBy('sort')->orderBy('name')->get();
        $partners = DiscountPartner::with('category.parent')->withCount(['branches', 'benefits', 'uses' => fn ($x) => $x->whereNull('voided_at')])
            ->where('establishment_id', $est->id)
            ->when($cat, fn ($x) => $x->whereHas('category', fn ($y) => $y->where('public_id', $cat)->orWhereHas('parent', fn ($z) => $z->where('public_id', $cat))))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('name', 'like', "%$q%")->orWhere('name_en', 'like', "%$q%")))
            ->orderByDesc('is_featured')->orderBy('sort')->orderBy('name')->paginate(40)->withQueryString();

        return view('discount-cards.network', ['partners' => $partners, 'categories' => $categories, 'cat' => $cat, 'q' => $q,
            'settings' => DiscountCards::settings($est), 'est' => $est, 'total' => DiscountPartner::where('establishment_id', $est->id)->count()]);
    }

    private function partnerRules(User $u): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', Rule::exists('discount_categories', 'public_id')->where('establishment_id', $u->establishment_id)],
            'headline' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:3000'],
            'description_en' => ['nullable', 'string', 'max:3000'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['nullable', 'url:https,http', 'max:200'],
            'instagram' => ['nullable', 'string', 'max:60', 'regex:/^@?[A-Za-z0-9._]+$/'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contract_ends_on' => ['nullable', 'date'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    private function partnerAttrs(Request $request, array $data, ?DiscountPartner $partner = null): array
    {
        $u = $request->user();
        $attrs = collect($data)->except(['category', 'logo', 'remove_logo'])->all();
        $attrs['instagram'] = isset($attrs['instagram']) ? ltrim($attrs['instagram'], '@') : null;
        $attrs['discount_category_id'] = ! empty($data['category']) ? DiscountCategory::where('establishment_id', $u->establishment_id)->where('public_id', $data['category'])->value('id') : null;
        $attrs['is_featured'] = (bool) ($data['is_featured'] ?? false);
        $attrs['is_active'] = (bool) ($data['is_active'] ?? false);
        $attrs['sort'] = (int) ($data['sort'] ?? 0);
        if ($request->boolean('remove_logo') && $partner?->logo_path) {
            Storage::disk('local')->delete($partner->logo_path);
            $attrs['logo_path'] = null;
        }
        if ($file = $request->file('logo')) {
            $partner?->logo_path && Storage::disk('local')->delete($partner->logo_path);
            $attrs['logo_path'] = $file->store('discount-partners/'.$u->establishment_id, 'local');
        }

        return $attrs;
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate($this->partnerRules($u));
        $partner = DiscountPartner::create($this->partnerAttrs($request, $data) + ['establishment_id' => $u->establishment_id,
            'slug' => DiscountCards::slug($u->establishment_id, $data['name_en'] ?? '' ?: $data['name'])]);

        return redirect()->route('discount-cards.network.show', $partner)->with('status', __('أُضيف الشريك. أضف فروعه ومزاياه.'));
    }

    public function show(Request $request, DiscountPartner $partner): View
    {
        $u = $request->user();
        $this->partnerOf($u, $partner);
        $partner->load('category.parent', 'branches', 'benefits');
        $uses = DiscountCardUse::with('card:id,public_id,number,holder_name,party_id', 'card.party:id,name', 'benefit:id,title', 'branch:id,name')
            ->where('discount_partner_id', $partner->id)->latest('id')->limit(30)->get();
        $stats = DiscountCardUse::where('discount_partner_id', $partner->id)->whereNull('voided_at')->reorder()
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(bill_amount), 0) as bills, COALESCE(SUM(discount_amount), 0) as saved, COUNT(DISTINCT discount_card_id) as cards')->first();

        return view('discount-cards.partner', ['partner' => $partner, 'uses' => $uses, 'stats' => $stats, 'est' => $u->establishment,
            'categories' => DiscountCategory::with('children')->where('establishment_id', $u->establishment_id)->whereNull('parent_id')->orderBy('sort')->orderBy('name')->get(),
            'plans' => DiscountPlan::where('establishment_id', $u->establishment_id)->orderBy('sort')->orderBy('id')->get()]);
    }

    public function update(Request $request, DiscountPartner $partner): RedirectResponse
    {
        $u = $request->user();
        $this->partnerOf($u, $partner);
        $data = $request->validate($this->partnerRules($u) + ['slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            Rule::unique('discount_partners', 'slug')->where('establishment_id', $u->establishment_id)->ignore($partner->id)]]);
        $attrs = $this->partnerAttrs($request, $data, $partner);
        $attrs['slug'] = ($data['slug'] ?? null) ?: $partner->slug;
        $partner->update($attrs);

        return back()->with('status', __('حُفظ الشريك.'));
    }

    public function destroy(Request $request, DiscountPartner $partner): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        if ($partner->uses()->exists()) {
            $partner->update(['is_active' => false]);

            return redirect()->route('discount-cards.network.index')->with('warning', __('للشريك استخدامات مسجلة، فأُوقف بدل الحذف.'));
        }
        $partner->logo_path && Storage::disk('local')->delete($partner->logo_path);
        $partner->delete();

        return redirect()->route('discount-cards.network.index')->with('status', __('حُذف الشريك.'));
    }

    /** رابط تحقق جديد للشريك (يتوقف القديم فورًا) */
    public function token(Request $request, DiscountPartner $partner): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        $partner->forceFill(['verify_token' => Str::random(43)])->save();

        return back()->with('status', __('أُنشئ رابط تحقق جديد، وتوقف الرابط السابق.'));
    }

    // ───────────────────────── الفروع ─────────────────────────

    private function branchData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:60'],
            'district' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:200'],
            'point.lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:point.lng'],
            'point.lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:point.lat'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'hours' => ['nullable', 'string', 'max:120'],
        ]);
        $point = $data['point'] ?? [];
        unset($data['point']);

        return $data + ['lat' => $point['lat'] ?? null, 'lng' => $point['lng'] ?? null];
    }

    public function storeBranch(Request $request, DiscountPartner $partner): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        $partner->branches()->create($this->branchData($request));

        return back()->with('status', __('أُضيف الفرع.'));
    }

    public function updateBranch(Request $request, DiscountPartner $partner, DiscountPartnerBranch $branch): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        abort_unless($branch->discount_partner_id === $partner->id, 404);
        $branch->update($this->branchData($request));

        return back()->with('status', __('حُفظ الفرع.'));
    }

    public function destroyBranch(Request $request, DiscountPartner $partner, DiscountPartnerBranch $branch): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        abort_unless($branch->discount_partner_id === $partner->id, 404);
        $branch->delete();

        return back()->with('status', __('حُذف الفرع.'));
    }

    // ───────────────────────── المزايا ─────────────────────────

    private function benefitData(Request $request): array
    {
        $u = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'title_en' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(DiscountBenefit::TYPES))],
            'value' => ['nullable', 'required_unless:type,offer', 'numeric', 'min:0', 'max:9999999', Rule::when($request->input('type') === 'percent', ['max:100'])],
            'scope' => ['required', Rule::in(array_keys(DiscountBenefit::SCOPES))],
            'scope_text' => ['nullable', 'required_unless:scope,all', 'string', 'max:150'],
            'original_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'min_spend' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'max_discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'limit_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'limit_period' => ['nullable', 'required_with:limit_count', Rule::in(array_keys(DiscountBenefit::PERIODS))],
            'plans' => ['nullable', 'array'],
            'plans.*' => ['string', Rule::exists('discount_plans', 'public_id')->where('establishment_id', $u->establishment_id)],
            'terms' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $plans = $data['plans'] ?? [];
        unset($data['plans']);
        $all = DiscountPlan::where('establishment_id', $u->establishment_id)->count();
        $ids = DiscountPlan::where('establishment_id', $u->establishment_id)->whereIn('public_id', $plans)->pluck('id')->all();

        return ['value' => (float) ($data['value'] ?? 0), 'scope_text' => $data['scope'] === 'all' ? null : $data['scope_text'], 'is_active' => (bool) ($data['is_active'] ?? false),
            'sort' => (int) ($data['sort'] ?? 0), 'limit_period' => ! empty($data['limit_count']) ? $data['limit_period'] : null,
            // كل الخطط أو بلا اختيار = null (تشمل الخطط الجديدة لاحقًا)
            'plan_ids' => $ids && count($ids) < $all ? $ids : null] + $data;
    }

    public function storeBenefit(Request $request, DiscountPartner $partner): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        $partner->benefits()->create($this->benefitData($request));

        return back()->with('status', __('أُضيفت الميزة.'));
    }

    public function updateBenefit(Request $request, DiscountPartner $partner, DiscountBenefit $benefit): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        abort_unless($benefit->discount_partner_id === $partner->id, 404);
        $benefit->update($this->benefitData($request));

        return back()->with('status', __('حُفظت الميزة.'));
    }

    public function destroyBenefit(Request $request, DiscountPartner $partner, DiscountBenefit $benefit): RedirectResponse
    {
        $this->partnerOf($request->user(), $partner);
        abort_unless($benefit->discount_partner_id === $partner->id, 404);
        $benefit->delete(); // الاستخدامات السابقة تبقى بلا ميزة (nullOnDelete)

        return back()->with('status', __('حُذفت الميزة.'));
    }

    // ───────────────────────── الفئات ─────────────────────────

    public function categories(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('discount-cards.categories', [
            'categories' => DiscountCategory::with(['children' => fn ($q) => $q->withCount('partners')])->withCount('partners')->where('establishment_id', $est->id)->whereNull('parent_id')->orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    private function categoryData(Request $request, ?DiscountCategory $category = null): array
    {
        $u = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'name_en' => ['nullable', 'string', 'max:80'],
            'icon' => ['required', Rule::in(array_keys(DiscountCategory::ICONS))],
            'parent' => ['nullable', 'string', Rule::exists('discount_categories', 'public_id')->where('establishment_id', $u->establishment_id)->whereNull('parent_id')],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $parent = ! empty($data['parent']) ? DiscountCategory::where('establishment_id', $u->establishment_id)->where('public_id', $data['parent'])->first() : null;
        // فئة لها فروع لا تصير فرعًا (مستويان فقط)
        if ($parent && ($parent->id === $category?->id || $category?->children()->exists())) {
            $parent = null;
        }

        return ['name' => $data['name'], 'name_en' => $data['name_en'] ?? null, 'icon' => $data['icon'], 'parent_id' => $parent?->id,
            'sort' => (int) ($data['sort'] ?? 0), 'is_active' => (bool) ($data['is_active'] ?? false)];
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        DiscountCategory::create($this->categoryData($request) + ['establishment_id' => $request->user()->establishment_id]);

        return back()->with('status', __('أُضيفت الفئة.'));
    }

    public function updateCategory(Request $request, DiscountCategory $category): RedirectResponse
    {
        abort_unless($category->establishment_id === $request->user()->establishment_id, 404);
        $category->update($this->categoryData($request, $category));

        return back()->with('status', __('حُفظت الفئة.'));
    }

    public function destroyCategory(Request $request, DiscountCategory $category): RedirectResponse
    {
        abort_unless($category->establishment_id === $request->user()->establishment_id, 404);
        if ($category->partners()->exists() || $category->children()->exists()) {
            return back()->with('error', __('في الفئة شركاء أو فئات فرعية. انقلهم أولًا أو أوقف الفئة.'));
        }
        $category->delete();

        return back()->with('status', __('حُذفت الفئة.'));
    }

    public function starter(Request $request): RedirectResponse
    {
        $n = $this->cards->starter($request->user()->establishment);

        return back()->with('status', $n ? __('أُضيفت :n فئة.', ['n' => $n]) : __('الفئات الجاهزة موجودة.'));
    }

    // ───────────────────────── الخطط والإعدادات ─────────────────────────

    public function plans(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('discount-cards.plans', [
            'plans' => DiscountPlan::withCount(['cards', 'cards as active_count' => fn ($q) => $q->activeToday()])
                ->where('establishment_id', $est->id)->orderBy('sort')->orderBy('id')->get(),
            'settings' => DiscountCards::settings($est), 'est' => $est,
        ]);
    }

    private function planData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'name_en' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'members' => ['required', 'integer', 'min:1', 'max:10'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
            'renewable' => ['nullable', 'boolean'],
        ]);

        return ['sort' => (int) ($data['sort'] ?? 0), 'is_active' => (bool) ($data['is_active'] ?? false), 'renewable' => (bool) ($data['renewable'] ?? false)] + $data;
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $plan = DiscountPlan::create($this->planData($request) + ['establishment_id' => $request->user()->establishment_id]);
        $this->cards->syncProduct($plan);

        return back()->with('status', __('أُضيفت الخطة، وصنفها جاهز للبيع في نقطة البيع والمتجر.'));
    }

    public function updatePlan(Request $request, DiscountPlan $plan): RedirectResponse
    {
        abort_unless($plan->establishment_id === $request->user()->establishment_id, 404);
        $plan->update($this->planData($request));
        $this->cards->syncProduct($plan);

        return back()->with('status', __('حُفظت الخطة.'));
    }

    public function destroyPlan(Request $request, DiscountPlan $plan): RedirectResponse
    {
        abort_unless($plan->establishment_id === $request->user()->establishment_id, 404);
        if ($plan->cards()->exists()) {
            $plan->update(['is_active' => false]);
            $plan->product?->update(['is_active' => false]);

            return back()->with('warning', __('صدرت بطاقات من الخطة، فأُوقفت بدل الحذف.'));
        }
        $plan->product?->delete();
        $plan->delete();

        return back()->with('status', __('حُذفت الخطة.'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'public' => ['nullable', 'boolean'],
            'title' => ['nullable', 'string', 'max:80'],
            'about' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:4000'],
            'require_reference' => ['nullable', 'boolean'],
        ]);
        $settings = $est->settings ?? [];
        $settings['discount_cards'] = ['public' => (bool) ($data['public'] ?? false), 'title' => $data['title'] ?? null, 'about' => $data['about'] ?? null,
            'terms' => $data['terms'] ?? null, 'require_reference' => (bool) ($data['require_reference'] ?? false)];
        $est->update(['settings' => $settings]);

        return back()->with('status', __('حُفظت إعدادات الشبكة.'));
    }
}
