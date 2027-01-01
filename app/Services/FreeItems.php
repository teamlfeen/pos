<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\FreeItem;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Support\InvoiceView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الإضافة المجانية من الخامات (TAS-3965): ما يطلبه العميل زيادة بلا سعر (ظرف سكر، ثلج زيادة) على سطر أو على الفاتورة كلها.
 * تُخصم من موقع الفاتورة بحركة سببها free_item ومصدرها الفاتورة، فتدخل تكلفتها قيد تكلفة البيع، ولا يتغير مبلغ الفاتورة ولا ضريبتها.
 * والصرف لا يمنعه نقص الرصيد: الخامة أُعطيت فعلًا، والرصيد السالب يظهر في الجرد.
 */
class FreeItems
{
    /** وحدات تُكتب بالعدد (ظرف سكر ×2)، والباقي بالكمية والوحدة (ثلج مكعبات 100 جرام) */
    private const COUNTED = ['حبة', 'قطعة', 'ظرف', 'علبة', 'كوب', 'عبوة', 'pc', 'pcs', 'piece', 'unit'];

    /** الخامات التي تُعطى مجانًا: صنف مخزني غير معروض للبيع من نوع «مكوّن» */
    public static function eligible(int $establishmentId): Builder
    {
        return Product::query()->where(['establishment_id' => $establishmentId, 'is_active' => true, 'type' => 'stock', 'is_sellable' => false])
            ->where(fn ($q) => $q->whereNull('material_kind')->orWhere('material_kind', 'ingredient'));
    }

    /**
     * التحقق من الإضافات قبل الحفظ: [['product_id', 'quantity', 'line' أو 'invoice_item_id']] => الصفوف مع الصنف
     *
     * @return array<int, array{product: Product, quantity: float, line: ?int, invoice_item_id: ?int}>
     */
    public function resolve(int $establishmentId, array $rows): array
    {
        if (! $rows) {
            return [];
        }
        $products = self::eligible($establishmentId)->whereIn('id', array_map(fn ($r) => (int) ($r['product_id'] ?? 0), $rows))->get()->keyBy('id');
        $out = [];
        foreach ($rows as $r) {
            $p = $products->get((int) ($r['product_id'] ?? 0));
            if (! $p) {
                throw ValidationException::withMessages(['free' => __('الإضافة المجانية تكون من الخامات من نوع «مكوّن» فقط.')]);
            }
            $out[] = ['product' => $p, 'quantity' => round((float) $r['quantity'], 3), 'line' => isset($r['line']) ? (int) $r['line'] : null, 'invoice_item_id' => isset($r['invoice_item_id']) ? (int) $r['invoice_item_id'] : null];
        }

        return $out;
    }

    /** صرف الإضافات على الفاتورة: سجل لكل خامة وحركة مخزون من موقع سطرها أو موقع الفاتورة */
    public function issue(Invoice $invoice, array $resolved, User $user, bool $afterIssue = false): void
    {
        $items = $invoice->items()->get(['id', 'location_id'])->keyBy('id');
        foreach ($resolved as $r) {
            $itemId = $r['invoice_item_id'];
            if ($itemId && ! $items->has($itemId)) {
                throw ValidationException::withMessages(['free' => __('السطر المختار ليس من هذه الفاتورة.')]);
            }
            $product = $r['product'];
            FreeItem::create([
                'establishment_id' => $invoice->establishment_id, 'branch_id' => $invoice->branch_id, 'invoice_id' => $invoice->id, 'invoice_item_id' => $itemId,
                'product_id' => $product->id, 'quantity' => $r['quantity'], 'unit_cost' => (float) $product->cost, 'after_issue' => $afterIssue, 'user_id' => $user->id,
            ]);
            $from = ($itemId ? $items[$itemId]->location_id : null) ?: $invoice->location_id;
            app(StockService::class)->move($from, $product, -$r['quantity'], 'free_item', $invoice, $user, (float) $product->cost, true);
        }
    }

    /** الإضافة بعد إصدار الفاتورة: صرف مرتبط بها دون تغيير مبلغها */
    public function addAfter(Invoice $invoice, array $rows, User $user): void
    {
        if ($invoice->kind !== 'sale' || $invoice->status !== 'issued') {
            throw ValidationException::withMessages(['free' => __('تُضاف الإضافة المجانية إلى فاتورة مبيعات صادرة فقط.')]);
        }
        $resolved = $this->resolve($invoice->establishment_id, $rows);
        DB::transaction(fn () => $this->issue($invoice, $resolved, $user, true));
    }

