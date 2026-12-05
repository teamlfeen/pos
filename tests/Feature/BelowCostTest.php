<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\User;
use App\Services\BelowCost;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** البيع بأقل من التكلفة (TAS-3045): المالك يختار السماح أو التنبيه أو المنع، والمساوي للتكلفة ليس خسارة */
class BelowCostTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        DB::table('promotions')->update(['is_active' => false]);
        $this->product = Product::where('sku', 'VEG-TOM')->first();
        // حالة حسن: 110 شاملًا الضريبة = 95.65 بدونها، والتكلفة 100
        $this->product->update(['price' => 110, 'cost' => 100]);
    }

    private function est(): Establishment
    {
        return $this->owner->establishment->fresh();
    }

    private function mode(string $mode): void
    {
        $est = $this->est();
        $est->update(['settings' => array_merge($est->settings ?? [], BelowCost::settings($mode))]);
    }

    private function sale(User $u, array $extra = [], float $price = 110)
    {
        return $this->actingAs($u)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => $price]]] + $extra);
    }

    public function test_mode_reads_the_old_flag_and_settings_page_saves_three_choices(): void
    {
        $this->assertSame('allow', BelowCost::mode($this->est()));
        $est = $this->est();
        $est->update(['settings' => array_merge($est->settings ?? [], ['block_below_cost' => true])]);
        $this->assertSame('block', BelowCost::mode($this->est()));

        $this->actingAs($this->owner)->put(route('manage.sales-settings'), ['below_cost' => 'warn'])->assertSessionHasNoErrors();
        $this->assertSame(['warn', false], [$this->est()->settings['below_cost'], $this->est()->settings['block_below_cost']]);
        $this->put(route('manage.sales-settings'), ['below_cost' => 'maybe'])->assertSessionHasErrors('below_cost');
        $this->get(route('sales-policies.index'))->assertOk()->assertSee('مسموح بعد تنبيه')->assertSee('name="below_cost" value="block"', false);
        // نافذة الميزان لا تلمس الإعداد
        $this->put(route('manage.sales-settings'), ['allow_negative_stock' => 1]);
        $this->assertSame('warn', BelowCost::mode($this->est()));
    }

    public function test_allow_sells_at_a_loss_without_asking(): void
    {
        $this->sale($this->cashier, ['below_cost_ok' => false])->assertCreated();
    }

    public function test_warn_asks_the_cashier_first_then_sells_after_confirming(): void
    {
        $this->mode('warn');
        $msg = $this->sale($this->cashier, ['below_cost_ok' => false])->assertUnprocessable()->assertJsonValidationErrors('below_cost')->json('errors.below_cost.0');
        // الرسالة توضح السعر الذي يراه الكاشير وصافيه بدون الضريبة والتكلفة
        $this->assertStringContainsString('110.00', $msg);
        $this->assertStringContainsString('95.65', $msg);
        $this->assertStringContainsString('100.00', $msg);
        $this->sale($this->cashier, ['below_cost_ok' => true])->assertCreated();
        // من لا يرسل التأكيد (المزامنة والقنوات الأخرى) لا يتوقف
        $this->sale($this->cashier)->assertCreated();
        $this->sale($this->cashier, ['below_cost_ok' => false, 'offline_at' => now()->subMinutes(5)->toIso8601String()])->assertCreated();
        // نقطة البيع تعرف الإعداد وفيها نافذة التأكيد
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="bcDlg"', false)->assertSee('const BELOW_WARN = true', false);
    }

    public function test_block_stops_the_cashier_with_a_clear_message_but_not_the_owner(): void
    {
        $this->mode('block');
        $msg = $this->sale($this->cashier)->assertUnprocessable()->json('errors.items.0');
        $this->assertStringContainsString('95.65', $msg);
        $this->assertStringContainsString('ممنوع في إعدادات المنشأة', $msg); // لا خصم في السطر: لا يُطلب تقليله
        $this->sale($this->owner)->assertCreated();
    }

    public function test_price_equal_to_cost_is_never_a_loss(): void
    {
        $this->mode('block');
        $this->product->update(['price' => 115, 'cost' => 100]); // 100 بدون الضريبة = التكلفة
        $this->sale($this->cashier, [], 115)->assertCreated();
        $this->assertNull(BelowCost::product($this->product->fresh(), $this->est()));
        $this->product->update(['cost' => 100.01]);
        $this->assertNotNull(BelowCost::product($this->product->fresh(), $this->est()));
    }

    public function test_product_form_and_quotation_warn_after_saving(): void
    {
        $this->mode('warn');
        $p = $this->product;
        $this->actingAs($this->owner)->put(route('products.update', $p), ['name' => $p->name, 'sku' => $p->sku, 'type' => 'stock', 'unit' => $p->unit, 'price' => 105, 'cost' => 100, 'is_active' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('warning', fn ($w) => str_contains($w, 'بأقل من تكلفته') && str_contains($w, 'سيُنبَّه الكاشير'));
        $this->put(route('products.update', $p), ['name' => $p->name, 'sku' => $p->sku, 'type' => 'stock', 'unit' => $p->unit, 'price' => 120, 'cost' => 100, 'is_active' => 1])
            ->assertSessionMissing('warning');

        $p->refresh()->update(['price' => 110]);
        $items = [['product_id' => $p->id, 'quantity' => 1]];
        $this->postJson(route('quotations.preview'), ['branch_id' => $this->register->branch_id, 'items' => $items])->assertOk()
            ->assertJsonPath('below_cost.0', fn ($m) => str_contains($m, '95.65'));
        $this->post(route('quotations.store'), ['branch_id' => $this->register->branch_id, 'buyer_name' => 'عميل', 'items' => $items])
            ->assertSessionHasNoErrors()->assertSessionHas('warning', fn ($w) => str_contains($w, '95.65'));

        $this->mode('allow');
        $this->postJson(route('quotations.preview'), ['branch_id' => $this->register->branch_id, 'items' => $items])->assertJsonPath('below_cost', []);
    }
}
