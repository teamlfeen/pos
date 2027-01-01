<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\TransferRequest;
use App\Models\User;
use App\Models\WalletPass;
use App\Notifications\StaffUpdate;
use App\Support\BranchBrand;
use App\Support\DocumentNumber;
use App\Wallet\CardDesign;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * طلب شراء داخلي: أي موظف بصلاحية request-purchase يطلب أصناف لموقع في فرعه (من الويب أو التطبيق)،
 * مسؤول المشتريات يعتمد (ويقدر يقلّل الكميات) أو يرفض، ثم يجمع طلبات معتمدة لنفس الموقع في أمر شراء واحد.
 */
class PurchaseRequestService
{
    /**
     * $d: location_id, priority, needed_by, notes, items[{product_id, unit_id, quantity, note}]
     * والطلب المسبق من نقطة البيع (TAS-3661): reason (restock|customer)، وcash_register_id، وللعميل party_id أو customer_name وcustomer_phone
     */
    public function submit(array $d, User $user, string $source = 'web'): PurchaseRequest
    {
        $location = Location::with('branch')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->find($d['location_id'] ?? 0)
            ?? throw ValidationException::withMessages(['location_id' => __('الموقع غير متاح لك.')]);
        $lines = $this->lines($user->establishment_id, $d['items'] ?? []);
        $customer = $this->customer($d, $user);

        return DB::transaction(function () use ($d, $user, $location, $lines, $source, $customer) {
            $req = PurchaseRequest::create([
                'establishment_id' => $user->establishment_id, 'branch_id' => $location->branch_id, 'location_id' => $location->id,
                'number' => DocumentNumber::next($user->establishment_id, $location->branch_id, 'purchase_request', $location->branch->code),
                'status' => 'pending', 'priority' => ($d['priority'] ?? 'normal') === 'urgent' ? 'urgent' : 'normal',
                'needed_by' => $d['needed_by'] ?? null, 'notes' => $d['notes'] ?? null, 'source' => $source, 'requested_by' => $user->id,
                'cash_register_id' => $d['cash_register_id'] ?? null,
            ] + $customer);
            foreach ($lines as $i => $l) {
                $req->items()->create($l + ['sort' => $i]);
            }
            // «من فرع فيه الكمية تلقائيًا» في سياسة التاجر: طلب تحويل فورًا، وإلا يبقى لمسؤول المشتريات
            if (($d['route'] ?? null) === 'branch_first' && ($from = $this->sourceFor($req->load('items')))) {
                $this->sendToBranch($req, $from, $user);
            }

            return $req->load('items');
        });
    }

    /** سبب الطلب وبيانات العميل: العميل المختار في الفاتورة، أو اسم وجوال يكتبهما الكاشير (الجوال لإبلاغه عند الوصول) */
    private function customer(array $d, User $user): array
    {
        if (($d['reason'] ?? 'restock') !== 'customer') {
            return ['reason' => 'restock'];
        }
        $party = ! empty($d['party_id']) ? Party::where('establishment_id', $user->establishment_id)->find($d['party_id']) : null;
        $name = trim((string) ($d['customer_name'] ?? '')) ?: $party?->name;
        $raw = trim((string) ($d['customer_phone'] ?? '')) ?: (string) $party?->phone;
        $phone = $raw !== '' ? (OnlineOrderService::phone($raw) ?? '') : '';
        if (! $name) {
            throw ValidationException::withMessages(['customer_name' => __('اكتب اسم العميل أو اختره في الفاتورة.')]);
        }
        if ($phone === '') {
            throw ValidationException::withMessages(['customer_phone' => __('اكتب جوال العميل لنبلغه عند وصول الصنف.')]);
        }

        // العميل يُربط بسجله (الموجود بالجوال، وإلا جديد) ليُقبض عربونه عليه ويُخصم عند الاستلام في نقطة البيع
        $party ??= Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->where('phone', $phone)->orderBy('id')->first()
            ?? Party::create(['establishment_id' => $user->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => mb_substr($name, 0, 120), 'phone' => $phone, 'notes' => __('من طلب مسبق في نقطة البيع')]);

        return ['reason' => 'customer', 'party_id' => $party->id, 'customer_name' => mb_substr($name, 0, 120), 'customer_phone' => mb_substr($phone, 0, 20)];
    }

