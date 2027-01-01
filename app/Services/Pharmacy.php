<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\MedicalVisit;
use App\Models\MedicalVisitDrug;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * الصيدلية (TAS-2980): الوصفة الطبية في البيع، وصرف وصفة زيارة المجمع الطبي.
 * - الصنف rx_required لا يُباع في نقطة البيع بلا رقم وصفة، والوصفة تُحفظ في invoices.meta.prescription
 *   {number, doctor, visit_id, visit (المعرّف العام للرابط), patient}.
 * - رقم الوصفة إن كان رقم زيارة في المنشأة (VIS-…) تُربط به الفاتورة، وتُعلَّم أدوية الوصفة المطابقة مصروفة.
 */
class Pharmacy
{
    /** الوصفة للفاتورة من طلب البيع، أو null إن لم تُكتب ولم تلزم. ترفض البيع إن لزمت ولم تُكتب */
    public static function prescription(int $estId, array $items, ?array $input): ?array
    {
        $number = trim((string) ($input['number'] ?? ''));
        $rx = Product::where('establishment_id', $estId)->whereIn('id', array_map('intval', array_column($items, 'product_id')))
            ->where('rx_required', true)->pluck('name');
        if ($rx->isNotEmpty() && $number === '') {
            throw ValidationException::withMessages(['prescription.number' => __('هذه الأصناف تُصرف بوصفة طبية: :names. اكتب رقم الوصفة.', ['names' => $rx->join(__('، '))])]);
        }
        if ($number === '') {
            return null;
        }
        $visit = MedicalVisit::with('doctor:id,name', 'party:id,name')->where('establishment_id', $estId)->where('number', $number)->first();

        return array_filter([
            'number' => $number,
            'doctor' => trim((string) ($input['doctor'] ?? '')) ?: $visit?->doctor?->name,
            'visit_id' => $visit?->id, 'visit' => $visit?->public_id,
            'patient' => $visit?->party?->name,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** بعد إصدار الفاتورة: أدوية وصفة الزيارة التي بيعت فيها تُعلَّم مصروفة بهذه الفاتورة */
    public static function dispensed(Invoice $invoice): void
    {
        $visitId = $invoice->meta['prescription']['visit_id'] ?? null;
        if (! $visitId) {
            return;
        }
        $sold = $invoice->items()->pluck('product_id')->filter()->all();
        MedicalVisitDrug::where('medical_visit_id', $visitId)->whereNull('invoice_id')->whereIn('product_id', $sold)->update(['invoice_id' => $invoice->id]);
    }

    /** أدوية الوصفة التي لم تُصرف بعد بشكل سطور نقطة البيع (?rx=<رقم الزيارة>) */
    public static function posLoad(MedicalVisit $visit): array
    {
        $visit->loadMissing('drugs.product', 'doctor:id,name', 'party:id,name,phone');

        return [
            'number' => $visit->number, 'doctor' => $visit->doctor?->name, 'patient' => $visit->party?->name, 'party_id' => $visit->party_id,
            'items' => $visit->drugs->whereNull('invoice_id')->map(fn (MedicalVisitDrug $d) => [
                'product_id' => $d->product_id, 'name' => $d->product?->name ?? $d->name, 'quantity' => (float) $d->quantity, 'usage' => $d->usage(),
            ])->values()->all(),
        ];
    }
}
