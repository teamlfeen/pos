<?php

namespace App\Services;

use App\Accounting\Ledger;
use App\Models\CashbackTransaction;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\User;
use App\Support\Addons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الكاش باك (TAS-3373): مال يعود للعميل من مشترياته، مستقل عن النقاط وعن القسائم الترويجية.
 * - الكسب: نسبة من المدفوع بغير الكاش باك والنقاط، بنسبة الصنف إن حُددت، وإلا نسبة تصنيفه، وإلا النسبة العامة، بحد أعلى للفاتورة.
 * - الاستعمال: طريقة دفع «كاش باك» في نقطة البيع، بحد أقصى % من الفاتورة، للعميل المسجّل في المتجر نفسه فقط.
 * - المرتجع: يلغي الكاش باك المكتسب بنسبة المرتجع، ويرجّع المستعمل بنسبته (قبل النقد).
 * - الانتهاء: كل إضافة تنتهي بعد expiry_days، والخصومات تستهلك الأقرب انتهاءً أولًا.
 * القيد: الكسب من ح/مصروف الكاش باك (5225) إلى ح/التزام الكاش باك (2112)، والاستعمال من الالتزام إلى ح/العملاء، والانتهاء يعكس المصروف.
 */
class Cashback
{
    public const DEFAULTS = [
        'enabled' => false,
        'rate' => 2,            // % من المدفوع
        'max_per_invoice' => 0, // حد أعلى لكاش باك الفاتورة الواحدة (0 = بلا حد)
        'max_redeem_pct' => 100, // أقصى نسبة من الفاتورة تُسدّد بالكاش باك
        'expiry_days' => 90,    // 0 = لا ينتهي
        'categories' => [],     // {category_id: %}
        'products' => [],       // {product_id: %}
    ];

    public static function settings(Establishment $est): array
    {
        $s = array_merge(self::DEFAULTS, $est->settings['cashback'] ?? []);
        $s['enabled'] = (bool) $s['enabled'];
        foreach (['rate', 'max_per_invoice'] as $k) {
            $s[$k] = (float) $s[$k];
        }
        foreach (['max_redeem_pct', 'expiry_days'] as $k) {
            $s[$k] = (int) $s[$k];
        }
        foreach (['categories', 'products'] as $k) {
            $s[$k] = collect((array) $s[$k])->mapWithKeys(fn ($v, $id) => [(int) $id => (float) $v])->all();
        }

        return $s;
    }

    public static function enabled(Establishment $est): bool
    {
        $s = self::settings($est);

        return $s['enabled'] && Addons::on($est, 'loyalty');
    }

    /** أقصى مبلغ يُسدد بالكاش باك لهذا العميل في فاتورة بهذا الإجمالي */
    public function usable(?Party $party, float $total, Establishment $est): float
    {
        if (! $party || ! self::enabled($est) || (float) $party->cashback_balance <= 0) {
            return 0;
        }

        return round(min((float) $party->cashback_balance, $total * self::settings($est)['max_redeem_pct'] / 100), 2);
    }

    /** يتحقق من مبلغ الدفع بالكاش باك */
    public function check(?Party $party, float $amount, float $total, Establishment $est): void
    {
        if (! self::enabled($est)) {
            throw ValidationException::withMessages(['payments' => __('الكاش باك غير مفعّل.')]);
        }
        if (! $party || $party->establishment_id !== $est->id) {
            throw ValidationException::withMessages(['payments' => __('الدفع بالكاش باك يحتاج اختيار العميل.')]);
        }
        $max = $this->usable($party, $total, $est);
        if ($amount - $max > 0.004) {
            throw ValidationException::withMessages(['payments' => __('أقصى ما يُسدّد بالكاش باك في هذه الفاتورة :max.', ['max' => number_format($max, 2)])]);
        }
    }

    public function redeem(Invoice $invoice, Party $party, float $amount, User $user): void
    {
        $est = Establishment::find($invoice->establishment_id);
        $this->check($party->fresh(), $amount, abs((float) $invoice->total), $est);
        $this->record($party, 'redeem', -$amount, $user, $invoice);
    }

