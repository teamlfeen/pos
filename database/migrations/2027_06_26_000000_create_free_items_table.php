<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // الإضافة المجانية (TAS-3965): خامة تُعطى للعميل بلا سعر (ظرف سكر، ثلج زيادة) على سطر أو على الفاتورة كلها، أثناء البيع أو بعده.
    // تُخصم من المخزون بحركة مصدرها الفاتورة، فتدخل تكلفتها قيد تكلفة البيع دون أن يتغير مبلغ الفاتورة
    public function up(): void
    {
        Schema::create('free_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete(); // null = على الفاتورة كلها
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 14, 3);
            $t->decimal('unit_cost', 14, 4)->default(0);
            $t->boolean('after_issue')->default(false); // أُضيفت بعد إصدار الفاتورة
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['establishment_id', 'created_at']);
        });

        // الصلاحية الجديدة للأدوار الجاهزة الموجودة
        foreach (DB::table('roles')->where('is_system', true)->whereIn('name', ['مدير فرع', 'كاشير'])->get() as $r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (! in_array('free-items', $p, true)) {
                $p[] = 'free-items';
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode($p)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('free_items');
    }
};
