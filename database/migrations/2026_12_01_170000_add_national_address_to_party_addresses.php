<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * دفتر عناوين عميل المتجر (TAS-2772): حقول العنوان الوطني والموقع على الخريطة في party_addresses،
 * ونسخة العنوان كما كان وقت الطلب في online_orders.address_meta (لا تتغير إذا عدّل العميل دفتره).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('party_addresses', function (Blueprint $t) {
            $t->string('short_address', 8)->nullable()->after('label'); // العنوان الوطني المختصر ABCD1234
            $t->string('region', 60)->nullable()->after('short_address');
            $t->string('additional_number', 4)->nullable()->after('building');
            $t->decimal('lat', 10, 7)->nullable()->after('contact_name');
            $t->decimal('lng', 10, 7)->nullable()->after('lat');
        });

        Schema::table('online_orders', function (Blueprint $t) {
            $t->json('address_meta')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', fn (Blueprint $t) => $t->dropColumn('address_meta'));
        Schema::table('party_addresses', fn (Blueprint $t) => $t->dropColumn(['short_address', 'region', 'additional_number', 'lat', 'lng']));
    }
};
