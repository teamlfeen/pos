<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Support\SalesPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * مطالبات الضمان (TAS-3447): تُقبل على ضمان سارٍ فقط، وتحدد تاريخ انتهاء الضمان بعدها:
 * restart = مدة الضمان كاملة من يوم المطالبة، وcontinue = يبقى التاريخ كما هو (المدة المتبقية).
 * والطريقة حسب إعداد التاجر في سياسات البيع (SalesPolicy warranty.claim_term)، وإن كان «يختار الموظف» فما اختاره.
 */
class WarrantyClaims
{
    /** الطريقة التي فرضها التاجر، أو null حين يختار الموظف عند كل مطالبة */
    public static function fixedTerm(?Establishment $est): ?string
    {
        $term = SalesPolicy::for($est)['warranty']['claim_term'];

        return $term === 'ask' ? null : $term;
    }

    /** @param array{issue: string, resolution: string, term?: ?string, notes?: ?string} $data */
    public function record(InvoiceItem $item, array $data, User $user): WarrantyClaim
    {
        return DB::transaction(function () use ($item, $data, $user) {
            $item = InvoiceItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            // التواريخ نصوصًا (Y-m-d) بتوقيت العرض، فلا يؤثر فرق المنطقة الزمنية في آخر يوم من الضمان
            $now = now(config('app.display_timezone'));
            $today = $now->toDateString();
            $previous = $item->warranty_ends_on?->toDateString();
            if (! $item->hasWarranty() || ! $previous || $previous < $today) {
                throw ValidationException::withMessages(['term' => __('انتهى ضمان هذا الصنف، فلا تُسجَّل عليه مطالبة ضمان.')]);
            }

            $term = self::fixedTerm($user->establishment) ?? ($data['term'] ?? null);
            if (! in_array($term, ['restart', 'continue'], true)) {
                throw ValidationException::withMessages(['term' => __('اختر مدة الضمان بعد المطالبة.')]);
            }
            $endsOn = $term === 'restart'
                ? max($previous, $now->copy()->addMonthsNoOverflow((int) $item->warranty_months)->toDateString())
                : $previous;
            $item->update(['warranty_ends_on' => $endsOn]);

            return WarrantyClaim::create([
                'establishment_id' => $user->establishment_id,
                'invoice_item_id' => $item->id,
                'user_id' => $user->id,
                'issue' => $data['issue'],
                'resolution' => $data['resolution'],
                'term' => $term,
                'claimed_on' => $today,
                'previous_ends_on' => $previous,
                'ends_on' => $endsOn,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }
}
