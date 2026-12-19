<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * خدمات المنصة (TAS-3147): مشتريات لمرة واحدة مقابل تنفيذ (إعلانات لفين، ترويج المتجر) بباقات يحددها فريق المنصة،
 * وطلب يملؤه التاجر ثم يدفع، ويتابعه الفريق حتى التنفيذ أو الرفض مع الاسترداد. وتبقى الإضافات كما هي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_services', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name', 100);
            $table->string('name_en', 100)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('description_en', 500)->nullable();
            $table->string('measure', 10)->default('days'); // days = مدة الحملة | views = عدد الظهور
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_service_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_service_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_en', 100)->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('quantity'); // أيام الحملة أو عدد الظهور حسب measure
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('platform_service_package_id')->nullable()->constrained()->nullOnDelete();
            // نسخة الباقة وقت الطلب: تغيير الأسعار لاحقًا لا يمس الطلبات السابقة
            $table->string('package_name', 100);
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('quantity');
            // awaiting_payment | new | in_progress | done | rejected | cancelled
            $table->string('status', 20)->default('awaiting_payment');
            $table->json('brief');
            $table->string('result_note', 1000)->nullable(); // للتاجر: رابط الحملة ونتيجتها أو سبب الرفض
            $table->string('admin_note', 1000)->nullable(); // داخلية لفريق المنصة
            $table->string('refund_status', 10)->nullable(); // refunded | pending | manual
            $table->decimal('refunded_amount', 10, 2)->default(0);
            $table->string('refund_reference', 100)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('platform_admin_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['establishment_id', 'id']);
            $table->index(['status', 'paid_at']);
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->foreignId('service_order_id')->nullable()->constrained()->nullOnDelete();
        });

        $now = now();
        foreach ([
            ['lfeen_ads', 'إعلانات لفين', 'Lfeen Ads', 'إعلان لمتجرك في تطبيق لفين وموقعه للعملاء القريبين منك، يصممه وينشره فريق المنصة.', 'An ad for your store in the Lfeen app and website for nearby customers, designed and published by the platform team.', 'days',
                [['أسبوع', 'One week', 199, 7], ['أسبوعان', 'Two weeks', 349, 14], ['شهر', 'One month', 599, 30]]],
            ['store_promotion', 'ترويج المتجر', 'Store promotion', 'ظهور متجرك في أول نتائج البحث والأقسام المميزة بعدد ظهور تختاره.', 'Your store shown at the top of search results and featured sections for the number of views you choose.', 'views',
                [['5,000 ظهور', '5,000 views', 99, 5000], ['20,000 ظهور', '20,000 views', 299, 20000], ['50,000 ظهور', '50,000 views', 599, 50000]]],
        ] as $i => [$key, $name, $nameEn, $desc, $descEn, $measure, $packs]) {
            $id = DB::table('platform_services')->insertGetId(['key' => $key, 'name' => $name, 'name_en' => $nameEn, 'description' => $desc, 'description_en' => $descEn,
                'measure' => $measure, 'is_active' => true, 'sort' => $i, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($packs as $j => [$pName, $pNameEn, $price, $qty]) {
                DB::table('platform_service_packages')->insert(['platform_service_id' => $id, 'name' => $pName, 'name_en' => $pNameEn, 'price' => $price, 'quantity' => $qty,
                    'is_active' => true, 'sort' => $j, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_order_id');
        });
        Schema::dropIfExists('service_orders');
        Schema::dropIfExists('platform_service_packages');
        Schema::dropIfExists('platform_services');
    }
};
