<?php

use App\Models\PayRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// رابط الدفع المختصر (TAS-3099): ‎/lp/{8 أحرف} يحوّل إلى صفحة الدفع الكاملة
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->string('short_code', 12)->nullable()->unique()->after('token');
        });
        PayRequest::where('status', 'open')->whereNull('short_code')->each(fn (PayRequest $r) => $r->forceFill(['short_code' => PayRequest::newShortCode()])->saveQuietly());
    }

    public function down(): void
    {
        Schema::table('pay_requests', function (Blueprint $table) {
            $table->dropUnique(['short_code']);
            $table->dropColumn('short_code');
        });
    }
};
