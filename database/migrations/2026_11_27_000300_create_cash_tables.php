<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // حسابات تستقبل الفلوس: نقدية / بنك / محفظة
        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // cash | bank | wallet
            $table->string('name');
            $table->string('bank_name')->nullable();
            $table->string('iban', 34)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->decimal('balance', 16, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cash_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete(); // المعرض اللي يبيع منه
            $table->foreignId('cash_account_id')->constrained('financial_accounts');
            $table->string('code', 20);
            $table->string('name');
            $table->string('printer_type', 20)->default('thermal80'); // thermal58 | thermal80 | a4
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['branch_id', 'code']);
        });

        // أجهزة الشبكة (مدى/فيزا)
        Schema::create('payment_terminals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('settlement_account_id')->constrained('financial_accounts'); // الحساب التابع له
            $table->string('name');
            $table->string('terminal_id', 30); // TID رقم الجهاز
            $table->string('merchant_id', 30)->nullable(); // MID
            $table->string('provider', 50)->nullable(); // Geidea, NeoLeap, Al Rajhi...
            $table->string('serial_number', 50)->nullable();
            $table->decimal('fee_percent', 5, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['branch_id', 'terminal_id']);
        });

        Schema::create('register_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained();
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_cash', 14, 2)->default(0);
            $table->decimal('expected_cash', 14, 2)->nullable();
            $table->decimal('counted_cash', 14, 2)->nullable();
            $table->json('totals')->nullable(); // ملخص الإغلاق حسب الطريقة والجهاز
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['cash_register_id', 'closed_at']);
        });

        // كل داخل وطالع
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('cash_register_id')->nullable()->constrained();
            $table->foreignId('register_session_id')->nullable()->constrained();
            $table->string('direction', 3); // in | out
            $table->string('method', 20); // cash | card | transfer
            $table->decimal('amount', 14, 2);
            $table->foreignId('financial_account_id')->constrained(); // الحساب اللي استلم/صرف
            $table->foreignId('payment_terminal_id')->nullable()->constrained();
            $table->string('reference', 100)->nullable(); // رقم العملية / التحويل
            $table->string('category', 30); // sale | sale_return | purchase | expense | deposit | withdrawal | transfer
            $table->nullableMorphs('source');
            $table->foreignId('party_id')->nullable()->constrained();
            $table->string('description')->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->index(['register_session_id', 'method']);
            $table->index(['financial_account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('register_sessions');
        Schema::dropIfExists('payment_terminals');
        Schema::dropIfExists('cash_registers');
        Schema::dropIfExists('financial_accounts');
    }
};
