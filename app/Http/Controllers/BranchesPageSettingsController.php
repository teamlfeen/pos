<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshLoyaltyCards;
use App\Models\Branch;
use App\Models\OnlineStore;
use App\Models\WalletPass;
use App\Services\BranchesPage;
use App\Services\BranchMenu;
use App\Services\LfeenMaps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * إعداد صفحة الفروع العامة (TAS-3204): النشر والرابط، والاسم الظاهر والنبذة، والفروع الظاهرة، وحسابات التواصل،
 * وساعات دوام كل فرع (هي نفسها ساعات المنيو: BranchMenu)، ورمز QR للصفحة ولكل فرع.
 */
class BranchesPageSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = BranchesPage::candidates($est)->each(fn (Branch $b) => $b->setRelation('establishment', $est));

        return view('settings.branches-page', [
            'est' => $est,
            'settings' => BranchesPage::settings($est),
            'slug' => $est->branches_slug ?: BranchesPage::suggest($est),
            'title' => BranchesPage::title($est),
            'url' => $est->branches_slug ? BranchesPage::url($est) : null,
            'enabled' => BranchesPage::enabled($est),
            'store' => BranchesPage::store($est),
            'branches' => $branches->map(fn (Branch $b) => [
                'model' => $b, 'hours' => BranchMenu::for($b)['hours'], 'address' => $b->hasOwnAddress(), 'map' => (bool) $b->directionsUrl(), 'located' => $b->lat !== null,
            ]),
            'cloud' => Branch::query()->where('establishment_id', $est->id)->where('is_active', true)->where('site_type', 'cloud')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $request->merge(['branches_slug' => BranchesPage::normalize($request->input('branches_slug'))]);
        $url = ['nullable', 'string', 'max:300', 'url:https,http'];
        $data = $request->validate([
            'on' => ['nullable', 'boolean'],
            'branches_slug' => ['required', 'string'],
            'title' => [Rule::requiredIf(fn () => $request->boolean('on') && blank($est->brand_name) && blank($est->brand_name_en) && ! BranchesPage::store($est)), 'nullable', 'string', 'max:80'],
            'about' => ['nullable', 'string', 'max:'.BranchesPage::ABOUT_MAX],
            'about_en' => ['nullable', 'string', 'max:'.BranchesPage::ABOUT_MAX],
            'view' => ['required', Rule::in(array_keys(OnlineStore::BRANCH_VIEWS))],
            'wa_text' => ['nullable', 'string', 'max:'.BranchesPage::ABOUT_MAX],
            'shown' => ['nullable', 'array'],
            'shown.*' => ['integer'],
            'social' => ['nullable', 'array'],
            ...collect(OnlineStore::SOCIALS)->mapWithKeys(fn ($l, $k) => ['social.'.$k => $url])->all(),
            'website' => $url,
            'email' => ['nullable', 'email', 'max:120'],
            'heading' => ['nullable', 'string', 'max:60'],
            'heading_en' => ['nullable', 'string', 'max:60'],
            'pin' => ['nullable', Rule::in(array_keys(BranchesPage::PINS))],
            'map_type' => ['nullable', Rule::in(array_keys(BranchesPage::MAP_TYPES))],
            'qr' => ['nullable', 'boolean'],
            'filters' => ['nullable', 'boolean'],
        ], [], [
            'heading' => __('عنوان القائمة'), 'heading_en' => __('عنوان القائمة بالإنجليزية'), 'pin' => __('علامة الفرع على الخريطة'), 'map_type' => __('نمط الخريطة'),
            'branches_slug' => __('رابط الصفحة'), 'title' => __('الاسم الظاهر'), 'about' => __('نبذة'), 'about_en' => __('نبذة بالإنجليزية'),
            'wa_text' => __('رسالة واتساب الجاهزة'), 'website' => __('الموقع الإلكتروني'), 'email' => __('البريد الإلكتروني'),
            ...collect(OnlineStore::SOCIALS)->mapWithKeys(fn ($l, $k) => ['social.'.$k => __($l)])->all(),
        ]);
        if ($error = BranchesPage::invalidReason($data['branches_slug'], $est)) {
            return back()->withErrors(['branches_slug' => $error])->withInput();
        }
        // المخفي = كل فرع يمكن عرضه ولم يُختر، فيظهر الفرع الجديد تلقائيًا
        $ids = BranchesPage::candidates($est)->pluck('id')->all();
        $shown = array_map('intval', $data['shown'] ?? []);
        $est->branches_slug = $data['branches_slug'];
        $est->settings = array_merge($est->settings ?? [], ['branches_page' => [
            'on' => $request->boolean('on'),
            'title' => $data['title'] ?? null,
            'about' => $data['about'] ?? null,
            'about_en' => $data['about_en'] ?? null,
            'view' => $data['view'],
            'wa_text' => $data['wa_text'] ?? null,
            'hidden' => array_values(array_diff($ids, $shown)),
            'social' => collect(OnlineStore::SOCIALS)->map(fn ($l, $k) => $data['social'][$k] ?? null)->filter()->all(),
            'website' => $data['website'] ?? null,
            'email' => $data['email'] ?? null,
            'heading' => $data['heading'] ?? null,
            'heading_en' => $data['heading_en'] ?? null,
            'pin' => $data['pin'] ?? 'logo',
            'map_type' => $data['map_type'] ?? 'roadmap',
            'qr' => ! $request->has('qr') || $request->boolean('qr'),
            'filters' => ! $request->has('filters') || $request->boolean('filters'),
        ]]);
        $est->save();
        // خريطة متاجر لفين (TAS-3206) تعرض التغيير فورًا
        LfeenMaps::forget();

        // رابط صفحة الفروع والتواصل في ظهر بطاقات المحفظة (TAS-3218)
        if (WalletPass::where('establishment_id', $est->id)->exists()) {
            RefreshLoyaltyCards::dispatch($est->id, null)->afterCommit();
        }

        return back()->with('status', BranchesPage::enabled($est)
            ? __('حُفظت صفحة الفروع، وهي منشورة على :url', ['url' => BranchesPage::url($est)])
            : __('حُفظت صفحة الفروع، وهي غير منشورة.'));
    }

    /** ساعات دوام الفرع: تظهر في صفحة الفروع ومواقع الفروع في المتجر والمنيو */
    public function hours(Request $request, Branch $branch): RedirectResponse
    {
        $user = $request->user();
        abort_unless($branch->establishment_id === $user->establishment_id && $user->branchIds()->contains($branch->id), 404);
        $data = $request->validate(BranchMenu::hoursRules(), [], BranchMenu::hoursAttributes() + ['days' => __('أيام العمل')]);
        $layout = BranchMenu::for($branch);
        $layout['hours'] = BranchMenu::hoursInput($data, $layout['hours']);
        BranchMenu::save($branch->establishment, $branch, $layout);

        return back()->with('status', __('حُفظت ساعات دوام «:b».', ['b' => $branch->name]));
    }
}
