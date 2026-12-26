<?php

use App\Support\MapLink;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * موقع الفرع على الخريطة (TAS-2744). رابط الخرائط المكتوب في «وصف العنوان» يُنقل إلى الحقل الجديد،
 * ويبقى باقي نص الوصف كما هو.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->string('map_url', 500)->nullable()->after('address');
        });

        foreach (DB::table('branches')->whereNotNull('address')->get(['id', 'address']) as $b) {
            $address = json_decode((string) $b->address, true);
            $note = is_array($address) ? (string) ($address['note'] ?? '') : '';
            if (! $url = MapLink::find($note)) {
                continue;
            }
            $address['note'] = trim(preg_replace('/\s{2,}/u', ' ', trim(str_replace($url, '', $note), " \t\n\r\0\x0B-–—·،,:")));
            DB::table('branches')->where('id', $b->id)->update(['map_url' => $url, 'address' => json_encode($address, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn('map_url'));
    }
};
