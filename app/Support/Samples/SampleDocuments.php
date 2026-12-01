<?php

namespace App\Support\Samples;

use App\Models\Establishment;
use App\Models\User;
use Illuminate\View\View;

/**
 * مستندات عيّنة في الذاكرة (لا يُحفظ منها شيء) لمعاينة قوالب الطباعة لكل مستند غير الفاتورة (الفاتورة في SampleInvoice).
 * بيانات المنشأة وفرعها حقيقية، والأطراف والأصناف والمبالغ تجريبية. كل مجموعة في صنفها: view(doc, est, user, format).
 * الشعار والتذييل والملاحظة يقرؤها partials/print-brand من ?tpl و?preview في الطلب نفسه.
 */
class SampleDocuments
{
    public const CLASSES = [
        'quotation' => SalesSamples::class, 'release_slip' => SalesSamples::class, 'delivery_receipt' => SalesSamples::class, 'restaurant_bill' => SalesSamples::class, 'price_list' => SalesSamples::class,
        'purchase_order' => PurchaseSamples::class, 'purchase_voucher' => PurchaseSamples::class, 'transfer_request' => PurchaseSamples::class,
        'stock_transfer' => PurchaseSamples::class, 'stock_count' => PurchaseSamples::class,
        'voucher' => FinanceSamples::class, 'deposit' => FinanceSamples::class, 'account_transfer' => FinanceSamples::class,
        'statement' => FinanceSamples::class, 'journal_entry' => FinanceSamples::class, 'z_report' => FinanceSamples::class,
        'advance' => HrSamples::class, 'eos' => HrSamples::class, 'payslip' => HrSamples::class, 'work_order' => HrSamples::class, 'rental_contract' => HrSamples::class,
    ];

    public static function view(Establishment $est, User $user, string $doc, string $format): ?View
    {
        $class = self::CLASSES[$doc] ?? null;

        return $class && class_exists($class) ? $class::view($doc, $est, $user, $format) : null;
    }
}
