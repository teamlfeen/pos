<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// TAS-2913: رابط رفع مؤقت يفتحه مستخدم المساعد الذكي فيرفع ملفاته من جهازه، ثم تستعملها أدوات الرفع بمعرّف الرفع
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_uploads', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 26)->unique();
            $table->string('token', 64)->unique();
            $table->foreignId('mcp_grant_id')->constrained('mcp_grants')->cascadeOnDelete();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);
            $table->string('note', 300)->nullable();
            $table->unsignedTinyInteger('max_files')->default(10);
            $table->json('files')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_uploads');
    }
};
