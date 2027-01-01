<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 4: التتبع الحي. يرسل تطبيق المندوب موقعه أثناء الجولة الخارجة، ويظهر آخر موقع
// للمستلم في صفحة التتبع ما دامت شحنته «خرجت للتوصيل» (ولا يُحفظ سجل المواقع).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_runs', function (Blueprint $table) {
            $table->decimal('last_lat', 10, 7)->nullable()->after('cod_handed');
            $table->decimal('last_lng', 10, 7)->nullable()->after('last_lat');
            $table->timestamp('last_ping_at')->nullable()->after('last_lng');
        });
    }

    public function down(): void
    {
        Schema::table('courier_runs', function (Blueprint $table) {
            $table->dropColumn(['last_lat', 'last_lng', 'last_ping_at']);
        });
    }
};
