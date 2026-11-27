<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // الوكلاء ومراكز الصيانة المسؤولون عن ضمان بعض الأصناف
        Schema::create('warranty_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('brand', 100)->nullable(); // العلامة التجارية التي يمثلها
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('service_center', 255)->nullable(); // مكان استلام الأجهزة
            $table->string('website', 150)->nullable();
            $table->string('cr_number', 20)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable(); // فاضي/0 = بدون ضمان
            $table->string('warranty_by', 10)->nullable(); // store | agent
            $table->foreignId('warranty_agent_id')->nullable()->constrained()->nullOnDelete();
            $table->string('warranty_terms', 500)->nullable();
        });

        // نسخة الضمان وقت البيع (ما تتغير لو تعدّل الصنف بعدين)
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->string('warranty_by', 10)->nullable();
            $table->foreignId('warranty_agent_id')->nullable()->constrained()->nullOnDelete();
            $table->date('warranty_ends_on')->nullable()->index();
            $table->string('serial_number', 100)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_agent_id');
            $table->dropColumn(['warranty_months', 'warranty_by', 'warranty_ends_on', 'serial_number']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_agent_id');
            $table->dropColumn(['warranty_months', 'warranty_by', 'warranty_terms']);
        });
        Schema::dropIfExists('warranty_agents');
    }
};
