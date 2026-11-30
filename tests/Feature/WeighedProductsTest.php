<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use App\Support\ScaleBarcode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WeighedProductsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        DB::table('promotions')->update(['is_active' => false]);
    }

    public function test_scale_barcode_parsing_by_weight_and_by_price(): void
    {
        $s = ['enabled' => true, 'prefix' => '2', 'plu_digits' => 5, 'mode' => 'weight'];
        $this->assertSame(['plu' => '1024', 'value' => 1.25], ScaleBarcode::parse('2010240012508', $s));
        $this->assertSame(['plu' => '77', 'value' => 0.5], ScaleBarcode::parse('2200077005003', ['prefix' => '22', 'plu_digits' => 5] + $s));
        $this->assertSame(['plu' => '1024', 'value' => 12.35], ScaleBarcode::parse('2010240012355', ['mode' => 'price'] + $s));
        $this->assertNull(ScaleBarcode::parse('6281000777001', $s)); // باركود عادي
        $this->assertNull(ScaleBarcode::parse('201024001250', $s)); // 12 رقم
        $this->assertNull(ScaleBarcode::parse('2010240012508', ['enabled' => false] + $s));
    }

    public function test_weighed_product_saved_with_unique_scale_code_and_sold_by_fraction(): void
    {
        $tomato = Product::where('sku', 'VEG-TOM')->first();
        $this->assertTrue($tomato->is_weighed);
        $this->assertSame('1024', $tomato->scale_code);

        // رقم الميزان ما يتكرر، والأصفار البادئة تنشال
        $base = ['name' => 'خيار', 'sku' => 'VEG-CUC', 'type' => 'stock', 'unit' => 'كجم', 'price' => 5, 'is_active' => 1, 'is_weighed' => 1];
        $this->actingAs($this->owner)->post(route('products.store'), $base + ['scale_code' => '1024'])->assertSessionHasErrors('scale_code');
        $this->post(route('products.store'), $base + ['scale_code' => '01025'])->assertSessionHasNoErrors();
        $this->assertSame(['1025', true], [Product::where('sku', 'VEG-CUC')->value('scale_code'), Product::where('sku', 'VEG-CUC')->first()->is_weighed]);
        // الخدمة ما تكون موزونة
        $this->post(route('products.store'), ['sku' => 'SRV-W', 'type' => 'service', 'scale_code' => '9'] + $base)->assertSessionHasNoErrors();
        $this->assertSame([false, null], [Product::where('sku', 'SRV-W')->first()->is_weighed, Product::where('sku', 'SRV-W')->value('scale_code')]);

        // نقطة البيع تعرف الإعداد والمنتج الموزون
        $view = $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('weighDlg');
        $this->assertTrue($view->viewData('scale')['enabled']);

        // البيع بالكسور (1.250 كجم)
        $stock = (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $tomato->id])->value('quantity');
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $tomato->id, 'quantity' => 1.25]],
            'payments' => [['method' => 'cash', 'amount' => 20]]])->assertCreated();
        $this->assertEqualsWithDelta($stock - 1.25, (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $tomato->id])->value('quantity'), 0.0001);
    }

    public function test_establishment_saves_scale_settings_and_below_cost_guard(): void
    {
        $est = $this->owner->establishment;
        $this->actingAs($this->owner)->put(route('manage.sales-settings'), ['block_below_cost' => 1,
            'scale' => ['enabled' => 1, 'prefix' => '22', 'plu_digits' => 4, 'mode' => 'price']])->assertSessionHasNoErrors();
        $est->refresh();
        $this->assertTrue($est->settings['block_below_cost']);
        $this->assertSame(['enabled' => true, 'prefix' => '22', 'plu_digits' => 4, 'mode' => 'price'], ScaleBarcode::settings($est));
        $this->assertTrue($est->settings['loyalty']['enabled']); // الإعدادات الثانية ما تنمسح
        $this->put(route('manage.sales-settings'), ['scale' => ['enabled' => 1, 'prefix' => 'ab']])->assertSessionHasErrors('scale.prefix');

        // بيانات المنشأة منفصلة: حفظها ما يلمس إعدادات البيع والميزان
        $this->put(route('manage.establishment'), ['name' => 'اسم جديد', 'address' => ['city' => 'الرياض']])->assertSessionHasNoErrors();
        $this->assertSame('22', ScaleBarcode::settings($est->fresh())['prefix']);
        $this->assertTrue($est->fresh()->settings['block_below_cost']);
        $this->get(route('sales-policies.index'))->assertOk()->assertSee('الميزان')->assertSee('dlg-sales', false)->assertSee('dlg-scale', false);

        // نافذة الميزان منفصلة: حفظها لا يغيّر إعدادات البيع، والعكس
        $this->put(route('manage.sales-settings'), ['scale' => ['enabled' => 1, 'prefix' => '21', 'plu_digits' => 5, 'mode' => 'weight']])->assertRedirectContains('#scale');
        $this->assertTrue($est->fresh()->settings['block_below_cost']);
        $this->put(route('manage.sales-settings'), ['allow_negative_stock' => 0, 'block_below_cost' => 0])->assertRedirectContains('#rules');
        $this->assertSame('21', ScaleBarcode::settings($est->fresh())['prefix']);
        $this->assertFalse($est->fresh()->settings['block_below_cost']);
    }

    public function test_selling_below_cost_is_blocked_for_cashier_but_not_for_owner(): void
    {
        $p = Product::where('sku', 'VEG-TOM')->first();
        $p->update(['price' => 100, 'cost' => 80]); // صافي 86.96 بدون ضريبة
        $sale = fn (User $u, float $discount) => $this->actingAs($u)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 2, 'discount' => $discount]], 'payments' => [['method' => 'cash', 'amount' => 500]]]);

        $sale($this->cashier, 20)->assertCreated(); // الإعداد مقفل: عادي
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings, ['block_below_cost' => true])]);
        $sale($this->cashier, 20)->assertUnprocessable()->assertJsonValidationErrors('items'); // 78.26 < 80
        $this->assertStringContainsString('بأقل من التكلفة', $sale($this->cashier, 20)->json('errors.items.0'));
        $sale($this->cashier, 10)->assertCreated(); // 82.61 فوق التكلفة
        $sale($this->owner, 20)->assertCreated(); // المالك بدون حد خصم
    }
}
