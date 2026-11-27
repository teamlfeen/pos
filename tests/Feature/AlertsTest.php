<?php

namespace Tests\Feature;

use App\Models\Quotation;
use App\Models\User;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_follow_permissions_and_show_in_header_and_dashboard(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = \App\Models\CashRegister::whereHas('openSession')->first();
        $party = \App\Models\Party::create(['establishment_id' => $owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل', 'code' => 'C-AL', 'is_customer' => true]);
        $product = \App\Models\Product::where('type', 'stock')->where('is_active', true)->first();
        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 50]);
        $svc = app(\App\Services\QuotationService::class);
        $make = fn () => $svc->save(null, ['branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'party_id' => $party->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]]], $owner);
        $order = $svc->confirm($make(), $owner);
        $order->update(['delivery_on' => now(config('app.display_timezone'))->subDays(2)->toDateString()]);
        $svc->accept($make());
        app(\App\Services\PrepaymentService::class)->receiveDeposit($register, ['party_id' => $party->id, 'amount' => 50, 'method' => 'cash'], $owner)
            ->update(['expires_on' => now(config('app.display_timezone'))->subDay()->toDateString()]);
        Alerts::forget($owner);

        $keys = array_column(Alerts::for($owner), 'key');
        $this->assertContains('orders_late', $keys);
        $this->assertContains('quotes_accepted', $keys);
        $this->assertContains('deposits_expired', $keys);
        $this->assertSame('orders_late', $keys[0]); // الأخطر أولاً

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('يحتاج انتباهك')->assertSee('أوامر بيع تأخر تسليمها');

        // موظف الصالة (طلب فاتورة فقط) ما يشوف تنبيهات الصندوق والعروض
        $employee = User::where('email', 'employee@sabeel.test')->first();
        $this->assertSame([], array_values(array_filter(Alerts::for($employee), fn ($a) => in_array($a['key'], ['orders_late', 'deposits_expired', 'prepaid_ending', 'sessions_long'], true))));
    }
}
