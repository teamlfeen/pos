<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // منطقة جلوس بلا ترقيم (TAS-3937): «الجلسات الخارجية» تأخذ طلبات كثيرة معًا، وكل طلب بوصف مكانه (seat_label)، وseats = 0 بلا حد
        Schema::table('dining_tables', function (Blueprint $t) {
            $t->boolean('open_seating')->default(false)->after('unit_type');
        });
        // الزبون الذي يطلب من رمز المنطقة يكتب مكانه («قرب النافذة»، أو اسمه)
        Schema::table('table_requests', function (Blueprint $t) {
            $t->string('place', 50)->nullable()->after('dining_table_id');
        });
    }

    public function down(): void
    {
        Schema::table('dining_tables', fn (Blueprint $t) => $t->dropColumn('open_seating'));
        Schema::table('table_requests', fn (Blueprint $t) => $t->dropColumn('place'));
    }
};
