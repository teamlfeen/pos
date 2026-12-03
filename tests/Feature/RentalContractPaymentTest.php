<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\RentalContract;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\Rentals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * طلبات حسن 03/12 (TAS-3009): العقد يصدر بدفع أو بدونه حسب إعداد التاجر (#68)، وفاتورة الإيجار تصدر عند تسليم المعدات
 * ويُخصم منها المدفوع عند العقد، وطرق الدفع في نقطة التأجير كنقطة البيع (#70)، والبطاقات في وضع اللمس فقط (#67).
 */
class RentalContractPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $party;

    private RentalItem $tent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'مؤسسة الحفلات', 'phone' => '0551112222']);
        $this->actingAs($this->owner);
        $this->post(route('rentals.items.store'), ['name' => 'خيمة', 'tracking' => 'quantity', 'quantity' => 3, 'rate_day' => 100, 'deposit' => 50])->assertSessionHasNoErrors();
        $this->tent = RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', 'خيمة')->firstOrFail();
    }

    private function cart(array $extra = [], string $ful = 'later'): array
    {
        $from = now()->addHours(2)->startOfHour();
        $at = fn (Carbon $d) => $d->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');

        return ['party_id' => $this->party->id, 'starts_at' => $at($from), 'ends_at' => $at($from->copy()->addDay()),
            'lines' => [['item_id' => $this->tent->id, 'quantity' => 1, 'period' => 'auto', 'fulfilment' => $ful]]] + $extra;
    }

    private function setting(string $v): void
    {
        $this->put(route('rentals.settings'), ['grace_hours' => 1, 'late_multiplier' => 1, 'contract_payment' => $v])->assertSessionHasNoErrors();
        $this->assertSame($v, Rentals::settings($this->owner->establishment->fresh())['contract_payment']);
    }

    public function test_contract_without_payment_follows_the_merchant_setting(): void
    {
        $this->setting('required');
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'reserve', 'down_amount' => 0]))->assertStatus(422)->assertJsonValidationErrors('down_amount');
        $this->assertSame(0, RentalContract::count());

        $this->setting('optional');
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'reserve', 'down_amount' => 0]))->assertOk()
            ->assertJsonPath('invoice', null)->assertJsonPath('contract.status', 'reserved');
        $c = RentalContract::firstOrFail();
        $this->assertNull($c->rent_invoice_id);

        // التسليم من العقد: تصدر فاتورة الإيجار الآن (توقيع الاستلام) وتُدفع بطريقة التسليم
        $this->post(route('rentals.pickup', $c), ['amount' => 50, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('active', $c->status);
        $inv = Invoice::findOrFail($c->rent_invoice_id);
        $this->assertEqualsWithDelta((float) $inv->total, (float) $inv->payments()->where('method', 'cash')->sum('amount'), 0.01);
    }

    public function test_paying_now_without_handover_keeps_the_money_and_invoices_at_pickup(): void
    {
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart())->assertOk()->json();
        // «إصدار عقد» (طلب حسن #116): العقد وحده، والمدفوع يُخصم من فاتورة التسليم
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract',
            'payments' => [['method' => 'cash', 'amount' => $pv['total'], 'tendered' => $pv['total']]]]))->assertOk()->assertJsonPath('invoice', null);
        $c = RentalContract::firstOrFail();
        $this->assertEqualsWithDelta($pv['total'], (float) $c->down_payment, 0.01);
        $this->assertNull($c->rent_invoice_id);

        $this->post(route('rentals.pickup', $c), ['amount' => 50, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $inv = Invoice::findOrFail($c->fresh()->rent_invoice_id);
        $this->assertEqualsWithDelta($pv['total'], (float) $inv->total, 0.01);
        $this->assertEqualsWithDelta($pv['total'], (float) $inv->payments()->where('method', 'deposit')->sum('amount'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $inv->payments()->where('method', 'cash')->sum('amount'), 0.01);

        // الإرجاع في الموعد: لا فاتورة ثانية، والعربون لا يُخصم مرتين
        $this->travelTo($c->ends_at->copy()->subHour());
        $this->post(route('rentals.return', $c), ['use_security' => 1, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertNull($c->fresh()->invoice_id);
    }

    public function test_handover_at_the_point_issues_the_invoice_with_the_contract(): void
    {
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart([], 'now'))->assertOk()->json();
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'invoice', 'pickup_now' => 1, 'method' => 'cash',
            'payments' => [['method' => 'cash', 'amount' => $pv['total'], 'tendered' => $pv['total'] + 50]]], 'now'))->assertOk()->assertJsonPath('contract.status', 'active');
        $this->assertNotNull(RentalContract::firstOrFail()->rent_invoice_id);
    }

    public function test_payment_methods_match_the_pos_and_cards_follow_the_screen_mode(): void
    {
        $est = $this->owner->establishment_id;
        FinancialAccount::create(['establishment_id' => $est, 'name' => 'تابي', 'type' => 'bnpl', 'is_active' => true]);
        FinancialAccount::create(['establishment_id' => $est, 'name' => 'بنك الرياض', 'type' => 'bank', 'is_active' => true]);
        $html = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->getContent();
        // أزرار الطرق كنقطة البيع (طلب حسن #116)، لا قائمة منسدلة واحدة
        $this->assertStringNotContainsString('id="qKind"', $html);
        $this->assertStringContainsString('data-kind="bnpl" data-m="transfer"', $html);
        $this->assertStringContainsString('data-kind="bank" data-m="transfer"', $html);
        $this->assertStringNotContainsString('id="qMeth"', $html);
        // تابي حساب «اشترِ الآن وادفع لاحقًا» لا يظهر تحت التحويل البنكي: الحسابات تُصفّى بالنوع في السكربت
        $this->assertTrue(str_contains($html, '"type":"bnpl"') || str_contains($html, '\\u0022type\\u0022:\\u0022bnpl\\u0022'));
        // وضع لوحة المفاتيح (الافتراضي): البطاقات مخفية والبحث بقائمة؛ ووضع اللمس يظهرها
        $this->assertMatchesRegularExpression('/id="tilesBox" class="[^"]*hidden/', $html);
        \App\Support\UserPrefs::save($this->owner, ['pos_mode' => 'touch']);
        $html = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="tilesBox" class="[^"]*hidden/', $html);
        // لا زرّا خصم وملاحظة تحت العميل (#66)، والملاحظة تحت الإجمالي
        $this->assertStringNotContainsString('id="sideDisc"', $html);
        $this->assertStringContainsString('id="sideNoteT"', $html);
    }
}
