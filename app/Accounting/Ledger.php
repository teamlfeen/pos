<?php

namespace App\Accounting;

use App\Models\CashMovement;
use App\Models\CostRevaluation;
use App\Models\DepreciationRun;
use App\Models\EosRun;
use App\Models\CodRemittance;
use App\Models\EosSettlement;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\FixedAsset;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\InsuranceClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\LoyaltyTransaction;
use App\Models\CashbackTransaction;
use App\Models\Party;
use App\Models\PayrollRun;
use App\Models\PrepaidAmortization;
use App\Models\Purchase;
use App\Models\PurchaseOrderAdvance;
use App\Models\StockMovement;
use App\Models\VatReturn;
use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * الترحيل التلقائي: كل مستند يولّد قيده (أو يحدّثه) بعد ما تنحفظ المعاملة،
 * والقيد مربوط بالمستند فإعادة الترحيل ما تكرر شي (idempotent).
 *
 * - فاتورة البيع: من ح/العملاء ← إلى ح/المبيعات + ضريبة المخرجات، ومن ح/تكلفة المبيعات ← إلى ح/المخزون.
 * - المرتجع: العكس (مردودات المبيعات). التحصيل والاسترداد من حركات الصندوق.
 * - المشتريات: من ح/المخزون + ضريبة المدخلات ← إلى ح/الموردين، والمردود عكسه.
 * - حركة الصندوق: الحساب المالي مقابل العميل/المورد/المصروف/الدخل/جارٍ المالك/وسيط التحويلات.
 * - الرواتب: استحقاق عند الاعتماد (مصروف ← رواتب مستحقة + تأمينات)، والصرف يقفل المستحق.
 * - المخزون (تعبئة/إنتاج/إتلاف/جرد/تحويل/تسوية): الفرق على حسابه المقابل.
 */
class Ledger
{
    /** @var array<string, true> */
    private array $pending = [];

    /** @var array<int, array<string, int>> */
    private array $keys = [];

    public static function queue(Model $model): void
    {
        app(self::class)->enqueue($model->getMorphClass(), (int) $model->getKey());
    }

    public function enqueue(string $type, int $id): void
    {
        $key = $type.':'.$id;
        if (isset($this->pending[$key])) {
            return;
        }
        $this->pending[$key] = true;
        DB::afterCommit(function () use ($key, $type, $id) {
            unset($this->pending[$key]);
            try {
                $this->sync($type, $id);
            } catch (Throwable $e) {
                // المحاسبة ما توقف البيع؛ «إعادة الترحيل» تصلح أي نقص
                report($e);
            }
        });
    }

    public function sync(string $type, int $id): void
    {
        $model = Relation::getMorphedModel($type);
        $source = $model ? $model::query()->when(in_array(SoftDeletes::class, class_uses_recursive($model)), fn ($q) => $q->withTrashed())->find($id) : null;
        if (! $source) {
            return;
        }
        match (true) {
            $source instanceof Invoice => $this->invoice($source),
            $source instanceof Purchase => $this->purchase($source),
            $source instanceof CashMovement => $this->movement($source),
            $source instanceof PurchaseOrderAdvance => $this->purchaseOrderAdvance($source),
            $source instanceof PayrollRun => $this->payroll($source),
            $source instanceof FixedAsset => $this->fixedAsset($source),
            $source instanceof VatReturn => $this->vatReturn($source),
            $source instanceof DepreciationRun => $this->depreciation($source),
            $source instanceof PrepaidAmortization => $this->amortization($source),
            $source instanceof EosRun => $this->eosAccrual($source),
            $source instanceof EosSettlement => $this->eosSettlement($source),
            $source instanceof CodRemittance => $this->codRemittance($source),
            $source instanceof \App\Models\LfeenSettlement => $this->lfeenSettlement($source),
            $source instanceof \App\Models\ServiceWalletEntry => $this->serviceWallet($source),
            $source instanceof FinancialAccount => $this->openingCash($source),
            $source instanceof Party => $this->partyOpening($source),
            $source instanceof LoyaltyTransaction => $source->invoice_id ? $this->enqueue('invoice', (int) $source->invoice_id) : $this->loyalty($source),
            $source instanceof CashbackTransaction => $source->invoice_id ? $this->enqueue('invoice', (int) $source->invoice_id) : $this->cashback($source),
            $source instanceof GiftCardTransaction => $this->giftCard($source),
            $source instanceof InsuranceClaim => $this->insuranceClaim($source),
            $source instanceof CostRevaluation => $this->revaluation($source),
            $source instanceof StockMovement => $source->source_type ? $this->enqueue($source->source_type, (int) $source->source_id) : $this->stock($source),
            default => in_array($type, ['stock_order', 'transfer', 'stock_count', 'stock_batch', 'data_import'], true) ? $this->stock($source) : null,
        };
    }

