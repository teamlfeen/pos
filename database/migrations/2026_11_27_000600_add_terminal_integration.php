<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_terminals', function (Blueprint $table) {
            // manual = الكاشير يدخل المبلغ في الجهاز ويسجّل رقم الموافقة
            // integrated = الصندوق يرسل المبلغ للجهاز (ECR) ويستلم النتيجة تلقائياً
            $table->string('integration', 20)->default('manual')->after('provider');
            $table->string('driver', 30)->nullable()->after('integration'); // simulator | geidea | neoleap | ...
            $table->text('connection')->nullable()->after('driver'); // encrypted json: host/port/serial أو بيانات API المزود
            $table->timestamp('last_seen_at')->nullable();
        });

        // كل عملية أُرسلت لجهاز الشبكة ونتيجتها
        Schema::create('terminal_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // مرجعنا للعملية عند المزود (ECR reference)
            $table->foreignId('payment_terminal_id')->constrained();
            $table->foreignId('cash_register_id')->nullable()->constrained();
            $table->nullableMorphs('source'); // فاتورة أو حركة يدوية
            $table->string('type', 20)->default('purchase'); // purchase | refund | void
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('pending'); // pending | approved | declined | cancelled | timeout | failed
            $table->string('rrn', 20)->nullable(); // Retrieval Reference Number
            $table->string('auth_code', 12)->nullable();
            $table->string('card_scheme', 20)->nullable(); // mada | visa | mastercard | amex ...
            $table->string('masked_pan', 25)->nullable();
            $table->string('response_code', 10)->nullable();
            $table->string('message')->nullable();
            $table->json('raw')->nullable();
            $table->foreignId('cash_movement_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['payment_terminal_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_transactions');
        Schema::table('payment_terminals', function (Blueprint $table) {
            $table->dropColumn(['integration', 'driver', 'connection', 'last_seen_at']);
        });
    }
};
