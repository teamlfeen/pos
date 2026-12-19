<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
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
 * نقطة التأجير بشكل نقطة البيع (TAS-3004): وحدات مدة يعرّفها التاجر، ومعاينة السلة بالضريبة، وإصدار فاتورة الإيجار مع العقد،
 * والاستلام لكل سطر (الآن، لاحقًا، من موقع آخر)، وتسليم الباقي، والإرجاع بلا فاتورة ثانية إلا لما زاد.
 */
class RentalPosInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'شركة الفعاليات', 'phone' => '0553334444']);
        $this->actingAs($this->owner);
        $this->post(route('rentals.items.store'), ['name' => 'خيمة', 'tracking' => 'quantity', 'quantity' => 5, 'rate_day' => 100, 'deposit' => 40,
            'custom_rates' => [['name' => 'نصف يوم', 'name_en' => 'Half day', 'count' => 12, 'per' => 'hour', 'price' => 60], ['name' => 'نهاية الأسبوع', 'count' => 2, 'per' => 'day', 'price' => 150]]])
            ->assertSessionHasNoErrors();
        $this->post(route('rentals.items.store'), ['name' => 'كشاف', 'tracking' => 'quantity', 'quantity' => 4, 'rate_day' => 30])->assertSessionHasNoErrors();
    }

    private function item(string $name): RentalItem
    {
        return RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', $name)->firstOrFail();
    }

    private function when(Carbon $at): string
    {
        return $at->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    }

    public function test_merchant_units_are_saved_and_priced(): void
    {
        $tent = $this->item('خيمة');
        $this->assertSame(['day', 'x1', 'x2'], array_keys($tent->pricing()));
        $this->assertSame([12, 48], [$tent->pricing()['x1']['hours'], $tent->pricing()['x2']['hours']]);
        $from = now()->startOfHour();
        // 12 ساعة: نصف يوم (60) أرخص من يوم (100)، ويومان: نهاية الأسبوع (150) أرخص من يومين (200)
        $this->assertEquals(60, Rentals::quote($tent, $from, $from->copy()->addHours(12))['amount']);
        $q = Rentals::quote($tent, $from, $from->copy()->addHours(60));
        $this->assertEquals(210, $q['amount']); // نهاية الأسبوع + نصف يوم
        $this->assertSame('نهاية الأسبوع ونصف يوم', $q['breakdown']);
        // بالوحدة المختارة: 3 أيام بنصف اليوم = 6 × 60
        $this->assertEquals(360, Rentals::quote($tent, $from, $from->copy()->addDays(3), 'x1')['amount']);
        // التعديل يبقي المفاتيح، والوحدة الناقصة مرفوضة
        $this->put(route('rentals.items.update', $tent), ['name' => 'خيمة', 'tracking' => 'quantity', 'quantity' => 5, 'rate_day' => 100,
            'custom_rates' => [['key' => 'x2', 'name' => 'نهاية الأسبوع', 'count' => 2, 'per' => 'day', 'price' => 140]]])->assertSessionHasNoErrors();
        $this->assertSame(['day', 'x2'], array_keys($tent->fresh()->pricing()));
        $this->put(route('rentals.items.update', $tent), ['name' => 'خيمة', 'tracking' => 'quantity', 'quantity' => 5, 'rate_day' => 100,
            'custom_rates' => [['name' => 'ساعتان', 'count' => 2, 'per' => 'hour']]])->assertSessionHasErrors('custom_rates.0.name');
        $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->assertSee('نهاية الأسبوع');
    }

    public function test_preview_returns_lines_and_invoice_totals(): void
    {
        $from = now()->addDay()->startOfHour();
        $j = $this->postJson(route('rentals.pos.preview', $this->register), [
            'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addHours(12)), 'discount' => 10,
            'lines' => [['item_id' => $this->item('خيمة')->id, 'quantity' => 2, 'period' => 'auto'], ['item_id' => $this->item('كشاف')->id, 'quantity' => 1, 'fulfilment' => 'delivery']],
            'delivery_fee' => 25,
        ])->assertOk()->json();
        $this->assertEquals([120, 30], array_column($j['lines'], 'amount'));
        $this->assertSame([150.0, 10.0, 25.0, 80.0], [(float) $j['rent'], (float) $j['discount'], (float) $j['delivery'], (float) $j['security']]);
        $this->assertEqualsWithDelta($j['net'] + $j['vat'], $j['total'], 0.01);
        // أكثر من المتاح: رسالة بلا حفظ
        $this->postJson(route('rentals.pos.preview', $this->register), ['starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()),
            'lines' => [['item_id' => $this->item('كشاف')->id, 'quantity' => 9]]])->assertStatus(422)->assertJsonPath('error', __('المتاح من «:name» في هذه الفترة :n قطعة فقط.', ['name' => 'كشاف', 'n' => 4]));
        $this->assertSame(0, RentalContract::count());
    }

    public function test_checkout_issues_the_rent_invoice_with_the_contract_and_hands_over_per_line(): void
    {
        $from = now()->subMinutes(5)->startOfMinute();
        $other = Location::whereIn('branch_id', $this->owner->branchIds())->where('id', '!=', $this->register->location_id)->first()
            ?? Location::create(['branch_id' => $this->register->branch_id, 'name' => 'مستودع المعدات', 'is_active' => true]);
        $lines = [['item_id' => $this->item('خيمة')->id, 'quantity' => 2, 'period' => 'x1'], ['item_id' => $this->item('كشاف')->id, 'quantity' => 1, 'fulfilment' => 'later'],
            ['item_id' => $this->item('كشاف')->id, 'quantity' => 1, 'fulfilment' => 'location', 'location_id' => $other->id]];
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), ['starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()), 'lines' => $lines])->json();
        $j = $this->postJson(route('rentals.pos.checkout', $this->register), [
            'mode' => 'invoice', 'party_id' => $this->party->id, 'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()), 'lines' => $lines,
            'payments' => [['method' => 'cash', 'amount' => $pv['total'], 'tendered' => 500]], 'pickup_now' => 1, 'method' => 'cash',
        ])->assertOk()->json();
        $c = RentalContract::with('lines')->latest('id')->firstOrFail();
        $invoice = Invoice::findOrFail($c->rent_invoice_id);
        $this->assertSame($invoice->number, $j['invoice']['number']);
        $this->assertEqualsWithDelta($pv['total'], (float) $invoice->total, 0.01);
        $this->assertSame($c->id, $invoice->meta['rental']);
        // 2 خيمة × يوم بنصف اليوم (2 × 60) = 240، وكشافان × 30
        $this->assertSame([300.0, 'active', 80.0], [(float) $c->rent_total, $c->status, (float) $c->security_paid]);
        $this->assertSame([true, false, false], $c->lines->map(fn ($l) => $l->handed_at !== null)->all());
        $this->assertSame([null, 'later', 'later'], $c->lines->pluck('fulfilment')->all());
        $this->assertSame($other->id, $c->lines[2]->location_id);
        $this->assertSame([240.0, 30.0, 30.0], $c->lines->map(fn ($l) => (float) $l->invoiced)->all());
        $this->assertEquals(80, CashMovement::where('category', 'rental_security')->sum('amount'));

        // تسليم الباقي من العقد، ثم الإرجاع في الموعد: لا فاتورة ثانية، ويُرد التأمين كاملًا
        $this->get(route('rentals.show', $c))->assertOk()->assertSee(__('بانتظار التسليم'))->assertSee($invoice->number);
        $this->post(route('rentals.pickup', $c), ['lines' => [$c->lines[1]->id]])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertCount(1, $c->fresh()->lines->whereNull('handed_at'));
        $this->post(route('rentals.pickup', $c), [])->assertSessionHasNoErrors();
        $this->assertCount(0, $c->fresh()->lines->whereNull('handed_at'));
        $this->post(route('rentals.return', $c), ['cash_register_id' => $this->register->id, 'use_security' => 1, 'refund_method' => 'cash'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['returned', null, 80.0], [$c->status, $c->invoice_id, (float) $c->security_refunded]);
    }

    public function test_extension_after_the_rent_invoice_bills_only_the_added_rent(): void
    {
        $from = now()->subMinutes(5)->startOfMinute();
        $line = ['item_id' => $this->item('كشاف')->id, 'quantity' => 2, 'period' => 'day'];
        $base = ['starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()), 'lines' => [$line]];
        $total = $this->postJson(route('rentals.pos.preview', $this->register), $base)->json('total');
        $this->postJson(route('rentals.pos.checkout', $this->register), $base + ['mode' => 'invoice', 'party_id' => $this->party->id,
            'payments' => [['method' => 'credit', 'amount' => $total]], 'pickup_now' => 1])->assertOk();
        $c = RentalContract::latest('id')->firstOrFail();
        $this->post(route('rentals.extend', $c), ['ends_at' => $this->when($c->ends_at->copy()->addDay())])->assertSessionHasNoErrors();
        $this->post(route('rentals.return', $c), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'amount' => 100, 'payments' => [['method' => 'cash', 'amount' => 100]]]);
        $c->refresh();
        $this->assertSame('returned', $c->status);
        $back = Invoice::with('items')->findOrFail($c->invoice_id);
        $this->assertCount(1, $back->items);
        $this->assertEquals(60, (float) $back->items[0]->line_total);
    }

    public function test_reserve_mode_still_takes_a_down_payment_without_an_invoice(): void
    {
        $from = now()->addDays(3)->startOfHour();
        $this->postJson(route('rentals.pos.checkout', $this->register), ['mode' => 'reserve', 'party_id' => $this->party->id, 'starts_at' => $this->when($from),
            'ends_at' => $this->when($from->copy()->addDay()), 'lines' => [['item_id' => $this->item('خيمة')->id]], 'down_amount' => 50, 'method' => 'cash'])
            ->assertOk()->assertJsonPath('invoice', null);
        $c = RentalContract::latest('id')->firstOrFail();
        $this->assertSame(['reserved', 50.0, null], [$c->status, (float) $c->down_payment, $c->rent_invoice_id]);
    }
}
