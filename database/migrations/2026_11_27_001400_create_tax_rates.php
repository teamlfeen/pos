<?php

use App\Models\TaxRate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // أنواع الضريبة لكل منشأة (فئات الهيئة S/Z/E/O وأكواد الإعفاء VATEX)، والفئة تنحفظ على سطر الفاتورة
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->char('category', 1); // S أساسية | Z صفرية | E معفاة | O خارج النطاق
            $table->decimal('rate', 5, 2)->default(0);
            $table->string('exemption_code', 20)->nullable();
            $table->string('exemption_reason', 190)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('tax_rate_id')->nullable()->after('vat_rate')->constrained()->nullOnDelete();
        });
        foreach (['invoice_items', 'purchase_items'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->char('tax_category', 1)->default('S')->after('vat_rate');
                $table->string('tax_exemption_code', 20)->nullable()->after('tax_category');
                $table->string('tax_exemption_reason', 190)->nullable()->after('tax_exemption_code');
            });
            DB::table($t)->where('vat_rate', 0)->update(['tax_category' => 'O', 'tax_exemption_code' => 'VATEX-SA-OOS', 'tax_exemption_reason' => 'خارج نطاق الضريبة']);
        }

        // المنشآت الحالية: الأنواع الافتراضية، والأصناف ذات النسبة الخاصة تنربط بأقرب نوع
        foreach (DB::table('establishments')->get(['id', 'vat_rate']) as $est) {
            TaxRate::seedDefaults($est->id, (float) $est->vat_rate);
            $default = DB::table('tax_rates')->where('establishment_id', $est->id)->where('is_default', true)->value('id');
            $zero = DB::table('tax_rates')->where('establishment_id', $est->id)->where('category', 'O')->value('id');
            DB::table('products')->where('establishment_id', $est->id)->where('vat_rate', 0)->update(['tax_rate_id' => $zero]);
            DB::table('products')->where('establishment_id', $est->id)->where(fn ($q) => $q->whereNull('vat_rate')->orWhere('vat_rate', '>', 0))->update(['tax_rate_id' => $default]);
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'purchase_items'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn(['tax_category', 'tax_exemption_code', 'tax_exemption_reason']));
        }
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('tax_rate_id'));
        Schema::dropIfExists('tax_rates');
    }
};
