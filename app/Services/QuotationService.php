<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\Quotation;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * دورة عرض السعر: مسودة → مرسل → مقبول (من الموظف أو من رابط العميل) → أمر بيع (يحجز الكمية) → فاتورة.
 * الأسعار تُحسب بنفس قواعد نقطة البيع، وتتثبت في العرض حتى الفوترة.
 */
class QuotationService
{
    public function __construct(private readonly SaleService $sales) {}

    private function today(): string
    {
        return now(config('app.display_timezone'))->toDateString();
    }

    /** معاينة الأسطر بدون حفظ (للمحرر) */
    public function preview(Branch $branch, array $items): array
    {
        $branch->loadMissing('establishment');
        $lines = $this->sales->priceLines($branch->establishment, $this->inputItems($items), $branch->id);

        return [
            'lines' => array_map(fn ($l) => [
                'product_id' => $l['product_id'], 'unit_price' => $l['unit_price'], 'list_price' => round($l['list_price'], 4),
                'discount' => $l['discount'], 'promotion_name' => $l['promotion_name'], 'promotion_discount' => $l['promotion_discount'],
                'vat_rate' => $l['vat_rate'], 'vat' => $l['vat'], 'line_total' => $l['line_total'],
            ], $lines),
            'totals' => $this->totals($lines),
        ];
    }

    public function save(?Quotation $q, array $d, User $user): Quotation
    {
        if ($q && ! $q->isEditable()) {
            throw ValidationException::withMessages(['quotation' => 'العرض '.Quotation::STATUSES[$q->status].' — ما يتعدل. انسخه لعرض جديد.']);
        }
        $branch = Branch::with('establishment')->where('establishment_id', $user->establishment_id)->findOrFail($q?->branch_id ?? $d['branch_id']);
        if (! $user->canAccessBranch($branch->id)) {
            throw ValidationException::withMessages(['branch_id' => 'ما عندك صلاحية على هذا الفرع.']);
        }
        $party = ! empty($d['party_id']) ? Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->find($d['party_id']) : null;
        if (! $party && empty($d['buyer_name'])) {
            throw ValidationException::withMessages(['party_id' => 'اختر العميل أو اكتب اسمه.']);
        }
        $location = ! empty($d['location_id']) ? Location::where('branch_id', $branch->id)->find($d['location_id']) : null;
        $location ??= Location::where('branch_id', $branch->id)->where('is_active', true)->orderByRaw("CASE WHEN type = 'warehouse' THEN 0 ELSE 1 END")->orderBy('id')->first();
        $lines = $this->sales->priceLines($branch->establishment, $this->inputItems($d['items'] ?? []), $branch->id);

        return DB::transaction(function () use ($q, $d, $user, $branch, $party, $location, $lines) {
            $fields = [
                'party_id' => $party?->id,
                'buyer_name' => $party ? $party->name : trim((string) $d['buyer_name']),
                'buyer_phone' => $party ? $party->phone : ($d['buyer_phone'] ?? null),
                'location_id' => $location?->id,
                'valid_until' => $d['valid_until'] ?? null,
                'delivery_on' => $d['delivery_on'] ?? null,
                'notes' => $d['notes'] ?? null,
                'terms' => $d['terms'] ?? null,
                ...$this->totals($lines),
            ];
            if (! $q) {
                $q = Quotation::create([
                    'establishment_id' => $user->establishment_id, 'branch_id' => $branch->id, 'user_id' => $user->id,
                    'number' => DocumentNumber::next($user->establishment_id, $branch->id, 'quotation', $branch->code),
                    'issued_on' => $this->today(), 'status' => 'draft', 'source_id' => $d['source_id'] ?? null, ...$fields,
                ]);
            } else {
                $q->update($fields);
                $q->items()->delete();
            }
            foreach (array_values($lines) as $i => $l) {
                $q->items()->create([
                    'product_id' => $l['product_id'], 'product_unit_id' => $l['product_unit_id'], 'name' => $l['name'],
                    'unit_name' => $l['unit_name'], 'unit_factor' => $l['unit_factor'], 'quantity' => $l['quantity'],
                    'list_price' => round($l['list_price'], 4), 'price_locked' => $l['price_locked'], 'unit_price' => $l['unit_price'],
                    'discount' => round($l['discount'] - $l['promotion_discount'], 2),
                    'promotion_id' => $l['promotion_id'], 'promotion_name' => $l['promotion_name'], 'promotion_discount' => $l['promotion_discount'],
                    'vat_rate' => $l['vat_rate'], 'vat' => $l['vat'], 'net' => $l['net'], 'line_total' => $l['line_total'],
                    'description' => isset($d['items'][$i]['description']) ? (mb_substr(trim((string) $d['items'][$i]['description']), 0, 500) ?: null) : null,
                    'sort' => $i,
                ]);
            }

            return $q->load('items');
        });
    }

