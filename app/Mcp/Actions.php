<?php

namespace App\Mcp;

use App\Accounting\Journal;
use App\Mailbox\MailService;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Location;
use App\Models\MailAccount;
use App\Models\McpChange;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\PartyPhones;
use App\Services\PartyVoucherService;
use App\Services\PurchaseOrderService;
use App\Services\QuotationService;
use App\Services\PurchaseService;
use App\Services\StockService;
use App\Services\StockTransferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * عمليات المساعد التي تُنفَّذ بخدمات النظام نفسها (TAS-3628): قيد يومية، وعكس قيد، وسند قبض أو صرف، وأمر شراء، وبريد،
 * ومن TAS-3632: عميل أو مورد جديد، وجرد رصيد، وعرض سعر. ومن TAS-3633: استلام أمر شراء، وتحويل مخزون، وحالة عرض السعر.
 * تُسجَّل في Changes بلا «قبل» (after = مدخلات العملية)، فتُنفَّذ فورًا أو عند موافقة التاجر، والتراجع عملية عكسية
 * (عكس القيد، إلغاء السند، إلغاء أمر الشراء، حذف الطرف بلا حركات، عكس فرق الجرد، إلغاء العرض). عكس القيد والبريد المرسل لا يُتراجع عنهما.
 */
class Actions
{
    public const TYPES = ['journal_entry', 'journal_reversal', 'voucher', 'purchase_order', 'email', 'party', 'stock_count', 'quotation', 'po_receipt', 'stock_transfer', 'quotation_status'];

    public const IRREVERSIBLE = ['journal_reversal' => 'عكس القيد لا يُتراجع عنه: أنشئ قيدًا جديدًا بدلًا منه.', 'email' => 'البريد المرسل لا يُستعاد.'];

    /** المنفّذ: من ربط المساعد (صلاحياته وفروعه هي حدود العملية) */
    private static function user(McpChange $change): User
    {
        return $change->grant?->user ?? throw new RuntimeException(__('حساب من ربط المساعد غير موجود.'));
    }

    /** ينفذ العملية ويحفظ معرّف ما أنشأته في target_id */
    public static function run(McpChange $change): void
    {
        $a = (array) $change->after;
        $user = self::user($change);
        try {
            $id = match ($change->target_type) {
                'journal_entry' => app(Journal::class)->create($a, $user)->id,
                'journal_reversal' => self::reverse($change, $user, $a)->id,
                'voucher' => self::voucher($a, $user)->id,
                'purchase_order' => app(PurchaseOrderService::class)->save(null, $a, $user)->id,
                'email' => self::email($change, $a, $user)->id,
                'party' => self::party($change, $a)->id,
                'stock_count' => self::stockCount($change, $a, $user),
                'quotation' => app(QuotationService::class)->save(null, $a, $user)->id,
                'po_receipt' => app(PurchaseOrderService::class)->receive(PurchaseOrder::where('establishment_id', $change->establishment_id)->findOrFail($a['purchase_order_id']), $a['qty'], $a['extra'] ?? [], $user)->id,
                'stock_transfer' => app(StockTransferService::class)->transfer($a, $user, (bool) ($a['receive'] ?? true))->id,
                'quotation_status' => self::quotationStatus($change, $a, $user),
            };
        } catch (ValidationException $e) {
            throw new RuntimeException(self::message($e));
        }
        if ($change->target_type !== 'journal_reversal') {
            $change->forceFill(['target_id' => $id])->save();
        }
    }

