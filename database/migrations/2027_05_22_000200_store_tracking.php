<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** أكواد التتبع والتسويق للمتجر (TAS-3778): ‏{ga4, gtm, meta, snap, tiktok}، وكل قيمة معرّف فقط لا سكربت يكتبه التاجر */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->json('tracking')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('online_stores', function (Blueprint $table) {
            $table->dropColumn('tracking');
        });
    }
};
