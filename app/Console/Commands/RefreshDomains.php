<?php

namespace App\Console\Commands;

use App\Models\EstablishmentDomain;
use Illuminate\Console\Command;

/**
 * الفحص الدوري للنطاقات (TAS-2769): ما لم يكتمل (DNS أو الشهادة) خلال 14 يومًا من آخر حفظ يُفحص كل 5 دقائق،
 * فتتحدث حالته وحدها دون زر «تحقق الآن»، والمكتمل يُعاد فحص شهادته يوميًا.
 */
class RefreshDomains extends Command
{
    protected $signature = 'domains:refresh {--all : كل النطاقات المكتملة أيضًا}';

    protected $description = 'إعادة فحص سجل DNS وشهادة الأمان لنطاقات المنشآت';

    public function handle(): int
    {
        $n = 0;
        EstablishmentDomain::query()
            ->when(! $this->option('all'), fn ($q) => $q->where(fn ($w) => $w->whereNull('verified_at')->orWhereNull('ssl_ok_at'))->where('updated_at', '>=', now()->subDays(14)))
            ->orderBy('id')->limit(200)->get()
            ->each(function (EstablishmentDomain $d) use (&$n) {
                rescue(fn () => $d->refreshStatus(), null, false);
                $n++;
            });
        $this->info("checked {$n}");

        return self::SUCCESS;
    }
}
