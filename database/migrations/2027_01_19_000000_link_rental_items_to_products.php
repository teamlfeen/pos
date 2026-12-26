<?php

use App\Models\RentalItem;
use App\Services\RentalCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * معدات الإيجار أصناف في المخزون (TAS-3019): بطاقة الصنف مصدر الاسم والصور والوصف والمواصفات والتصنيف والباركود،
 * وrental_items يبقى إعداد الإيجار للصنف (الأسعار والتأمين والقطع) فلا تتغير العقود ولا أسعارها.
 * products.rental: null = لا يُؤجَّر | rent = إيجار فقط | both = بيع وإيجار.
 * وملحقات المعدة (سلك التوصيل مع الدرل): معدات مستقلة تُقترح معها في المنيو ونقطة التأجير.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('rental', 4)->nullable()->after('type');
        });
        Schema::table('rental_items', function (Blueprint $table) {
            // بطاقة الصنف الظاهرة في المخزون (product_id يبقى صنف الخدمة المخفي الذي تصدر به الفاتورة)
            $table->foreignId('card_product_id')->nullable()->after('product_id')->constrained('products')->nullOnDelete();
        });
        Schema::create('rental_item_accessories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accessory_id')->constrained('rental_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unique(['rental_item_id', 'accessory_id']);
        });

        // المعدات الحالية: بطاقة صنف لكل معدة باسمها وتصنيفها، والعقود والأسعار والقطع كما هي
        RentalItem::query()->whereNull('card_product_id')->orderBy('id')->each(fn (RentalItem $item) => RentalCatalog::card($item));
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_item_accessories');
        Schema::table('rental_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('card_product_id');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('rental');
        });
    }
};
