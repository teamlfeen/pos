<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\Promotions;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** العروض الترويجية: إضافة/تعديل/إيقاف، وأثر كل عرض (عدد السطور وقيمة الخصم) */
class PromotionController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $promotions = Promotion::where('establishment_id', $estId)->latest('id')->get();
        $usage = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $estId)->where('invoices.status', 'issued')->where('invoices.kind', 'sale')->whereNotNull('invoice_items.promotion_id')
            ->groupBy('invoice_items.promotion_id')
            ->selectRaw('invoice_items.promotion_id id, COUNT(DISTINCT invoices.id) invoices, SUM(invoice_items.promotion_discount) discount, SUM(invoice_items.line_total) sales')
            ->get()->keyBy('id');
        $state = $request->query('state');

        return view('promotions', [
            'promotions' => $state ? $promotions->filter(fn ($p) => $p->state() === $state)->values() : $promotions,
            'counts' => $promotions->countBy(fn ($p) => $p->state()),
            'usage' => $usage,
            'branches' => Branch::where('establishment_id', $estId)->get(['id', 'public_id', 'name']),
            'categories' => Category::where('establishment_id', $estId)->orderBy('name')->get(['id', 'public_id', 'name']),
            'products' => Product::where('establishment_id', $estId)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'price']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $p = Promotion::create($this->validated($request) + ['establishment_id' => $request->user()->establishment_id, 'created_by' => $request->user()->id]);

        return back()->with('status', __('تمت إضافة العرض «:name».', ['name' => $p->name]));
    }

    public function update(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless($promotion->establishment_id === $request->user()->establishment_id, 403);
        $promotion->update($this->validated($request, $promotion));

        return back()->with('status', __('تم تحديث العرض «:name».', ['name' => $promotion->name]));
    }

    public function toggle(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless($promotion->establishment_id === $request->user()->establishment_id, 403);
        $promotion->update(['is_active' => ! $promotion->is_active]);

        return back()->with('status', __($promotion->is_active ? 'تم تفعيل العرض «:name».' : 'تم إيقاف العرض «:name».', ['name' => $promotion->name]));
    }

    private function validated(Request $request, ?Promotion $promotion = null): array
    {
        $estId = $request->user()->establishment_id;
        $request->merge(['code' => $request->input('apply') === 'code' ? Promotions::normalize($request->input('code')) : null]);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'apply' => ['nullable', Rule::in(['auto', 'code'])],
            'code' => ['nullable', 'required_if:apply,code', 'string', 'max:40', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('promotions', 'code')->where('establishment_id', $estId)->ignore($promotion?->id)],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'type' => ['required', Rule::in(array_keys(Promotion::TYPES))],
            'value' => ['nullable', 'required_unless:type,bxgy,qty_tiers', 'numeric', 'min:0', 'max:9999999'],
            'buy_qty' => ['nullable', 'required_if:type,bxgy', 'integer', 'min:1', 'max:1000'],
            'get_qty' => ['nullable', 'required_if:type,bxgy', 'integer', 'min:1', 'max:1000'],
            'get_percent' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'min_qty' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'tiers' => ['nullable', 'required_if:type,qty_tiers', 'array', 'max:10'],
            'tiers.*.min' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'tiers.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tiers.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'min_total' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'max_discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'scope' => ['required', Rule::in(array_keys(Promotion::SCOPES))],
            'product_ids' => ['nullable', 'required_if:scope,products', 'array'],
            'product_ids.*' => ['integer', Rule::exists('products', 'id')->where('establishment_id', $estId)],
            'category_ids' => ['nullable', 'required_if:scope,categories', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->where('establishment_id', $estId)],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:0,6'],
            'time_from' => ['nullable', 'required_with:time_to', 'date_format:H:i'],
            'time_to' => ['nullable', 'required_with:time_from', 'date_format:H:i'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'product_ids.required_if' => __('اختر صنفًا واحدًا على الأقل.'),
            'category_ids.required_if' => __('اختر تصنيفًا واحدًا على الأقل.'),
            'ends_at.after' => __('يجب أن تكون نهاية العرض بعد بدايته.'),
            'code.required_if' => __('اكتب كود الخصم أو اضغط «توليد».'),
            'code.regex' => __('الكود حروف إنجليزية وأرقام و - و _ فقط.'),
            'code.unique' => __('هذا الكود مستخدم في عرض آخر.'),
            'tiers.required_if' => __('أضف شريحة واحدة على الأقل: العدد ونسبة الخصم أو السعر الإجمالي.'),
        ]);
        $tiers = $d['type'] === 'qty_tiers' ? Promotion::cleanTiers($d['tiers'] ?? []) : null;
        if ($tiers === []) {
            throw ValidationException::withMessages(['tiers' => __('أضف شريحة واحدة على الأقل: العدد ونسبة الخصم أو السعر الإجمالي.')]);
        }
        $order = in_array($d['type'], Promotion::ORDER_TYPES, true);
        if ($order && empty($d['code'])) { // خصم الفاتورة بكود فقط (TAS-3702)
            throw ValidationException::withMessages(['apply' => __('خصم الفاتورة يُطبَّق بكود خصم: اختر «بكود» واكتب الكود.')]);
        }
        if (in_array($d['type'], ['percent', 'order_percent'], true) && (float) $d['value'] > 100) {
            throw ValidationException::withMessages(['value' => __('النسبة لا تتجاوز 100%.')]);
        }
        // التواريخ تُدخل بتوقيت المنشأة وتُخزن بتوقيت التطبيق
        $tz = config('app.display_timezone');
        $at = fn ($v) => $v ? CarbonImmutable::parse($v, $tz)->timezone(config('app.timezone')) : null;
        $all = fn ($ids, $total) => $ids && count($ids) < $total ? array_values(array_map('intval', $ids)) : null;

        return [
            'name' => $d['name'],
            'code' => $d['code'] ?? null,
            'max_uses' => $d['max_uses'] ?? null,
            'type' => $d['type'],
            'value' => in_array($d['type'], ['bxgy', 'qty_tiers'], true) ? 0 : (float) $d['value'],
            'tiers' => $tiers,
            'buy_qty' => $d['type'] === 'bxgy' ? $d['buy_qty'] : null,
            'get_qty' => $d['type'] === 'bxgy' ? $d['get_qty'] : null,
            'get_percent' => $d['type'] === 'bxgy' ? (float) ($d['get_percent'] ?? 100) : 100,
            'min_qty' => ! in_array($d['type'], ['bxgy', 'qty_tiers'], true) && ! $order && ($d['min_qty'] ?? 0) > 0 ? $d['min_qty'] : null,
            'min_total' => $order && ($d['min_total'] ?? 0) > 0 ? round((float) $d['min_total'], 2) : null,
            'max_discount' => $d['type'] === 'order_percent' && ($d['max_discount'] ?? 0) > 0 ? round((float) $d['max_discount'], 2) : null,
            'scope' => $d['scope'],
            'product_ids' => $d['scope'] === 'products' ? array_values(array_map('intval', $d['product_ids'])) : null,
            'category_ids' => $d['scope'] === 'categories' ? array_values(array_map('intval', $d['category_ids'])) : null,
            // كل الفروع/كل الأيام = null
            'branch_ids' => $all($d['branch_ids'] ?? [], Branch::where('establishment_id', $estId)->count()),
            'weekdays' => $all($d['weekdays'] ?? [], 7),
            'time_from' => $d['time_from'] ?? null,
            'time_to' => $d['time_to'] ?? null,
            'starts_at' => $at($d['starts_at'] ?? null),
            'ends_at' => $at($d['ends_at'] ?? null),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
