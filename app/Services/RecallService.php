<?php

namespace App\Services;

use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductRecall;
use App\Models\ProductRecallContact;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * استدعاء المنتجات: مين اشترى القطع المتأثرة (بالدفعة أو الرقم التسلسلي أو فترة البيع، بعد خصم المرتجع)،
 * والمخزون المتأثر اللي لازم يتحجز، وإيقاف بيع الصنف لين يتقفل الاستدعاء.
 */
class RecallService
{
    public function create(array $data, int $estId, int $userId): ProductRecall
    {
        return DB::transaction(function () use ($data, $estId, $userId) {
            $recall = ProductRecall::create($data + [
                'establishment_id' => $estId, 'created_by' => $userId, 'status' => 'open',
                'number' => 'RCL-'.str_pad((string) (ProductRecall::where('establishment_id', $estId)->count() + 1), 5, '0', STR_PAD_LEFT),
            ]);
            $this->sync($recall);

            return $recall;
        });
    }

    /** الصنف ومتغيراته */
    public function productIds(ProductRecall $recall): array
    {
        return Product::withoutGlobalScopes()->where('id', $recall->product_id)->orWhere('parent_id', $recall->product_id)->pluck('id')->all();
    }

    /** سطور البيع المتأثرة: [invoice_item_id => ['item' => InvoiceItem, 'qty' => المتبقي بعد المرتجع, 'serial' => ?, 'batch' => ?]] */
    public function affected(ProductRecall $recall): Collection
    {
        $tz = config('app.display_timezone');
        $items = InvoiceItem::with('invoice:id,party_id,issued_at,number')
            ->whereIn('product_id', $this->productIds($recall))
            ->whereHas('invoice', fn ($q) => $q->where('establishment_id', $recall->establishment_id)->where('kind', 'sale')->where('status', 'issued')
                ->when($recall->sold_from, fn ($q, $d) => $q->where('issued_at', '>=', $d->copy()->startOfDay()->shiftTimezone($tz)->utc()))
                ->when($recall->sold_to, fn ($q, $d) => $q->where('issued_at', '<=', $d->copy()->endOfDay()->shiftTimezone($tz)->utc())))
            ->get();
        if ($items->isEmpty()) {
            return collect();
        }
        $returned = InvoiceItem::whereIn('original_item_id', $items->pluck('id'))
            ->whereHas('invoice', fn ($q) => $q->where('status', 'issued'))->selectRaw('original_item_id, SUM(quantity) q')->groupBy('original_item_id')->pluck('q', 'original_item_id');

        // الدفعة اللي طلعت منها كل فاتورة/صنف (من حركات المخزون)
        $batchOf = collect();
        if ($recall->batches) {
            $batchOf = DB::table('stock_movements as m')->join('stock_batch_moves as bm', 'bm.stock_movement_id', '=', 'm.id')->join('stock_batches as b', 'b.id', '=', 'bm.stock_batch_id')
                ->where('m.source_type', 'invoice')->whereIn('m.source_id', $items->pluck('invoice_id')->unique())->whereIn('m.product_id', $this->productIds($recall))
                ->whereIn('b.batch_no', $recall->batches)->get(['m.source_id', 'm.product_id', 'b.batch_no'])
                ->groupBy(fn ($r) => $r->source_id.'-'.$r->product_id)->map(fn ($g) => $g->pluck('batch_no')->unique()->join('، '));
        }
        $serials = collect($recall->serials ?? [])->map(fn ($s) => mb_strtoupper(trim($s)))->filter()->values();

        return $items->mapWithKeys(function (InvoiceItem $item) use ($returned, $batchOf, $serials, $recall) {
            $qty = (float) $item->quantity - (float) ($returned[$item->id] ?? 0);
            $batch = $batchOf[$item->invoice_id.'-'.$item->product_id] ?? null;
            $itemSerials = collect(preg_split('/\s*,\s*/', mb_strtoupper((string) $item->serial_number)))->filter();
            $hitSerials = $serials->isNotEmpty() ? $itemSerials->intersect($serials)->values() : collect();
            $match = $qty > 0.0001
                && (! $recall->batches || $batch !== null)
                && ($serials->isEmpty() || $hitSerials->isNotEmpty());

            return $match ? [$item->id => ['item' => $item, 'qty' => $serials->isNotEmpty() ? min($qty, $hitSerials->count()) : $qty,
                'serial' => ($serials->isNotEmpty() ? $hitSerials : $itemSerials)->join(', ') ?: null, 'batch' => $batch]] : [];
        });
    }

