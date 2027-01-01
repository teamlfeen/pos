<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// نماذج تسعير الإضافات (TAS-2882): مجانية، أو شراء لمرة واحدة، أو اشتراك شهري و/أو سنوي، مع تجربة اختيارية،
// وسجل لكل منشأة بما فعّلته ودفعته (addon_events)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addon_prices', function (Blueprint $table) {
            $table->string('model', 10)->default('free')->after('addon_key'); // free | once | recurring
            $table->decimal('price_once', 10, 2)->default(0)->after('model');
            $table->unsignedSmallInteger('trial_days')->default(0)->after('price_yearly');
        });
        DB::table('addon_prices')->where(fn ($q) => $q->where('price_monthly', '>', 0)->orWhere('price_yearly', '>', 0))->update(['model' => 'recurring']);

        Schema::table('addon_subscriptions', function (Blueprint $table) {
            // cycle: free | once | monthly | yearly | trial
            $table->timestamp('started_at')->nullable()->after('price');
            $table->timestamp('trial_ends_at')->nullable()->after('ends_at'); // تبقى بعد التجربة فلا تتكرر
            $table->timestamp('reminded_for')->nullable()->after('renew_error');
        });
        DB::table('addon_subscriptions')->whereNull('started_at')->update(['started_at' => DB::raw('created_at')]);

        Schema::create('addon_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('addon_key', 40);
            // activated | deactivated | trial | purchased | subscribed | renewed | renew_failed | renew_stopped | reminded
            $table->string('event', 16);
            $table->string('cycle', 10)->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('online_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['establishment_id', 'id']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_events');
        Schema::table('addon_subscriptions', fn (Blueprint $t) => $t->dropColumn(['started_at', 'trial_ends_at', 'reminded_for']));
        Schema::table('addon_prices', fn (Blueprint $t) => $t->dropColumn(['model', 'price_once', 'trial_days']));
    }
};
