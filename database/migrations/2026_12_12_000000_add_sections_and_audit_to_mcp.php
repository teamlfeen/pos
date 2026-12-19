<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** TAS-2967: صلاحيات المساعد بالأقسام، وأقفال البيانات الحساسة، والإيقاف المؤقت، وسجل كل استدعاء */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_grants', function (Blueprint $t) {
            $t->json('access')->nullable()->after('scopes');   // {section: off|read|write|approve}؛ null = الصلاحيات القديمة (scopes)
            $t->json('unlocks')->nullable()->after('access');  // الأقفال التي فتحها المالك صراحة
            $t->string('template', 30)->nullable()->after('unlocks');
            $t->timestamp('paused_at')->nullable()->after('last_used_at');
        });

        Schema::create('mcp_calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('mcp_grant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('tool', 60);
            $t->string('section', 30)->nullable();
            $t->boolean('writes')->default(false);
            $t->string('outcome', 20); // ok | error | denied | locked | paused
            $t->string('message', 255)->nullable();
            $t->json('args')->nullable(); // المدخلات بعد الحجب والاختصار
            $t->unsignedInteger('ms')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->index(['establishment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_calls');
        Schema::table('mcp_grants', function (Blueprint $t) {
            $t->dropColumn(['access', 'unlocks', 'template', 'paused_at']);
        });
    }
};
