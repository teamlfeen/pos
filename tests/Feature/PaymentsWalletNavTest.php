<?php

namespace Tests\Feature;

use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** محفظة المدفوعات الإلكترونية (طلب حسن 25/12، TAS-3933): اسم بلا ذكر قناة، ورابط في القائمة الجانبية للوحة التحكم */
class PaymentsWalletNavTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_wallet_is_in_the_dashboard_sidebar_with_a_neutral_name(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى المحفظة', 'owner_name' => 'ميهاد', 'email' => 'wallet@food.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        $owner = User::where('email', 'wallet@food.test')->first();
        $url = route('online-stores.wallet');
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee('href="'.$url.'"', false); // لا محفظة بعد

        $branch = DB::table('branches')->where('establishment_id', $owner->establishment_id)->first();
        OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $branch->id, 'location_id' => DB::table('locations')->where('branch_id', $branch->id)->value('id'),
            'slug' => 'wallet-pay', 'name' => 'حساب الدفع', 'is_active' => false, 'payment_only' => true, 'require_login' => false, 'payments_status' => 'approved']);
        $this->get(route('dashboard'))->assertOk()->assertSee('href="'.$url.'"', false)->assertSee('محفظة المدفوعات الإلكترونية');
        $this->get($url)->assertOk()->assertSee('محفظة المدفوعات الإلكترونية')->assertDontSee('مدفوعات عملاء المتجر الإلكتروني');

        $acc = StorePayments::account(new OnlinePayment(['establishment_id' => $owner->establishment_id, 'mode' => 'platform', 'provider' => 'hyperpay']));
        $this->assertSame('محفظة المدفوعات الإلكترونية', $acc->name);
    }
}
