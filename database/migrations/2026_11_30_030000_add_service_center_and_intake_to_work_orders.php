<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** مركز الصيانة نوع موقع (سيارات أو أجهزة أو عام)، وأمر الشغل يحمل نوعه وبيانات الاستلام (العداد والوقود والملحقات ورسمة الضرر) ورقم الدور */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $t) {
            // لمراكز الصيانة: vehicle | device | general
            $t->string('service_kind', 20)->nullable()->after('type');
        });
        Schema::table('work_orders', function (Blueprint $t) {
            $t->foreignId('location_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
            $t->string('kind', 20)->default('general')->after('location_id');
            // {odometer, fuel, accessories[], passcode, condition, damage[{v,x,y,note}]}
            $t->json('intake')->nullable()->after('identifier');
            $t->unsignedSmallInteger('queue_no')->nullable()->after('number');
        });
        Schema::table('work_order_photos', function (Blueprint $t) {
            // intake = عند الاستلام، work = أثناء العمل، delivery = قبل التسليم
            $t->string('stage', 20)->default('work')->after('path');
        });
    }

    public function down(): void
    {
        Schema::table('work_order_photos', fn (Blueprint $t) => $t->dropColumn('stage'));
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('location_id');
            $t->dropColumn(['kind', 'intake', 'queue_no']);
        });
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('service_kind'));
    }
};
