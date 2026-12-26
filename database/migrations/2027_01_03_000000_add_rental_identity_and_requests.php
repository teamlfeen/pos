<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3005: بيانات هوية المستأجر بحقول يخصصها التاجر (تُحفظ في ملف العميل ونسختها في العقد المطبوع)،
 * وخدمات التجهيز في العقد (تركيب، إعداد موقع…) برسومها، وطلبات منيو التأجير الإلكتروني التي تصل نقطة التأجير.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $t) {
            // {id_type, id_version, id_expiry, nationality, address, license, c…} (رقم الهوية وتاريخ الميلاد في عمودَيهما)
            $t->json('identity')->nullable()->after('national_id');
        });
        Schema::table('rental_contracts', function (Blueprint $t) {
            // نسخة بيانات المستأجر وقت العقد: [{key, label, label_en, value}]
            $t->json('identity')->nullable()->after('notes');
            // خدمات التجهيز المختارة [{key, name, name_en, price}] ومجموعها
            $t->json('services')->nullable()->after('delivery_fee');
            $t->decimal('setup_fee', 12, 2)->default(0)->after('services');
        });
        Schema::create('rental_requests', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 20)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('phone', 20);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            // [{item_id, name, quantity, amount}] والإيجار التقديري
            $t->json('items');
            // pickup | delivery
            $t->string('fulfilment', 10)->default('pickup');
            $t->string('address', 500)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->decimal('delivery_fee', 12, 2)->default(0);
            $t->json('services')->nullable();
            $t->json('identity')->nullable();
            $t->decimal('estimate', 14, 2)->default(0);
            $t->string('notes', 500)->nullable();
            // pending | accepted (حُمّل في نقطة التأجير) | done (صدر العقد) | rejected
            $t->string('status', 10)->default('pending');
            $t->string('reject_reason', 300)->nullable();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('rental_contract_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
            $t->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_requests');
        Schema::table('rental_contracts', fn (Blueprint $t) => $t->dropColumn(['identity', 'services', 'setup_fee']));
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn('identity'));
    }
};