    /** يعيد بناء كل القيود التلقائية للمنشأة من المستندات */
    public function rebuild(int $establishmentId): array
    {
        Chart::ensure($establishmentId);
        $this->keys = [];
        $count = 0;
        $run = function ($query, callable $post) use (&$count) {
            $query->chunkById(200, function ($rows) use ($post, &$count) {
                foreach ($rows as $row) {
                    $post($row);
                    $count++;
                }
            });
        };

        $this->rebuilding = true;
        try {
            DB::transaction(function () use ($establishmentId, $run) {
                // مستندات انحذفت أو قيود يتيمة
                JournalEntry::where('establishment_id', $establishmentId)->where('kind', '!=', 'manual')->whereNull('reversal_of_id')
                    ->where(fn ($q) => $q->whereNull('source_type')->where('kind', 'auto'))->delete();

                $run(Invoice::where('establishment_id', $establishmentId), fn ($r) => $this->invoice($r));
                $run(Purchase::where('establishment_id', $establishmentId), fn ($r) => $this->purchase($r));
                $run(CashMovement::where('establishment_id', $establishmentId), fn ($r) => $this->movement($r));
                $run(PurchaseOrderAdvance::where('establishment_id', $establishmentId), fn ($r) => $this->purchaseOrderAdvance($r));
                $run(PayrollRun::where('establishment_id', $establishmentId), fn ($r) => $this->payroll($r));
                $run(FixedAsset::where('establishment_id', $establishmentId), fn ($r) => $this->fixedAsset($r));
                $run(DepreciationRun::where('establishment_id', $establishmentId), fn ($r) => $this->depreciation($r));
                $run(PrepaidAmortization::whereHas('prepaid', fn ($q) => $q->where('establishment_id', $establishmentId)), fn ($r) => $this->amortization($r));
                $run(VatReturn::where('establishment_id', $establishmentId), fn ($r) => $this->vatReturn($r));
                $run(EosRun::where('establishment_id', $establishmentId), fn ($r) => $this->eosAccrual($r));
                $run(EosSettlement::where('establishment_id', $establishmentId), fn ($r) => $this->eosSettlement($r));
                $run(CodRemittance::where('establishment_id', $establishmentId), fn ($r) => $this->codRemittance($r));
                $run(\App\Models\LfeenSettlement::where('establishment_id', $establishmentId), fn ($r) => $this->lfeenSettlement($r));
                $run(\App\Models\ServiceWalletEntry::where('establishment_id', $establishmentId), fn ($r) => $this->serviceWallet($r));
                $run(FinancialAccount::withTrashed()->where('establishment_id', $establishmentId), fn ($r) => $this->openingCash($r));
                $run(Party::where('establishment_id', $establishmentId)->where('opening_balance', '!=', 0), fn ($r) => $this->partyOpening($r));
                $run(LoyaltyTransaction::where('establishment_id', $establishmentId)->whereNull('invoice_id'), fn ($r) => $this->loyalty($r));
                $run(CashbackTransaction::where('establishment_id', $establishmentId)->whereNull('invoice_id'), fn ($r) => $this->cashback($r));
                $run(InsuranceClaim::where('establishment_id', $establishmentId), fn ($r) => $this->insuranceClaim($r));
                $run(CostRevaluation::where('establishment_id', $establishmentId), fn ($r) => $this->revaluation($r));
                $run(GiftCardTransaction::where('establishment_id', $establishmentId)->whereNull('invoice_id')->whereNull('cash_movement_id'), fn ($r) => $this->giftCard($r));
                $locations = DB::table('locations')->join('branches', 'branches.id', '=', 'locations.branch_id')->where('branches.establishment_id', $establishmentId)->pluck('locations.id');
                $sources = StockMovement::whereIn('location_id', $locations)->whereNotIn('source_type', ['invoice', 'purchase'])
                    ->select('source_type', 'source_id')->distinct()->get();
                foreach ($sources as $s) {
                    $model = Relation::getMorphedModel($s->source_type);
                    if ($model && ($doc = $model::find($s->source_id))) {
                        $this->stock($doc);
                    }
                }
                $run(StockMovement::whereIn('location_id', $locations)->whereNull('source_type'), fn ($r) => $this->stock($r));
                $this->openingStock(Establishment::findOrFail($establishmentId));
                $this->rebuilding = false;
                app(YearEnd::class)->refreshAll($establishmentId);
            });
        } finally {
            $this->rebuilding = false;
        }

        return ['documents' => $count, 'entries' => JournalEntry::where('establishment_id', $establishmentId)->count()];
    }

    // ───────────────────────── المستندات ─────────────────────────

