<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** العرض بكود خصم (نقطة البيع والمتجر الإلكتروني) وحد الاستخدام */
class PromotionCodeTest extends TestCase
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')->first();
    }

    private function promo(array $attrs = []): Promotion
    {
        return Promotion::create($attrs + ['establishment_id' => $this->owner->establishment_id, 'name' => 'كود الشتاء', 'code' => 'WINTER25', 'type' => 'percent', 'value' => 25, 'scope' => 'all', 'is_active' => true]);
    }

    private function sale(?string $code = null)
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.store'), array_filter([
            'cash_register_id' => $this->register->id, 'promo_code' => $code,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 99999]],
        ]));
    }

    public function test_code_promotion_applies_only_with_its_code(): void
    {
        $promo = $this->promo();
        $this->sale()->assertCreated();
        $this->assertNull(Invoice::with('items')->latest('id')->first()->items->first()->promotion_id);

        // الكاشير يكتب الكود بأي حالة أحرف وبمسافات
        $this->sale(' winter 25 ')->assertCreated();
        $item = Invoice::with('items')->latest('id')->first()->items->first();
        $this->assertSame($promo->id, $item->promotion_id);
        $this->assertEqualsWithDelta(round($this->product->salePrice(null, (int) $this->register->branch_id) * 0.25, 2), (float) $item->promotion_discount, 0.001);
        $this->assertSame(1, $promo->fresh()->uses_count);

        $this->sale('NOPE')->assertStatus(422)->assertJsonValidationErrors('promo_code');

        // نقطة البيع لا تستلم عروض الكود في قائمتها، وتتحقق منها عند الإدخال
        $view = $this->get(route('pos', ['register' => $this->register->id]))->assertOk();
        $this->assertEmpty($view->viewData('promotions'));
        $this->assertTrue($view->viewData('promoCodes'));
        $this->getJson(route('pos.promo-code', ['register' => $this->register->id, 'code' => 'winter25']))->assertOk()->assertJsonPath('promotion.code', 'WINTER25');
        $this->getJson(route('pos.promo-code', ['register' => $this->register->id, 'code' => 'X1']))->assertStatus(422)->assertJsonPath('message', 'كود الخصم غير صحيح.');
    }

    public function test_usage_limit_stops_the_promotion(): void
    {
        $promo = $this->promo(['max_uses' => 2]);
        $this->sale('WINTER25')->assertCreated();
        $this->sale('WINTER25')->assertCreated();
        $this->assertSame('exhausted', $promo->fresh()->state());
        $this->sale('WINTER25')->assertStatus(422)->assertJsonPath('errors.promo_code.0', 'انتهى عدد مرات استخدام كود الخصم.');

        // العرض التلقائي بحد استخدام: بعد الحد يُباع بالسعر العادي
        $auto = $this->promo(['name' => 'أول 1', 'code' => null, 'max_uses' => 1, 'value' => 10]);
        $this->sale()->assertCreated();
        $this->sale()->assertCreated();
        $this->assertSame(1, $auto->fresh()->uses_count);
        $this->assertNull(Invoice::with('items')->latest('id')->first()->items->first()->promotion_id);
        $this->assertSame(1, Invoice::whereHas('items', fn ($q) => $q->where('promotion_id', $auto->id))->count());
    }

    public function test_storefront_quote_and_order_with_code_and_cancel_releases_use(): void
    {
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'code-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('is_active', true)->where('type', 'stock')->whereDoesntHave('variants')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $store->location_id)->pluck('product_id'))->firstOrFail();
        $promo = $this->promo(['max_uses' => 1, 'scope' => 'products', 'product_ids' => [$product->id]]);
        $items = [['product_id' => $product->id, 'quantity' => 2]];

        $this->get(route('store.cart', $store->slug))->assertOk()->assertSee('كود الخصم');
        $this->postJson(route('store.quote', $store->slug), ['items' => $items])->assertOk()->assertJsonPath('lines.0.promo', null);
        $this->postJson(route('store.quote', $store->slug), ['items' => $items, 'promo_code' => 'bad'])->assertOk()->assertJsonPath('code.ok', false);
        $this->postJson(route('store.quote', $store->slug), ['items' => $items, 'promo_code' => 'winter25'])->assertOk()
            ->assertJsonPath('code.ok', true)->assertJsonPath('lines.0.promo', 'كود الشتاء');

        $this->postJson(route('store.order', $store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => $items, 'promo_code' => 'WINTER25'])->assertCreated();
        $order = OnlineOrder::with('items')->latest('id')->first();
        $this->assertSame('WINTER25', $order->promo_code);
        $this->assertSame($promo->id, $order->items->first()->promotion_id);
        $this->assertSame(1, $promo->fresh()->uses_count);
        $this->postJson(route('store.order', $store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => $items, 'promo_code' => 'WINTER25'])
            ->assertStatus(422)->assertJsonValidationErrors('promo_code');

        // إلغاء الطلب قبل فوترته يعيد الاستخدام
        $this->post(route('store.cancel', $order->public_token), ['reason' => 'تغيّر الموعد']);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, $promo->fresh()->uses_count);
    }

    public function test_manage_code_promotion(): void
    {
        $base = ['name' => 'كود', 'type' => 'percent', 'value' => 10, 'scope' => 'all', 'is_active' => 1];
        $this->actingAs($this->owner)->post(route('promotions.store'), $base + ['apply' => 'code', 'code' => ''])->assertSessionHasErrors('code');
        $this->post(route('promotions.store'), $base + ['apply' => 'code', 'code' => 'خصم'])->assertSessionHasErrors('code');
        $this->post(route('promotions.store'), $base + ['apply' => 'code', 'code' => 'vip-10', 'max_uses' => 50])->assertSessionHasNoErrors();
        $p = Promotion::latest('id')->first();
        $this->assertSame('VIP-10', $p->code);
        $this->assertSame(50, $p->max_uses);
        $this->post(route('promotions.store'), $base + ['apply' => 'code', 'code' => 'VIP-10'])->assertSessionHasErrors('code');
        $this->put(route('promotions.update', $p), $base + ['apply' => 'code', 'code' => 'VIP-10', 'max_uses' => 60])->assertSessionHasNoErrors();
        $this->get(route('promotions.index'))->assertOk()->assertSee('VIP-10')->assertSee('0 من 60');
        // التحويل إلى تلقائي يمسح الكود
        $this->put(route('promotions.update', $p), $base + ['apply' => 'auto', 'code' => 'VIP-10'])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->code);
    }
}
