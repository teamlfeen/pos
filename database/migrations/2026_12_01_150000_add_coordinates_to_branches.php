<?php

use App\Support\MapLink;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** إحداثيات الفرع لخريطة الفروع في المتجر (TAS-2777)، وتُملأ مما يُستخرج من رابط الخريطة دون اتصال (الباقي: branches:locate) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->decimal('lat', 10, 7)->nullable()->after('map_url');
            $t->decimal('lng', 10, 7)->nullable()->after('lat');
        });
        foreach (DB::table('branches')->whereNotNull('map_url')->get(['id', 'map_url']) as $b) {
            if ($c = MapLink::coords($b->map_url)) {
                DB::table('branches')->where('id', $b->id)->update(['lat' => $c[0], 'lng' => $c[1]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn(['lat', 'lng']));
    }
};
