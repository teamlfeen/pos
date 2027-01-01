<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductLog;
use App\Services\VariantService;
use App\Shipping\HsCodes;
use App\Shipping\IntlReadiness;
use App\Support\HelpCenter;
use App\Support\HelpCenterSeed;
use App\Support\Spreadsheet;
use App\Support\WorldCountries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * «الشحن والتوصيل ← جاهزية الشحن الدولي» (TAS-3759): لكل صنف يُشحن رمز التنسيق الجمركي والوزن وبلد المنشأ والوصف بالعربية والإنجليزية،
 * ونسبة الجاهزية، والحفظ لكل سطر، والتعبئة الجماعية، والتصدير والاستيراد برمز الصنف، وسجل العمليات من سجل الصنف (product_logs).
 */
class IntlShippingController extends Controller
{
    public const PER_PAGE = 25;

    /** أعمدة ملف التصدير والاستيراد: الحقل => [العنوان، أسماء بديلة] */
    public const COLUMNS = [
        'sku' => ['رمز الصنف', ['sku', 'الرمز', 'رقم الصنف', 'code', 'item code']],
        'name' => ['اسم الصنف', ['name', 'الاسم', 'product', 'product name']],
        'hs_code' => ['رمز التنسيق الجمركي', ['hs code', 'hs_code', 'hscode', 'customs code', 'tariff code', 'رمز جمركي', 'الرمز الجمركي', 'البند الجمركي']],
        'weight' => ['الوزن (كجم)', ['weight', 'weight (kg)', 'الوزن', 'الوزن بالكيلو']],
        'origin_country' => ['بلد المنشأ', ['origin', 'country of origin', 'origin country', 'origin_country', 'بلد الصنع', 'المنشأ']],
        'description' => ['الوصف', ['description', 'الوصف بالعربية', 'وصف']],
        'description_en' => ['الوصف بالإنجليزي', ['description en', 'english description', 'description_en', 'الوصف بالإنجليزية']],
    ];

    public function index(Request $request): View|Response
    {
        $u = $request->user();
        $filter = IntlReadiness::validFilter($f = (string) $request->query('filter')) ? $f : null;
        $search = trim((string) $request->query('q'));
        $query = $this->query($u->establishment_id, $search, $filter);
        if ($format = Spreadsheet::format($request->query('export'))) {
            return $this->export($query, $format);
        }
        $products = $query->orderBy('products.name')->orderBy('products.id')->paginate(self::PER_PAGE)->withQueryString();

        return view('shipping.international', [
            'tab' => 'international',
            'store' => null,
            'products' => $products,
            'filter' => $filter,
            'search' => $search,
            'summary' => IntlReadiness::summary($u->establishment_id),
            'countries' => WorldCountries::options(),
            'logs' => $this->logs($u->establishment_id),
            'learnMore' => HelpCenter::url('article', ['shipping', HelpCenterSeed::INTL_SLUG]),
        ]);
    }

    /** حفظ سطر: الحقول المرسلة فقط، والوزن بوحدته (جرام أو كيلوجرام) يُحفظ بالكيلوجرام */
    public function update(Request $request, Product $product): JsonResponse|RedirectResponse
    {
        $product = $this->own($request, $product);
        $data = $this->validateFields($request->all(), true);
        $this->save($product, $data, 'intl_row');
        $product->refresh();

        if (! $request->expectsJson()) {
            return back()->with('status', __('حُفظت بيانات الشحن الدولي للصنف «:name».', ['name' => $product->name]));
        }

        return response()->json([
            'message' => __('حُفظت بيانات الشحن الدولي للصنف «:name».', ['name' => $product->name]),
            'percent' => IntlReadiness::percent($product),
            'missing' => IntlReadiness::missing($product),
            'product' => ['hs_code' => $product->hs_code, 'hs_label' => HsCodes::label($product->hs_code), 'weight' => $product->weight, 'origin_country' => $product->origin_country,
                'description' => $product->description, 'description_en' => $product->description_en],
        ]);
    }