    public function markSent(Quotation $q): Quotation
    {
        if (! in_array($q->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['quotation' => 'العرض '.Quotation::STATUSES[$q->status].'.']);
        }
        $q->update(['status' => 'sent', 'sent_at' => $q->sent_at ?? now()]);

        return $q;
    }

    public function accept(Quotation $q, string $via = 'staff'): Quotation
    {
        if (! in_array($q->status, ['draft', 'sent'], true) || ($via === 'link' && ! $q->canRespond())) {
            throw ValidationException::withMessages(['quotation' => 'العرض ما يقبل الموافقة الآن.']);
        }
        if ($q->isExpired()) {
            throw ValidationException::withMessages(['quotation' => 'انتهت صلاحية العرض — مدّد التاريخ أو انسخه لعرض جديد.']);
        }
        $q->update(['status' => 'accepted', 'accepted_at' => now(), 'accepted_via' => $via]);

        return $q;
    }

    public function reject(Quotation $q, ?string $reason, string $via = 'staff'): Quotation
    {
        if (! in_array($q->status, Quotation::OPEN, true) || ($via === 'link' && ! $q->canRespond())) {
            throw ValidationException::withMessages(['quotation' => 'العرض ما يقبل الرفض الآن.']);
        }
        $q->update(['status' => 'rejected', 'close_reason' => $reason ? mb_substr($reason, 0, 255) : null, 'closed_at' => now()]);

        return $q;
    }

    /** تأكيد العرض أمر بيع: رقم SO وحجز الكمية من المستودع */
    public function confirm(Quotation $q, User $user, ?string $deliveryOn = null): Quotation
    {
        return DB::transaction(function () use ($q, $user, $deliveryOn) {
            $q = Quotation::with('items.product', 'branch.establishment')->lockForUpdate()->findOrFail($q->id);
            if (! in_array($q->status, Quotation::OPEN, true)) {
                throw ValidationException::withMessages(['quotation' => 'العرض '.Quotation::STATUSES[$q->status].'.']);
            }
            if ($q->isExpired()) {
                throw ValidationException::withMessages(['quotation' => 'انتهت صلاحية العرض — مدّد التاريخ قبل التأكيد.']);
            }
            if (! $q->location_id) {
                throw ValidationException::withMessages(['location_id' => 'حدد المستودع اللي يُحجز منه.']);
            }
            $this->assertStock($q);
            $q->update([
                'status' => 'ordered', 'ordered_at' => now(), 'ordered_by' => $user->id, 'delivery_on' => $deliveryOn ?? $q->delivery_on,
                'accepted_at' => $q->accepted_at ?? now(), 'accepted_via' => $q->accepted_via ?? 'staff',
                'order_number' => $q->order_number ?? DocumentNumber::next($q->establishment_id, $q->branch_id, 'sales_order', $q->branch->code),
            ]);

            return $q;
        });
    }

    /** يتحقق إن المتاح (الرصيد − حجوزات غيره) يكفي الأمر */
    private function assertStock(Quotation $q): void
    {
        if ((bool) ($q->branch->establishment->settings['allow_negative_stock'] ?? false)) {
            return;
        }
        $items = $q->items->filter(fn ($i) => $i->product?->isStocked());
        if ($items->isEmpty()) {
            return;
        }
        $avail = Reservations::available($q->location_id, $items->pluck('product_id')->unique()->values()->all(), $q->id);
        foreach ($items->groupBy('product_id') as $pid => $rows) {
            $need = $rows->sum(fn ($i) => $i->baseQuantity());
            if ($need - $avail[$pid]['available'] > 0.0001) {
                $a = $avail[$pid];
                throw ValidationException::withMessages(['items' => "«{$rows->first()->name}»: المطلوب ".Reservations::fmt($need).' والمتاح '.Reservations::fmt(max(0, $a['available']))
                    .' (الرصيد '.Reservations::fmt($a['on_hand']).($a['reserved'] > 0 ? '، محجوز '.Reservations::fmt($a['reserved']).' لأوامر أخرى' : '').').']);
            }
        }
    }

