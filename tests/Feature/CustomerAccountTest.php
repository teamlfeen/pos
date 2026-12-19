<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountLink;
use App\Models\EstablishmentDomain;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Platform\StoreProvisioner;
use App\Services\CustomerAccounts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حساب العميل الموحّد على المنصة (TAS-2926): دخول مرة واحدة يعمل في كل المتاجر، والمتجر يرى ما شاركه العميل فقط */
class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $a;

    private OnlineStore $b;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->a = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'shop-a', 'name' => 'متجر ألف', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $other = app(StoreProvisioner::class)->create(['store_name' => 'متجر باء', 'owner_name' => 'م', 'email' => 'b@x.test', 'password' => 'Secret123'], Plan::firstOrFail())->establishment;
        $branch = $other->branches()->first();
        $this->b = OnlineStore::create(['establishment_id' => $other->id, 'branch_id' => $branch->id, 'location_id' => $branch->locations()->first()->id,
            'slug' => 'shop-b', 'name' => 'متجر باء', 'is_active' => true, 'pickup' => true]);
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->a->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->a->location_id, 'product_id' => $this->product->id])->update(['quantity' => 5]);
    }

    private function url(OnlineStore $s, string $name, array $params = []): string
    {
        return route('store.'.$name, [$s->slug, ...$params], false);
    }

    private function signUp(OnlineStore $s, string $phone = '0551112233'): void
    {
        $code = $this->postJson($this->url($s, 'login.code'), ['phone' => $phone])->assertOk()->json('debug_code');
        $this->postJson($this->url($s, 'login.verify'), ['phone' => $phone, 'code' => $code])->assertOk()->assertJsonPath('need_name', true);
        $this->postJson($this->url($s, 'login.name'), ['name' => 'سارة العتيبي', 'email' => 'sara@example.com'])->assertOk();
    }

    public function test_one_sign_up_works_in_another_store_after_consent_and_the_store_sees_only_name_and_phone(): void
    {
        $this->get($this->url($this->a, 'login'))->assertOk()->assertDontSee('حساب واحد لكل المتاجر')->assertDontSee('يُستخدم جوالك')->assertSee('بتسجيل الدخول توافق على', false); // طلب حسن 03/12: بلا شارة الحساب الموحد ولا عبارة استخدام الجوال
        $this->signUp($this->a);
        $account = CustomerAccount::where('phone', '0551112233')->firstOrFail();
        $this->assertSame(['سارة العتيبي', 'sara@example.com'], [$account->name, $account->email]);
        $this->get($this->url($this->a, 'orders'))->assertOk();

        // المتجر الآخر: لا تسجيل جديد ولا رمز — «متابعة باسم…» مع بيان ما يُشارك
        $this->assertNull(Party::where('establishment_id', $this->b->establishment_id)->where('phone', '0551112233')->first());
        $this->get($this->url($this->b, 'orders'))->assertRedirect();
        $this->get($this->url($this->b, 'login'))->assertOk()->assertSee('id="stepContinue"', false)->assertSee('متابعة باسم سارة')
            ->assertSee('سيرى متجر باء اسمك ورقم جوالك فقط');
        $this->postJson($this->url($this->b, 'login.continue'))->assertOk()->assertJsonPath('name', 'سارة العتيبي');
        $this->get($this->url($this->b, 'orders'))->assertOk()->assertSee('سارة العتيبي');

        $party = Party::where('establishment_id', $this->b->establishment_id)->where('phone', '0551112233')->firstOrFail();
        $this->assertSame('سارة العتيبي', $party->name);
        $this->assertNull($party->email);
        $this->assertSame(0, $party->addresses()->count());
        $this->assertSame(2, CustomerAccountLink::where('customer_account_id', $account->id)->count());

        // الخروج من متجر يخرج من الحساب كله
        $this->post($this->url($this->b, 'logout'))->assertRedirect();
        $this->get($this->url($this->a, 'orders'))->assertRedirect();
    }

    public function test_addresses_belong_to_the_account_and_reach_the_store_only_in_a_delivery_order(): void
    {
        $this->signUp($this->a);
        $addr = $this->postJson($this->url($this->a, 'addresses.store'), ['label' => 'البيت', 'city' => 'الرياض', 'district' => 'النرجس', 'lat' => 24.8, 'lng' => 46.6])
            ->assertCreated()->json('address.id');
        $party = Party::where('establishment_id', $this->a->establishment_id)->where('phone', '0551112233')->firstOrFail();
        $this->assertSame(0, $party->addresses()->count(), 'العنوان في دفتر الحساب لا في سجل المتجر');
        $this->assertSame(1, CustomerAccount::first()->addresses()->count());

        $number = $this->postJson($this->url($this->a, 'order'), ['fulfilment' => 'delivery', 'address_id' => $addr, 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])
            ->assertCreated()->json('number');
        $order = OnlineOrder::where('number', $number)->firstOrFail();
        $this->assertStringContainsString('النرجس', $order->address);
        $this->assertSame('sara@example.com', $party->fresh()->email, 'البريد يصل مع الطلب للفاتورة');

        // العنوان نفسه في المتجر الآخر
        $this->postJson($this->url($this->b, 'login.continue'))->assertOk();
        $this->get($this->url($this->b, 'orders'))->assertOk()->assertSee('البيت');
    }

    public function test_existing_store_customer_gets_an_account_without_a_name_step_and_keeps_addresses(): void
    {
        $party = Party::create(['establishment_id' => $this->a->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'نورة القحطاني', 'phone' => '0557776655', 'email' => 'noura@example.com']);
        $party->addresses()->create(['kind' => 'address', 'label' => 'العمل', 'city' => 'جدة', 'is_default' => true]);
        $code = $this->postJson($this->url($this->a, 'login.code'), ['phone' => '0557776655'])->json('debug_code');
        $this->postJson($this->url($this->a, 'login.verify'), ['phone' => '0557776655', 'code' => $code])->assertOk()->assertJsonPath('name', 'نورة القحطاني');

        $account = CustomerAccount::where('phone', '0557776655')->firstOrFail();
        $this->assertSame('noura@example.com', $account->email);
        $this->assertSame(['العمل'], $account->addresses()->pluck('label')->all());
        $this->assertSame($party->id, CustomerAccounts::linkFor($account, $this->a->establishment_id)->party_id);
    }

    public function test_account_page_shows_orders_from_every_store_and_stops_sharing(): void
    {
        $this->get(route('customer.account'))->assertOk()->assertSee('id="loginCard"', false)->assertDontSee('حساب واحد لكل المتاجر');
        $this->signUp($this->a);
        $this->postJson($this->url($this->a, 'order'), ['fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated();
        $this->postJson($this->url($this->b, 'login.continue'))->assertOk();

        $this->get(route('customer.account'))->assertOk()->assertSee('طلباتي في كل المتاجر')->assertSee('متجر ألف')->assertSee('متجر باء')
            ->assertSee('data-order', false)->assertSee('إيقاف المشاركة');
        $this->get(route('customer.account', ['lang' => 'en']))->assertRedirect();
        $this->get(route('customer.account'))->assertOk()->assertSee('LFEEN account');

        $link = CustomerAccountLink::where('establishment_id', $this->b->establishment_id)->firstOrFail();
        $this->delete(route('customer.unlink', $link->id))->assertRedirect();
        $this->get($this->url($this->b, 'orders'))->assertRedirect();
        $this->get($this->url($this->a, 'orders'))->assertOk();

        $this->post(route('customer.profile'), ['name' => 'سارة أحمد', 'email' => 'new@example.com'])->assertRedirect();
        $this->assertSame('سارة أحمد', Party::where('establishment_id', $this->a->establishment_id)->where('phone', '0551112233')->value('name'));
        $this->assertSame('new@example.com', CustomerAccount::first()->email);

        // لا وصول لربط حساب آخر
        $foreign = CustomerAccount::create(['phone' => '0500000001', 'name' => 'آخر']);
        $fl = CustomerAccountLink::create(['customer_account_id' => $foreign->id, 'establishment_id' => $this->b->establishment_id, 'party_id' => Party::where('establishment_id', $this->b->establishment_id)->first()->id, 'consented_at' => now()]);
        $this->delete(route('customer.unlink', $fl->id))->assertNotFound();
    }

    public function test_session_moves_to_a_custom_domain_with_a_one_time_token(): void
    {
        $this->b->establishment->update(['addons' => null]); // null = كل الإضافات ومنها المتجر
        EstablishmentDomain::create(['establishment_id' => $this->b->establishment_id, 'purpose' => 'store', 'domain' => 'shop-b.example.test', 'verified_at' => now()]);
        $this->signUp($this->a);
        $account = CustomerAccount::firstOrFail();

        // نطاق المنصة: العميل داخل ← يعود إلى النطاق الخاص برمز
        $to = $this->get(route('customer.sso', ['s' => 'shop-b', 'next' => 'orders']))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://shop-b.example.test/s/shop-b/sso?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame('orders', $q['next']);

        // جلسة النطاق الخاص جديدة: الرمز يُدخلها مرة واحدة فقط
        CustomerAccounts::logout();
        $this->get('https://shop-b.example.test/s/shop-b/sso?t='.$q['t'].'&next=orders')->assertRedirect();
        $this->assertSame($account->id, session(CustomerAccounts::SESSION));
        CustomerAccounts::logout();
        $this->get('https://shop-b.example.test/s/shop-b/sso?t='.$q['t'])->assertRedirect();
        $this->assertNull(session(CustomerAccounts::SESSION));

        // صفحة الدخول على النطاق الخاص بلا جلسة تسأل نطاق المنصة أولًا (مرة واحدة)
        $this->get('https://shop-b.example.test/s/shop-b/login?next=orders')->assertRedirect(CustomerAccounts::platformUrl('customer.sso', ['s' => 'shop-b', 'next' => 'orders']));
        $this->get('https://shop-b.example.test/s/shop-b/login?next=orders&sso=0')->assertOk()->assertSee('id="stepPhone"', false);

        // الدخول على النطاق الخاص يرجع رابط نقل الجلسة إلى المنصة، والعودة لا تقبل نطاقًا خارجيًا
        $this->travel(2)->minutes(); // دقيقة بين رمزين للجوال نفسه على المنصة كلها
        $code = $this->postJson('https://shop-b.example.test/s/shop-b/login/code', ['phone' => '0551112233'])->json('debug_code');
        $sync = $this->postJson('https://shop-b.example.test/s/shop-b/login/verify', ['phone' => '0551112233', 'code' => $code])->assertOk()->json('sync');
        $this->assertStringContainsString('/my-account/adopt?t=', $sync);
        CustomerAccounts::logout();
        $this->get($sync.'&back='.urlencode('https://evil.example.com/'))->assertRedirect(route('customer.account'));
        $this->assertSame($account->id, session(CustomerAccounts::SESSION));
    }
}
