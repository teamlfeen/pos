<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;

/**
 * أرقام الفواتير المحجوزة لجهاز نقطة البيع (BUG-5335). الجهاز يحتفظ بعدد منها وهو متصل، فإذا انقطع الاتصال
 * أصدر الفاتورة الضريبية المبسطة برقمها النهائي ورمز QR وطبعها فورًا، وعند المزامنة تُسجَّل بالرقم نفسه
 * ثم تُوقَّع وتُرفع إلى الهيئة. لكل صندوق سلسلة مستقلة أرقامًا فقط: البادئة + الفرع + رقم الصندوق في فرعه (1، 2…)،
 * ورقم الصندوق رمز مسجّل لا يُعاد لصندوق آخر ولو حُذف، فلا يتكرر رقم بين الصناديق (طلب حسن 01/01).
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

    /** بادئة سلسلة الصندوق وعدد خاناتها، من ترقيم فواتير المبيعات الذي ضبطه التاجر (داخل معاملة pool بعد قفل الصندوق) */
    public static function series(CashRegister $register): array
    {
        $conf = DocumentNumber::settings((int) $register->branch->establishment_id)['invoice'] ?? [];
        $code = $register->branch?->code;

        return [($conf['prefix'] ?? DocumentNumber::PREFIXES['invoice']).($code ? '-'.$code : '').'-'.self::registerNo($register), (int) ($conf['digits'] ?? 6)];
    }

    /** رقم الصندوق في فرعه: يُسجَّل عند أول حجز بالتالي بعد أكبر رقم في الفرع، والصناديق المحذوفة تحتفظ بأرقامها */
    public static function registerNo(CashRegister $register): int
    {
        $no = (int) DB::table('cash_registers')->where('id', $register->id)->value('invoice_no');
        if (! $no) {
            DB::table('branches')->where('id', $register->branch_id)->lockForUpdate()->first(); // صندوقان جديدان معًا في الفرع
            $no = (int) DB::table('cash_registers')->where('branch_id', $register->branch_id)->max('invoice_no') + 1;
            DB::table('cash_registers')->where('id', $register->id)->update(['invoice_no' => $no]);
        }

        return $no;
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
