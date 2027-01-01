<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المنتجات الرقمية (TAS-2775): صنف نوعه digital بثلاثة أشكال — ملف للتحميل، أو رموز وقسائم لها مخزون من
 * الرموز المستوردة، أو ترخيص يُولَّد عند البيع. كل وحدة مبيعة تسليم (digital_deliveries) برابط عام وحد تحميل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('digital_kind', 10)->nullable()->after('type'); // file | codes | license
            $t->json('digital')->nullable()->after('digital_kind'); // الملف، وحد التحميل، ومدة الرابط، وقالب الترخيص، والتعليمات، وحد التنبيه
        });

        Schema::create('digital_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->text('code'); // مشفّر
            $t->char('code_hash', 64); // لمنع تكرار الرمز في الصنف نفسه
            $t->string('hint', 12); // آخر أربعة أحرف للعرض
            $t->string('status', 10)->default('available'); // available | reserved (سُلِّم على طلب إلكتروني لم يُفوتر) | sold | void
            $t->decimal('cost', 14, 4)->default(0);
            $t->date('expires_on')->nullable();
            $t->string('batch', 40)->nullable(); // دفعة الاستيراد
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->timestamp('sold_at')->nullable();
            $t->timestamps();
            $t->unique(['product_id', 'code_hash']);
            $t->index(['product_id', 'status']);
        });

        Schema::create('digital_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10); // file | codes | license
            $t->foreignId('digital_code_id')->nullable()->unique()->constrained()->nullOnDelete(); // الرمز لا يُسلَّم مرتين
            $t->text('license_key')->nullable(); // مشفّر
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('token', 40)->unique();
            $t->unsignedSmallInteger('downloads')->default(0);
            $t->unsignedSmallInteger('max_downloads')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('opened_at')->nullable(); // أول عرض للرمز أو أول تحميل
            $t->timestamp('emailed_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoke_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['invoice_id']);
            $t->index(['online_order_id']);
        });

        Schema::create('digital_code_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('digital_code_id')->constrained()->cascadeOnDelete();
            $t->string('action', 12); // imported | reserved | sold | voided | restocked
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_code_logs');
        Schema::dropIfExists('digital_deliveries');
        Schema::dropIfExists('digital_codes');
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['digital_kind', 'digital']));
    }
};
