<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** التسويات في صفحة مستقلة: دورة يختارها التاجر، ورسوم تحويل حسب المبلغ وضريبتها (TAS-3012) */
class StorePayoutCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($this->owner)->put(route('payout-account.update'), [
            'iban' => 'SA03 8000 0000 6080 1016 7519', 'holder' => $this->owner->establishment->name,
            'certificate' => UploadedFile::fake()->create('iban.pdf', 30, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => 'approve'])->assertSessionHasNoErrors();
    }

    private function available(float $amount): void
    {
        StoreWalletEntry::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'payment', 'amount' => $amount, 'available_at' => now()->subDay()]);
    }

    public function test_transfer_fee_depends_on_the_amount_and_adds_vat_only_with_a_platform_vat_number(): void
    {
        $this->assertSame(['fee' => 25.0, 'vat' => 0.0, 'total' => 25.0], array_intersect_key(StorePayments::transferFee(2499.99), array_flip(['fee', 'vat', 'total'])));
        $this->assertSame(6.0, StorePayments::transferFee(2500)['fee']);

        $this->actingAs($this->admin, 'platform')->put(route('admin.store-payments.update'), [
            'card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 3, 'payout_weekday' => 0,
            'transfer_fee_small' => 30, 'transfer_fee_large' => 8, 'transfer_fee_threshold' => 3000, 'vat_number' => '300000000000003', 'vat_rate' => 15,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['fee' => 30.0, 'vat' => 4.5, 'total' => 34.5], array_intersect_key(StorePayments::transferFee(2999), array_flip(['fee', 'vat', 'total'])));
        $this->assertSame(['fee' => 8.0, 'vat' => 1.2, 'total' => 9.2], array_intersect_key(StorePayments::transferFee(3000), array_flip(['fee', 'vat', 'total'])));

        $this->actingAs($this->admin, 'platform')->put(route('admin.store-payments.update'), [
            'card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 3, 'payout_weekday' => 0,
            'transfer_fee_small' => 25, 'transfer_fee_large' => 6, 'transfer_fee_threshold' => 2500, 'vat_number' => '12345', 'vat_rate' => 15,
        ])->assertSessionHasErrors('vat_number');
    }

    public function test_payout_deducts_the_fee_and_its_vat_shows_them_in_the_statement_and_cancel_returns_the_balance(): void
    {
        PlatformSetting::put('store_payments', ['vat_number' => '300000000000003'] + PlatformSetting::get('store_payments'));
        $this->available(3000);

        $this->assertSame(1, app(StorePayments::class)->preparePayouts());
        $p = StorePayout::sole();
        $this->assertEquals([3000.0, 6.0, 0.9, 2993.1, 'weekly', '300000000000003'], [(float) $p->gross, (float) $p->transfer_fee, (float) $p->transfer_vat, (float) $p->net, $p->cycle, $p->platform_vat_number]);
        $this->assertEquals(-6.9, (float) StoreWalletEntry::where('store_payout_id', $p->id)->where('kind', 'transfer')->value('amount'));
        $this->assertEquals(0.0, StorePayments::balances($this->owner->establishment_id)['available']);

        $this->actingAs($this->owner)->get(route('online-stores.wallet.payout', $p))->assertOk()
            ->assertSee('data-transfer-fee', false)->assertSee('ضريبة رسوم التحويل')->assertSee('فاتورة ضريبية مبسطة: رسوم التحويل')->assertSee('300000000000003')->assertSee('2,993.10');

        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.cancel', $p))->assertSessionHasNoErrors();
        $this->assertSame(0, StoreWalletEntry::where('kind', 'transfer_fee')->count());
        $this->assertEquals(3000.0, StorePayments::balances($this->owner->establishment_id)['available']);
    }

    /** BUG-4276: إلغاء وصل مع تنفيذ التسوية (فحص الكونترولر رأى «مستحقة» قبل التنفيذ) لا يعيد مبلغها إلى المتاح */
    public function test_cancel_racing_the_payment_cannot_cancel_a_paid_payout(): void
    {
        $this->available(3000);
        app(StorePayments::class)->preparePayouts();
        $stale = StorePayout::sole(); // كما حمّله طلب الإلغاء وفحص أنه مستحق
        app(StorePayments::class)->markPaid(StorePayout::sole(), 'TRX-1', $this->admin->id);

        try {
            StorePayments::cancelPayout($stale);
            $this->fail('cancelled a paid payout');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame('التسوية ليست مستحقة.', collect($e->errors())->flatten()->first());
        }
        $this->assertSame('paid', StorePayout::sole()->status);
        $this->assertEquals(0.0, StorePayments::balances($this->owner->establishment_id)['available']);
        $this->assertSame(0, app(StorePayments::class)->preparePayouts());
    }

    public function test_balance_that_does_not_cover_the_fee_waits(): void
    {
        $this->available(20);
        $this->assertSame(0, app(StorePayments::class)->preparePayouts());
        $this->actingAs($this->owner)->post(route('online-stores.payouts.request'))->assertSessionHas('error');
        $this->assertSame(0, StorePayout::count());
    }

    public function test_merchant_picks_a_cycle_and_the_daily_command_follows_it(): void
    {
        $this->available(1500.5);
        // المبلغ بفاصلة الآلاف يظهر كاملًا في بطاقة المتاح (لا 1.00)
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertOk()->assertSee('1,500.50')->assertSee('1,475.50');
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()->assertSee('1,500.50');
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertOk()
            ->assertSee('دورة التسوية')->assertSee('data-cycle="manual"', false)->assertSee('رسوم التحويل');

        $this->actingAs($this->owner)->put(route('online-stores.payouts.cycle'), ['cycle' => 'yearly'])->assertSessionHasErrors('cycle');
        $this->actingAs($this->owner)->put(route('online-stores.payouts.cycle'), ['cycle' => 'monthly'])->assertSessionHasNoErrors();
        $this->assertSame('monthly', StorePayments::cycle($this->owner->establishment_id));

        $tz = config('app.display_timezone');
        Carbon::setTestNow(Carbon::create(2027, 3, 2, 9, 0, 0, $tz));
        $this->artisan('store-payouts:prepare')->assertSuccessful();
        $this->assertSame(0, StorePayout::count(), 'الشهرية لا تحين في اليوم الثاني');
        $this->assertSame('2027-04-01', StorePayments::nextRun('monthly')->toDateString());

        Carbon::setTestNow(Carbon::create(2027, 4, 1, 9, 0, 0, $tz));
        $this->artisan('store-payouts:prepare')->assertSuccessful();
        $this->assertSame('monthly', StorePayout::sole()->cycle);
        Carbon::setTestNow();
    }

    public function test_on_demand_cycle_creates_a_payout_only_when_requested(): void
    {
        $this->available(500);
        $this->actingAs($this->owner)->put(route('online-stores.payouts.cycle'), ['cycle' => 'manual'])->assertSessionHasNoErrors();
        $this->assertNull(StorePayments::nextRun('manual'));

        $this->artisan('store-payouts:prepare')->assertSuccessful();
        $this->assertSame(0, StorePayout::count());

        $this->actingAs($this->owner)->post(route('online-stores.payouts.request'))->assertSessionHas('status');
        $p = StorePayout::sole();
        $this->assertEquals([25.0, 475.0, 'manual'], [(float) $p->transfer_fee, (float) $p->net, $p->cycle]);
        // تسوية مستحقة لم تُحوَّل: لا طلب آخر
        $this->available(100);
        $this->actingAs($this->owner)->post(route('online-stores.payouts.request'))->assertSessionHas('error');
        $this->assertSame(1, StorePayout::count());
    }
}
