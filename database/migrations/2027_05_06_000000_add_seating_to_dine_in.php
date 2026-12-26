<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طريقة الجلوس في «محلي» (TAS-3703): الفرع يختار طاولات أو جلسات أو غرفًا، أو أكثر من طريقة، ولكل طريقة قائمة منظمة
 * أو إدخال حر يكتب فيه الكاشير الرقم. الوحدة المنظمة لها نوعها، والطلب الحر يحفظ طريقته وما كتبه الكاشير.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('pos_seating')->nullable()->after('pos_services'); // null = طاولات بقائمة منظمة كما كان
        });
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->string('unit_type', 8)->default('table')->after('name'); // table | session | room
        });
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->string('seat_type', 8)->nullable()->after('dining_table_id');
            $table->string('seat_label', 50)->nullable()->after('seat_type'); // الإدخال الحر: «7» أو «الركن»
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', fn (Blueprint $table) => $table->dropColumn(['seat_type', 'seat_label']));
        Schema::table('dining_tables', fn (Blueprint $table) => $table->dropColumn('unit_type'));
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('pos_seating'));
    }
};
