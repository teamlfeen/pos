<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** رسوم الدفع بحساب المنصة ظاهرة للتاجر قبل التفعيل (TAS-3771): في جدول الطرق ونافذة الطريقة */
class StorePaymentFeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_fees_are_shown_per_method_before_enabling(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'fees-shop', 'name' => 'متجر الرسوم', 'is_active' => true, 'pickup' => true, 'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();

        $this->assertSame('2.5% + 1 ر.س للعملية', StorePayments::feeLabel('card'));
        $this->assertSame('7% للعملية', StorePayments::feeLabel('tamara'));
        $this->assertNull(StorePayments::feeLabel('cod'));
        // نسبة مزود خاصة من لوحة المنصة تغلب نسبة التقسيط العامة
        PlatformSetting::put('store_payments', ['tabby_fee_percent' => 6.5] + StorePayments::platform());
        $this->assertSame('6.5% للعملية', StorePayments::feeLabel('tabby'));

        $html = $this->actingAs($owner)->get(route('online-stores.payments', $store))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~data-pay-row="card".*?data-pay-fee>الرسوم: 2\.5% \+ 1 ر\.س للعملية<~s', $html);
        $this->assertMatchesRegularExpression('~data-pay-row="tamara".*?data-pay-fee>الرسوم: 7% للعملية<~s', $html);
        $this->assertStringContainsString('data-fee-for', $html); // نافذة الطريقة تعرض رسوم المختارة
    }
}