    public static function undo(McpChange $change): void
    {
        if (isset(self::IRREVERSIBLE[$change->target_type])) {
            throw new RuntimeException(__(self::IRREVERSIBLE[$change->target_type]));
        }
        $user = self::user($change);
        $reason = __('تراجع عن عملية المساعد الذكي: :summary', ['summary' => $change->summary]);
        try {
            match ($change->target_type) {
                'journal_entry' => app(Journal::class)->reverse(JournalEntry::where('establishment_id', $change->establishment_id)->findOrFail($change->target_id), $user, $reason),
                'voucher' => app(PartyVoucherService::class)->cancel(CashMovement::findOrFail($change->target_id), $user, $reason),
                'purchase_order' => app(PurchaseOrderService::class)->cancel(PurchaseOrder::where('establishment_id', $change->establishment_id)->findOrFail($change->target_id), $reason),
                'party' => self::removeParty(Party::where('establishment_id', $change->establishment_id)->findOrFail($change->target_id)),
                'stock_count' => self::stockCount($change, $change->after, $user, true),
                'quotation' => app(QuotationService::class)->cancel(Quotation::where('establishment_id', $change->establishment_id)->findOrFail($change->target_id), $reason),
                'po_receipt' => self::returnReceipt($change, $user, $reason),
                'stock_transfer' => self::reverseTransfer($change, $user, $reason),
                'quotation_status' => self::restoreQuotation($change),
            };
        } catch (ValidationException $e) {
            throw new RuntimeException(self::message($e));
        }
    }

    /** أول رسالة تحقق بدل «مدخلات غير صحيحة» العامة */
    public static function message(Throwable $e): string
    {
        return $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage();
    }

    private static function reverse(McpChange $change, User $user, array $a): JournalEntry
    {
        $entry = JournalEntry::with('lines')->where('establishment_id', $change->establishment_id)->findOrFail($change->target_id);

        return app(Journal::class)->reverse($entry, $user, $a['reason'], $a['entry_date'] ?? null);
    }

    /** الطرف الجديد: الجوال يُفحص مرة أخرى عند التنفيذ (قد يُعتمد بعد أن سُجّل الرقم لطرف آخر) */
    private static function party(McpChange $change, array $a): Party
    {
        if ($owner = PartyPhones::owner($change->establishment_id, $a['phone'] ?? null)) {
            throw new RuntimeException(PartyPhones::taken($owner));
        }

        return Party::create($a + ['establishment_id' => $change->establishment_id, 'balance' => 0]);
    }

    /** التراجع عن إضافة طرف: يُحذف (حذفًا ناعمًا) ما دام بلا مستندات ولا رصيد، وإلا يبقى ويُعدَّل من بطاقته */
    private static function removeParty(Party $party): void
    {
        $used = (float) $party->balance != 0.0 || collect(['invoices', 'quotations', 'purchases', 'purchase_orders', 'journal_lines', 'cash_movements', 'online_orders'])
            ->contains(fn ($t) => DB::table($t)->where('party_id', $party->id)->exists());
        $used && throw new RuntimeException(__('«:name» له مستندات أو رصيد بعد إضافته، فلا يُحذف. عدّله أو أوقفه من بطاقته.', ['name' => $party->name]));
        $party->delete();
    }

    /**
     * جرد الرصيد: يضبط الكمية على المعدود بحركة «تسوية» (كما يفعل جرد الصنف في لوحة التحكم) ويحفظ الفرق المُرحَّل في after،
     * والتراجع يعكس ذلك الفرق نفسه (لا يعيد الرصيد القديم، فالمبيعات التي حدثت بعد الجرد تبقى).
     */
    private static function stockCount(McpChange $change, array $a, User $user, bool $undo = false): ?int
    {
        $stock = app(StockService::class);
        $applied = [];
        DB::transaction(function () use ($change, $a, $user, $undo, $stock, &$applied) {
            foreach ($a['items'] as $i => $row) {
                $product = Product::where('establishment_id', $change->establishment_id)->findOrFail($row['product_id']);
                Location::whereIn('branch_id', $user->branchIds())->findOrFail($row['location_id']);
                $current = (float) DB::table('stock_levels')->where(['location_id' => $row['location_id'], 'product_id' => $product->id])->lockForUpdate()->value('quantity');
                $delta = $undo ? -(float) ($row['applied'] ?? 0) : round((float) $row['counted'] - $current, 3);
                $stock->move((int) $row['location_id'], $product, $delta, 'adjustment', null, $user, null, true);
                $applied[$i] = $row + ['applied' => $delta];
            }
        });
        if (! $undo) {
            $change->forceFill(['after' => ['items' => $applied]]);
        }

        return null;
    }

