<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\StaffUpdate;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** الموظف (من التطبيق) يرسل طلب فاتورة لصندوق، والكاشير يقبله ويحصّل أو يرفضه */
class InvoiceRequestService
{
    public function __construct(private readonly SaleService $sales) {}

    /** $withPrices: أسعار مثبّتة من مصدر موثوق (أمر الشغل)، وإلا يُحسب السعر وقت التحصيل */
    public function submit(CashRegister $register, array $data, User $user, bool $withPrices = false): InvoiceRequest
    {
        $register->loadMissing('branch');
        $ids = array_column($data['items'] ?? [], 'product_id');
        $products = Product::with('units:id,product_id')->where('establishment_id', $register->branch->establishment_id)->where('is_active', true)->whereIn('id', $ids)->get()->keyBy('id');
        if (! $ids || $products->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => __('تحقق من الأصناف.')]);
        }
        foreach ($data['items'] as $i) {
            if ((float) ($i['quantity'] ?? 0) <= 0) {
                throw ValidationException::withMessages(['items' => __('يجب أن تكون الكمية أكبر من صفر.')]);
            }
            if (! empty($i['unit_id']) && ! $products[(int) $i['product_id']]->units->contains('id', (int) $i['unit_id'])) {
                throw ValidationException::withMessages(['items' => __('وحدة غير صحيحة للصنف.')]);
            }
        }

        return InvoiceRequest::create([
            'establishment_id' => $register->branch->establishment_id,
            'branch_id' => $register->branch_id,
            'cash_register_id' => $register->id,
            'requested_by' => $user->id,
            'party_id' => $data['party_id'] ?? null,
            'number' => DocumentNumber::next($register->branch->establishment_id, $register->branch_id, 'invoice_request', $register->branch->code),
            'items' => array_map(fn ($i) => [
                'product_id' => (int) $i['product_id'],
                'unit_id' => ! empty($i['unit_id']) ? (int) $i['unit_id'] : null,
                'quantity' => (float) $i['quantity'],
                'discount' => isset($i['discount']) ? (float) $i['discount'] : 0,
            ] + ($withPrices && isset($i['price']) ? ['price' => (float) $i['price']] : [])
              + ($withPrices && filled($i['desc'] ?? null) ? ['desc' => mb_substr((string) $i['desc'], 0, 600)] : []), $data['items']), // وصف السطر (أجرة أمر الشغل: الفحص والملاحظات)
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function accept(InvoiceRequest $request, array $payments, User $cashier, array $overrides = []): Invoice
    {
        return DB::transaction(function () use ($request, $payments, $cashier, $overrides) {
            $locked = InvoiceRequest::whereKey($request->id)->lockForUpdate()->first();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['request' => __('الطلب تمت معالجته مسبقًا.')]);
            }
            // طلب من أمر شغل: الفاتورة تحمل الأمر سطرًا رئيسيًا وتحته بنوده (invoices.meta.work_order)
            $work = WorkOrder::where('invoice_request_id', $locked->id)->first();
            $invoice = $this->sales->create($locked->cashRegister, [
                'party_id' => $overrides['party_id'] ?? $locked->party_id,
                'type' => $overrides['type'] ?? 'simplified',
                'items' => array_map(fn ($i) => isset($overrides['serials'][(int) $i['product_id']]) ? $i + ['serials' => $overrides['serials'][(int) $i['product_id']]] : $i, $locked->items),
                'payments' => $payments,
                'notes' => $work ? null : $locked->notes, // أمر الشغل يظهر سطرًا رئيسيًا فلا يتكرر في الملاحظة
                // تأكيد الكاشير للبيع بأقل من التكلفة (TAS-3219)، كما في البيع المباشر
            ] + (array_key_exists('below_cost_ok', $overrides) ? ['below_cost_ok' => (bool) $overrides['below_cost_ok']] : []), $cashier, ['invoice_request_id' => $locked->id] + ($work ? ['meta' => ['work_order' => $work->invoiceMeta()]] : []));

            $locked->update(['status' => 'accepted', 'processed_by' => $cashier->id, 'processed_at' => now(), 'invoice_id' => $invoice->id]);
            StaffUpdate::send($locked->requester, $cashier, new StaffUpdate('invoice_request.accepted', 'تم تحصيل طلب الفاتورة '.$locked->number,
                'الفاتورة '.$invoice->number.' بمبلغ '.number_format((float) $invoice->total, 2).' ر.س — '.$locked->cashRegister->name.' · '.$cashier->name, 'invoice_request', $locked->id, 'good'));

            return $invoice;
        });
    }

    public function reject(InvoiceRequest $request, string $reason, User $cashier): InvoiceRequest
    {
        $request = $this->pending($request, __('الطلب تمت معالجته مسبقًا.'), fn ($r) => $r->update(['status' => 'rejected', 'processed_by' => $cashier->id, 'processed_at' => now(), 'reject_reason' => $reason]));
        StaffUpdate::send($request->requester, $cashier, new StaffUpdate('invoice_request.rejected', 'رُفض طلب الفاتورة '.$request->number, 'السبب: '.$reason.' — '.$cashier->name, 'invoice_request', $request->id, 'bad'));

        return $request;
    }

    public function cancel(InvoiceRequest $request, User $user): InvoiceRequest
    {
        if ($request->requested_by !== $user->id) {
            throw ValidationException::withMessages(['request' => __('لا يمكن إلغاء هذا الطلب.')]);
        }

        return $this->pending($request, __('لا يمكن إلغاء هذا الطلب.'), fn ($r) => $r->update(['status' => 'cancelled', 'processed_at' => now()]));
    }

    /** الرفض والإلغاء يقفلان الطلب ويعيدان فحصه، فلا يكتبان فوق طلب حصّله الكاشير في اللحظة نفسها وصدرت فاتورته */
    private function pending(InvoiceRequest $request, string $message, \Closure $change): InvoiceRequest
    {
        return DB::transaction(function () use ($request, $message, $change) {
            $locked = InvoiceRequest::whereKey($request->id)->lockForUpdate()->first();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['request' => $message]);
            }
            $change($locked);

            return $locked;
        });
    }
}
