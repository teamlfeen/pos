<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // آخر تهنئة عيد ميلاد انرسلت للعميل (عشان ما تتكرر في نفس السنة، وتختفي من التنبيه)
        Schema::table('parties', fn (Blueprint $table) => $table->date('birthday_greeted_on')->nullable()->after('birth_date'));
    }

    public function down(): void
    {
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('birthday_greeted_on'));
    }
};
