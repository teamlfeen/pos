<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 5: الخزائن الذكية.
// locker_compartments: الشحنة الحالية في الخانة، وopen_requested_at = طلب فتح ينتظر جهاز الخزانة (إيداع أو سحب أو فتح يدوي).
// locker_events: سجل الخزانة (إيداع، واستلام، وفتح، وانتهاء، وسحب، ورمز خطأ) لا يُعدَّل.
// service_points: device_token = بصمة sha256 لتوكن جهاز الخزانة (يُعرض مرة واحدة)، وhold_days = مدة الحفظ بالأيام.
// shipments: الخانة، ونهاية مدة الحفظ، والتمديد (مرة واحدة)، وتذكير ما قبل الانتهاء.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locker_compartments', function (Blueprint $table) {
            $table->foreignId('shipment_id')->nullable()->after('is_cold')->constrained()->nullOnDelete();
            $table->timestamp('open_requested_at')->nullable()->after('shipment_id');
        });

        Schema::create('locker_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compartment_id')->nullable()->constrained('locker_compartments')->nullOnDelete();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12);
            $table->string('actor', 10);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 250)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['service_point_id', 'created_at']);
        });

        Schema::table('service_points', function (Blueprint $table) {
            $table->string('device_token', 64)->nullable()->unique()->after('is_active');
            $table->unsignedTinyInteger('hold_days')->default(3)->after('device_token');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('locker_compartment_id')->nullable()->after('driver_id')->constrained()->nullOnDelete();
            $table->timestamp('hold_until')->nullable()->after('locker_compartment_id');
            $table->boolean('hold_extended')->default(false)->after('hold_until');
            $table->timestamp('reminded_at')->nullable()->after('hold_extended');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('locker_compartment_id');
            $table->dropColumn(['hold_until', 'hold_extended', 'reminded_at']);
        });
        Schema::table('service_points', function (Blueprint $table) {
            $table->dropUnique(['device_token']);
            $table->dropColumn(['device_token', 'hold_days']);
        });
        Schema::dropIfExists('locker_events');
        Schema::table('locker_compartments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipment_id');
            $table->dropColumn('open_requested_at');
        });
    }
};
