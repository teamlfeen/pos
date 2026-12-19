<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** رابط الدفع الموحّد /pay/{token} كما في باك إقامتك (TAS-2822): رمز لكل دفعة بصلاحية 30 دقيقة، والطريقة مقفلة عليه */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->string('link_token', 64)->nullable()->unique();
            $table->timestamp('link_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropUnique(['link_token']);
            $table->dropColumn(['link_token', 'link_expires_at']);
        });
    }
};
