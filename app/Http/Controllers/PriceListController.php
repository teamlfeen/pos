<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Party;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Services\Tax;
use App\Support\InvoicePdf;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** قوائم الأسعار (جملة/شركات/VIP) ومجموعات العملاء: الأسعار الخاصة وشرائح الكمية والتسعير الجماعي والطباعة للعميل */
class PriceListController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $lists = PriceList::withCount(['items', 'parties', 'groups'])->where('establishment_id', $estId)->orderBy('name')->get();
        $since = now()->subDays(90);
        $usage = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $estId)->where('invoices.status', 'issued')->where('invoices.kind', 'sale')
            ->where('invoices.issued_at', '>=', $since)->whereNotNull('invoice_items.price_list_id')
            ->groupBy('invoice_items.price_list_id')
            ->selectRaw('invoice_items.price_list_id id, COUNT(DISTINCT invoices.id) invoices, SUM(invoice_items.line_total) sales, SUM(invoice_items.price_list_saving) saving')
            ->get()->keyBy('id');
        $groups = CustomerGroup::with('priceList:id,public_id,name')->withCount('parties')->where('establishment_id', $estId)->orderBy('name')->get();

        return view('price-lists.index', [
            'lists' => $lists,
            'usage' => $usage,
            'groups' => $groups,
            'tab' => $request->query('tab') === 'groups' ? 'groups' : 'lists',
            'branches' => Branch::where('establishment_id', $estId)->get(['id', 'public_id', 'name']),
            // عملاء مرتبطين (مباشرة أو عن طريق المجموعة)
            'linked' => Party::where('establishment_id', $estId)->where('is_customer', true)
                ->where(fn ($q) => $q->whereNotNull('price_list_id')->orWhereIn('customer_group_id', CustomerGroup::where('establishment_id', $estId)->whereNotNull('price_list_id')->select('id')))->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $list = PriceList::create($this->validated($request) + ['establishment_id' => $request->user()->establishment_id]);

        return redirect()->route('price-lists.show', $list)->with('status', __('تمت إضافة القائمة «:name» — أضف الأسعار الخاصة أو سعّر تصنيفًا كاملًا.', ['name' => $list->name]));
    }

    public function update(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->own($request, $priceList);
        $priceList->update($this->validated($request, $priceList));

        return back()->with('status', __('تم تحديث القائمة «:name».', ['name' => $priceList->name]));
    }

    public function toggle(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->own($request, $priceList);
        $priceList->update(['is_active' => ! $priceList->is_active]);

        return back()->with('status', __($priceList->is_active ? 'تم تفعيل القائمة «:name».' : 'تم إيقاف القائمة «:name».', ['name' => $priceList->name]));
    }

    public function destroy(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->own($request, $priceList);
        if (DB::table('invoice_items')->where('price_list_id', $priceList->id)->exists() || DB::table('quotation_items')->where('price_list_id', $priceList->id)->exists()) {
            throw ValidationException::withMessages(['list' => __('القائمة مستخدمة في فواتير أو عروض أسعار — أوقفها بدل الحذف.')]);
        }
        $name = $priceList->name;
        $priceList->delete();

        return redirect()->route('price-lists.index')->with('status', __('تم حذف القائمة «:name».', ['name' => $name]));
    }

    public function show(Request $request, PriceList $priceList): View
    {
        $this->own($request, $priceList);
        $estId = $request->user()->establishment_id;
        $priceList->load(['items.product.units', 'items.product.category', 'items.unit', 'items.category']);
        $q = trim((string) $request->query('q'));
        $rows = $priceList->items->filter(fn ($r) => $r->product_id)
            ->filter(fn ($r) => $q === '' || str_contains(mb_strtolower($r->product->name.' '.$r->product->sku), mb_strtolower($q)))
            ->sortBy(fn ($r) => [$r->product->name, $r->product_unit_id ?? 0, $r->min_quantity])->values();

        return view('price-lists.show', [
            'list' => $priceList,
            'rows' => $rows,
            'catRows' => $priceList->items->filter(fn ($r) => $r->category_id && ! $r->product_id)->sortBy(fn ($r) => [$r->category->name, $r->min_quantity])->values(),
            'q' => $q,
            'products' => Product::withTemplates()->with('units:id,product_id,name,factor,price')->where('establishment_id', $estId)->where('is_active', true)->whereNull('parent_id')
                ->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'price', 'cost', 'unit', 'has_variants', 'category_id']),
            'categories' => Category::where('establishment_id', $estId)->orderBy('name')->get(['id', 'public_id', 'name']),
            'branches' => Branch::where('establishment_id', $estId)->get(['id', 'public_id', 'name']),
            'groups' => CustomerGroup::where('price_list_id', $priceList->id)->withCount('parties')->get(),
            'customers' => Party::where('price_list_id', $priceList->id)->orderBy('name')->limit(50)->get(['id', 'public_id', 'name', 'phone']),
            'allCustomers' => Party::where('establishment_id', $estId)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone', 'price_list_id']),
        ]);
    }

    /** سطر صنف/وحدة أو تصنيف (إضافة أو تعديل) */
    public function saveItem(Request $request, PriceList $priceList, ?PriceListItem $item = null): RedirectResponse
    {
        $this->own($request, $priceList);
        abort_if($item && $item->price_list_id !== $priceList->id, 404);
        $estId = $request->user()->establishment_id;
        $d = $request->validate([
            'target' => ['required', Rule::in(['product', 'category'])],
            'product_id' => ['nullable', 'required_if:target,product', 'integer', Rule::exists('products', 'id')->where('establishment_id', $estId)],
            'product_unit_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'required_if:target,category', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'min_quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'mode' => ['required', Rule::in(['price', 'pct'])],
            'price' => ['nullable', 'required_if:mode,price', 'numeric', 'min:0', 'max:99999999'],
            'adjust_pct' => ['nullable', 'required_if:mode,pct', 'numeric', 'min:-100', 'max:1000'],
        ], ['product_id.required_if' => __('اختر الصنف.'), 'category_id.required_if' => __('اختر التصنيف.'), 'price.required_if' => __('اكتب السعر.'), 'adjust_pct.required_if' => __('اكتب النسبة.')]);
        if ($d['target'] === 'category' && $d['mode'] !== 'pct') {
            throw ValidationException::withMessages(['mode' => __('التصنيف يُسعّر بنسبة على سعر التجزئة.')]);
        }
        if (! empty($d['product_unit_id']) && ! DB::table('product_units')->where('id', $d['product_unit_id'])->where('product_id', $d['product_id'] ?? 0)->exists()) {
            throw ValidationException::withMessages(['product_unit_id' => __('الوحدة لا تخص هذا الصنف.')]);
        }
        $fields = [
            'product_id' => $d['target'] === 'product' ? (int) $d['product_id'] : null,
            'product_unit_id' => $d['target'] === 'product' && ! empty($d['product_unit_id']) ? (int) $d['product_unit_id'] : null,
            'category_id' => $d['target'] === 'category' ? (int) $d['category_id'] : null,
            'min_quantity' => (float) ($d['min_quantity'] ?? 1),
            'price' => $d['mode'] === 'price' ? round((float) $d['price'], 2) : null,
            'adjust_pct' => $d['mode'] === 'pct' ? (float) $d['adjust_pct'] : null,
        ];
        // نفس الصنف/الوحدة/الشريحة مرة وحدة: الإضافة تحدّث السطر الموجود
        $same = $priceList->items()->where('min_quantity', $fields['min_quantity'])
            ->where(fn ($w) => $fields['product_id'] ? $w->where('product_id', $fields['product_id'])->where('product_unit_id', $fields['product_unit_id']) : $w->whereNull('product_id')->where('category_id', $fields['category_id']))
            ->when($item, fn ($w) => $w->where('id', '!=', $item->id))->first();
        if ($item) {
            $same?->delete();
            $item->update($fields);
        } else {
            ($same ?? $priceList->items()->make())->fill($fields)->save();
        }

        return back()->with('status', __('تم حفظ السعر.'));
    }

    public function deleteItem(Request $request, PriceList $priceList, PriceListItem $item): RedirectResponse
    {
        $this->own($request, $priceList);
        abort_unless($item->price_list_id === $priceList->id, 404);
        $item->delete();

        return back()->with('status', __('تم حذف السطر.'));
    }

    /** تسعير جماعي: كل الأصناف أو تصنيف — نسبة على التجزئة أو هامش فوق التكلفة — بسعر ثابت لكل صنف */
    public function bulk(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->own($request, $priceList);
        $estId = $request->user()->establishment_id;
        $d = $request->validate([
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'basis' => ['required', Rule::in(['retail', 'cost'])],
            'value' => ['required', 'numeric', 'min:-100', 'max:1000'],
            'rounding' => ['nullable', 'numeric', Rule::in(['0.01', '0.05', '0.1', '0.25', '0.5', '1', '5'])],
            'min_quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'units' => ['nullable', 'boolean'],
            'skip_existing' => ['nullable', 'boolean'],
        ]);
        $r = (float) ($d['rounding'] ?? 0.01);
        $round = fn (float $v) => round(max(0, round($v / $r) * $r), 2);
        $minQ = (float) ($d['min_quantity'] ?? 1);
        $products = Product::with('units')->where('establishment_id', $estId)->where('is_active', true)
            ->when($d['category_id'] ?? null, fn ($w, $c) => $w->whereIn('category_id', Category::subtree((int) $c)))->get();
        $existing = $priceList->items()->whereNotNull('product_id')->where('min_quantity', $minQ)->get()->keyBy(fn ($i) => $i->product_id.':'.($i->product_unit_id ?? 0));
        $count = 0;
        $skipped = 0;
        DB::transaction(function () use ($products, $d, $round, $minQ, $existing, $priceList, $request, &$count, &$skipped) {
            foreach ($products as $p) {
                $targets = [[null, (float) $p->price, (float) $p->cost]];
                if ($request->boolean('units')) {
                    foreach ($p->units as $u) {
                        $targets[] = [$u, $p->salePrice($u), $u->cost !== null ? (float) $u->cost : (float) $p->cost * (float) $u->factor];
                    }
                }
                foreach ($targets as [$unit, $retail, $cost]) {
                    $key = $p->id.':'.($unit?->id ?? 0);
                    if ($request->boolean('skip_existing') && isset($existing[$key])) {
                        $skipped++;

                        continue;
                    }
                    if ($d['basis'] === 'cost' && $cost <= 0) {
                        $skipped++; // بدون تكلفة ما نقدر نحسب الهامش

                        continue;
                    }
                    $price = $round(($d['basis'] === 'cost' ? $cost : $retail) * (1 + (float) $d['value'] / 100));
                    ($existing[$key] ?? $priceList->items()->make(['product_id' => $p->id, 'product_unit_id' => $unit?->id, 'min_quantity' => $minQ]))
                        ->fill(['price' => $price, 'adjust_pct' => null])->save();
                    $count++;
                }
            }
        });

        return back()->with('status', ($skipped ? __('تم تسعير :count سطر (تخطّي :skipped).', ['count' => $count, 'skipped' => $skipped]) : __('تم تسعير :count سطر.', ['count' => $count])));
    }

    /** ربط عملاء بالقائمة مباشرة */
    public function assign(Request $request, PriceList $priceList): RedirectResponse
    {
        $this->own($request, $priceList);
        $d = $request->validate(['party_ids' => ['nullable', 'array'], 'party_ids.*' => ['integer']]);
        $ids = array_map('intval', $d['party_ids'] ?? []);
        $estId = $request->user()->establishment_id;
        DB::transaction(function () use ($ids, $estId, $priceList) {
            Party::where('establishment_id', $estId)->where('price_list_id', $priceList->id)->whereNotIn('id', $ids)->update(['price_list_id' => null]);
            Party::where('establishment_id', $estId)->whereIn('id', $ids)->update(['price_list_id' => $priceList->id]);
        });

        return back()->with('status', __('تم ربط :count عميل بالقائمة.', ['count' => count($ids)]));
    }

    /** كشف أسعار للعميل (A4): كل الأصناف أو المسعّرة فقط، بسعر التجزئة وسعر القائمة شامل الضريبة */
    public function print(Request $request, PriceList $priceList): View
    {
        $this->own($request, $priceList);

        return view('price-lists.print', $this->sheet($request, $priceList) + ['pdfUrl' => route('price-lists.pdf', [$priceList] + $request->only('only', 'party', 'category'))]);
    }

    public function pdf(Request $request, PriceList $priceList): Response
    {
        $this->own($request, $priceList);
        $data = $this->sheet($request, $priceList) + ['forPdf' => true];

        return response(InvoicePdf::fromHtml(view('price-lists.print', $data)->render(), __('قائمة أسعار :name', ['name' => $priceList->name])), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="price-list-'.$priceList->id.'.pdf"',
        ]);
    }

    public function export(Request $request, PriceList $priceList)
    {
        $this->own($request, $priceList);
        $sheet = $this->sheet($request, $priceList);

        return Spreadsheet::download('price-list-'.$priceList->id, [__('الرمز'), __('الصنف'), __('الوحدة'), __('من كمية'), __('سعر التجزئة'), __('سعر القائمة'), __('الفرق %')],
            collect($sheet['lines'])->map(fn ($l) => [$l['sku'], $l['name'], $l['unit'], $l['min'], $l['retail'], $l['price'], $l['pct']]),
            Spreadsheet::format($request->query('format')) ?? 'xlsx', mb_substr($priceList->name, 0, 31));
    }

    private function sheet(Request $request, PriceList $list): array
    {
        $est = $request->user()->establishment;
        $list->load('items');
        $only = $request->query('only', 'listed') !== 'all';
        $products = Product::with('units', 'category:id,public_id,name', 'taxRate', 'parent:id,name')->where('establishment_id', $est->id)->where('is_active', true)
            ->when($request->query('category'), fn ($w, $c) => $w->whereIn('category_id', Category::subtree((int) $c)))
            ->orderBy('category_id')->orderBy('name')->get();
        $incl = (bool) $est->prices_include_vat;
        $gross = fn (Product $p, float $v) => $incl ? $v : round($v * (1 + Tax::forSale($p, $est)['vat_rate'] / 100), 2);
        $lines = [];
        foreach ($products as $p) {
            $variants = [null, ...$p->units];
            foreach ($variants as $unit) {
                $retail = $p->salePrice($unit);
                // شرائح الكمية: كل min_quantity مختلف لهذا الصنف/الوحدة
                $tiers = $list->items->filter(fn ($r) => in_array($r->product_id, array_filter([$p->id, $p->parent_id]), false) && (int) $r->product_unit_id === (int) $unit?->id)->pluck('min_quantity')->push(1)->unique()->sort()->values();
                foreach ($tiers as $min) {
                    $hit = $list->priceFor($p, $unit, (float) $min, $retail);
                    if (! $hit && ($only || $min > 1)) {
                        continue;
                    }
                    $price = $hit['price'] ?? $retail;
                    $lines[] = [
                        'sku' => $p->sku, 'name' => $p->name, 'category' => $p->category?->name ?? __('بدون تصنيف'), 'unit' => $unit?->name ?? Product::unitLabel($p->unit),
                        'min' => (float) $min, 'retail' => $gross($p, $retail), 'price' => $gross($p, $price),
                        'pct' => $retail > 0 ? round(($price - $retail) / $retail * 100, 1) : 0,
                    ];
                }
            }
        }

        return [
            'list' => $list, 'est' => $est, 'lines' => $lines,
            'party' => $request->query('party') ? Party::where('establishment_id', $est->id)->find((int) $request->query('party')) : null,
            'backUrl' => route('price-lists.show', $list),
        ];
    }

    private function validated(Request $request, ?PriceList $list = null): array
    {
        $estId = $request->user()->establishment_id;
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('price_lists')->where('establishment_id', $estId)->ignore($list?->id)],
            'code' => ['nullable', 'string', 'max:20'],
            'adjust_pct' => ['nullable', 'numeric', 'min:-100', 'max:1000'],
            'rounding' => ['nullable', Rule::in(['0.01', '0.05', '0.1', '0.25', '0.5', '1', '5'])],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->where('establishment_id', $estId)],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['name.unique' => __('توجد قائمة بنفس الاسم.'), 'ends_on.after_or_equal' => __('يجب أن تكون نهاية القائمة بعد بدايتها.')]);
        $ids = array_values(array_map('intval', $d['branch_ids'] ?? []));

        return [
            'name' => $d['name'], 'code' => $d['code'] ?? null,
            'adjust_pct' => (float) ($d['adjust_pct'] ?? 0),
            'rounding' => isset($d['rounding']) && (float) $d['rounding'] > 0.01 ? (float) $d['rounding'] : null,
            'with_promotions' => $request->boolean('with_promotions'),
            'branch_ids' => $ids && count($ids) < Branch::where('establishment_id', $estId)->count() ? $ids : null,
            'starts_on' => $d['starts_on'] ?? null, 'ends_on' => $d['ends_on'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'notes' => $d['notes'] ?? null,
        ];
    }

    private function own(Request $request, PriceList $list): void
    {
        abort_unless($list->establishment_id === $request->user()->establishment_id, 404);
    }
}
