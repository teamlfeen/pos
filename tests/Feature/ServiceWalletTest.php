<?php

namespace Tests\Feature;

use App\Models\AddonSubscription;
use App\Models\JournalEntry;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\ServiceWallet;
use App\Models\ServiceWalletEntry;
use App\Models\StoreWalletEntry;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\RenewalResult;
use App\Notifications\ServiceBalanceLow;
use App\Payments\Billing;
use App\Platform\InsufficientBalance;
use App\Platform\ServiceBalance;
use App\Shipping\PlatformTorod;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Tests\TestCase;

/** رصيد الخدمات (TAS-3762): الشحن، والدفع منه بالترتيب، والتجديد التلقائي، والرصيد غير الكافي، والاسترداد، والبوالص، والقيود */
class ServiceWalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token',
            'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD', 'applepay' => 'ENT-APPLE'],
            'hyperpay.recurring_entities' => ['mada' => null, 'card' => 'ENT-CARD-MIT'],
        ]);
        Notification::fake();
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'POST' && str_starts_with($path, '/v1/registrations/') => Http::response(['id' => 'PAY-R1', 'result' => ['code' => '000.100.110'], 'card' => ['last4Digits' => '1111'], 'amount' => $r['amount'], 'currency' => 'SAR', 'merchantTransactionId' => $r['merchantTransactionId']]),
                default => Http::response([], 404),
            };
        });
    }

    private function owner(): User
    {
        return User::where('email', 'trial@lfeen.test')->first();
    }

    private function estId(): int
    {
        return $this->owner()->establishment_id;
    }

    private function pid(): string
    {
        return $this->owner()->establishment->public_id;
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->first();
    }

    /** إضافة مدفوعة بسعر شهري */
    private function paidAddon(string $key = 'hr', float $price = 49): void
    {
        $this->actingAs($this->admin(), 'platform')->put('/admin/addons', ['prices' => [$key => ['monthly' => $price, 'yearly' => $price * 10]]])->assertSessionHas('status');
        Once::flush();
    }

    private function storeAvailable(float $amount): void
    {
        StoreWalletEntry::create(['establishment_id' => $this->estId(), 'kind' => 'payment', 'amount' => $amount, 'available_at' => now()->subDay(), 'description' => 'دفعة']);
    }

    private function card(): PaymentCard
    {
        return PaymentCard::create(['establishment_id' => $this->estId(), 'registration_id' => 'REG-1', 'method' => 'card', 'brand' => 'VISA', 'last4' => '1111', 'expiry_month' => 12, 'expiry_year' => (int) now()->addYears(2)->format('Y')]);
    }

    public function test_card_topup_adds_to_the_balance_once_with_its_invoice_and_ledger_entry(): void
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'wallet', 'wallet_amount' => 200, 'cycle' => 'once', 'method' => 'card'])->assertSessionHasNoErrors();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame('wallet', $p->purpose);
        $this->assertEquals(200, (float) $p->amount);

        $ok = ['id' => 'PAY-1', 'paymentBrand' => 'VISA', 'amount' => '200.00', 'currency' => 'SAR', 'merchantTransactionId' => $p->merchant_reference, 'result' => ['code' => '000.100.110'], 'card' => ['last4Digits' => '1111']];
        app(Billing::class)->complete($p, $ok);
        app(Billing::class)->complete($p->fresh(), $ok); // مرة واحدة
        $this->assertEquals(200, ServiceBalance::balance($this->estId()));
        $entry = ServiceWalletEntry::sole();
        $this->assertSame(['topup', 'card'], [$entry->type, $entry->source]);
        $this->assertSame($p->id, $entry->online_payment_id);

        $je = JournalEntry::where('source_type', 'service_wallet_entry')->where('source_id', $entry->id)->sole();
        $this->assertEqualsWithDelta(200, (float) $je->total, 0.01);
        $this->assertEqualsWithDelta(200, (float) $je->lines()->sum('debit'), 0.01);

        $this->get('/settings/service-wallet')->assertOk()->assertSee('data-balance="200"', false)->assertSee('شحن')->assertSee('الفاتورة')
            // لا تجديد تلقائي قريب: «—» لا 0.00 مع «خلال 3 أيام»
            ->assertSee('data-upcoming="0"', false)->assertSee(__('لا تجديد تلقائي خلال :n أيام', ['n' => \App\Platform\Reminders::DAYS_BEFORE]));
        $this->get("/settings/subscription/invoices/{$p->public_id}")->assertOk()->assertSee('شحن رصيد الخدمات');
    }

    public function test_topup_amount_limits_apply(): void
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'wallet', 'wallet_amount' => 5, 'cycle' => 'once', 'method' => 'card'])->assertSessionHasErrors('wallet_amount');
        $this->assertSame(0, OnlinePayment::count());
    }

    public function test_paying_an_addon_from_the_balance_activates_it_at_once(): void
    {
        $this->paidAddon();
        ServiceBalance::adjust($this->estId(), 100, 'منحة', 'المنصة');
        $this->actingAs($this->owner())->get('/settings/addons')->assertOk();
        $this->post('/settings/subscription/pay-wallet', ['purpose' => 'addon', 'addon' => 'hr', 'cycle' => 'monthly'])->assertRedirect();

        $p = OnlinePayment::latest('id')->first();
        $this->assertSame(['wallet', 'paid', 'addon'], [$p->method, $p->status, $p->purpose]);
        $this->assertEquals(51, ServiceBalance::balance($this->estId()));
        $this->assertTrue(Addons::subscribed($this->owner()->establishment, 'hr'));
        $this->assertTrue(AddonSubscription::where('establishment_id', $this->estId())->where('addon_key', 'hr')->sole()->auto_renew);
        $this->assertSame('addon', ServiceWalletEntry::where('amount', '<', 0)->sole()->type);
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('تم الدفع بنجاح')->assertSee('رصيد الخدمات');
    }

    public function test_insufficient_balance_is_refused_without_any_change(): void
    {
        $this->paidAddon();
        ServiceBalance::adjust($this->estId(), 10, 'منحة', 'المنصة');
        $this->actingAs($this->owner())->from('/settings/addons')->post('/settings/subscription/pay-wallet', ['purpose' => 'addon', 'addon' => 'hr', 'cycle' => 'monthly'])
            ->assertRedirect('/settings/addons')->assertSessionHas('error', fn ($m) => str_contains($m, 'الرصيد غير كافٍ') && str_contains($m, '39.00'));
        $this->assertEquals(10, ServiceBalance::balance($this->estId()));
        $this->assertSame(0, OnlinePayment::where('method', 'wallet')->count());
        $this->assertFalse(Addons::subscribed($this->owner()->establishment, 'hr'));
    }

    public function test_spending_takes_the_balance_then_the_payments_wallet_in_order(): void
    {
        ServiceBalance::adjust($this->estId(), 50, 'منحة', 'المنصة');
        $this->storeAvailable(200);
        ServiceBalance::spend($this->estId(), 'service', 150, ['note' => 'خدمة']);
        $this->assertEquals(0, ServiceBalance::balance($this->estId()));
        $this->assertEquals(-100, (float) StoreWalletEntry::where('kind', 'services')->sole()->amount);
        $this->assertEquals(100, ServiceBalance::storeAvailable($this->estId()));
        $this->assertSame(['adjust', 'transfer', 'service'], ServiceWalletEntry::orderBy('id')->pluck('type')->all());

        // بلا محفظة المدفوعات: النقص مرفوض
        ServiceWallet::where('establishment_id', $this->estId())->update(['use_store_wallet' => false]);
        $this->expectException(InsufficientBalance::class);
        ServiceBalance::spend($this->estId(), 'service', 20);
    }

    public function test_auto_renewal_is_paid_from_the_balance_before_the_card(): void
    {
        $this->card();
        $sub = Subscription::where('establishment_id', $this->estId())->first();
        $sub->update(['status' => 'active', 'auto_renew' => true, 'cycle' => 'monthly', 'plan_id' => Plan::current()->id, 'ends_at' => now()->addHours(6), 'renew_attempts' => 0]);
        ServiceBalance::adjust($this->estId(), 1000, 'منحة', 'المنصة');

        $this->artisan('billing:renew')->assertSuccessful();
        $renewal = OnlinePayment::where('recurring', true)->sole();
        $this->assertSame(['wallet', 'paid', 'renewal'], [$renewal->method, $renewal->status, $renewal->source]);
        $this->assertEquals(1000 - (float) $renewal->amount, ServiceBalance::balance($this->estId()));
        $this->assertTrue($sub->fresh()->ends_at->gt(now()->addDays(20)));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/'));
        Notification::assertSentTo($this->owner(), RenewalResult::class, fn ($n) => $n->kind === 'renewed' && str_contains($n->body(), 'رصيد الخدمات'));
    }

    public function test_auto_renewal_falls_back_to_the_card_when_the_balance_is_short(): void
    {
        $this->card();
        $sub = Subscription::where('establishment_id', $this->estId())->first();
        $sub->update(['status' => 'active', 'auto_renew' => true, 'cycle' => 'monthly', 'plan_id' => Plan::current()->id, 'ends_at' => now()->addHours(6), 'renew_attempts' => 0]);
        ServiceBalance::adjust($this->estId(), 5, 'منحة', 'المنصة');

        $this->artisan('billing:renew')->assertSuccessful();
        $renewal = OnlinePayment::where('recurring', true)->sole();
        $this->assertSame(['card', 'paid'], [$renewal->method, $renewal->status]);
        $this->assertEquals(5, ServiceBalance::balance($this->estId()));
    }

    public function test_the_platform_refunds_a_charge_partly_and_never_more_than_it(): void
    {
        ServiceBalance::adjust($this->estId(), 100, 'منحة', 'المنصة');
        $charge = ServiceBalance::spend($this->estId(), 'addon', 60, ['note' => 'إضافة']);
        $admin = $this->actingAs($this->admin(), 'platform');
        $admin->get('/admin/service-wallets')->assertOk()->assertSee('مجموع الأرصدة');
        $admin->get("/admin/service-wallets/{$this->pid()}")->assertOk()->assertSee('data-refund-form', false);

        $admin->post("/admin/service-wallets/{$this->pid()}/entries/{$charge->id}/refund", ['amount' => 40, 'note' => 'إلغاء'])->assertSessionHas('status');
        $admin->post("/admin/service-wallets/{$this->pid()}/entries/{$charge->id}/refund", ['amount' => 30, 'note' => 'إلغاء'])->assertSessionHasErrors('amount');
        $this->assertEquals(80, ServiceBalance::balance($this->estId()));
        $this->assertEquals(40, (float) $charge->fresh()->refunded);
        $this->assertSame($charge->id, ServiceWalletEntry::where('type', 'refund')->sole()->refund_of_id);
    }

    public function test_the_platform_records_a_bank_topup_and_a_reasoned_adjustment(): void
    {
        $admin = $this->actingAs($this->admin(), 'platform');
        $admin->post("/admin/service-wallets/{$this->pid()}/adjust", ['kind' => 'bank', 'amount' => 300, 'reference' => 'TRX-77', 'note' => 'تحويل بنكي'])->assertSessionHas('status');
        $admin->post("/admin/service-wallets/{$this->pid()}/adjust", ['kind' => 'bank', 'amount' => -5, 'reference' => 'X', 'note' => 'خطأ'])->assertSessionHasErrors('amount');
        $admin->post("/admin/service-wallets/{$this->pid()}/adjust", ['kind' => 'adjust', 'amount' => -20, 'note' => 'تصحيح'])->assertSessionHas('status');
        $this->assertEquals(280, ServiceBalance::balance($this->estId()));
        $this->assertSame(['bank', 'TRX-77'], [ServiceWalletEntry::where('type', 'topup')->sole()->source, ServiceWalletEntry::where('type', 'topup')->sole()->reference]);
    }

    public function test_owner_transfers_from_the_payments_wallet_and_sets_the_renewal_method(): void
    {
        $this->storeAvailable(120);
        $this->actingAs($this->owner())->post('/settings/service-wallet/transfer', ['amount' => 500])->assertSessionHasErrors('amount');
        $this->post('/settings/service-wallet/transfer', ['amount' => 70])->assertSessionHas('status');
        $this->assertEquals(70, ServiceBalance::balance($this->estId()));
        $this->assertEquals(50, ServiceBalance::storeAvailable($this->estId()));

        // البطاقة طريقةً أو الشحن التلقائي يحتاجان بطاقة محفوظة
        $this->post('/settings/service-wallet/settings', ['renew_source' => 'card', 'low_alert' => 50])->assertSessionHasErrors('renew_source');
        $this->post('/settings/service-wallet/settings', ['renew_source' => 'wallet', 'low_alert' => 50, 'auto_topup' => 1, 'auto_topup_below' => 30, 'auto_topup_amount' => 200])->assertSessionHasErrors('auto_topup');
        $this->card();
        $this->post('/settings/service-wallet/settings', ['renew_source' => 'card', 'use_store_wallet' => 0, 'low_alert' => 80, 'auto_topup' => 1, 'auto_topup_below' => 30, 'auto_topup_amount' => 200])->assertSessionHas('status');
        $w = ServiceBalance::wallet($this->estId());
        $this->assertSame(['card', false, true], [$w->renew_source, $w->use_store_wallet, $w->auto_topup]);

        // موظف بلا ملكية لا يحوّل
        $staff = User::where('establishment_id', $this->estId())->where('role', '!=', 'owner')->first();
        if ($staff) {
            $this->actingAs($staff)->post('/settings/service-wallet/transfer', ['amount' => 10])->assertForbidden();
        }
    }

    public function test_auto_topup_charges_the_card_under_the_threshold_and_low_balance_alerts_once(): void
    {
        $this->card();
        ServiceBalance::adjust($this->estId(), 20, 'منحة', 'المنصة');
        ServiceWallet::where('establishment_id', $this->estId())->update(['auto_topup' => true, 'auto_topup_below' => 50, 'auto_topup_amount' => 200]);
        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertEquals(220, ServiceBalance::balance($this->estId()));
        $this->assertSame('wallet', OnlinePayment::where('recurring', true)->sole()->purpose);

        ServiceWallet::where('establishment_id', $this->estId())->update(['auto_topup' => false, 'low_alert' => 500]);
        $this->artisan('billing:renew');
        $this->artisan('billing:renew');
        Notification::assertSentToTimes($this->owner(), ServiceBalanceLow::class, 1);
    }

    public function test_shipment_cost_comes_from_the_balance_first_and_a_void_returns_it_to_its_sources(): void
    {
        ServiceBalance::adjust($this->estId(), 30, 'منحة', 'المنصة');
        $est = $this->estId();
        $register = \App\Models\CashRegister::whereHas('branch', fn ($b) => $b->where('establishment_id', $est))->firstOrFail();
        $store = \App\Models\OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'stock_source' => 'location',
            'slug' => 'wallet-shop', 'name' => 'متجر الرصيد', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'require_login' => false]);
        $order = OnlineOrder::create(['establishment_id' => $est, 'online_store_id' => $store->id, 'branch_id' => $store->branch_id, 'location_id' => $store->location_id,
            'number' => 'WEB-1', 'customer_name' => 'عميل', 'customer_phone' => '0501112233', 'fulfilment' => 'delivery', 'status' => 'new', 'subtotal' => 80, 'total' => 80]);
        $order->forceFill(['carrier_service' => 'SMSA', 'awb' => 'AWB1']);

        PlatformTorod::charge($order, 50);
        $this->assertEquals(0, ServiceBalance::balance($this->estId()));
        $this->assertEquals(-20, (float) StoreWalletEntry::where('online_order_id', $order->id)->where('kind', 'shipping')->sole()->amount);
        $this->assertEquals(-30, (float) ServiceWalletEntry::where('type', 'shipment')->sole()->amount);

        PlatformTorod::refund($order);
        $this->assertEquals(30, ServiceBalance::balance($this->estId()));
        $this->assertEquals(0, (float) StoreWalletEntry::where('online_order_id', $order->id)->sum('amount'));
    }

    public function test_the_pay_dialogs_offer_paying_from_the_balance(): void
    {
        ServiceBalance::adjust($this->estId(), 100, 'منحة', 'المنصة');
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()->assertSee('data-pay-wallet', false)->assertSee('ادفع من الرصيد');
        $this->get('/settings/service-wallet')->assertOk()->assertSee('طريقة التجديد التلقائي')->assertSee('data-step="wallet"', false)->assertDontSee('data-pay-wallet', false);
    }

    public function test_paying_from_the_balance_stays_offered_when_card_payment_is_off(): void
    {
        // حالة المراجع على try-pos: بوابة البطاقات غير مفعّلة والرصيد 200 والشهري 150
        config(['hyperpay.billing_online' => false]);
        $this->paidAddon();
        $this->assertSame([], app(\App\Payments\Billing::class)->methods());
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()->assertDontSee('data-pay-wallet', false)->assertSee('data-pay-off', false);

        ServiceBalance::adjust($this->estId(), 200, 'منحة', 'المنصة');
        $this->get('/settings/subscription')->assertOk()->assertSee('data-pay-wallet', false)->assertSee('data-pay-off', false)->assertDontSee('data-pay-now', false)->assertDontSee('data-methods', false);
        $this->get('/settings/message-credits')->assertOk()->assertSee('data-topup', false)->assertSee('data-pay-wallet', false);
        $this->get('/settings/addons')->assertOk()->assertSee('data-buy', false)->assertSee('data-pay-wallet', false);

        $this->post('/settings/subscription/pay-wallet', ['purpose' => 'addon', 'addon' => 'hr', 'cycle' => 'monthly'])->assertRedirect();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame(['wallet', 'paid', 'addon'], [$p->method, $p->status, $p->purpose]);
        $this->assertTrue(Addons::subscribed($this->owner()->establishment, 'hr'));
    }

    public function test_the_marketer_code_field_is_optional_in_the_renewal_dialog(): void
    {
        $html = $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()->getContent();
        if (str_contains($html, 'id="marketer_code"')) {
            $this->assertDoesNotMatchRegularExpression('/id="marketer_code"[^>]*\srequired/', $html);
        }
        $this->post(route('subscription.marketer'), ['marketer_code' => ''])->assertSessionHasErrors('marketer_code');
    }
}
