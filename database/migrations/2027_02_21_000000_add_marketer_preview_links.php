<?php

use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Platform\DemoAccounts;
use App\Platform\DemoStores;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TAS-3182: روابط التجربة ينشئها المسوّق من بوابته أيضًا (marketer_id)، وحسابات العرض والمعاينة الموجودة تصير حسابات تجربة
 * (is_demo): الدفع بوضع التجربة، ولا رسائل حقيقية، والرموز 111111.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preview_links', function (Blueprint $t) {
            $t->foreignId('marketer_id')->nullable()->after('created_by')->constrained()->nullOnDelete();
        });

        Establishment::where('is_demo', false)
            ->whereHas('users', fn ($q) => $q->where('role', 'owner')->where('email', 'like', '%@'.DemoAccounts::DOMAIN))
            ->each(fn (Establishment $est) => DemoStores::make($est, null, OnlineStore::where('establishment_id', $est->id)->exists()));
    }

    public function down(): void
    {
        Schema::table('preview_links', function (Blueprint $t) {
            $t->dropConstrainedForeignId('marketer_id');
        });
    }
};
