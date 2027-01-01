<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * قنوات الفرع (TAS-3866): محل فعلي، ومتجر إلكتروني، ومنيو إلكتروني. الفروع القائمة تبقى كما تعمل:
 * المحل لكل فرع له مقر، والمتجر لفرع عليه متجر إلكتروني، والمنيو كما كان مفتوحًا لكل فرع.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->json('channels')->nullable()->after('site_type');
        });
        $stores = DB::table('online_stores')->where('payment_only', false)->where('gym_portal', false)->pluck('branch_id')->map(fn ($id) => (int) $id)->flip();
        DB::table('branches')->select('id', 'site_type')->orderBy('id')->chunk(500, function ($rows) use ($stores) {
            foreach ($rows as $b) {
                $channels = array_keys(array_filter(['shop' => $b->site_type !== 'cloud', 'store' => isset($stores[(int) $b->id]) || $b->site_type === 'cloud', 'menu' => true]));
                DB::table('branches')->where('id', $b->id)->update(['channels' => json_encode($channels)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('channels'));
    }
};
