<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** القوالب لكل مستند مطبوع (PrintTemplates::DOCUMENTS)، والقوالب الموجودة للفاتورة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_templates', function (Blueprint $t) {
            $t->string('document', 32)->default('invoice')->after('establishment_id');
            $t->index(['establishment_id', 'document']);
        });
    }

    public function down(): void
    {
        Schema::table('print_templates', function (Blueprint $t) {
            $t->dropIndex(['establishment_id', 'document']);
            $t->dropColumn('document');
        });
    }
};