    /**
     * الاختيار السريع في نقطة البيع: الأكثر صرفًا في الفرع خلال 90 يومًا بكميته المعتادة، ثم اختيار المنشأة (settings.free_quick)
     *
     * @return array<int, array{id: int, name: string, unit: string, qty: float}>
     */
    public static function quick(int $establishmentId, int $branchId, int $limit = 8): array
    {
        $used = DB::table('free_items')->where(['establishment_id' => $establishmentId, 'branch_id' => $branchId])->where('created_at', '>=', now()->subDays(90))
            ->groupBy('product_id', 'quantity')->selectRaw('product_id, quantity, COUNT(*) AS n')->orderByDesc('n')->get();
        $picks = [];
        foreach ($used as $u) {
            $picks[$u->product_id] ??= (float) $u->quantity; // الكمية الأكثر تكرارًا للخامة
        }
        foreach ((array) (Establishment::find($establishmentId, ['id', 'settings'])?->settings['free_quick'] ?? []) as [$id, $qty]) {
            $picks[(int) $id] ??= (float) $qty;
        }
        $products = self::eligible($establishmentId)->whereIn('id', array_keys($picks))->get(['id', 'name', 'name_en', 'unit'])->keyBy('id');

        return collect($picks)->filter(fn ($q, $id) => $products->has($id))->take($limit)
            ->map(fn ($q, $id) => ['id' => $id, 'name' => $products[$id]->label(), 'unit' => __((string) $products[$id]->unit), 'qty' => $q])->values()->all();
    }

    /**
     * إضافات سطر في طلب المطعم (تُحفظ معه وتظهر في تذكرة المطبخ): [['id', 'name', 'unit', 'qty']]، وما ليس خامة مكوّن يُهمل
     *
     * @return array<int, array{id: int, name: string, unit: string, qty: float}>
     */
    public static function normalize(int $establishmentId, array $rows): array
    {
        $rows = array_filter($rows, fn ($r) => (int) ($r['product_id'] ?? 0) > 0 && (float) ($r['quantity'] ?? 0) > 0);
        if (! $rows) {
            return [];
        }
        $products = self::eligible($establishmentId)->whereIn('id', array_map(fn ($r) => (int) $r['product_id'], $rows))->get(['id', 'name', 'unit'])->keyBy('id');

        return array_values(array_map(fn ($r) => ['id' => (int) $r['product_id'], 'name' => $products[(int) $r['product_id']]->name, 'unit' => (string) $products[(int) $r['product_id']]->unit, 'qty' => round((float) $r['quantity'], 3)],
            array_filter($rows, fn ($r) => $products->has((int) $r['product_id']))));
    }

    /** سطر التذكرة: «مجانًا: ظرف سكر ×2، ثلج مكعبات 100 جرام» */
    public static function summary(?array $free): ?string
    {
        return $free ? __('مجانًا:').' '.implode('، ', array_map(fn ($f) => self::text($f['name'], (float) $f['qty'], __((string) $f['unit'])), $free)) : null;
    }

    /** «ظرف سكر ×2» أو «ثلج مكعبات 100 جرام» */
    public static function text(string $name, float $quantity, ?string $unit): string
    {
        $q = InvoiceView::qty($quantity);

        return in_array(mb_strtolower(trim((string) $unit)), self::COUNTED, true) ? $name.' ×'.$q : trim($name.' '.$q.' '.$unit);
    }

    /**
     * إضافات الفاتورة للطباعة والعرض، مجمّعة على السطر: [['for' => اسم الصنف أو null للفاتورة كلها، 'items' => ['ظرف سكر ×2', …]]]
     *
     * @return array<int, array{for: ?string, items: array<int, string>, after: bool}>
     */
    public static function lines(Invoice $invoice): array
    {
        if (! $invoice->exists || $invoice->kind !== 'sale') {
            return [];
        }
        $rows = $invoice->freeItems()->with('product:id,name,name_en,unit', 'item:id,name')->orderBy('id')->get();

        return $rows->groupBy(fn ($f) => (string) $f->invoice_item_id)->map(fn ($g) => [
            'for' => $g->first()->item?->name,
            'items' => $g->map(fn ($f) => self::text($f->product?->label() ?? '', (float) $f->quantity, __((string) $f->product?->unit)))->all(),
            'after' => $g->every(fn ($f) => $f->after_issue),
        ])->values()->all();
    }
}
