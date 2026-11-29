<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $t) {
            $t->string('type', 20)->default('sales')->after('name'); // Department::TYPES
            $t->string('description', 500)->nullable()->after('type');
        });
        // فريق القسم: مدير (واحد) وأعضاء، والموظف يكون في أكثر من قسم
        Schema::create('department_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('role', 10)->default('member'); // manager | member
            $t->timestamps();
            $t->unique(['department_id', 'employee_id']);
        });
        // الموظف عضو في قسمه الأساسي (الموارد البشرية)
        $now = now();
        DB::table('employees')->whereNotNull('department_id')->orderBy('id')->select(['id', 'department_id'])->chunk(500, function ($rows) use ($now) {
            DB::table('department_members')->insertOrIgnore($rows->map(fn ($e) => ['department_id' => $e->department_id, 'employee_id' => $e->id, 'role' => 'member', 'created_at' => $now, 'updated_at' => $now])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_members');
        Schema::table('departments', fn (Blueprint $t) => $t->dropColumn(['type', 'description']));
    }
};
