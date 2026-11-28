<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ورقة الفسح: سطر الفاتورة يُصرف من مكان غير موقع الفاتورة (مستودع أو فرع آخر)،
 * فيستلم العميل البضاعة من هناك بورقة لكل مكان صرف.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            // فارغ = موقع الفاتورة
            $table->foreignId('location_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
        });

        Schema::create('release_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained();
            $table->string('number', 40);
            $table->unsignedInteger('prints')->default(0);
            $table->timestamp('first_printed_at')->nullable();
            $table->timestamp('last_printed_at')->nullable();
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['invoice_id', 'location_id']);
            $table->unique(['establishment_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_slips');
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
