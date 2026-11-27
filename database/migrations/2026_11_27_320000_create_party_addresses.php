<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // عناوين العميل (توصيل: البيت/العمل…) وفروع المورد. عمود parties.address يبقى للعنوان الوطني في الفاتورة الضريبية
        Schema::create('party_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10)->default('address'); // address | branch
            $t->string('label', 100);
            $t->string('city', 100)->nullable();
            $t->string('district', 100)->nullable();
            $t->string('street', 150)->nullable();
            $t->string('building', 20)->nullable();
            $t->string('postal_code', 5)->nullable();
            $t->string('details', 255)->nullable(); // وصف أو رابط خريطة
            $t->string('phone', 30)->nullable();
            $t->string('contact_name', 100)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->index(['party_id', 'kind']);
        });

        Schema::table('parties', function (Blueprint $t) {
            $t->string('iban', 34)->nullable()->after('cr_number'); // حساب المورد البنكي للتحويل
        });

        Schema::table('quotations', function (Blueprint $t) {
            $t->foreignId('delivery_address_id')->nullable()->after('delivery_on')->constrained('party_addresses')->nullOnDelete();
            $t->string('delivery_address', 400)->nullable()->after('delivery_address_id'); // نسخة النص وقت الحفظ
        });
        Schema::table('purchase_orders', function (Blueprint $t) {
            $t->foreignId('supplier_branch_id')->nullable()->after('party_id')->constrained('party_addresses')->nullOnDelete();
            $t->string('supplier_branch', 400)->nullable()->after('supplier_branch_id');
        });

        // الأفراد ما لهم رقم ضريبي ولا سجل
        DB::table('parties')->where('kind', 'individual')->update(['vat_number' => null, 'cr_number' => null]);

        // العنوان الحالي يصير أول عنوان/فرع افتراضي
        $now = now();
        DB::table('parties')->whereNotNull('address')->orderBy('id')->each(function ($p) use ($now) {
            $a = array_filter((array) json_decode((string) $p->address, true));
            if (! $a) {
                return;
            }
            $supplierOnly = $p->is_supplier && ! $p->is_customer;
            DB::table('party_addresses')->insert([
                'party_id' => $p->id, 'kind' => $supplierOnly ? 'branch' : 'address', 'label' => $supplierOnly ? 'الفرع الرئيسي' : 'العنوان الرئيسي',
                'city' => $a['city'] ?? null, 'district' => $a['district'] ?? null, 'street' => $a['street'] ?? null,
                'building' => $a['building'] ?? null, 'postal_code' => $a['postal_code'] ?? null, 'phone' => $p->phone,
                'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('supplier_branch_id'));
        Schema::table('purchase_orders', fn (Blueprint $t) => $t->dropColumn('supplier_branch'));
        Schema::table('quotations', fn (Blueprint $t) => $t->dropConstrainedForeignId('delivery_address_id'));
        Schema::table('quotations', fn (Blueprint $t) => $t->dropColumn('delivery_address'));
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn('iban'));
        Schema::dropIfExists('party_addresses');
    }
};