    public function invoice(Invoice $inv): void
    {
        if ($inv->isPrepayment()) {
            $this->prepaymentInvoice($inv);

            return;
        }
        $kind = $inv->kind === 'credit_note' ? 'credit_note' : 'sale';
        if ($inv->status !== 'issued') {
            $this->remove($inv, $kind);

            return;
        }
        $s = $kind === 'sale' ? 1 : -1;
        $total = (float) $inv->total;
        $vat = (float) $inv->vat;
        $ctx = ['branch_id' => $inv->branch_id, 'department_id' => $inv->department_id];
        $lines = [
            ['receivable', $s * $total, 'party_id' => $inv->party_id] + $ctx,
            [$kind === 'sale' ? (isset($inv->meta['rental']) ? 'rental_revenue' : 'sales') : 'sales_returns', -$s * ($total - $vat)] + $ctx,
            ['vat_output', -$s * $vat] + $ctx,
        ];
        // الجزء المسدد من عربون العميل: يقفل الالتزام مقابل الذمة
        $deposit = $kind === 'sale' ? (float) $inv->payments()->where('method', 'deposit')->sum('amount') : 0;
        if ($deposit >= 0.005) {
            $lines[] = ['customer_deposits', $deposit, 'party_id' => $inv->party_id, 'description' => 'خصم من العربون'] + $ctx;
            $lines[] = ['receivable', -$deposit, 'party_id' => $inv->party_id, 'description' => 'سداد من العربون'] + $ctx;
        }
        // الجزء المسدد من تأمين عقد الإيجار: يقفل التزام التأمين مقابل الذمة
        $security = $kind === 'sale' ? (float) $inv->payments()->where('method', 'rental_security')->sum('amount') : 0;
        if ($security >= 0.005) {
            $lines[] = ['rental_security', $security, 'party_id' => $inv->party_id, 'description' => 'خصم من تأمين الإيجار'] + $ctx;
            $lines[] = ['receivable', -$security, 'party_id' => $inv->party_id, 'description' => 'سداد من تأمين الإيجار'] + $ctx;
        }
        // حصة شركة التأمين (TAS-2979): تنتقل الذمة من المريض إلى حساب الشركة حتى تُسدد المطالبة أو يُرفض جزء منها
        if ($kind === 'sale') {
            foreach ($inv->payments()->where('method', 'insurance')->get() as $ins) {
                $lines[] = ['receivable', (float) $ins->amount, 'party_id' => $ins->meta['payer_party_id'] ?? null, 'description' => 'حصة شركة التأمين'] + $ctx;
                $lines[] = ['receivable', -(float) $ins->amount, 'party_id' => $inv->party_id, 'description' => 'حصة شركة التأمين'] + $ctx;
            }
        }
        // ضريبة الدفعات المقدمة المخصومة: استُحقت وقت القبض، فترجع من المخرجات للعربون (الفاتورة فيها الضريبة كاملة)
        $prepaidVat = $kind === 'sale' ? (float) $inv->depositUses()->sum('vat') : 0;
        if ($prepaidVat >= 0.005) {
            $lines[] = ['vat_output', $prepaidVat, 'description' => 'ضريبة دفعة مقدمة سبق احتسابها'] + $ctx;
            $lines[] = ['customer_deposits', -$prepaidVat, 'party_id' => $inv->party_id, 'description' => 'ضريبة دفعة مقدمة'] + $ctx;
        }
        // نقاط الولاء: الكسب مصروف مقابل التزام، والاستبدال يقفل الالتزام مقابل الذمة (والمرتجع عكسها)
        $points = LoyaltyTransaction::where('invoice_id', $inv->id)->get();
        $earned = (float) $points->whereIn('type', ['earn', 'reverse'])->sum(fn ($t) => $t->points > 0 ? (float) $t->value : -(float) $t->value);
        if (abs($earned) >= 0.005) {
            $lines[] = ['loyalty_expense', $earned, 'description' => 'نقاط ولاء'] + $ctx;
            $lines[] = ['loyalty_liability', -$earned, 'party_id' => $inv->party_id] + $ctx;
        }
        $used = (float) $points->whereIn('type', ['redeem', 'refund'])->sum(fn ($t) => $t->points < 0 ? (float) $t->value : -(float) $t->value);
        if (abs($used) >= 0.005) {
            $lines[] = ['loyalty_liability', $used, 'party_id' => $inv->party_id, 'description' => $used > 0 ? 'سداد بالنقاط' : 'إرجاع نقاط'] + $ctx;
            $lines[] = ['receivable', -$used, 'party_id' => $inv->party_id, 'description' => $used > 0 ? 'سداد بالنقاط' : 'إرجاع نقاط'] + $ctx;
        }
        // الكاش باك (TAS-3373): مثل النقاط بحسابين مستقلين، الكسب مصروف مقابل التزام، والاستعمال يقفل الالتزام مقابل الذمة
        $cashback = CashbackTransaction::where('invoice_id', $inv->id)->get();
        $cbEarned = (float) $cashback->whereIn('type', ['earn', 'reverse'])->sum('amount');
        if (abs($cbEarned) >= 0.005) {
            $lines[] = ['cashback_expense', $cbEarned, 'description' => 'كاش باك'] + $ctx;
            $lines[] = ['cashback_liability', -$cbEarned, 'party_id' => $inv->party_id] + $ctx;
        }
        $cbUsed = -(float) $cashback->whereIn('type', ['redeem', 'refund'])->sum('amount');
        if (abs($cbUsed) >= 0.005) {
            $lines[] = ['cashback_liability', $cbUsed, 'party_id' => $inv->party_id, 'description' => $cbUsed > 0 ? 'سداد بالكاش باك' : 'إرجاع كاش باك'] + $ctx;
            $lines[] = ['receivable', -$cbUsed, 'party_id' => $inv->party_id, 'description' => $cbUsed > 0 ? 'سداد بالكاش باك' : 'إرجاع كاش باك'] + $ctx;
        }
        // نقاط لفين (TAS-3375): الرصيد على المنصة لا في دفتر المتجر. رسوم المنح مصروف مستحق للفين، والاستبدال مستحق من لفين
        // مقابل الذمة، وكلاهما في «حساب نقاط لفين» الذي تصفّيه التسوية الشهرية
        $lfeen = \App\Models\LfeenPointTransaction::where('invoice_id', $inv->id)->get();
        $lpFee = (float) $lfeen->whereIn('type', ['earn', 'reverse'])->sum('fee');
        if (abs($lpFee) >= 0.005) {
            $lines[] = ['lfeen_points_expense', $lpFee, 'description' => 'رسوم نقاط لفين'] + $ctx;
            $lines[] = ['lfeen_points_account', -$lpFee, 'description' => 'رسوم نقاط لفين'] + $ctx;
        }
        $lpUsed = (float) $lfeen->whereIn('type', ['redeem', 'refund'])->sum('value');
        if (abs($lpUsed) >= 0.005) {
            $lines[] = ['lfeen_points_account', $lpUsed, 'description' => $lpUsed > 0 ? 'سداد بنقاط لفين' : 'إرجاع نقاط لفين'] + $ctx;
            $lines[] = ['receivable', -$lpUsed, 'party_id' => $inv->party_id, 'description' => $lpUsed > 0 ? 'سداد بنقاط لفين' : 'إرجاع نقاط لفين'] + $ctx;
        }
        // بطاقات الهدايا: السداد بها يقفل الالتزام مقابل الذمة، والرد عليها في المرتجع يعيده
        $gift = (float) $inv->payments()->where('method', 'gift_card')->sum('amount');
        if ($gift >= 0.005) {
            $lines[] = ['gift_cards', $s * $gift, 'description' => $s > 0 ? 'سداد ببطاقة هدية' : 'رد على بطاقة هدية / رصيد استرجاع'] + $ctx;
            $lines[] = ['receivable', -$s * $gift, 'party_id' => $inv->party_id, 'description' => $s > 0 ? 'سداد ببطاقة هدية' : 'رد على بطاقة هدية'] + $ctx;
        }
        // قسيمة هدف الشراء المستخدمة تُخصم من رد المرتجع: تقفل حق العميل مقابل عكس مصروف القسائم
        $claw = $kind === 'credit_note' ? (float) $inv->payments()->where('method', 'voucher_clawback')->sum('amount') : 0;
        if ($claw >= 0.005) {
            $lines[] = ['receivable', $claw, 'party_id' => $inv->party_id, 'description' => 'خصم قسيمة مستخدمة من الرد'] + $ctx;
            $lines[] = ['gift_card_promo', -$claw, 'description' => 'استرداد قيمة قسيمة هدف الشراء'] + $ctx;
        }
        $cost = $this->stockValue($inv); // سالب في البيع، موجب في المرتجع
        if (abs($cost) >= 0.005) {
            $lines[] = ['cogs', -$cost, 'description' => 'تكلفة البضاعة'] + $ctx;
            $lines[] = ['inventory', $cost] + $ctx;
        }
        $this->write($inv, $kind, $inv->establishment_id, $inv->branch_id, $inv->issued_at ?? $inv->created_at,
            ($kind === 'sale' ? 'فاتورة مبيعات ' : 'إشعار دائن ').$inv->number.($inv->party ? ' — '.$inv->party->name : ''), $inv->number, $lines, $inv->user_id);
    }

    /** فاتورة دفعة مقدمة: ضريبة العربون تستحق وقت القبض (2107 → ضريبة المخرجات)، والإشعار يرجّعها عند الرد */
    private function prepaymentInvoice(Invoice $inv): void
    {
        $kind = $inv->kind;
        if ($inv->status !== 'issued') {
            $this->remove($inv, $kind);

            return;
        }
        $s = $kind === 'prepayment' ? 1 : -1;
        $vat = (float) $inv->vat;
        $ctx = ['branch_id' => $inv->branch_id, 'department_id' => $inv->department_id];
        $this->write($inv, $kind, $inv->establishment_id, $inv->branch_id, $inv->issued_at ?? $inv->created_at,
            ($kind === 'prepayment' ? 'فاتورة دفعة مقدمة ' : 'إشعار دائن دفعة مقدمة ').$inv->number.($inv->party ? ' — '.$inv->party->name : ''), $inv->number, [
                ['customer_deposits', $s * $vat, 'party_id' => $inv->party_id, 'description' => 'ضريبة الدفعة المقدمة'] + $ctx,
                ['vat_output', -$s * $vat] + $ctx,
            ], $inv->user_id);
    }

    /** نقاط بدون فاتورة: منح/خصم يدوي أو انتهاء صلاحية (الانتهاء يرجّع المصروف) */
    /** المرفوض من مطالبة التأمين: يخفض الإيراد (مرفوضات التأمين) ويقفل ذمة الشركة بقدره. السداد سند قبض عادي */
    public function insuranceClaim(InsuranceClaim $c): void
    {
        $rejected = (float) $c->rejected;
        if ($rejected < 0.005 || in_array($c->status, ['draft', 'submitted'], true)) {
            $this->remove($c, 'insurance_claim');

            return;
        }
        $c->loadMissing('company');
        $this->write($c, 'insurance_claim', $c->establishment_id, null, $c->responded_at ?? $c->updated_at,
            'مرفوضات مطالبة التأمين '.$c->number.' — '.$c->company->name, $c->number, [
                ['insurance_rejections', $rejected],
                ['receivable', -$rejected, 'party_id' => $c->company->party_id],
            ], $c->user_id);
    }

