<?php

namespace App\Services;

use App\Mailbox\MailService;
use App\Models\CashRegister;
use App\Models\DigitalDelivery;
use App\Models\DigitalRefundRequest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MailAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\OnlinePayment;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\User;
use App\Support\SalesPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * استرجاع المنتجات الرقمية وإلغاؤها (TAS-3960).
 * - سياسة كل صنف في products.digital.refund: لا يُسترجع (الافتراضي)، أو قبل الاستعمال (لم يُفتح الرمز ولم يُحمَّل الملف)، أو خلال مدة من التسليم.
 * - يطلب العميل الاسترجاع من صفحة طلبه لما تسمح به السياسة، فيوافق التاجر (مرتجع بإشعار دائن ورد المبلغ وإلغاء الوصول) أو يرفض بسبب.
 * - يلغي التاجر أي طلب رقمي: غير المفوتر بالإلغاء المعتاد، والمفوتر بمرتجع كامل ورد المبلغ. والرمز الذي فُتح لا يعود إلى المخزون.
 */
class DigitalRefunds
{
    public const POLICIES = ['none' => 'لا يُسترجع بعد التسليم', 'unused' => 'يُسترجع قبل الاستعمال (فتح الرمز أو تحميل الملف)', 'days' => 'يُسترجع خلال مدة من التسليم'];

    public function __construct(private ReturnService $returns, private OnlineOrderService $orders, private StorePayments $payments) {}

    /** @return array{mode:string, days:?int} */
    public static function policy(?Product $p): array
    {
        $mode = $p?->isDigital() ? ($p->digital['refund'] ?? 'none') : 'none';
        $mode = isset(self::POLICIES[$mode]) ? $mode : 'none';

        return ['mode' => $mode, 'days' => $mode === 'days' ? max(1, (int) ($p->digital['refund_days'] ?? 7)) : null];
    }

    /** نص السياسة للعميل (صفحة المنتج والدفع) */
    public static function text(?Product $p): string
    {
        $pol = self::policy($p);

        return match ($pol['mode']) {
            'unused' => __('يُسترجع قبل فتح الرمز أو تحميل الملف: اطلب الاسترجاع من صفحة طلبك.'),
            'days' => __('يُسترجع خلال :period من التسليم: اطلب الاسترجاع من صفحة طلبك.', ['period' => SalesPolicy::days($pol['days'])]),
            default => __('المنتج الرقمي لا يُسترجع بعد تسليمه.'),
        };
    }

    /**
     * بنود الطلب الرقمية التي سُلِّمت ولم يُلغَ تسليمها، ولكل بند: هل يُسترجع حسب سياسته، ولماذا لا.
     *
     * @return Collection<int, array{item:OnlineOrderItem, deliveries:Collection, ok:bool, why:?string}>
     */
    public static function lines(OnlineOrder $order): Collection
    {
        $order->loadMissing('items.product');
        $rows = DigitalDelivery::where('online_order_id', $order->id)->whereNull('revoked_at')->get();

        return $order->items->filter(fn (OnlineOrderItem $i) => $i->product?->isDigital())->map(function (OnlineOrderItem $i) use ($rows) {
            $mine = $rows->filter(fn ($d) => $d->online_order_item_id ? (int) $d->online_order_item_id === $i->id : (int) $d->product_id === (int) $i->product_id)->values();
            $pol = self::policy($i->product);
            $why = match (true) {
                $mine->isEmpty() => __('لم يُسلَّم بعد'),
                $pol['mode'] === 'none' => __('لا يُسترجع حسب سياسة المتجر'),
                $pol['mode'] === 'unused' && $mine->contains(fn ($d) => $d->opened_at || $d->downloads > 0) => __('فُتح الرمز أو حُمّل الملف'),
                $pol['mode'] === 'days' && now()->greaterThan($mine->min('created_at')->copy()->addDays($pol['days'])) => __('انتهت مدة الاسترجاع (:period)', ['period' => SalesPolicy::days($pol['days'])]),
                default => null,
            };

            return ['item' => $i, 'deliveries' => $mine, 'ok' => $why === null, 'why' => $why];
        })->filter(fn ($l) => $l['deliveries']->isNotEmpty())->values();
    }

    /** يستطيع العميل طلب الاسترجاع الآن؟ طلب غير ملغي لم يُطلب استرجاعه من قبل (طلب واحد لكل طلب شراء)، وبند واحد على الأقل تسمح به السياسة */
    public static function requestable(OnlineOrder $order): bool
    {
        return $order->status !== 'cancelled' && ! DigitalRefundRequest::where('online_order_id', $order->id)->exists() && self::lines($order)->contains('ok', true);
    }

    public static function pending(OnlineOrder $order): ?DigitalRefundRequest
    {
        return DigitalRefundRequest::where('online_order_id', $order->id)->where('status', 'pending')->latest('id')->first();
    }

