<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** أصل ثابت: يُهلك بالقسط الثابت شهريًا من شهر البداية حتى تصل قيمته الدفترية لقيمة الخردة */
class FixedAsset extends Model
{
    use HasPublicId;

    /** [الاسم، حساب الأصل، العمر الافتراضي بالأشهر] */
    public const CATEGORIES = [
        'furniture' => ['أثاث وتجهيزات', 'asset_furniture', 120],
        'equipment' => ['أجهزة وحاسبات', 'asset_equipment', 60],
        'vehicles' => ['سيارات', 'asset_vehicles', 60],
        'improvements' => ['ديكورات وتحسينات المحلات', 'asset_improvements', 60],
        'other' => ['أصول أخرى', 'asset_other', 60],
    ];

    public const FUNDING = ['account' => 'مدفوع من حساب (صندوق/بنك)', 'opening' => 'أصل قائم (رصيد افتتاحي)'];

    public const DISPOSALS = ['sale' => 'بيع', 'scrap' => 'إتلاف / شطب'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'acquired_on' => DateOnly::class, 'disposed_on' => DateOnly::class,
            'cost' => 'decimal:2', 'vat' => 'decimal:2', 'salvage_value' => 'decimal:2', 'opening_accumulated' => 'decimal:2', 'disposal_amount' => 'decimal:2',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id')->withTrashed();
    }

    public function disposalAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'disposal_account_id')->withTrashed();
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    public function categoryLabel(): string
    {
        return __(self::CATEGORIES[$this->category][0] ?? $this->category);
    }

    public function ledgerKey(): string
    {
        return self::CATEGORIES[$this->category][1] ?? 'asset_other';
    }

    public function depreciable(): float
    {
        return max(0, round((float) $this->cost - (float) $this->salvage_value, 2));
    }

    public function monthly(): float
    {
        return round($this->depreciable() / max(1, $this->useful_life_months), 2);
    }

    /** مجمع الإهلاك (الافتتاحي + المرحّل)، اختياريًا حتى شهر */
    public function accumulated(?string $throughMonth = null): float
    {
        $posted = $this->relationLoaded('depreciations') && ! $throughMonth
            ? $this->depreciations->sum(fn ($d) => (float) $d->amount)
            : (float) $this->depreciations()->when($throughMonth, fn ($q) => $q->whereHas('run', fn ($r) => $r->where('month', '<=', $throughMonth)))->sum('amount');

        return round((float) $this->opening_accumulated + $posted, 2);
    }

    public function bookValue(): float
    {
        return round((float) $this->cost - $this->accumulated(), 2);
    }

    /** آخر شهر يُهلك فيه (شهر الاستبعاد لو استُبعد) */
    public function lastMonth(): ?string
    {
        return $this->disposed_on?->format('Y-m');
    }

    /** إهلاك شهر معيّن بناءً على المرحّل قبله (القسط الأخير ياخذ الباقي) */
    public function dueFor(string $month, ?float $accumulatedBefore = null): float
    {
        if ($month < $this->depreciation_start || (($last = $this->lastMonth()) && $month > $last)) {
            return 0.0;
        }
        $acc = $accumulatedBefore ?? $this->accumulated(Carbon::createFromFormat('Y-m-d', $month.'-01')->subMonth()->format('Y-m'));
        $left = round($this->depreciable() - $acc, 2);

        return $left <= 0.004 ? 0.0 : round(min($this->monthly(), $left), 2);
    }

    /** الأشهر المتبقية حتى الإهلاك الكامل */
    public function remainingMonths(): int
    {
        $m = $this->monthly();

        return $m > 0 ? (int) ceil(max(0, $this->depreciable() - $this->accumulated()) / $m) : 0;
    }

    public function fullyDepreciated(): bool
    {
        return $this->depreciable() - $this->accumulated() < 0.005;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === 'disposed' => ($this->disposal_type === 'sale' ? __('مباع') : __('مُتلف')),
            $this->fullyDepreciated() => __('مُهلك بالكامل'),
            default => __('قيد الاستخدام'),
        };
    }

    public function statusBadge(): string
    {
        return match (true) {
            $this->status === 'disposed' => 'badge badge-bad',
            $this->fullyDepreciated() => 'badge',
            default => 'badge badge-good',
        };
    }
}
