<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * رمز QR لكل طاولة: يفتح قائمة الطعام على جوال الضيف، ومنها يطلب أو يستدعي النادل أو يطلب الحساب.
     * الطلب من الطاولة لا يصل المطبخ حتى يؤكده الكاشير أو النادل.
     */
    public function up(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->string('qr_token', 32)->nullable()->unique()->after('is_active');
        });
        foreach (DB::table('dining_tables')->pluck('id') as $id) {
            DB::table('dining_tables')->where('id', $id)->update(['qr_token' => Str::random(32)]);
        }

        Schema::create('table_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dining_table_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // order | waiter | bill
            $table->json('items')->nullable(); // أصناف الطلب بإضافاتها وملاحظاتها
            $table->decimal('total', 14, 2)->default(0); // تقديري شامل الضريبة
            $table->unsignedSmallInteger('guests')->nullable();
            $table->string('notes', 300)->nullable();
            $table->string('status', 10)->default('pending'); // pending | accepted | rejected | done
            $table->foreignId('restaurant_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
            $table->index(['dining_table_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_requests');
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
