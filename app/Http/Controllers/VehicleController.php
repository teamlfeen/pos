<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\VehicleLead;
use App\Support\ProductImage;
use App\Support\Vehicles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * معرض السيارات (TAS-2931): قائمة السيارات، وصفحة السيارة بتبويبات (المواصفات، والفئات، والصور، والمزايا)،
 * وإعدادات القسم (مجموعات المواصفات وحقولها، والمزايا المخصصة، والتمويل والعربون وتجربة القيادة).
 */
class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $cars = Product::withTemplates()->with(['brand:id,name', 'variants:id,parent_id,price,variant_values'])
            ->where('establishment_id', $est->id)->whereNull('parent_id')->whereNotNull('vehicle')->orderBy('name')->get();
        $cond = $request->query('c');
        $list = $cars->filter(fn ($p) => ! in_array($cond, ['new', 'used'], true) || Vehicles::data($p)['condition'] === $cond)->values();

        return view('vehicles.index', [
            'cars' => $list,
            'counts' => ['all' => $cars->count(), 'new' => $cars->filter(fn ($p) => Vehicles::data($p)['condition'] === 'new')->count(), 'used' => $cars->filter(fn ($p) => Vehicles::data($p)['condition'] === 'used')->count()],
            'cond' => $cond,
            'choices' => Product::withTemplates()->where('establishment_id', $est->id)->whereNull('parent_id')->whereNull('vehicle')->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name', 'sku']),
            'fields' => Vehicles::fields($est),
            'sheetOff' => (bool) Vehicles::settings($est)['sheet']['off'],
        ]);
    }

    /** يجعل صنفًا قائمًا سيارة (جديدة أو مستعملة) ويفتح صفحتها */
    public function store(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('establishment_id', $est->id)->whereNull('parent_id')],
            'condition' => ['required', Rule::in(array_keys(Vehicles::CONDITIONS))],
        ], [], ['product_id' => __('الصنف'), 'condition' => __('الحالة')]);
        $p = Product::withTemplates()->findOrFail($data['product_id']);
        $p->update(['vehicle' => array_merge(Vehicles::data($p), ['condition' => $data['condition']])]);

        return redirect()->route('vehicles.show', $p)->with('status', __('صار «:name» سيارة. أكمل مواصفاتها وصورها ومزاياها.', ['name' => $p->name]));
    }

    public function show(Request $request, Product $product): View
    {
        $est = $request->user()->establishment;
        $this->own($request, $product);
        $product->load(['brand:id,name', 'variants' => fn ($q) => $q->orderBy('id')]);

        return view('vehicles.show', [
            'car' => $product,
            'data' => Vehicles::data($product),
            'settings' => Vehicles::settings($est),
            'library' => Vehicles::featureLibrary($est),
            'trims' => Vehicles::trims($product),
            'photos' => Vehicles::photos($product),
            'inspection' => $ins = Vehicles::inspection($product),
            'score' => Vehicles::inspectionScore($ins),
            'units' => $units = Vehicles::units($product),
            'branches' => Vehicles::branches($est),
            'orders' => \App\Models\OnlineOrder::whereIn('id', array_filter(array_column($units, 'order')))->get(['id', 'public_id', 'number'])->keyBy('id'),
        ]);
    }

    /** يفعّل رقم الهيكل (الرقم التسلسلي) للسيارة وكل متغيراتها: شرط التوفر حسب الفرع والحجز بعربون */
    public function track(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        Product::withTemplates()->where('id', $product->id)->orWhere('parent_id', $product->id)->update(['track_serials' => true]);

        return redirect()->to(route('vehicles.show', $product).'#tab-stock')->with('status', __('فُعّل رقم الهيكل. سجّل أرقام السيارات عند استلامها في فاتورة الشراء.'));
    }

    /** طلبات العملاء من صفحات السيارات: تجربة قيادة، وتمويل، ونقل إلى فرع */
    public function leads(Request $request): View
    {
        $est = $request->user()->establishment;
        $tab = in_array($request->query('tab'), ['open', 'done', 'all'], true) ? $request->query('tab') : 'open';
        $kind = array_key_exists((string) $request->query('kind'), VehicleLead::KINDS) ? $request->query('kind') : null;
        $branches = $request->user()->branchIds()->all();
        $base = VehicleLead::where('establishment_id', $est->id)->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $branches));
        $q = (clone $base)->with(['product:id,public_id,name,name_en', 'variant:id,public_id,variant_values', 'branch:id,name', 'handler:id,name'])
            ->when($kind, fn ($w) => $w->where('kind', $kind))
            ->when($tab === 'open', fn ($w) => $w->whereIn('status', VehicleLead::OPEN))
            ->when($tab === 'done', fn ($w) => $w->whereNotIn('status', VehicleLead::OPEN));

        return view('vehicles.leads', [
            'leads' => $q->latest('id')->paginate(30)->withQueryString(),
            'tab' => $tab, 'kind' => $kind,
            'counts' => (clone $base)->whereIn('status', VehicleLead::OPEN)->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
        ]);
    }

    public function leadUpdate(Request $request, VehicleLead $lead): RedirectResponse
    {
        abort_unless($lead->establishment_id === $request->user()->establishment_id, 404);
        abort_if($lead->branch_id && ! $request->user()->branchIds()->contains($lead->branch_id), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(VehicleLead::STATUSES))],
            'preferred_on' => ['nullable', 'date'],
            'staff_note' => ['nullable', 'string', 'max:500'],
        ], [], ['status' => __('الحالة'), 'staff_note' => __('ملاحظة الموظف')]);
        $lead->update(['status' => $data['status'], 'staff_note' => filled($data['staff_note'] ?? null) ? trim($data['staff_note']) : null, 'handled_by' => $request->user()->id]
            + (in_array($lead->kind, ['test_drive', 'service'], true) && filled($data['preferred_on'] ?? null) ? ['preferred_on' => $data['preferred_on']] : []));

        return back()->with('status', __('حُدّث الطلب.'));
    }

    /** الحالة والمواصفات العامة والمزايا المشتركة */
    public function update(Request $request, Product $product): RedirectResponse
    {
        $est = $request->user()->establishment;
        $this->own($request, $product);
        $data = $request->validate([
            'condition' => ['required', Rule::in(array_keys(Vehicles::CONDITIONS))],
            'values' => ['nullable', 'array'],
            'features' => ['nullable', 'array', 'max:'.Vehicles::LIMITS['features']],
            'features.*' => ['string', 'max:40'],
            'section' => ['nullable', Rule::in(['specs', 'features'])],
        ]);
        $cur = Vehicles::data($product);
        $section = $data['section'] ?? 'specs';
        $lib = collect(Vehicles::featureLibrary($est))->flatMap(fn ($g) => array_keys($g['items']))->all();
        $product->update(['vehicle' => array_merge($product->vehicle ?? [], [
            'condition' => $data['condition'],
            'values' => $section === 'specs' ? Vehicles::cleanValues($est, (array) ($data['values'] ?? [])) : $cur['values'],
            'features' => $section === 'features' ? array_values(array_intersect($lib, (array) ($data['features'] ?? []))) : $cur['features'],
        ])]);

        return redirect()->to(route('vehicles.show', $product).'#tab-'.$section)->with('status', __('حُفظت بيانات السيارة.'));
    }

    /** قيم الفئة (الحقول «حسب الفئة») ومزاياها: تُحفظ على كل متغيرات الفئة بكل ألوانها */
    public function trim(Request $request, Product $product): RedirectResponse
    {
        $est = $request->user()->establishment;
        $this->own($request, $product);
        $trims = Vehicles::trims($product);
        $data = $request->validate([
            'trim' => ['required', Rule::in($trims->keys()->all())],
            'values' => ['nullable', 'array'],
            'own_features' => ['nullable', 'boolean'],
            'features' => ['nullable', 'array', 'max:'.Vehicles::LIMITS['features']],
            'features.*' => ['string', 'max:40'],
        ]);
        $lib = collect(Vehicles::featureLibrary($est))->flatMap(fn ($g) => array_keys($g['items']))->all();
        $values = Vehicles::cleanValues($est, (array) ($data['values'] ?? []), true);
        $features = array_values(array_intersect($lib, (array) ($data['features'] ?? [])));
        foreach ($product->variants()->whereIn('id', $trims[$data['trim']]['ids'])->get() as $v) {
            $vehicle = ['values' => $values];
            if ($request->boolean('own_features')) {
                $vehicle['features'] = $features;
            }
            $v->update(['vehicle' => $vehicle]);
        }

        return redirect()->to(route('vehicles.show', $product).'#tab-trims')->with('status', __('حُفظت مواصفات الفئة «:name».', ['name' => $trims[$data['trim']]['label']]));
    }

    /** تصنيف الصور: خارجية وداخلية ومحرك وعجلات وعيوب و360° */
    public function photos(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $files = collect(Vehicles::photos($product))->pluck('file')->all();
        $data = $request->validate(['photos' => ['nullable', 'array'], 'photos.*' => [Rule::in(array_keys(Vehicles::PHOTO_CATS))]]);
        $map = array_filter((array) ($data['photos'] ?? []), fn ($c, $f) => in_array($f, $files, true) && $c !== 'ext', ARRAY_FILTER_USE_BOTH);
        $product->update(['vehicle' => array_merge($product->vehicle ?? [], ['photos' => $map ?: (object) []])]);

        return redirect()->to(route('vehicles.show', $product).'#tab-photos')->with('status', __('حُفظ تصنيف الصور.'));
    }

    /**
     * معاينة 360° (TAS-3021 المرحلة 2): صورة واحدة في كل طلب (اللقطات تُرفع بالترتيب من المتصفح، فلا يقيدها حد ملفات الطلب).
     * kind=spin تضيف لقطة إلى نهاية الدوران، وkind=pano تستبدل البانوراما. colour فارغ = لكل الألوان.
     */
    public function view360Add(Request $request, Product $product): JsonResponse
    {
        $this->own($request, $product);
        $L = Vehicles::VIEW360;
        $data = $request->validate([
            'kind' => ['required', Rule::in(['spin', 'pano'])],
            'colour' => ['nullable', 'string', Rule::in(Vehicles::colours($product))],
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.($request->input('kind') === 'pano' ? $L['pano_kb'] : $L['frame_kb'])],
        ], [], ['image' => __('الصورة'), 'colour' => __('اللون')]);
        $colour = (string) ($data['colour'] ?? '');
        $view = Vehicles::view360($product);
        if ($data['kind'] === 'spin' && count($view['spin'][$colour] ?? []) >= $L['frames_max']) {
            throw ValidationException::withMessages(['image' => __('الحد :n لقطة للدوران.', ['n' => $L['frames_max']])]);
        }
        if ($data['kind'] === 'pano') {
            [$w, $h] = @getimagesize($request->file('image')->getRealPath()) ?: [0, 0];
            if (! $h || $w / $h < $L['ratio'][0] || $w / $h > $L['ratio'][1]) {
                throw ValidationException::withMessages(['image' => __('صورة البانوراما يجب أن يكون عرضها ضعف ارتفاعها (2:1)، كما تصدّرها كاميرات 360°.')]);
            }
            // صورة 8K تحتاج ذاكرة أكبر من الافتراضي لفك ضغطها (نرفع الحد ولا نخفّضه إن كان أعلى)
            $limit = ini_get('memory_limit');
            if ($limit !== '-1' && ini_parse_quantity($limit) < 768 * 1024 * 1024) {
                ini_set('memory_limit', '768M');
            }
        }
        $path = 'product-images/'.$product->establishment_id.'/'.$product->id.'-'.Str::lower(Str::random(10)).'.webp';
        Storage::disk('local')->put($path, ProductImage::encode($request->file('image'), $data['kind'] === 'pano' ? $L['pano_px'] : $L['frame_px']));
        if ($data['kind'] === 'spin') {
            $view['spin'][$colour] = [...($view['spin'][$colour] ?? []), $path];
        } else {
            Storage::disk('local')->delete(array_filter([$view['pano'][$colour] ?? null]));
            $view['pano'][$colour] = $path;
        }
        $this->saveView360($product, $view);

        return response()->json($this->view360State($product));
    }

    /** عكس اتجاه الدوران (لقطات صُوّرت عكس عقارب الساعة)، أو حذف مجموعة لون */
    public function view360Update(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $this->own($request, $product);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['spin', 'pano'])],
            'colour' => ['nullable', 'string'],
            'action' => ['required', Rule::in(['reverse', 'clear'])],
        ]);
        $colour = (string) ($data['colour'] ?? '');
        $view = Vehicles::view360($product);
        if ($data['action'] === 'reverse' && $data['kind'] === 'spin') {
            $view['spin'][$colour] = array_reverse($view['spin'][$colour] ?? []);
        }
        if ($data['action'] === 'clear') {
            Storage::disk('local')->delete((array) ($view[$data['kind']][$colour] ?? []));
            unset($view[$data['kind']][$colour]);
        }
        $this->saveView360($product, $view);

        return $request->expectsJson() ? response()->json($this->view360State($product))
            : redirect()->to(route('vehicles.show', $product).'#tab-view360')->with('status', $data['action'] === 'clear' ? __('حُذفت المعاينة.') : __('عُكس اتجاه الدوران.'));
    }

    private function saveView360(Product $product, array $view): void
    {
        $view = ['spin' => array_filter($view['spin']) ?: (object) [], 'pano' => array_filter($view['pano']) ?: (object) []];
        $product->update(['vehicle' => array_merge($product->vehicle ?? [], ['view360' => $view])]);
    }

    /** حالة المعاينة للوحة: لكل لون عدد اللقطات وأولها، والبانوراما */
    private function view360State(Product $product): array
    {
        $v = Vehicles::view360($product->refresh());
        $url = fn ($p) => route('products.image', basename($p));

        return [
            'spin' => collect($v['spin'])->map(fn ($l) => ['count' => count($l), 'first' => $url($l[0]), 'frames' => array_map($url, $l)])->all(),
            'pano' => collect($v['pano'])->map($url)->all(),
        ];
    }

    /** صفحة العرض (TAS-3021): الواجهة الرئيسية والأقسام من صور السيارة نفسها، والكتيّب PDF */
    public function showcase(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $files = collect(Vehicles::photos($product))->pluck('file')->all();
        $L = Vehicles::SHOWCASE;
        $data = $request->validate([
            'on' => ['nullable', 'boolean'],
            'tagline' => ['nullable', 'string', 'max:'.$L['tagline']],
            'intro' => ['nullable', 'string', 'max:'.$L['intro']],
            'hero' => ['nullable', Rule::in($files)],
            'sections' => ['nullable', 'array', 'max:'.$L['sections']],
            'sections.*.photo' => ['nullable', Rule::in($files)],
            'sections.*.title' => ['nullable', 'string', 'max:'.$L['title']],
            'sections.*.text' => ['nullable', 'string', 'max:'.$L['text']],
            'brochure' => ['nullable', 'file', 'mimes:pdf', 'max:'.$L['brochure_kb']],
            'remove_brochure' => ['nullable', 'boolean'],
        ], [], ['hero' => __('صورة الواجهة'), 'brochure' => __('الكتيّب'), 'sections.*.title' => __('عنوان القسم'), 'sections.*.text' => __('نص القسم')]);
        $cur = Vehicles::showcase($product);
        $brochure = $cur['brochure'];
        $name = $cur['brochure_name'];
        if (($request->hasFile('brochure') || $request->boolean('remove_brochure')) && $brochure) {
            Storage::disk('local')->delete($brochure);
            $brochure = $name = null;
        }
        if ($request->hasFile('brochure')) {
            $brochure = $request->file('brochure')->store('vehicle-brochures/'.$product->establishment_id, 'local');
            $name = mb_substr($request->file('brochure')->getClientOriginalName(), 0, 120);
        }
        $sections = collect($data['sections'] ?? [])->map(fn ($x) => ['photo' => $x['photo'] ?? null, 'title' => trim((string) ($x['title'] ?? '')), 'text' => trim((string) ($x['text'] ?? ''))])
            ->filter(fn ($x) => $x['title'] !== '' || $x['photo'])->values()->all();
        $product->update(['vehicle' => array_merge($product->vehicle ?? [], ['showcase' => [
            'on' => $request->boolean('on'), 'tagline' => trim((string) ($data['tagline'] ?? '')), 'intro' => trim((string) ($data['intro'] ?? '')),
            'hero' => $data['hero'] ?? null, 'sections' => $sections, 'brochure' => $brochure, 'brochure_name' => $name,
        ]])]);

        return redirect()->to(route('vehicles.show', $product).'#tab-showcase')->with('status', __('حُفظت صفحة العرض.'));
    }

    /** تقرير الفحص للمستعملة: البنود وأجزاء الهيكل وصور العيوب */
    public function inspection(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $request->validate([
            'ins' => ['required', 'array'],
            'ins.date' => ['nullable', 'date_format:Y-m-d'],
            'ins.by' => ['nullable', 'string', 'max:80'],
            'ins.note' => ['nullable', 'string', 'max:500'],
            'ins.items' => ['nullable', 'array'],
            'ins.items.*.s' => ['nullable', Rule::in(array_keys(Vehicles::ITEM_STATES))],
            'ins.items.*.n' => ['nullable', 'string', 'max:120'],
            'ins.body' => ['nullable', 'array'],
            'ins.body.*.s' => ['nullable', Rule::in(array_keys(Vehicles::PANEL_STATES))],
            'ins.body.*.n' => ['nullable', 'string', 'max:120'],
            'ins.body.*.p' => ['nullable', 'string', 'max:80'],
        ], [], ['ins.date' => __('تاريخ الفحص'), 'ins.by' => __('جهة الفحص'), 'ins.note' => __('ملخص الفحص')]);
        $ins = Vehicles::cleanInspection((array) $request->input('ins'), collect(Vehicles::photos($product))->pluck('file')->all());
        $product->update(['vehicle' => array_merge($product->vehicle ?? [], ['inspection' => $ins])]);
        $score = Vehicles::inspectionScore($ins);

        return redirect()->to(route('vehicles.show', $product).'#tab-inspection')
            ->with('status', $score === null ? __('حُفظ الفحص.') : __('حُفظ الفحص: :s% (:l).', ['s' => $score, 'l' => Vehicles::scoreLabel($score)]));
    }

    /** تقرير الفحص للطباعة أو الحفظ PDF (يُطبع حتى لو كان مخفيًا عن المتجر) */
    public function inspectionPrint(Request $request, Product $product): View
    {
        $this->own($request, $product);

        return view('vehicles.inspection-print', ['car' => $product, 'est' => $request->user()->establishment, 'report' => Vehicles::inspectionReport($product, false) ?? abort(404)]);
    }

    /**
     * ورقة السعر للمعرض (TAS-2942): A4 لكل سيارة، بلغة مختارة، ولمتغير واحد (v = اللون والفئة) أو لعدة سيارات (ids).
     * off=0|1 يفرض إخفاء المزايا غير المتاحة أو إظهارها، وإلا فإعداد التاجر.
     */
    public function priceSheet(Request $request, ?Product $product = null): View
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'v' => ['nullable', 'string', 'max:40'],
            'ids' => ['nullable', 'string', 'max:2000'],
            'lang' => ['nullable', Rule::in(['ar', 'en'])],
            'off' => ['nullable', 'boolean'],
        ]);
        if ($product) {
            $this->own($request, $product);
            $cars = collect([$product]);
        } else {
            $ids = array_slice(array_filter(explode(',', (string) ($data['ids'] ?? ''))), 0, 50);
            $cars = Product::withTemplates()->where('establishment_id', $est->id)->whereNull('parent_id')->whereNotNull('vehicle')
                ->whereIn('public_id', $ids)->get()->sortBy(fn ($p) => array_search($p->public_id, $ids))->values();
            abort_if($cars->isEmpty(), 404);
        }
        if (! empty($data['lang'])) {
            app()->setLocale($data['lang']);
        }
        $off = isset($data['off']) ? (bool) $data['off'] : null;
        $sheets = $cars->map(function (Product $car) use ($est, $data, $product, $off) {
            $car->load(['brand:id,name', 'variants' => fn ($q) => $q->orderBy('id')]);
            $variant = $product && ! empty($data['v']) ? ($car->variants->firstWhere('public_id', $data['v']) ?? abort(404)) : null;

            return Vehicles::priceSheet($est, $car, $variant, $off);
        });

        return view('vehicles.price-sheet', ['est' => $est, 'sheets' => $sheets]);
    }

    /** خيارات ورقة السعر من نافذتها: تحفظ حالة السيارة على الورقة (تلقائي أو مفروضة) ثم تفتح الورقة */
    public function priceSheetOpen(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $data = $request->validate([
            'v' => ['nullable', 'string', 'max:40'],
            'lang' => ['required', Rule::in(['ar', 'en'])],
            'off' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(array_keys(Vehicles::SHEET_STATUSES))],
        ]);
        $product->update(['vehicle' => array_merge((array) $product->vehicle, ['sheet_status' => $data['status']])]);

        return redirect()->route('vehicles.price-sheet', array_filter(['product' => $product, 'v' => $data['v'] ?? null, 'lang' => $data['lang'], 'off' => $request->boolean('off') ? 1 : 0], fn ($x) => $x !== null));
    }

    /** طباعة أوراق عدة سيارات من القائمة */
    public function priceSheetsOpen(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cars' => ['required', 'array', 'min:1', 'max:50'],
            'cars.*' => ['string', 'max:40'],
            'lang' => ['required', Rule::in(['ar', 'en'])],
            'off' => ['nullable', 'boolean'],
        ], [], ['cars' => __('اختر السيارات')]);

        return redirect()->route('vehicles.price-sheets', ['ids' => implode(',', $data['cars']), 'lang' => $data['lang'], 'off' => $request->boolean('off') ? 1 : 0]);
    }

    /** إعدادات ورقة السعر وشريط «مباعة/محجوزة» */
    public function saveSheet(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'sold' => ['nullable', 'string', 'max:20'],
            'sold_en' => ['nullable', 'string', 'max:20'],
            'reserved' => ['nullable', 'string', 'max:20'],
            'reserved_en' => ['nullable', 'string', 'max:20'],
            'place' => ['required', Rule::in(array_keys(Vehicles::SHEET_PLACES))],
            'size' => ['required', Rule::in(array_keys(Vehicles::SHEET_SIZES))],
            'price' => ['nullable', 'boolean'],
            'off' => ['nullable', 'boolean'],
        ]);
        $text = fn ($k) => trim((string) ($data[$k] ?? '')) ?: Vehicles::SHEET[$k];
        $est->update(['settings' => array_merge($est->settings ?? [], ['vehicles' => array_merge((array) ($est->settings['vehicles'] ?? []), [
            'sheet' => ['sold' => $text('sold'), 'sold_en' => $text('sold_en'), 'reserved' => $text('reserved'), 'reserved_en' => $text('reserved_en'),
                'place' => $data['place'], 'size' => $data['size'], 'price' => $request->boolean('price'), 'off' => $request->boolean('off')],
        ])])]);

        return redirect()->to(route('vehicles.settings').'#tab-sheet')->with('status', __('حُفظت إعدادات ورقة السعر.'));
    }

    /** إلغاء كونه سيارة (تبقى بيانات الصنف ومخزونه كما هي) */
    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $product->update(['vehicle' => null]);
        $product->variants()->update(['vehicle' => null]);

        return redirect()->route('vehicles.index')->with('status', __('لم يعد «:name» في قسم السيارات، وبقي صنفًا عاديًا.', ['name' => $product->name]));
    }

    public function settings(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('vehicles.settings', [
            'settings' => Vehicles::settings($est),
            'library' => Vehicles::featureLibrary($est),
        ]);
    }

    /** مجموعات المواصفات وحقولها (والزر «استعادة الافتراضي» يحذف ما عدّله التاجر) */
    public function saveGroups(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $s = (array) ($est->settings['vehicles'] ?? []);
        if ($request->boolean('reset')) {
            unset($s['groups']);
        } else {
            $request->validate(['groups' => ['required', 'array', 'max:'.Vehicles::LIMITS['groups']]], [], ['groups' => __('المجموعات')]);
            $groups = Vehicles::cleanGroups((array) $request->input('groups'));
            if (! $groups) {
                return back()->with('error', __('أضف مجموعة واحدة على الأقل فيها حقل.'));
            }
            $s['groups'] = $groups;
        }
        $est->update(['settings' => array_merge($est->settings ?? [], ['vehicles' => $s])]);

        return redirect()->to(route('vehicles.settings').'#tab-specs')->with('status', $request->boolean('reset') ? __('عادت المواصفات إلى القالب الافتراضي.') : __('حُفظت مجموعات المواصفات.'));
    }

    /** المزايا المخصصة التي يضيفها التاجر إلى المكتبة */
    public function saveFeatures(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'features' => ['nullable', 'array', 'max:'.Vehicles::LIMITS['features']],
            'features.*.group' => ['required', Rule::in(array_keys(Vehicles::FEATURES))],
            'features.*.label' => ['nullable', 'string', 'max:60'],
            'features.*.label_en' => ['nullable', 'string', 'max:60'],
            'features.*.key' => ['nullable', 'string', 'max:30'],
        ]);
        $keys = collect(Vehicles::FEATURES)->flatMap(fn ($g) => array_keys($g[3]))->all();
        $out = [];
        foreach ((array) ($data['features'] ?? []) as $f) {
            $label = trim((string) ($f['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = preg_match('/^x[a-z0-9]{2,29}$/', (string) ($f['key'] ?? '')) && ! in_array($f['key'], $keys, true) ? $f['key'] : Vehicles::slug($label, 'x', $keys);
            $keys[] = $key;
            $out[] = ['key' => $key, 'group' => $f['group'], 'label' => $label, 'label_en' => trim((string) ($f['label_en'] ?? ''))];
        }
        $est->update(['settings' => array_merge($est->settings ?? [], ['vehicles' => array_merge((array) ($est->settings['vehicles'] ?? []), ['features' => $out])])]);

        return redirect()->to(route('vehicles.settings').'#tab-features')->with('status', __('حُفظت المزايا المخصصة.'));
    }

    /** التمويل والعربون وتجربة القيادة */
    public function saveSales(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'finance_on' => ['nullable', 'boolean'],
            'terms' => ['nullable', 'array', 'max:10'],
            'terms.*' => ['integer', Rule::in([6, 12, 18, 24, 36, 48, 60, 72, 84])],
            'down' => ['required', 'numeric', 'min:0', 'max:90'],
            'providers' => ['nullable', 'array', 'max:10'],
            'providers.*.name' => ['nullable', 'string', 'max:60'],
            'providers.*.rate' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'providers.*.min_down' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'providers.*.max_term' => ['nullable', 'integer', 'min:6', 'max:120'],
            'providers.*.name_en' => ['nullable', 'string', 'max:60'],
            'providers.*.perks' => ['nullable', 'string', 'max:500'],
            'providers.*.perks_en' => ['nullable', 'string', 'max:500'],
            'deposit_on' => ['nullable', 'boolean'],
            'deposit_type' => ['required', Rule::in(['amount', 'percent'])],
            'deposit_value' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'hold_days' => ['required', 'integer', 'min:1', 'max:60'],
            'refund' => ['required', Rule::in(array_keys(Vehicles::REFUND))],
            'policy' => ['nullable', 'string', 'max:500'],
            'test_drive' => ['nullable', 'boolean'],
            'stock_transfer' => ['nullable', 'string', 'max:30'],
            'stock_order' => ['nullable', 'string', 'max:30'],
            'stock_counts' => ['nullable', 'boolean'],
            'stock_transfer_on' => ['nullable', 'boolean'],
            'sale_mode' => ['nullable', Rule::in(array_keys(Vehicles::SALE_MODES))],
            'price_note' => ['nullable', 'string', 'max:300'],
            'price_note_en' => ['nullable', 'string', 'max:300'],
            'service_on' => ['nullable', 'boolean'],
            'dbr' => ['nullable', 'numeric', 'min:10', 'max:70'],
            'balloon' => ['nullable', 'numeric', 'min:0', 'max:50'],
        ], [], ['down' => __('الدفعة الأولى'), 'deposit_value' => __('العربون'), 'hold_days' => __('مدة الحجز')]);
        if ($data['deposit_type'] === 'percent' && $data['deposit_value'] > 100) {
            return back()->withErrors(['deposit_value' => __('نسبة العربون لا تزيد على 100%.')])->withInput();
        }
        $providers = collect($data['providers'] ?? [])->filter(fn ($p) => trim((string) ($p['name'] ?? '')) !== '')->map(fn ($p) => Vehicles::provider($p))->values()->all();
        $terms = array_values(array_unique(array_map('intval', $data['terms'] ?? [])));
        sort($terms);
        $est->update(['settings' => array_merge($est->settings ?? [], ['vehicles' => array_merge((array) ($est->settings['vehicles'] ?? []), [
            'finance' => ['on' => $request->boolean('finance_on'), 'terms' => $terms ?: Vehicles::FINANCE['terms'], 'down' => (float) $data['down'], 'providers' => $providers,
                'dbr' => (float) ($data['dbr'] ?? Vehicles::FINANCE['dbr']), 'balloon' => (float) ($data['balloon'] ?? 0)],
            'sale' => ['mode' => $data['sale_mode'] ?? Vehicles::SALE['mode'], 'note' => trim((string) ($data['price_note'] ?? '')), 'note_en' => trim((string) ($data['price_note_en'] ?? '')),
                'service' => $request->boolean('service_on')],
            'deposit' => ['on' => $request->boolean('deposit_on'), 'type' => $data['deposit_type'], 'value' => (float) $data['deposit_value'], 'hold_days' => (int) $data['hold_days'],
                'refund' => $data['refund'], 'policy' => trim((string) ($data['policy'] ?? ''))],
            'test_drive' => $request->boolean('test_drive'),
            'stock' => ['transfer' => trim((string) ($data['stock_transfer'] ?? '')) ?: Vehicles::STOCK['transfer'], 'order' => trim((string) ($data['stock_order'] ?? '')) ?: Vehicles::STOCK['order'],
                'counts' => $request->boolean('stock_counts'), 'transfer_on' => $request->boolean('stock_transfer_on')],
        ])])]);

        return redirect()->to(route('vehicles.settings').'#tab-sales')->with('status', __('حُفظت إعدادات التمويل والعربون.'));
    }

    private function own(Request $request, Product $product): void
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id && $product->parent_id === null, 404);
    }
}
