<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * معرض السيارات، الجزء الثاني (TAS-2931):
 * - حجز رقم الهيكل بعربون: الرقم التسلسلي يبقى في المخزون، ومعه الطلب الذي حجزه وموعد انتهاء الحجز.
 * - طلبات العملاء من صفحة السيارة: تجربة قيادة، وتمويل، ونقل إلى فرع العميل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serial_numbers', function (Blueprint $t) {
            $t->foreignId('reserved_order_id')->nullable()->after('party_id')->constrained('online_orders')->nullOnDelete();
            $t->timestamp('reserved_until')->nullable()->after('reserved_order_id');
        });

        Schema::create('vehicle_leads', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 26)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('online_store_id')->nullable()->constrained()->nullOnDelete();
            // test_drive | finance | transfer
            $t->string('kind', 20);
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('products')->nullOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->string('name', 80);
            $t->string('phone', 20);
            $t->date('preferred_on')->nullable();
            $t->string('preferred_time', 20)->nullable();
            // التمويل: الجهة والدفعة والمدة والقسط والراتب وجهة العمل
            $t->json('details')->nullable();
            $t->string('note', 500)->nullable();
            // new | contacted | scheduled | done | cancelled
            $t->string('status', 20)->default('new');
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('staff_note', 500)->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'status', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_leads');
        Schema::table('serial_numbers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reserved_order_id');
            $t->dropColumn('reserved_until');
        });
    }
};