    /** يضيف العملاء الجدد المتأثرين (ويحافظ على حالة التواصل للموجودين) — يرجّع عدد الجدد */
    public function sync(ProductRecall $recall): int
    {
        $existing = $recall->contacts()->pluck('invoice_item_id')->flip();
        $new = 0;
        foreach ($this->affected($recall) as $id => $a) {
            if (isset($existing[$id])) {
                continue;
            }
            $recall->contacts()->create(['invoice_item_id' => $id, 'invoice_id' => $a['item']->invoice_id, 'party_id' => $a['item']->invoice->party_id,
                'quantity' => $a['qty'], 'serial' => $a['serial'] ? mb_substr($a['serial'], 0, 191) : null, 'batch_no' => $a['batch']]);
            $new++;
        }

        return $new;
    }

    /** المخزون المتأثر في المواقع (بالدفعة/الرقم التسلسلي لو محددين) */
    public function stock(ProductRecall $recall, iterable $branchIds): Collection
    {
        $ids = $this->productIds($recall);
        if ($recall->batches) {
            return DB::table('stock_batches as b')->join('locations as l', 'l.id', '=', 'b.location_id')->join('branches as br', 'br.id', '=', 'l.branch_id')->join('products as p', 'p.id', '=', 'b.product_id')
                ->whereIn('b.product_id', $ids)->whereIn('b.batch_no', $recall->batches)->whereIn('l.branch_id', $branchIds)->where('b.quantity', '>', 0)
                ->get(['p.name as product', 'br.name as branch', 'l.name as location', 'b.batch_no as ref', 'b.quantity']);
        }
        if ($recall->serials) {
            return DB::table('serial_numbers as s')->join('locations as l', 'l.id', '=', 's.location_id')->join('branches as br', 'br.id', '=', 'l.branch_id')->join('products as p', 'p.id', '=', 's.product_id')
                ->whereIn('s.product_id', $ids)->whereIn(DB::raw('UPPER(s.serial)'), collect($recall->serials)->map(fn ($s) => mb_strtoupper(trim($s)))->all())
                ->where('s.status', 'in_stock')->whereIn('l.branch_id', $branchIds)->get(['p.name as product', 'br.name as branch', 'l.name as location', 's.serial as ref', DB::raw('1 as quantity')]);
        }

        return DB::table('stock_levels as sl')->join('locations as l', 'l.id', '=', 'sl.location_id')->join('branches as br', 'br.id', '=', 'l.branch_id')->join('products as p', 'p.id', '=', 'sl.product_id')
            ->whereIn('sl.product_id', $ids)->whereIn('l.branch_id', $branchIds)->where('sl.quantity', '>', 0)
            ->get(['p.name as product', 'br.name as branch', 'l.name as location', DB::raw('NULL as ref'), 'sl.quantity']);
    }

    /** أصناف عليها استدعاء مفتوح يوقف البيع: [product_id => رقم الاستدعاء] */
    public static function blocking(int $estId, Collection $products): array
    {
        $ids = $products->flatMap(fn ($p) => array_filter([$p->id, $p->parent_id]))->unique();
        if ($ids->isEmpty()) {
            return [];
        }
        $open = ProductRecall::where('establishment_id', $estId)->where('status', 'open')->where('block_sales', true)
            ->whereIn('product_id', $ids)->pluck('number', 'product_id');

        return $products->mapWithKeys(fn ($p) => isset($open[$p->id]) || isset($open[$p->parent_id]) ? [$p->id => $open[$p->id] ?? $open[$p->parent_id]] : [])->all();
    }

    public function message(ProductRecall $recall, ProductRecallContact $c): string
    {
        $tpl = $recall->message ?: self::defaultMessage();

        return strtr($tpl, [
            '{name}' => $c->party?->name ?? 'عميلنا العزيز', '{product}' => $recall->product->name,
            '{invoice}' => $c->invoice->number, '{action}' => ProductRecall::ACTIONS[$recall->action] ?? '',
            '{store}' => $recall->product->establishment?->name ?? '',
        ]);
    }

    public static function defaultMessage(): string
    {
        return "السلام عليكم {name}،\nنود إبلاغكم باستدعاء المنتج «{product}» المشترى بالفاتورة {invoice} لوجود عيب مصنعي محتمل. نرجو التوقف عن استخدامه ومراجعتنا لـ{action} بدون أي تكلفة.\nنعتذر عن الإزعاج — {store}";
    }

    public function whatsappUrl(ProductRecall $recall, ProductRecallContact $c): ?string
    {
        $n = preg_replace('/\D/', '', (string) $c->party?->phone);
        if ($n === '') {
            return null;
        }

        return 'https://wa.me/'.(str_starts_with($n, '05') ? '966'.substr($n, 1) : $n).'?text='.rawurlencode($this->message($recall, $c));
    }
}
