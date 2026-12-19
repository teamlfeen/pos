<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Services\CustomerScreens;
use App\Support\Barcode;
use App\Support\CustomerScreenDesign;
use App\Support\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** تخصيص شاشة العميل (TAS-3478): تصميم عام للمنشأة، ولكل فرع تصميم خاص، بمعاينة حية لحالات الشاشة */
class CustomerScreenDesignController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = $this->branches($request);
        $branch = $this->target($request, 'branch', $branches);

        return view('settings.customer-screen', [
            'branches' => $branches, 'branch' => $branch,
            'custom' => $branch ? CustomerScreenDesign::custom($branch) : true,
            'design' => $branch ? CustomerScreenDesign::for($branch) : CustomerScreenDesign::defaults($est),
            'following' => $branches->filter(fn ($b) => ! CustomerScreenDesign::custom($b))->pluck('name')->all(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $branch = $this->target($request, 'branch', $this->branches($request));
        $follow = $branch && $request->input('mode_follow') === 'default';
        $current = $branch ? CustomerScreenDesign::for($branch) : CustomerScreenDesign::defaults($est);
        $data = $follow ? [] : $this->validated($request);
        $uploads = $request->file('slides_add') ?? [];
        if (! $follow && count(array_intersect((array) ($data['slides_keep'] ?? []), $current['slides'])) + count($uploads) > CustomerScreenDesign::SLIDES_MAX) {
            return back()->withErrors(['slides_add' => __('الحد :n صور. احذف بعض الشرائح أو اختر صورًا أقل.', ['n' => CustomerScreenDesign::SLIDES_MAX])])->withInput();
        }
        $design = $follow ? [] : CustomerScreenDesign::fromInput($data, $current, $uploads, $est, true);
        CustomerScreenDesign::save($est, $branch, $design, $follow);

        return redirect()->route('customer-screen.edit', ['branch' => $branch?->public_id])->with('status', match (true) {
            ! $branch => __('حُفظ تصميم شاشة العميل، ويظهر في كل فرع لا يملك تصميمًا خاصًا.'),
            $follow => __('صارت شاشة العميل في «:b» تتبع التصميم العام.', ['b' => $branch->name]),
            default => __('حُفظ تصميم شاشة العميل في «:b».', ['b' => $branch->name]),
        });
    }

    /** المعاينة قبل الحفظ: الشاشة بالتصميم المرسل في حالة الانتظار أو البيع أو الشكر، وبلغة المعاينة */
    public function preview(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = $this->branches($request);
        $branch = $this->target($request, 'branch', $branches);
        if (in_array($request->input('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->input('lang'));
        }
        $current = $branch ? CustomerScreenDesign::for($branch) : CustomerScreenDesign::defaults($est);
        $design = $branch && $request->input('mode_follow') === 'default'
            ? CustomerScreenDesign::defaults($est) : CustomerScreenDesign::fromInput($this->validated($request), $current, [], $est, false);
        $show = $branch ?? $branches->first() ?? abort(404);
        // صندوق الفرع لرابط التسجيل؛ وفرع بلا صندوق يُعاين بصندوق غير محفوظ
        $register = CashRegister::where('branch_id', $show->id)->orderByDesc('is_active')->orderBy('id')->first()
            ?? (new CashRegister(['name' => __('الصندوق'), 'branch_id' => $show->id]))->forceFill(['public_id' => 'preview']);
        $register->setRelation('branch', $show->setRelation('establishment', $est));
        $state = in_array($request->input('state'), ['idle', 'sale', 'done'], true) ? $request->input('state') : 'idle';

        // الصور المختارة قبل الحفظ تظهر في المعاينة دون أن تُحفظ
        $extra = collect($request->file('slides_add') ?? [])->take(max(0, CustomerScreenDesign::SLIDES_MAX - count($design['slides'])))
            ->map(fn ($f) => 'data:image/webp;base64,'.base64_encode(ProductImage::encode($f, 1280)))->all();

        return view('pos-display', ['design' => $design, 'preview' => $this->sample($state), 'extraSlides' => $extra] + CustomerScreens::viewData($register, $request->getHost()));
    }

    private function validated(Request $request): array
    {
        $text = ['nullable', 'string', 'max:'.CustomerScreenDesign::TEXT_MAX];
        $note = ['nullable', 'string', 'max:'.CustomerScreenDesign::NOTE_MAX];

        return $request->validate([
            'template' => ['required', Rule::in(array_keys(CustomerScreenDesign::TEMPLATES))],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'welcome' => $text, 'welcome_en' => $text, 'tagline' => $text, 'tagline_en' => $text,
            'thanks' => $text, 'thanks_en' => $text, 'thanks_note' => $note, 'thanks_note_en' => $note,
            'seconds' => ['required', Rule::in(CustomerScreenDesign::SECONDS)],
            'done_seconds' => ['required', Rule::in(CustomerScreenDesign::DONE_SECONDS)],
            'show' => ['array'], 'show.*' => ['boolean'],
            'slides_keep' => ['array'], 'slides_keep.*' => ['string'],
            'slides_add' => ['array', 'max:'.CustomerScreenDesign::SLIDES_MAX],
            'slides_add.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.CustomerScreenDesign::IMAGE_KB],
        ], ['color.regex' => __('اللون بصيغة ‎#RRGGBB.')], [
            'welcome' => __('عبارة الترحيب'), 'welcome_en' => __('عبارة الترحيب بالإنجليزية'), 'tagline' => __('السطر التعريفي'), 'tagline_en' => __('السطر التعريفي بالإنجليزية'),
            'thanks' => __('عبارة الشكر'), 'thanks_en' => __('عبارة الشكر بالإنجليزية'), 'thanks_note' => __('رسالة بعد الشكر'), 'thanks_note_en' => __('رسالة بعد الشكر بالإنجليزية'),
            'slides_add' => __('الشرائح'), 'slides_add.*' => __('الشريحة'),
        ]);
    }

    /** حالة تجريبية للمعاينة بأصناف ومبالغ ثابتة */
    private function sample(string $state): array
    {
        $ar = app()->getLocale() === 'ar';
        if ($state === 'sale') {
            return ['type' => 'cart', 'party' => '', 'goal' => '', 'lines' => [
                ['name' => $ar ? 'قهوة مختصة' : 'Specialty coffee', 'unit' => $ar ? 'كوب' : 'cup', 'qty' => 2, 'price' => 18, 'total' => 36, 'save' => 0],
                ['name' => $ar ? 'كرواسون بالزبدة' : 'Butter croissant', 'unit' => $ar ? 'حبة' : 'pc', 'qty' => 1, 'price' => 12, 'total' => 10.8, 'save' => 1.2, 'promo' => $ar ? 'خصم الصباح' : 'Morning offer'],
                ['name' => $ar ? 'ماء معدني' : 'Mineral water', 'unit' => $ar ? 'عبوة' : 'bottle', 'qty' => 3, 'price' => 2, 'total' => 6, 'save' => 0],
            ], 'net' => 45.91, 'vat' => 6.89, 'total' => 52.8, 'save' => 1.2, 'paid' => 0, 'rest' => 52.8, 'paying' => false, 'methods' => [], 'points' => null];
        }
        if ($state === 'done') {
            return ['type' => 'done', 'number' => 'INV-1024', 'total' => 52.8, 'change' => 7.2, 'methods' => [$ar ? 'نقدًا' : 'Cash'],
                'qr' => Barcode::qrDataUri('https://example.com/i/preview', 220), 'points_earned' => 0, 'points_balance' => 0];
        }

        return [];
    }

    private function branches(Request $request): Collection
    {
        $user = $request->user();

        return Branch::where(['establishment_id' => $user->establishment_id, 'is_active' => true])->whereIn('id', $user->branchIds())->orderBy('name')->get();
    }

    private function target(Request $request, string $key, Collection $branches): ?Branch
    {
        $v = (string) $request->input($key);

        return $v === '' || $v === 'default' ? null : ($branches->firstWhere('public_id', $v) ?? abort(404));
    }
}