    /** كاش باك الفاتورة قبل الحد الأعلى: نسبة كل سطر (الصنف ثم التصنيف ثم العامة) على حصته من المدفوع بغير الكاش باك والنقاط */
    public static function forInvoice(Invoice $invoice, Establishment $est): float
    {
        $s = self::settings($est);
        $items = $invoice->items()->with('product:id,parent_id,category_id')->get(['id', 'product_id', 'line_total']);
        $gross = (float) $items->sum('line_total');
        if ($gross <= 0) {
            return 0;
        }
        $weighted = $items->sum(fn ($i) => (float) $i->line_total * self::rateFor($s, $i->product_id, $i->product?->allCategoryIds()) / 100);
        $excluded = (float) $invoice->payments()->whereIn('method', ['cashback', 'points'])->sum('amount');
        $amount = $weighted * max(0, (float) $invoice->total - $excluded) / max($gross, (float) $invoice->total);

        return round($s['max_per_invoice'] > 0 ? min($amount, $s['max_per_invoice']) : $amount, 2);
    }

    /** نسبة الصنف، ثم أول تصنيف له نسبة (الأساسي ثم الإضافية، TAS-3751)، ثم العامة */
    public static function rateFor(array $s, ?int $productId, int|array|null $categoryIds): float
    {
        foreach ((array) $categoryIds as $c) {
            if (isset($s['categories'][$c])) {
                return $s['products'][$productId] ?? $s['categories'][$c];
            }
        }

        return $s['products'][$productId] ?? $s['rate'];
    }

    public function earn(Invoice $invoice, User $user): float
    {
        $party = $invoice->party_id ? Party::find($invoice->party_id) : null;
        $est = Establishment::find($invoice->establishment_id);
        if (! $party || ! $party->is_customer || ! self::enabled($est)) {
            return 0;
        }
        $amount = self::forInvoice($invoice, $est);
        if ($amount < 0.01) {
            return 0;
        }
        $this->record($party, 'earn', $amount, $user, $invoice, $this->expiry(self::settings($est)));

        return $amount;
    }

    /** حصة المرتجع من الكاش باك المستعمل في الأصل، تُرد كاش باك (والباقي بطريقة الرد المختارة) */
    public function refundShare(Invoice $original, float $returnTotal): float
    {
        $used = (float) $original->payments()->where('method', 'cashback')->sum('amount');
        if ($used < 0.005 || (float) $original->total <= 0) {
            return 0;
        }
        $already = (float) CashbackTransaction::where('type', 'refund')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->select('id'))->sum('amount');

