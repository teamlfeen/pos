<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Location;
use App\Models\ReleaseSlip;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * أوراق الفسح للفاتورة: ورقة لكل مكان صرف غير موقع الفاتورة (أو موقعها لو كان مستودعًا، أو فيه سطر يُستلم لاحقًا أو يُوصَّل)،
 * فيها الأصناف والكميات الباقية بعد المرتجع، ليستلم بها العميل البضاعة.
 */
class ReleaseSlips
{
    /**
     * @return Collection<int, array{location: Location, items: Collection<int, array{item: InvoiceItem, quantity: float}>}>
     */
    public static function for(Invoice $invoice): Collection
    {
        if ($invoice->kind !== 'sale' || $invoice->status !== 'issued') {
            return collect();
        }
        $invoice->loadMissing('items.product:id,public_id,sku', 'location.branch');
        $returned = InvoiceItem::whereIn('original_item_id', $invoice->items->pluck('id'))
            ->selectRaw('original_item_id, SUM(quantity) q')->groupBy('original_item_id')->pluck('q', 'original_item_id');
        $own = (int) $invoice->location_id;
        $ownIsWarehouse = $invoice->location?->type === 'warehouse';

        $groups = $invoice->items
            ->filter(fn ($i) => $i->product_id && ($i->needsRelease() || $ownIsWarehouse))
            ->map(fn ($i) => ['item' => $i, 'quantity' => round((float) $i->quantity - (float) ($returned[$i->id] ?? 0), 3)])
            ->filter(fn ($r) => $r['quantity'] > 0.0005)
            ->groupBy(fn ($r) => (int) ($r['item']->location_id ?: $own));
        if ($groups->isEmpty()) {
            return collect();
        }
        $locations = Location::withTrashed()->with('branch')->whereIn('id', $groups->keys())->get()->keyBy('id');

        return $groups->map(fn ($items, $id) => ['location' => $locations[$id], 'items' => $items->values()])
            ->filter(fn ($g) => $g['location'])
            ->sortBy(fn ($g) => [$g['location']->branch_id, $g['location']->id])->values();
    }

    /** يسجّل الطباعة (الرقم ثابت من أول مرة، والعدد يميّز النسخة المكررة) */
    public static function printed(Invoice $invoice, Location $location, User $user): ReleaseSlip
    {
        return DB::transaction(function () use ($invoice, $location, $user) {
            $slip = self::slip($invoice, $location);
            $slip->forceFill([
                'prints' => $slip->prints + 1,
                'first_printed_at' => $slip->first_printed_at ?? now(),
                'last_printed_at' => now(),
                'printed_by' => $user->id,
            ])->save();

            return $slip;
        });
    }

    /** الورقة برقمها الثابت (تُنشأ أول مرة تُطبع أو تُسلَّم) — داخل معاملة */
    private static function slip(Invoice $invoice, Location $location): ReleaseSlip
    {
        return ReleaseSlip::where(['invoice_id' => $invoice->id, 'location_id' => $location->id])->lockForUpdate()->first()
            ?? ReleaseSlip::create([
                'establishment_id' => $invoice->establishment_id,
                'invoice_id' => $invoice->id,
                'location_id' => $location->id,
                'number' => DocumentNumber::next($invoice->establishment_id, $location->branch_id, 'release_slip', $location->branch?->code),
            ]);
    }

    /** تسليم أصناف المكان للعميل (أو التراجع عنه بـ $delivered = false) */
    public static function deliver(Invoice $invoice, Location $location, User $user, bool $delivered = true, ?string $receivedBy = null): ReleaseSlip
    {
        return DB::transaction(function () use ($invoice, $location, $user, $delivered, $receivedBy) {
            $slip = self::slip($invoice, $location);
            $slip->forceFill($delivered
                ? ['delivered_at' => now(), 'delivered_by' => $user->id, 'received_by' => $receivedBy ?: null]
                : ['delivered_at' => null, 'delivered_by' => null, 'received_by' => null])->save();

            return $slip;
        });
    }

    /** أزرار الطباعة (نقطة البيع وصفحة الفاتورة) */
    public static function links(Invoice $invoice): array
    {
        return self::for($invoice)->map(fn ($g) => [
            'location_id' => $g['location']->id,
            'name' => $g['location']->name,
            'branch' => $g['location']->branch?->name,
            'lines' => $g['items']->count(),
            'url' => route('invoices.release-slip', [$invoice, 'location' => $g['location']->id]),
        ])->all();
    }
}
