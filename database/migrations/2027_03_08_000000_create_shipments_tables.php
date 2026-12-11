<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 2: الشحنة والبوليصة.
// shipments: رقم البوليصة (number، فريد على مستوى النظام لأنه يُبحث به في صفحة التتبع العامة) ورمز التتبع (token)، والمرسل
// والمستلم بعنوانيهما الوطنيين، وطريقة التسليم ونقطة الوجهة، والأوزان (الفعلي والحجمي والمحتسب)، والسعر من قائمة الأسعار،
// ومبلغ التحصيل عند الاستلام، والحالة. extra = إعداد النوع المطلوب (الحرارة، وشهادة الحيوان…).
// shipment_pieces: قطع الشحنة، ولكل قطعة باركود (رقم البوليصة-رقم القطعة) وأبعاد ووزن، وملصقها مستقل.
// shipment_events: سجل الحالات (المحطة، والموظف، والملاحظة)، ومنه صفحة التتبع.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('number', 16)->unique();
            $table->string('token', 40)->unique();
            $table->foreignId('shipment_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 60)->nullable();
            $table->string('sender_name', 120);
            $table->string('sender_phone', 20);
            $table->string('sender_city', 80);
            $table->string('sender_national_address', 8)->nullable();
            $table->string('sender_address', 250)->nullable();
            $table->string('receiver_name', 120);
            $table->string('receiver_phone', 20);
            $table->string('receiver_city', 80);
            $table->string('receiver_district', 80)->nullable();
            $table->string('receiver_national_address', 8)->nullable();
            $table->string('receiver_address', 250)->nullable();
            $table->string('method', 8)->default('door');
            $table->foreignId('origin_point_id')->nullable()->constrained('service_points')->nullOnDelete();
            $table->foreignId('destination_point_id')->nullable()->constrained('service_points')->nullOnDelete();
            $table->foreignId('current_point_id')->nullable()->constrained('service_points')->nullOnDelete();
            $table->unsignedSmallInteger('pieces_count')->default(1);
            $table->decimal('actual_weight', 9, 3)->default(0);
            $table->decimal('volumetric_weight', 9, 3)->default(0);
            $table->decimal('chargeable_weight', 9, 3)->default(0);
            $table->string('contents', 200)->nullable();
            $table->decimal('declared_value', 12, 2)->default(0);
            $table->decimal('cod_amount', 12, 2)->default(0);
            $table->foreignId('rate_card_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('price', 12, 2)->default(0);
            $table->json('price_breakdown')->nullable();
            $table->string('payer', 8)->default('sender');
            $table->json('extra')->nullable();
            $table->string('status', 20)->default('created');
            $table->timestamp('status_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
            $table->index(['establishment_id', 'created_at']);
        });

        Schema::create('shipment_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->string('barcode', 24)->unique();
            $table->decimal('weight', 9, 3)->default(0);
            $table->decimal('length', 7, 1)->nullable();
            $table->decimal('width', 7, 1)->nullable();
            $table->decimal('height', 7, 1)->nullable();
            $table->string('description', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('shipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->foreignId('service_point_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 250)->nullable();
            $table->boolean('notified')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index(['shipment_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_events');
        Schema::dropIfExists('shipment_pieces');
        Schema::dropIfExists('shipments');
    }
};
