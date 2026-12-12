<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ملكية الفرع (ملك أو إيجار)، وعقود الإيجار بدفعاتها، وخدمات الفرع (كهرباء، ماء…) بفواتيرها — TAS-2865 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->string('ownership', 10)->nullable(); // owned | rented
            // بلا قيد: fixed_assets تشير إلى branches، والقيد العكسي يصنع دورة تكسر نسخ القاعدة بترتيب المفاتيح (DatabaseCopier)
            $t->unsignedBigInteger('fixed_asset_id')->nullable()->index();
            $t->date('owned_since')->nullable();
            $t->decimal('property_value', 14, 2)->nullable();
            $t->string('deed_number', 60)->nullable();
        });

        Schema::create('branch_leases', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 20)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->string('landlord_name', 150);
            $t->string('landlord_id_number', 30)->nullable();
            $t->string('landlord_phone', 30)->nullable();
            $t->string('landlord_iban', 34)->nullable();
            $t->string('contract_number', 60)->nullable();
            $t->string('ejar_number', 60)->nullable();
            $t->decimal('annual_rent', 14, 2);
            $t->string('frequency', 12); // monthly | quarterly | semiannual | annual
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('auto_renew')->default(false);
            $t->unsignedSmallInteger('notice_days')->default(60);
            $t->decimal('security_deposit', 14, 2)->default(0);
            $t->decimal('annual_increase', 5, 2)->default(0); // نسبة الزيادة السنوية %
            $t->string('file_path')->nullable();
            $t->string('file_name')->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 10)->default('active'); // active | ended
            $t->timestamps();
            $t->index(['establishment_id', 'status']);
        });

        Schema::create('branch_lease_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_lease_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('seq');
            $t->date('period_start');
            $t->date('period_end');
            $t->date('due_on');
            $t->decimal('amount', 14, 2);
            $t->string('status', 10)->default('due'); // due | paid
            $t->foreignId('prepaid_expense_id')->nullable()->constrained()->nullOnDelete();
            $t->date('paid_on')->nullable();
            $t->timestamps();
            $t->unique(['branch_lease_id', 'seq']);
            $t->index(['status', 'due_on']);
        });

        Schema::create('branch_utilities', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 20)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // electricity | water | sewage | internet | phone | gas | other
            $t->string('provider', 120)->nullable();
            $t->string('account_number', 60)->nullable();
            $t->string('meter_number', 60)->nullable();
            $t->string('subscriber_name', 150)->nullable();
            $t->decimal('avg_bill', 12, 2)->nullable();
            $t->unsignedTinyInteger('due_day')->nullable(); // يوم التذكير في الشهر
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('branch_utility_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_utility_id')->constrained()->cascadeOnDelete();
            $t->string('period', 7); // Y-m
            $t->decimal('amount', 12, 2);
            $t->string('bill_number', 60)->nullable();
            $t->date('paid_on');
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['branch_utility_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_utility_bills');
        Schema::dropIfExists('branch_utilities');
        Schema::dropIfExists('branch_lease_payments');
        Schema::dropIfExists('branch_leases');
        Schema::table('branches', function (Blueprint $t) {
            $t->dropIndex(['fixed_asset_id']);
            $t->dropColumn(['fixed_asset_id', 'ownership', 'owned_since', 'property_value', 'deed_number']);
        });
    }
};
