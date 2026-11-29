<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Services\Tax;
use App\Support\Barcode;
use App\Support\ScaleBarcode;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * ملصقات الباركود: يختار المستخدم الأصناف (أو الوحدات/الدفعات) وعدد النسخ وقالب الورق،
 * ويطبع على طابعة ملصقات حرارية (رول) أو ورق A4 جاهز. السعر شامل الضريبة (إلزامي في العرض للمستهلك).
 */
class LabelController extends Controller
{
    /** [الاسم، العرض مم، الارتفاع مم، أعمدة A4 أو null للرول] */
    public const TEMPLATES = [
        '50x25' => ['رول 50×25 مم', 50, 25, null],
        '38x25' => ['رول 38×25 مم', 38, 25, null],
        '58x40' => ['رول 58×40 مم', 58, 40, null],
        'a4-24' => ['A4 — 24 ملصق (70×37)', 70, 37, 3],
        'a4-40' => ['A4 — 40 ملصق (52×29.7)', 52.5, 29.7, 4],
    ];

    public const FIELDS = ['name' => 'الاسم', 'price' => 'السعر', 'sku' => 'الرمز', 'variant' => 'المتغير', 'batch' => 'الدفعة والانتهاء', 'store' => 'اسم المنشأة'];

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('stock') || $user->can('purchase'), 403);
        $branches = Branch::whereIn('id', $user->branchIds())->orderBy('id')->get(['id', 'public_id', 'name', 'code']);
        $branchId = (int) ($request->query('branch_id') ?: $branches->first()?->id);

        return view('labels', [
            'branches' => $branches,
            'branchId' => $branchId,
            'catalog' => $this->catalog($user->establishment, $branchId),
            'scale' => ScaleBarcode::settings($user->establishment),
            'preset' => $this->preset($request),
        ]);
    }

    public function print(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('stock') || $user->can('purchase'), 403);
        $data = $request->validate([
            'template' => ['required', 'in:'.implode(',', array_keys(self::TEMPLATES))],
            'branch_id' => ['nullable', 'integer'],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['in:'.implode(',', array_keys(self::FIELDS))],
            'skip' => ['nullable', 'integer', 'min:0', 'max:39'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.batch_id' => ['nullable', 'integer'],
            'items.*.copies' => ['required', 'integer', 'min:1', 'max:500'],
            'items.*.weight' => ['nullable', 'numeric', 'gt:0', 'max:99.999'],
        ], [], ['items' => __('الأصناف')]);
        abort_if(collect($data['items'])->sum('copies') > 2000, 422, __('الحد الأقصى 2000 ملصق في المرة الواحدة.'));

        $est = $user->establishment;
        $branchId = in_array((int) ($data['branch_id'] ?? 0), $user->branchIds()->all(), true) ? (int) $data['branch_id'] : null;
        $products = Product::with('units', 'barcodes', 'branchPrices', 'taxRate')->where('establishment_id', $est->id)
            ->whereIn('id', array_column($data['items'], 'product_id'))->get()->keyBy('id');
        $batches = StockBatch::whereIn('id', array_filter(array_column($data['items'], 'batch_id')))->get()->keyBy('id');
        $fields = $data['fields'] ?? ['name', 'price', 'variant', 'batch'];
        $scale = ScaleBarcode::settings($est);
        $today = now(config('app.display_timezone'))->format('Y-m-d');

        $labels = [];
        foreach ($data['items'] as $row) {
            $p = $products[$row['product_id']] ?? null;
            if (! $p) {
                continue;
            }
            $unit = ($row['unit_id'] ?? null) ? $p->units->firstWhere('id', (int) $row['unit_id']) : null;
            $batch = ($row['batch_id'] ?? null) ? $batches->get((int) $row['batch_id']) : null;
            $batch = $batch && $batch->product_id === $p->id ? $batch : null;
            $code = $unit?->barcode ?: ($p->barcodes->first()?->barcode ?: $p->sku);
            $label = [
                'name' => $p->name.($unit ? ' — '.$unit->name : ''),
                // اسم المتغير غالبًا فيه الخيارات أصلًا؛ ما نكررها
                'variant' => $p->parent_id && ! str_contains($p->name, $p->variantLabel()) ? $p->variantLabel() : null,
                'sku' => $p->sku,
                'price' => $this->consumerPrice($p, $unit, $branchId, $est),
                'code' => $code,
                'barcode' => $code ? Barcode::code128DataUri($code, 40) : null,
                'batch' => $batch ? ['no' => $batch->batch_no, 'expires' => $batch->expires_on ? substr((string) $batch->expires_on, 0, 10) : null] : null,
            ];
            // الصنف الموزون: بدون وزن = ملصق رف بسعر الكيلو، وبوزن = ملصق عبوة بباركود الميزان (الوزن أو السعر داخل الباركود)
            if ($p->is_weighed && ! $unit) {
                $label['per_kg'] = $label['price'];
                if ($w = (float) ($row['weight'] ?? 0)) {
                    $label['weight'] = $w;
                    $label['price'] = round($w * $label['per_kg'], 2);
                    $label['packed'] = $today;
                    $scaleCode = $scale['enabled'] && $p->scale_code !== null ? ScaleBarcode::build($scale, (string) $p->scale_code, $scale['mode'] === 'weight' ? $w : $label['price']) : null;
                    if ($scaleCode) {
                        $label['code'] = $scaleCode;
                        $label['barcode'] = Barcode::code128DataUri($scaleCode, 40);
                    }
                }
            }
            for ($i = 0; $i < $row['copies']; $i++) {
                $labels[] = $label;
            }
        }

        return view('labels-print', [
            'labels' => $labels,
            'template' => self::TEMPLATES[$data['template']],
            'templateKey' => $data['template'],
            'fields' => array_flip($fields),
            'skip' => self::TEMPLATES[$data['template']][3] ? (int) ($data['skip'] ?? 0) : 0,
            'store' => $est->name,
        ]);
    }

    /** السعر للمستهلك شامل الضريبة (لو الأسعار غير شاملة نضيفها) */
    private function consumerPrice(Product $p, $unit, ?int $branchId, $est): float
    {
        $price = $p->salePrice($unit, $branchId);
        if (! $est->prices_include_vat) {
            $price *= 1 + Tax::forSale($p, $est)['vat_rate'] / 100;
        }

        return round($price, 2);
    }

    /** الأصناف القابلة للطباعة مع وحداتها ودفعاتها السارية */
    private function catalog($est, int $branchId): Collection
    {
        $batches = StockBatch::whereHas('product', fn ($q) => $q->where('establishment_id', $est->id))->where('quantity', '>', 0)
            // المنتهية ما تنطبع لها ملصقات (مصيرها الإتلاف)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', now(config('app.display_timezone'))->toDateString()))
            ->orderBy('expires_on')->get(['id', 'product_id', 'batch_no', 'expires_on', 'quantity'])->groupBy('product_id');

        return Product::with('units', 'barcodes', 'branchPrices', 'taxRate', 'category:id,public_id,name')->where('establishment_id', $est->id)->where('is_active', true)
            ->orderBy('name')->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category' => $p->category?->name,
                'weighed' => (bool) $p->is_weighed, 'scale_code' => $p->scale_code,
                'barcode' => $p->barcodes->first()?->barcode, 'variant' => $p->parent_id ? $p->variantLabel() : null, 'parent_id' => $p->parent_id,
                'price' => $this->consumerPrice($p, null, $branchId, $est),
                'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'barcode' => $u->barcode])->values(),
                'batches' => ($batches[$p->id] ?? collect())->unique(fn ($b) => $b->batch_no.'|'.$b->expires_on)
                    ->map(fn ($b) => ['id' => $b->id, 'no' => $b->batch_no, 'expires' => $b->expires_on ? substr((string) $b->expires_on, 0, 10) : null])->values(),
            ]);
    }

    /** تعبئة مسبقة: من فاتورة مشتريات (بالكميات المستلمة) أو صنف/متغيرات صنف أب أو دفعة */
    private function preset(Request $request): array
    {
        $estId = $request->user()->establishment_id;
        if ($id = $request->integer('purchase')) {
            $purchase = Purchase::with('items')->where('establishment_id', $estId)->findOrFail($id);
            $batchIds = StockBatch::whereIn('product_id', $purchase->items->pluck('product_id'))->get(['id', 'public_id', 'product_id', 'batch_no']);

            return $purchase->items->filter(fn ($i) => $i->product_id && (float) $i->quantity > 0)->map(fn ($i) => [
                'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id,
                'batch_id' => $i->batch_no ? $batchIds->first(fn ($b) => $b->product_id === $i->product_id && $b->batch_no === $i->batch_no)?->id : null,
                'copies' => max(1, (int) ceil((float) $i->quantity)),
            ])->values()->all();
        }
        if ($id = $request->integer('batch')) {
            $b = StockBatch::whereHas('product', fn ($q) => $q->where('establishment_id', $estId))->findOrFail($id);

            return [['product_id' => $b->product_id, 'unit_id' => null, 'batch_id' => $b->id, 'copies' => max(1, (int) ceil((float) $b->quantity))]];
        }
        if ($id = $request->integer('product')) {
            $p = Product::withoutGlobalScope('templates')->where('establishment_id', $estId)->findOrFail($id);
            $ids = $p->has_variants ? Product::where('parent_id', $p->id)->where('is_active', true)->orderBy('variant_sort')->orderBy('id')->pluck('id') : collect([$p->id]);

            return $ids->map(fn ($pid) => ['product_id' => $pid, 'unit_id' => null, 'batch_id' => null, 'copies' => 1])->all();
        }

        return [];
    }
}
