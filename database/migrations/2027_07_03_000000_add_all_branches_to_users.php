<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** المستخدم على كل الفروع بلا اختيارها واحدًا واحدًا، والبريد اختياري لمن له جوال يدخل به (TAS-4274) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('all_branches')->default(false)->after('role_id'); // كل فروع المنشأة، ومنها ما يُضاف لاحقًا
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('all_branches');
        });
    }
};
