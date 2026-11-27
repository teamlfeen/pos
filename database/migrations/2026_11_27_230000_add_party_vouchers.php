<?php

use App\Support\DocumentNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** سندات القبض والصرف للعملاء والموردين: رقم السند، توزيعه على الفواتير، رابطه العام، وإلغاؤه بحركة عكسية */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $t) {
            $t->string('voucher_number', 40)->nullable()->index();
            $t->string('voucher_token', 40)->nullable()->unique();
            $t->json('allocations')->nullable();
            $t->foreignId('reversal_of_id')->nullable()->constrained('cash_movements')->nullOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason')->nullable();
        });

        // السندات القديمة تاخذ أرقام بالترتيب
        $branches = DB::table('branches')->pluck('code', 'id');
        DB::table('cash_movements')->whereIn('category', ['customer_payment', 'supplier_payment'])->orderBy('id')->get(['id', 'establishment_id', 'branch_id', 'direction'])
            ->each(fn ($m) => DB::table('cash_movements')->where('id', $m->id)->update([
                'voucher_number' => DocumentNumber::next($m->establishment_id, $m->branch_id, $m->direction === 'in' ? 'receipt_voucher' : 'payment_voucher', $branches[$m->branch_id] ?? null),
                'voucher_token' => Str::random(40),
            ]));
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reversal_of_id');
            $t->dropConstrainedForeignId('cancelled_by');
            $t->dropUnique(['voucher_token']);
            $t->dropIndex(['voucher_number']);
            $t->dropColumn(['voucher_number', 'voucher_token', 'allocations', 'cancelled_at', 'cancel_reason']);
        });
    }
};
