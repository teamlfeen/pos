<?php

namespace App\Services;

use App\Models\InvoiceItem;
use App\Models\User;
use App\Models\WarrantyClaim;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * مطالبات الضمان (TAS-3447): تُقبل على ضمان سارٍ فقط، وتحدد تاريخ انتهاء الضمان بعدها:
 * restart = مدة الضمان كاملة من يوم المطالبة، وcontinue = يبقى التاريخ كما هو (المدة المتبقية).
 */
class WarrantyClaims
{
    /** @param array{issue: string, resolution: string, term: string, notes?: ?string} $data */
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

            $endsOn = $data['term'] === 'restart'
                ? max($previous, $now->copy()->addMonthsNoOverflow((int) $item->warranty_months)->toDateString())
                : $previous;
            $item->update(['warranty_ends_on' => $endsOn]);

            return WarrantyClaim::create([
                'establishment_id' => $user->establishment_id,
                'invoice_item_id' => $item->id,
                'user_id' => $user->id,
                'issue' => $data['issue'],
                'resolution' => $data['resolution'],
                'term' => $data['term'],
                'claimed_on' => $today,
                'previous_ends_on' => $previous,
                'ends_on' => $endsOn,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }
}
