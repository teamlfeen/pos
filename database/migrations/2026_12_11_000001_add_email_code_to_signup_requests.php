<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// صفحة «التحقق» الواحدة (#130): رمز من 6 أرقام للبريد مثل الجوال، ويبقى رابط البريد بديلًا
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signup_requests', function (Blueprint $table) {
            $table->string('email_code_hash', 64)->nullable()->after('email_token_hash');
            $table->unsignedTinyInteger('email_attempts')->default(0)->after('email_code_hash');
            $table->unsignedTinyInteger('email_sends')->default(0)->after('email_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('signup_requests', function (Blueprint $table) {
            $table->dropColumn(['email_code_hash', 'email_attempts', 'email_sends']);
        });
    }
};
