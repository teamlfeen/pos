<?php

namespace App\Courier;

use App\Models\CodRemittance;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تسوية التجار لدى شركة الشحن (TAS-3370، المرحلة 7): شحنات التاجر المنتهية (المسلّمة والمرتجعة) غير المسوّاة تُجمع في كشف:
 * المحصَّل عند التسليم ناقص رسوم الشحن على المرسِل = الصافي. الكشف مسودة حتى تأكيد الدفع من حساب مالي، فيُقيَّد في الدفاتر
 * (المحصَّل يدخل الحساب، والصافي يخرج للتاجر، والرسوم إيراد خدمات). الشحنة لا تدخل كشفين، وحذف المسودة يعيدها.
 */
final class Remittances
{
    public const FINAL = ['delivered', 'returned'];

    private static function unsettled(int $establishmentId)
    {
        return Shipment::query()->where('establishment_id', $establishmentId)->whereNotNull('party_id')->whereNull('remittance_id')
            ->whereIn('status', self::FINAL);
    }

    /** ما لم يُسوَّ بعد لكل تاجر: عدد الشحنات والمحصَّل والرسوم والصافي */
    public static function pending(int $establishmentId): Collection
    {
        $rows = self::unsettled($establishmentId)->reorder()
            ->selectRaw("party_id, COUNT(*) AS n, "
                ."SUM(CASE WHEN status = 'delivered' THEN cod_collected ELSE 0 END) AS collected, "
                ."SUM(CASE WHEN payer = 'sender' THEN price ELSE 0 END) AS fees")
            ->groupBy('party_id')->get();
        $parties = Party::withTrashed()->whereIn('id', $rows->pluck('party_id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => (object) ['party' => $parties[$r->party_id] ?? null, 'party_id' => (int) $r->party_id, 'count' => (int) $r->n,
            'collected' => round((float) $r->collected, 2), 'fees' => round((float) $r->fees, 2), 'net' => round((float) $r->collected - (float) $r->fees, 2)])
            ->sortByDesc('net')->values();
    }

    /** كشف جديد للتاجر بكل شحناته المنتهية غير المسوّاة */
    public static function create(Establishment $est, int $partyId, ?User $user = null): CodRemittance
    {
        return DB::transaction(function () use ($est, $partyId, $user) {
            $shipments = self::unsettled($est->id)->where('party_id', $partyId)->lockForUpdate()->get();
            if ($shipments->isEmpty()) {
                throw ValidationException::withMessages(['party_id' => __('لا شحنات منتهية غير مسوّاة لهذا التاجر.')]);
            }
            $collected = round((float) $shipments->where('status', 'delivered')->sum('cod_collected'), 2);
            $fees = round((float) $shipments->where('payer', 'sender')->sum('price'), 2);
            $tz = config('app.display_timezone');
            $r = CodRemittance::create([
                'establishment_id' => $est->id, 'party_id' => $partyId, 'number' => self::newNumber($est),
                'period_from' => $shipments->min('created_at')?->timezone($tz)->toDateString(), 'period_to' => $shipments->max('status_at')?->timezone($tz)->toDateString(),
                'shipments_count' => $shipments->count(), 'collected' => $collected, 'fees' => $fees, 'net' => round($collected - $fees, 2), 'user_id' => $user?->id,
            ]);
            Shipment::query()->whereIn('id', $shipments->pluck('id'))->update(['remittance_id' => $r->id]);

            return $r;
        });
    }

    /** تأكيد الدفع (أو القبض إن كان الصافي على التاجر) من حساب مالي، فيُقيَّد في الدفاتر */
    public static function pay(CodRemittance $r, FinancialAccount $account, ?string $reference, ?User $user = null): CodRemittance
    {
        if ($r->status !== 'draft') {
            throw ValidationException::withMessages(['remittance' => __('الكشف :number مدفوع من قبل.', ['number' => $r->number])]);
        }
        if ($account->establishment_id !== $r->establishment_id) {
            throw ValidationException::withMessages(['financial_account_id' => __('اختر حسابًا ماليًا.')]);
        }
        $r->update(['status' => 'paid', 'financial_account_id' => $account->id, 'reference' => $reference, 'paid_at' => now(), 'user_id' => $user?->id ?? $r->user_id]);

        return $r;
    }

    /** حذف المسودة يعيد شحناتها إلى «غير المسوّاة» */
    public static function discard(CodRemittance $r): void
    {
        if ($r->status !== 'draft') {
            throw ValidationException::withMessages(['remittance' => __('لا يُحذف كشف مدفوع.')]);
        }
        DB::transaction(function () use ($r) {
            Shipment::query()->where('remittance_id', $r->id)->update(['remittance_id' => null]);
            $r->delete();
        });
    }

    /** رقم متسلسل يومي لكل منشأة: RM-261211-1 */
    private static function newNumber(Establishment $est): string
    {
        $base = 'RM-'.now(config('app.display_timezone'))->format('ymd').'-';
        $n = CodRemittance::query()->where('establishment_id', $est->id)->where('number', 'like', $base.'%')->count() + 1;
        while (CodRemittance::query()->where(['establishment_id' => $est->id, 'number' => $base.$n])->exists()) {
            $n++;
        }

        return $base.$n;
    }
}
