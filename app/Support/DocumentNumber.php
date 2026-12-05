<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** ترقيم تسلسلي لكل منشأة/فرع/نوع مستند (داخل transaction مع قفل الصف) */
class DocumentNumber
{
    public const PREFIXES = [
        'invoice' => 'INV',
        'advance' => 'ADV',
        'fixed_asset' => 'FA',
        'eos_settlement' => 'EOS',
        'credit_note' => 'CN',
        'purchase' => 'PO',
        'purchase_return' => 'PR',
        'invoice_request' => 'REQ',
        'work_order' => 'WO',
        'rental_contract' => 'RC',
        'appointment' => 'APT',
        'lab_order' => 'LAB',
        'patient_file' => 'MRN',
        'medical_visit' => 'VIS',
        'insurance_approval' => 'APR',
        'insurance_claim' => 'CLM',
        'transfer' => 'TR',
        'transfer_receipt' => 'GR',
        'release_slip' => 'RS',
        'delivery_receipt' => 'DLV',
        'transfer_request' => 'TRQ',
        'stock_fill' => 'SF',
        'stock_production' => 'MO',
        'stock_waste' => 'WS',
        'account_transfer' => 'AT',
        'payroll' => 'PAY',
        'journal' => 'JV',
        'stock_count' => 'SC',
        'customer_deposit' => 'DEP',
        'prepayment' => 'ADI',
        'prepayment_refund' => 'ACN',
        'prepaid_expense' => 'PPE',
        'quotation' => 'QT',
        'sales_order' => 'SO',
        'purchase_order' => 'LPO', // أمر شراء (PO مستخدم لفواتير المشتريات)
        'gift_card_batch' => 'GCB',
        'purchase_request' => 'PRQ', // طلب شراء داخلي (PR مستخدم لمردود المشتريات)
        'online_order' => 'WEB', // طلب من المتجر الإلكتروني
        'receipt_voucher' => 'RV', // سند قبض من عميل
        'payment_voucher' => 'PV', // سند صرف لمورد
    ];

    public static function next(int $establishmentId, ?int $branchId, string $type, ?string $branchCode = null): string
    {
        return DB::transaction(function () use ($establishmentId, $branchId, $type, $branchCode) {
            $row = DB::table('document_sequences')
                ->where(['establishment_id' => $establishmentId, 'branch_id' => $branchId, 'type' => $type])
                ->lockForUpdate()->first();

            if (! $row) {
                $prefix = self::PREFIXES[$type] ?? strtoupper($type);
                $id = DB::table('document_sequences')->insertGetId([
                    'establishment_id' => $establishmentId, 'branch_id' => $branchId, 'type' => $type,
                    'prefix' => $branchCode ? $prefix.'-'.$branchCode : $prefix, 'next_number' => 1,
                ]);
                $row = DB::table('document_sequences')->find($id);
            }

            DB::table('document_sequences')->where('id', $row->id)->increment('next_number');

            return $row->prefix.'-'.str_pad((string) $row->next_number, 6, '0', STR_PAD_LEFT);
        });
    }
}
