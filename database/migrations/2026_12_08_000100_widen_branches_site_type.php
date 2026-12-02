<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// أنواع الفرع الفعلية (طلب حسن #108): معرض ومستودع ومركز صيانة ومكتب ومصنع، فيتسع الحقل لـ service_center
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('site_type', 20)->default('store')->change();
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('site_type', 10)->default('store')->change();
        });
    }
};
