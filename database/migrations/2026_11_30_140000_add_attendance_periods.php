<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * الحضور بأكثر من فترة: فترة دوام ثانية اختيارية للموظف (دوام مسائي/مقسوم)،
 * وسجل الدخول والخروج (attendance_punches) بعدة فترات في اليوم، وسطر attendances يبقى ملخص اليوم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->time('shift2_start')->nullable()->after('shift_end');
            $t->time('shift2_end')->nullable()->after('shift2_start');
        });

        Schema::create('attendance_punches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('in_at');
            $t->timestamp('out_at')->nullable();
            $t->string('source', 10)->default('web'); // web | app | manual
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['attendance_id', 'in_at']);
        });

        // كل يوم مسجل سابقًا يصير فترة واحدة
        DB::table('attendances')->whereNotNull('check_in_at')->orderBy('id')->chunkById(500, function ($rows) {
            DB::table('attendance_punches')->insert($rows->map(fn ($r) => [
                'attendance_id' => $r->id, 'branch_id' => $r->branch_id, 'in_at' => $r->check_in_at, 'out_at' => $r->check_out_at,
                'source' => $r->source, 'recorded_by' => $r->recorded_by, 'created_at' => $r->created_at, 'updated_at' => $r->updated_at,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_punches');
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['shift2_start', 'shift2_end']));
    }
};
