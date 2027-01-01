<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** بوابة الشكاوى العامة (TAS-3766): الشكوى برقم مرجعي وتحقق برمز، وردودها وملاحظاتها الداخلية في لوحة المنصة */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 16)->nullable()->unique(); // يُمنح بعد التحقق من الرمز
            $t->string('token', 64)->unique(); // رابط المتابعة المرسل إلى مقدّم الشكوى
            $t->string('role', 12); // merchant | customer | visitor
            $t->string('type', 20);
            $t->foreignId('online_store_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('establishment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('store_text', 200)->nullable(); // اسم المتجر أو رابطه كما كتبه
            $t->string('subject', 150);
            $t->text('body');
            $t->string('name', 100);
            $t->string('channel', 8); // phone | email: وسيلة الرمز والإشعارات
            $t->string('contact', 150);
            $t->string('code_hash', 64)->nullable();
            $t->timestamp('code_sent_at')->nullable();
            $t->unsignedTinyInteger('code_attempts')->default(0);
            $t->unsignedTinyInteger('code_sends')->default(0);
            $t->string('status', 12)->default('unverified'); // unverified | new | open | waiting | resolved | closed
            $t->string('priority', 8)->default('normal');
            $t->foreignId('assigned_admin_id')->nullable()->constrained('platform_admins')->nullOnDelete();
            $t->timestamp('due_at')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('rating_note', 500)->nullable();
            $t->string('locale', 5)->default('ar');
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index(['status', 'due_at']);
        });

        Schema::create('complaint_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('complaint_id')->constrained()->cascadeOnDelete();
            $t->string('author', 12); // complainant | platform | system
            $t->foreignId('platform_admin_id')->nullable()->constrained('platform_admins')->nullOnDelete();
            $t->boolean('internal')->default(false);
            $t->text('body')->nullable();
            $t->json('files')->nullable(); // [{path, name, size}]
            $t->timestamps();
        });

        // أدوار الفريق التي تدير تذاكر الدعم تدير الشكاوى أيضًا
        foreach (\Illuminate\Support\Facades\DB::table('platform_roles')->get(['id', 'permissions']) as $r) {
            $p = json_decode((string) $r->permissions, true) ?: [];
            if (($p['support'] ?? null) && ! isset($p['complaints'])) {
                \Illuminate\Support\Facades\DB::table('platform_roles')->where('id', $r->id)->update(['permissions' => json_encode($p + ['complaints' => $p['support']])]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_messages');
        Schema::dropIfExists('complaints');
    }
};
