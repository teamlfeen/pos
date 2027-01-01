<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** «بياناتي» في حساب العميل بالمتجر (TAS-3761): البطاقات، والأجهزة المسجّلة، وإزالة جهاز، والخروج من كل الأجهزة */
class CustomerDevicesTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'shop-dev', 'name' => 'متجر الأجهزة', 'is_active' => true, 'pickup' => true]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function signUp(string $phone = '0551112299'): CustomerAccount
    {
        $code = $this->postJson($this->url('login.code'), ['phone' => $phone])->assertOk()->json('debug_code');
        $this->postJson($this->url('login.verify'), ['phone' => $phone, 'code' => $code])->assertOk();
        $this->postJson($this->url('login.name'), ['name' => 'سارة العتيبي', 'email' => 'sara@example.com'])->assertOk();

        return CustomerAccount::where('phone', $phone)->firstOrFail();
    }

    private function otherDevice(CustomerAccount $a, string $ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) AppleWebKit/605.1.15 Safari/604.1'): string
    {
        $id = Str::random(20);
        DB::table('customer_account_devices')->insert(['customer_account_id' => $a->id, 'public_id' => $id, 'token_hash' => hash('sha256', Str::random(40)),
            'host' => 'pos.test', 'user_agent' => $ua, 'last_seen_at' => now()->subHour(), 'created_at' => now()->subDay()]);

        return $id;
    }

    public function test_sign_in_registers_this_device_and_profile_shows_cards(): void
    {
        $a = $this->signUp();
        $this->assertSame(1, DB::table('customer_account_devices')->where('customer_account_id', $a->id)->count());
        $this->otherDevice($a);

        $this->get($this->url('orders'))->assertOk()
            ->assertSee('data-customer-profile', false)->assertSee('data-profile-edit', false)->assertSee('id="profileDlg"', false)
            ->assertSee('data-customer-security', false)->assertSee('data-customer-device="current"', false)->assertSee('data-customer-device="other"', false)
            ->assertSee('iPhone · Safari')->assertSee('data-customer-prefs', false)->assertSee('data-customer-lang', false);
    }

    public function test_remove_one_device_and_that_device_is_signed_out_on_its_next_request(): void
    {
        $a = $this->signUp();
        $other = $this->otherDevice($a);
        $this->post($this->url('devices.end', [$other]))->assertRedirect()->assertSessionHas('status');
        $this->assertFalse(DB::table('customer_account_devices')->where('public_id', $other)->exists());
        $this->get($this->url('orders'))->assertOk(); // هذا الجهاز باقٍ

        // الجهاز الحالي لا يُزال من هذا المسار، وجهاز حساب آخر لا يُمس
        $mine = DB::table('customer_account_devices')->where('customer_account_id', $a->id)->value('public_id');
        $this->post($this->url('devices.end', [$mine]))->assertSessionHas('status', __('هذا الجهاز لم يعد مسجّلًا.'));
        $stranger = CustomerAccount::create(['phone' => '0559998877', 'name' => 'غريب']);
        $theirs = $this->otherDevice($stranger);
        $this->post($this->url('devices.end', [$theirs]))->assertSessionHas('status', __('هذا الجهاز لم يعد مسجّلًا.'));
        $this->assertTrue(DB::table('customer_account_devices')->where('public_id', $theirs)->exists());

        // أُزيل هذا الجهاز من جهاز آخر: يخرج في الطلب التالي
        DB::table('customer_account_devices')->where('public_id', $mine)->delete();
        $this->get($this->url('orders'))->assertRedirect();
        $this->assertNull(session(\App\Services\CustomerAccounts::SESSION));
    }

    public function test_sign_out_of_all_other_devices_keeps_this_one_and_logout_forgets_it(): void
    {
        $a = $this->signUp();
        $this->otherDevice($a);
        $this->otherDevice($a, 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36');
        $this->post($this->url('devices.end-others'))->assertRedirect()->assertSessionHas('status', __('سجّلنا الخروج من أجهزتك الأخرى.'));
        $this->assertSame(1, DB::table('customer_account_devices')->where('customer_account_id', $a->id)->count());

        $this->post($this->url('logout'))->assertRedirect();
        $this->assertSame(0, DB::table('customer_account_devices')->where('customer_account_id', $a->id)->count());
        $this->post($this->url('devices.end-others'))->assertForbidden();
    }

    public function test_a_session_from_before_devices_is_registered_not_signed_out(): void
    {
        $a = CustomerAccount::create(['phone' => '0551230000', 'name' => 'قديم']);
        $this->withSession([\App\Services\CustomerAccounts::SESSION => $a->id])->get($this->url('orders'));
        $this->assertSame(1, DB::table('customer_account_devices')->where('customer_account_id', $a->id)->count());
    }
}