    /** كاش باك بلا فاتورة: تعديل يدوي أو انتهاء صلاحية (الانتهاء يعكس المصروف) */
    public function cashback(CashbackTransaction $t): void
    {
        $this->write($t, 'cashback', $t->establishment_id, null, $t->created_at,
            ($t->type === 'expire' ? 'انتهاء كاش باك' : 'تعديل كاش باك').' — '.($t->party?->name ?? ''), null, [
                ['cashback_expense', (float) $t->amount, 'description' => $t->note],
                ['cashback_liability', -(float) $t->amount, 'party_id' => $t->party_id],
            ], $t->user_id);
    }

    public function loyalty(LoyaltyTransaction $t): void
    {
        $signed = $t->points > 0 ? (float) $t->value : -(float) $t->value;
        $this->write($t, 'loyalty', $t->establishment_id, null, $t->created_at,
            (['expire' => 'انتهاء نقاط ولاء', 'birthday' => 'هدية عيد ميلاد بنقاط الولاء', 'signup' => 'مكافأة التسجيل بنقاط الولاء', 'goal' => 'مكافأة هدف الشراء بنقاط الولاء', 'referral' => 'مكافأة إحالة بنقاط الولاء', 'referral_bonus' => 'ترحيب بعميل مُحال بنقاط الولاء', 'referral_reverse' => 'سحب مكافأة إحالة', 'cashout' => 'تحويل نقاط إحالة إلى مال'][$t->type] ?? 'تعديل نقاط ولاء').' — '.($t->party?->name ?? ''), null, [
                ['loyalty_expense', $signed, 'description' => $t->note],
                ['loyalty_liability', -$signed, 'party_id' => $t->party_id],
            ], $t->user_id);
    }

    /**
     * حركة بطاقة بدون فاتورة ولا صندوق: الإصدار الترويجي (مصروف ↔ التزام)، والانتهاء والإلغاء بدون رد (التزام ↔ إيراد/عكس المصروف).
     * البيع والشحن والاسترداد النقدي قيود حركات الصندوق، والاستخدام داخل قيد الفاتورة.
     */
    public function giftCard(GiftCardTransaction $t): void
    {
        if ($t->invoice_id || $t->cash_movement_id || ! $t->counter) {
            $this->remove($t, 'gift_card');

            return;
        }
        $card = $t->card;
        $this->write($t, 'gift_card', $t->establishment_id, $t->branch_id, $t->created_at,
            (GiftCard::TX_TYPES[$t->type] ?? $t->type).' — '.(GiftCard::TYPES[$card->type] ?? '').' '.$card->maskedCode(), $card->maskedCode(), [
                ['gift_cards', -(float) $t->amount, 'branch_id' => $t->branch_id],
                [$t->counter, (float) $t->amount, 'branch_id' => $t->branch_id, 'description' => $t->note],
            ], $t->user_id);
    }

    public function purchase(Purchase $p): void
    {
        $kind = in_array($p->kind, ['return', 'purchase_return'], true) ? 'purchase_return' : 'purchase';
        if ($p->status !== 'received') {
            $this->remove($p, $kind);

            return;
        }
        $s = $kind === 'purchase' ? 1 : -1;
        $total = (float) $p->total;
        $vat = (float) $p->vat;
        $stock = $this->stockValue($p);
        $nonStocked = $s * (float) $p->items()->whereHas('product', fn ($q) => $q->where('type', '!=', 'stock'))->get()
            ->sum(fn ($i) => (float) $i->line_total - (float) $i->vat);
        $residual = $s * ($total - $vat) - $stock - $nonStocked;
        $ctx = ['branch_id' => $p->branch_id];
        $this->write($p, $kind, $p->establishment_id, $p->branch_id, $p->purchase_date ?? $p->created_at,
            ($kind === 'purchase' ? 'فاتورة مشتريات ' : 'مردود مشتريات ').$p->number.' — '.($p->supplier?->name ?? ''), $p->supplier_invoice_number ?: $p->number, [
                ['inventory', $stock] + $ctx,
                ['expense_supplies', $nonStocked, 'description' => 'أصناف غير مخزنية'] + $ctx,
                ['inventory_adjustment', $residual, 'description' => 'فرق تخصيص الخصم/التقريب'] + $ctx,
                ['vat_input', $s * $vat] + $ctx,
                ['payable', -$s * $total, 'party_id' => $p->party_id] + $ctx,
                // المخصوم من الدفعة المقدمة لأمر الشراء يسدّد جزء من الفاتورة
                ['payable', (float) $p->advance_applied, 'party_id' => $p->party_id, 'description' => 'خصم من الدفعة المقدمة'] + $ctx,
                ['supplier_advances', -(float) $p->advance_applied, 'party_id' => $p->party_id] + $ctx,
            ], $p->user_id);
    }

    /** تحويل باقي الدفعة المقدمة لرصيد المورد (الصرف والاسترداد قيود حركات الصندوق) */
    public function purchaseOrderAdvance(PurchaseOrderAdvance $a): void
    {
        if ($a->kind !== 'credited') {
            $this->remove($a, 'supplier_advance');

            return;
        }
        $ctx = ['branch_id' => $a->branch_id];
        $po = $a->purchaseOrder;
        $this->write($a, 'supplier_advance', $a->establishment_id, $a->branch_id, $a->created_at,
            'تحويل دفعة مقدمة لرصيد المورد — '.$po?->number, $po?->number, [
                ['payable', (float) $a->amount, 'party_id' => $a->party_id] + $ctx,
                ['supplier_advances', -(float) $a->amount, 'party_id' => $a->party_id] + $ctx,
            ], $a->user_id);
    }

