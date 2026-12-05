<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المؤثرون والتسويق بالعمولة (TAS-2848): كود خصم من العروض ورابط تتبع ‎?ref=، والإسناد على الفاتورة والطلب
        Schema::create('influencers', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->json('accounts')->nullable(); // {instagram, snapchat, tiktok, x, youtube}
            $table->string('ref', 40); // رمز رابط التتبع
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete(); // كود الخصم الخاص به
            $table->string('commission_type', 10)->default('percent'); // percent | fixed (لكل طلب)
            $table->decimal('commission_value', 12, 2)->default(0);
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['establishment_id', 'ref']);
        });

        Schema::create('influencer_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('influencer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('ad_cost', 14, 2)->default(0); // تكلفة الإعلان المدفوعة للمؤثر
            $table->decimal('target_roas', 6, 2)->default(2); // العائد المطلوب ليُعد الإعلان ناجحًا
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('influencer_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('influencer_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('visits')->default(0);
            $table->unique(['influencer_id', 'day']);
        });

        Schema::create('influencer_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('influencer_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('paid_on');
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('invoices', fn (Blueprint $table) => $table->foreignId('influencer_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('online_orders', fn (Blueprint $table) => $table->foreignId('influencer_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('influencer_id'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('influencer_id'));
        Schema::dropIfExists('influencer_payouts');
        Schema::dropIfExists('influencer_visits');
        Schema::dropIfExists('influencer_campaigns');
        Schema::dropIfExists('influencers');
    }
};
