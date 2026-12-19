<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الجرد: البدء يأخذ لقطة من الكمية الدفترية، والعد يحفظ على دفعات، والاعتماد يرحّل الفرق
 * (المعدود − الدفتري وقت البدء) كحركة مخزون reason=count، فحركات البيع أثناء الجرد تبقى محسوبة.
 */
class StockCountService
{
    public function __construct(private StockService $stock) {}

    public function start(Location $location, array $data, User $user): StockCount
    {
        return DB::transaction(function () use ($location, $data, $user) {
            $location->loadMissing('branch');
            $open = StockCount::where('location_id', $location->id)->where('status', 'open')
                ->when(($data['scope'] ?? 'full') === 'category', fn ($q) => $q->where(fn ($w) => $w->where('scope', 'full')->orWhere('category_id', $data['category_id'] ?? 0)))
                ->when(($data['scope'] ?? 'full') === 'storage', fn ($q) => $q->where(fn ($w) => $w->where('scope', 'full')->orWhere('storage', $data['storage'] ?? '')))
                ->value('number');
            if ($open) {
                throw ValidationException::withMessages(['location_id' => __('يوجد جرد مفتوح على هذا الموقع (:open)؛ اعتمده أو ألغه أولًا.', ['open' => $open])]);
            }

            $products = Product::where('establishment_id', $location->branch->establishment_id)->where('type', 'stock')->where('is_active', true)
                ->when(($data['scope'] ?? 'full') === 'category', fn ($q) => $q->whereIn('category_id', Category::subtree((int) $data['category_id'])))
                // ظروف التخزين (TAS-2887): «عادي» = غير المحدد
                ->when(($data['scope'] ?? 'full') === 'storage', fn ($q) => ($data['storage'] ?? '') === 'ambient' ? $q->where(fn ($w) => $w->whereNull('storage')->orWhere('storage', 'ambient')) : $q->where('storage', $data['storage'] ?? ''))
                ->orderBy('name')->get(['id', 'cost']);
            if ($products->isEmpty()) {
                throw ValidationException::withMessages([($data['scope'] ?? 'full') === 'storage' ? 'storage' : 'category_id' => __('لا توجد أصناف مخزنية في النطاق المختار.')]);
            }
            $levels = DB::table('stock_levels')->where('location_id', $location->id)->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id');

            $count = StockCount::create([
                'establishment_id' => $location->branch->establishment_id,
                'branch_id' => $location->branch_id,
                'location_id' => $location->id,
                'number' => DocumentNumber::next($location->branch->establishment_id, $location->branch_id, 'stock_count', $location->branch->code),
                'status' => 'open',
                'scope' => $data['scope'] ?? 'full',
                'category_id' => ($data['scope'] ?? 'full') === 'category' ? $data['category_id'] : null,
                'storage' => ($data['scope'] ?? 'full') === 'storage' ? $data['storage'] : null,
                'blind' => (bool) ($data['blind'] ?? false),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $count->items()->createMany($products->map(fn ($p) => [
                'product_id' => $p->id,
                'system_quantity' => (float) ($levels[$p->id] ?? 0),
                'unit_cost' => $p->cost,
            ])->all());

            return $count;
        });
    }

    /** حفظ العد: [item_id => ['qty' => ?, 'note' => ?]]؛ الفاضي يرجّع السطر «لم يُعد» */
    public function record(StockCount $count, array $lines, User $user): int
    {
        $this->assertOpen($count);
        $items = $count->items()->whereIn('id', array_keys($lines))->get()->keyBy('id');
        $changed = 0;
        foreach ($lines as $id => $line) {
            $item = $items[$id] ?? null;
            if (! $item) {
                continue;
            }
            $qty = isset($line['qty']) && $line['qty'] !== '' ? round((float) $line['qty'], 3) : null;
            $note = trim((string) ($line['note'] ?? '')) ?: null;
            $same = ($qty === null ? $item->counted_quantity === null : $item->counted_quantity !== null && abs((float) $item->counted_quantity - $qty) < 0.0005) && $note === $item->note;
            if ($same) {
                continue;
            }
            $item->update([
                'counted_quantity' => $qty,
                'note' => $note,
                'counted_by' => $qty === null ? null : $user->id,
                'counted_at' => $qty === null ? null : now(),
            ]);
            $changed++;
        }

        return $changed;
    }

    public function approve(StockCount $count, User $user, bool $zeroUncounted = false): StockCount
    {
        return DB::transaction(function () use ($count, $user, $zeroUncounted) {
            $count = StockCount::lockForUpdate()->findOrFail($count->id);
            $this->assertOpen($count);
            $items = $count->items()->with('product')->get();
            if ($items->whereNotNull('counted_quantity')->isEmpty() && ! $zeroUncounted) {
                throw ValidationException::withMessages(['count' => __('لم يتم عد أي صنف بعد.')]);
            }

            $short = $plus = 0.0;
            foreach ($items as $item) {
                if ($item->counted_quantity === null) {
                    if (! $zeroUncounted) {
                        continue;
                    }
                    $item->counted_quantity = 0;
                }
                $variance = round((float) $item->counted_quantity - (float) $item->system_quantity, 3);
                $item->update(['counted_quantity' => $item->counted_quantity, 'variance' => $variance]);
                if (abs($variance) < 0.0005) {
                    continue;
                }
                $this->stock->move($count->location_id, $item->product, $variance, 'count', $count, $user, (float) $item->unit_cost, allowNegative: true);
                $variance < 0 ? $short += -$variance * (float) $item->unit_cost : $plus += $variance * (float) $item->unit_cost;
            }

            $count->update([
                'status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(),
                'shortage_value' => round($short, 2), 'surplus_value' => round($plus, 2),
            ]);

            return $count;
        });
    }

    public function cancel(StockCount $count, User $user): void
    {
        // بعد القفل: جرد اعتُمد في اللحظة نفسها (وتحركت كمياته) لا يصير «ملغى» (BUG-4339)
        DB::transaction(function () use ($count, $user) {
            $locked = StockCount::lockForUpdate()->findOrFail($count->id);
            $this->assertOpen($locked);
            $locked->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now()]);
        });
        $count->refresh();
    }

    /** صافي حركة كل صنف في الموقع بعد بدء الجرد (بيع/تحويل…) — للتنبيه فقط */
    public function movedSince(StockCount $count): Collection
    {
        return StockMovement::where('location_id', $count->location_id)->where('created_at', '>', $count->created_at)
            ->where(fn ($q) => $q->where('source_type', '!=', $count->getMorphClass())->orWhereNull('source_type')->orWhere('source_id', '!=', $count->id))
            ->whereIn('product_id', $count->items()->select('product_id'))
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) q')->pluck('q', 'product_id')
            ->map(fn ($q) => (float) $q)->filter(fn ($q) => abs($q) > 0.0005);
    }

    private function assertOpen(StockCount $count): void
    {
        if ($count->status !== 'open') {
            throw ValidationException::withMessages(['count' => __('الجرد :number :status ولا يمكن تعديله.', ['number' => $count->number, 'status' => __(StockCount::STATUSES[$count->status])])]);
        }
    }
}
