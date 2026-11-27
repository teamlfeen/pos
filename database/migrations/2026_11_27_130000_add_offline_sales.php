<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // معرّف الجهاز للفاتورة: يمنع تكرارها لو انعادت المحاولة (انقطاع الشبكة أو المزامنة)
            $table->string('client_uuid', 36)->nullable()->after('public_token');
            // وقت البيع على الجهاز لو انباعت بدون اتصال (issued_at = نفس الوقت، والرقم من الخادم عند المزامنة)
            $table->timestamp('offline_at')->nullable()->after('issued_at');
            $table->unique(['establishment_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['establishment_id', 'client_uuid']);
            $table->dropColumn(['client_uuid', 'offline_at']);
        });
    }
};
