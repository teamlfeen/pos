<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ربط متجر خارجي (زد، سلة): الطلبات تصل إلى «طلبات المتجر» عبر متجرنا المحلي، والمخزون يُرسل إليه حسب SKU
        Schema::create('store_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('online_store_id')->constrained()->cascadeOnDelete(); // الفرع والموقع ورقم الطلب
            $table->string('provider', 20); // zid | salla
            $table->string('status', 20)->default('pending'); // pending | connected | error | disconnected
            $table->string('external_store_id', 40)->nullable();
            $table->string('external_store_name')->nullable();
            $table->text('credentials')->nullable(); // encrypted: access/manager token، refresh token
            $table->timestamp('token_expires_at')->nullable();
            $table->string('webhook_token', 64)->unique(); // في رابط الـ webhook (المزود لا يوقّع الطلبات)
            $table->string('oauth_state', 64)->nullable();
            $table->boolean('import_orders')->default(true);
            $table->boolean('sync_stock')->default(true);
            $table->foreignId('settlement_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete(); // مستحقات المتجر للطلبات المدفوعة إلكترونيًا
            $table->timestamp('last_stock_sync_at')->nullable();
            $table->timestamp('last_order_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'provider']);
        });

        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('online_store_id'); // null = متجرنا، zid، salla
            $table->string('external_id', 64)->nullable()->after('source');
            $table->string('external_number', 40)->nullable()->after('external_id');
            $table->boolean('paid_online')->default(false)->after('total');
            $table->unique(['establishment_id', 'source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropUnique(['establishment_id', 'source', 'external_id']);
            $table->dropColumn(['source', 'external_id', 'external_number', 'paid_online']);
        });
        Schema::dropIfExists('store_integrations');
    }
};