    private static function voucher(array $a, User $user): CashMovement
    {
        $party = Party::where('establishment_id', $user->establishment_id)->findOrFail($a['party_id']);
        $register = CashRegister::forUser($user)->with('branch', 'openSession')->findOrFail($a['cash_register_id']);

        return app(PartyVoucherService::class)->create($party, $register, $a['direction'], $a['payment'], $user, $a['description'] ?? null);
    }

    private static function email(McpChange $change, array $a, User $user)
    {
        $est = $change->establishment_id;
        $party = ! empty($a['party_id']) ? Party::where('establishment_id', $est)->find($a['party_id']) : null;
        $to = $a['to'] ?: array_values(array_filter([$party?->email]));
        $to || throw new RuntimeException(__('لا يوجد بريد مسجل لهذا الطرف. أضف بريده في بطاقته أو أرسل to.'));
        $mail = app(MailService::class);
        if ($doc = $a['document'] ?? null) {
            $model = match ($doc['type']) {
                'invoice' => Invoice::where('establishment_id', $est)->findOrFail($doc['id']),
                'quotation' => Quotation::where('establishment_id', $est)->findOrFail($doc['id']),
                'purchase_order' => PurchaseOrder::where('establishment_id', $est)->findOrFail($doc['id']),
                'statement' => Party::where('establishment_id', $est)->findOrFail($doc['id']),
            };
            // كما يفعل زر الإرسال في اللوحة: المسودة تصير «مرسلة» ويُفتح رابطها العام
            if ($model instanceof Quotation && $model->status === 'draft') {
                app(QuotationService::class)->markSent($model);
            }
            if ($model instanceof PurchaseOrder && $model->status === 'draft') {
                MailService::$paused = true;
                try {
                    app(PurchaseOrderService::class)->send($model);
                } finally {
                    MailService::$paused = false;
                }
            }

            return $mail->sendDocument($model, ['to' => $to, 'cc' => $a['cc'] ?? [], 'subject' => $a['subject'], 'body' => $a['body'], 'attach' => (bool) ($a['attach'] ?? true)], $user);
        }
        $account = MailAccount::for($est, $a['branch_id'] ?? null) ?? throw new RuntimeException(__('لا يوجد بريد مربوط بالمنشأة أو بهذا الفرع. يربطه التاجر من الإعدادات ← البريد الإلكتروني.'));

        return $mail->queue($account, ['kind' => 'other', 'to' => $to, 'cc' => $a['cc'] ?? [], 'subject' => $a['subject'], 'body' => $a['body'], 'party_id' => $party?->id], $user);
    }

