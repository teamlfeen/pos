<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إيجار المعدات (TAS-2755، إضافة rental): معدات تؤجَّر بالساعة أو اليوم أو الأسبوع أو الشهر بتأمين لكل قطعة،
 * وتُتتبَّع كل قطعة برقمها التسلسلي أو بالكمية. والعقد: محجوز ← مؤجَّر ← مُرجَع (أو ملغي)، وفيه التسليم والتوصيل
 * والتأمين والعربون والتمديد، والإرجاع بفحص الحالة ورسوم التلف والنقص والتأخير، ثم فاتورة إيراد الإيجار.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_items', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            // صنف خدمة مخفي من البيع تصدر به سطور الإيجار في الفاتورة (الاسم والضريبة)
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('category', 80)->nullable();
            // serial = قطع برقم تسلسلي (rental_units) | quantity = كمية متماثلة
            $table->string('tracking', 10)->default('quantity');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('rate_hour', 12, 2)->nullable();
            $table->decimal('rate_day', 12, 2)->nullable();
            $table->decimal('rate_week', 12, 2)->nullable();
            $table->decimal('rate_month', 12, 2)->nullable();
            // التأمين المسترد لكل قطعة، وقيمة الاستبدال تُقترح رسمًا للقطعة المفقودة
            $table->decimal('deposit', 12, 2)->default(0);
            $table->decimal('replacement_value', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['establishment_id', 'is_active']);
        });

        Schema::create('rental_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_item_id')->constrained()->cascadeOnDelete();
            $table->string('serial', 80);
            // available | maintenance (تالفة تحت الإصلاح) | retired (مفقودة أو خارج الخدمة)
            $table->string('status', 12)->default('available');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['rental_item_id', 'serial']);
        });

        Schema::create('rental_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 20)->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            // reserved | active | returned | cancelled (والمتأخر = active بعد ends_at)
            $table->string('status', 10)->default('reserved');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            // pickup = يستلمها العميل من الفرع | delivery = نوصلها إلى موقعه
            $table->string('fulfilment', 10)->default('pickup');
            $table->string('delivery_address', 500)->nullable();
            $table->decimal('delivery_fee', 12, 2)->default(0);
            $table->decimal('rent_total', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('late_fee', 12, 2)->default(0);
            $table->decimal('damage_fee', 12, 2)->default(0);
            // التأمين: المطلوب، والمحصّل، والمخصوم منه للفاتورة، والمردود للعميل
            $table->decimal('security_amount', 12, 2)->default(0);
            $table->decimal('security_paid', 12, 2)->default(0);
            $table->decimal('security_applied', 12, 2)->default(0);
            $table->decimal('security_refunded', 12, 2)->default(0);
            // العربون عند الحجز: عربون عميل (customer_deposits) يُخصم من فاتورة الإرجاع
            $table->foreignId('customer_deposit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('down_payment', 12, 2)->default(0);
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->json('extensions')->nullable();
            $table->text('notes')->nullable();
            $table->text('return_notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['establishment_id', 'status']);
            $table->index(['establishment_id', 'starts_at']);
        });

        Schema::create('rental_contract_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('rental_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            // auto = أرخص تركيبة من أسعار الصنف | hour | day | week | month
            $table->string('period', 6)->default('auto');
            $table->string('breakdown', 120)->nullable();
            // الإيجار لكل قطعة عن مدة العقد، والإجمالي = × الكمية
            $table->decimal('unit_rent', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('deposit', 12, 2)->default(0);
            // الإرجاع: الحالة (ok | damaged | missing)، والناقص، والرسوم
            $table->string('condition', 10)->nullable();
            $table->unsignedInteger('missing_qty')->default(0);
            $table->string('condition_note', 255)->nullable();
            $table->decimal('damage_fee', 12, 2)->default(0);
            $table->decimal('late_fee', 12, 2)->default(0);
            $table->timestamps();
            $table->index('rental_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_contract_lines');
        Schema::dropIfExists('rental_contracts');
        Schema::dropIfExists('rental_units');
        Schema::dropIfExists('rental_items');
    }
};
