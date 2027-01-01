<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مواعيد الورش ومراكز الصيانة (TAS-3146): الموعد لسيارة أو أكثر (vehicles: النوع واللوحة والخدمة لكل سيارة)،
 * ويشغل من سعة مقدم الخدمة (الرافعات أو الفنيين) بعدد سياراته (units)، و«الاستلام» يفتح أمر شغل لكل سيارة (work_orders.appointment_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $t) {
            $t->unsignedTinyInteger('units')->default(1)->after('mode');
            $t->json('vehicles')->nullable()->after('units');
        });
        Schema::table('work_orders', function (Blueprint $t) {
            $t->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('appointment_id'));
        Schema::table('appointments', fn (Blueprint $t) => $t->dropColumn(['units', 'vehicles']));
    }
};
