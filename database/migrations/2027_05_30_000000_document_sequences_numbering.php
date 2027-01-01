<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ترقيم المستندات يضبطه التاجر (TAS-3280): عدد خانات الرقم لكل تسلسل، وبادئة أطول
 * (البادئة + رمز الفرع يصل إلى 27 حرفًا، و10 كانت تُفشل أول فاتورة لفرع رمزه أطول من 6 على MySQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_sequences', function (Blueprint $table) {
            $table->string('prefix', 40)->default('')->change();
            $table->unsignedTinyInteger('digits')->default(6);
        });
    }

    public function down(): void
    {
        Schema::table('document_sequences', function (Blueprint $table) {
            $table->dropColumn('digits');
        });
    }
};
