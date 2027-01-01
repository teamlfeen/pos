<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductRecall;
use App\Models\ProductRecallContact;
use App\Models\SerialNumber;
use App\Models\User;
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

    /**
     * سطور البيع المتأثرة: [invoice_item_id => ['item' => InvoiceItem, 'qty' => المتبقي بعد المرتجع, 'serial' => ?, 'batch' => ?]]
     * الصنف المرقم: القطع نفسها المباعة على الفاتورة (serial_numbers: الرقم ودفعته، والمرتجع يفك ربط القطعة بالفاتورة)،
     * وغيره: دفعة الخروج من حركات المخزون، ثم الرقم المكتوب على سطر الفاتورة.
     */
    public function affected(ProductRecall $recall): Collection
    {
        $tz = config('app.display_timezone');
        $ids = $this->productIds($recall);
        $items = InvoiceItem::with('invoice:id,public_id,party_id,issued_at,number')
            ->whereIn('product_id', $ids)
            ->whereHas('invoice', fn ($q) => $q->where('establishment_id', $recall->establishment_id)->where('kind', 'sale')->where('status', 'issued')
                ->when($recall->sold_from, fn ($q, $d) => $q->where('issued_at', '>=', $d->copy()->startOfDay()->shiftTimezone($tz)->tz(config('app.timezone'))))
                ->when($recall->sold_to, fn ($q, $d) => $q->where('issued_at', '<=', $d->copy()->endOfDay()->shiftTimezone($tz)->tz(config('app.timezone')))))
            ->get();
        if ($items->isEmpty()) {
            return collect();
        }
        $returned = InvoiceItem::whereIn('original_item_id', $items->pluck('id'))
            ->whereHas('invoice', fn ($q) => $q->where('status', 'issued'))->selectRaw('original_item_id, SUM(quantity) q')->groupBy('original_item_id')->pluck('q', 'original_item_id');
        $up = fn ($list) => collect($list ?? [])->map(fn ($x) => mb_strtoupper(trim((string) $x)))->filter()->unique()->values();
        $batches = $up($recall->batches);
        $serials = $up($recall->serials);
        $invoiceIds = $items->pluck('invoice_id')->unique();

        // الدفعة اللي طلعت منها كل فاتورة/صنف (من حركات المخزون)
        $batchOf = collect();
        if ($batches->isNotEmpty()) {
            $batchOf = DB::table('stock_movements as m')->join('stock_batch_moves as bm', 'bm.stock_movement_id', '=', 'm.id')->join('stock_batches as b', 'b.id', '=', 'bm.stock_batch_id')
                ->where('m.source_type', 'invoice')->whereIn('m.source_id', $invoiceIds)->whereIn('m.product_id', $ids)
                ->whereIn(DB::raw('UPPER(b.batch_no)'), $batches->all())->get(['m.source_id', 'm.product_id', 'b.batch_no'])
                ->groupBy(fn ($r) => $r->source_id.'-'.$r->product_id)->map(fn ($g) => $g->pluck('batch_no')->unique()->join('، '));
        }
        // القطع المرقمة اللي لسه مباعة على هذه الفواتير
        $pieces = SerialNumber::whereIn('product_id', $ids)->where('status', 'sold')->whereIn('invoice_id', $invoiceIds)
            ->orderBy('id')->get(['invoice_id', 'product_id', 'serial', 'batch_no'])->groupBy(fn ($s) => $s->invoice_id.'-'.$s->product_id);

        return $items->mapWithKeys(function (InvoiceItem $item) use ($returned, $batchOf, $pieces, $batches, $serials, $up) {
            $qty = (float) $item->quantity - (float) ($returned[$item->id] ?? 0);
            if ($qty <= 0.0001) {
                return [];
            }
            $key = $item->invoice_id.'-'.$item->product_id;
            $batch = $batchOf[$key] ?? null;
            $own = $pieces[$key] ?? collect();
            $lineSerials = $up($item->serials ?: preg_split('/\s*,\s*/', (string) $item->serial_number));
            if ($own->isNotEmpty() && $lineSerials->isNotEmpty()) {
                $own = $own->filter(fn ($s) => $lineSerials->contains(mb_strtoupper($s->serial))); // نفس الصنف بأكثر من سطر في الفاتورة
            }
            if ($own->isNotEmpty()) {
                $hit = $own->filter(fn ($s) => ($batches->isEmpty() || $batches->contains(mb_strtoupper((string) $s->batch_no)) || ($s->batch_no === null && $batch !== null))
                    && ($serials->isEmpty() || $serials->contains(mb_strtoupper($s->serial))))->values();
                if ($hit->isEmpty()) {
                    return [];
                }
                $filtered = $batches->isNotEmpty() || $serials->isNotEmpty();

                return [$item->id => ['item' => $item, 'qty' => $filtered ? min($qty, $hit->count()) : $qty, 'serial' => $hit->pluck('serial')->join(', '),
                    'batch' => $hit->pluck('batch_no')->filter()->unique()->join('، ') ?: $batch]];
            }
            $hitSerials = $serials->isNotEmpty() ? $lineSerials->intersect($serials)->values() : collect();
            $match = ($batches->isEmpty() || $batch !== null) && ($serials->isEmpty() || $hitSerials->isNotEmpty());

            return $match ? [$item->id => ['item' => $item, 'qty' => $serials->isNotEmpty() ? min($qty, $hitSerials->count()) : $qty,
                'serial' => ($serials->isNotEmpty() ? $hitSerials : $lineSerials)->join(', ') ?: null, 'batch' => $batch]] : [];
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

    /**
     * بعد إصدار مرتجع: كل عميل متأثر في استدعاء مفتوح أُرجعت قطعته بهذا الإشعار يصبح «أرجع القطعة»
     * ويُربط بإشعار الدائن (الحالة «تمت المعالجة» لا تُغيَّر). يرجّع عدد السجلات المحدّثة.
     */
    public function markReturned(Invoice $note, ?User $user = null): int
    {
        $itemIds = $note->items->pluck('original_item_id')->filter()->all();
        if (! $itemIds) {
            return 0;
        }

        return ProductRecallContact::whereIn('invoice_item_id', $itemIds)->whereIn('status', ['pending', 'contacted', 'unreachable'])
            ->whereHas('recall', fn ($q) => $q->where('establishment_id', $note->establishment_id)->where('status', 'open'))
            ->get()->each(fn ($c) => $c->update(['status' => 'returned', 'credit_note_id' => $note->id, 'contacted_at' => $c->contacted_at ?? now(),
                'note' => $c->note ?: 'مرتجع '.$note->number, 'updated_by' => $user?->id ?? $c->updated_by]))->count();
    }

    /** المخزون المتأثر في المواقع (بالدفعة/الرقم التسلسلي لو محددين) */
    public function stock(ProductRecall $recall, iterable $branchIds): Collection
    {
        $ids = $this->productIds($recall);
        $up = fn ($list) => collect($list ?? [])->map(fn ($x) => mb_strtoupper(trim((string) $x)))->filter()->unique()->values()->all();
        $pieces = fn () => DB::table('serial_numbers as s')->join('locations as l', 'l.id', '=', 's.location_id')->join('branches as br', 'br.id', '=', 'l.branch_id')->join('products as p', 'p.id', '=', 's.product_id')
            ->whereIn('s.product_id', $ids)->where('s.status', 'in_stock')->whereIn('l.branch_id', $branchIds)->orderBy('br.name')->orderBy('s.serial');
        $cols = ['p.name as product', 'br.name as branch', 'l.name as location', 's.serial as ref', 's.batch_no', DB::raw('1 as quantity')];
        if ($recall->serials) {
            return $pieces()->whereIn(DB::raw('UPPER(s.serial)'), $up($recall->serials))
                ->when($recall->batches, fn ($q) => $q->whereIn(DB::raw('UPPER(s.batch_no)'), $up($recall->batches)))->get($cols);
        }
        if ($recall->batches) {
            // دفعات الأصناف المتتبعة بالدفعة، والقطع المرقمة اللي دفعتها مسجلة (لصنف ما يتتبع الدفعات)
            return DB::table('stock_batches as b')->join('locations as l', 'l.id', '=', 'b.location_id')->join('branches as br', 'br.id', '=', 'l.branch_id')->join('products as p', 'p.id', '=', 'b.product_id')
                ->whereIn('b.product_id', $ids)->whereIn(DB::raw('UPPER(b.batch_no)'), $up($recall->batches))->whereIn('l.branch_id', $branchIds)->where('b.quantity', '>', 0)
                ->get(['p.name as product', 'br.name as branch', 'l.name as location', 'b.batch_no as ref', 'b.batch_no', 'b.quantity'])
                ->concat($pieces()->where('p.track_batches', false)->whereIn(DB::raw('UPPER(s.batch_no)'), $up($recall->batches))->get($cols));
        }

        return DB::table('stock_levels as sl')->join('locations as l', 'l.id', '=', 'sl.location_id')->join('branches as br', 'br.id', '=', 'l.branch_id')->join('products as p', 'p.id', '=', 'sl.product_id')
            ->whereIn('sl.product_id', $ids)->whereIn('l.branch_id', $branchIds)->where('sl.quantity', '>', 0)
            ->get(['p.name as product', 'br.name as branch', 'l.name as location', DB::raw('NULL as ref'), DB::raw('NULL as batch_no'), 'sl.quantity']);
    }

    /**
     * التتبع المسجل للصنف (لنافذة الاستدعاء): دفعاته بالكميات المباعة والمتوفرة، والقطع المرقمة المباعة لمين.
     * كمية الدفعة المباعة = صافي خروج البيع منها (بعد المرتجع).
     */
    public function tracking(Product $product): array
    {
        $ids = Product::withoutGlobalScopes()->where('id', $product->id)->orWhere('parent_id', $product->id)->pluck('id');
        $tracked = Product::withoutGlobalScopes()->whereIn('id', $ids);
        $batches = collect();
        if ((clone $tracked)->where('track_batches', true)->exists()) {
            $sold = DB::table('stock_batch_moves as bm')->join('stock_movements as m', 'm.id', '=', 'bm.stock_movement_id')->join('stock_batches as b', 'b.id', '=', 'bm.stock_batch_id')
                ->whereIn('b.product_id', $ids)->whereIn('m.reason', ['sale', 'sale_return'])->groupBy('b.batch_no')->selectRaw('b.batch_no, -SUM(bm.quantity) q')->pluck('q', 'batch_no');
            $batches = DB::table('stock_batches')->whereIn('product_id', $ids)->groupBy('batch_no')
                ->selectRaw('batch_no, SUM(quantity) on_hand, MIN(expires_on) expires_on, MIN(received_on) received_on')->orderBy('received_on')->get()
                ->map(fn ($b) => ['no' => $b->batch_no, 'on_hand' => (float) $b->on_hand, 'sold' => max(0, (float) ($sold[$b->batch_no] ?? 0)), 'expires_on' => $b->expires_on]);
        }
        $serialsTracked = (clone $tracked)->where('track_serials', true)->exists();
        if ($serialsTracked) {
            $known = $batches->pluck('no')->map(fn ($n) => mb_strtoupper($n));
            $batches = $batches->concat(SerialNumber::whereIn('product_id', $ids)->whereNotNull('batch_no')->groupBy('batch_no')
                ->selectRaw("batch_no, SUM(CASE WHEN status = 'in_stock' THEN 1 ELSE 0 END) on_hand, SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END) sold, MIN(received_on) received_on")
                ->orderBy('received_on')->get()->reject(fn ($b) => $known->contains(mb_strtoupper($b->batch_no)))
                ->map(fn ($b) => ['no' => $b->batch_no, 'on_hand' => (float) $b->on_hand, 'sold' => (float) $b->sold, 'expires_on' => null]));
        }
        $sold = $serialsTracked ? SerialNumber::with('customer:id,public_id,name', 'invoice:id,public_id,number')->whereIn('product_id', $ids)->where('status', 'sold')
            ->latest('sold_at')->limit(500)->get()->map(fn ($s) => ['serial' => $s->serial, 'batch' => $s->batch_no, 'party' => $s->customer?->name, 'invoice' => $s->invoice?->number,
                'sold_on' => $s->sold_at?->timezone(config('app.display_timezone'))->toDateString()]) : collect();

        return [
            'track_batches' => (clone $tracked)->where('track_batches', true)->exists(), 'track_serials' => $serialsTracked,
            'batches' => $batches->values(), 'serials' => $sold->values(),
            'serials_total' => $serialsTracked ? SerialNumber::whereIn('product_id', $ids)->where('status', 'sold')->count() : 0,
        ];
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
            '{store}' => $recall->product->establishment?->displayBrand() ?? '',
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
