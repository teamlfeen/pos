<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\PrepaymentService;
use App\Support\Addons;
use App\Support\SalesPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** البيع على الحساب بتاريخ استحقاق، ورصيد العميل المقدم، وتسمية «اشترِ الآن وادفع لاحقًا» (TAS-2950) */
class CreditDueDateAndBalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $client;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-DUE', 'name' => 'عميل الآجل', 'phone' => '0551234567', 'is_customer' => true]);
        $this->product = Product::where('type', 'stock')->firstOrFail();
        $this->product->update(['price' => 100]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function sell(array $payments)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->client->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => $payments]);
    }

    private function today(int $days = 0): string
    {
        return now(config('app.display_timezone'))->addDays($days)->toDateString();
    }

    /** إجمالي فاتورة الصنف الواحد (بالضريبة) من بيع نقدي */
    private function total(): float
    {
        return (float) $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]]])->assertCreated()->json('total');
    }

    public function test_cashier_due_date_is_saved_and_shown_on_the_invoice(): void
    {
        $id = $this->sell([['method' => 'credit', 'amount' => $this->total(), 'due_date' => $this->today(45)]])->assertCreated()->json('id');

        $invoice = Invoice::findOrFail($id);
        $this->assertSame($this->today(45), $invoice->due_date->toDateString());
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee($this->today(45));
        // تبويب «أعمار الرصيد» يفتح الفاتورة بمعرّفها العام (كان /invoices/{id} الرقمي ← 404)
        $this->actingAs($this->owner)->get(route('parties.show', $this->client))->assertOk()
            ->assertSee('href="'.route('invoices.show', $invoice).'"', false)->assertDontSee('href="'.url('/invoices/'.$invoice->id).'"', false);
    }

    public function test_default_due_date_comes_from_customer_terms_then_the_setting_and_bad_dates_are_refused(): void
    {
        $amount = $this->total();

        // بلا مدة في ملف العميل ولا إعداد = يوم الفاتورة
        $this->assertSame($this->today(), Invoice::findOrFail($this->sell([['method' => 'credit', 'amount' => $amount]])->json('id'))->due_date->toDateString());

        $this->actingAs($this->owner)->put(route('sales-policies.update', 'pos'), ['credit' => 1, 'bnpl' => 1, 'customer_prompt' => 'off', 'credit_days' => 20])->assertSessionHasNoErrors();
        $this->assertSame(20, SalesPolicy::for($this->owner->establishment->fresh())['pos']['credit_days']);
        $this->assertSame($this->today(20), Invoice::findOrFail($this->sell([['method' => 'credit', 'amount' => $amount]])->json('id'))->due_date->toDateString());

        $this->client->update(['payment_terms_days' => 60]);
        $this->assertSame($this->today(60), Invoice::findOrFail($this->sell([['method' => 'credit', 'amount' => $amount]])->json('id'))->due_date->toDateString());

        $this->sell([['method' => 'credit', 'amount' => $amount, 'due_date' => $this->today(-1)]])->assertStatus(422);
        $this->sell([['method' => 'credit', 'amount' => $amount, 'due_date' => now()->addYears(3)->toDateString()]])->assertStatus(422);
        $this->sell([['method' => 'credit', 'amount' => $amount, 'due_date' => '2026-02-30']])->assertStatus(422);
        // التاريخ لا يُعتد به لغير الآجل
        $cash = Invoice::findOrFail($this->sell([['method' => 'cash', 'amount' => $amount, 'due_date' => $this->today(5)]])->assertCreated()->json('id'));
        $this->assertNull($cash->due_date);
    }

    public function test_the_till_knows_the_customer_terms_and_offers_the_due_date_in_the_quick_payment(): void
    {
        $this->client->update(['payment_terms_days' => 30]);
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$this->client->id.'"[^>]*data-terms="30"/', $html);
        $this->assertStringContainsString('id="qDueDate"', $html);
    }

    public function test_prepaid_balance_is_paid_in_and_used_at_the_till_with_balanced_books(): void
    {
        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_unique([...(Addons::enabled($est)), 'deposits']))]);
        $this->actingAs($this->owner)->get(route('parties.show', $this->client))->assertOk()->assertSee('data-add-balance', false)->assertSee(route('deposits.index', ['new' => $this->client->id]), false);
        $this->actingAs($this->owner)->get(route('deposits.index', ['new' => $this->client->id]))->assertOk()->assertSee("openForm('dlg-deposit', {party_id: {$this->client->id}})", false);

        $this->actingAs($this->owner)->post(route('deposits.store'), ['party_id' => $this->client->id, 'amount' => 500, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(500, app(PrepaymentService::class)->available($this->client->fresh()), 0.01);

        $amount = $this->total();
        $this->sell([['method' => 'deposit', 'amount' => $amount]])->assertCreated();
        $this->assertEqualsWithDelta(500 - $amount, app(PrepaymentService::class)->available($this->client->fresh()), 0.01);
        // أكثر من الرصيد يُرفض
        $this->sell([['method' => 'deposit', 'amount' => $amount + 1000]])->assertStatus(422);

        // المخزون عُدّل مباشرة في الإعداد فلا يُفحص هنا؛ القيود وأرصدة العملاء والتزام الرصيد المقدم يجب أن تتطابق
        Artisan::call('accounting:check');
        $out = Artisan::output();
        foreach (['توازن القيود', 'أرصدة العملاء والموردين', 'التزام العربون'] as $check) {
            $this->assertStringNotContainsString('✗ '.$check, $out, $out);
        }
    }

    public function test_bnpl_is_named_buy_now_pay_later_in_settings_and_payment_methods(): void
    {
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()->assertSee('«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)')->assertDontSee('«الدفع الآجل»');
        $this->actingAs($this->owner)->get(route('accounts'))->assertOk()->assertSee('اشترِ الآن وادفع لاحقًا (تابي وتمارا)')->assertDontSee('الدفع الآجل');
    }
}
