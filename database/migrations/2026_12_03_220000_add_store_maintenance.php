<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * حالة المتجر (TAS-2920): مفتوح (is_active)، أو مغلق مؤقتًا، أو صيانة (maintenance: صفحة الصيانة فقط للعملاء)،
     * وصفحة الصيانة التي يصممها التاجر، وجوالات «أبلغني عند الافتتاح».
     */
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->boolean('maintenance')->default(false)->after('is_active');
            $table->json('maintenance_page')->nullable()->after('maintenance');
        });

        Schema::create('store_open_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('locale', 2)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->unique(['online_store_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_open_alerts');
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn(['maintenance', 'maintenance_page']);
        });
    }
};
