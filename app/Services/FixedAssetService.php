<?php

namespace App\Services;

use App\Accounting\Journal;
use App\Accounting\Ledger;
use App\Models\CashMovement;
use App\Models\DepreciationRun;
use App\Models\FinancialAccount;
use App\Models\FixedAsset;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الأصول الثابتة: الإضافة (مدفوع من حساب مالي أو أصل قائم برصيد افتتاحي)، ترحيل الإهلاك الشهري، والاستبعاد.
 * القيود في Ledger (fixedAsset / depreciation)، وحركات الصندوق للأصول ما لها قيد منفصل.
 */
class FixedAssetService
{
    private function tz(): string
    {
        return config('app.display_timezone');
    }

    private function monthEnd(string $month): string
    {
        return Carbon::createFromFormat('Y-m-d', $month.'-01', $this->tz())->endOfMonth()->toDateString();
    }

    public function create(array $d, User $by): FixedAsset
    {
        $estId = $by->establishment_id;
        $acquired = Carbon::parse($d['acquired_on'])->toDateString();
        app(Journal::class)->assertOpen($estId, $acquired);
        $cost = round((float) $d['cost'], 2);
        $salvage = round((float) ($d['salvage_value'] ?? 0), 2);
        $opening = $d['funding'] === 'opening' ? round((float) ($d['opening_accumulated'] ?? 0), 2) : 0.0;
        if ($salvage >= $cost) {
            throw ValidationException::withMessages(['salvage_value' => __('يجب أن تكون قيمة الخردة أقل من التكلفة.')]);
        }
        if ($opening > $cost - $salvage + 0.004) {
            throw ValidationException::withMessages(['opening_accumulated' => __('الإهلاك السابق أكبر من القيمة القابلة للإهلاك (:amount).', ['amount' => number_format($cost - $salvage, 2)])]);
        }
        $start = $d['depreciation_start'] ?? substr($acquired, 0, 7);
        if ($start < substr($acquired, 0, 7)) {
            throw ValidationException::withMessages(['depreciation_start' => __('الإهلاك يبدأ من شهر الشراء أو بعده.')]);
        }
        if (DepreciationRun::where('establishment_id', $estId)->where('month', '>=', $start)->exists()) {
            $last = DepreciationRun::where('establishment_id', $estId)->max('month');
            throw ValidationException::withMessages(['depreciation_start' => __('الإهلاك مرحّل حتى :month؛ اجعل بداية إهلاك الأصل بعده (أو أدخل الإهلاك السابق كرصيد افتتاحي).', ['month' => $last])]);
        }

        return DB::transaction(function () use ($d, $by, $estId, $acquired, $cost, $salvage, $opening, $start) {
            $vat = $d['funding'] === 'account' ? round((float) ($d['vat'] ?? 0), 2) : 0.0;
            $account = null;
            if ($d['funding'] === 'account') {
                $account = FinancialAccount::where('establishment_id', $estId)->where('is_active', true)->lockForUpdate()->find($d['financial_account_id'] ?? 0);
                if (! $account) {
                    throw ValidationException::withMessages(['financial_account_id' => __('اختر الحساب الذي صُرف منه المبلغ.')]);
                }
                if ($account->type === 'cash' && $cost + $vat - (float) $account->balance > 0.004) {
                    throw ValidationException::withMessages(['financial_account_id' => __('رصيد «:name» (:balance) غير كافٍ.', ['name' => $account->name, 'balance' => number_format((float) $account->balance, 2)])]);
                }
            }
            $asset = FixedAsset::create([
                'establishment_id' => $estId, 'branch_id' => $d['branch_id'] ?? null, 'department_id' => $d['department_id'] ?? null,
                'code' => DocumentNumber::next($estId, null, 'fixed_asset'), 'name' => $d['name'], 'category' => $d['category'], 'serial' => $d['serial'] ?? null,
                'acquired_on' => $acquired, 'cost' => $cost, 'vat' => $vat, 'salvage_value' => $salvage,
                'useful_life_months' => (int) $d['useful_life_months'], 'depreciation_start' => $start,
                'funding' => $d['funding'], 'financial_account_id' => $account?->id, 'supplier_name' => $d['supplier_name'] ?? null,
                'supplier_invoice' => $d['supplier_invoice'] ?? null, 'opening_accumulated' => $opening, 'notes' => $d['notes'] ?? null, 'user_id' => $by->id,
            ]);
            if ($account) {
                $this->movement($asset, $account, 'out', $cost + $vat, 'شراء أصل ثابت '.$asset->code.' — '.$asset->name.($asset->supplier_name ? ' من '.$asset->supplier_name : ''), $by, $acquired);
            }

            return $asset;
        });
    }

