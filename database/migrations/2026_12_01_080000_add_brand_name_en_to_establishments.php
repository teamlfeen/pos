<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** اسم العلامة التجارية بالإنجليزية (TAS-2748): يُعرض حين تكون لغة الواجهة غير العربية */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('brand_name_en', 120)->nullable()->after('brand_name');
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropColumn('brand_name_en');
        });
    }
};
