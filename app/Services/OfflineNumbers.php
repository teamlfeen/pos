<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;

/**
 * رقم فاتورة البيع أرقامًا فقط بلا حروف، متصلًا ودون اتصال (BUG-5335، طلب حسن 01/01): سلسلة واحدة لكل صندوق
 * <رقم الصندوق>-000042. البيع المتصل يأخذ التالي منها (next)، وأرقام الفواتير المحجوزة لجهاز نقطة البيع (pool). الجهاز يحتفظ بعدد منها وهو متصل، فإذا انقطع الاتصال
 * أصدر الفاتورة الضريبية المبسطة برقمها النهائي ورمز QR وطبعها فورًا، وعند المزامنة تُسجَّل بالرقم نفسه
 * ثم تُوقَّع وتُرفع إلى الهيئة. لكل صندوق سلسلة مستقلة أرقامًا فقط بلا حروف: رقم الصندوق ثم التسلسل (1-000042)،
 * ورقم الصندوق رمز مسجّل فريد في المنشأة لا يُعاد لصندوق آخر ولو حُذف، فلا يتكرر رقم بين الصناديق ولا الفروع (طلب حسن 01/01).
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
            $seq = self::lastSeq($register);
            $no = self::registerNo($register);
            $digits = self::digits($register);
            $rows = [];
            for ($i = 1; $i <= $need; $i++) {
                $rows[] = ['establishment_id' => $register->branch->establishment_id, 'cash_register_id' => $register->id, 'device' => $device,
                    'seq' => $seq + $i, 'number' => $no.'-'.str_pad((string) ($seq + $i), $digits, '0', STR_PAD_LEFT), 'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('offline_invoice_numbers')->insert($rows);

            return $free();
        });
    }

    /** الرقم التالي لبيع متصل على الصندوق (داخل معاملة البيع): يُسجَّل في السلسلة نفسها فلا يأخذه جهاز، ويُربط بالفاتورة في used() */
    public static function next(CashRegister $register): string
    {
        CashRegister::whereKey($register->id)->lockForUpdate()->first();
        $seq = self::lastSeq($register) + 1;
        $number = self::registerNo($register).'-'.str_pad((string) $seq, self::digits($register), '0', STR_PAD_LEFT);
        DB::table('offline_invoice_numbers')->insert(['establishment_id' => $register->branch->establishment_id, 'cash_register_id' => $register->id,
            'device' => 'server', 'seq' => $seq, 'number' => $number, 'created_at' => now(), 'updated_at' => now()]);

        return $number;
    }

    /** آخر تسلسل في سلسلة الصندوق، ولا ينزل عن «ابدأ من» في ترقيم فاتورة المبيعات */
    private static function lastSeq(CashRegister $register): int
    {
        $start = (int) (DocumentNumber::settings((int) $register->branch->establishment_id)['invoice']['start'] ?? 1);

        return max((int) DB::table('offline_invoice_numbers')->where('cash_register_id', $register->id)->max('seq'), $start - 1);
    }

    /** عدد خانات التسلسل، من ترقيم فواتير المبيعات الذي ضبطه التاجر (لا بادئة ولا رمز فرع: الرقم أرقام فقط) */
    public static function digits(CashRegister $register): int
    {
        return (int) (DocumentNumber::settings((int) $register->branch->establishment_id)['invoice']['digits'] ?? 6);
    }

    /** رقم الصندوق في المنشأة: يُسجَّل عند أول حجز بالتالي بعد أكبر رقم فيها، والصناديق المحذوفة تحتفظ بأرقامها */
    public static function registerNo(CashRegister $register): int
    {
        $no = (int) DB::table('cash_registers')->where('id', $register->id)->value('invoice_no');
        if (! $no) {
            $est = (int) $register->branch->establishment_id;
            DB::table('establishments')->where('id', $est)->lockForUpdate()->first(); // صندوقان جديدان معًا في المنشأة
            $no = (int) DB::table('cash_registers')->join('branches', 'branches.id', '=', 'cash_registers.branch_id')
                ->where('branches.establishment_id', $est)->max('cash_registers.invoice_no') + 1;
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
