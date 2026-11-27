<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المندوب: يستلم الطلب، يسلّمه ويحصّل (نقد = عهدة عليه، شبكة = جهاز الفرع المتنقل)، ويسلّم العهدة للصندوق
        Schema::table('online_orders', function (Blueprint $table) {
            $table->foreignId('driver_id')->nullable()->after('processed_by')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('out_at');
            $table->timestamp('delivered_at')->nullable()->after('assigned_at');
            $table->string('collected_method', 20)->nullable()->after('delivered_at'); // cash | card
            $table->decimal('collected_amount', 14, 2)->nullable()->after('collected_method');
            $table->foreignId('driver_settlement_id')->nullable()->after('collected_amount')->constrained('account_transfers')->nullOnDelete();
            $table->timestamp('settled_at')->nullable()->after('driver_settlement_id');
            $table->index(['driver_id', 'status']);
        });

        Schema::table('online_stores', function (Blueprint $table) {
            // صندوق إصدار فواتير التوصيل عند التسليم (فاضي = أي صندوق مفتوح في الفرع)
            $table->foreignId('cash_register_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
        });

        Schema::table('financial_accounts', function (Blueprint $table) {
            // حساب عهدة نقدية باسم موظف (المندوب)
            $table->foreignId('custodian_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
        });

        // دور «مندوب توصيل» للمنشآت الموجودة، والصلاحية لمدير الفرع
        foreach (DB::table('establishments')->pluck('id') as $estId) {
            Role::seedDefaults($estId);
        }
        foreach (DB::table('roles')->where('is_system', true)->where('name', 'مدير فرع')->get() as $r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (! in_array('deliver', $p, true)) {
                $p[] = 'deliver';
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode($p)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('financial_accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('custodian_id'));
        Schema::table('online_stores', fn (Blueprint $table) => $table->dropConstrainedForeignId('cash_register_id'));
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropIndex(['driver_id', 'status']);
            $table->dropConstrainedForeignId('driver_id');
            $table->dropConstrainedForeignId('driver_settlement_id');
            $table->dropColumn(['assigned_at', 'delivered_at', 'collected_method', 'collected_amount', 'settled_at']);
        });
    }
};
