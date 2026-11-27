<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** إعادة تقديم الشيك المرتد: شيك جديد (بسند قبض جديد) مربوط بالمرتد */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cheques', fn (Blueprint $t) => $t->foreignId('represented_from_id')->nullable()->after('cheque_book_id')->constrained('cheques')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('cheques', fn (Blueprint $t) => $t->dropConstrainedForeignId('represented_from_id'));
    }
};
