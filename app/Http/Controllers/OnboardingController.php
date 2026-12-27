<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Product;
use App\Platform\Onboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * معالج ترحيب التاجر وقائمة «ابدأ هنا» (TAS-2976): خطوة في كل صفحة مع شريط التقدّم والتخطي.
 * الهوية والفرع تُحفظ بنقاط الحفظ القائمة (manage.establishment وmanage.update)، والأصناف السريعة هنا.
 */
class OnboardingController extends Controller
{
    public function show(Request $request, ?string $step = null): View|RedirectResponse
    {
        $this->owner($request);
        $est = $request->user()->establishment;
        $flow = Onboarding::for($est);
        $steps = $flow->steps();
        if ($step === null) {
            return redirect()->route('onboarding', $flow->next(null, $steps) ?? 'activity');
        }
        abort_unless(isset($steps[$step]), 404);
        $keys = array_keys($steps);
        $i = array_search($step, $keys, true);
        $branch = $flow->mainBranch();

        return view('onboarding', [
            'steps' => $steps, 'step' => $steps[$step], 'progress' => $flow->progress($steps),
            'prev' => $keys[$i - 1] ?? null, 'next' => $keys[$i + 1] ?? null,
            'est' => $est, 'branch' => $branch, 'restaurant' => $flow->restaurant(), 'cloud' => $flow->cloud(), 'channels' => $flow->channels(), 'firstSale' => $flow->firstSale(), 'medical' => $flow->medical(), 'places' => $flow->identityPlaces(),
            'store' => \App\Models\OnlineStore::shops()->where('establishment_id', $est->id)->orderBy('id')->first(),
            'activities' => Activity::where('establishment_id', $est->id)->where('is_active', true)->orderByDesc('is_primary')->get(),
            'register' => $branch ? CashRegister::where('branch_id', $branch->id)->orderBy('id')->first() : null,
            'categories' => Category::where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'products' => Product::where('establishment_id', $est->id)->latest('id')->limit(5)->get(['id', 'name', 'price']),
            'productCount' => Product::where('establishment_id', $est->id)->count(),
            'libraries' => app(\App\Services\ProductLibrary::class)->available($est)->filter(fn ($l) => $l->items_count > 0)->values(),
        ]);
    }

    /** أول الأصناف: حتى 10 أسطر بالاسم والسعر والتصنيف (منتج مخزني بوحدة الحبة) */
    public function products(Request $request): RedirectResponse
    {
        $this->owner($request);
        $est = $request->user()->establishment;
        $rows = collect((array) $request->input('items'))->filter(fn ($r) => filled($r['name'] ?? null) || filled($r['price'] ?? null))->values();
        $request->merge(['items' => $rows->all()]);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'items.*.category_id' => ['nullable', Rule::exists('categories', 'id')->where('establishment_id', $est->id)],
        ], ['items.required' => __('اكتب اسم صنف واحد على الأقل وسعره.')], ['items.*.name' => __('اسم الصنف'), 'items.*.price' => __('السعر')]);
        DB::transaction(function () use ($data, $est) {
            foreach ($data['items'] as $row) {
                Product::create([
                    'establishment_id' => $est->id, 'name' => trim($row['name']), 'price' => $row['price'], 'category_id' => $row['category_id'] ?? null,
                    'sku' => Product::nextSku($est->id), 'type' => 'stock', 'unit' => 'pcs', 'cost' => 0,
                    'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true,
                ]);
            }
        });

        return redirect()->route('onboarding', 'products')->with('status', trans_choice('{1} أُضيف صنف واحد.|{2} أُضيف صنفان.|[3,10] أُضيفت :count أصناف.|[11,*] أُضيف :count صنفًا.', count($data['items']), ['count' => count($data['items'])]));
    }

    /** تخطي الخطوة: تبقى في القائمة بعلامة «تخطيتها» ويعود إليها المالك متى شاء */
    public function skip(Request $request, string $step): RedirectResponse
    {
        $this->owner($request);
        $flow = Onboarding::for($request->user()->establishment);
        abort_unless(isset($flow->definitions()[$step]), 404);
        $flow->skip($step);
        $next = $flow->next($step);

        return $next ? redirect()->route('onboarding', $next) : redirect()->route('dashboard');
    }

    /** إخفاء قائمة «ابدأ هنا» من لوحة التحكم، أو إظهارها من جديد */
    public function hide(Request $request): RedirectResponse
    {
        $this->owner($request);
        $hidden = ! $request->boolean('show');
        Onboarding::for($request->user()->establishment)->hide($hidden);

        return $hidden
            ? back()->with('status', __('أخفينا قائمة «ابدأ هنا». تعود إليها من «الإعدادات» متى شئت.'))
            : redirect()->route('onboarding');
    }

    private function owner(Request $request): void
    {
        abort_unless($request->user()->isOwner(), 403);
    }
}
