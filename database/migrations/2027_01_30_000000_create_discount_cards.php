<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نشاط بطاقات الخصم (TAS-2984): شبكة شركاء (محلات، ومطاعم، وعيادات، وصيدليات…) بفئات وفروع على الخريطة ومزايا لكل شريك،
 * وخطط عضوية بمدة وسعر تُباع صنفَ خدمة، وبطاقة لكل عضو برقم ورابط، واستخدام البطاقة عند الشريك بقيمة الفاتورة والخصم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_categories', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('discount_categories')->nullOnDelete(); // الطبية ← عيادات، أسنان…
            $t->string('name', 80);
            $t->string('name_en', 80)->nullable();
            $t->string('icon', 20)->default('store'); // مفتاح من DiscountCategory::ICONS
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('discount_partners', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discount_category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('slug', 60);
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('headline', 60)->nullable(); // «حتى 30%» على بطاقة الشريك في الدليل
            $t->text('description')->nullable();
            $t->text('description_en')->nullable();
            $t->string('logo_path')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('whatsapp', 20)->nullable();
            $t->string('email', 120)->nullable();
            $t->string('website', 200)->nullable();
            $t->string('instagram', 60)->nullable();
            $t->string('contact_name', 120)->nullable(); // مسؤول الشراكة (داخلي)
            $t->date('contract_ends_on')->nullable();
            $t->string('verify_token', 43)->unique(); // رابط التحقق السري للشريك
            $t->boolean('is_featured')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['establishment_id', 'slug']);
        });
        Schema::create('discount_partner_branches', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('discount_partner_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('city', 60)->nullable();
            $t->string('district', 80)->nullable();
            $t->string('address', 200)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('hours', 120)->nullable();
            $t->timestamps();
        });
        Schema::create('discount_plans', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('name_en', 80)->nullable();
            $t->string('description', 300)->nullable();
            $t->unsignedSmallInteger('months')->default(12);
            $t->decimal('price', 12, 2)->default(0);
            $t->unsignedTinyInteger('members')->default(1); // بطاقة عائلية: عدد البطاقات في الاشتراك الواحد
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete(); // صنف البيع (خدمة)
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('discount_benefits', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('discount_partner_id')->constrained()->cascadeOnDelete();
            $t->string('title', 120);
            $t->string('title_en', 120)->nullable();
            $t->string('type', 10)->default('percent'); // percent | amount | offer
            $t->decimal('value', 12, 2)->default(0);
            $t->string('scope', 10)->default('all'); // all | category | item
            $t->string('scope_text', 150)->nullable(); // اسم القسم أو الصنف أو الخدمة
            $t->decimal('original_price', 12, 2)->nullable(); // للعرض على صنف: السعر قبل الخصم
            $t->decimal('min_spend', 12, 2)->nullable();
            $t->decimal('max_discount', 12, 2)->nullable();
            $t->unsignedSmallInteger('limit_count')->nullable(); // مرات الاستخدام للبطاقة في الفترة
            $t->string('limit_period', 10)->nullable(); // day | month | year | card
            $t->json('plan_ids')->nullable(); // null = كل الخطط
            $t->string('terms', 500)->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('discount_cards', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discount_plan_id')->constrained()->restrictOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 16)->unique();
            $t->string('token', 43)->unique(); // صفحة البطاقة للعضو
            $t->string('holder_name', 120)->nullable();
            $t->string('holder_phone', 20)->nullable();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('status', 12)->default('active'); // active | cancelled (المنتهية تُحسب من ends_on)
            $t->string('source', 10)->default('manual'); // pos | online | manual
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 200)->nullable();
            $t->unsignedInteger('uses_count')->default(0);
            $t->decimal('saved_total', 12, 2)->default(0);
            $t->timestamps();
            $t->index(['establishment_id', 'status', 'ends_on']);
        });
        Schema::create('discount_card_uses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discount_card_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discount_partner_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discount_partner_branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('discount_benefit_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('bill_amount', 12, 2)->default(0);
            $t->decimal('discount_amount', 12, 2)->default(0);
            $t->string('reference', 60)->nullable(); // رقم فاتورة الشريك
            $t->string('note', 200)->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
            $t->index(['discount_partner_id', 'created_at']);
            $t->index(['discount_card_id', 'discount_benefit_id']);
        });
        Schema::table('wallet_passes', function (Blueprint $t) {
            $t->foreignId('discount_card_id')->nullable()->after('party_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wallet_passes', fn (Blueprint $t) => $t->dropConstrainedForeignId('discount_card_id'));
        foreach (['discount_card_uses', 'discount_cards', 'discount_benefits', 'discount_plans', 'discount_partner_branches', 'discount_partners', 'discount_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
