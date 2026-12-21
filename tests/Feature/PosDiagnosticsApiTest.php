<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\KitchenStation;
use App\Models\PaymentTerminal;
use App\Models\Printer;
use App\Models\User;
use App\Services\CustomerScreens;
use App\Services\PosDiagnostics;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** «الأجهزة والربط» في تطبيق الموظف (TAS-3715): فحص الصندوق والوردية وأجهزة الشبكة والمطبخ وشاشات العميل من الخادم، وربط الشاشة وإرسال السلة إليها */
class PosDiagnosticsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
    }

    private function terminal(array $attrs): PaymentTerminal
    {
        return PaymentTerminal::create($attrs + ['settlement_account_id' => PaymentTerminal::withTrashed()->where('branch_id', $this->register->branch_id)->value('settlement_account_id')]);
    }

    private function check(?User $user = null, ?CashRegister $register = null): array
    {
        return $this->actingAs($user ?? $this->cashier, 'sanctum')
            ->getJson('/api/v1/pos/diagnostics?register='.($register ?? $this->register)->id)->assertOk()->json('data');
    }

    public function test_a_ready_retail_register_reports_its_register_shift_and_terminal_as_working(): void
    {
        PaymentTerminal::where('branch_id', $this->register->branch_id)->delete();
        $this->terminal(['branch_id' => $this->register->branch_id, 'name' => 'مدى 1', 'terminal_id' => 'T1', 'integration' => 'manual', 'is_active' => true]);

        $d = $this->check();
        $this->assertSame('ok', $d['register']['state']);
        $this->assertStringContainsString($this->register->name, $d['register']['title']);
        $this->assertSame(['ok', true], [$d['shift']['state'], $d['shift']['open']]);
        $this->assertSame(['ok', 'مدى 1'], [$d['terminal']['state'], $d['terminal']['title']]);
        $this->assertSame('off', $d['kitchen']['state']);
        $this->assertSame('off', $d['screen']['state']);
        $this->assertNotEmpty($d['server_time']);
        // الكاشير بلا صلاحية الإعدادات: لا رابط لصفحة الإعداد
        $this->assertNull($d['terminal']['url']);
    }

    public function test_a_closed_or_forgotten_shift_is_reported_with_its_fix(): void
    {
        $this->register->openSession->update(['opened_at' => now()->subHours(PosDiagnostics::LONG_SHIFT_HOURS + 2)]);
        $d = $this->check();
        $this->assertSame('warn', $d['shift']['state']);
        $this->assertStringContainsString((string) (PosDiagnostics::LONG_SHIFT_HOURS + 2), $d['shift']['problem']);

        $this->register->openSession->update(['closed_at' => now(), 'status' => 'closed']);
        $this->register->unsetRelation('openSession');
        $d = $this->check();
        $this->assertSame(['error', false], [$d['shift']['state'], $d['shift']['open']]);
        $this->assertSame(__('لا تصدر فواتير على صندوق ورديته مغلقة.'), $d['shift']['problem']);
        $this->assertNotEmpty($d['shift']['fix']);
    }

    public function test_terminals_missing_or_only_integrated_are_problems_with_a_settings_link_for_the_owner(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->first();
        PaymentTerminal::where('branch_id', $this->register->branch_id)->delete();

        $d = $this->check($owner);
        $this->assertSame('off', $d['terminal']['state']);
        $this->assertStringEndsWith('/settings/payment-methods', $d['terminal']['url']);

        $this->terminal(['branch_id' => $this->register->branch_id, 'name' => 'جهاز آلي', 'terminal_id' => 'G1', 'integration' => 'integrated', 'driver' => 'simulator', 'is_active' => true]);
        $d = $this->check($owner);
        $this->assertSame('warn', $d['terminal']['state']);
        $this->assertTrue($d['terminal']['terminals'][0]['integrated']);

        // جهاز مخصص لصندوق آخر لا يخص هذا الصندوق
        $other = CashRegister::where('branch_id', $this->register->branch_id)->whereKeyNot($this->register->id)->first()
            ?? CashRegister::create(['branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'name' => 'صندوق 2', 'is_active' => true]);
        $this->terminal(['branch_id' => $this->register->branch_id, 'cash_register_id' => $other->id, 'name' => 'جهاز الصندوق 2', 'terminal_id' => 'T2', 'integration' => 'manual', 'is_active' => true]);
        $this->assertSame('warn', $this->check($owner)['terminal']['state']);
    }

    public function test_customer_screens_are_linked_by_code_from_the_app_and_receive_the_cart(): void
    {
        $this->assertSame('off', $this->check()['screen']['state']);

        $p = CustomerScreens::open('Mozilla/5.0 (Linux; Android 13)');
        $this->actingAs($this->cashier, 'sanctum')->postJson('/api/v1/pos/screens/claim', ['register' => $this->register->id, 'code' => $p->short_code])
            ->assertOk()->assertJsonCount(1, 'screens');
        $p->refresh()->forceFill(['last_seen_at' => now()])->save();

        $d = $this->check();
        $this->assertSame('ok', $d['screen']['state']);
        $this->assertSame([true, 'Android'], [$d['screen']['screens'][0]['online'], $d['screen']['screens'][0]['device']]);

        // التطبيق يرسل السلة فتقرأها الشاشة
        $this->actingAs($this->cashier, 'sanctum')->postJson('/api/v1/pos/screens-push', ['register' => $this->register->id,
            'state' => ['type' => 'cart', 'total' => 23, 'lines' => [['name' => 'قهوة', 'qty' => 1, 'price' => 23, 'total' => 23]]]])
            ->assertOk()->assertJson(['screens' => 1]);
        $this->assertSame(23, CustomerScreens::state($this->register->id)['state']['total']);

        // الشاشة انقطعت
        $p->forceFill(['last_seen_at' => now()->subMinutes(PosDiagnostics::SCREEN_ONLINE_MINUTES + 5)])->save();
        $this->assertSame('error', $this->check()['screen']['state']);

        // فك الربط من التطبيق
        $this->actingAs($this->cashier, 'sanctum')->deleteJson('/api/v1/pos/screens/'.$p->public_id)->assertOk()->assertJsonCount(0, 'screens');
        $this->assertSame('revoked', $p->refresh()->status);
    }

    public function test_kitchen_stations_without_a_printer_and_stuck_tickets_are_reported(): void
    {
        $owner = User::where('email', 'restaurant@lfeen.test')->first();
        $register = CashRegister::whereIn('branch_id', $owner->branchIds())->where('is_active', true)->firstOrFail();

        $d = $this->check($owner, $register);
        $this->assertContains($d['kitchen']['state'], ['ok', 'error']);
        $this->assertNotNull($d['kitchen']['flow']);
        $this->assertStringEndsWith('/settings/kitchen-stations', $d['kitchen']['url']);

        KitchenStation::where('establishment_id', $owner->establishment_id)->update(['receive' => 'screen', 'printer_id' => null]);
        $this->assertSame('ok', $this->check($owner, $register)['kitchen']['state']);

        $station = KitchenStation::where('establishment_id', $owner->establishment_id)->where('is_active', true)->orderBy('sort')->first();
        $station->update(['receive' => 'printer']);
        $d = $this->check($owner, $register);
        $this->assertSame('error', $d['kitchen']['state']);
        $this->assertStringContainsString($station->name.': '.__('القسم يستلم على طابعة ولم تُحدَّد طابعته.'), $d['kitchen']['problem']);

        $printer = Printer::create(['public_id' => Str::lower(Str::random(20)), 'establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id,
            'name' => 'طابعة المشويات', 'connection' => 'network', 'host' => '192.168.1.60', 'port' => 9100, 'paper' => 'thermal80', 'is_active' => true,
            'last_error' => 'Connection refused', 'last_error_at' => now()]);
        $station->update(['printer_id' => $printer->id]);
        $this->assertStringContainsString('Connection refused', $this->check($owner, $register)['kitchen']['problem']);

        $printer->update(['last_ok_at' => now()->addSecond()]);
        $this->assertSame('ok', $this->check($owner, $register)['kitchen']['state']);

        DB::table('print_jobs')->insert(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'printer_id' => $printer->id,
            'kitchen_ticket_id' => DB::table('kitchen_tickets')->value('id'), 'document' => 'kitchen', 'url' => 'https://x.test/k', 'status' => 'queued',
            'created_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10)]);
        $d = $this->check($owner, $register);
        $this->assertSame(['error', 1], [$d['kitchen']['state'], $d['kitchen']['stuck']]);
    }

    public function test_another_establishments_register_is_not_found_and_a_guest_is_refused(): void
    {
        $foreign = CashRegister::whereNotIn('branch_id', $this->cashier->branchIds())->first();
        $this->actingAs($this->cashier, 'sanctum')->getJson('/api/v1/pos/diagnostics?register='.$foreign->id)->assertNotFound();
        $this->actingAs($this->cashier, 'sanctum')->getJson('/api/v1/pos/diagnostics')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/pos/diagnostics?register='.$this->register->id)->assertUnauthorized();
    }
}
