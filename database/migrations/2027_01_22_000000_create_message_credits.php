<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * رصيد رسائل المنشأة (TAS-2883): الأساسية (الدخول والتحقق وروابط الدفع) على المنصة بحد يومي،
 * والثانوية (التذكير والتنبيه والتقييم…) تُخصم من رصيد المنشأة.
 */
return new class extends Migration
{
    private const WELCOME = 10;

    public function up(): void
    {
        Schema::create('message_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 12, 3)->default(0);
            $table->decimal('low_alert', 10, 2)->nullable(); // التنبيه حين يقل الرصيد عنه (null = حد المنصة)
            $table->timestamps();
        });

        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('tier', 10); // basic | secondary
            $table->string('channel', 10)->default('sms');
            $table->string('phone', 20);
            $table->decimal('cost', 10, 3)->default(0); // ما خُصم من رصيد المنشأة
            $table->decimal('platform_cost', 10, 3)->default(0); // ما تتحمله المنصة
            $table->string('status', 10); // sent | failed | blocked
            $table->string('reason', 20)->nullable(); // no_balance | daily_limit | send_failed
            $table->timestamp('created_at')->nullable();
            $table->index(['establishment_id', 'created_at']);
            $table->index(['tier', 'created_at']);
        });

        Schema::create('message_credit_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // topup | grant | adjust
            $table->decimal('amount', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->string('by_name', 120)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['establishment_id', 'created_at']);
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->decimal('credits', 12, 3)->nullable()->after('amount'); // رصيد الرسائل المشحون (purpose = credits)
        });

        // رصيد ترحيبي للمتاجر القائمة، كي لا تتوقف رسائل التذكير والتنبيه التي تعمل لديها الآن
        $now = now();
        DB::table('establishments')->orderBy('id')->pluck('id')->chunk(500)->each(function ($ids) use ($now) {
            DB::table('message_balances')->insert($ids->map(fn ($id) => ['establishment_id' => $id, 'balance' => self::WELCOME, 'created_at' => $now, 'updated_at' => $now])->all());
            DB::table('message_credit_moves')->insert($ids->map(fn ($id) => ['establishment_id' => $id, 'type' => 'grant', 'amount' => self::WELCOME,
                'balance_after' => self::WELCOME, 'note' => 'رصيد ترحيبي', 'created_at' => $now])->all());
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropColumn('credits'));
        Schema::dropIfExists('message_credit_moves');
        Schema::dropIfExists('message_logs');
        Schema::dropIfExists('message_balances');
    }
};
