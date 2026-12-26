<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PromotionTest extends TestCase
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
        DB::table('stock_levels')->update(['quantity' => 500]);
        Promotion::query()->delete();
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')->first();
    }

    private function promo(array $attrs): Promotion
    {
        return Promotion::create($attrs + ['establishment_id' => $this->owner->establishment_id, 'name' => 'عرض', 'type' => 'percent', 'value' => 10, 'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true]);
    }

    private function sell(array $items, ?User $as = null): Invoice
    {
        $this->actingAs($as ?? $this->cashier)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 99999]],
        ])->assertCreated();

        return Invoice::with('items')->latest('id')->first();
    }

    private function price(): float
    {
        return $this->product->salePrice(null, (int) $this->register->branch_id);
    }

    public function test_percent_promotion_is_applied_and_recorded_on_the_line(): void
    {
        $promo = $this->promo(['name' => 'خصم 10%', 'value' => 10]);
        $item = $this->sell([['product_id' => $this->product->id, 'quantity' => 2]])->items->first();

        $this->assertSame($promo->id, $item->promotion_id);
        $this->assertSame('خصم 10%', $item->promotion_name);
        $this->assertEqualsWithDelta(round(2 * $this->price() * 0.10, 2), (float) $item->promotion_discount, 0.001);
        $this->assertEqualsWithDelta((float) $item->promotion_discount, (float) $item->discount, 0.001);
        $this->actingAs($this->owner)->get(route('invoices.show', $item->invoice))->assertOk()->assertSee('خصم 10%');
    }

    public function test_buy_x_get_y_and_best_promotion_wins(): void
    {
        $this->promo(['name' => 'اشتر 2 والثالث مجانًا', 'type' => 'bxgy', 'value' => 0, 'buy_qty' => 2, 'get_qty' => 1, 'get_percent' => 100]);
        $p = $this->price();
        $this->assertEqualsWithDelta($p, (float) $this->sell([['product_id' => $this->product->id, 'quantity' => 3]])->items->first()->promotion_discount, 0.001);
        $this->assertEqualsWithDelta(2 * $p, (float) $this->sell([['product_id' => $this->product->id, 'quantity' => 7]])->items->first()->promotion_discount, 0.001);
        $this->assertEqualsWithDelta(0, (float) $this->sell([['product_id' => $this->product->id, 'quantity' => 2]])->items->first()->promotion_discount, 0.001);

        // عرض نسبة 5% على التصنيف كله: على 3 حبات (خصم حبة كاملة أفضل) يبقى bxgy
        $this->promo(['name' => 'تصنيف 5%', 'value' => 5, 'scope' => 'categories', 'product_ids' => null, 'category_ids' => [$this->product->category_id]]);
        $this->assertSame('اشتر 2 والثالث مجانًا', $this->sell([['product_id' => $this->product->id, 'quantity' => 3]])->items->first()->promotion_name);
        $this->assertSame('تصنيف 5%', $this->sell([['product_id' => $this->product->id, 'quantity' => 1]])->items->first()->promotion_name);
    }

    public function test_schedule_branch_min_qty_and_paused_promotions_do_not_apply(): void
    {
        $tz = config('app.display_timezone');
        $hour = now($tz)->addHours(3)->format('H:00');
        $this->promo(['name' => 'ساعة لاحقة', 'time_from' => $hour, 'time_to' => now($tz)->addHours(4)->format('H:00')]);
        $this->promo(['name' => 'يوم آخر', 'weekdays' => [(now($tz)->dayOfWeek + 1) % 7]]);
        $this->promo(['name' => 'منتهي', 'ends_at' => now()->subDay()]);
        $this->promo(['name' => 'مجدول', 'starts_at' => now()->addDay()]);
        $this->promo(['name' => 'موقوف', 'is_active' => false]);
        $other = \App\Models\Branch::where('id', '!=', $this->register->branch_id)->value('id');
        $this->promo(['name' => 'فرع آخر', 'branch_ids' => [$other]]);
        $this->promo(['name' => 'من 5 حبات', 'min_qty' => 5]);

        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 2]])->items->first()->promotion_id);
        $this->assertSame('من 5 حبات', $this->sell([['product_id' => $this->product->id, 'quantity' => 5]])->items->first()->promotion_name);
    }

    public function test_manual_discount_is_capped_and_price_override_skips_promotion(): void
    {
        $this->promo(['name' => 'سعر خاص', 'type' => 'fixed_price', 'value' => 1]);
        $p = $this->price();
        // سعر العرض 1 للحبة + خصم يدوي: المجموع ما يتجاوز قيمة السطر
        $item = $this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'discount' => $p - 0.5]], $this->owner)->items->first();
        $this->assertEqualsWithDelta(0.5, (float) $item->promotion_discount, 0.001);
        $this->assertEqualsWithDelta($p, (float) $item->discount, 0.001);
        $this->assertEqualsWithDelta(0, (float) $item->line_total, 0.001);

        $item = $this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'price' => $p + 10]], $this->owner)->items->first();
        $this->assertNull($item->promotion_id);
    }

    public function test_staff_app_estimate_includes_promotion(): void
    {
        $this->promo(['name' => 'خصم التطبيق', 'value' => 50]);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'employee@lfeen.test', 'password' => 'Employee@123', 'device_name' => 'x'])->json('token');
        $data = $this->postJson('/api/v1/invoice-requests', ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]], ['Authorization' => 'Bearer '.$token])
            ->assertCreated()->json('data');
        $this->assertSame('خصم التطبيق', $data['items'][0]['promotion']);
        $this->assertEqualsWithDelta($this->price(), $data['items'][0]['promotion_discount'], 0.001);
    }

    public function test_manage_promotions_and_pos_receives_them(): void
    {
        $this->actingAs($this->owner)->get(route('promotions.index'))->assertOk()->assertSee('لا توجد عروض');
        $this->post(route('promotions.store'), [
            'name' => 'اشتر 3 والرابع بنص السعر', 'type' => 'bxgy', 'buy_qty' => 3, 'get_qty' => 1, 'get_percent' => 50,
            'scope' => 'categories', 'category_ids' => [$this->product->category_id], 'weekdays' => [0, 1, 2, 3, 4, 5, 6],
            'starts_at' => now(config('app.display_timezone'))->subHour()->format('Y-m-d\TH:i'), 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $promo = Promotion::first();
        $this->assertNull($promo->weekdays); // كل الأيام = null
        $this->assertSame('active', $promo->state());
        $this->get(route('promotions.index'))->assertSee('اشترِ 3 واحصل على 1 بخصم 50%');
        $this->assertSame('اشتر 3 والرابع بنص السعر', $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->viewData('promotions')[0]['name']);

        $this->put(route('promotions.update', $promo), ['name' => 'نسبة', 'type' => 'percent', 'value' => 150, 'scope' => 'all'])->assertSessionHasErrors('value');
        $this->put(route('promotions.update', $promo), ['name' => 'منتجات', 'type' => 'percent', 'value' => 10, 'scope' => 'products'])->assertSessionHasErrors('product_ids');
        $this->put(route('promotions.update', $promo), ['name' => 'تواريخ', 'type' => 'percent', 'value' => 10, 'scope' => 'all', 'starts_at' => '2026-12-10T10:00', 'ends_at' => '2026-12-01T10:00'])->assertSessionHasErrors('ends_at');
        $this->post(route('promotions.toggle', $promo))->assertRedirect();
        $this->assertFalse($promo->fresh()->is_active);

        $this->actingAs($this->cashier)->get(route('promotions.index'))->assertForbidden();
    }

    /** خصم الكمية بشرائح (TAS-3953): أعلى شريحة بلغتها كمية السطر، ويُحفظ من الشاشة مرتبًا */
    public function test_quantity_tiers_apply_the_highest_reached_tier(): void
    {
        $this->actingAs($this->owner)->post(route('promotions.store'), [
            'name' => 'خصم العدد', 'type' => 'qty_tiers', 'scope' => 'products', 'product_ids' => [$this->product->id],
            'tiers' => [['min' => 5, 'percent' => 15], ['min' => 3, 'percent' => 10], ['min' => '', 'percent' => '']], 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $promo = Promotion::first();
        $this->assertEquals([['min' => 3.0, 'percent' => 10.0, 'price' => null], ['min' => 5.0, 'percent' => 15.0, 'price' => null]], $promo->tiers);
        $this->assertNull($promo->min_qty);
        $this->get(route('promotions.index'))->assertSee('خصم 10% من 3 وحدات، 15% من 5 وحدات');
        $this->assertSame('qty_tiers', collect($this->get(route('pos', ['register' => $this->register->id]))->viewData('promotions'))->first()['type']);

        $p = $this->price();
        $line = fn (int $qty) => (float) $this->sell([['product_id' => $this->product->id, 'quantity' => $qty]])->items->first()->promotion_discount;
        $this->assertEqualsWithDelta(0, $line(2), 0.001);
        $this->assertEqualsWithDelta(round(3 * $p * 0.10, 2), $line(3), 0.001);
        $this->assertEqualsWithDelta(round(6 * $p * 0.15, 2), $line(6), 0.001);

        $this->actingAs($this->owner)->put(route('promotions.update', $promo), ['name' => 'بلا شرائح', 'type' => 'qty_tiers', 'scope' => 'all', 'tiers' => [['min' => '', 'percent' => '']]])->assertSessionHasErrors('tiers');
    }
}