    /** تعبئة جماعية: رمز التنسيق أو بلد المنشأ أو الوزن للأصناف المحددة */
    public function bulk(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'],
            'field' => ['required', Rule::in(['hs_code', 'origin_country', 'weight'])],
        ], ['ids.required' => __('حدد صنفًا واحدًا على الأقل.')]);
        $field = $request->input('field');
        $data = $this->validateFields([$field => $request->input('value'), 'weight_unit' => $request->input('weight_unit', 'kg')], false);
        if (($data[$field] ?? null) === null) {
            throw ValidationException::withMessages(['value' => __('اكتب القيمة التي تريد تعبئتها.')]);
        }
        $products = IntlReadiness::eligible($request->user()->establishment_id)->whereIn('products.id', $request->input('ids'))->get();
        DB::transaction(fn () => $products->each(fn (Product $p) => $this->save($p, [$field => $data[$field]], 'intl_bulk')));
        $msg = __('عُبّئت :field للأصناف: :count', ['field' => __(IntlReadiness::FIELDS[$field]), 'count' => $products->count()]);

        return $request->expectsJson() ? response()->json(['message' => $msg, 'count' => $products->count()]) : back()->with('status', $msg);
    }

    /** استيراد CSV أو Excel: يُطابق الصنف برمزه، والخلية الفارغة لا تغيّر شيئًا */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx']]);
        $file = $request->file('file');
        try {
            $sheet = Spreadsheet::read($file->getRealPath(), $file->getClientOriginalName());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $map = $this->mapHeaders($sheet['headers']);
        if (! isset($map['sku'])) {
            return back()->with('error', __('لا يوجد في الملف عمود «رمز الصنف»، وبه تُطابق الأصناف.'));
        }
        $estId = $request->user()->establishment_id;
        $skus = array_values(array_unique(array_filter(array_map(fn ($r) => (string) trim($r[$map['sku']] ?? ''), $sheet['rows']), 'strlen')));
        $products = IntlReadiness::eligible($estId)->whereIn('products.sku', $skus)->get()->keyBy(fn ($p) => mb_strtolower((string) $p->sku));
        $updated = $skipped = 0;
        $notes = [];
        DB::transaction(function () use ($sheet, $map, $products, &$updated, &$skipped, &$notes) {
            foreach ($sheet['rows'] as $i => $row) {
                $line = $i + 2;
                $sku = trim((string) ($row[$map['sku']] ?? ''));
                $p = $sku !== '' ? $products->get(mb_strtolower($sku)) : null;
                if (! $p) {
                    $skipped++;
                    $notes[] = __('السطر :line: لا يوجد صنف يُشحن بالرمز «:sku».', ['line' => $line, 'sku' => $sku]);

                    continue;
                }
                $in = [];
                foreach (['hs_code', 'weight', 'origin_country', 'description', 'description_en'] as $f) {
                    if (isset($map[$f]) && trim((string) ($row[$map[$f]] ?? '')) !== '') {
                        $in[$f] = trim((string) $row[$map[$f]]);
                    }
                }
                if (isset($in['origin_country'])) {
                    $in['origin_country'] = WorldCountries::resolve($in['origin_country']) ?? $in['origin_country'];
                }
                if (isset($in['weight'])) {
                    $in['weight'] = strtr($in['weight'], [',' => '.', '٫' => '.']);
                }
                $v = Validator::make($in, $this->rules(true));
                if ($v->fails()) {
                    $skipped++;
                    $notes[] = __('السطر :line (:sku): :error', ['line' => $line, 'sku' => $sku, 'error' => $v->errors()->first()]);

                    continue;
                }
                $this->save($p, $this->clean($v->validated(), 'kg'), 'intl_import') ? $updated++ : $skipped++;
            }
        });

        $back = back()->with('status', __('انتهى الاستيراد. حُدّثت أصناف: :updated، وتُخطّيت أسطر: :skipped.', ['updated' => $updated, 'skipped' => $skipped]));

        return $notes ? $back->with('warning', implode(' ', array_slice($notes, 0, 5)).(count($notes) > 5 ? ' …' : '')) : $back;
    }

    /** بحث رموز التنسيق الجمركي للمنتقي */
    public function hs(Request $request): JsonResponse
    {
        return response()->json(['data' => HsCodes::search((string) $request->query('q'), min(50, max(1, (int) $request->query('limit', 20))))]);
    }

    private function query(int $estId, string $search, ?string $filter): Builder
    {
        $q = IntlReadiness::eligible($estId)->select('products.*');
        if ($search !== '') {
            $q->where(fn ($w) => $w->where('products.name', 'like', "%{$search}%")->orWhere('products.name_en', 'like', "%{$search}%")
                ->orWhere('products.sku', 'like', "%{$search}%"));
        }

        return IntlReadiness::filter($q, $filter);
    }

    private function export(Builder $query, string $format): Response
    {
        $cols = self::COLUMNS;

        return Spreadsheet::download('international-shipping-'.now(config('app.display_timezone'))->format('Y-m-d'),
            [...array_map(fn ($c) => __($c[0]), array_values($cols)), __('الجاهزية %')],
            $query->orderBy('products.name')->orderBy('products.id')->cursor()->map(fn (Product $p) => [
                $p->sku, $p->name, $p->hs_code, $p->weight, $p->origin_country, $p->description, $p->description_en, IntlReadiness::percent($p),
            ]), $format, __('جاهزية الشحن الدولي'));
    }

    /** رقم عمود كل حقل من عناوين الملف (بالعنوان أو بأحد أسمائه البديلة، بلا اعتبار لحالة الأحرف) @return array<string, int> */
    private function mapHeaders(array $headers): array
    {
        $norm = fn ($s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s)));
        $map = [];
        foreach ($headers as $i => $h) {
            foreach (self::COLUMNS as $f => [$title, $aliases]) {
                if (! isset($map[$f]) && in_array($norm($h), array_map($norm, [$title, __($title), ...$aliases]), true)) {
                    $map[$f] = $i;
                    break;
                }
            }
        }

        return $map;
    }

    private function rules(bool $sometimes): array
    {
        $s = $sometimes ? ['sometimes'] : [];

        return [
            'hs_code' => [...$s, 'nullable', 'string', 'max:20', fn ($a, $v, $fail) => blank($v) || HsCodes::valid($v) ? null : $fail(__('رمز التنسيق الجمركي أرقام فقط، من 6 إلى 12 رقمًا.'))],
            'origin_country' => [...$s, 'nullable', 'string', fn ($a, $v, $fail) => blank($v) || WorldCountries::has($v) && strlen($v) === 2 ? null : $fail(__('اختر بلد المنشأ من القائمة.'))],
            'weight' => [...$s, 'nullable', 'numeric', 'gt:0', 'max:1000000'],
            'weight_unit' => ['nullable', Rule::in(['g', 'kg'])],
            'description' => [...$s, 'nullable', 'string', 'max:5000'],
            'description_en' => [...$s, 'nullable', 'string', 'max:5000'],
        ];
    }

    /** التحقق والتطبيع: الرمز بلا فواصل، والدولة بأحرف كبيرة، والوزن بالكيلوجرام (حتى 1000 كجم) */
    private function validateFields(array $in, bool $sometimes): array
    {
        if (isset($in['weight']) && is_string($in['weight'])) {
            $in['weight'] = strtr(trim($in['weight']), [',' => '.', '٫' => '.']);
        }
        $data = Validator::make($in, $this->rules($sometimes), [], ['weight' => __('الوزن'), 'description' => __('الوصف بالعربية'), 'description_en' => __('الوصف بالإنجليزية')])->validate();

        return $this->clean($data, $data['weight_unit'] ?? 'kg');
    }

    private function clean(array $data, string $unit): array
    {
        unset($data['weight_unit']);
        if (array_key_exists('hs_code', $data)) {
            $data['hs_code'] = filled($data['hs_code']) ? HsCodes::normalize($data['hs_code']) : null;
        }
        if (array_key_exists('origin_country', $data)) {
            $data['origin_country'] = filled($data['origin_country']) ? strtoupper($data['origin_country']) : null;
        }
        if (array_key_exists('weight', $data)) {
            $kg = filled($data['weight']) ? round((float) $data['weight'] / ($unit === 'g' ? 1000 : 1), 3) : null;
            if ($kg !== null && ($kg < 0.001 || $kg > 1000)) {
                throw ValidationException::withMessages(['weight' => __('الوزن من 1 جرام حتى 1000 كجم.')]);
            }
            $data['weight'] = $kg;
        }
        foreach (['description', 'description_en'] as $f) {
            if (array_key_exists($f, $data)) {
                $data[$f] = filled($data[$f]) ? trim($data[$f]) : null;
            }
        }

        return $data;
    }

    /** يحفظ ويسجل المصدر في سجل الصنف، ومتغيرات الصنف الأب تأخذ بياناته. true إن تغيّر شيء */
    private function save(Product $p, array $data, string $source): bool
    {
        Product::$logAction = $source;
        try {
            $p->fill($data);
            $dirty = $p->isDirty();
            $p->save();
            if ($dirty && $p->has_variants) {
                app(VariantService::class)->syncFromParent($p);
            }
        } finally {
            Product::$logAction = 'updated';
        }

        return $dirty;
    }

    private function own(Request $request, Product $product): Product
    {
        abort_unless((int) $product->establishment_id === (int) $request->user()->establishment_id
            && $product->parent_id === null && in_array($product->type, IntlReadiness::TYPES, true), 404);

        return $product;
    }

    /** آخر 50 تغييرًا في حقول الشحن الدولي، من الصفحة أو من نافذة الصنف @return list<array> */
    private function logs(int $estId): array
    {
        $fields = array_keys(IntlReadiness::FIELDS);
        $out = [];
        ProductLog::with(['user:id,name'])->where('establishment_id', $estId)->whereIn('action', [...array_keys(IntlReadiness::SOURCES), 'updated', 'bulk'])
            ->latest('id')->limit(400)->get()
            ->each(function (ProductLog $l) use ($fields, &$out) {
                foreach (array_intersect_key($l->changes ?? [], array_flip($fields)) as $f => [$old, $new]) {
                    $out[] = ['at' => $l->created_at, 'user' => $l->user?->name, 'product_id' => $l->product_id, 'field' => $f, 'old' => $old, 'new' => $new,
                        'source' => IntlReadiness::SOURCES[$l->action] ?? 'نافذة الصنف'];
                }

                return count($out) < 50;
            });
        $names = Product::withTemplates()->whereIn('id', array_unique(array_column($out, 'product_id')))->pluck('name', 'id');

        return array_map(fn ($r) => $r + ['product' => $names[$r['product_id']] ?? '—'], array_slice($out, 0, 50));
    }
}
