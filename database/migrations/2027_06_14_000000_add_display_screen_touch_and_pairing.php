<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// شاشات العرض (TAS-3939): نوع الشاشة (عرض فقط أو لمس يتصفح فيه الزبون الأصناف)، و«تعريف الشاشة» الذي يُظهر اسمها كبيرًا عليها لثوانٍ،
// وربط التلفزيون برمز: يفتح /tv فيظهر رمز من 6 أرقام، ويكتبه التاجر في لوحة التحكم فيتحول التلفزيون إلى رابط الشاشة وحده
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('display_screens', function (Blueprint $t) {
            $t->string('mode', 8)->default('display')->after('theme'); // display | touch
            $t->timestamp('identify_until')->nullable()->after('last_seen_at');
        });

        Schema::create('display_screen_pairings', function (Blueprint $t) {
            $t->id();
            $t->string('code', 6)->index();
            $t->string('secret', 48)->unique();
            $t->foreignId('display_screen_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('device', 200)->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('paired_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_screen_pairings');
        Schema::table('display_screens', function (Blueprint $t) {
            $t->dropColumn(['mode', 'identify_until']);
        });
    }
};