    private function lines(int $estId, array $items): array
    {
        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        if (! $items) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        $products = Product::with('units')->where('establishment_id', $estId)->where('type', 'stock')
            ->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $out = [];
        foreach ($items as $row) {
            $p = $products[(int) $row['product_id']] ?? throw ValidationException::withMessages(['items' => __('صنف غير صالح للشراء.')]);
            $unit = ! empty($row['unit_id']) ? ($p->units->firstWhere('id', (int) $row['unit_id']) ?? throw ValidationException::withMessages(['items' => __('وحدة غير صالحة لـ «:name».', ['name' => $p->name])])) : null;
            $out[] = [
                'product_id' => $p->id, 'product_unit_id' => $unit?->id, 'unit_name' => $unit?->name ?? Product::unitLabel($p->unit),
                'unit_factor' => $unit ? (float) $unit->factor : 1, 'quantity' => round((float) $row['quantity'], 3),
                'note' => isset($row['note']) ? mb_substr((string) $row['note'], 0, 300) : null,
            ];
        }

        return $out;
    }

    /** $quantities [item_id => الكمية المعتمدة] اختياري؛ الصفر يشيل السطر من الطلب للمورد */
    public function approve(PurchaseRequest $req, User $user, array $quantities = [], ?string $note = null): PurchaseRequest
    {
        return DB::transaction(function () use ($req, $user, $quantities, $note) {
            $req = $this->locked($req, ['pending']);
            foreach ($req->items as $i) {
                if (array_key_exists($i->id, $quantities) && $quantities[$i->id] !== null && $quantities[$i->id] !== '') {
                    $q = round(max(0, (float) $quantities[$i->id]), 3);
                    $i->update(['approved_quantity' => min($q, $i->quantity) === $i->quantity ? null : $q]);
                }
            }
            if ($req->items->every(fn ($i) => $i->fresh()->finalQuantity() <= 0)) {
                throw ValidationException::withMessages(['quantities' => __('لا يمكن اعتماد طلب كل كمياته صفر — ارفضه بدلًا من ذلك.')]);
            }
            $req->update(['status' => 'approved', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
            $reduced = $req->items->contains(fn ($i) => $i->fresh()->approved_quantity !== null);
            StaffUpdate::send($req->requester, $user, new StaffUpdate('purchase_request.approved', 'اعتُمد طلب الشراء '.$req->number,
                ($reduced ? 'اعتُمد بكميات معدّلة' : 'اعتُمد بالكميات المطلوبة').' — بواسطة '.$user->name.($note ? '. '.$note : ''), 'purchase_request', $req->id, 'good'));

            return $req->fresh('items');
        });
    }

    public function reject(PurchaseRequest $req, User $user, string $note): PurchaseRequest
    {
        $req = DB::transaction(function () use ($req, $user, $note) {
            $req = $this->locked($req, ['pending', 'approved']);
            $req->update(['status' => 'rejected', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);

            return $req;
        });
        StaffUpdate::send($req->requester, $user, new StaffUpdate('purchase_request.rejected', 'رُفض طلب الشراء '.$req->number, 'السبب: '.$note.' — '.$user->name, 'purchase_request', $req->id, 'bad'));

        return $req;
    }

    /** الطالب يلغي طلبه قبل الاعتماد */
    public function cancel(PurchaseRequest $req, User $user): PurchaseRequest
    {
        abort_unless($req->requested_by === $user->id || $user->can('purchase'), 403);

        return DB::transaction(function () use ($req) {
            $req = $this->locked($req, ['pending']);
            $req->update(['status' => 'cancelled']);

            return $req;
        });
    }

    /**
     * طلبات معتمدة لنفس الموقع → أسطر محرر أمر الشراء (نفس الصنف والوحدة يتجمّع).
     *
     * @return array{location_id:int, rows:array, requests:Collection}
     */
    public function toOrder(array $ids, User $user, bool $lock = false): array
    {
        $reqs = PurchaseRequest::with('items')->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())
            ->whereIn('id', $ids)->when($lock, fn ($q) => $q->lockForUpdate())->get();
        if ($reqs->isEmpty() || $reqs->contains(fn ($r) => $r->status !== 'approved')) {
            throw ValidationException::withMessages(['requests' => __('اختر طلبات معتمدة فقط.')]);
        }
        if ($reqs->pluck('location_id')->unique()->count() > 1) {
            throw ValidationException::withMessages(['requests' => __('يجب أن تكون الطلبات لنفس الموقع لتُجمع في أمر شراء واحد.')]);
        }
        $rows = [];
        foreach ($reqs as $r) {
            foreach ($r->items as $i) {
                if ($i->finalQuantity() <= 0) {
                    continue;
                }
                $k = $i->product_id.'-'.($i->product_unit_id ?? 0);
                $rows[$k] ??= ['product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => 0, 'description' => null];
                $rows[$k]['quantity'] = round($rows[$k]['quantity'] + $i->finalQuantity(), 3);
                if ($i->note) {
                    $rows[$k]['description'] = trim(($rows[$k]['description'] ? $rows[$k]['description'].' · ' : '').$i->note);
                }
            }
        }

        return ['location_id' => $reqs->first()->location_id, 'rows' => array_values($rows), 'requests' => $reqs];
    }

    /** بعد حفظ أمر الشراء من الطلبات */
    public function markOrdered(array $ids, PurchaseOrder $po, User $user): void
    {
        // نفس التحقق على الطلبات مقفولة: أمرا شراء متزامنان من الطلب نفسه لا يُحفظان معًا
        $this->toOrder($ids, $user, true);
        PurchaseRequest::whereIn('id', $ids)->update(['status' => 'ordered', 'purchase_order_id' => $po->id]);
        foreach (PurchaseRequest::with('requester')->whereIn('id', $ids)->get() as $r) {
            StaffUpdate::send($r->requester, $user, new StaffUpdate('purchase_request.ordered', 'طلب الشراء '.$r->number.' انطلب من المورد',
                'أمر الشراء '.$po->number.' — '.$po->supplier->name.($po->expected_on ? '، التسليم المتوقع '.$po->expected_on->toDateString() : ''), 'purchase_request', $r->id, 'good'));
        }
    }

    /**
     * المواقع الأخرى التي تكفي كمياتها المتاحة (الرصيد ناقص المحجوز) كل أصناف الطلب، الأكبر كمية أولًا.
     *
     * @return Collection<int, array{location:Location, available:float}>
     */
    public function sources(PurchaseRequest $req): Collection
    {
        $need = $req->items->filter(fn ($i) => $i->finalQuantity() > 0)->groupBy('product_id')->map(fn ($g) => $g->sum(fn ($i) => $i->finalQuantity() * (float) $i->unit_factor));
        if ($need->isEmpty()) {
            return collect();
        }
        $levels = DB::table('stock_levels')->whereIn('product_id', $need->keys())->where('location_id', '!=', $req->location_id)->get(['location_id', 'product_id', 'quantity'])->groupBy('location_id');

        return Location::with('branch')->where('is_active', true)->whereIn('id', $levels->keys())
            ->whereHas('branch', fn ($b) => $b->where('establishment_id', $req->establishment_id))->get()
            ->map(function (Location $l) use ($levels, $need) {
                $held = Reservations::reserved($l->id, $need->keys()->all());
                $min = INF;
                foreach ($need as $pid => $q) {
                    $avail = (float) ($levels[$l->id]->firstWhere('product_id', $pid)?->quantity ?? 0) - (float) ($held[$pid] ?? 0);
                    if ($avail + 0.0005 < $q) {
                        return null;
                    }
                    $min = min($min, $avail);
                }

                return ['location' => $l, 'available' => round($min, 3)];
            })->filter()->sortByDesc('available')->values();
    }

    private function sourceFor(PurchaseRequest $req): ?Location
    {
        return $this->sources($req)->first()['location'] ?? null;
    }

    /** مسؤول المشتريات يوفّره من فرع آخر بدل المورد: طلب تحويل إلى موقع الطلب */
    public function toBranch(PurchaseRequest $req, int $fromLocationId, User $user): PurchaseRequest
    {
        return DB::transaction(function () use ($req, $fromLocationId, $user) {
            $req = $this->locked($req, ['pending', 'approved']);
            $from = $this->sources($req->load('items'))->firstWhere('location.id', $fromLocationId)['location']
                ?? throw ValidationException::withMessages(['from_location_id' => __('الكمية غير متاحة في هذا الموقع الآن.')]);
            $this->sendToBranch($req, $from, $user);

            return $req->fresh('transferRequest');
        });
    }

    private function sendToBranch(PurchaseRequest $req, Location $from, User $user): void
    {
        $tr = app(TransferRequestService::class)->submit([
            'from_location_id' => $from->id, 'to_location_id' => $req->location_id, 'priority' => $req->priority, 'needed_by' => $req->needed_by?->toDateString(),
            'notes' => trim(__('للطلب المسبق :number', ['number' => $req->number]).($req->forCustomer() ? ' — '.__('طلب العميل :name', ['name' => $req->customer_name]) : '').($req->notes ? '. '.$req->notes : '')),
            'items' => $req->items->filter(fn ($i) => $i->finalQuantity() > 0)->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => round($i->finalQuantity() * (float) $i->unit_factor, 3), 'note' => $i->note])->values()->all(),
        ], $user, $req->source === 'app' ? 'app' : 'web');
        $req->update(['status' => 'transfer', 'transfer_request_id' => $tr->id] + ($req->reviewed_by ? [] : ['reviewed_by' => $user->id, 'reviewed_at' => now()]));
    }

    /**
     * حالة طلب التحويل تنعكس على الطلب المسبق: الاستلام = «وصل»، والرفض أو إلغاء التحويل = يعود لمسؤول المشتريات ليوفّره من المورد أو فرع آخر.
     */
    public static function syncFromTransfers(array $transferRequestIds, string $status, ?string $note = null): void
    {
        $self = app(self::class);
        foreach (PurchaseRequest::whereIn('transfer_request_id', $transferRequestIds)->where('status', 'transfer')->lockForUpdate()->get() as $r) {
            if ($status === 'received') {
                $self->markArrived($r, null);
            } elseif (in_array($status, ['rejected', 'cancelled'], true)) {
                $r->update(['status' => 'pending', 'transfer_request_id' => null, 'reviewed_by' => null, 'reviewed_at' => null,
                    'review_note' => mb_substr(__('لم يُوفَّر من الفرع: :note', ['note' => $note ?: __(TransferRequest::STATUSES[$status])]), 0, 500)]);
            }
        }
    }

    /**
     * وصول البضاعة (TAS-3661): بعد استلام أمر الشراء تصير طلباته «وصل» حين اكتمل استلام كل أصنافها فيه،
     * فيُبلَّغ الطالب، ويُبلَّغ العميل مرة واحدة في طلب العميل. يُستدعى داخل معاملة الاستلام، والإبلاغ بعدها.
     */
    public function arrivedFromOrder(PurchaseOrder $po): void
    {
        $lines = $po->items()->get();
        $reqs = PurchaseRequest::with('items')->where('purchase_order_id', $po->id)->where('status', 'ordered')->lockForUpdate()->get();
        foreach ($reqs as $r) {
            $done = $r->items->every(fn ($i) => $i->finalQuantity() <= 0
                || $lines->where('product_id', $i->product_id)->every(fn ($l) => $l->remaining() <= 0.0005) && $lines->contains('product_id', $i->product_id));
            if ($done) {
                $this->markArrived($r, null);
            }
        }
    }

    /** «وصل» يدويًا: البضاعة وصلت بطريق آخر (تحويل من فرع، أو شراء مباشر) */
    public function arrived(PurchaseRequest $req, User $user): PurchaseRequest
    {
        return DB::transaction(function () use ($req, $user) {
            $req = $this->locked($req, ['approved', 'ordered', 'transfer']);
            $this->markArrived($req, $user);

            return $req;
        });
    }

    private function markArrived(PurchaseRequest $req, ?User $by): void
    {
        $req->update(['status' => 'received', 'arrived_at' => now()]);
        $id = $req->id;
        DB::afterCommit(function () use ($id, $by) {
            $r = PurchaseRequest::with(['requester', 'items.product', 'branch.establishment', 'party'])->find($id);
            if (! $r) {
                return;
            }
            $names = $r->items->map(fn ($i) => $i->product?->name)->filter()->implode(__('، '));
            StaffUpdate::send($r->requester, $by, new StaffUpdate('purchase_request.received', __('وصل الطلب :number', ['number' => $r->number]),
                ($r->forCustomer() ? __('طلب العميل :name (:phone): :items', ['name' => $r->customer_name, 'phone' => $r->customer_phone, 'items' => $names]) : $names), 'purchase_request', $r->id, 'good'));
            if ($r->forCustomer()) {
                $this->notifyCustomer($r);
            }
        });
    }

    /** إبلاغ العميل بوصول صنفه: على بطاقة المحفظة إن كانت مضافة، وإلا برسالة نصية من رصيد المنشأة */
    public function notifyCustomer(PurchaseRequest $r): string
    {
        $r->loadMissing(['items.product', 'branch.establishment', 'party']);
        $est = $r->branch->establishment;
        $text = __('وصل «:items» الذي طلبته من :store، وهو محجوز لك. رقم الطلب :number.', [
            'items' => $r->items->map(fn ($i) => $i->product?->name)->filter()->implode(__('، ')),
            'store' => BranchBrand::name($r->branch, $est), 'number' => $r->number,
        ]);
        $pass = $r->party_id ? WalletPass::query()->where(['kind' => 'member', 'party_id' => $r->party_id])->first() : null;
        if ($pass && ($pass->google_issued_at || $pass->devices()->exists()) && CardDesign::for($est)['notify']) {
            rescue(fn () => WalletPass::refreshFor($r->party, $text));
            $channel = 'wallet';
        } else {
            $channel = Outbox::send($est, $r->customer_phone, $text, 'preorder_ready') ? 'sms' : 'failed';
        }
        $r->forceFill(['customer_notified_at' => now(), 'notify_channel' => $channel])->save();

        return $channel;
    }

    /** العميل استلم صنفه (طلب العميل بعد وصوله) */
    public function delivered(PurchaseRequest $req, User $user): PurchaseRequest
    {
        return DB::transaction(function () use ($req) {
            $req = $this->locked($req, ['received']);
            if (! $req->forCustomer()) {
                throw ValidationException::withMessages(['request' => __('التسليم للعميل خاص بطلبات العملاء.')]);
            }
            $req->update(['status' => 'delivered', 'delivered_at' => now()]);

            return $req;
        });
    }

    /**
     * استلام الطلب المسبق في نقطة البيع (داخل معاملة الفاتورة، قبل الدفعات): يصير «سُلّم للعميل» ويرتبط بالفاتورة،
     * فيُخصم عربونه هو أولًا (PrepaymentService::consume). الطلب المختار يُفحص (العميل نفسه، وصنف منه في الفاتورة)،
     * وبلا اختيار يُربط تلقائيًا كل طلب «وصل» لعميل الفاتورة إن كانت أصنافه كلها فيها.
     *
     * @param  int[]  $productIds  أصناف الفاتورة
     */
    public function collect(Invoice $invoice, ?int $preorderId, array $productIds): void
    {
        $base = PurchaseRequest::where('establishment_id', $invoice->establishment_id)->where('reason', 'customer')->where('status', 'received');
        if ($preorderId) {
            $req = (clone $base)->whereKey($preorderId)->lockForUpdate()->first();
            if (! $req) {
                throw ValidationException::withMessages(['preorder_id' => __('الطلب المسبق غير متاح للاستلام (سُلّم أو لم يصل بعد).')]);
            }
            if (! $invoice->party_id || (int) $req->party_id !== (int) $invoice->party_id) {
                throw ValidationException::withMessages(['preorder_id' => __('الطلب المسبق :number لعميل آخر: اختر عميله في الفاتورة.', ['number' => $req->number])]);
            }
            if (! $req->items()->whereIn('product_id', $productIds)->exists()) {
                throw ValidationException::withMessages(['preorder_id' => __('أضف صنف الطلب المسبق :number إلى الفاتورة.', ['number' => $req->number])]);
            }
            $reqs = collect([$req]);
        } elseif ($invoice->party_id) {
            $reqs = (clone $base)->where('party_id', $invoice->party_id)->with('items:id,purchase_request_id,product_id')->lockForUpdate()->get()
                ->filter(fn (PurchaseRequest $r) => $r->items->isNotEmpty() && $r->items->every(fn ($i) => in_array($i->product_id, $productIds)));
        } else {
            return;
        }
        foreach ($reqs as $r) {
            $r->update(['status' => 'delivered', 'delivered_at' => now(), 'invoice_id' => $invoice->id]);
        }
    }

    /** يقفل الطلب ويفحص حالته المحفوظة، فلا تتعارض قرارات متزامنة عليه (اعتماد ورفض، أو رفض وإلغاء) */
    private function locked(PurchaseRequest $req, array $statuses): PurchaseRequest
    {
        $req = PurchaseRequest::whereKey($req->id)->lockForUpdate()->firstOrFail();
        $this->expect($req, $statuses);

        return $req;
    }

    private function expect(PurchaseRequest $req, array $statuses): void
    {
        if (! in_array($req->status, $statuses, true)) {
            throw ValidationException::withMessages(['request' => __('الطلب :status — لا يمكن تنفيذ هذا الإجراء.', ['status' => __(PurchaseRequest::STATUSES[$req->status])])]);
        }
    }
}