    /** طلب العميل: يشمل كل بند تسمح به السياسة، ويصل إلى التاجر ليوافق أو يرفض */
    public function request(OnlineOrder $order, string $reason): DigitalRefundRequest
    {
        return DB::transaction(function () use ($order, $reason) {
            $o = OnlineOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($prev = DigitalRefundRequest::where('online_order_id', $o->id)->latest('id')->first()) {
                throw ValidationException::withMessages(['refund' => $prev->status === 'pending' ? __('طلب الاسترجاع وصل إلى المتجر من قبل، وسيصلك رده.') : __('سبق طلب استرجاع هذا الطلب ورد المتجر عليه. للاستفسار تواصل مع المتجر.')]);
            }
            $lines = self::lines($o)->where('ok', true);
            if ($o->status === 'cancelled' || $lines->isEmpty()) {
                throw ValidationException::withMessages(['refund' => self::lines($o)->pluck('why')->filter()->first() ?? __('لا يوجد في هذا الطلب ما يُسترجع.')]);
            }
            $r = DigitalRefundRequest::create([
                'establishment_id' => $o->establishment_id, 'online_order_id' => $o->id, 'reason' => trim(strip_tags($reason)),
                'items' => $lines->map(fn ($l) => ['online_order_item_id' => $l['item']->id, 'product_id' => $l['item']->product_id, 'name' => $l['item']->name, 'quantity' => (float) $l['item']->quantity])->values()->all(),
                'amount' => round($lines->sum(fn ($l) => (float) $l['item']->line_total), 2),
            ]);
            OrderEvent::log($o, 'refund_requested', null, $r->reason);

            return $r;
        });
    }

