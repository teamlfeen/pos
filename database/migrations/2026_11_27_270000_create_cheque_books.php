<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** دفاتر الشيكات: تسلسل أوراق كل دفتر لحساب بنكي، والشيك الصادر ياخذ الرقم التالي تلقائياً */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheque_books', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('financial_account_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('first_number');
            $t->unsignedBigInteger('last_number');
            $t->unsignedBigInteger('next_number');
            $t->unsignedTinyInteger('digits')->default(6);
            $t->boolean('is_active')->default(true);
            $t->string('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('cheques', fn (Blueprint $t) => $t->foreignId('cheque_book_id')->nullable()->after('cash_movement_id')->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('cheques', fn (Blueprint $t) => $t->dropConstrainedForeignId('cheque_book_id'));
        Schema::dropIfExists('cheque_books');
    }
};
