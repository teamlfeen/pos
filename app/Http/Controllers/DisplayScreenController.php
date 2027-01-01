<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DisplayScreen;
use App\Models\DisplayScreenPairing;
use App\Models\DisplaySlide;
use App\Services\DisplayScreens;
use App\Support\Barcode;
use App\Support\BranchBrand;
use App\Support\MenuDesign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cookie;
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
        // رمز الربط اختياري: يُتحقق منه قبل الإنشاء، فالرمز الخاطئ لا يترك شاشة بلا جهاز
        $pairing = filled($request->input('code')) ? DisplayScreens::findPairing($est, $request->input('code')) : null;
        $screen = DB::transaction(function () use ($est, $data, $pairing) {
            $screen = DisplayScreens::create($est, Branch::findOrFail($data['branch_id']), $data);
            if ($pairing) {
                DisplayScreens::pair($pairing, $screen);
            }

            return $screen;
        });

        return redirect()->route('display-screens.show', $screen)->with('status', $pairing
            ? __('أُضيفت الشاشة «:name» ورُبطت بالجهاز، فاسمها ظاهر عليه الآن. أضف شرائحها.', ['name' => $screen->name])
            : __('أُضيفت الشاشة «:name». أضف شرائحها ثم افتح رابطها على الشاشة.', ['name' => $screen->name]));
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

    /** ربط جهاز (تلفزيون) بالشاشة بالرمز الظاهر عليه على /tv (TAS-3939) */
    public function pairDevice(Request $request, DisplayScreen $screen): RedirectResponse
    {
        $this->own($request, $screen);
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => __('رمز الربط')]);
        DisplayScreens::pair(DisplayScreens::findPairing($screen->establishment, $request->input('code')), $screen);

        return back()->with('status', __('رُبط الجهاز بالشاشة «:name»، فاسمها ظاهر عليه الآن.', ['name' => $screen->name]));
    }

    /** «تعريف الشاشة»: اسمها كبير على الجهاز نفسه لثوانٍ، لتعرف أي شاشة هي */
    public function identify(Request $request, DisplayScreen $screen): RedirectResponse
    {
        $this->own($request, $screen);
        if (! $screen->is_active) {
            return back()->with('warning', __('الشاشة موقوفة. فعّلها أولًا.'));
        }
        DisplayScreens::identify($screen);

        return back()->with($screen->isOnline() ? 'status' : 'warning', $screen->isOnline()
            ? __('يظهر الآن اسم «:name» كبيرًا على الشاشة المقصودة.', ['name' => $screen->name])
            : __('الشاشة «:name» غير متصلة الآن. سيظهر اسمها عليها إن اتصلت خلال :n ثانية.', ['name' => $screen->name, 'n' => DisplayScreen::IDENTIFY_SECONDS]));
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
        // البنر: عدة صور دفعة واحدة = صور متتابعة، شريحة لكل ملف بالإعدادات نفسها (TAS-3939)
        $files = $type === 'media' ? $this->mediaFiles($request, $screen) : [null];
        $sort = (int) $screen->slides()->max('sort');
        foreach ($files as $file) {
            [$seconds, $config, $active] = $this->slideData($request, $screen, $type, null, $file);
            $screen->slides()->create(['type' => $type, 'seconds' => $seconds, 'config' => $config, 'is_active' => $active, 'sort' => ++$sort]);
        }

        return back()->with('status', count($files) > 1 ? __('أُضيفت :n شرائح متتابعة.', ['n' => count($files)]) : __('أُضيفت الشريحة.'));
    }

    public function updateSlide(Request $request, DisplayScreen $screen, DisplaySlide $slide): RedirectResponse
    {
        $this->ownSlide($request, $screen, $slide);
        $old = $slide->conf('path');
        [$seconds, $config, $active] = $this->slideData($request, $screen, $slide->type, $slide, $slide->type === 'media' ? ($this->mediaFiles($request, $screen, true)[0] ?? null) : null);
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

    /**
     * سؤال الشاشة كل 5 ثوانٍ (TAS-3939): نسخة المحتوى (تغيّرها يجعل الشاشة تطلب بياناتها فورًا دون إعادة تشغيل)،
     * و«تعريف الشاشة» إن طُلب، ويسجّل اتصالها لتظهر «متصلة» في لوحة التحكم
     */
    public function ping(Request $request, string $token): JsonResponse
    {
        $screen = DisplayScreens::byToken($token);
        if (! $screen) {
            return response()->json(['status' => 'stopped'], 410);
        }
        if (! $request->boolean('preview')) {
            DisplayScreens::seen($screen, $request->userAgent());
        }
        $identify = $screen->identify_until?->isFuture() ? (int) ceil(now()->diffInSeconds($screen->identify_until, true)) : 0;

        return response()->json(['v' => DisplayScreens::version($screen), 'identify' => $identify, 'name' => $screen->name])->header('Cache-Control', 'no-store');
    }

    /** صفحة الربط على التلفزيون: رمز من 6 أرقام يكتبه التاجر في «شاشات العرض»، ثم تتحول وحدها إلى رابط الشاشة */
    public function pairPage(Request $request): View|BaseResponse
    {
        $p = DisplayScreenPairing::with('screen')->where('secret', (string) $request->cookie('tv_wait'))->first();
        if ($p?->screen && ($target = DisplayScreens::byToken($p->screen->token))) {
            return redirect()->to($target->url());
        }
        if (! $p || ! $p->isOpen()) {
            $p = DisplayScreens::openPairing($request->userAgent());
        }

        return response()->view('display.pair', ['p' => $p])
            ->withCookie(Cookie::make('tv_wait', $p->secret, 60 * 24 * 365, null, null, null, true, false, 'lax'));
    }

    /** حالة الرمز: مربوط (مع رابط الشاشة) أو ينتظر أو انتهى (فتطلب الصفحة رمزًا جديدًا) */
    public function pairStatus(string $secret): JsonResponse
    {
        $p = DisplayScreenPairing::with('screen')->where('secret', $secret)->first();
        $screen = $p?->screen ? DisplayScreens::byToken($p->screen->token) : null;
        if ($screen) {
            return response()->json(['status' => 'paired', 'url' => $screen->url()]);
        }

        return response()->json(['status' => $p && $p->isOpen() ? 'waiting' : 'expired'])->header('Cache-Control', 'no-store');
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
            'mode' => ['nullable', Rule::in(array_keys(DisplayScreen::MODES))],
            'hide_out_of_stock' => ['boolean'],
            'show_header' => ['boolean'],
            'is_active' => ['boolean'],
        ], [], ['name' => __('اسم الشاشة'), 'branch_id' => __('الفرع'), 'orientation' => __('الاتجاه'), 'lang' => __('اللغة'), 'theme' => __('المظهر'), 'mode' => __('نوع الشاشة')]);

        return ['name' => trim($data['name']), 'branch_id' => (int) $data['branch_id'], 'orientation' => $data['orientation'], 'lang' => $data['lang'], 'theme' => $data['theme'], 'mode' => $data['mode'] ?? 'display',
            'hide_out_of_stock' => (bool) ($data['hide_out_of_stock'] ?? false), 'show_header' => (bool) ($data['show_header'] ?? false),
            'is_active' => $creating ? true : (bool) ($data['is_active'] ?? false)];
    }

    /** @return array{0: int, 1: array, 2: bool} */
    private function slideData(Request $request, DisplayScreen $screen, string $type, ?DisplaySlide $slide, ?UploadedFile $file = null): array
    {
        $est = $request->user()->establishment;
        $rules = [
            'seconds' => ['required', 'integer', 'min:'.DisplaySlide::MIN_SECONDS, 'max:'.DisplaySlide::MAX_SECONDS],
            'is_active' => ['boolean'],
            // الجدولة اختيارية (TAS-3939): الأيام، وساعة البداية والنهاية، وأول يوم وآخر يوم
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:0,6'],
            'from' => ['nullable', 'date_format:H:i'],
            'to' => ['nullable', 'date_format:H:i', 'different:from'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
        $rules += match ($type) {
            'media' => ['fit' => ['required', Rule::in(['cover', 'contain'])]], // الملفات في mediaFiles()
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
            'days' => __('الأيام'), 'from' => __('من الساعة'), 'to' => __('إلى الساعة'), 'start_date' => __('أول يوم'), 'end_date' => __('آخر يوم'),
        ]);
        $config = match ($type) {
            'media' => (function () use ($screen, $slide, $data, $file) {
                [$path, $kind] = $file ? DisplayScreens::storeMedia($screen->establishment, $file) : [$slide?->conf('path'), $slide?->conf('kind')];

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
        $schedule = array_filter(['days' => array_values(array_map('intval', $data['days'] ?? [])), 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null,
            'start' => $data['start_date'] ?? null, 'end' => $data['end_date'] ?? null]);
        if ($schedule) {
            $config['schedule'] = $schedule;
        }

        return [(int) $data['seconds'], $config, (bool) ($data['is_active'] ?? true)];
    }

    /**
     * ملفات البنر: files[] (عدة صور متتابعة عند الإضافة) أو file (ملف واحد). الصورة حتى 6 ميغابايت والفيديو حتى 12.
     *
     * @return list<UploadedFile>
     */
    private function mediaFiles(Request $request, DisplayScreen $screen, bool $editing = false): array
    {
        $files = array_values(array_filter([...(array) $request->file('files', []), $request->file('file')]));
        $room = DisplayScreens::MAX_SLIDES - $screen->slides()->count();
        $request->validate([
            'seconds' => ['required', 'integer', 'min:'.DisplaySlide::MIN_SECONDS, 'max:'.DisplaySlide::MAX_SECONDS],
            'fit' => ['required', Rule::in(['cover', 'contain'])],
            'files' => [$editing ? 'nullable' : 'required_without:file', 'array', 'max:'.($editing ? 1 : max(1, min(20, $room)))],
            'files.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm', 'max:'.MenuDesign::VIDEO_KB],
            'file' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm', 'max:'.MenuDesign::VIDEO_KB],
        ], ['files.max' => __('يمكن إضافة :max ملفات على الأكثر هذه المرة.')], ['seconds' => __('مدة الشريحة'), 'fit' => __('ملاءمة الصورة'), 'files' => __('الصور أو الفيديو'), 'files.*' => __('الصورة أو الفيديو'), 'file' => __('الصورة أو الفيديو')]);
        if (! $files && ! $editing) {
            throw \Illuminate\Validation\ValidationException::withMessages(['files' => __('اختر صورة أو فيديو.')]);
        }
        foreach ($files as $file) {
            if (! str_starts_with((string) $file->getMimeType(), 'video/') && $file->getSize() > MenuDesign::IMAGE_KB * 1024) {
                throw \Illuminate\Validation\ValidationException::withMessages(['files' => __('حجم الصورة أكبر من :n ميغابايت.', ['n' => MenuDesign::IMAGE_KB / 1024])]);
            }
        }

        return $files;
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
