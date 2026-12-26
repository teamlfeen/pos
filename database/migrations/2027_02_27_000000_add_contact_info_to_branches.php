<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// بيانات تواصل الفرع في ترويسة المستندات (TAS-3230): الهاتف الثابت، والبريد، والموقع، والسجل التجاري الفرعي، والاسم بالإنجليزية
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('contact_info')->nullable()->after('whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('contact_info');
        });
    }
};
