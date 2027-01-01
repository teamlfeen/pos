<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** طريقة استلام المنتجات الرقمية التي اختارها العميل عند الطلب (BUG-5113): page | email | whatsapp، والبريد لها */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('digital_send', 10)->nullable()->after('fulfilment');
            $table->string('digital_email', 150)->nullable()->after('digital_send');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn(['digital_send', 'digital_email']);
        });
    }
};