    /** موافقة التاجر: مرتجع البنود المطلوبة ورد المبلغ وإلغاء الوصول، ثم بريد للعميل */
    public function approve(DigitalRefundRequest $r, User $user, ?string $note = null): DigitalRefundRequest
    {
        DB::transaction(function () use ($r, $user, $note) {
            $r = DigitalRefundRequest::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['refund' => __('سبق الرد على طلب الاسترجاع هذا.')]);
            }
            $order = $r->order;
            $why = __('استرجاع طلب :n', ['n' => $order->number]).($r->reason ? ': '.$r->reason : '');
            $credit = null;
            if ($order->invoice_id) {
                $credit = $this->returnInvoice($order, collect($r->items)->pluck('product_id')->map(fn ($id) => (int) $id)->all(), $user, $why);
            } else {
                $this->cancelOpen($order, $why, $user); // سُلِّم قبل الفوترة: يُلغى الطلب ويُرد المدفوع
            }
            $r->update(['status' => 'approved', 'decision_note' => $note, 'decided_by' => $user->id, 'decided_at' => now(), 'credit_note_id' => $credit?->id]);
            OrderEvent::log($order, 'refund_approved', $user, $note ?: ($credit ? __('مرتجع :n', ['n' => $credit->number]) : null));
        });
        $r->refresh();
        $this->mail($r->order, __('تمت الموافقة على استرجاع طلبك :n', ['n' => $r->order->number]),
            __('وافق المتجر على استرجاع طلبك :n، وأُلغي الوصول إلى المنتج، ويُرد المبلغ :amount إلى طريقة الدفع نفسها.', ['n' => $r->order->number, 'amount' => number_format((float) ($r->creditNote?->total ?? $r->amount), 2)]).($note ? "\n\n".$note : ''));

        return $r;
    }

    public function reject(DigitalRefundRequest $r, User $user, string $note): DigitalRefundRequest
    {
        $done = DB::transaction(function () use ($r, $user, $note) {
            $r = DigitalRefundRequest::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['refund' => __('سبق الرد على طلب الاسترجاع هذا.')]);
            }
            $r->update(['status' => 'rejected', 'decision_note' => $note, 'decided_by' => $user->id, 'decided_at' => now()]);
            OrderEvent::log($r->order, 'refund_rejected', $user, $note);

            return $r;
        });
        $this->mail($done->order, __('رد المتجر على طلب استرجاع :n', ['n' => $done->order->number]),
            __('اعتذر المتجر عن استرجاع طلبك :n.', ['n' => $done->order->number])."\n\n".__('السبب: :note', ['note' => $note]));

        return $done;
    }

    /**
     * إلغاء التاجر لطلب رقمي في أي حالة. غير المفوتر بالإلغاء المعتاد (يُلغى التسليم ويُرد المدفوع إلكترونيًا)،
     * والمكتمل المفوتر بمرتجع كامل لما بقي من فاتورته ورد المبلغ، ثم يصير الطلب ملغيًا. وطلب الاسترجاع المعلّق يُقفل بالموافقة.
     */
    public function cancel(OnlineOrder $order, string $reason, User $user): OnlineOrder
    {
        if ($order->status === 'cancelled') {
            throw ValidationException::withMessages(['order' => __('الطلب ملغي من قبل.')]);
        }
        $credit = null;
        DB::transaction(function () use ($order, $reason, $user, &$credit) {
            $o = OnlineOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $o->invoice_id) {
                $this->cancelOpen($o, $reason, $user);
            } else {
                $credit = $this->returnInvoice($o, null, $user, __('إلغاء الطلب :n', ['n' => $o->number]).': '.$reason, true);
                $o->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_by' => 'store', 'cancelled_at' => now()])->save();
                OrderEvent::log($o, 'cancelled', $user, $reason);
            }
            DigitalRefundRequest::where('online_order_id', $o->id)->where('status', 'pending')
                ->update(['status' => 'approved', 'decision_note' => __('أُلغي الطلب: :r', ['r' => $reason]), 'decided_by' => $user->id, 'decided_at' => now(), 'credit_note_id' => $credit?->id]);
        });
        $order->refresh();
        $amount = (float) ($credit?->total ?? ($order->paid_online ? $order->total : 0));
        $this->mail($order, __('أُلغي طلبك :n', ['n' => $order->number]),
            __('ألغى المتجر طلبك :n، وأُلغي الوصول إلى المنتجات الرقمية فيه.', ['n' => $order->number])
            .($amount > 0 ? ' '.__('ويُرد المبلغ :amount إلى طريقة الدفع نفسها.', ['amount' => number_format($amount, 2)]) : '')
            ."\n\n".__('السبب: :note', ['note' => $reason]));

        return $order;
    }

    /** طلب لم يُفوتر: الإلغاء المعتاد بأي حالة مفتوحة (يُلغي التسليم ويرد المدفوع إلكترونيًا) */
    private function cancelOpen(OnlineOrder $o, string $reason, User $user): void
    {
        if (in_array($o->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['order' => __('لا يمكن إلغاء هذا الطلب.')]);
        }
        $this->orders->cancel($o, $reason, $user);
    }

    /**
     * مرتجع فاتورة الطلب: كل ما بقي من أسطرها (أو أسطر الأصناف المحددة) بإشعار دائن، والتسليم يُلغى ولو استُعمل
     * (قرار المالك)، والرمز الذي لم يُفتح يعود إلى المخزون. والمدفوع إلكترونيًا يُرد إلى مزوده، وإلا نقدًا من الصندوق.
     *
     * @param  list<int>|null  $productIds
     */
    private function returnInvoice(OnlineOrder $o, ?array $productIds, User $user, string $reason, bool $all = false): Invoice
    {
        $invoice = Invoice::with('items')->findOrFail($o->invoice_id);
        $back = InvoiceItem::whereIn('original_item_id', $invoice->items->pluck('id'))->selectRaw('original_item_id, SUM(quantity) AS qty')->groupBy('original_item_id')->pluck('qty', 'original_item_id');
        $items = $invoice->items
            ->filter(fn (InvoiceItem $i) => $all || $productIds === null || in_array((int) $i->product_id, $productIds, true))
            ->map(fn (InvoiceItem $i) => ['invoice_item_id' => $i->id, 'quantity' => round((float) $i->quantity - (float) ($back[$i->id] ?? 0), 3)])
            ->filter(fn ($l) => $l['quantity'] > 0)->values()->all();
        if (! $items) {
            throw ValidationException::withMessages(['order' => __('أُرجعت أصناف هذه الفاتورة كلها من قبل.')]);
        }
        $register = CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->with('openSession', 'branch')->find($invoice->cash_register_id);
        if (! $register || (! $register->is_channel && ! $register->openSession)) {
            // صندوق الفاتورة بلا وردية مفتوحة: يصدر المرتجع على صندوق قناة الفرع (البيع الإلكتروني) بلا وردية
            $register = CashRegister::channel($invoice->branch);
        }
        $p = $o->paid_online && $o->online_payment_id ? OnlinePayment::find($o->online_payment_id) : null;
        $online = $p && $p->status === 'paid' && StorePayments::refundable($p) > 0;
        $refund = $online
            ? ['method' => 'transfer', 'financial_account_id' => StorePayments::account($p)->id, 'reference' => mb_substr(trim(StorePayments::label($p).' '.$p->merchant_reference), 0, 100)]
            : ['method' => 'cash'];
        $note = $this->returns->create($invoice, $register, ['items' => $items, 'refund' => $refund, 'reason' => $reason, 'restock_codes' => true, 'digital_force' => true, 'skip_policy' => true], $user);
        if ($online && ! $this->payments->refundReturn($p, min((float) $note->total, StorePayments::refundable($p)), $reason)) {
            throw ValidationException::withMessages(['refund' => $this->payments->refundError
                ? __('رفضت بوابة الدفع الاسترداد: :message', ['message' => $this->payments->refundError])
                : __('تعذّر رد المبلغ عبر بوابة الدفع. حاول مرة أخرى بعد قليل.')]);
        }

        return $note;
    }

    /** بريد للعميل من بريد المتجر المربوط (إلى ما اختاره عند الطلب أو بريد ملفه)، وبلا بريد مربوط لا يُرسل شيء */
    private function mail(OnlineOrder $order, string $subject, string $body): void
    {
        $email = $order->digital_send === 'email' && $order->digital_email ? $order->digital_email : $order->party?->email;
        $account = $email ? MailAccount::for($order->establishment_id, $order->branch_id) : null;
        if (! $account || \App\Platform\Sandbox::on($order->establishment_id)) {
            return;
        }
        rescue(fn () => app(MailService::class)->queue($account, ['kind' => 'other', 'to' => [$email], 'subject' => $subject, 'body' => $body, 'party_id' => $order->party_id], null, true));
    }
}
