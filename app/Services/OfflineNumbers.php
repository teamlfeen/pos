<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;

/**
 * أرقام الفواتير المحجوزة لجهاز نقطة البيع (BUG-5335). الجهاز يحتفظ بعدد منها وهو متصل، فإذا انقطع الاتصال
 * أصدر الفاتورة الضريبية المبسطة برقمها النهائي ورمز QR وطبعها فورًا، وعند المزامنة تُسجَّل بالرقم نفسه
 * ثم تُوقَّع وتُرفع إلى الهيئة. لكل صندوق سلسلة مستقلة (البادئة + الفرع + R<الصندوق>).
 */
class OfflineNumbers
{
    public const POOL = 20;

    /** الأرقام غير المستخدمة لهذا الجهاز، بعد إكمالها إلى POOL */
    public static function pool(CashRegister $register, string $device): array
    {
        return DB::transaction(function () use ($register, $device) {
            CashRegister::whereKey($register->id)->lockForUpdate()->first(); // جهازان يطلبان معًا: لا يتكرر seq
            $free = fn () => DB::table('offline_invoice_numbers')->where(['cash_register_id' => $register->id, 'device' => $device])
                ->whereNull('invoice_id')->orderBy('seq')->pluck('number')->all();
            $have = $free();
            $need = self::POOL - count($have);
            if ($need <= 0) {
                return $have;
            }
            $seq = (int) DB::table('offline_invoice_numbers')->where('cash_register_id', $register->id)->max('seq');
            [$prefix, $digits] = self::series($register);
            $rows = [];
            for ($i = 1; $i <= $need; $i++) {
                $rows[] = ['establishment_id' => $register->branch->establishment_id, 'cash_register_id' => $register->id, 'device' => $device,
                    'seq' => $seq + $i, 'number' => DocumentNumber::format($prefix, $seq + $i, $digits), 'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('offline_invoice_numbers')->insert($rows);

            return $free();
        });
    }

    /** بادئة سلسلة الصندوق وعدد خاناتها، من ترقيم فواتير المبيعات الذي ضبطه التاجر */
    public static function series(CashRegister $register): array
    {
        $conf = DocumentNumber::settings((int) $register->branch->establishment_id)['invoice'] ?? [];
        $code = $register->branch?->code;

        return [($conf['prefix'] ?? DocumentNumber::PREFIXES['invoice']).($code ? '-'.$code : '').'-R'.$register->id, (int) ($conf['digits'] ?? 6)];
    }

    /**
     * الرقم الذي طُبع على الفاتورة دون اتصال، إن كان محجوزًا لهذا الصندوق ولم يُستخدم (داخل معاملة البيع).
     * أي جهاز على الصندوق نفسه يستخدمه: الطابور قد يُستعاد من نسخة تطبيق سطح المكتب بمعرّف جهاز جديد.
     */
    public static function claim(CashRegister $register, ?string $number): ?string
    {
        if (! $number) {
            return null;
        }
        $row = DB::table('offline_invoice_numbers')->where(['cash_register_id' => $register->id, 'number' => $number])
            ->whereNull('invoice_id')->lockForUpdate()->first();
        if (! $row || Invoice::where('establishment_id', $register->branch->establishment_id)->where('number', $number)->exists()) {
            return null;
        }

        return $number;
    }

    public static function used(CashRegister $register, Invoice $invoice): void
    {
        DB::table('offline_invoice_numbers')->where(['cash_register_id' => $register->id, 'number' => $invoice->number])
            ->whereNull('invoice_id')->update(['invoice_id' => $invoice->id, 'updated_at' => now()]);
    }
}
