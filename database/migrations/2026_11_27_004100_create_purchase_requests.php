<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // طلب شراء داخلي (احتياج فرع/موظف) → اعتماد → أمر شراء لمورد
        Schema::create('purchase_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('location_id')->constrained(); // يحتاج البضاعة في
            $t->string('number', 40);
            $t->string('status', 20)->default('pending'); // pending|approved|rejected|ordered|cancelled
            $t->string('priority', 10)->default('normal'); // normal|urgent
            $t->date('needed_by')->nullable();
            $t->text('notes')->nullable();
            $t->string('source', 10)->default('web'); // web|app
            $t->foreignId('requested_by')->constrained('users');
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
            $t->index(['establishment_id', 'status']);
        });

        Schema::create('purchase_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $t->string('unit_name', 50);
            $t->decimal('unit_factor', 14, 4)->default(1);
            $t->decimal('quantity', 14, 3);
            $t->decimal('approved_quantity', 14, 3)->nullable(); // المعتمد (لو قلّله المراجع)
            $t->string('note', 300)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        // الصلاحية الجديدة للأدوار الجاهزة الموجودة
        foreach (DB::table('roles')->where('is_system', true)->whereIn('name', ['مدير فرع', 'كاشير', 'موظف صالة', 'أمين مستودع'])->get() as $r) {
            $p = json_decode($r->permissions ?? '[]', true) ?: [];
            if (! in_array('request-purchase', $p, true)) {
                $p[] = 'request-purchase';
                DB::table('roles')->where('id', $r->id)->update(['permissions' => json_encode($p)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_requests');
    }
};
