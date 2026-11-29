<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** حجز المواعيد في مراكز الصيانة: إعداد الحجز لكل مركز، والمواعيد (من الموظف أو من صفحة الحجز العامة) وتتحول إلى أمر شغل عند الحضور */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $t) {
            // {booking: {on, from, to, slot, capacity, days[]}}
            $t->json('settings')->nullable()->after('service_kind');
        });
        Schema::create('service_appointments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('customer_name', 120);
            $t->string('customer_phone', 20);
            $t->string('item', 150)->nullable();
            $t->string('note', 500)->nullable();
            $t->dateTime('starts_at');
            $t->string('status', 20)->default('booked'); // booked | arrived | cancelled | no_show
            $t->string('source', 10)->default('staff'); // staff | online
            $t->foreignId('work_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['location_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_appointments');
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('settings'));
    }
};
