<?php

namespace App\Console\Commands;

use App\Models\InvoicePayment;
use App\Models\OnlinePayment;
use App\Payments\LfeenPayments\Payments as LfeenGateway;
use Illuminate\Console\Command;

/**
 * شبكة البطاقة للدفعات السابقة عبر لفين للمدفوعات (TAS-3933): تُقرأ من العملية لديه (payment_method_details) وتُحفظ على الدفعة
 * وعلى سطر دفع فاتورتها، فتظهر «Apple Pay (مدى)» بدل «Apple Pay». قراءة فقط لدى لفين، والرسوم المخصومة سابقًا لا تتغير.
 */
class BackfillCardNetworks extends Command
{
    protected $signature = 'payments:card-networks {--dry : اعرض النتيجة بلا حفظ}';

    protected $description = 'حفظ شبكة البطاقة (مدى، فيزا، ماستركارد) للدفعات السابقة من لفين للمدفوعات';

    public function handle(LfeenGateway $lfeen): int
    {
        $n = 0;
        OnlinePayment::withoutGlobalScopes()->where('provider', 'hyperpay')->whereNull('card_network')->whereNotNull('paid_at')
            ->where('gateway_id', 'like', 'pi_%')->orderBy('id')->limit(500)->get()
            ->each(function (OnlinePayment $p) use ($lfeen, &$n) {
                $fields = rescue(fn () => $lfeen->status($p)['fields'] ?? [], [], false);
                if (empty($fields['card_network'])) {
                    return;
                }
                $this->line("#{$p->id} {$p->brand} •••• {$p->last4} → {$fields['card_network']}");
                $n++;
                if ($this->option('dry')) {
                    return;
                }
                $p->update(array_filter(['card_network' => $fields['card_network'], 'card_bin' => $fields['card_bin'] ?? null]));
                InvoicePayment::where('meta->online_payment_id', $p->id)->get()
                    ->each(fn ($ip) => $ip->update(['meta' => ['network' => $fields['card_network']] + (array) $ip->meta]));
            });
        $this->info("updated {$n}");

        return self::SUCCESS;
    }
}
