<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ورقة الشيك: الشيك المستلم من المحصّل الميداني يبقى معه (holder_id) لين يسلّمه للمكتب (received_at/received_by).
 * ما يتحصّل في البنك والورقة لسه مع المحصّل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cheques', function (Blueprint $t) {
            $t->foreignId('holder_id')->nullable()->after('amount')->constrained('users')->nullOnDelete();
            $t->timestamp('received_at')->nullable()->after('holder_id');
            $t->foreignId('received_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
        });
        // الشيكات القديمة من التطبيق: المحصّل = منشئ السند
        DB::table('cheques')->where('direction', 'in')->whereIn('cash_movement_id', DB::table('cash_movements')->where('channel', 'app')->select('id'))
            ->update(['holder_id' => DB::raw('(select user_id from cash_movements where cash_movements.id = cheques.cash_movement_id)')]);
    }

    public function down(): void
    {
        Schema::table('cheques', function (Blueprint $t) {
            $t->dropConstrainedForeignId('received_by');
            $t->dropColumn('received_at');
            $t->dropConstrainedForeignId('holder_id');
        });
    }
};
