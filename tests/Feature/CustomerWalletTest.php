<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountLink;
use App\Models\LfeenPointTransaction;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Plan;
use App\Models\User;
use App\Platform\LfeenPoints;
use App\Platform\StoreProvisioner;
use App\Services\GiftCardService;
use App\Wallet\CustomerWallet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** «محفظتي» الموحدة (TAS-3369، المرحلة 1): بطاقة لكل متجر من دفاتره، والآن، والمكافآت الجاهزة، بلا أصفار ولا خدمات غير مفعّلة */
class CustomerWalletTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $a;

    private OnlineStore $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->a = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'shop-a', 'name' => 'متجر ألف', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $other = app(StoreProvisioner::class)->create(['store_name' => 'متجر باء', 'owner_name' => 'م', 'email' => 'b@x.test', 'password' => 'Secret123'], Plan::firstOrFail())->establishment;
        $branch = $other->branches()->first();
        $this->b = OnlineStore::create(['establishment_id' => $other->id, 'branch_id' => $branch->id, 'location_id' => $branch->locations()->first()->id,
            'slug' => 'shop-b', 'name' => 'متجر باء', 'is_active' => true, 'pickup' => true]);
    }

    private function signIn(): CustomerAccount
    {
        $code = $this->postJson(route('store.login.code', ['shop-a'], false), ['phone' => '0551112233'])->assertOk()->json('debug_code');
        $this->postJson(route('store.login.verify', ['shop-a'], false), ['phone' => '0551112233', 'code' => $code])->assertOk();
        $this->postJson(route('store.login.name', ['shop-a'], false), ['name' => 'سارة العتيبي', 'email' => 'sara@example.com'])->assertOk();
        $this->postJson(route('store.login.continue', ['shop-b'], false))->assertOk();

        return CustomerAccount::where('phone', '0551112233')->firstOrFail();
    }

    public function test_each_linked_store_has_its_own_card_with_only_what_it_enabled(): void
    {
        $account = $this->signIn();
        $estA = $this->owner->establishment->fresh();
        $estA->update(['settings' => array_merge($estA->settings ?? [], ['loyalty' => array_merge($estA->settings['loyalty'] ?? [], [
            'enabled' => true, 'point_value' => 0.1, 'min_redeem' => 100,
            'tiers' => [['key' => 'silver', 'name' => 'فضي', 'min' => 0], ['key' => 'gold', 'name' => 'ذهبي', 'min' => 1000]],
        ])])]);
        $partyA = Party::where('establishment_id', $estA->id)->where('phone', '0551112233')->firstOrFail();
        $partyA->update(['loyalty_points' => 250]);

        // قسيمة ترويجية سارية = مكافأة جاهزة، وطلب مفتوح = «الآن»
        $voucher = app(GiftCardService::class)->issuePromo($estA, null, ['amount' => 30, 'quantity' => 1, 'expires_on' => now()->addMonth()->toDateString()], $this->owner)->first();
        $voucher->update(['party_id' => $partyA->id]);
        OnlineOrder::create(['establishment_id' => $estA->id, 'online_store_id' => $this->a->id, 'branch_id' => $this->a->branch_id, 'location_id' => $this->a->location_id,
            'party_id' => $partyA->id, 'number' => 'W-7701', 'customer_name' => 'سارة', 'customer_phone' => '0551112233', 'fulfilment' => 'pickup', 'status' => 'ready', 'subtotal' => 50, 'total' => 50]);

        $wallet = CustomerWallet::for($account, $account->links()->with('establishment')->get());
        $cards = collect($wallet['cards'])->keyBy('establishment_id');
        $this->assertCount(2, $cards);

        $a = $cards[$estA->id];
        $this->assertSame([250, 25.0], [$a['points'], $a['points_value']]);
        $this->assertSame(['فضي', 'ذهبي'], [$a['tier']['name'], $a['tier']['next']]);
        $this->assertSame(1000.0, $a['tier']['remaining']);
        $this->assertNull($a['balance']); // القسيمة مكافأة لا رصيد
        $this->assertSame($this->a->url(), $a['store_url']);
        $this->assertSame($this->a->title(), $a['store']); // اسم المتجر الظاهر لا الاسم القانوني للمنشأة

        // متجر باء بلا ولاء ولا رصيد: لا نقاط ولا مستوى ولا أصفار
        $b = $cards[$this->b->establishment_id];
        $this->assertSame([null, null, null, null, null, []], [$b['points'], $b['points_value'], $b['tier'], $b['balance'], $b['credit'], $b['rewards']]);

        $this->assertSame(['W-7701'], array_column($wallet['now'], 'number'));
        $this->assertSame([['voucher', 30.0], ['points', 25.0]], array_map(fn ($r) => [$r['type'], $r['amount']], $wallet['rewards']));

        $this->get(route('customer.account'))->assertOk()->assertSee('id="wallet"', false)->assertSee('محفظتي')
            ->assertSee('data-now', false)->assertSee('W-7701')->assertSee('مكافآت جاهزة')->assertSee('نقاطك تكفي للاستبدال')
            ->assertSee('data-card="'.$estA->id.'"', false)->assertSee('data-card="'.$this->b->establishment_id.'"', false)
            ->assertSee('باقي 1,000.00 ر.س لمستوى ذهبي');

        // نقاط أقل من حد الاستبدال: لا مكافأة نقاط، ولا رصيد ينتقل لمتجر آخر
        $partyA->update(['loyalty_points' => 50]);
        $wallet = CustomerWallet::for($account, $account->links()->with('establishment')->get());
        $this->assertSame(['voucher'], array_column($wallet['rewards'], 'type'));
    }

    public function test_the_lfeen_card_shows_platform_points_only_when_lfeen_enables_the_program(): void
    {
        $account = $this->signIn();
        $account->update(['lfeen_points' => 300]);
        $links = fn () => $account->links()->with('establishment')->get();

        // معطّل (الافتراضي): لا بطاقة ولا مكافأة، ولو كان للحساب رصيد
        $this->assertNull(CustomerWallet::for($account, $links())['lfeen']);
        $this->get(route('customer.account'))->assertOk()->assertDontSee('data-lfeen-card', false);

        // مفعّل لمتجر ألف وحده: البطاقة برصيد الحساب الموحّد، ومكافأة جاهزة أولًا، وتنبيه بما ينتهي خلال 30 يومًا
        LfeenPoints::save(['enabled' => true, 'stores' => 'selected', 'store_ids' => [$this->owner->establishment_id], 'point_value' => 0.05, 'min_redeem' => 100]);
        $partyA = Party::where('establishment_id', $this->owner->establishment_id)->where('phone', '0551112233')->firstOrFail();
        LfeenPointTransaction::create(['customer_account_id' => $account->id, 'establishment_id' => $this->owner->establishment_id, 'party_id' => $partyA->id,
            'type' => 'earn', 'points' => 300, 'remaining' => 120, 'expires_on' => now()->addDays(10)->toDateString(), 'balance_after' => 300]);
        $wallet = CustomerWallet::for($account, $links());
        $lf = $wallet['lfeen'];
        $this->assertSame([300, 15.0, true, 1, 120], [$lf['points'], $lf['value'], $lf['can_redeem'], $lf['stores'], $lf['expiring']['points']]);
        $this->assertSame($this->a->title(), $lf['history'][0]['store']); // اسم المتجر الظاهر لا الاسم القانوني
        $this->assertSame(['lfeen_points', 15.0], [$wallet['rewards'][0]['type'], $wallet['rewards'][0]['amount']]);
        (new \ReflectionProperty(\App\Services\CustomerAccounts::class, 'memo'))->setValue(null, []); // الحساب محفوظ في ذاكرة ثابتة بين طلبات الاختبار
        $this->get(route('customer.account'))->assertOk()->assertSee('data-lfeen-card', false)->assertSee('نقاط لفين تكفي للاستبدال')->assertSee('+300')->assertSee('data-lfeen-expiring', false);

        // تحت الحد: البطاقة بلا مكافأة
        $account->update(['lfeen_points' => 40]);
        $wallet = CustomerWallet::for($account, $links());
        $this->assertFalse($wallet['lfeen']['can_redeem']);
        $this->assertNotContains('lfeen_points', array_column($wallet['rewards'], 'type'));

        // لا رصيد ولا متجر مشارك مرتبط: لا بطاقة
        LfeenPoints::save(['store_ids' => [$this->b->establishment_id + 1000]]);
        $account->update(['lfeen_points' => 0]);
        $this->assertNull(CustomerWallet::for($account, $links())['lfeen']);
    }

    public function test_the_store_balance_page_shows_this_store_only_and_hides_what_it_did_not_enable(): void
    {
        $this->get(route('store.balance', ['shop-a'], false))->assertRedirect();
        $this->signIn();

        // بلا ولاء ولا رصيد: صفحة فارغة برابط التسوق، والقائمة فيها «رصيدي ومكافآتي»
        $this->get(route('store.balance', ['shop-a'], false))->assertOk()->assertSee('data-empty', false)->assertSee('رصيدي ومكافآتي')
            ->assertDontSee('data-points', false)->assertDontSee('data-moves', false)->assertSee('الشروط والسياسات');

        $est = $this->owner->establishment->fresh();
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => array_merge($est->settings['loyalty'] ?? [], ['enabled' => true, 'point_value' => 0.1, 'min_redeem' => 100])])]);
        $party = Party::where('establishment_id', $est->id)->where('phone', '0551112233')->firstOrFail();
        app(\App\Services\Loyalty::class)->adjust($party, 250, 'ترحيب', $this->owner);

        $this->get(route('store.balance', ['shop-a'], false))->assertOk()->assertDontSee('data-empty', false)
            ->assertSee('data-points', false)->assertSee('250')->assertSee('تساوي 25.00', false)
            ->assertSee('data-rewards', false)->assertSee('نقاطك تكفي للاستبدال')
            ->assertSee('data-moves', false)->assertSee('تعديل يدوي')->assertSee('+250');

        // نقاط متجر ألف لا تظهر في متجر باء
        $this->get(route('store.balance', ['shop-b'], false))->assertOk()->assertSee('data-empty', false)->assertDontSee('data-points', false);
    }

    public function test_the_wallet_hides_when_no_store_is_linked_and_skips_a_store_whose_customer_was_removed(): void
    {
        $account = $this->signIn();
        Party::where('establishment_id', $this->b->establishment_id)->where('phone', '0551112233')->firstOrFail()->forceDelete();
        $this->assertSame([$this->a->establishment_id], array_column(CustomerWallet::for($account, $account->links()->with('establishment')->get())['cards'], 'establishment_id'));

        CustomerAccountLink::where('customer_account_id', $account->id)->delete();
        $this->get(route('customer.account'))->assertOk()->assertDontSee('id="wallet"', false);
    }
}