    public function movement(CashMovement $m): void
    {
        $fin = FinancialAccount::withTrashed()->find($m->financial_account_id);
        if (! $fin || in_array($m->source_type, ['fixed_asset', 'eos_settlement'], true)) {
            // دفع/قبض الأصول الثابتة والمخالصات داخل قيد المستند نفسه (مع الضريبة/الأرباح أو المخصص والسلف)
            $this->remove($m, 'cash');

            return;
        }
        $signed = ($m->direction === 'in' ? 1 : -1) * (float) $m->amount;
        $counter = match ($m->category) {
            // مقبوضات مبيعات بدون فاتورة (بيانات قديمة/مستوردة) تنزل إيراد مباشرة
            'sale', 'sale_return' => $m->source_type || $m->party_id ? 'receivable' : ($m->category === 'sale' ? 'sales' : 'sales_returns'),
            'customer_payment' => 'receivable',
            'customer_deposit', 'customer_deposit_refund' => 'customer_deposits',
            'rental_security', 'rental_security_refund' => 'rental_security',
            'gift_card', 'gift_card_refund' => 'gift_cards',
            // صرف نقاط الإحالة (TAS-2974): حركة النقاط تعكس المصروف بقيمتها في الالتزام، والدفع يعيده بالمبلغ المدفوع
            'loyalty_cashout' => 'loyalty_expense',
            'prepaid_expense' => 'prepaid_expenses',
            'supplier_advance', 'supplier_advance_refund' => 'supplier_advances',
            'advance' => 'employee_advances',
            'vat' => 'vat_payable',
            'purchase', 'supplier_payment' => 'payable',
            'expense' => match (true) {
                $m->source_type === 'payroll_run' => 'salaries_payable',
                $m->source_type === 'account_transfer' => 'transfer_fees',
                default => 'expense_'.($m->expense_type ?: 'other'),
            },
            'income' => 'income_'.($m->expense_type ?: 'other'),
            'deposit', 'withdrawal' => 'owner_current',
            'transfer' => 'transfer_clearing',
            'cash_over_short' => 'cash_over_short',
            default => 'owner_current',
        };
        $ctx = ['branch_id' => $m->branch_id, 'department_id' => $m->department_id];
        $party = in_array($counter, ['receivable', 'payable', 'customer_deposits', 'supplier_advances', 'rental_security'], true) ? $m->party_id : null;
        $this->write($m, 'cash', $m->establishment_id, $m->branch_id, $m->created_at,
            (CashMovement::CATEGORIES[$m->category] ?? $m->category).($m->description ? ' — '.$m->description : ''), $m->reference, [
                [Chart::forFinancial($fin)->id, $signed] + $ctx,
                [$counter, -$signed, 'party_id' => $party] + $ctx,
            ], $m->user_id);
    }

    /** تقديم الإقرار: يقفل رصيد ضريبة المخرجات والمدخلات حتى نهاية الفترة إلى صافي المستحق للهيئة */
    public function vatReturn(VatReturn $r): void
    {
        $this->write($r, 'vat_settlement', $r->establishment_id, null, $r->period_end,
            'تسوية إقرار ضريبة القيمة المضافة — '.$r->label().($r->reference ? ' (إقرار '.$r->reference.')' : ''), $r->reference ?: 'VAT-'.$r->period_start->format('Y-m'), [
                ['vat_output', (float) $r->books_output],
                ['vat_input', -(float) $r->books_input],
                ['vat_payable', -$r->booksNet()],
            ], $r->user_id);
    }

    /** شراء الأصل (من حساب أو رصيد افتتاحي) واستبعاده (بيع/إتلاف) */
    public function fixedAsset(FixedAsset $a): void
    {
        $ctx = ['branch_id' => $a->branch_id, 'department_id' => $a->department_id];
        $cost = (float) $a->cost;
        $lines = [[$a->ledgerKey(), $cost] + $ctx];
        if ($a->funding === 'opening') {
            $lines[] = ['accumulated_depreciation', -(float) $a->opening_accumulated, 'description' => 'إهلاك سابق'] + $ctx;
            $lines[] = ['opening_equity', -($cost - (float) $a->opening_accumulated)] + $ctx;
        } else {
            $fin = FinancialAccount::withTrashed()->find($a->financial_account_id);
            $lines[] = ['vat_input', (float) $a->vat] + $ctx;
            $lines[] = [$fin ? Chart::forFinancial($fin)->id : 'transfer_clearing', -($cost + (float) $a->vat)] + $ctx;
        }
        $this->write($a, 'asset_purchase', $a->establishment_id, $a->branch_id, $a->acquired_on,
            ($a->funding === 'opening' ? 'أصل ثابت قائم (افتتاحي) ' : 'شراء أصل ثابت ').$a->code.' — '.$a->name, $a->supplier_invoice ?: $a->code, $lines, $a->user_id);

        if ($a->status !== 'disposed') {
            $this->remove($a, 'asset_disposal');

            return;
        }
        $acc = $a->accumulated();
        $proceeds = (float) $a->disposal_amount;
        $gain = round($proceeds - ($cost - $acc), 2);
        $fin = $a->disposal_account_id ? FinancialAccount::withTrashed()->find($a->disposal_account_id) : null;
        $this->write($a, 'asset_disposal', $a->establishment_id, $a->branch_id, $a->disposed_on,
            ($a->disposal_type === 'sale' ? 'بيع أصل ثابت ' : 'إتلاف أصل ثابت ').$a->code.' — '.$a->name, $a->code, [
                ['accumulated_depreciation', $acc] + $ctx,
                [$fin ? Chart::forFinancial($fin)->id : 'transfer_clearing', $proceeds] + $ctx,
                [$a->ledgerKey(), -$cost] + $ctx,
                [$gain >= 0 ? 'gain_on_disposal' : 'loss_on_disposal', -$gain] + $ctx,
            ], $a->user_id);
    }

    /** إهلاك شهر: مصروف الإهلاك لكل أصل بفرعه وقسمه، مقابل مجمع الإهلاك */
    public function depreciation(DepreciationRun $run): void
    {
        $lines = [];
        foreach ($run->lines()->with('asset')->get() as $l) {
            $ctx = ['branch_id' => $l->asset->branch_id, 'department_id' => $l->asset->department_id];
            $lines[] = ['depreciation', (float) $l->amount] + $ctx;
            $lines[] = ['accumulated_depreciation', -(float) $l->amount] + $ctx;
        }
        $end = Carbon::createFromFormat('Y-m-d', $run->month.'-01', config('app.display_timezone'))->endOfMonth();
        $this->write($run, 'depreciation', $run->establishment_id, null, $end, 'إهلاك الأصول الثابتة — '.$run->monthLabel(), 'DEP-'.$run->month, $lines, $run->user_id);
    }

    /** إطفاء شهر من مصروف مدفوع مقدمًا على حساب نوع المصروف بفرعه وقسمه */
    public function amortization(PrepaidAmortization $a): void
    {
        $p = $a->prepaid;
        $ctx = ['branch_id' => $p->branch_id, 'department_id' => $p->department_id];
        $this->write($a, 'amortization', $p->establishment_id, $p->branch_id, $a->date(),
            ($a->is_early_close ? 'إنهاء مبكر لمصروف مقدم ' : 'إطفاء مصروف مقدم ').$p->number.' — '.$p->description.' ('.$a->month.')', $p->number, [
                ['expense_'.$p->expense_type, (float) $a->amount] + $ctx,
                ['prepaid_expenses', -(float) $a->amount] + $ctx,
            ], $p->user_id);
    }

