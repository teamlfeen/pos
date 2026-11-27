<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // موقع العميل الدقيق ووقت وصول المندوب (من زر «استخدم موقعي» أو رابط خرائط ملصوق في العنوان)
        Schema::table('online_orders', function (Blueprint $table) {
            $table->decimal('lat', 10, 7)->nullable()->after('address');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
            $table->timestamp('arrived_at')->nullable()->after('out_at'); // المندوب ضغط «وصلت» عند العميل
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn(['lat', 'lng', 'arrived_at']);
        });
    }
};
