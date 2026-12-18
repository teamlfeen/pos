<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LoyaltyTransaction;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\CustomerAccounts;
use App\Services\Loyalty;
use App\Services\ProductProof;
use App\Services\StoreCustomers;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** توسيع محرك الولاء (TAS-3374): نقاط الصنف والتصنيف، ومكافأة التسجيل، وفترات مضاعفة النقاط، بحساب واحد في البيع ونقطة البيع والمتجر */
class LoyaltyRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00', config('app.display_timezone'))); // الجمعة
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل القواعد', 'code' => 'C-LR', 'is_customer' => true]);
        [$this->a, $this->b] = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_batches', false)->where('track_serials', false)
            ->where('has_variants', false)->whereNull('parent_id')->whereNotNull('category_id')->orderBy('id')->get()
            ->unique('category_id')->take(2)->values()->all();
        foreach ([$this->a, $this->b] as $p) {
            $p->update(['price' => 115, 'cost' => 60]);
            DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 50]);
        }
    }

    private function configure(array $extra = []): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.update'), $extra + [
            'enabled' => 1, 'earn_rate' => 1, 'point_value' => 0.05, 'min_redeem' => 100, 'max_redeem_pct' => 50, 'expiry_months' => 12,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    /** يبيع وحدة من كل صنف مذكور (115 لكل وحدة) ويرجع النقاط المكتسبة */
    private function sale(array $products): int
    {
        $items = collect($products)->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 1])->all();

        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id, 'items' => $items,
            'payments' => [['method' => 'cash', 'amount' => 115 * count($items)]],
        ])->assertCreated()->json('points_earned');
    }

    private function assertBooks(): void
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', 'loyalty_liability')->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id);
        $this->assertEqualsWithDelta(Loyalty::liability($this->owner->establishment_id), $a->natural((float) $q->sum('debit'), (float) $q->sum('credit')), 0.001, 'ح/التزام النقاط');
    }

    public function test_item_and_category_points_override_the_general_rate(): void
    {
        $this->configure();
        $this->assertSame(115, $this->sale([$this->a]));

        // التصنيف 3 نقاط لكل ريال، والصنف يغلبه
        $this->actingAs($this->owner)->put(route('loyalty.rates'), [
            'categories' => [['id' => $this->a->category_id, 'rate' => 3], ['id' => $this->b->category_id, 'rate' => '']],
            'products' => [['id' => null, 'rate' => 9]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $s = Loyalty::settings($this->owner->establishment->fresh());
        $this->assertSame([$this->a->category_id => 3.0], $s['categories']);
        $this->assertSame([], $s['products']);
        $this->assertSame(345, $this->sale([$this->a]));
        // فاتورة مختلطة: متوسط موزون (3 و1 على سطرين متساويين = 2)
        $this->assertSame(460, $this->sale([$this->a, $this->b]));

        // صنف لا يكسب نقاطًا (0) يغلب تصنيفه
        $this->actingAs($this->owner)->put(route('loyalty.rates'), [
            'categories' => [['id' => $this->a->category_id, 'rate' => 3]], 'products' => [['id' => $this->a->id, 'rate' => 0]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sale([$this->a]));
        $this->assertSame(115, $this->sale([$this->a, $this->b]));

        // تعديل القواعد العامة لا يمس نقاط الأصناف
        $this->configure(['earn_rate' => 2]);
        $this->assertSame([$this->a->id => 0.0], Loyalty::settings($this->owner->establishment->fresh())['products']);

        // نقطة البيع تأخذ الخريطة نفسها لمعاينة النقاط (loyEarn)
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('"products":{"'.$this->a->id.'":0', $html);
        $this->assertStringContainsString('function loyEarn', $html);

        // صنف أو تصنيف من منشأة أخرى مرفوض
        $this->actingAs($this->owner)->put(route('loyalty.rates'), ['products' => [['id' => 999999, 'rate' => 2]]])->assertSessionHasErrors('products.0.id');
        $this->assertBooks();
    }

    public function test_store_product_page_uses_the_same_rate(): void
    {
        $this->configure();
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id,
            'location_id' => $this->register->location_id, 'slug' => 'rules-shop', 'name' => 'متجر القواعد', 'is_active' => true, 'pickup' => true]);
        $this->assertEquals(1, ProductProof::for($store, [$this->a->id])['loyalty']['rate']);
        $this->actingAs($this->owner)->put(route('loyalty.rates'), ['categories' => [['id' => $this->a->category_id, 'rate' => 3]], 'products' => [['id' => $this->b->id, 'rate' => 0]]]);
        $this->actingAs($this->owner)->post(route('loyalty.boosts.store'), ['name' => 'الافتتاح', 'from' => '2026-12-10', 'to' => '2026-12-12', 'multiplier' => 2])->assertSessionHasNoErrors();
        $store->refresh();
        $this->assertEquals(6, ProductProof::for($store, [$this->a->id])['loyalty']['rate']);
        $this->assertNull(ProductProof::for($store, [$this->b->id])['loyalty'], 'صنف بلا نقاط لا يعرض «اكسب نقاط»');
        $this->assertSame('الافتتاح', \App\Services\StorePageBlocks::loyalty($store)['boost']['name']);
    }

    public function test_signup_bonus_in_a_demo_store_for_a_new_and_an_existing_customer(): void
    {
        // متجر المنشأة التجريبية (try-store) يسجّل العميل في المنشأة مباشرة بلا حساب موحّد، والمكافأة تُمنح كذلك
        $est = $this->owner->establishment;
        $est->forceFill(['is_demo' => true])->save();
        $this->configure(['signup_points' => 50]);
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est->id, 'branch_id' => $this->register->branch_id,
            'location_id' => $this->register->location_id, 'slug' => 'demo-rules', 'name' => 'متجر تجريبي', 'is_active' => true, 'pickup' => true]);

        StoreCustomers::sendCode($store, '0550337401');
        $this->assertNull(StoreCustomers::verify($store, '0550337401', '111111'));
        $new = StoreCustomers::register($store, 'عميل جديد');
        $this->assertSame(50, (int) $new->fresh()->loyalty_points);

        // عميل نقطة البيع يدخل المتجر أول مرة: المكافأة مرة واحدة، ولا تتكرر في الدخول التالي
        $this->customer->update(['phone' => '0555100200']);
        foreach ([1, 2] as $_) {
            StoreCustomers::sendCode($store, '0555100200');
            StoreCustomers::verify($store, '0555100200', '111111');
        }
        $this->assertSame(1, LoyaltyTransaction::where('party_id', $this->customer->id)->where('type', 'signup')->count());
        $this->assertBooks();
    }

    public function test_signup_bonus_once_per_customer_when_enabled(): void
    {
        $est = $this->owner->establishment_id;
        $this->configure(); // بلا مكافأة
        $first = CustomerAccounts::create('0551230001', 'سارة', null);
        $party = CustomerAccounts::link($first, $est);
        $this->assertSame(0, (int) $party->fresh()->loyalty_points);

        $this->configure(['signup_points' => 50]);
        $this->actingAs($this->owner)->get(route('loyalty.index'))->assertOk()->assertSee(__('مكافأة التسجيل'));
        $account = CustomerAccounts::create('0551230002', 'نورة', null);
        $party = CustomerAccounts::link($account, $est);
        $this->assertSame(50, (int) $party->fresh()->loyalty_points);
        $tx = LoyaltyTransaction::where('party_id', $party->id)->where('type', 'signup')->sole();
        $this->assertEquals(2.5, (float) $tx->value);
        $this->assertNotNull($tx->expires_on);

        // ربط ثانٍ (بعد إيقاف المشاركة) لا يكرر المكافأة
        CustomerAccounts::unlink($account, CustomerAccounts::linkFor($account, $est));
        CustomerAccounts::link($account, $est);
        $this->assertSame(1, LoyaltyTransaction::where('party_id', $party->id)->where('type', 'signup')->count());
        $this->assertSame(50, (int) $party->fresh()->loyalty_points);

        // البرنامج موقوف: لا مكافأة
        $this->configure(['signup_points' => 50, 'enabled' => 0]);
        $off = CustomerAccounts::link(CustomerAccounts::create('0551230003', 'هند', null), $est);
        $this->assertSame(0, (int) $off->fresh()->loyalty_points);
        $this->assertBooks();
    }

    public function test_boost_periods_multiply_with_the_tier(): void
    {
        $this->configure();
        // فترة منتهية، وفترة سارية في أيام أخرى غير الجمعة: لا أثر
        $this->actingAs($this->owner)->post(route('loyalty.boosts.store'), ['name' => 'قديمة', 'from' => '2026-11-01', 'to' => '2026-11-30', 'multiplier' => 3])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('loyalty.boosts.store'), ['name' => 'بداية الأسبوع', 'from' => '2026-12-01', 'to' => '2026-12-31', 'multiplier' => 4, 'days' => [0, 1]])->assertSessionHasNoErrors();
        $this->assertSame(115, $this->sale([$this->a]));

        // فترة سارية اليوم ×2، ومع أخرى ×1.5 يؤخذ الأعلى
        $this->actingAs($this->owner)->post(route('loyalty.boosts.store'), ['name' => 'الجمعة', 'from' => '2026-12-11', 'to' => '2026-12-11', 'multiplier' => 1.5, 'days' => [5]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('loyalty.boosts.store'), ['name' => 'الافتتاح', 'from' => '2026-12-10', 'to' => '2026-12-20', 'multiplier' => 2])->assertSessionHasNoErrors();
        $this->assertSame(230, $this->sale([$this->a]));

        // مع مستوى ×1.5 (مشتريات سابقة 230): 115 × 2 × 1.5
        $this->actingAs($this->owner)->post(route('loyalty.tiers.store'), ['name' => 'فضي', 'min' => 200, 'multiplier' => 1.5])->assertSessionHasNoErrors();
        $this->assertSame(345, $this->sale([$this->a]));

        $boosts = Loyalty::boosts($this->owner->establishment->fresh());
        $this->assertSame(['قديمة', 'بداية الأسبوع', 'الافتتاح', 'الجمعة'], array_column($boosts, 'name'));
        $this->actingAs($this->owner)->get(route('loyalty.index'))->assertOk()->assertSee('الافتتاح')->assertSee(__('سارية'))->assertSee(__('انتهت'));

        // التعديل والحذف
        $key = collect($boosts)->firstWhere('name', 'الافتتاح')['key'];
        $this->actingAs($this->owner)->put(route('loyalty.boosts.update', $key), ['name' => 'الافتتاح', 'from' => '2026-12-10', 'to' => '2026-12-20', 'multiplier' => 3])->assertSessionHasNoErrors();
        $this->assertEquals(3, Loyalty::boostAt(Loyalty::settings($this->owner->establishment->fresh()))['multiplier']);
        $this->actingAs($this->owner)->delete(route('loyalty.boosts.destroy', $key))->assertRedirect();
        $this->assertEquals(1.5, Loyalty::boostAt(Loyalty::settings($this->owner->establishment->fresh()))['multiplier']);

        // التحقق: المضاعف أكبر من 1، والنهاية بعد البداية
        $this->actingAs($this->owner)->post(route('loyalty.boosts.store'), ['name' => 'خطأ', 'from' => '2026-12-10', 'to' => '2026-12-01', 'multiplier' => 1])->assertSessionHasErrors(['to', 'multiplier']);
        $this->actingAs($this->owner)->put(route('loyalty.boosts.update', 'b99'), ['name' => 'x', 'from' => '2026-12-10', 'to' => '2026-12-11', 'multiplier' => 2])->assertNotFound();
        $this->assertBooks();
    }
}
