<?php

namespace App\Support;

use App\Models\Establishment;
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

    /** الأنواع التي يضبط التاجر ترقيمها من «البيع والسياسات» (TAS-3280)، وكلها لكل فرع (البادئة + رمز الفرع) */
    public const CONFIGURABLE = [
        'invoice' => 'فاتورة المبيعات',
        'credit_note' => 'إشعار دائن (مرتجع المبيعات)',
        'quotation' => 'عرض السعر',
        'sales_order' => 'أمر البيع',
        'online_order' => 'طلب المتجر الإلكتروني',
        'receipt_voucher' => 'سند القبض',
        'payment_voucher' => 'سند الصرف',
        'purchase' => 'فاتورة المشتريات',
        'purchase_return' => 'مردود المشتريات',
        'purchase_order' => 'أمر الشراء',
        'transfer' => 'تحويل مخزني',
        'work_order' => 'أمر العمل',
    ];

    public const DIGITS = [4, 5, 6, 7, 8, 9, 10];

    /** أنواع ترقيمها أرقام فقط في سلسلة لكل صندوق بلا بادئة (BUG-5335، ‏OfflineNumbers): الخانات و«ابدأ من» فقط */
    public const REGISTER_SERIES = ['invoice'];

    public static function next(int $establishmentId, ?int $branchId, string $type, ?string $branchCode = null): string
    {
        return DB::transaction(function () use ($establishmentId, $branchId, $type, $branchCode) {
            $row = DB::table('document_sequences')
                ->where(['establishment_id' => $establishmentId, 'branch_id' => $branchId, 'type' => $type])
                ->lockForUpdate()->first();

            if (! $row) {
                $conf = self::settings($establishmentId)[$type] ?? [];
                $prefix = $conf['prefix'] ?? self::PREFIXES[$type] ?? strtoupper($type);
                $id = DB::table('document_sequences')->insertGetId([
                    'establishment_id' => $establishmentId, 'branch_id' => $branchId, 'type' => $type,
                    'prefix' => $branchCode ? $prefix.'-'.$branchCode : $prefix, 'next_number' => max(1, (int) ($conf['start'] ?? 1)),
                    'digits' => (int) ($conf['digits'] ?? 6),
                ]);
                $row = DB::table('document_sequences')->find($id);
            }

            DB::table('document_sequences')->where('id', $row->id)->increment('next_number');

            return self::format($row->prefix, (int) $row->next_number, (int) ($row->digits ?? 6));
        });
    }

    public static function format(string $prefix, int $number, int $digits = 6): string
    {
        return $prefix.'-'.str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
    }

    /** إعدادات الترقيم المحفوظة: [type => [prefix, digits, start]] */
    public static function settings(Establishment|int $est): array
    {
        $settings = $est instanceof Establishment ? ($est->settings ?? [])
            : (json_decode((string) DB::table('establishments')->where('id', $est)->value('settings'), true) ?: []);

        return is_array($settings['numbering'] ?? null) ? $settings['numbering'] : [];
    }

    /**
     * ما تعرضه الصفحة لكل نوع قابل للضبط: البادئة وعدد الخانات والرقم التالي (لأول فرع له تسلسل، أو لرمز الفرع الأول)
     *
     * @return array<string, array{prefix: string, digits: int, next: int, example: string}>
     */
    public static function overview(Establishment $est): array
    {
        $conf = self::settings($est);
        $rows = DB::table('document_sequences')->where('establishment_id', $est->id)->whereIn('type', array_keys(self::CONFIGURABLE))
            ->orderBy('branch_id')->get()->groupBy('type');
        $code = $est->branches()->orderBy('id')->value('code');

        return collect(self::CONFIGURABLE)->mapWithKeys(function ($label, $type) use ($conf, $rows, $code, $est) {
            $prefix = $conf[$type]['prefix'] ?? self::PREFIXES[$type];
            $row = $rows->get($type)?->first();
            $digits = (int) ($row->digits ?? $conf[$type]['digits'] ?? 6);
            $next = (int) ($row->next_number ?? max(1, (int) ($conf[$type]['start'] ?? 1)));

            if (in_array($type, self::REGISTER_SERIES, true)) {
                $seq = (int) DB::table('offline_invoice_numbers')->whereIn('cash_register_id', DB::table('cash_registers')->join('branches', 'branches.id', '=', 'cash_registers.branch_id')
                    ->where('branches.establishment_id', $est->id)->where('cash_registers.invoice_no', 1)->select('cash_registers.id'))->max('seq');
                $next = max($seq + 1, (int) ($conf[$type]['start'] ?? 1));
                $digits = (int) ($conf[$type]['digits'] ?? 6);

                return [$type => ['prefix' => '', 'digits' => $digits, 'next' => $next, 'example' => '1-'.str_pad((string) $next, $digits, '0', STR_PAD_LEFT)]];
            }

            return [$type => ['prefix' => $prefix, 'digits' => $digits, 'next' => $next,
                'example' => self::format($row->prefix ?? ($code ? $prefix.'-'.$code : $prefix), $next, $digits)]];
        })->all();
    }

    /** البادئات المحجوزة لنوع آخر الآن أو سابقًا (حتى لا يتكرر رقم مستند قديم في الجدول نفسه) */
    public static function reserved(Establishment $est, string $type): array
    {
        $conf = self::settings($est);
        $used = $est->settings['numbering_used'] ?? [];

        return collect(self::PREFIXES)->except($type)->map(fn ($p, $t) => $conf[$t]['prefix'] ?? $p)->values()
            ->merge(collect($used)->reject(fn ($t) => $t === $type)->keys())->unique()->values()->all();
    }

    /**
     * يحفظ الترقيم ويطبقه على التسلسلات القائمة: البادئة الجديدة مع رمز الفرع الذي فيها، وعدد الخانات،
     * والرقم التالي لا ينزل أبدًا عن الحالي حتى لا يتكرر رقم صدر.
     *
     * @param  array<string, array{prefix: string, digits: int, start: ?int}>  $config
     */
    public static function configure(Establishment $est, array $config): void
    {
        DB::transaction(function () use ($est, $config) {
            $settings = $est->settings ?? [];
            $old = self::settings($est);
            $used = $settings['numbering_used'] ?? [];
            foreach ($config as $type => $c) {
                if (in_array($type, self::REGISTER_SERIES, true)) {
                    $c['start'] = max((int) ($c['start'] ?? 0), (int) ($old[$type]['start'] ?? 0)) ?: null; // لا ينزل فيتكرر رقم صدر
                    $config[$type] = ['digits' => $c['digits'], 'start' => $c['start']];

                    continue;
                }
                $was = $old[$type]['prefix'] ?? self::PREFIXES[$type];
                $used[$was] = $type;
                $used[$c['prefix']] = $type;
                $rows = DB::table('document_sequences')->where(['establishment_id' => $est->id, 'type' => $type])->lockForUpdate()->get();
                foreach ($rows as $row) {
                    $suffix = str_contains($row->prefix, '-') ? substr($row->prefix, strpos($row->prefix, '-')) : '';
                    DB::table('document_sequences')->where('id', $row->id)->update([
                        'prefix' => $c['prefix'].$suffix, 'digits' => $c['digits'],
                        'next_number' => max((int) $row->next_number, (int) ($c['start'] ?? 0)),
                    ]);
                }
            }
            $settings['numbering'] = $config + $old;
            $settings['numbering_used'] = $used;
            $est->update(['settings' => $settings]);
        });
    }
}
