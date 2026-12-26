<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أيقونة شارة الذيل (TAS-3776): null = تلقائية من نص الشارة (شعار شركة الشحن، أو شعار نقطة الاستلام، أو أيقونة مناسبة)،
 * و none = بلا أيقونة، و pickup = شعار نقطة الاستلام، و carrier:<code> = شعار شركة شحن، ومفتاح من مكتبة الأيقونات (t-… أو l-…).
 * الصورة المرفوعة (image) تتقدم على الكل.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_badges', function (Blueprint $table) {
            $table->string('icon', 60)->nullable()->after('image');
        });
    }

    public function down(): void
    {
        Schema::table('store_badges', fn (Blueprint $table) => $table->dropColumn('icon'));
    }
};
