<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Services\Cashback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** الكاش باك (TAS-3373): إعداده في صفحة برامج الولاء، والتعديل اليدوي على رصيد العميل */
class CashbackController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'max_per_invoice' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'max_redeem_pct' => ['required', 'integer', 'min:1', 'max:100'],
            'expiry_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'categories' => ['nullable', 'array', 'max:200'],
            'categories.*.id' => ['nullable', 'integer', Rule::exists(Category::class, 'id')->where('establishment_id', $est->id)],
            'categories.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'products' => ['nullable', 'array', 'max:500'],
            'products.*.id' => ['nullable', 'integer', Rule::exists(Product::class, 'id')->where('establishment_id', $est->id)],
            'products.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], [
            'rate' => __('نسبة الكاش باك'), 'max_per_invoice' => __('الحد الأعلى للفاتورة'), 'max_redeem_pct' => __('أقصى نسبة من الفاتورة'),
            'expiry_days' => __('صلاحية الكاش باك'), 'categories.*.rate' => __('النسبة'), 'products.*.rate' => __('النسبة'),
        ]);
        // القواعد: الصف بلا صنف/تصنيف أو بلا نسبة يُهمل، والمكرر يأخذ آخر قيمة
        $rules = fn (string $k) => collect($data[$k] ?? [])->filter(fn ($r) => ! empty($r['id']) && isset($r['rate']) && $r['rate'] !== '')
            ->mapWithKeys(fn ($r) => [(int) $r['id'] => (float) $r['rate']])->all();
        $cashback = [
            'enabled' => $request->boolean('enabled'), 'rate' => (float) $data['rate'], 'max_per_invoice' => (float) ($data['max_per_invoice'] ?? 0),
            'max_redeem_pct' => (int) $data['max_redeem_pct'], 'expiry_days' => (int) $data['expiry_days'],
            'categories' => $rules('categories'), 'products' => $rules('products'),
        ];
        $est->update(['settings' => array_merge($est->settings ?? [], ['cashback' => $cashback])]);

        return back()->with('status', $cashback['enabled'] ? __('تم حفظ الكاش باك وهو مفعّل في نقطة البيع.') : __('تم حفظ الكاش باك (موقوف).'));
    }

    public function adjust(Request $request, Party $party, Cashback $cashback): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $request->user()->can('settings'), 404);
        $data = $request->validate([
            'direction' => ['required', 'in:add,deduct'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'note' => ['required', 'string', 'max:200'],
        ], [], ['amount' => __('المبلغ'), 'note' => __('السبب')]);
        $amount = round((float) $data['amount'], 2);
        DB::transaction(fn () => $cashback->adjust($party, $data['direction'] === 'add' ? $amount : -$amount, $data['note'], $request->user()));

        return back()->with('status', __($data['direction'] === 'add' ? 'تمت إضافة :amount كاش باك.' : 'تم خصم :amount من الكاش باك.', ['amount' => number_format($amount, 2)]));
    }
}
