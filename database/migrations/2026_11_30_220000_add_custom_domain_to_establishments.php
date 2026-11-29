<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// نطاق خاص لكل متجر (pos.mystore.com) بدل نطاق المنصة: يُفعَّل بعد التحقق من إشارة DNS
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->string('custom_domain', 190)->nullable()->unique();
            $t->timestamp('domain_verified_at')->nullable();
            $t->timestamp('domain_checked_at')->nullable();
            $t->string('domain_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->dropUnique(['custom_domain']);
            $t->dropColumn(['custom_domain', 'domain_verified_at', 'domain_checked_at', 'domain_error']);
        });
    }
};
