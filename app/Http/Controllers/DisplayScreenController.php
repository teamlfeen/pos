<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DisplayScreen;
use App\Models\DisplaySlide;
use App\Services\DisplayScreens;
use App\Support\Barcode;
use App\Support\BranchBrand;
use App\Support\MenuDesign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** شاشات العرض الإعلانية (TAS-3379): الشاشات وشرائحها من الإعدادات، والرابط العام /tv/{token} بلا دخول */
class DisplayScreenController extends Controller
{
    // ===== التاجر =====
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.display-screens', [
            'screens' => DisplayScreen::with('branch:id,name')->withCount(['slides', 'slides as live_slides_count' => fn ($q) => $q->where('is_active', true)])
                ->where('establishment_id', $est->id)->orderBy('branch_id')->orderBy('name')->get(),
            'branches' => Branch::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $this->screenData($request, true);
        $screen = DisplayScreens::create($est, Branch::findOrFail($data['branch_id']), $data);

        return redirect()->route('display-screens.show', $screen)->with('status', __('أُضيفت الشاشة «:name». أضف شرائحها ثم افتح رابطها على الشاشة.', ['name' => $screen->name]));
    }

    public function show(Request $request, DisplayScreen $screen): View
    {
        $this->own($request, $screen);
        $est = $request->user()->establishment;

        return view('settings.display-screen', [
            'screen' => $screen->load('branch:id,name'),
            'slides' => $screen->slides()->get(),
            'branches' => Branch::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'promotions' => DisplayScreens::promotionChoices($est),
            'categories' => Category::where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->get(['id', 'name']),
            'qr' => Barcode::qrDataUri($screen->url(), 240),
        ]);
    }

    public function update(Request $request, DisplayScreen $screen): RedirectResponse
    {
        $this->own($request, $screen);
        $screen->update($this->screenData($request, false));

        return back()->with('status', __('حُفظت الشاشة.'));
    }

    /** رابط جديد للشاشة: القديم يتوقف فورًا (لشاشة ضاعت أو رابط تسرّب) */
    public function renew(Request $request, DisplayScreen $screen): RedirectResponse
    {
        $this->own($request, $screen);
        $screen->update(['token' => DisplayScreens::newToken(), 'last_seen_at' => null, 'user_agent' => null]);

        return back()->with('status', __('جُدّد الرابط وتوقف الرابط القديم. افتح الرابط الجديد على الشاشة.'));
    }

    public function destroy(Request $request, DisplayScreen $screen): RedirectResponse
    {
        $this->own($request, $screen);
        $files = DisplayScreens::files($screen);
        $screen->delete();
        foreach ($files as $path) {
            DisplayScreens::deleteMedia($screen->establishment, $path);
        }

        return redirect()->route('display-screens.index')->with('status', __('حُذفت الشاشة «:name» وتوقف رابطها.', ['name' => $screen->name]));
    }

    // ===== الشرائح =====
    public function storeSlide(Request $request, DisplayScreen $screen): RedirectResponse
    {
        $this->own($request, $screen);
        if ($screen->slides()->count() >= DisplayScreens::MAX_SLIDES) {
            return back()->with('error', __('وصلت الشاشة إلى الحد الأقصى (:n شريحة).', ['n' => DisplayScreens::MAX_SLIDES]));
        }
        $type = $request->validate(['type' => ['required', Rule::in(array_keys(DisplaySlide::TYPES))]])['type'];
        [$seconds, $config, $active] = $this->slideData($request, $screen, $type, null);
        $screen->slides()->create(['type' => $type, 'seconds' => $seconds, 'config' => $config, 'is_active' => $active, 'sort' => (int) $screen->slides()->max('sort') + 1]);

        return back()->with('status', __('أُضيفت الشريحة.'));
    }

    public function updateSlide(Request $request, DisplayScreen $screen, DisplaySlide $slide): RedirectResponse
    {
        $this->ownSlide($request, $screen, $slide);
        $old = $slide->conf('path');
        [$seconds, $config, $active] = $this->slideData($request, $screen, $slide->type, $slide);
        $slide->update(['seconds' => $seconds, 'config' => $config, 'is_active' => $active]);
        if ($old && $old !== ($config['path'] ?? null)) {
            DisplayScreens::deleteMedia($screen->establishment, $old);
        }

        return back()->with('status', __('حُفظت الشريحة.'));
    }

    public function toggleSlide(Request $request, DisplayScreen $screen, DisplaySlide $slide): RedirectResponse
    {
        $this->ownSlide($request, $screen, $slide);
        $slide->update(['is_active' => ! $slide->is_active]);

        return back()->with('status', $slide->is_active ? __('ستظهر الشريحة على الشاشة.') : __('أُخفيت الشريحة عن الشاشة.'));
    }

    /** نقل الشريحة خطوة للأعلى أو للأسفل (يعيد ترقيم الترتيب كله) */
    public function moveSlide(Request $request, DisplayScreen $screen, DisplaySlide $slide): RedirectResponse
    {
        $this->ownSlide($request, $screen, $slide);
        $dir = $request->validate(['dir' => ['required', Rule::in(['up', 'down'])]])['dir'];
        $ids = $screen->slides()->pluck('id')->all();
        $i = array_search($slide->id, $ids, true);
        $j = $dir === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            DB::transaction(function () use ($ids) {
                foreach ($ids as $n => $id) {
                    DisplaySlide::whereKey($id)->update(['sort' => $n + 1]);
                }
            });
        }

        return back();
    }

    public function destroySlide(Request $request, DisplayScreen $screen, DisplaySlide $slide): RedirectResponse
    {
        $this->ownSlide($request, $screen, $slide);
        $slide->delete();
        if ($slide->type === 'media') {
            DisplayScreens::deleteMedia($screen->establishment, $slide->conf('path'));
        }

        return back()->with('status', __('حُذفت الشريحة.'));
    }

    // ===== الشاشة (بلا دخول) =====
    public function screen(Request $request, string $token): View|BaseResponse
    {
        $screen = DisplayScreens::byToken($token);
        if (! $screen) {
            return response()->view('display.stopped', [], 410);
        }
        if (! $request->boolean('preview')) {
            DisplayScreens::seen($screen, $request->userAgent());
        }
        $est = $screen->branch->establishment;

        return view('display.screen', ['screen' => $screen, 'feed' => DisplayScreens::feed($screen), 'brandCss' => BranchBrand::css($screen->branch),
            'title' => BranchBrand::name($screen->branch, $est)]);
    }

    /** البيانات كل 30 ثانية: الأسعار والعروض والتوفر لحظة الطلب، و410 إن توقف الرابط (تمسح الشاشة نسختها المحفوظة) */
    public function data(Request $request, string $token): JsonResponse
    {
        $screen = DisplayScreens::byToken($token);
        if (! $screen) {
            return response()->json(['status' => 'stopped'], 410);
        }
        if (! $request->boolean('preview')) {
            DisplayScreens::seen($screen, $request->userAgent());
        }

        return response()->json(DisplayScreens::feed($screen))->header('Cache-Control', 'no-store');
    }

    /** عامل الخدمة: يحفظ الصفحة والبيانات والصور لتستمر الشاشة في العرض دون إنترنت (نطاقه رابط الشاشة وحده) */
    public function worker(string $token): BaseResponse
    {
        return response(view('display.worker')->render(), 200, ['Content-Type' => 'text/javascript; charset=utf-8', 'Cache-Control' => 'no-cache', 'Service-Worker-Allowed' => '/tv/']);
    }

    public function logo(Request $request, string $token): BaseResponse
    {
        $branch = DisplayScreens::byToken($token)?->branch;
        $path = $branch ? (BranchBrand::logoPath($branch, $request->boolean('dark')) ?? BranchBrand::logoPath($branch, false)) : null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    // ===== مساعدات =====
    private function screenData(Request $request, bool $creating): array
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'branch_id' => ['required', Rule::exists('branches', 'id')->where('establishment_id', $est->id)->where('is_active', true)],
            'orientation' => ['required', Rule::in(array_keys(DisplayScreen::ORIENTATIONS))],
            'lang' => ['required', Rule::in(array_keys(DisplayScreen::LANGS))],
            'theme' => ['required', Rule::in(array_keys(DisplayScreen::THEMES))],
            'hide_out_of_stock' => ['boolean'],
            'show_header' => ['boolean'],
            'is_active' => ['boolean'],
        ], [], ['name' => __('اسم الشاشة'), 'branch_id' => __('الفرع'), 'orientation' => __('الاتجاه'), 'lang' => __('اللغة'), 'theme' => __('المظهر')]);

        return ['name' => trim($data['name']), 'branch_id' => (int) $data['branch_id'], 'orientation' => $data['orientation'], 'lang' => $data['lang'], 'theme' => $data['theme'],
            'hide_out_of_stock' => (bool) ($data['hide_out_of_stock'] ?? false), 'show_header' => (bool) ($data['show_header'] ?? false),
            'is_active' => $creating ? true : (bool) ($data['is_active'] ?? false)];
    }

    /** @return array{0: int, 1: array, 2: bool} */
    private function slideData(Request $request, DisplayScreen $screen, string $type, ?DisplaySlide $slide): array
    {
        $est = $request->user()->establishment;
        $rules = [
            'seconds' => ['required', 'integer', 'min:'.DisplaySlide::MIN_SECONDS, 'max:'.DisplaySlide::MAX_SECONDS],
            'is_active' => ['boolean'],
        ];
        $rules += match ($type) {
            'media' => [
                'file' => [$slide ? 'nullable' : 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm', 'max:'.MenuDesign::VIDEO_KB],
                'fit' => ['required', Rule::in(['cover', 'contain'])],
            ],
            'promotion' => ['promotion_id' => ['required', Rule::exists('promotions', 'id')->where('establishment_id', $est->id)->whereNull('code')]],
            'category' => [
                'category_id' => ['required', Rule::exists('categories', 'id')->where('establishment_id', $est->id)],
                'layout' => ['required', Rule::in(array_keys(DisplaySlide::LAYOUTS))],
                'per_page' => ['required', 'integer', 'min:2', 'max:24'],
            ],
            'text' => [
                'title' => ['nullable', 'string', 'max:80', 'required_without:body'],
                'title_en' => ['nullable', 'string', 'max:80'],
                'body' => ['nullable', 'string', 'max:240'],
                'body_en' => ['nullable', 'string', 'max:240'],
                'bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'brand_bg' => ['boolean'],
            ],
        };
        $data = $request->validate($rules, [], [
            'seconds' => __('مدة الشريحة'), 'file' => __('الصورة أو الفيديو'), 'fit' => __('ملاءمة الصورة'), 'promotion_id' => __('العرض'),
            'category_id' => __('التصنيف'), 'layout' => __('الشكل'), 'per_page' => __('عدد الأصناف في الصفحة'),
            'title' => __('العنوان'), 'title_en' => __('العنوان بالإنجليزية'), 'body' => __('النص'), 'body_en' => __('النص بالإنجليزية'), 'bg' => __('لون الخلفية'),
        ]);
        // صورة الفيديو تتجاوز حد الصور: الصورة حتى 6 ميغابايت والفيديو حتى 12
        if (($file = $request->file('file')) && ! str_starts_with((string) $file->getMimeType(), 'video/') && $file->getSize() > MenuDesign::IMAGE_KB * 1024) {
            throw \Illuminate\Validation\ValidationException::withMessages(['file' => __('حجم الصورة أكبر من :n ميغابايت.', ['n' => MenuDesign::IMAGE_KB / 1024])]);
        }
        $config = match ($type) {
            'media' => (function () use ($request, $screen, $slide, $data) {
                [$path, $kind] = ($file = $request->file('file')) ? DisplayScreens::storeMedia($screen->establishment, $file) : [$slide?->conf('path'), $slide?->conf('kind')];

                return ['path' => $path, 'kind' => $kind, 'fit' => $data['fit']];
            })(),
            'promotion' => ['promotion_id' => (int) $data['promotion_id']],
            'category' => ['category_id' => (int) $data['category_id'], 'layout' => $data['layout'], 'per_page' => (int) $data['per_page']],
            'text' => [
                'title' => trim((string) ($data['title'] ?? '')) ?: null, 'title_en' => trim((string) ($data['title_en'] ?? '')) ?: null,
                'body' => trim((string) ($data['body'] ?? '')) ?: null, 'body_en' => trim((string) ($data['body_en'] ?? '')) ?: null,
                'bg' => ($data['brand_bg'] ?? false) || blank($data['bg'] ?? null) ? null : strtolower($data['bg']),
            ],
        };

        return [(int) $data['seconds'], $config, (bool) ($data['is_active'] ?? true)];
    }

    private function own(Request $request, DisplayScreen $screen): void
    {
        abort_unless($screen->establishment_id === $request->user()->establishment_id, 404);
    }

    private function ownSlide(Request $request, DisplayScreen $screen, DisplaySlide $slide): void
    {
        $this->own($request, $screen);
        abort_unless($slide->display_screen_id === $screen->id, 404);
    }
}
