<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// قفل الصندوق (لا تُفتح عليه وردية حتى يُفك)، وجرد فئات النقد عند الافتتاح، وصلاحية مستقلة لفتح الصناديق وإغلاقها
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->boolean('is_locked')->default(false)->after('is_active');
            $table->string('locked_reason', 200)->nullable()->after('is_locked');
            $table->foreignId('locked_by')->nullable()->after('locked_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable()->after('locked_by');
        });
        Schema::table('register_sessions', function (Blueprint $table) {
            $table->json('opening_denominations')->nullable()->after('opening_cash');
        });
        // من كان يفتح الوردية بصلاحية الصندوق يبقى قادرًا على ذلك
        DB::table('roles')->get(['id', 'permissions'])->each(function ($r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (in_array('manage-cash', $p, true) && ! in_array('open-registers', $p, true)) {
                $p[] = 'open-registers';
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode(array_values($p))]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('register_sessions', fn (Blueprint $table) => $table->dropColumn('opening_denominations'));
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('locked_by');
            $table->dropColumn(['is_locked', 'locked_reason', 'locked_at']);
        });
    }
};
