<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // الأصول الثابتة: سجل الأصل، الإهلاك الشهري بالقسط الثابت، والاستبعاد (بيع/إتلاف)
        Schema::create('fixed_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 30);
            $t->string('name', 150);
            $t->string('category', 30);
            $t->string('serial', 100)->nullable();
            $t->date('acquired_on');
            $t->decimal('cost', 14, 2);
            $t->decimal('vat', 14, 2)->default(0);
            $t->decimal('salvage_value', 14, 2)->default(0);
            $t->unsignedSmallInteger('useful_life_months');
            $t->string('depreciation_start', 7); // Y-m
            $t->string('funding', 20); // account | opening
            $t->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('supplier_name', 150)->nullable();
            $t->string('supplier_invoice', 60)->nullable();
            $t->decimal('opening_accumulated', 14, 2)->default(0);
            $t->string('status', 20)->default('active'); // active | disposed
            $t->date('disposed_on')->nullable();
            $t->string('disposal_type', 20)->nullable(); // sale | scrap
            $t->decimal('disposal_amount', 14, 2)->default(0);
            $t->foreignId('disposal_account_id')->nullable()->constrained('financial_accounts')->nullOnDelete();
            $t->string('disposal_note', 255)->nullable();
            $t->string('notes', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
        });

        Schema::create('depreciation_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('month', 7);
            $t->decimal('total', 14, 2)->default(0);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'month']);
        });

        Schema::create('asset_depreciations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('depreciation_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 14, 2);
            $t->unique(['depreciation_run_id', 'fixed_asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('depreciation_runs');
        Schema::dropIfExists('fixed_assets');
    }
};
