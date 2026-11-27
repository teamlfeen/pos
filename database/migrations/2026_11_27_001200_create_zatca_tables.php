<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // وحدة توليد الفواتير (EGS) لكل فرع: المفتاح والشهادات وسلسلة الفواتير (ICV/PIH)
        Schema::create('zatca_egs_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('environment', 20)->default('simulation'); // sandbox | simulation | production
            $table->string('status', 20)->default('not_onboarded'); // not_onboarded | compliance_pending | compliance_ready | active | suspended | expired | deactivated
            $table->string('common_name', 64)->nullable();
            $table->string('serial', 120)->nullable(); // 1-..|2-..|3-..
            $table->string('invoice_types', 4)->default('1100');
            $table->text('private_key')->nullable(); // مشفّر
            $table->text('csr')->nullable();
            $table->string('compliance_request_id', 40)->nullable();
            $table->text('compliance_token')->nullable(); // مشفّر
            $table->text('compliance_secret')->nullable(); // مشفّر
            $table->text('production_token')->nullable(); // مشفّر
            $table->text('production_secret')->nullable(); // مشفّر
            $table->timestamp('certificate_expires_at')->nullable();
            $table->unsignedBigInteger('invoice_counter')->default(0);
            $table->string('previous_hash', 100)->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->json('last_error')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('zatca_egs_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('zatca_icv')->nullable();
            $table->string('zatca_pih', 100)->nullable();
            $table->string('zatca_hash', 100)->nullable();
            // not_applicable | pending_report | reported | reported_warnings | pending_clearance | cleared | cleared_warnings | rejected
            $table->string('zatca_status', 24)->default('not_applicable')->index();
            $table->longText('zatca_xml')->nullable(); // base64 للـ XML الموقّع
            $table->unsignedSmallInteger('zatca_attempts')->default(0);
            $table->timestamp('zatca_next_attempt_at')->nullable();
            $table->timestamp('zatca_reported_at')->nullable();
            $table->json('zatca_response')->nullable();
        });

        Schema::create('zatca_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint', 20); // reporting | clearance | compliance
            $table->unsignedSmallInteger('http_status');
            $table->string('result', 30);
            $table->json('warnings')->nullable();
            $table->json('errors')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_submissions');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zatca_egs_unit_id');
            $table->dropColumn(['zatca_icv', 'zatca_pih', 'zatca_hash', 'zatca_status', 'zatca_xml', 'zatca_attempts', 'zatca_next_attempt_at', 'zatca_reported_at', 'zatca_response']);
        });
        Schema::dropIfExists('zatca_egs_units');
    }
};
