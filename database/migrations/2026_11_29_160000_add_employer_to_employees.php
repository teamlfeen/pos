<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** جهة عمل الموظف (الكفالة): على سجل المنشأة، أو سجل تجاري آخر، أو أجير، أو عمل حر، أو أخرى */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->string('employer_type', 20)->default('establishment')->after('job_title');
            $t->string('employer_name', 150)->nullable()->after('employer_type');
            $t->string('employer_cr', 20)->nullable()->after('employer_name');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->dropColumn(['employer_type', 'employer_name', 'employer_cr']);
        });
    }
};
