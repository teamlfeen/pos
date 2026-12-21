<?php

namespace App\Services;

use App\Models\OnlineStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ما يرغّب الزائر في المنتج بصفحته وعرضه السريع (TAS-2842)، وكل عنصر يتبع اختيار التاجر في «تصميم المتجر ← صفحة المنتج»:
 * - عدد المبيعات بعد المرتجعات حين يبلغ الحد الأدنى.
 * - آخر شراء خلال المدة المختارة: الحرف الأول من اسم العميل فقط (ح***) والوقت النسبي، بلا رقم فاتورة ولا جوال.
 * - نقاط الولاء لكل ريال من برنامج الولاء المفعّل (الحساب على السعر في الواجهة).
 * - التقسيط: تابي وتمارا المتاحتان فعلًا للعميل في هذا المتجر.
 */
class ProductProof
{
    /** @param list<int> $ids أصناف المنتج (المتغيرات أو الصنف نفسه) */
    public static function for(OnlineStore $store, array $ids): array
    {
        $d = $store->designed()['pdp'];
        $sold = $d['sold'] ? self::sold($store->establishment_id, $ids) : 0;
        $loyalty = null;
        if ($d['loyalty'] && Loyalty::enabled($store->establishment)) {
            // نقاط الصنف ثم التصنيف ثم العامة × فترة المضاعفة السارية، بحساب Loyalty::forInvoice نفسه (TAS-3374)
            $s = Loyalty::settings($store->establishment);
            $product = $ids ? \App\Models\Product::find($ids[0], ['id', 'category_id']) : null;
            $rate = Loyalty::rateFor($s, $product?->id, $product?->allCategoryIds() ?? []) * (Loyalty::boostAt($s)['multiplier'] ?? 1);
            $loyalty = $rate > 0 ? ['rate' => $rate, 'value' => $s['point_value']] : null;
        }

        return [
            'design' => $d,
            'sold' => $sold >= $d['sold_min'] ? $sold : null,
            'last' => $d['last_buy'] ? self::last($store->establishment_id, $ids, $d['last_days']) : null,
            'loyalty' => $loyalty,
            // السيارة التي تُحجز بعربون لا تُقسَّط كاملة: ما يُدفع إلكترونيًا هو العربون فقط (BUG-4374)
            'bnpl' => $d['installments'] && ! self::byDeposit($store, $ids) ? array_values(array_intersect(\App\Payments\Bnpl::keys(), app(StorePayments::class)->methods($store))) : [],
            'parts' => OnlineStore::BNPL_PARTS,
        ];
    }

    /** المنتج سيارة في معرض يأخذ عربونًا عند الطلب */
    private static function byDeposit(OnlineStore $store, array $ids): bool
    {
        $p = $ids ? \App\Models\Product::withTemplates()->with('parent')->find($ids[0]) : null;
        $est = $store->establishment;

        return $p && \App\Support\Vehicles::on($est) && \App\Support\Vehicles::isVehicle($p->parent ?? $p)
            && \App\Support\Vehicles::deposit($est, (float) $p->price) !== null;
    }

    /** الكمية المبيعة بعد المرتجعات */
    public static function sold(int $establishmentId, array $ids): int
    {
        if (! $ids) {
            return 0;
        }
        $q = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $establishmentId)->whereIn('invoices.kind', ['sale', 'credit_note'])->where('invoices.status', 'issued')
            ->whereIn('invoice_items.product_id', $ids)
            ->selectRaw("SUM(CASE WHEN invoices.kind = 'credit_note' THEN -invoice_items.quantity ELSE invoice_items.quantity END) as qty")->value('qty');

        return max(0, (int) floor((float) $q));
    }

    /** آخر فاتورة بيع فيها المنتج خلال المدة: {name: «ح***» أو null، ago: «منذ 8 ساعات»} */
    public static function last(int $establishmentId, array $ids, int $days): ?array
    {
        if (! $ids) {
            return null;
        }
        $row = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')
            ->where('invoices.establishment_id', $establishmentId)->where('invoices.kind', 'sale')->where('invoices.status', 'issued')
            ->whereIn('invoice_items.product_id', $ids)->where('invoices.issued_at', '>=', now()->subDays($days))->where('invoices.issued_at', '<=', now())
            ->orderByDesc('invoices.issued_at')->orderByDesc('invoices.id')->first(['invoices.issued_at', 'parties.name']);
        if (! $row) {
            return null;
        }

        return ['name' => self::mask($row->name), 'ago' => Carbon::parse($row->issued_at)->locale(app()->getLocale())->diffForHumans()];
    }

    /** الحرف الأول من الاسم ثم نجوم؛ الاسم الفارغ أو العام (عميل نقدي) = null فيظهر «أحد العملاء» */
    public static function mask(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '' || preg_match('/^(عميل|زبون|cash|walk)/iu', $name)) {
            return null;
        }

        $first = mb_substr($name, 0, 1);
        // في واجهة غير عربية يظهر الحرف العربي «ا***» معكوسًا «***ا» فيُقرأ «***I»، فتُستعمل العبارة العامة
        if (! app()->isLocale('ar') && ! preg_match('/^\p{Latin}$/u', $first)) {
            return null;
        }

        return mb_strtoupper($first).'***';
    }
}