    /** مخصص نهاية الخدمة لشهر: الفرق في المستحق لكل موظف بفرعه وقسمه، والخدمة السابقة لأول ترحيل على الأرصدة الافتتاحية */
    public function eosAccrual(EosRun $run): void
    {
        $lines = [];
        foreach ($run->lines()->get() as $l) {
            $ctx = ['branch_id' => $l->branch_id, 'department_id' => $l->department_id];
            $lines[] = ['eos_expense', (float) $l->amount] + $ctx;
            $lines[] = ['opening_equity', (float) $l->opening, 'description' => 'خدمة سابقة قبل أول ترحيل'] + $ctx;
            $lines[] = ['eos_provision', -((float) $l->amount + (float) $l->opening)] + $ctx;
        }
        $end = Carbon::createFromFormat('Y-m-d', $run->month.'-01', config('app.display_timezone'))->endOfMonth();
        $this->write($run, 'eos_accrual', $run->establishment_id, null, $end, 'مخصص مكافأة نهاية الخدمة — '.$run->monthLabel(), 'EOSP-'.$run->month, $lines, $run->user_id);
    }

    /** المخالصة: إقفال مخصص الموظف + فرق المكافأة على المصروف + بدل الإجازات، ناقص السلف، والصافي من الحساب المالي */
    public function eosSettlement(EosSettlement $s): void
    {
        if ($s->status !== 'paid') {
            $this->remove($s, 'eos_settlement');

            return;
        }
        $ctx = ['branch_id' => $s->branch_id, 'department_id' => $s->department_id];
        $fin = $s->financial_account_id ? FinancialAccount::withTrashed()->find($s->financial_account_id) : null;
        $provision = (float) $s->provision;
        $this->write($s, 'eos_settlement', $s->establishment_id, $s->branch_id, $s->end_date,
            'مخالصة نهائية '.$s->number.' — '.$s->employee()->value('name').' ('.$s->reasonLabel().')', $s->number, [
                ['eos_provision', $provision, 'description' => 'إقفال مخصص الموظف'] + $ctx,
                ['eos_expense', round((float) $s->award - $provision, 2), 'description' => 'فرق المكافأة عن المخصص'] + $ctx,
                ['expense_salaries', round((float) $s->leave_amount + (float) $s->other_dues, 2), 'description' => 'بدل الإجازات ومستحقات أخرى'] + $ctx,
                ['employee_advances', -(float) $s->advance_deduction, 'description' => 'استرداد السلف القائمة'] + $ctx,
                ['expense_salaries', -(float) $s->other_deductions, 'description' => 'استقطاعات أخرى'] + $ctx,
                [$fin ? Chart::forFinancial($fin)->id : 'salaries_payable', -(float) $s->net] + $ctx,
            ], $s->user_id);
    }

    public function payroll(PayrollRun $run): void
    {
        if (! in_array($run->status, ['approved', 'paid'], true)) {
            $this->remove($run, 'payroll');

            return;
        }
        $lines = [];
        foreach ($run->items()->get() as $i) {
            $ctx = ['branch_id' => $i->branch_id, 'department_id' => $i->department_id];
            $net = (float) $i->net;
            $gosiEe = (float) $i->gosi_employee;
            $gosiEr = (float) $i->gosi_employer;
            $advance = (float) $i->advance_deduction; // أقساط السلف
            // الغياب والتأخير والجزاءات تنقص التكلفة نفسها، فالمصروف = الصافي + حصة الموظف في التأمينات + أقساط السلف
            $lines[] = ['expense_salaries', $net + $gosiEe + $advance] + $ctx;
            $lines[] = ['expense_gosi', $gosiEr] + $ctx;
            $lines[] = ['salaries_payable', -$net] + $ctx;
            $lines[] = ['gosi_payable', -($gosiEe + $gosiEr)] + $ctx;
            $lines[] = ['employee_advances', -$advance, 'description' => 'استرداد أقساط سلف'] + $ctx;
        }
        // الاستحقاق بتاريخ آخر يوم في شهر المسير (أو تاريخ الاعتماد لو قبله)
        $approved = Carbon::parse($run->approved_at ?? $run->updated_at)->timezone(config('app.display_timezone'));
        $monthEnd = rescue(fn () => Carbon::createFromFormat('Y-m-d', $run->month.'-01', config('app.display_timezone'))->endOfMonth(), $approved, false);
        $this->write($run, 'payroll', $run->establishment_id, $run->branch_id, $monthEnd->lt($approved) ? $monthEnd : $approved,
            'استحقاق رواتب '.$run->monthLabel().' ('.$run->number.')', $run->number, $lines, $run->approved_by);
    }

    /** الرصيد اللي كان في الحساب قبل أول حركة = قيد افتتاحي مقابل الأرصدة الافتتاحية */
    /** الرصيد الافتتاحي للعميل/المورد: ذمم مدينة أو دائنة مقابل الأرصدة الافتتاحية */
    /**
     * كشف تسوية تاجر لدى شركة الشحن (TAS-3370) عند دفعه: المحصَّل من شحناته يدخل الحساب المالي، والصافي يخرج منه للتاجر
     * (أو يدخله إن كان عليه)، والفرق رسوم الشحن إيراد خدمات.
     */
    public function codRemittance(CodRemittance $r): void
    {
        $fin = $r->financial_account_id ? FinancialAccount::withTrashed()->find($r->financial_account_id) : null;
        if ($r->status !== 'paid' || ! $fin) {
            $this->remove($r, 'cod_remittance');

            return;
        }
        $account = Chart::forFinancial($fin)->id;
        $this->write($r, 'cod_remittance', $r->establishment_id, null, $r->paid_at, 'كشف تسوية '.$r->number.' — '.$r->party()->value('name'), $r->number, [
            [$account, (float) $r->collected, 'description' => 'المحصَّل عند التسليم'],
            [$account, -(float) $r->net, 'description' => 'صافي التاجر'],
            ['income_service', -(float) $r->fees, 'description' => 'رسوم الشحن', 'party_id' => null],
        ], $r->user_id);
    }

    /**
     * تسوية نقاط لفين الشهرية عند دفعها (TAS-3375): تصفّي «حساب نقاط لفين» بصافي التسوية مقابل الحساب المالي للمتجر.
     * الصافي الموجب (المستبدل أكثر من الرسوم) يدخل الحساب، والسالب يخرج منه للفين.
     */
    public function lfeenSettlement(\App\Models\LfeenSettlement $s): void
    {
        $fin = $s->financial_account_id ? FinancialAccount::withTrashed()->find($s->financial_account_id) : null;
        if ($s->status !== 'paid' || ! $fin || abs((float) $s->net) < 0.005) {
            $this->remove($s, 'lfeen_settlement');

            return;
        }
        $label = 'تسوية نقاط لفين '.$s->number;
        $this->write($s, 'lfeen_settlement', $s->establishment_id, null, $s->paid_at, $label, $s->reference ?: $s->number, [
            [Chart::forFinancial($fin)->id, (float) $s->net, 'description' => $label],
            ['lfeen_points_account', -(float) $s->net, 'description' => $label],
        ], null);
    }