    /** ترحيل الإهلاك لكل شهر ناقص حتى الشهر المختار (ما يتجاوز الشهر الحالي) */
    public function depreciate(int $establishmentId, string $untilMonth, User $by): array
    {
        $current = now($this->tz())->format('Y-m');
        if ($untilMonth > $current) {
            throw ValidationException::withMessages(['month' => __('لا يمكن ترحيل إهلاك شهر لم يأتِ بعد.')]);
        }
        $assets = FixedAsset::where('establishment_id', $establishmentId)->get();
        $first = $assets->min('depreciation_start');
        if (! $first || $first > $untilMonth) {
            return [];
        }
        $lastRun = DepreciationRun::where('establishment_id', $establishmentId)->max('month');
        $month = Carbon::createFromFormat('Y-m-d', max($first, $lastRun ? Carbon::createFromFormat('Y-m-d', $lastRun.'-01')->addMonth()->format('Y-m') : $first).'-01', $this->tz());
        $created = [];
        DB::transaction(function () use ($establishmentId, $untilMonth, $by, $assets, $month, &$created) {
            $acc = $assets->mapWithKeys(fn ($a) => [$a->id => $a->accumulated()])->all();
            for (; $month->format('Y-m') <= $untilMonth; $month->addMonth()) {
                $key = $month->format('Y-m');
                app(Journal::class)->assertOpen($establishmentId, $this->monthEnd($key));
                $lines = [];
                foreach ($assets as $a) {
                    $amount = $a->dueFor($key, $acc[$a->id]);
                    if ($amount > 0) {
                        $lines[$a->id] = $amount;
                        $acc[$a->id] = round($acc[$a->id] + $amount, 2);
                    }
                }
                if (! $lines) {
                    continue;
                }
                $run = DepreciationRun::create(['establishment_id' => $establishmentId, 'month' => $key, 'total' => round(array_sum($lines), 2), 'user_id' => $by->id]);
                foreach ($lines as $assetId => $amount) {
                    $run->lines()->create(['fixed_asset_id' => $assetId, 'amount' => $amount]);
                }
                app(Ledger::class)->depreciation($run);
                $created[] = $run;
            }
        });

        return $created;
    }

    /** حذف آخر ترحيل إهلاك (لو الفترة مو مقفلة وما فيه استبعاد بعده) */
    public function deleteRun(DepreciationRun $run): void
    {
        $last = DepreciationRun::where('establishment_id', $run->establishment_id)->max('month');
        if ($run->month !== $last) {
            throw ValidationException::withMessages(['run' => __('يمكن حذف آخر شهر فقط (:month).', ['month' => $last])]);
        }
        app(Journal::class)->assertOpen($run->establishment_id, $this->monthEnd($run->month));
        if (FixedAsset::where('establishment_id', $run->establishment_id)->where('status', 'disposed')->where('disposed_on', '>=', $run->month.'-01')->exists()) {
            throw ValidationException::withMessages(['run' => __('يوجد أصل استُبعد في هذا الشهر أو بعده.')]);
        }
        DB::transaction(function () use ($run) {
            app(Ledger::class)->remove($run, 'depreciation');
            $run->delete();
        });
    }