    /** إصدار الفاتورة من العرض/الأمر بالأسعار المثبتة، وعربون الأمر يُخصم أولاً */
    public function invoice(Quotation $q, CashRegister $register, array $payments, User $user, string $type = 'simplified'): Invoice
    {
        return DB::transaction(function () use ($q, $register, $payments, $user, $type) {
            $q = Quotation::with('items')->lockForUpdate()->findOrFail($q->id);
            if (! in_array($q->status, ['accepted', 'ordered'], true)) {
                throw ValidationException::withMessages(['quotation' => 'أكّد العرض (قبول أو أمر بيع) قبل الفوترة.']);
            }
            if ($register->branch_id !== $q->branch_id) {
                throw ValidationException::withMessages(['cash_register_id' => 'اختر صندوقاً من فرع العرض.']);
            }
            $items = $q->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity,
                'price' => (float) $i->list_price, 'discount' => (float) $i->discount,
                'locked_promotion' => $i->promotion_id ? ['id' => $i->promotion_id, 'name' => $i->promotion_name, 'discount' => (float) $i->promotion_discount] : null,
            ])->all();
            $invoice = $this->sales->create($register, [
                'party_id' => $q->party_id,
                'buyer_name' => $q->party_id ? null : $q->buyer_name,
                'type' => $type,
                'items' => $items,
                'payments' => $payments,
                'notes' => trim(($q->order_number ? 'أمر بيع '.$q->order_number : 'عرض سعر '.$q->number).($q->notes ? ' — '.$q->notes : '')),
                'location_id' => $q->location_id ?? $register->location_id,
            ], $user, ['quotation_id' => $q->id]);
            $q->update(['status' => 'invoiced', 'invoice_id' => $invoice->id, 'closed_at' => now()]);

            return $invoice;
        });
    }

    /** إلغاء العرض أو أمر البيع: يفك الحجز (العربون المرتبط يبقى للعميل ويُرد أو يُستخدم) */
    public function cancel(Quotation $q, ?string $reason): Quotation
    {
        if (in_array($q->status, ['invoiced', 'cancelled'], true)) {
            throw ValidationException::withMessages(['quotation' => 'العرض '.Quotation::STATUSES[$q->status].'.']);
        }
        $q->update(['status' => 'cancelled', 'close_reason' => $reason ? mb_substr($reason, 0, 255) : null, 'closed_at' => now()]);

        return $q;
    }

    /** نسخة جديدة (مسودة) بأسعار اليوم */
    public function duplicate(Quotation $q, User $user): Quotation
    {
        $q->loadMissing('items');

        return $this->save(null, [
            'branch_id' => $q->branch_id, 'party_id' => $q->party_id, 'buyer_name' => $q->buyer_name, 'buyer_phone' => $q->buyer_phone,
            'location_id' => $q->location_id, 'notes' => $q->notes, 'terms' => $q->terms, 'source_id' => $q->id,
            'valid_until' => $q->valid_until ? now(config('app.display_timezone'))->addDays(max(1, $q->issued_on->diffInDays($q->valid_until)))->toDateString() : null,
            'items' => $q->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity,
                'price' => $i->price_locked ? (float) $i->list_price : null, 'discount' => (float) $i->discount, 'description' => $i->description,
            ])->all(),
        ], $user);
    }

    /** مدخلات المحرر → مدخلات التسعير (السعر يُرسل فقط لو عدّله الموظف) */
    private function inputItems(array $items): array
    {
        return array_values(array_map(fn ($i) => [
            'product_id' => (int) ($i['product_id'] ?? 0),
            'unit_id' => ! empty($i['unit_id']) ? (int) $i['unit_id'] : null,
            'quantity' => (float) ($i['quantity'] ?? 0),
            'price' => isset($i['price']) && $i['price'] !== '' && $i['price'] !== null ? (float) $i['price'] : null,
            'discount' => (float) ($i['discount'] ?? 0),
        ], array_filter($items, fn ($i) => ! empty($i['product_id']))));
    }

    private function totals(array $lines): array
    {
        return [
            'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
            'discount' => round(array_sum(array_column($lines, 'discount')), 2),
            'vat' => round(array_sum(array_column($lines, 'vat')), 2),
            'total' => round(array_sum(array_column($lines, 'line_total')), 2),
        ];
    }
}
