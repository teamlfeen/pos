<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// نتيجة التحقق الآلي من آيبان حساب التسوية عند البنك (TAS-2960): verified | unavailable | mismatch | null (لم يُتحقق: الخدمة غير مفعّلة)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_payout_accounts', function (Blueprint $table) {
            $table->string('verify_status', 20)->nullable()->after('holder');
            $table->string('verify_name', 150)->nullable()->after('verify_status');
            $table->string('verify_bank', 100)->nullable()->after('verify_name');
            $table->string('verify_identity', 20)->nullable()->after('verify_bank');
            $table->string('verify_note', 200)->nullable()->after('verify_identity');
            $table->timestamp('verified_at')->nullable()->after('verify_note');
        });
    }

    public function down(): void
    {
        Schema::table('store_payout_accounts', function (Blueprint $table) {
            $table->dropColumn(['verify_status', 'verify_name', 'verify_bank', 'verify_identity', 'verify_note', 'verified_at']);
        });
    }
};
