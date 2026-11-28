<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// نصوص الباقة بالإنجليزية لصفحة الأسعار الإنجليزية (/en)؛ الفارغ يعرض النص العربي
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('name_en', 60)->nullable()->after('name');
            $table->string('tagline_en', 160)->nullable()->after('tagline');
            $table->json('features_en')->nullable()->after('features');
        });

        foreach (\App\Models\Plan::DEFAULTS_EN as $code => [$name, $tagline, $features]) {
            DB::table('plans')->where('code', $code)->whereNull('name_en')
                ->update(['name_en' => $name, 'tagline_en' => $tagline, 'features_en' => json_encode($features)]);
        }
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['name_en', 'tagline_en', 'features_en']);
        });
    }
};
