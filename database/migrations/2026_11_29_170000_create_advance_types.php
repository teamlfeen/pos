<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** أنواع السلف لكل منشأة (آخر الشهر، أقساط، استثنائية…) بحدودها، وصلاحية السلف الاستثنائية لمدير الفرع */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advance_types', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('mode', 20)->default('installments'); // month_end (يُستقطع كاملًا من راتب الشهر) | installments
            $t->unsignedSmallInteger('max_installments')->nullable();
            $t->decimal('max_amount', 14, 2)->nullable();
            $t->decimal('max_salary_percent', 5, 2)->nullable(); // حد السلفة نسبةً من إجمالي الراتب
            $t->boolean('manager_only')->default(false); // تظهر لصاحب صلاحية السلف الاستثنائية فقط
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['establishment_id', 'name']);
        });
        Schema::table('employee_advances', function (Blueprint $t) {
            $t->foreignId('advance_type_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
        });
        DB::table('roles')->where('is_system', true)->where('name', 'مدير فرع')->orderBy('id')->each(function ($r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (! in_array('advance-special', $p, true)) {
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode([...$p, 'advance-special'])]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('employee_advances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('advance_type_id');
        });
        Schema::dropIfExists('advance_types');
    }
};
