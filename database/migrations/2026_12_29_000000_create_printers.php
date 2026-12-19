<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // طابعات المنشأة (TAS-2886): طابعة الجهاز من المتصفح، أو طابعة محلية باسمها عبر وسيط الطباعة (QZ Tray)،
        // أو طابعة شبكة حرارية (IP والمنفذ 9100) يطبع عليها أي جهاز في الفرع فيه الوسيط
        Schema::create('printers', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 60);
            $t->string('connection', 10)->default('browser'); // browser | local | network
            $t->string('device_name', 120)->nullable();         // اسم الطابعة في النظام (local)
            $t->string('host', 64)->nullable();                 // network
            $t->unsignedInteger('port')->nullable();
            $t->string('paper', 12)->default('thermal80');       // thermal80 | thermal58 | a4 | label
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_ok_at')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->timestamp('last_error_at')->nullable();
            $t->timestamps();
        });

        // سجل الطباعة وطابورها: ما يُطبع من الأجهزة يُسجَّل بنتيجته، وتذاكر الأقسام على طابعة تنتظر (queued) حتى يطبعها جهاز في الفرع
        Schema::create('print_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('printer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('kitchen_ticket_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('document', 24);
            $t->string('title', 120)->nullable();
            $t->string('url', 500);
            $t->unsignedTinyInteger('copies')->default(1);
            $t->string('status', 12)->default('queued'); // queued | printing | printed | sent | preview | fallback | failed
            $t->string('via', 10)->nullable();             // qz | network | browser | dialog
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('error', 255)->nullable();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('printed_at')->nullable();
            $t->timestamps();
            $t->index(['establishment_id', 'created_at']);
            $t->index(['branch_id', 'status']);
        });

        // لكل صندوق ولكل مستند: الطابعة والمقاس وعدد النسخ والطريقة (مباشرة أو معاينة)
        Schema::table('cash_registers', fn (Blueprint $t) => $t->json('print_settings')->nullable());

        // قسم المطبخ يستلم على الشاشة أو الطابعة أو الاثنين
        Schema::table('kitchen_stations', function (Blueprint $t) {
            $t->string('receive', 8)->default('screen'); // screen | printer | both
            $t->foreignId('printer_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('kitchen_stations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('printer_id');
            $t->dropColumn('receive');
        });
        Schema::table('cash_registers', fn (Blueprint $t) => $t->dropColumn('print_settings'));
        Schema::dropIfExists('print_jobs');
        Schema::dropIfExists('printers');
    }
};
