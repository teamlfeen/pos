<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProviderSettlement;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Payments\BnplSimulator;
use App\Services\OnlineOrderService;
use App\Services\StorePayments;
use App\Support\Spreadsheet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * تابي وتمارا بمفاتيح المنصة (TAS-3089): المبلغ يدخل محفظة المتجر بعد عمولة المنصة لكل مزود، ولا يُتاح للتسوية إلا بعد
 * اكتمال الطلب ومدة الحجز ووصوله من المزود (كشف تسويته المستورد، أو مدة الوصول إن أُوقف الانتظار)، ثم يُحوَّل في دورة التسوية.
 * والاسترداد قبل الوصول لا يفتح باقي المبلغ مبكرًا.
 */
class BnplPlatformSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PlatformAdmin $admin;

    private OnlineStore $store;

    private Product $product;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->admin = PlatformAdmin::query()->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'bnpl-shop', 'name' => 'متجر التقسيط', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
        // حساب تسوية معتمد للمنشأة
        $this->actingAs($this->owner)->put(route('payout-account.update'), [
            'iban' => 'SA03 8000 0000 6080 1016 7519', 'holder' => $this->owner->establishment->name,
            'certificate' => UploadedFile::fake()->create('iban.pdf', 30, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => 'approve'])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function settings(array $s): void
    {
        PlatformSetting::put('store_payments', $s + PlatformSetting::get('store_payments'));
    }

    /** طلب بمبلغ 200 مدفوع بتابي أو تمارا عبر حساب المنصة (المحاكي في الاختبار) */
    private function paid(string $provider = 'tabby'): OnlinePayment
    {
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $provider,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        BnplSimulator::decide($p->gateway_id, true);
        $this->postJson(route('payments.bnpl.notify', $provider), $provider === 'tabby' ? ['id' => $p->gateway_id, 'status' => 'authorized'] : ['order_id' => $p->gateway_id, 'event_type' => 'order_approved'])->assertOk();
        $p = $p->fresh();
        $this->assertSame(['paid', 'platform'], [$p->status, $p->mode]);

        return $p;
    }

    /** اكتمال الطلب بفاتورته (تبدأ مدة الحجز) */
    private function complete(OnlinePayment $p): void
    {
        app(OnlineOrderService::class)->invoice($p->order->fresh(), $this->register, [], $this->owner);
    }

    /** كشف تابي بصيغته: ترويسة ثم جدول من الصف 11 وأسطر الملخص والإجمالي */
    private function tabbyReport(array $lines, string $statement = 'Tabby20261207SAR', ?string $payoutFee = '-6.90'): UploadedFile
    {
        $rows = [['', 'Merchant details'], ['', 'Date', '07/12/2026'], ['', 'Statement #', $statement], ['', 'Company Name', 'LFEEN'], ['', ''],
            ['', 'Order Number', 'Payment ID', 'Sale/Refund Date', 'Store', 'Merchant Code', 'Product Type', 'Type', 'Currency', 'Order Amount', 'Commission Rate',
                'Refundable Commission', 'Non Refundable Commission', 'Fixed Fee', 'Total Fee', 'VAT Amount', 'VAT Rate', 'Total Deduction', 'Transferred amount', 'Transfer Date']];
        $net = 0;
        foreach ($lines as [$ref, $id, $type, $amount, $deduction]) {
            $rows[] = ['', $ref, $id, '01/12/2026 10:00', 'LFEEN', 'sa', 'Pay in 4', $type, 'SAR', $amount, '5', '', '', '', '', '', '0.15', $deduction, $t = number_format($amount - $deduction, 2, '.', ''), '07/12/2026 10:00'];
            $net += (float) $t;
        }
        if ($payoutFee) {
            $rows[] = ['', '', '', '', '', '', 'Payout fee', '', '', '', '', '', '', '', '6.00', '0.90', '0.15', '', $payoutFee, ''];
            $net += (float) $payoutFee;
        }
        $rows[] = ['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', number_format($net, 2, '.', ''), '']; // الإجمالي
        $path = tempnam(sys_get_temp_dir(), 'sr');
        file_put_contents($path, Spreadsheet::xlsx(['', 'Settlement Report'], $rows, 'SR'));

        return new UploadedFile($path, '2026-12-07 SAR settlement report LFEEN.xlsx', null, null, true);
    }

    public function test_platform_tabby_waits_for_the_tabby_settlement_then_the_hold_then_the_payout_cycle(): void
    {
        $this->settings(['tabby_fee_percent' => 5.5]);
        $p = $this->paid();
        $est = $this->owner->establishment_id;
        // عمولة تابي الخاصة 5.5% (لا 7% العامة)، والمبلغ معلّق
        $this->assertEquals(11.0, (float) $p->fee);
        $this->assertEquals([200.0, -11.0], StoreWalletEntry::where('online_payment_id', $p->id)->orderBy('id')->pluck('amount')->map(fn ($v) => (float) $v)->all());

        // اكتمل الطلب ومضت مدة الحجز: ما زال معلّقًا لأن تابي لم تحوّله لنا بعد
        $this->complete($p);
        $this->assertNotNull($p->fresh()->released_at);
        $this->travel(10)->days();
        $this->assertEquals(['pending' => 189.0, 'available' => 0.0], array_intersect_key(StorePayments::balances($est), array_flip(['pending', 'available'])));
        $this->assertSame(0, app(StorePayments::class)->preparePayouts());
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()->assertSee('data-waiting="tabby"', false)->assertSee(__('حتى يصل المبلغ من :name', ['name' => 'تابي']));

        // لوحة المنصة: المعلّق بانتظار تابي، ثم استيراد كشفها
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settlements']))->assertOk()
            ->assertSee('data-awaiting-settlement', false)->assertSee('189.00')->assertSee('data-settlement-import', false);
        $this->post(route('admin.store-payments.settlements.import'), ['provider' => 'tabby', 'file' => $this->tabbyReport([
            [$p->merchant_reference, $p->gateway_id, 'sale', 200, 11.5],
            ['OTHER-1', '9013f692-aa4a-59ea-ad87-ca4b466d1f3b', 'sale', 50, 2.88],
        ])])->assertRedirect()->assertSessionHas('warning');
        $st = ProviderSettlement::sole();
        $this->assertEquals(['tabby', 'Tabby20261207SAR', '2026-12-07', 2, 1, 250.0, 228.72], [$st->provider, $st->reference, $st->paid_on->toDateString(), $st->rows, $st->matched, (float) $st->gross, (float) $st->amount]);
        $this->assertCount(1, $st->unmatched);
        $p = $p->fresh();
        $this->assertEquals([$st->id, 11.5], [$p->provider_settlement_id, (float) $p->provider_fee]);
        $this->assertNotNull($p->provider_settled_at);
        $this->get(route('admin.store-payments.index', ['tab' => 'settlements']))->assertOk()->assertSee('Tabby20261207SAR')->assertSee('228.72')->assertSee('OTHER-1');

        // الكشف نفسه لا يُستورد مرتين
        $this->post(route('admin.store-payments.settlements.import'), ['provider' => 'tabby', 'file' => $this->tabbyReport([[$p->merchant_reference, $p->gateway_id, 'sale', 200, 11.5]])])->assertSessionHasErrors('file');
        $this->assertSame(1, ProviderSettlement::count());

        // متاح الآن (الحجز مضى)، فتُنشأ التسوية بصافي التاجر ناقص رسوم التحويل، وتنفيذها يسجّل التحويل في دفاتره
        $this->assertEquals(189.0, StorePayments::balances($est)['available']);
        $this->assertSame(1, app(StorePayments::class)->preparePayouts());
        $payout = StorePayout::sole();
        $this->assertEquals([200.0, 11.0, 164.0], [(float) $payout->gross, (float) $payout->fees, (float) $payout->net]);
        $this->post(route('admin.store-payments.pay', $payout), ['reference' => 'TRX-1'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $payout->fresh()->status);
        $this->assertNotNull($payout->fresh()->account_transfer_id);
    }

    public function test_the_hold_still_applies_after_the_settlement_arrives(): void
    {
        $p = $this->paid();
        $this->complete($p);
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.settlements.import'), ['provider' => 'tabby', 'file' => $this->tabbyReport([[$p->merchant_reference, $p->gateway_id, 'sale', 200, 10]])])->assertSessionHas('status');
        // وصلت تابي فورًا، ومدة الحجز (3 أيام من اكتمال الطلب) لم تمض
        $this->assertEquals(0.0, StorePayments::balances($this->owner->establishment_id)['available']);
        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $this->assertEquals(186.0, StorePayments::balances($this->owner->establishment_id)['available']);
    }

    public function test_without_waiting_for_the_report_the_amount_opens_after_the_provider_arrival_days(): void
    {
        $this->settings(['await_tabby' => false, 'settle_days_tabby' => 9]);
        $p = $this->paid();
        $this->complete($p);
        $at = StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'payment')->value('available_at');
        $this->assertTrue($p->paid_at->copy()->addDays(9)->equalTo($at), 'الوصول بعد 9 أيام من التحصيل يتقدم على حجز 3 أيام');
        $this->travel(9)->days();
        $this->travel(1)->minutes();
        $this->assertEquals(186.0, StorePayments::balances($this->owner->establishment_id)['available']);
    }

    public function test_a_partial_refund_before_the_settlement_keeps_the_rest_pending(): void
    {
        $p = $this->paid();
        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 50, 'إلغاء صنف'));
        $this->assertEquals(50.0, (float) $p->fresh()->refunded_amount);
        $this->complete($p->fresh());
        $this->travel(10)->days();
        $est = $this->owner->establishment_id;
        // 200 − 14 − 50 + رد عمولة 3.5: كله معلّق حتى تصل تابي (لا يُفتح الباقي بالاسترداد)
        $this->assertEquals(['pending' => 139.5, 'available' => 0.0], array_intersect_key(StorePayments::balances($est), array_flip(['pending', 'available'])));

        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.settlements.import'), ['provider' => 'tabby', 'file' => $this->tabbyReport([
            [$p->merchant_reference, $p->gateway_id, 'sale', 200, 10], [$p->merchant_reference, $p->gateway_id, 'partial refund', -50, -2.5],
        ])])->assertSessionHas('status');
        $this->assertEquals(['pending' => 0.0, 'available' => 139.5], array_intersect_key(StorePayments::balances($est), array_flip(['pending', 'available'])));
    }

    public function test_a_full_refund_before_the_settlement_nets_to_zero_without_waiting(): void
    {
        $p = $this->paid();
        $this->assertTrue(app(StorePayments::class)->refundOrder($p->order->fresh(), 'إلغاء الطلب'));
        $b = StorePayments::balances($this->owner->establishment_id);
        $this->assertEquals([0.0, 0.0], [$b['pending'], $b['available']]);
        $this->assertSame(0, StoreWalletEntry::whereNull('available_at')->count());
        $this->assertSame(0, \App\Payments\ProviderSettlements::awaiting()->count());
    }

    public function test_tamara_csv_report_matches_by_order_reference_and_own_payments_are_never_matched(): void
    {
        $this->settings(['tamara_fee_percent' => 6]);
        $p = $this->paid('tamara');
        $this->assertEquals(12.0, (float) $p->fee);
        $this->complete($p);
        $own = $p->replicate()->fill(['mode' => 'own', 'merchant_reference' => 'OWN-REF-1', 'gateway_id' => 'tm-own-1', 'public_id' => null, 'link_token' => null]);
        $own->save();

        $csv = "Order ID,Order Reference ID,Transaction Type,Amount,Total Fees,Net Amount\n"
            ."00000000-0000-0000-0000-000000000000,{$p->merchant_reference},Capture,200.00,9.20,190.80\n"
            .",OWN-REF-1,Capture,100.00,4.60,95.40\n";
        $path = tempnam(sys_get_temp_dir(), 'tm');
        file_put_contents($path, $csv);
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.settlements.import'), ['provider' => 'tamara', 'file' => new UploadedFile($path, 'tamara-settlement-2026-12-07.csv', 'text/csv', null, true)])
            ->assertSessionHas('warning');
        $st = ProviderSettlement::sole();
        $this->assertEquals(['tamara-settlement-2026-12-07', 2, 1, 286.2], [$st->reference, $st->rows, $st->matched, (float) $st->amount]);
        $this->assertEquals(9.2, (float) $p->fresh()->provider_fee);
        $this->assertNull($own->fresh()->provider_settled_at);
        $this->travel(4)->days();
        $this->assertEquals(188.0, StorePayments::balances($this->owner->establishment_id)['available']);
    }

    public function test_a_pos_pay_link_payment_starts_its_hold_at_payment_and_also_waits_for_the_settlement(): void
    {
        $p = $this->paid();
        // دفعة رابط نقطة البيع: بدايتها الدفع نفسه، ولا تُتاح قبل الوصول
        $p->invoice_id = 1;
        $this->assertTrue($p->forPos());
        $this->assertNull(StorePayments::availableAt($p));
        $p->provider_settled_at = now();
        $this->assertTrue($p->paid_at->copy()->addDays(3)->equalTo(StorePayments::availableAt($p)));
    }

    public function test_the_panel_saves_provider_fees_arrival_days_and_waiting(): void
    {
        $base = ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 3, 'payout_weekday' => 1,
            'transfer_fee_small' => 25, 'transfer_fee_large' => 6, 'transfer_fee_threshold' => 2500, 'vat_rate' => 15];
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-provider-arrival', false)->assertSee('name="settle_days_tabby"', false)->assertSee('name="await_tamara"', false);
        $this->put(route('admin.store-payments.update'), $base + ['tabby_fee_percent' => 5, 'tamara_fee_percent' => '', 'settle_days_card' => 1, 'settle_days_tabby' => 8,
            'settle_days_tamara' => 6, 'await_tabby' => '1', 'await_tamara' => '0'])->assertSessionHasNoErrors();
        $s = StorePayments::platform();
        $this->assertEquals([5.0, null, 1, 8, 6, true, false], [$s['tabby_fee_percent'], $s['tamara_fee_percent'], $s['settle_days_card'], $s['settle_days_tabby'], $s['settle_days_tamara'], $s['await_tabby'], $s['await_tamara']]);
        $this->assertEquals([5.0, 7.0], [StorePayments::bnplFeePercent('tabby'), StorePayments::bnplFeePercent('tamara')]);
        $this->put(route('admin.store-payments.update'), $base + ['settle_days_tabby' => 99])->assertSessionHasErrors('settle_days_tabby');
    }
}
