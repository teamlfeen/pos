<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Vehicles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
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
            'trims' => $this->trims($product),
            'photos' => $this->photoList($product),
        ]);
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
        $trims = $this->trims($product);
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
        $files = collect($this->photoList($product))->pluck('file')->all();
        $data = $request->validate(['photos' => ['nullable', 'array'], 'photos.*' => [Rule::in(array_keys(Vehicles::PHOTO_CATS))]]);
        $map = array_filter((array) ($data['photos'] ?? []), fn ($c, $f) => in_array($f, $files, true) && $c !== 'ext', ARRAY_FILTER_USE_BOTH);
        $product->update(['vehicle' => array_merge($product->vehicle ?? [], ['photos' => $map ?: (object) []])]);

        return redirect()->to(route('vehicles.show', $product).'#tab-photos')->with('status', __('حُفظ تصنيف الصور.'));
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
            'deposit_on' => ['nullable', 'boolean'],
            'deposit_type' => ['required', Rule::in(['amount', 'percent'])],
            'deposit_value' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'hold_days' => ['required', 'integer', 'min:1', 'max:60'],
            'refund' => ['required', Rule::in(array_keys(Vehicles::REFUND))],
            'policy' => ['nullable', 'string', 'max:500'],
            'test_drive' => ['nullable', 'boolean'],
        ], [], ['down' => __('الدفعة الأولى'), 'deposit_value' => __('العربون'), 'hold_days' => __('مدة الحجز')]);
        if ($data['deposit_type'] === 'percent' && $data['deposit_value'] > 100) {
            return back()->withErrors(['deposit_value' => __('نسبة العربون لا تزيد على 100%.')])->withInput();
        }
        $providers = collect($data['providers'] ?? [])->filter(fn ($p) => trim((string) ($p['name'] ?? '')) !== '')->map(fn ($p) => [
            'name' => trim($p['name']), 'rate' => round((float) ($p['rate'] ?? 0), 2), 'min_down' => round((float) ($p['min_down'] ?? 0), 2), 'max_term' => (int) ($p['max_term'] ?? 60) ?: 60,
        ])->values()->all();
        $terms = array_values(array_unique(array_map('intval', $data['terms'] ?? [])));
        sort($terms);
        $est->update(['settings' => array_merge($est->settings ?? [], ['vehicles' => array_merge((array) ($est->settings['vehicles'] ?? []), [
            'finance' => ['on' => $request->boolean('finance_on'), 'terms' => $terms ?: Vehicles::FINANCE['terms'], 'down' => (float) $data['down'], 'providers' => $providers],
            'deposit' => ['on' => $request->boolean('deposit_on'), 'type' => $data['deposit_type'], 'value' => (float) $data['deposit_value'], 'hold_days' => (int) $data['hold_days'],
                'refund' => $data['refund'], 'policy' => trim((string) ($data['policy'] ?? ''))],
            'test_drive' => $request->boolean('test_drive'),
        ])])]);

        return redirect()->to(route('vehicles.settings').'#tab-sales')->with('status', __('حُفظت إعدادات التمويل والعربون.'));
    }

    private function own(Request $request, Product $product): void
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id && $product->parent_id === null, 404);
    }

    /**
     * الفئات: المتغيرات مجمّعة بقيم خياراتها غير اللون (خيار صور الألوان، أو الخيار الذي اسمه «اللون»).
     * @return Collection<string, array{label:string, ids:list<int>, colors:list<string>, values:array, features:?array, price:float}>
     */
    private function trims(Product $car): Collection
    {
        $colour = $car->option_images['option'] ?? collect((array) $car->variant_options)->pluck('name')->first(fn ($n) => preg_match('/لون|colou?r/iu', (string) $n));

        // بترتيب خيارات القالب (MySQL يعيد ترتيب مفاتيح JSON)
        $names = array_values(array_filter(collect((array) $car->variant_options)->pluck('name')->all(), fn ($n) => $n !== $colour));

        return $car->variants->groupBy(function ($v) use ($names) {
            $vals = array_values(array_filter(array_map(fn ($n) => ((array) $v->variant_values)[$n] ?? null, $names), fn ($x) => $x !== null && $x !== ''));

            return $vals ? implode(' · ', $vals) : __('الفئة الأساسية');
        })->map(fn ($g, $label) => [
            'label' => (string) $label,
            'ids' => $g->pluck('id')->all(),
            'colors' => $colour ? $g->map(fn ($v) => ((array) $v->variant_values)[$colour] ?? null)->filter()->unique()->values()->all() : [],
            'values' => Vehicles::data($g->first())['values'],
            'features' => Vehicles::data($g->first())['features_set'] ? Vehicles::data($g->first())['features'] : null,
            'price' => (float) $g->min('price'),
        ])->mapWithKeys(fn ($t) => [md5($t['label']) => $t]);
    }

    /** كل صور السيارة: الرئيسية والمعرض وصور كل لون، ولكل صورة تصنيفها ولونها */
    private function photoList(Product $car): array
    {
        $cats = Vehicles::data($car)['photos'];
        $out = [];
        $add = function ($path, $colour) use (&$out, $cats) {
            $file = basename((string) $path);
            if ($path && ! isset($out[$file])) {
                $out[$file] = ['file' => $file, 'url' => route('products.thumb', $file), 'colour' => $colour, 'cat' => $cats[$file] ?? 'ext'];
            }
        };
        $add($car->image_path, null);
        foreach ((array) ($car->gallery ?? []) as $p) {
            $add($p, null);
        }
        foreach ((array) ($car->option_images['values'] ?? []) as $colour => $paths) {
            foreach ((array) $paths as $p) {
                $add($p, (string) $colour);
            }
        }

        return array_values($out);
    }
}
