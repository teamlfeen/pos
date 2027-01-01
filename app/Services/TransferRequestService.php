<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Models\User;
use App\Notifications\StaffUpdate;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * طلبات تحويل المخزون: submit من موقع الوجهة، dispatch من فرع المصدر = تحويل مرسل (StockTransferService::transfer)
 * بالكميات المصروفة، reject بسبب، cancel من الطالب قبل الصرف. الاستلام/إلغاء التحويل يحدّث الطلب (syncFromTransfer).
 */
class TransferRequestService
{
    public function __construct(private readonly StockTransferService $transfers) {}

    public function submit(array $d, User $user, string $source = 'web'): TransferRequest
    {
        $estId = $user->establishment_id;
        $scope = fn ($q) => $q->where('establishment_id', $estId);
        $to = Location::with('branch')->whereHas('branch', $scope)->whereIn('branch_id', $user->branchIds())->where('is_active', true)->find($d['to_location_id'] ?? 0)
            ?? throw ValidationException::withMessages(['to_location_id' => __('اختر موقعًا من فروعك يستلم البضاعة.')]);
        $from = Location::with('branch')->whereHas('branch', $scope)->where('is_active', true)->find($d['from_location_id'] ?? 0)
            ?? throw ValidationException::withMessages(['from_location_id' => __('اختر الموقع المطلوب منه.')]);
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['from_location_id' => __('يجب أن يختلف الموقع المطلوب منه عن موقع الاستلام.')]);
        }
        $lines = [];
        $rows = array_values(array_filter($d['items'] ?? [], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $products = Product::where('establishment_id', $estId)->where('type', 'stock')->whereIn('id', array_column($rows, 'product_id'))->pluck('id')->flip();
        foreach ($rows as $r) {
            $pid = (int) $r['product_id'];
            if (! isset($products[$pid])) {
                throw ValidationException::withMessages(['items' => __('صنف غير مخزني أو غير موجود.')]);
            }
            $lines[$pid] ??= ['product_id' => $pid, 'quantity' => 0.0, 'note' => null];
            $lines[$pid]['quantity'] = round($lines[$pid]['quantity'] + (float) $r['quantity'], 3);
            if (! empty($r['note'])) {
                $lines[$pid]['note'] = trim(($lines[$pid]['note'] ? $lines[$pid]['note'].' · ' : '').mb_substr($r['note'], 0, 300));
            }
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }

        return DB::transaction(function () use ($d, $user, $from, $to, $lines, $source, $estId) {
            $req = TransferRequest::create([
                'establishment_id' => $estId,
                'number' => DocumentNumber::next($estId, $to->branch_id, 'transfer_request', $to->branch->code),
                'from_location_id' => $from->id, 'to_location_id' => $to->id, 'from_branch_id' => $from->branch_id, 'to_branch_id' => $to->branch_id,
                'status' => 'pending', 'priority' => ($d['priority'] ?? 'normal') === 'urgent' ? 'urgent' : 'normal',
                'needed_by' => $d['needed_by'] ?? null, 'notes' => $d['notes'] ?? null, 'source' => $source, 'requested_by' => $user->id,
            ]);
            foreach (array_values($lines) as $k => $l) {
                $req->items()->create($l + ['sort' => $k]);
            }

            return $req->load('items');
        });
    }

    /** صرف الطلب: quantities [item_id => الكمية المصروفة] (الفاضي = المطلوب، صفر = بدون) */
    /** @param array<int, string[]> $serials القطع المختارة لكل سطر (item_id) — بدونها الأقدم */
    public function dispatch(TransferRequest $req, User $user, array $quantities = [], ?string $note = null, array $serials = []): StockTransfer
    {
        return DB::transaction(function () use ($req, $user, $quantities, $note, $serials) {
            // القفل يمنع صرف الطلب مرتين (نقرتان أو أمينا مخزن) أو صرفه مع رفضه أو إلغائه
            $this->lockPending($req);
            $req->load('items.product');
            $items = [];
            foreach ($req->items as $i) {
                $q = array_key_exists($i->id, $quantities) && $quantities[$i->id] !== null && $quantities[$i->id] !== ''
                    ? round(max(0, (float) $quantities[$i->id]), 3) : $i->quantity;
                $i->update(['sent_quantity' => $q]);
                if ($q > 0) {
                    $items[] = ['product_id' => $i->product_id, 'quantity' => $q, 'serials' => $serials[$i->id] ?? []];
                }
            }
            if (! $items) {
                throw ValidationException::withMessages(['quantities' => __('كل الكميات صفر — ارفض الطلب بدلًا من ذلك.')]);
            }
            $transfer = $this->transfers->transfer([
                'from_location_id' => $req->from_location_id, 'to_location_id' => $req->to_location_id, 'items' => $items,
                'notes' => trim('طلب التحويل '.$req->number.'. '.($note ?? '')),
            ], $user);
            $req->update(['status' => 'sent', 'stock_transfer_id' => $transfer->id, 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
            $less = $req->items->contains(fn ($i) => $i->sent_quantity + 0.0005 < $i->quantity);
            StaffUpdate::send($req->requester, $user, new StaffUpdate('transfer_request.sent', 'طلب التحويل '.$req->number.' في الطريق',
                'التحويل '.$transfer->number.' من '.$req->fromLocation->name.($less ? ' — بكميات أقل من المطلوب' : '').'. استلمه عند الوصول.', 'transfer_request', $req->id, 'good'));

            return $transfer;
        });
    }

    public function reject(TransferRequest $req, User $user, string $note): TransferRequest
    {
        DB::transaction(function () use ($req, $user, $note) {
            $this->lockPending($req);
            $req->update(['status' => 'rejected', 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
            PurchaseRequestService::syncFromTransfers([$req->id], 'rejected', $note);
        });
        StaffUpdate::send($req->requester, $user, new StaffUpdate('transfer_request.rejected', 'رُفض طلب التحويل '.$req->number, 'السبب: '.$note.' — '.$user->name, 'transfer_request', $req->id, 'bad'));

        return $req;
    }

    public function cancel(TransferRequest $req, User $user): TransferRequest
    {
        DB::transaction(function () use ($req) {
            $this->lockPending($req);
            $req->update(['status' => 'cancelled']);
            PurchaseRequestService::syncFromTransfers([$req->id], 'cancelled');
        });

        return $req;
    }

    /** بعد استلام التحويل أو إلغائه */
    public static function syncFromTransfer(StockTransfer $transfer): void
    {
        $status = match ($transfer->status) {
            'received' => 'received',
            'cancelled' => 'cancelled',
            default => null,
        };
        if ($status) {
            $ids = TransferRequest::where('stock_transfer_id', $transfer->id)->where('status', 'sent')->pluck('id')->all();
            TransferRequest::whereIn('id', $ids)
                ->update(['status' => $status] + ($status === 'cancelled' ? ['review_note' => 'أُلغي التحويل '.$transfer->number.' قبل الاستلام'] : []));
            // الطلب المسبق المرتبط (TAS-3661): وصل، أو يعود لمسؤول المشتريات
            PurchaseRequestService::syncFromTransfers($ids, $status, $status === 'cancelled' ? __('أُلغي التحويل :number قبل الاستلام', ['number' => $transfer->number]) : null);
        }
    }

    /** يقفل صف الطلب ويحدّث حالته منه، ثم يشترط أنه ما زال معلّقًا */
    private function lockPending(TransferRequest $req): void
    {
        $req->status = TransferRequest::whereKey($req->id)->lockForUpdate()->value('status');
        $req->syncOriginalAttribute('status');
        $this->expect($req, ['pending']);
    }

    private function expect(TransferRequest $req, array $statuses): void
    {
        if (! in_array($req->status, $statuses, true)) {
            throw ValidationException::withMessages(['request' => __('الطلب :status.', ['status' => __(TransferRequest::STATUSES[$req->status])])]);
        }
    }
}
