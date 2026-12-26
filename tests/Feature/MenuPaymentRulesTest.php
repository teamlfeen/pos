<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\Product;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use App\Services\MenuPayments;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** قواعد طرق الدفع في المنيو (TAS-3393): الترتيب والدفع عند الاستلام آخرًا، وحد أدنى وأعلى لكل وسيلة يُفرض في الخادم، والوسيلة الافتراضية */
class MenuPaymentRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->signupStore([
            'store_name' => 'مطعم القواعد', 'owner_name' => 'سالم', 'email' => 'rules@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'rules@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->register->openSession || app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
        // حساب الدفع للمنشأة بالبطاقات
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pay-rules', 'name' => 'حساب الدفع', 'is_active' => false, 'payment_only' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
    }

    private function enable(array $pickup): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1, 'pay_sent' => 1] + $pickup]])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function order(array $data, float $qty = 2)
    {
        return $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), $data + ['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567',
            'items' => [['product_id' => $this->burger->id, 'quantity' => $qty]]]);
    }

    private function pay(): array
    {
        return MenuOrdering::forMenu($this->register->branch->fresh())['methods']['pickup']['pay'];
    }

    public function test_settings_save_limits_default_and_order_with_cash_last(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()
            ->assertSee('ordering[pickup][limits][cards][min]', false)->assertSee('ordering[pickup][pay_default]', false)->assertSee('data-pay-move', false)->assertSee('data-pay-icons', false);
        auth()->logout();

        // الدفع عند الاستلام أُرسل أولًا فيُحفظ آخرًا، والأعلى الأقل من الأدنى يُلغى، والسالب مرفوض
        $this->enable(['pay' => ['venue', 'cards'], 'pay_default' => 'cards', 'limits' => ['cards' => ['min' => '100', 'max' => '50'], 'venue' => ['max' => '300']]]);
        $s = MenuOrdering::settings($this->register->branch->fresh())['pickup'];
        $this->assertSame(['cards', 'venue'], $s['pay']);
        $this->assertSame(['cards' => ['min' => 100.0, 'max' => null], 'venue' => ['min' => null, 'max' => 300.0]], $s['limits']);
        $this->assertSame('cards', $s['pay_default']);
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1, 'limits' => ['cards' => ['min' => '-5']]]]])
            ->assertSessionHasErrors('ordering.pickup.limits.cards.min');
        auth()->logout();

        // الافتراضية لوسيلة غير مختارة لا تُحفظ
        $this->enable(['pay' => ['venue'], 'pay_default' => 'cards']);
        $this->assertNull(MenuOrdering::settings($this->register->branch->fresh())['pickup']['pay_default']);

        // كما هي في المنيو: الترتيب، والحدود ونصها، والافتراضية، والشعارات
        $this->enable(['pay' => ['cards', 'venue'], 'pay_default' => 'venue', 'limits' => ['cards' => ['min' => '100']]]);
        $pay = $this->pay();
        $this->assertSame(['cards', 'venue'], array_column($pay, 'key'));
        $this->assertSame([100.0, null, "للطلبات من 100\u{00A0}⃁"], [$pay[0]['min'], $pay[0]['max'], $pay[0]['limit']]);
        $this->assertSame([false, true], array_column($pay, 'default'));
        $this->assertStringContainsString('images/pay/mada.png', $pay[0]['icons']);
        $this->get('/m/'.$this->register->branch->menu_token)->assertOk()->assertSee('لا توجد طريقة دفع متاحة لهذا المبلغ.');
    }

    public function test_limits_are_enforced_on_the_server_by_the_whole_order_amount(): void
    {
        // البطاقات من 100 ⃁، والدفع عند الاستلام حتى 50 ⃁
        $this->enable(['pay' => ['cards', 'venue'], 'limits' => ['cards' => ['min' => '100'], 'venue' => ['max' => '50']]]);
        $mp = app(MenuPayments::class);
        $branch = $this->register->branch->fresh();
        $this->assertSame(['venue'], array_column($mp->options($branch, 'pickup', amount: 30), 'key'));
        $this->assertSame(['cards'], array_column($mp->options($branch, 'pickup', amount: 120), 'key'));
        $this->assertSame([], $mp->options($branch, 'pickup', amount: 60));

        // 60 ⃁: لا البطاقة (أقل من 100) ولا عند الاستلام (أكثر من 50)
        $this->order(['pay' => 'cards'])->assertJsonValidationErrors('pay')->assertJsonFragment(['pay' => ['لا توجد طريقة دفع متاحة لهذا المبلغ. عدّل الطلب أو تواصل مع المطعم.']]);
        // 30 ⃁: البطاقة مرفوضة بسبب حدها، وعند الاستلام مقبول
        $this->order(['pay' => 'cards'], 1)->assertJsonValidationErrors('pay')->assertJsonFragment(['pay' => ["البطاقة أو Apple Pay متاحة للطلبات من 100\u{00A0}⃁. اختر طريقة أخرى."]]);
        $this->order([], 1)->assertCreated();
        $this->assertSame('pending', TableRequest::sole()->status);
        // 120 ⃁: البطاقة تُقبل ويُنتظر الدفع، وعند الاستلام مرفوض
        $this->order(['pay' => 'venue'], 4)->assertJsonValidationErrors('pay');
        $this->order(['pay' => 'cards'], 4)->assertCreated()->assertJsonPath('pay_url', fn ($u) => is_string($u) && $u !== '');
        $this->assertSame(MenuPayments::UNPAID, TableRequest::latest('id')->first()->status);
    }

    /** خارج الحدود (TAS-3443): المنيو يحمل كل الوسائل بحدودها فتظهر المعطّلة مع ما يضيفه العميل، والخادم يرفضها كما هو */
    public function test_menu_keeps_out_of_limit_methods_with_the_amount_left(): void
    {
        $this->enable(['pay' => ['cards', 'venue'], 'limits' => ['cards' => ['min' => '100', 'max' => '500']]]);
        $pay = collect($this->pay())->keyBy('key');
        $this->assertSame([100.0, 500.0], [$pay['cards']['min'], $pay['cards']['max']]);
        $html = $this->get(route('branch.menu', $this->register->branch->fresh()->menu_token))->assertOk()
            ->assertSee('أضف :x لتدفع ب:m (الحد الأدنى :min)')->assertSee('طلبك أعلى من الحد الأقصى للدفع ب:m (:max)')->assertSee('data-pay-off', false)->getContent();
        // القائمة تُرسم من كل الوسائل (لا من المناسبة للمبلغ فقط)
        $this->assertStringContainsString('all.map(o => { const off = payOff(o)', $html);
        $this->order(['pay' => 'cards'], 1)->assertJsonValidationErrors('pay');

        $this->followingRedirects()->get(route('branch.menu', $this->register->branch->fresh()->menu_token).'?lang=en')->assertOk()
            ->assertSee('Add :x to pay with :m (minimum :min)')->assertSee('Your order is above the :m maximum (:max)');
    }

    public function test_electronic_only_hides_cash_and_rejects_it(): void
    {
        $this->enable(['pay' => ['cards']]);
        $this->assertSame(['cards'], array_column($this->pay(), 'key'));
        $this->order(['pay' => 'venue'])->assertJsonValidationErrors('pay');
        $this->order([])->assertJsonValidationErrors('pay');
        $this->assertSame(0, TableRequest::count());
    }
}
