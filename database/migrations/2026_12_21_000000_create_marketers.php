<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * التسويق بالعمولة للمنصة (TAS-2975): مسوقون برموز وروابط، يمنحون المشترك خصمًا ويكسبون عمولة في رصيدهم،
 * والعمولة تصير قابلة للسحب بعد مدة، وتُسحب إن استُرد الاشتراك، والسحب طلب تعتمده المنصة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketers', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->string('name', 120);
            $table->string('phone', 20)->unique();
            $table->string('email', 190)->nullable();
            $table->string('code', 20)->unique();
            $table->string('iban', 34)->nullable();
            $table->string('holder', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('max_uses')->nullable();   // أقصى عدد متاجر تُنسب إليه
            $table->date('expires_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::table('establishments', function (Blueprint $table) {
            $table->foreignId('marketer_id')->nullable()->constrained('marketers')->nullOnDelete();
            $table->timestamp('marketer_at')->nullable();
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->foreignId('marketer_id')->nullable()->constrained('marketers')->nullOnDelete();
            $table->decimal('list_amount', 12, 2)->nullable();  // السعر قبل خصم المسوق
            $table->decimal('discount', 12, 2)->default(0);
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->foreignId('marketer_id')->nullable()->constrained('marketers')->nullOnDelete();
            $table->decimal('list_amount', 12, 2)->nullable();
            $table->decimal('discount', 12, 2)->default(0);
        });

        Schema::create('marketer_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('marketer_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 10);                        // pending | paid | rejected
            $table->string('iban', 34)->nullable();
            $table->string('holder', 120)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['marketer_id', 'status']);
        });

        Schema::create('marketer_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);                          // first | renewal | reversal
            $table->decimal('base', 12, 2);                      // سعر الباقة قبل الخصم
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('paid', 12, 2)->default(0);          // ما دفعه المشترك
            $table->decimal('amount', 12, 2);                    // العمولة (سالبة لعكس عمولة صُرفت)
            $table->string('status', 10);                        // pending | reversed | paid
            $table->timestamp('available_at');
            $table->foreignId('marketer_payout_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['marketer_id', 'status']);
            $table->unique(['subscription_payment_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketer_commissions');
        Schema::dropIfExists('marketer_payouts');
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketer_id');
            $table->dropColumn(['list_amount', 'discount']);
        });
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketer_id');
            $table->dropColumn(['list_amount', 'discount']);
        });
        Schema::table('establishments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketer_id');
            $table->dropColumn('marketer_at');
        });
        Schema::dropIfExists('marketers');
    }
};
