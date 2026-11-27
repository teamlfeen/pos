<?php

namespace App\Reports;

use App\Models\Invoice;
use App\Models\User;
use App\Support\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** فلاتر التقرير بعد التحقق: المنشأة، الفروع المسموحة، الفترة، وباقي القيم */
class ReportContext
{
    public readonly int $estId;

    public readonly Collection $branchIds;

    public function __construct(public readonly Request $request, public readonly User $user, public readonly DateRange $range)
    {
        $this->estId = $user->establishment_id;
        $allowed = $user->branchIds();
        $branch = (int) $request->query('branch');
        $this->branchIds = $branch && $allowed->contains($branch) ? collect([$branch]) : $allowed;
    }

    public function int(string $key): ?int
    {
        $v = (int) $this->request->query($key);

        return $v > 0 ? $v : null;
    }

    public function str(string $key, array $allowed, ?string $default = null): ?string
    {
        $v = (string) $this->request->query($key);

        return in_array($v, $allowed, true) ? $v : $default;
    }

    /**
     * فواتير صادرة في الفترة والفروع + فلاتر القسم/الكاشير/العميل/الصندوق.
     * الافتراضي مستندات المبيعات فقط؛ تقارير الضريبة تمرر null عشان تشمل فواتير الدفعات المقدمة.
     */
    public function invoices(Builder $q, ?array $kinds = Invoice::SALES_KINDS): Builder
    {
        return $q->where('invoices.establishment_id', $this->estId)->whereIn('invoices.branch_id', $this->branchIds)
            ->where('invoices.status', 'issued')
            ->when($kinds, fn ($q, $k) => $q->whereIn('invoices.kind', $k))
            ->whereBetween('invoices.issued_at', $this->range->between())
            ->when($this->int('department'), fn ($q, $v) => $q->where('invoices.department_id', $v))
            ->when($this->int('cashier'), fn ($q, $v) => $q->where('invoices.user_id', $v))
            ->when($this->int('register'), fn ($q, $v) => $q->where('invoices.cash_register_id', $v))
            ->when($this->int('party'), fn ($q, $v) => $q->where('invoices.party_id', $v))
            ->when($this->str('invoice_type', ['simplified', 'standard']), fn ($q, $v) => $q->where('invoices.type', $v));
    }

    /** دمج نصوص في SQL يشتغل على SQLite وMySQL */
    public static function concat(string ...$parts): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? 'CONCAT('.implode(', ', $parts).')'
            : '('.implode(' || ', $parts).')';
    }

    /** +1 للبيع و -1 للمرتجع */
    public static function sign(string $col = 'invoices.kind'): string
    {
        return "(CASE WHEN {$col} IN ('sale', 'prepayment') THEN 1 ELSE -1 END)";
    }
}
