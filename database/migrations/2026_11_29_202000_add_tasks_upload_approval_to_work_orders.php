<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            // بنود العمل: [{type: fault|addition|repair|other, text}]
            $t->json('tasks')->nullable()->after('problem');
            // رابط رفع الصور من الهاتف (رمز مؤقت)
            $t->string('upload_token', 40)->nullable()->unique()->after('notes');
            $t->timestamp('upload_expires_at')->nullable()->after('upload_token');
            // ورقة الموافقة: وقّعها العميل (الاسم والوقت ومن سجّلها)
            $t->timestamp('approved_at')->nullable()->after('delivered_at');
            $t->string('approved_name', 120)->nullable()->after('approved_at');
            $t->foreignId('approved_by')->nullable()->after('approved_name')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approved_by');
            $t->dropUnique(['upload_token']);
            $t->dropColumn(['tasks', 'upload_token', 'upload_expires_at', 'approved_at', 'approved_name']);
        });
    }
};