    /**
     * حركة رصيد خدمات لفين (TAS-3762): «رصيد خدمات لفين» أصل يزيد بالشحن ويقل بالدفع منه.
     * الشحن بالبطاقة أو التحويل البنكي على جارٍ المالك (دفعه المالك)، والتحويل من محفظة المدفوعات على وسيط التحويلات،
     * والدفع على «اشتراكات وخدمات لفين» (والبوليصة على مصروف النقل)، والاسترداد يعكس الأصل، وتعديل المنصة إيراد أو مصروف متنوع.
     */
    public function serviceWallet(\App\Models\ServiceWalletEntry $e): void
    {
        $amount = (float) $e->amount;
        $spend = fn (string $type) => $type === 'shipment' ? 'expense_transport' : 'lfeen_services_expense';
        $other = match ($e->type) {
            'topup' => 'owner_current',
            'transfer' => 'transfer_clearing',
            'refund' => $spend((string) ($e->refund_of_id ? \App\Models\ServiceWalletEntry::query()->whereKey($e->refund_of_id)->value('type') : 'service')),
            'adjust' => $amount > 0 ? 'income_other' : 'expense_other',
            default => $spend($e->type),
        };
        $label = 'رصيد خدمات لفين — '.(\App\Models\ServiceWalletEntry::TYPES[$e->type] ?? $e->type).($e->note ? ': '.$e->note : '');
        $this->write($e, 'service_wallet', $e->establishment_id, null, $e->created_at, mb_substr($label, 0, 250), $e->reference, [
            ['lfeen_service_balance', $amount, 'description' => $label],
            [$other, -$amount, 'description' => $label, 'party_id' => null],
        ], $e->user_id);
    }

    public function partyOpening(Party $p): void
    {
        $amount = (float) $p->opening_balance;
        if (! $amount || $p->trashed()) {
            $this->remove($p, 'party_opening');

            return;
        }
        // عليه لنا → ذمم مدينة (عميل)، له علينا → ذمم دائنة (مورد)؛ المورد فقط يبقى على الدائنة بالاتجاهين
        $account = $p->is_supplier && (! $p->is_customer || $amount < 0) ? 'payable' : 'receivable';
        $this->write($p, 'party_opening', $p->establishment_id, null, $p->opening_balance_on ?? $p->created_at, 'رصيد افتتاحي — '.$p->name, $p->code, [
            [$account, $amount, 'party_id' => $p->id],
            ['opening_equity', -$amount],
        ], null, 'opening');
    }

    public function openingCash(FinancialAccount $fa): void
    {
        $account = Chart::forFinancial($fa);
        $net = (float) CashMovement::where('financial_account_id', $fa->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) AS n")->value('n');
        $opening = round((float) $fa->balance - $net, 2);
        $this->write($fa, 'opening_cash', $fa->establishment_id, $fa->branch_id, $fa->created_at, 'رصيد افتتاحي — '.$fa->name, null, [
            [$account->id, $opening, 'branch_id' => $fa->branch_id],
            ['opening_equity', -$opening, 'branch_id' => $fa->branch_id],
        ], null, 'opening');
    }

    /** حركات المخزون اللي مالها فاتورة: كل سبب على حسابه المقابل */
    public function stock(Model $source): void
    {
        $query = $source instanceof StockMovement
            ? StockMovement::whereKey($source->id)
            : StockMovement::where('source_type', $source->getMorphClass())->where('source_id', $source->getKey());
        $rows = $query->join('locations', 'locations.id', '=', 'stock_movements.location_id')
            ->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->selectRaw('stock_movements.reason, locations.branch_id, branches.establishment_id, SUM(stock_movements.quantity * stock_movements.unit_cost) AS value, MAX(stock_movements.created_at) AS at')
            ->groupBy('stock_movements.reason', 'locations.branch_id', 'branches.establishment_id')->get();
        if ($rows->isEmpty()) {
            $this->remove($source, 'stock');

            return;
        }
        $counterFor = fn (string $reason) => match ($reason) {
            'manual_fill' => 'opening_equity',
            'waste' => 'inventory_loss',
            'count' => 'count_variance',
            'transfer_out', 'transfer_in', 'transfer_reject', 'transfer_cancel' => 'inventory_loss',
            default => 'inventory_adjustment',
        };
        $lines = [];
        foreach ($rows as $r) {
            $v = (float) $r->value;
            $lines[] = ['inventory', $v, 'branch_id' => $r->branch_id];
            $lines[] = [$counterFor($r->reason), -$v, 'branch_id' => $r->branch_id];
        }
        $labels = ['stock_order' => 'أمر مخزون', 'transfer' => 'تحويل مخزون', 'stock_count' => 'جرد مخزون', 'stock_batch' => 'إتلاف دفعة', 'data_import' => 'رصيد افتتاحي — استيراد'];
        $number = $source->number ?? $source->batch_no ?? null;
        $label = $source instanceof StockMovement ? 'تسوية كمية — '.($source->product?->name ?? '') : ($labels[$source->getMorphClass()] ?? 'مخزون').($number ? ' '.$number : '');
        $branches = $rows->pluck('branch_id')->unique();
        $this->write($source, 'stock', (int) $rows->first()->establishment_id, $branches->count() === 1 ? $branches->first() : null,
            $rows->max('at'), $label, $number, $lines, $source->user_id ?? $source->created_by ?? null);
    }

    /** إعادة تقييم الكمية الموجودة عند تغيّر متوسط التكلفة (BUG-3571): المخزون مقابل تسويات المخزون */
    public function revaluation(CostRevaluation $r): void
    {
        $v = (float) $r->value;
        $this->write($r, 'stock', (int) $r->establishment_id, null, $r->created_at,
            __(CostRevaluation::REASONS[$r->reason] ?? 'تسوية تقييم المخزون').' — '.($r->product?->name ?? ''), null,
            [['inventory', $v], ['inventory_adjustment', -$v]], $r->user_id);
    }

