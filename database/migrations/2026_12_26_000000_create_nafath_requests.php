<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// نفاذ عند طلب التوثيق (TAS-2961): كل طلب نفاذ وحالته، وآخر تحقق ناجح على المنشأة (رقم الهوية والاسم الرسمي ووقته)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nafath_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('national_id', 10);
            $table->uuid('request_id')->unique();
            $table->string('trans_id', 64)->nullable()->unique();
            $table->string('random', 4)->nullable();
            // pending | completed | rejected | expired | failed
            $table->string('status', 12)->default('pending');
            $table->string('name_ar', 150)->nullable();
            $table->string('name_en', 150)->nullable();
            $table->string('error', 200)->nullable();
            $table->timestamp('polled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
        });
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('legal_nafath_id', 10)->nullable()->after('legal_id_role');
            $table->string('legal_nafath_name', 150)->nullable()->after('legal_nafath_id');
            $table->string('legal_nafath_name_en', 150)->nullable()->after('legal_nafath_name');
            $table->timestamp('legal_nafath_at')->nullable()->after('legal_nafath_name_en');
        });
    }

    public function down(): void
    {
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn(['legal_nafath_id', 'legal_nafath_name', 'legal_nafath_name_en', 'legal_nafath_at']));
        Schema::dropIfExists('nafath_requests');
    }
};
