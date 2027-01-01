<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// وقت موافقة صاحب الهوية على التحقق عبر نفاذ (TAS-3228)، ويُرسل consent_at إلى موديول Lfeen Identity
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nafath_requests', function (Blueprint $table) {
            $table->timestamp('consent_at')->nullable()->after('random');
        });
    }

    public function down(): void
    {
        Schema::table('nafath_requests', function (Blueprint $table) {
            $table->dropColumn('consent_at');
        });
    }
};
