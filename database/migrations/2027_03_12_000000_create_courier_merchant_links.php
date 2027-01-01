<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 6: التجار.
// courier_merchant_links: ربط تاجر (عميل لدى الشركة بعقد أسعاره) بمتجره على لفين بمفتاح يُعرض مرة واحدة (key_hash = sha256)،
// وmerchant_establishment_id = منشأة التاجر عند أول استعمال (لا يستعمل المفتاحَ غيرُها)، وshipment_type_id = نوع الشحن الافتراضي.
// shipments.online_order_id: طلب المتجر الذي أُنشئت منه الشحنة، لتصل حالتها إلى الطلب فورًا.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_merchant_links', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('key_hash', 64)->unique();
            $table->string('key_hint', 8);
            $table->foreignId('merchant_establishment_id')->nullable()->constrained('establishments')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['establishment_id', 'party_id']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('online_order_id')->nullable()->after('party_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('online_order_id');
        });
        Schema::dropIfExists('courier_merchant_links');
    }
};
