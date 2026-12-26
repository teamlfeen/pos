<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// حساب التسوية للمدفوعات الإلكترونية (TAS-2953): حساب واحد لكل منشأة تراجعه المنصة قبل أي تسوية.
// الحسابات المحددة سابقًا (settings.store_payout_account_id) تُنقل معتمدة كي لا تتوقف تسوياتها.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('iban', 34);
            $table->string('bank_name', 80)->nullable();
            $table->string('holder', 150);
            $table->string('certificate_path')->nullable();
            $table->string('certificate_name')->nullable();
            $table->string('status', 12)->default('pending');
            $table->string('reason', 300)->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        $now = now();
        foreach (DB::table('establishments')->whereNotNull('settings')->get(['id', 'settings']) as $est) {
            $id = json_decode((string) $est->settings, true)['store_payout_account_id'] ?? null;
            $bank = $id ? DB::table('financial_accounts')->where('id', $id)->where('establishment_id', $est->id)->first() : null;
            if (! $bank || ! $bank->iban) {
                continue;
            }
            DB::table('store_payout_accounts')->insert([
                'establishment_id' => $est->id, 'financial_account_id' => $bank->id, 'iban' => strtoupper(str_replace(' ', '', $bank->iban)),
                'bank_name' => $bank->bank_name ?? null, 'holder' => $bank->name, 'status' => 'approved',
                'submitted_at' => $now, 'reviewed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_payout_accounts');
    }
};