    /**
     * المخزون اللي دخل بدون أي حركة (أرصدة قديمة): يتقيّم بحيث رصيد المخزون في الدفاتر
     * = الكمية الحالية × متوسط التكلفة الحالي بعد كل الحركات اللي جت بعده (المتوسط المرجّح
     * اتحسب على الكمية القديمة بتكلفتها الأصلية، فتقييمها بالمتوسط الحالي لوحده يسيب فرق).
     */
    public function openingStock(Establishment $est): void
    {
        $open = DB::table('stock_levels')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->where('branches.establishment_id', $est->id)
            ->selectRaw('locations.branch_id, stock_levels.product_id, products.cost, stock_levels.quantity - COALESCE((SELECT SUM(sm.quantity) FROM stock_movements sm WHERE sm.location_id = stock_levels.location_id AND sm.product_id = stock_levels.product_id), 0) AS qty')
            ->get()->filter(fn ($r) => abs((float) $r->qty) > 0.0001);
        // تصحيح كل صنف: (كميات حركاته × المتوسط الحالي) − قيم حركاته الفعلية — يتحمّله فرع أكبر رصيد قديم
        $moves = DB::table('stock_movements')->whereIn('product_id', $open->pluck('product_id')->unique())
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) q, SUM(quantity * unit_cost) v')->get()->keyBy('product_id');
        // إعادة التقييم لها قيودها (BUG-3571)، فلا تُحسب مرتين في التصحيح
        $revalued = CostRevaluation::whereIn('product_id', $open->pluck('product_id')->unique())->groupBy('product_id')->selectRaw('product_id, SUM(value) v')->pluck('v', 'product_id');
        $values = [];
        foreach ($open->groupBy('product_id') as $productId => $rs) {
            $cost = (float) $rs->first()->cost;
            $m = $moves[$productId] ?? null;
            $fix = ($m ? (float) $m->q * $cost - (float) $m->v : 0.0) - (float) ($revalued[$productId] ?? 0);
            foreach ($rs as $r) {
                $values[$r->branch_id] = ($values[$r->branch_id] ?? 0) + (float) $r->qty * $cost;
            }
            $main = $rs->sortByDesc(fn ($r) => (float) $r->qty)->first()->branch_id;
            $values[$main] += $fix;
        }
        $rows = collect($values)->map(fn ($v, $b) => (object) ['branch_id' => $b, 'value' => round($v, 2)])->values();
        $lines = [];
        foreach ($rows as $r) {
            $lines[] = ['inventory', (float) $r->value, 'branch_id' => $r->branch_id];
            $lines[] = ['opening_equity', -(float) $r->value, 'branch_id' => $r->branch_id];
        }
        $this->write($est, 'opening_stock', $est->id, null, $est->created_at, 'مخزون افتتاحي (أرصدة بدون حركات)', null, $lines, null, 'opening');
    }

    // ───────────────────────── الكتابة ─────────────────────────

    private function stockValue(Model $doc): float
    {
        return round((float) StockMovement::where('source_type', $doc->getMorphClass())->where('source_id', $doc->getKey())
            ->selectRaw('COALESCE(SUM(quantity * unit_cost), 0) AS v')->value('v'), 2);
    }

    public function remove(Model $source, string $kind): void
    {
        JournalEntry::where(['source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(), 'source_kind' => $kind])->delete();
    }

    /**
     * @param  array  $lines  [account (system_key|id), signed amount (+ مدين / - دائن), party_id?, branch_id?, department_id?, description?]
     */
    public function write(Model $source, string $kind, int $establishmentId, $branchId, $date, string $description, ?string $reference, array $lines, ?int $userId, string $entryKind = 'auto'): ?JournalEntry
    {
        $rows = [];
        foreach ($lines as $line) {
            $amount = round((float) $line[1], 2);
            if (abs($amount) < 0.005) {
                continue;
            }
            $accountId = is_int($line[0]) ? $line[0] : $this->accountId($establishmentId, $line[0]);
            $k = implode('|', [$accountId, $line['party_id'] ?? '', $line['branch_id'] ?? '', $line['department_id'] ?? '', $line['description'] ?? '']);
            $rows[$k] ??= ['ledger_account_id' => $accountId, 'party_id' => $line['party_id'] ?? null, 'branch_id' => $line['branch_id'] ?? null,
                'department_id' => $line['department_id'] ?? null, 'description' => $line['description'] ?? null, 'amount' => 0];
            $rows[$k]['amount'] = round($rows[$k]['amount'] + $amount, 2);
        }
        $rows = array_filter($rows, fn ($r) => abs($r['amount']) >= 0.005);
        $diff = round(array_sum(array_column($rows, 'amount')), 2);
        if (abs($diff) >= 0.005) {
            throw new RuntimeException("قيد غير متوازن ({$diff}) للمستند {$source->getMorphClass()}#{$source->getKey()}");
        }

        $existing = JournalEntry::where(['source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(), 'source_kind' => $kind])->first();
        if (! $rows) {
            if ($existing) {
                $existing->delete();
                $this->touchYear($establishmentId, $kind, $existing->entry_date->toDateString());
            }

            return null;
        }
        $total = round(array_sum(array_map(fn ($r) => max(0, $r['amount']), $rows)), 2);
        $attrs = [
            'establishment_id' => $establishmentId, 'branch_id' => $branchId,
            'entry_date' => Carbon::parse($date ?? now())->timezone(config('app.display_timezone'))->toDateString(),
            'kind' => $entryKind, 'description' => mb_substr($description, 0, 500), 'reference' => $reference ? mb_substr($reference, 0, 100) : null,
            'total' => $total, 'user_id' => $userId,
        ];

        $oldDate = $existing?->entry_date?->toDateString();

        return DB::transaction(function () use ($existing, $attrs, $rows, $source, $kind, $establishmentId, $oldDate) {
            $entry = $existing ?? new JournalEntry([
                'number' => DocumentNumber::next($establishmentId, null, 'journal'),
                'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(), 'source_kind' => $kind,
            ]);
            $entry->fill($attrs)->save();
            $entry->lines()->delete();
            $entry->lines()->createMany(array_map(fn ($r) => [
                'ledger_account_id' => $r['ledger_account_id'], 'party_id' => $r['party_id'], 'branch_id' => $r['branch_id'],
                'department_id' => $r['department_id'], 'description' => $r['description'],
                'debit' => max(0, $r['amount']), 'credit' => max(0, -$r['amount']),
            ], array_values($rows)));
            $this->touchYear($establishmentId, $kind, $entry->entry_date->toDateString(), $oldDate);

            return $entry;
        });
    }

    /** قيد داخل سنة مالية مقفلة اتغيّر → قيد إقفالها يتحدّث (أثناء إعادة الترحيل تتحدّث كلها في الآخر) */
    private bool $rebuilding = false;

    private function touchYear(int $establishmentId, string $kind, ?string ...$dates): void
    {
        if ($kind === 'closing' || $this->rebuilding) {
            return;
        }
        foreach (array_unique(array_filter($dates)) as $date) {
            app(YearEnd::class)->refreshFor($establishmentId, $date);
        }
    }

    public function accountId(int $establishmentId, string $key): int
    {
        if (! isset($this->keys[$establishmentId])) {
            Chart::ensure($establishmentId);
            $this->keys[$establishmentId] = LedgerAccount::where('establishment_id', $establishmentId)->whereNotNull('system_key')->pluck('id', 'system_key')->all();
        }
        if (! isset($this->keys[$establishmentId][$key])) {
            // نوع مصروف/دخل جديد ما له حساب
            $fallback = str_starts_with($key, 'income_') ? 'income_other' : (str_starts_with($key, 'expense_') ? 'expense_other' : null);
            if (! $fallback || ! isset($this->keys[$establishmentId][$fallback])) {
                throw new RuntimeException("حساب النظام «{$key}» غير موجود في دليل الحسابات");
            }

            return $this->keys[$establishmentId][$fallback];
        }

        return $this->keys[$establishmentId][$key];
    }
}
