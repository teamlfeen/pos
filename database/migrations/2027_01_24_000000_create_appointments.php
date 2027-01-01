<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حجز المواعيد (TAS-2981): خدمات تُحجز بمدة وسعر وعربون، ومقدمو خدمة بتقويم (ساعات العمل والإجازات والفاصل والسعة)،
 * والمواعيد حضوريًا أو عن بعد برابط اجتماع، وعربون يُدفع برابط دفع (pay_requests.appointment_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookable_services', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('description', 500)->nullable();
            $t->unsignedSmallInteger('duration'); // بالدقائق
            $t->decimal('price', 12, 2)->default(0);
            $t->string('modes', 10)->default('in_person'); // in_person | remote | both
            $t->string('prepay', 10)->default('none'); // none | deposit | full
            $t->decimal('deposit', 12, 2)->nullable();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('appointment_providers', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('name', 120);
            $t->string('name_en', 120)->nullable();
            $t->string('title', 120)->nullable();
            $t->string('title_en', 120)->nullable();
            $t->string('phone', 20)->nullable();
            $t->json('hours'); // {"0":[["09:00","13:00"],["16:00","21:00"]], …} بيوم الأسبوع (0 = الأحد)
            $t->unsignedSmallInteger('gap')->default(0); // فاصل بعد كل موعد بالدقائق
            $t->unsignedTinyInteger('capacity')->default(1); // مواعيد في الوقت نفسه
            $t->string('modes', 10)->default('both');
            $t->string('meeting_link', 255)->nullable(); // رابط ثابت (Google Meet أو Zoom…) بدل الغرفة التلقائية
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('appointment_provider_service', function (Blueprint $t) {
            $t->foreignId('appointment_provider_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bookable_service_id')->constrained()->cascadeOnDelete();
            $t->primary(['appointment_provider_id', 'bookable_service_id'], 'aps_primary');
        });
        Schema::create('provider_time_off', function (Blueprint $t) {
            $t->id();
            $t->foreignId('appointment_provider_id')->constrained()->cascadeOnDelete();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('note', 150)->nullable();
            $t->timestamps();
            $t->index(['appointment_provider_id', 'starts_at']);
        });
        Schema::create('appointments', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('appointment_provider_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bookable_service_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('number', 20);
            $t->string('customer_name', 120);
            $t->string('customer_phone', 20);
            $t->string('customer_email', 150)->nullable();
            $t->string('mode', 10); // in_person | remote
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('status', 20)->default('booked'); // pending_payment | booked | arrived | no_show | cancelled
            $t->string('source', 10)->default('staff'); // staff | online
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('pay_amount', 12, 2)->default(0); // المطلوب مقدمًا
            $t->decimal('paid', 12, 2)->default(0);
            $t->dateTime('hold_until')->nullable(); // الوقت محجوز حتى هذا الموعد بانتظار الدفع
            $t->foreignId('customer_deposit_id')->nullable()->constrained()->nullOnDelete();
            $t->string('meeting_url', 255)->nullable();
            $t->string('token', 43)->unique(); // صفحة العميل لموعده
            $t->string('note', 500)->nullable();
            $t->string('cancel_reason', 200)->nullable();
            $t->unsignedTinyInteger('reschedules')->default(0);
            $t->dateTime('cancelled_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['appointment_provider_id', 'starts_at']);
            $t->index(['establishment_id', 'starts_at']);
        });
        Schema::table('pay_requests', function (Blueprint $t) {
            $t->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pay_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('appointment_id');
        });
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('provider_time_off');
        Schema::dropIfExists('appointment_provider_service');
        Schema::dropIfExists('appointment_providers');
        Schema::dropIfExists('bookable_services');
    }
};
