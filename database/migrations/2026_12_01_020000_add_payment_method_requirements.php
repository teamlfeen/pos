<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * طرق الدفع (TAS-2696): لكل طريقة (حساب أو جهاز شبكة) حقول ومرفقات يطلبها المالك، إجبارية أو اختيارية.
 * null = حسب إعداد النوع في establishments.settings.payment_types. القيم المدخلة على الحركة نفسها،
 * والمرفقات تُرفع أولًا (غير مرتبطة) ثم تُربط بالحركة عند الحفظ. لا تتغير الحسابات ولا القيود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_accounts', fn (Blueprint $t) => $t->json('requirements')->nullable());
        Schema::table('payment_terminals', fn (Blueprint $t) => $t->json('requirements')->nullable());
        Schema::table('cash_movements', fn (Blueprint $t) => $t->json('details')->nullable());

        Schema::create('payment_attachments', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 24)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('cash_movement_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('path');
            $table->string('name', 150);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'cash_movement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attachments');
        Schema::table('cash_movements', fn (Blueprint $t) => $t->dropColumn('details'));
        Schema::table('payment_terminals', fn (Blueprint $t) => $t->dropColumn('requirements'));
        Schema::table('financial_accounts', fn (Blueprint $t) => $t->dropColumn('requirements'));
    }
};