    public function dispose(FixedAsset $asset, array $d, User $by): FixedAsset
    {
        if ($asset->status === 'disposed') {
            throw ValidationException::withMessages(['disposed_on' => __('الأصل مستبعد من قبل.')]);
        }
        $date = Carbon::parse($d['disposed_on'])->toDateString();
        app(Journal::class)->assertOpen($asset->establishment_id, $date);
        if ($date < $asset->acquired_on->toDateString()) {
            throw ValidationException::withMessages(['disposed_on' => __('تاريخ الاستبعاد قبل تاريخ الشراء.')]);
        }
        $month = substr($date, 0, 7);
        $lastRun = DepreciationRun::where('establishment_id', $asset->establishment_id)->max('month');
        if ($lastRun && $lastRun > $month && $asset->depreciations()->whereHas('run', fn ($q) => $q->where('month', '>', $month))->exists()) {
            throw ValidationException::withMessages(['disposed_on' => __('يوجد إهلاك مرحّل للأصل بعد هذا التاريخ؛ احذف ترحيل الأشهر اللاحقة أولًا.')]);
        }
        // لازم يكون إهلاك الأشهر قبل شهر الاستبعاد مرحّل
        $prev = Carbon::createFromFormat('Y-m-d', $month.'-01')->subMonth()->format('Y-m');
        // الترحيل تسلسلي لكل الأصول، فآخر شهر مرحّل ≥ الشهر السابق يعني إهلاكه منزّل
        if ($prev >= $asset->depreciation_start && (! $lastRun || $lastRun < $prev) && ! $asset->fullyDepreciated()) {
            throw ValidationException::withMessages(['disposed_on' => __('رحّل إهلاك الأصول حتى :month أولًا لتظهر القيمة الدفترية صحيحة.', ['month' => $prev])]);
        }
        $amount = $d['disposal_type'] === 'sale' ? round((float) ($d['disposal_amount'] ?? 0), 2) : 0.0;

        return DB::transaction(function () use ($asset, $d, $by, $date, $amount) {
            $account = null;
            if ($amount > 0) {
                $account = FinancialAccount::where('establishment_id', $asset->establishment_id)->selectable()->where('is_active', true)->find($d['disposal_account_id'] ?? 0);
                if (! $account) {
                    throw ValidationException::withMessages(['disposal_account_id' => __('اختر الحساب الذي دخل فيه مبلغ البيع.')]);
                }
            }
            $asset->update([
                'status' => 'disposed', 'disposed_on' => $date, 'disposal_type' => $d['disposal_type'], 'disposal_amount' => $amount,
                'disposal_account_id' => $account?->id, 'disposal_note' => $d['disposal_note'] ?? null,
            ]);
            if ($account) {
                $this->movement($asset, $account, 'in', $amount, 'بيع أصل ثابت '.$asset->code.' — '.$asset->name, $by, $date);
            }

            return $asset;
        });
    }

    private function movement(FixedAsset $a, FinancialAccount $account, string $direction, float $amount, string $description, User $by, string $date): CashMovement
    {
        $register = $account->type === 'cash'
            ? \App\Models\CashRegister::with('openSession')->where('cash_account_id', $account->id)->get()->first(fn ($r) => $r->openSession)
            : null;
        $m = new CashMovement([
            'cash_register_id' => $register?->id, 'register_session_id' => $register?->openSession?->id,
            'establishment_id' => $a->establishment_id, 'branch_id' => $a->branch_id ?? $account->branch_id ?? DB::table('branches')->where('establishment_id', $a->establishment_id)->orderBy('id')->value('id'),
            'department_id' => $a->department_id, 'direction' => $direction, 'method' => $account->type === 'cash' ? 'cash' : 'transfer',
            'amount' => round($amount, 2), 'financial_account_id' => $account->id, 'reference' => $a->code, 'category' => 'asset',
            'source_type' => 'fixed_asset', 'source_id' => $a->id, 'description' => mb_substr($description, 0, 255), 'user_id' => $by->id,
        ]);
        if ($date !== now($this->tz())->toDateString()) {
            $m->created_at = Carbon::parse($date, $this->tz())->setTimeFrom(now($this->tz()));
        }
        $m->save();

        return $m;
    }
}
