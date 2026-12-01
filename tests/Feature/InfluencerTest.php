<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Influencer;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Influencers;
use App\Services\ReturnService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** المؤثرون والتسويق بالعمولة (TAS-2848) */
class InfluencerTest extends TestCase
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
        $this->product = Product::where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->pluck('product_id'))->first();
    }

    private function influencer(array $data = []): Influencer
    {
        $this->actingAs($this->owner)->post(route('influencers.store'), $data + [
            'name' => 'نورة', 'phone' => '0551112233', 'accounts' => ['snapchat' => '@noura'], 'code_mode' => 'new', 'code' => 'noura10', 'discount' => 10,
            'commission_type' => 'percent', 'commission_value' => 10, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        return Influencer::latest('id')->first();
    }

    private function sale(?string $code = null, int $qty = 1)
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.store'), array_filter([
            'cash_register_id' => $this->register->id, 'promo_code' => $code,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 99999]],
        ]))->assertCreated();
    }

    public function test_create_influencer_builds_code_promotion_and_ref(): void
    {
        $i = $this->influencer();
        $this->assertSame('NOURA10', $i->promotion->code);
        $this->assertSame('percent', $i->promotion->type);
        $this->assertSame('all', $i->promotion->scope);
        $this->assertEquals(10, $i->promotion->value);
        $this->assertSame('noura10', $i->ref);
        $this->assertSame(['snapchat' => '@noura'], $i->accounts);

        // الكود مستخدم، ورمز الرابط مستخدم
        $this->post(route('influencers.store'), ['name' => 'آخر', 'code_mode' => 'new', 'code' => 'NOURA10', 'discount' => 5, 'commission_type' => 'fixed', 'commission_value' => 5])->assertSessionHasErrors('code');
        $this->post(route('influencers.store'), ['name' => 'آخر', 'code_mode' => 'none', 'ref' => 'noura10', 'commission_type' => 'fixed', 'commission_value' => 5])->assertSessionHasErrors('ref');
        // كود موجود مربوط بمؤثر آخر لا يُربط مرتين
        $this->post(route('influencers.store'), ['name' => 'آخر', 'code_mode' => 'existing', 'promotion_id' => $i->promotion_id, 'commission_type' => 'fixed', 'commission_value' => 5])->assertSessionHasErrors('promotion_id');
        $this->post(route('influencers.store'), ['name' => 'آخر', 'code_mode' => 'none', 'commission_type' => 'percent', 'commission_value' => 150])->assertSessionHasErrors('commission_value');

        // التعديل يحدّث العرض نفسه، والإيقاف يوقف الكود
        $this->put(route('influencers.update', $i), ['name' => 'نورة', 'code_mode' => 'new', 'code' => 'NOURA15', 'discount' => 15, 'commission_type' => 'fixed', 'commission_value' => 7, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, Promotion::count());
        $this->assertSame('NOURA15', $i->fresh()->promotion->code);
        $this->post(route('influencers.toggle', $i));
        $this->assertFalse($i->fresh()->is_active);
        $this->assertFalse($i->fresh()->promotion->is_active);
    }

    public function test_pos_sale_with_code_is_attributed_and_returns_reduce_commission(): void
    {
        $i = $this->influencer();
        $this->sale();
        $this->sale('noura10', 2);
        $this->sale('noura10');
        $attributed = Invoice::where('influencer_id', $i->id)->orderBy('id')->get();
        $this->assertCount(2, $attributed);
        $this->assertNull(Invoice::orderBy('id')->where('kind', 'sale')->get()->reverse()->values()[2]->influencer_id);

        // مرتجع كامل للفاتورة الأخيرة: تُستبعد من الطلبات والمبيعات
        $last = $attributed->last()->load('items');
        app(ReturnService::class)->create($last, $this->register, ['items' => [['invoice_item_id' => $last->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);

        $today = now(config('app.display_timezone'))->toDateString();
        $s = Influencers::stats($this->owner->establishment_id, [$i->id], $today, $today)[$i->id];
        $first = $attributed->first();
        $this->assertSame(1, $s['orders']);
        $this->assertEqualsWithDelta((float) $first->subtotal, $s['sales'], 0.01);
        $this->assertEqualsWithDelta((float) $first->subtotal * 0.10, $s['commission'], 0.01);
        $this->assertGreaterThan(0, $s['returns']);

        // مبلغ ثابت لكل طلب لم يُرجع
        $i->update(['commission_type' => 'fixed', 'commission_value' => 15]);
        $this->assertEquals(15, Influencers::stats($this->owner->establishment_id, [$i->id], $today, $today)[$i->id]['commission']);

        // الإضافة موقوفة: لا إسناد
        $this->owner->establishment->update(['addons' => ['promotions']]);
        $this->sale('noura10');
        $this->assertNull(Invoice::where('kind', 'sale')->latest('id')->first()->influencer_id);
        $this->actingAs($this->owner)->get(route('influencers.index'))->assertRedirect();
    }

    public function test_store_ref_link_counts_visits_and_attributes_the_order(): void
    {
        $i = $this->influencer(['code_mode' => 'none', 'ref' => 'noura']);
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'inf-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        auth()->logout();

        $res = $this->get(route('store.show', $store->slug).'?ref=noura')->assertOk()->assertCookie('sref_'.$store->id);
        $this->get(route('store.show', $store->slug).'?ref=noura')->assertOk();
        $this->get(route('store.show', $store->slug).'?ref=unknown')->assertOk();
        $this->assertSame(1, (int) DB::table('influencer_visits')->where('influencer_id', $i->id)->sum('visits'));

        $items = [['product_id' => $this->product->id, 'quantity' => 1]];
        $this->withCredentials()->withCookie('sref_'.$store->id, (string) $i->id)
            ->postJson(route('store.order', $store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => $items])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame($i->id, $order->influencer_id);

        // فوترة الطلب تنقل الإسناد إلى الفاتورة، والعميل جديد
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 99999]]])->assertCreated();
        $invoice = Invoice::where('online_order_id', $order->id)->first();
        $this->assertSame($i->id, $invoice->influencer_id);
        $today = now(config('app.display_timezone'))->toDateString();
        $s = Influencers::stats($this->owner->establishment_id, [$i->id], $today, $today)[$i->id];
        $this->assertSame(1, $s['orders']);
        $this->assertSame(1, $s['visits']);
        $this->assertSame(1, $s['new_customers']);
        $this->assertEquals(100.0, $s['conversion']);
    }

    public function test_campaign_verdict_payouts_pages_and_csv(): void
    {
        $i = $this->influencer();
        $this->sale('noura10', 3);
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $this->actingAs($this->owner);
        $this->post(route('influencers.campaigns.store', $i), ['name' => 'سناب', 'starts_on' => $today, 'ends_on' => $today, 'ad_cost' => 1, 'target_roas' => 2])->assertSessionHasNoErrors();
        $this->post(route('influencers.campaigns.store', $i), ['name' => 'غالية', 'starts_on' => $today, 'ends_on' => $today, 'ad_cost' => 1000000, 'target_roas' => 2])->assertSessionHasNoErrors();
        $this->post(route('influencers.campaigns.store', $i), ['name' => 'لاحقة', 'starts_on' => now($tz)->addDays(3)->toDateString(), 'ends_on' => now($tz)->addDay()->toDateString(), 'ad_cost' => 0, 'target_roas' => 2])->assertSessionHasErrors('ends_on');

        [$cheap, $costly] = $i->campaigns()->orderBy('id')->get()->all();
        $r = Influencers::campaign($cheap);
        $this->assertTrue($r['verdict']);
        $this->assertSame('running', $r['state']);
        $this->assertSame(1, $r['compare']['days']);
        $this->assertFalse(Influencers::campaign($costly)['verdict']);

        $bal = Influencers::balance($i);
        $this->assertGreaterThan(0, $bal['due']);
        $this->post(route('influencers.payouts.store', $i), ['amount' => 5, 'paid_on' => $today, 'reference' => 'TRX-1'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($bal['due'] - 5, Influencers::balance($i)['due'], 0.001);

        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'inf-links', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->get(route('influencers.index'))->assertOk()->assertSee('نورة')->assertSee('NOURA10');
        $this->get(route('influencers.show', $i))->assertOk()->assertSee('حقق نتيجة')->assertSee('لم يحقق')->assertSee('?ref=noura10', false)->assertSee('TRX-1');
        $csv = $this->get(route('influencers.export', $i))->assertOk()->streamedContent();
        $this->assertStringContainsString(Invoice::where('influencer_id', $i->id)->value('number'), $csv);
        $this->assertStringContainsString('TRX-1', $csv);
        $this->assertStringContainsString('NOURA10', $this->get(route('influencers.export-all'))->assertOk()->streamedContent());

        // مؤثر منشأة أخرى لا يُفتح
        $otherEst = \App\Models\Establishment::whereKeyNot($this->owner->establishment_id)->value('id') ?? \App\Models\Establishment::create(['name' => 'أخرى'])->id;
        $foreign = Influencer::create(['establishment_id' => $otherEst, 'name' => 'غريب', 'ref' => 'x1', 'commission_type' => 'fixed', 'commission_value' => 1]);
        $this->get(route('influencers.show', $foreign))->assertNotFound();
        $this->post(route('influencers.payouts.store', $foreign), ['amount' => 1, 'paid_on' => $today])->assertNotFound();
    }
}
