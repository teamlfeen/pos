<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** رابط الرفع البديل يحفظ الأداة ومعاملاتها (apply)، فيُطبَّق ما يرفعه المستخدم تلقائيًا ويُحفظ الناتج (applied) */
    public function up(): void
    {
        Schema::table('mcp_uploads', function (Blueprint $table) {
            $table->json('apply')->nullable()->after('files');
            $table->json('applied')->nullable()->after('apply');
        });
    }

    public function down(): void
    {
        Schema::table('mcp_uploads', function (Blueprint $table) {
            $table->dropColumn(['apply', 'applied']);
        });
    }
};
