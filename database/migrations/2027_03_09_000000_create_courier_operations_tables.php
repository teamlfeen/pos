<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شركة الشحن والتوصيل (TAS-3370)، المرحلة 3: التشغيل.
// manifests: كشف تحميل بين محطتين (من مركز إلى مركز أو نقطة)، يُرسل فتصير شحناته «في الطريق»، ويُستلم بمسح قطعه في الوجهة،
// وmanifest_shipment.received_at = وصلت (null بعد الإغلاق = ناقصة).
// courier_runs: جولة المندوب من محطة: تُسند إليها شحنات التوصيل للباب، وتخرج فتصل المستلمين رسائل برمز التسليم، وتُغلق بعد
// تسجيل نتيجة كل شحنة، ومعها مبلغ التحصيل النقدي الذي سلّمه المندوب.
// shipment_scans: سجل مسح القطع في المحطات والكشوف والجولات (لا يُعدَّل).
// على shipments: الجولة والمندوب، ورمز التسليم، وإثبات التسليم (المستلم وصلته وهويته والموقع، والتوقيع والصورة)، والمحصَّل.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manifests', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->foreignId('from_point_id')->constrained('service_points')->cascadeOnDelete();
            $table->foreignId('to_point_id')->constrained('service_points')->cascadeOnDelete();
            $table->string('vehicle', 40)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('note', 250)->nullable();
            $table->string('status', 12)->default('open');
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->index(['establishment_id', 'status']);
        });

        Schema::create('manifest_shipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manifest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->unique(['manifest_id', 'shipment_id']);
        });

        Schema::create('courier_runs', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->foreignId('driver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('service_point_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('open');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('cod_expected', 12, 2)->default(0);
            $table->decimal('cod_collected', 12, 2)->default(0);
            $table->decimal('cod_handed', 12, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['establishment_id', 'number']);
            $table->index(['establishment_id', 'status']);
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('run_id')->nullable()->after('current_point_id')->constrained('courier_runs')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->after('run_id')->constrained('users')->nullOnDelete();
            $table->string('delivery_code', 6)->nullable()->after('attempts');
            $table->json('pod')->nullable()->after('delivered_at');
            $table->string('pod_signature_path')->nullable()->after('pod');
            $table->string('pod_photo_path')->nullable()->after('pod_signature_path');
            $table->decimal('cod_collected', 12, 2)->default(0)->after('cod_amount');
            $table->string('cod_method', 8)->nullable()->after('cod_collected');
        });

        Schema::create('shipment_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('piece_id')->nullable()->constrained('shipment_pieces')->cascadeOnDelete();
            $table->foreignId('service_point_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->foreignId('manifest_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('run_id')->nullable()->constrained('courier_runs')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['shipment_id', 'service_point_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_scans');
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('run_id');
            $table->dropConstrainedForeignId('driver_id');
            $table->dropColumn(['delivery_code', 'pod', 'pod_signature_path', 'pod_photo_path', 'cod_collected', 'cod_method']);
        });
        Schema::dropIfExists('courier_runs');
        Schema::dropIfExists('manifest_shipment');
        Schema::dropIfExists('manifests');
    }
};