    /** التراجع عن الاستلام: مرتجع شراء بكل ما استُلم (يخفض المستحق للمورد) ويعود إلى باقي أمر الشراء */
    private static function returnReceipt(McpChange $change, User $user, string $reason): void
    {
        $purchase = Purchase::with('items')->where('establishment_id', $change->establishment_id)->findOrFail($change->target_id);
        DB::transaction(function () use ($purchase, $user, $reason) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($purchase->purchase_order_id);
            $returned = $purchase->returnedQuantities();
            $left = $purchase->items->mapWithKeys(fn ($i) => [$i->id => round((float) $i->quantity - ($returned[$i->id] ?? 0), 3)])->filter(fn ($q) => $q > 0.0005)->all();
            $left || throw new RuntimeException(__('أُرجعت فاتورة الشراء كلها من قبل.'));
            app(PurchaseService::class)->createReturn($purchase, ['lines' => $left, 'refund_method' => 'credit', 'reason' => 'other', 'notes' => mb_substr($reason, 0, 500)], $user);
            foreach ($purchase->items as $i) {
                if ($i->purchase_order_item_id && isset($left[$i->id])) {
                    $po->items()->whereKey($i->purchase_order_item_id)->first()?->decrement('received_quantity', $left[$i->id]);
                }
            }
            $received = $po->items()->get()->sum('received_quantity');
            $po->update(['status' => $received > 0.0005 ? 'partial' : 'sent']);
        });
    }

    /** التراجع عن التحويل: المرسل يُلغى (تعود الكمية للمصدر)، والمستلم يُنقل عائدًا بتحويل مستلم */
    private static function reverseTransfer(McpChange $change, User $user, string $reason): void
    {
        $t = StockTransfer::where('establishment_id', $change->establishment_id)->findOrFail($change->target_id);
        $service = app(StockTransferService::class);
        match ($t->status) {
            'sent' => $service->cancel($t, $user),
            'received' => $service->transfer(['from_location_id' => $t->to_location_id, 'to_location_id' => $t->from_location_id, 'notes' => mb_substr($reason, 0, 1000),
                'items' => collect($t->items)->map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => (float) $i['received_quantity']])->filter(fn ($i) => $i['quantity'] > 0)->values()->all()], $user, true),
            default => throw new RuntimeException(__('التحويل :status بالفعل.', ['status' => __(StockTransfer::STATUSES[$t->status])])),
        };
    }

    /** حالة عرض السعر بخدمة العروض نفسها، وتُحفظ الحالة السابقة في after للتراجع */
    private static function quotationStatus(McpChange $change, array $a, User $user): int
    {
        $q = Quotation::where('establishment_id', $change->establishment_id)->findOrFail($a['quotation_id']);
        $user->branchIds()->contains($q->branch_id) || throw new RuntimeException(__('العرض خارج فروع من ربط المساعد.'));
        $keep = ['status', 'sent_at', 'accepted_at', 'accepted_via', 'drafted_at', 'ordered_at', 'ordered_by', 'order_number', 'location_id', 'delivery_on', 'close_reason', 'closed_at'];
        $previous = array_intersect_key($q->getRawOriginal(), array_flip($keep));
        self::applyQuotation($q, $a, $user);
        $change->forceFill(['after' => $a + ['previous' => $previous, 'result' => $q->fresh()->status]]);

        return $q->id;
    }

    /** ينقل العرض إلى حالته بخدمة العروض نفسها (تستعمله المعاينة داخل معاملة تُلغى) */
    public static function applyQuotation(Quotation $q, array $a, User $user): void
    {
        $service = app(QuotationService::class);
        if ($a['action'] === 'confirm' && ($a['location_id'] ?? null) && $q->location_id !== $a['location_id']) {
            $q->update(['location_id' => $a['location_id']]);
        }
        match ($a['action']) {
            'send' => $service->markSent($q),
            'accept' => $service->accept($q),
            'reject' => $service->reject($q, $a['reason'] ?? null),
            'order' => $service->toOrder($q, $user),
            'confirm' => $service->confirm($q, $user, $a['delivery_on'] ?? null),
            'cancel' => $service->cancel($q, $a['reason'] ?? null),
        };
        if ($a['action'] === 'order' && ! empty($a['delivery_on'])) {
            $q->forceFill(['delivery_on' => $a['delivery_on']])->save();
        }
    }

    /** يعيد حالة العرض السابقة ما دام على الحالة التي وضعها المساعد (لم يُفوتر ولم يغيّره أحد بعدها) */
    private static function restoreQuotation(McpChange $change): void
    {
        $a = (array) $change->after;
        DB::transaction(function () use ($change, $a) {
            $q = Quotation::where('establishment_id', $change->establishment_id)->lockForUpdate()->findOrFail($change->target_id);
            $q->status === ($a['result'] ?? null) && ! $q->invoice_id
                || throw new RuntimeException(__('تغيّر العرض بعد عملية المساعد (حالته الآن «:status»)، فلا يُتراجع عنها. عدّله من لوحة التحكم.', ['status' => __(Quotation::STATUSES[$q->status])]));
            $q->forceFill($a['previous'])->save();
        });
    }
}