        return round(max(0, min($used - $already, $used * $returnTotal / (float) $original->total, $returnTotal)), 2);
    }

    public function refund(Invoice $note, Party $party, float $amount, User $user): void
    {
        $this->record($party, 'refund', $amount, $user, $note, $this->expiry(self::settings(Establishment::find($note->establishment_id))));
    }

    public function reverseEarned(Invoice $note, Invoice $original, User $user): float
    {
        $earned = (float) CashbackTransaction::where('invoice_id', $original->id)->where('type', 'earn')->sum('amount');
        if ($earned <= 0 || ! $original->party_id || (float) $original->total <= 0) {
            return 0;
        }
        $already = -(float) CashbackTransaction::where('type', 'reverse')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->select('id'))->sum('amount');
        $excluded = fn (Invoice $i) => (float) $i->payments()->whereIn('method', ['cashback', 'points'])->sum('amount');
        $base = max(0.01, (float) $original->total - $excluded($original));
        $amount = round(min($earned - $already, $earned * min(1, ((float) $note->total - $excluded($note)) / $base)), 2);
        if ($amount < 0.01) {
            return 0;
        }
        // قد يصير الرصيد سالبًا لو استعمله العميل قبل المرتجع؛ يُغطى من كسبه القادم
        $this->record(Party::find($original->party_id), 'reverse', -$amount, $user, $note);

        return $amount;
    }

    public function adjust(Party $party, float $amount, string $note, User $user): CashbackTransaction
    {
        $amount = round($amount, 2);
        if (abs($amount) < 0.01) {
            throw ValidationException::withMessages(['amount' => __('اكتب المبلغ.')]);
        }
        if ($amount < 0 && (float) $party->cashback_balance + $amount < -0.004) {
            throw ValidationException::withMessages(['amount' => __('رصيد الكاش باك للعميل :amount فقط.', ['amount' => number_format((float) $party->cashback_balance, 2)])]);
        }
        $s = self::settings(Establishment::find($party->establishment_id));

        return DB::transaction(fn () => $this->record($party, 'adjust', $amount, $user, null, $this->expiry($s), $note));
    }

    /** ينهي دفعات الكاش باك التي فات تاريخها (أمر cashback:expire يوميًا) */
    public function expire(?int $establishmentId = null): float
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $total = 0;
        CashbackTransaction::where('remaining', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<', $today)
            ->when($establishmentId, fn ($q) => $q->where('establishment_id', $establishmentId))
            ->orderBy('id')->get()->groupBy('party_id')
            ->each(function ($lots, $partyId) use (&$total) {
                DB::transaction(function () use ($lots, $partyId, &$total) {
                    $party = Party::lockForUpdate()->find($partyId);
                    // الدفعات بعد القفل: استبدال تزامن مع الأمر استهلكها فلا تُخصم مرتين (BUG-4339)
                    $lots = CashbackTransaction::whereKey($lots->modelKeys())->where('remaining', '>', 0)->lockForUpdate()->get();
                    if ($lots->isEmpty()) {
                        return;
                    }
                    $amount = round((float) $lots->sum('remaining'), 2);
                    $lots->each(fn ($l) => $l->update(['remaining' => 0]));
                    $party->decrement('cashback_balance', $amount);
                    $tx = CashbackTransaction::create([
                        'establishment_id' => $party->establishment_id, 'party_id' => $party->id, 'type' => 'expire',
                        'amount' => -$amount, 'balance_after' => $party->fresh()->cashback_balance,
                        'note' => 'انتهاء '.$lots->count().' دفعة كاش باك',
                    ]);
                    Ledger::queue($tx);
                    $total += $amount;
                });
            });

        return round($total, 2);
    }

    private function expiry(array $s): ?string
    {
        return $s['expiry_days'] > 0 ? now(config('app.display_timezone'))->addDays($s['expiry_days'])->toDateString() : null;
    }

    private function record(Party $party, string $type, float $amount, ?User $user, ?Invoice $invoice, ?string $expires = null, ?string $note = null): CashbackTransaction
    {
        $amount = round($amount, 2);
        $party = Party::lockForUpdate()->find($party->id);
        // التحقق قبل البيع قرأ الرصيد بلا قفل: بيعان متزامنان لنفس العميل لا يصرفان الرصيد نفسه مرتين
        if ($type === 'redeem' && (float) $party->cashback_balance + $amount < -0.004) {
            throw ValidationException::withMessages(['payments' => __('تغيّر رصيد العميل أثناء العملية ولم يعد يكفي (المتاح :balance). أعد المحاولة.', ['balance' => number_format((float) $party->cashback_balance, 2)])]);
        }
        // والخصم اليدوي كذلك: خصمان متزامنان لا يجعلان الرصيد سالبًا
        if ($type === 'adjust' && $amount < 0 && (float) $party->cashback_balance + $amount < -0.004) {
            throw ValidationException::withMessages(['amount' => __('رصيد الكاش باك للعميل :amount فقط.', ['amount' => number_format((float) $party->cashback_balance, 2)])]);
        }
        if ($amount < 0) {
            $this->consume($party, -$amount);
        }
        $party->increment('cashback_balance', $amount);

        $tx = CashbackTransaction::create([
            'establishment_id' => $party->establishment_id, 'party_id' => $party->id, 'invoice_id' => $invoice?->id,
            'type' => $type, 'amount' => $amount, 'remaining' => max(0, $amount),
            'expires_on' => $amount > 0 ? $expires : null, 'balance_after' => $party->fresh()->cashback_balance,
            'note' => $note, 'user_id' => $user?->id,
        ]);
        if (! $invoice) {
            Ledger::queue($tx); // كاش باك الفواتير داخل قيد الفاتورة
        }

        return $tx;
    }

    /** يستهلك الدفعات الأقرب انتهاءً أولًا (التي بلا انتهاء آخرًا) */
    private function consume(Party $party, float $amount): void
    {
        $lots = CashbackTransaction::where('party_id', $party->id)->where('remaining', '>', 0)
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get();
        foreach ($lots as $lot) {
            if ($amount < 0.005) {
                break;
            }
            $take = min($amount, (float) $lot->remaining);
            $lot->update(['remaining' => round((float) $lot->remaining - $take, 2)]);
            $amount = round($amount - $take, 2);
        }
    }
}
