<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الطلب من المنيو الإلكتروني (قائمة الفرع /m): طرق الطلب التي يفعّلها التاجر لكل فرع (محلي، استلام، من السيارة، توصيل) بشروطها،
     * وطلب المنيو يُحفظ في table_requests بلا طاولة غالبًا، ومعه نوعه وبيانات الزبون.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('menu_ordering')->nullable();
        });
        Schema::table('table_requests', function (Blueprint $table) {
            $table->foreignId('dining_table_id')->nullable()->change();
            $table->string('service', 12)->nullable()->after('kind'); // null = من رمز الطاولة؛ dine_in | pickup | curbside | delivery من المنيو
            $table->json('contact')->nullable()->after('notes'); // {name, phone, time, car, spot, address, map, fee}
        });
    }

    public function down(): void
    {
        Schema::table('table_requests', function (Blueprint $table) {
            $table->dropColumn(['service', 'contact']);
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('menu_ordering');
        });
    }
};
