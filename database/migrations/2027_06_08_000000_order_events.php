<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * سجل الطلب (TAS-3928): من فعل ماذا ومتى ولماذا، لطلبات المطعم والمنيو وطلبات المتجر، ويُعرض خطًا زمنيًا مع أوقات الطلب وتذاكره.
 * وتذاكر الطلبات الملغاة التي بقيت مفتوحة في المطبخ تخرج منه، وتذاكر الإلغاء القديمة تُعدّ مقروءة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('restaurant_order_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('online_order_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('event', 30);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 255)->nullable();
            $t->timestamp('created_at')->nullable();
        });

        $cancelled = DB::table('restaurant_orders')->where('status', 'cancelled')->pluck('id');
        foreach ($cancelled->chunk(500) as $ids) {
            DB::table('kitchen_tickets')->whereIn('restaurant_order_id', $ids->all())->whereIn('status', ['new', 'preparing', 'ready'])->orderBy('id')
                ->get(['id', 'items', 'created_at'])->each(function ($t) {
                    $items = json_decode((string) $t->items, true) ?: [];
                    $slip = $items !== [] && collect($items)->every(fn ($i) => ! empty($i['void']));
                    if (! $slip) {
                        DB::table('kitchen_tickets')->where('id', $t->id)->update(['status' => 'cancelled']);
                    } elseif ($t->created_at < now()->subDay()) {
                        DB::table('kitchen_tickets')->where('id', $t->id)->update(['status' => 'served', 'served_at' => $t->created_at]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
        DB::table('kitchen_tickets')->where('status', 'cancelled')->update(['status' => 'served']);
    }
};
