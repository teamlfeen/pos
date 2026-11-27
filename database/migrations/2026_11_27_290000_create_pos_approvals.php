<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->decimal('max_discount_percent', 5, 2)->nullable(); // null = بدون حد
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('pos_pin')->nullable(); // رمز موافقة المدير في نقطة البيع (مشفّر)
        });
        Schema::create('pos_approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cash_register_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('approver_id')->constrained('users')->cascadeOnDelete();
            $t->string('action', 20)->default('discount');
            $t->decimal('percent', 5, 2); // أعلى نسبة خصم على سطر وافق عليها
            $t->decimal('amount', 12, 2)->default(0); // قيمة الخصم اليدوي وقت الموافقة
            $t->string('reason', 200)->nullable();
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('used_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->index(['establishment_id', 'created_at']);
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('discount_approved_by')->nullable()->constrained('users')->nullOnDelete();
        });
        // الأدوار الجاهزة الموجودة: مدير الفرع يوافق، والكاشير حده 10%
        foreach (DB::table('roles')->where('is_system', true)->where('name', 'مدير فرع')->get() as $r) {
            $p = json_decode($r->permissions, true) ?: [];
            if (! in_array('approve', $p, true)) {
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode([...$p, 'approve'])]);
            }
        }
        DB::table('roles')->where('is_system', true)->where('name', 'كاشير')->update(['max_discount_percent' => 10]);
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('discount_approved_by'));
        Schema::dropIfExists('pos_approvals');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('pos_pin'));
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('max_discount_percent'));
    }
};
