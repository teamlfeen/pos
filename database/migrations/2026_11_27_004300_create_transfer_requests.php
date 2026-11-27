<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // طلب تحويل مخزون: موقع يحتاج أصناف من موقع آخر (فرع/مستودع) → المرسل يصرفها (تحويل TR) أو يرفض → الطالب يستلم
        Schema::create('transfer_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('number', 40);
            $t->foreignId('from_location_id')->constrained('locations'); // المطلوب منه
            $t->foreignId('to_location_id')->constrained('locations');   // يحتاج البضاعة
            $t->foreignId('from_branch_id')->constrained('branches');
            $t->foreignId('to_branch_id')->constrained('branches');
            $t->string('status', 20)->default('pending'); // pending|sent|received|rejected|cancelled
            $t->string('priority', 10)->default('normal');
            $t->date('needed_by')->nullable();
            $t->text('notes')->nullable();
            $t->string('source', 10)->default('web');
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->foreignId('stock_transfer_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
            $t->index(['from_branch_id', 'status']);
        });
        Schema::create('transfer_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transfer_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 14, 3);        // بالوحدة الأساسية (مثل التحويل)
            $t->decimal('sent_quantity', 14, 3)->nullable();
            $t->string('note', 300)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_request_items');
        Schema::dropIfExists('transfer_requests');
    }
};
