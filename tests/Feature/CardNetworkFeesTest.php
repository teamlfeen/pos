<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\InvoicePayment;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\Client as LfeenClient;
use App\Services\RegisterSessionService;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** TAS-3933: شبكة البطاقة (مدى، فيزا، ماستركارد) في كل دفعة إلكترونية ولو دُفعت بـ Apple Pay، ورسوم كل شبكة بنسبتها */
class CardNetworkFeesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'net-shop', 'name' => 'متجر الشبكات', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    /** طلب بمبلغ 200 يُدفع ببطاقة في محاكي HyperPay */
    private function pending(): OnlinePayment
    {
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'card',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk();

        return OnlinePayment::where('online_order_id', $order->id)->sole();
    }

    private function payCard(string $number): OnlinePayment
    {
        $p = $this->pending();
        $order = $p->order;
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => $number, 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]));

        return $p->fresh();
    }

    public function test_network_comes_from_the_brand_or_from_the_card_bin_under_apple_pay(): void
    {
        $mada = HyperPay::madaBins()[0];
        $this->assertSame('mada', StorePayments::network('MADA', null));
        $this->assertSame('visa', StorePayments::network('VISA', $mada), 'العلامة التي عالجتها البوابة أولًا');
        $this->assertSame('mada', StorePayments::network('APPLEPAY', $mada.'12'), 'بطاقة مدى (تبدأ بـ 4 أو 5) قبل فيزا وماستركارد');
        $this->assertSame('visa', StorePayments::network('APPLEPAY', '411111'));
        $this->assertSame('master', StorePayments::network('APPLEPAY', '510510'));
        $this->assertSame('master', StorePayments::network('APPLEPAY', '222100'));
        $this->assertSame('amex', StorePayments::network('APPLEPAY', '371449'));
        $this->assertNull(StorePayments::network('APPLEPAY', null));
        $this->assertNull(StorePayments::network('APPLEPAY', '6011'));

        $this->assertSame('Apple Pay (مدى)', StorePayments::labelFor('hyperpay', 'APPLEPAY', 'mada'));
        $this->assertSame('Apple Pay', StorePayments::labelFor('hyperpay', 'APPLEPAY', null), 'دفعة قديمة بلا BIN');
        $this->assertSame('فيزا', StorePayments::labelFor('hyperpay', 'VISA', null), 'دفعة قديمة: الشبكة من العلامة');
        $this->assertSame('ماستركارد', StorePayments::labelFor('hyperpay', 'MASTER', 'master'));
        $this->assertSame('البطاقات البنكية', StorePayments::labelFor('hyperpay', null, null));
        app()->setLocale('en');
        $this->assertSame('Apple Pay (mada)', StorePayments::labelFor('hyperpay', 'APPLEPAY', 'mada'));
        $this->assertSame('Mastercard', StorePayments::labelFor('hyperpay', 'MASTER', null));
    }

    public function test_mada_and_visa_payments_keep_their_network_and_pay_their_own_rate(): void
    {
        // بلا نسبة لمدى: كل البطاقات 2.5% + 1
        $visa = $this->payCard('4111 1111 1111 1111');
        $this->assertSame(['paid', 'VISA', 'visa', '411111'], [$visa->status, $visa->brand, $visa->card_network, $visa->card_bin]);
        $this->assertEquals(6.0, (float) $visa->fee);

        PlatformSetting::put('store_payments', ['mada_fee_percent' => 1.5, 'mada_fee_fixed' => 0.5] + PlatformSetting::get('store_payments'));
        $mada = $this->payCard('4464 0400 0000 0007');
        $this->assertSame(['MADA', 'mada', '446404'], [$mada->brand, $mada->card_network, $mada->card_bin]);
        $this->assertEquals(3.5, (float) $mada->fee, '200 × 1.5% + 0.5');
        $visa2 = $this->payCard('4111 1111 1111 1111');
        $this->assertEquals(6.0, (float) $visa2->fee, 'فيزا تبقى بنسبة البطاقات');

        $this->assertSame(-3.5, (float) StoreWalletEntry::where('online_payment_id', $mada->id)->where('kind', 'fee')->value('amount'));
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()
            ->assertSee('الرسوم: مدى 1.5% + 0.5 ر.س للعملية، وفيزا وماستركارد 2.5% + 1 ر.س للعملية، والتقسيط 7%')
            ->assertSee('مدى •••• 0007')->assertSee('1.5% + 0.5 ر.س للعملية')->assertSee('فيزا •••• 1111')->assertDontSee('(MADA)');
    }

    public function test_apple_pay_with_a_mada_card_is_shown_and_charged_as_mada(): void
    {
        PlatformSetting::put('store_payments', ['mada_fee_percent' => 1.75, 'mada_fee_fixed' => 1] + PlatformSetting::get('store_payments'));
        $p = $this->pending();
        $p = app(StorePayments::class)->completeCard($p, ['id' => 'G1', 'amount' => '200.00', 'currency' => 'SAR', 'merchantTransactionId' => $p->merchant_reference, 'paymentBrand' => 'APPLEPAY',
            'result' => ['code' => '000.000.000'], 'card' => ['bin' => '446404', 'last4Digits' => '0448']]);
        $this->assertSame(['paid', 'mada', '446404'], [$p->status, $p->card_network, $p->card_bin]);
        $this->assertEquals(4.5, (float) $p->fee, '200 × 1.75% + 1');
        $this->assertSame('Apple Pay (مدى)', $p->methodLabel());
        $this->assertSame('Apple Pay (مدى)', StorePayments::label($p), 'النص العربي في المراجع');
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()->assertSee('Apple Pay (مدى) •••• 0448')->assertSee('1.75% + 1 ر.س للعملية');

        // ردّ بلا BIN: تبقى Apple Pay بلا شبكة وتُحسب بنسبة البطاقات (البديل الاحتياطي)
        $q = $this->pending();
        $q = app(StorePayments::class)->completeCard($q, ['id' => 'G2', 'amount' => '200.00', 'currency' => 'SAR', 'merchantTransactionId' => $q->merchant_reference, 'paymentBrand' => 'APPLEPAY', 'result' => ['code' => '000.000.000']]);
        $this->assertSame([null, 6.0, 'Apple Pay'], [$q->card_network, (float) $q->fee, $q->methodLabel()]);
    }

    public function test_platform_admin_sets_the_mada_rate_and_empty_means_the_card_rate(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $base = ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 3, 'payout_weekday' => 0];
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base + ['mada_fee_percent' => 1.2, 'mada_fee_fixed' => 0.75])->assertSessionHasNoErrors();
        $this->assertSame([1.2, 0.75], [StorePayments::platform()['mada_fee_percent'], StorePayments::platform()['mada_fee_fixed']]);
        $this->assertSame('1.2% + 0.75 ر.س للعملية', StorePayments::feeLabel('mada'));
        $this->assertSame('2.5% + 1 ر.س للعملية', StorePayments::feeLabel('card'));
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('name="mada_fee_percent"', false)->assertSee('مدى 1.2%');

        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base + ['mada_fee_percent' => '', 'mada_fee_fixed' => ''])->assertSessionHasNoErrors();
        $this->assertNull(StorePayments::platform()['mada_fee_percent']);
        $this->assertSame([2.5, 1.0], StorePayments::cardRate('mada'));
        $this->assertSame('البطاقات 2.5% + 1 ر.س للعملية، والتقسيط 7%', StorePayments::feeSummary());
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base + ['mada_fee_percent' => 25])->assertSessionHasErrors('mada_fee_percent');

        // النسب الثلاث بثلاث خانات (step 0.001)
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), ['card_fee_percent' => 2.875] + $base)->assertSessionHasNoErrors();
        $this->assertSame('البطاقات 2.875% + 1 ر.س للعملية، والتقسيط 7%', StorePayments::feeSummary());
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('step="0.001"', false)->assertSee('value="2.875"', false);
    }

    public function test_hassans_rates_with_a_fixed_bnpl_fee_and_vat_added_like_the_bank(): void
    {
        // نسب حسن (25/12 12:39): مدى 1%، وفيزا وماستركارد 2.5% + 1 ر.س، والتقسيط 6.99% + 1.5 ر.س، وكلها تُضاف إليها الضريبة
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'mada_fee_percent' => 1, 'mada_fee_fixed' => 0,
            'bnpl_fee_percent' => 6.99, 'bnpl_fee_fixed' => 1.5, 'fee_vat' => '1', 'vat_rate' => 15, 'hold_days' => 3, 'payout_weekday' => 0])->assertSessionHasNoErrors();

        // كشف البنك الأهلي لدفعة Cookie Me ‏131 مدى: 1.31 + ضريبة 0.20 = 1.51
        $this->assertSame(['fee' => 1.31, 'vat' => 0.2, 'total' => 1.51], StorePayments::feeParts('hyperpay', 131, 'mada'));
        $this->assertSame(['fee' => 6.0, 'vat' => 0.9, 'total' => 6.9], StorePayments::feeParts('hyperpay', 200, 'visa'));
        $this->assertSame(6.9, StorePayments::feeFor('hyperpay', 200, 'master'));
        $this->assertSame(['fee' => 15.48, 'vat' => 2.32, 'total' => 17.8], StorePayments::feeParts('tabby', 200));
        $this->assertSame(17.8, StorePayments::feeFor('tamara', 200));
        $this->assertSame('1% للعملية + ضريبة 15%', StorePayments::cardRateLabel('mada'));
        $this->assertSame('6.99% + 1.5 ر.س للعملية + ضريبة 15%', StorePayments::feeLabel('tabby'));
        $this->assertSame('مدى 1% للعملية، وفيزا وماستركارد 2.5% + 1 ر.س للعملية، والتقسيط 6.99% + 1.5 ر.س، وتُضاف إليها ضريبة القيمة المضافة 15%', StorePayments::feeSummary());

        // الدفعة تحفظ المخصوم شاملًا ضريبته وجزء الضريبة، والمحفظة تعرض الاثنين
        $mada = $this->payCard('4464 0400 0000 0007');
        $this->assertSame(['mada', '2.30', '0.30'], [$mada->card_network, $mada->fee, $mada->fee_vat]);
        $this->assertSame(-2.3, (float) StoreWalletEntry::where('online_payment_id', $mada->id)->where('kind', 'fee')->value('amount'));
        $visa = $this->payCard('4111 1111 1111 1111');
        $this->assertSame(['visa', '6.90', '0.90'], [$visa->card_network, $visa->fee, $visa->fee_vat]);
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()
            ->assertSee('1% للعملية + ضريبة 15% · الرسم 2.00 + الضريبة 0.30')->assertSee('2.5% + 1 ر.س للعملية + ضريبة 15% · الرسم 6.00 + الضريبة 0.90');

        // شاشة الإعداد: جدول الرسوم بمثال دفعة 100 ر.س وخيار الضريبة
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-fee-table', false)->assertSee('name="bnpl_fee_fixed"', false)->assertSee('name="fee_vat" value="1" class="mt-0.5" checked', false)
            ->assertSee('1.00 + ضريبة 0.15')->assertSee('3.50 + ضريبة 0.53')->assertSee('8.49 + ضريبة 1.27');

        // إيقاف الضريبة يعيد الرسوم بلا ضريبة
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 6.99, 'bnpl_fee_fixed' => 1.5, 'vat_rate' => 15, 'hold_days' => 3, 'payout_weekday' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['fee' => 6.0, 'vat' => 0.0, 'total' => 6.0], StorePayments::feeParts('hyperpay', 200, 'visa'));
    }

    public function test_shift_and_sales_by_payment_break_online_payments_down_by_card_type(): void
    {
        $online = FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'wallet', 'name' => 'محفظة مدفوعات المتجر الإلكتروني', 'system_key' => 'store_wallet', 'is_active' => true, 'all_branches' => true]);
        $metas = [['provider' => 'hyperpay', 'brand' => 'APPLEPAY', 'network' => 'mada', 'last4' => '0448'], ['provider' => 'hyperpay', 'brand' => 'APPLEPAY', 'network' => 'mada'], ['provider' => 'hyperpay', 'brand' => 'VISA', 'network' => 'visa']];
        $totals = [];
        foreach ($metas as $i => $meta) {
            $total = (float) $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->json('data.total');
            $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', ['cash_register_id' => $this->register->id, 'client_uuid' => (string) Str::uuid(),
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'transfer', 'amount' => $total, 'financial_account_id' => $online->id, 'reference' => 'SBP'.$i]]])->assertCreated();
            InvoicePayment::latest('id')->first()->update(['meta' => ['channel' => 'link'] + $meta]);
            $totals[] = $total;
        }

        $session = $this->register->openSession;
        $cards = collect(app(RegisterSessionService::class)->summary($session)['online_cards'])->keyBy('label');
        $this->assertSame(2, $cards['Apple Pay (مدى)']['count']);
        $this->assertEqualsWithDelta($totals[0] + $totals[1], $cards['Apple Pay (مدى)']['net'], 0.01);
        $this->assertSame(1, $cards['فيزا']['count']);
        $this->actingAs($this->owner)->get(route('sessions.show', $session))->assertOk()->assertSeeInOrder(['دفع إلكتروني', 'Apple Pay (مدى) (2)', 'فيزا (1)']);
        $this->actingAs($this->owner)->get(route('sessions.report', $session))->assertOk()->assertSee('Apple Pay (مدى) (2)');
        $this->actingAs($this->owner)->get(route('reports.show', ['key' => 'sales-by-payment']))->assertOk()
            ->assertSee('Apple Pay (مدى) · محفظة مدفوعات المتجر الإلكتروني')->assertSee('فيزا · محفظة مدفوعات المتجر الإلكتروني');
    }

    public function test_lfeen_payments_apple_pay_with_mada_is_saved_and_old_payments_are_backfilled(): void
    {
        $p = $this->pending();
        $p->update(['gateway_id' => 'pi_T3933', 'status' => 'paid', 'paid_at' => now(), 'brand' => 'APPLEPAY', 'last4' => '0448', 'fee' => 6]);
        $total = (float) $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->json('data.total');
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', ['cash_register_id' => $this->register->id, 'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => $total]]])->assertCreated();
        $ip = InvoicePayment::latest('id')->first();
        $ip->update(['method' => 'transfer', 'meta' => ['channel' => 'link', 'provider' => 'hyperpay', 'brand' => 'APPLEPAY', 'last4' => '0448', 'online_payment_id' => $p->id]]);
        // ردّ لفين كما على الإنتاج لدفعات Cookie Me: العلامة MADA والمحفظة apple_pay
        $this->mock(LfeenClient::class)->shouldReceive('get')->with('payment_intents/pi_T3933')->andReturn(['status' => 'succeeded', 'amount' => 20000, 'currency' => 'SAR',
            'merchant_reference' => $p->merchant_reference, 'payment_method_details' => ['type' => 'card', 'brand' => 'MADA', 'last4' => '0448', 'wallet' => 'apple_pay']]);
        $fields = app(\App\Payments\LfeenPayments\Payments::class)->status($p)['fields'];
        $this->assertSame(['APPLEPAY', 'mada'], [$fields['brand'], $fields['card_network']]);

        $this->artisan('payments:card-networks', ['--dry' => true])->expectsOutputToContain('→ mada')->assertSuccessful();
        $this->assertNull($p->fresh()->card_network);
        $this->artisan('payments:card-networks')->expectsOutputToContain('updated 1')->assertSuccessful();
        $this->assertSame(['mada', 6.0], [$p->fresh()->card_network, (float) $p->fresh()->fee], 'الرسوم المخصومة سابقًا لا تتغير');
        $this->assertSame('mada', $ip->fresh()->meta['network']);
        $this->assertStringContainsString('Apple Pay (مدى) •••• 0448', $ip->fresh()->methodLabel([]));
    }
}
