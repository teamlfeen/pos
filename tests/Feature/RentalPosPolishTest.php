<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\RentalContract;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\Rentals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * نقطة التأجير (TAS-3029، طلبات حسن #99–#102 و#116 و#117): تبويبا «إصدار عقد» و«فاتورة وعقد» بطرق دفع نقطة البيع وأكثر من طريقة،
 * والمدفوع الزائد على الإيجار تأمين محتجز، والعقد المطبوع بالمبلغ المدفوع فعلًا، وعنوان التوصيل من عناوين العميل، وخصم السطر والعقد،
 * والإرجاع الجزئي، وشاشة بلا تكرار بزر «تعليق» وتسعير يوم وأسبوع وشهر فقط.
 */
class RentalPosPolishTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $party;

    private RentalItem $chair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'شركة المناسبات', 'phone' => '0553334444']);
        $this->actingAs($this->owner);
        $this->post(route('rentals.items.store'), ['name' => 'كرسي فاخر', 'tracking' => 'quantity', 'quantity' => 6, 'rate_day' => 100, 'rate_week' => 500, 'deposit' => 50])->assertSessionHasNoErrors();
        $this->chair = RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', 'كرسي فاخر')->firstOrFail();
    }

    private function at(Carbon $d): string
    {
        return $d->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    }

    private function cart(array $extra = [], int $qty = 1, string $ful = 'later', ?Carbon $from = null): array
    {
        $from ??= now()->addHours(2)->startOfHour();

        return ['party_id' => $this->party->id, 'starts_at' => $this->at($from), 'ends_at' => $this->at($from->copy()->addDay()),
            'lines' => [['item_id' => $this->chair->id, 'quantity' => $qty, 'period' => 'day', 'fulfilment' => $ful]]] + $extra;
    }

    private function terminal(): PaymentTerminal
    {
        return PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->get()->first(fn ($t) => ! $t->isIntegrated())
            ?? PaymentTerminal::create(['branch_id' => $this->register->branch_id, 'name' => 'جهاز', 'terminal_id' => '69999999', 'is_active' => true]);
    }

    public function test_contract_tab_splits_payments_and_keeps_the_excess_over_rent_as_security(): void
    {
        $total = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart([], 2))->assertOk()->json('total');
        $card = $this->terminal();
        // نقد 150 وشبكة بالباقي + 100: الإيجار عربون، والزائد (100) تأمين محتجز
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract', 'payments' => [
            ['method' => 'cash', 'amount' => 150, 'tendered' => 200],
            ['method' => 'card', 'amount' => $total - 150 + 100, 'payment_terminal_id' => $card->id, 'reference' => '778899'],
        ]], 2))->assertOk()->assertJsonPath('invoice', null)->assertJsonPath('contract.status', 'reserved');
        $c = RentalContract::firstOrFail();
        $this->assertEqualsWithDelta($total, (float) $c->down_payment, 0.01);
        $this->assertEqualsWithDelta(100, (float) $c->security_paid, 0.01);
        $this->assertEqualsWithDelta($total + 100, $c->paidTotal(), 0.01);
        $this->assertEquals(100, CashMovement::where('category', 'rental_security')->sum('amount'));

        // العقد المطبوع: «المبلغ المدفوع» بالقيمة الفعلية، والتأمين المسترد هو المحتجز فعلًا (#117)
        $html = $this->get(route('rentals.print', $c))->assertOk()->getContent();
        $this->assertStringContainsString('المبلغ المدفوع', $html);
        $this->assertStringNotContainsString('العربون المدفوع', $html);
        $this->assertMatchesRegularExpression('/التأمين المسترد<\/td><td[^>]*>100\.00/u', $html);

        // التسليم لا يطلب التأمين مرة أخرى (المطلوب 100 = المحتجز)، والفاتورة يُخصم منها العربون كله
        $this->post(route('rentals.pickup', $c), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $inv = Invoice::findOrFail($c->fresh()->rent_invoice_id);
        $this->assertEqualsWithDelta($total, (float) $inv->payments()->where('method', 'deposit')->sum('amount'), 0.01);
        $this->assertEquals(100, CashMovement::where('category', 'rental_security')->sum('amount'));
    }

    public function test_unpaid_security_is_not_printed_and_credit_needs_the_invoice_tab(): void
    {
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract', 'payments' => [['method' => 'credit', 'amount' => 100]]]))
            ->assertStatus(422)->assertJsonValidationErrors('payments');
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract', 'payments' => []]))->assertOk();
        $html = $this->get(route('rentals.print', RentalContract::firstOrFail()))->assertOk()->getContent();
        $this->assertStringNotContainsString('التأمين المسترد', $html);
        $this->assertMatchesRegularExpression('/المبلغ المدفوع<\/td><td[^>]*>0\.00/u', $html);
    }

    public function test_invoice_tab_issues_the_invoice_now_and_hands_over_with_security_from_the_same_payments(): void
    {
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart([], 2, 'now', now()->subMinutes(5)))->assertOk()->json();
        $base = $this->cart(['mode' => 'invoice', 'pickup_now' => 1, 'with_security' => 1], 2, 'now', now()->subMinutes(5));
        // الدفعات لا تغطي التأمين: لا تسليم ولا تحصيل نقدي ضمني
        $this->postJson(route('rentals.pos.checkout', $this->register), $base + ['payments' => [['method' => 'cash', 'amount' => $pv['total'], 'tendered' => $pv['total']]]])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->assertSame(0, RentalContract::count());

        $this->postJson(route('rentals.pos.checkout', $this->register), $base + ['payments' => [
            ['method' => 'cash', 'amount' => 50, 'tendered' => 50],
            ['method' => 'card', 'amount' => $pv['total'] + $pv['security'] - 50, 'payment_terminal_id' => $this->terminal()->id],
        ]])->assertOk()->assertJsonPath('contract.status', 'active');
        $c = RentalContract::firstOrFail();
        $inv = Invoice::findOrFail($c->rent_invoice_id);
        $this->assertEqualsWithDelta($pv['total'], (float) $inv->total, 0.01);
        $this->assertEqualsWithDelta($pv['total'], (float) $inv->payments()->sum('amount'), 0.01);
        $this->assertEqualsWithDelta(100, (float) $c->security_paid, 0.01);
        $this->assertEqualsWithDelta($pv['total'] + 100, $c->paidTotal(), 0.01);
    }

    public function test_invoice_tab_without_handover_still_issues_the_invoice(): void
    {
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart())->assertOk()->json();
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'invoice', 'payments' => [['method' => 'cash', 'amount' => $pv['total'] + 30, 'tendered' => $pv['total'] + 30]]]))
            ->assertOk()->assertJsonPath('contract.status', 'reserved');
        $c = RentalContract::firstOrFail();
        $this->assertNotNull($c->rent_invoice_id);
        $this->assertEqualsWithDelta(30, (float) $c->security_paid, 0.01);
        $this->assertEqualsWithDelta(0, (float) $c->down_payment, 0.01);
    }

    public function test_line_and_contract_discounts_as_percent_or_amount(): void
    {
        $cart = $this->cart(['discount' => 10, 'discount_type' => 'pct'], 2);
        $cart['lines'][0] += ['discount' => 25, 'discount_type' => 'pct'];
        // 2 × 100 = 200، خصم السطر 25% = 50، ثم 10% من الباقي (150) = 15
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $cart)->assertOk()->json();
        $this->assertEqualsWithDelta(65, $pv['discount'], 0.01);
        $this->assertEqualsWithDelta(50, $pv['lines'][0]['discount'], 0.01);
        $this->postJson(route('rentals.pos.checkout', $this->register), $cart + ['mode' => 'invoice', 'payments' => [['method' => 'credit', 'amount' => $pv['total']]]])->assertOk();
        $c = RentalContract::with('lines')->firstOrFail();
        $this->assertEqualsWithDelta(65, (float) $c->discount, 0.01);
        $this->assertEqualsWithDelta(50, (float) $c->lines[0]->discount, 0.01);
        $this->assertEqualsWithDelta($pv['total'], (float) Invoice::findOrFail($c->rent_invoice_id)->total, 0.01);

        // المبلغ لا يتجاوز الإيجار
        $this->assertSame(200.0, Rentals::discountAmount(500, 'amount', 200));
        $this->assertSame(200.0, Rentals::discountAmount(150, 'pct', 200));
    }

    public function test_delivery_address_comes_from_the_saved_customer_addresses(): void
    {
        $addr = $this->postJson(route('pos.addresses.store', ['party' => $this->party->id]), ['label' => 'قاعة الاحتفالات', 'city' => 'الرياض', 'district' => 'الملقا', 'street' => 'طريق أنس بن مالك'])
            ->assertCreated()->json('address');
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'عميل آخر']);
        $foreign = $this->postJson(route('pos.addresses.store', ['party' => $other->id]), ['label' => 'بيت', 'city' => 'جدة'])->assertCreated()->json('address');

        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract', 'address_id' => $foreign['id'], 'delivery_fee' => 40], 1, 'delivery'))
            ->assertStatus(422)->assertJsonValidationErrors('address_id');
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract', 'delivery_fee' => 40], 1, 'delivery'))
            ->assertStatus(422)->assertJsonValidationErrors('delivery_address');
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'contract', 'address_id' => $addr['id'], 'delivery_fee' => 40], 1, 'delivery'))->assertOk();
        $c = RentalContract::firstOrFail();
        $this->assertSame('delivery', $c->fulfilment);
        $this->assertStringContainsString('قاعة الاحتفالات', $c->delivery_address);
        $this->assertStringContainsString('الملقا', $c->delivery_address);
        $this->assertNotNull($c->party_address_id);
        $this->assertEquals(40, (float) $c->delivery_fee);
    }

    public function test_partial_return_keeps_the_contract_on_the_rest_and_bills_each_line_to_its_own_return(): void
    {
        // منتصف النهار بتوقيت العرض: العقد يبدأ قبل 5 دقائق، فبعد منتصف الليل مباشرة ينتهي اليوم لا غدًا فيخلو تقويم الغد
        $this->travelTo(now(config('app.display_timezone'))->setTime(12, 0));
        $from = now()->subMinutes(5)->startOfMinute();
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart([], 5, 'now', $from))->assertOk()->json();
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'invoice', 'pickup_now' => 1, 'with_security' => 1,
            'payments' => [['method' => 'cash', 'amount' => $pv['total'] + $pv['security'], 'tendered' => $pv['total'] + $pv['security']]]], 5, 'now', $from))->assertOk();
        $c = RentalContract::with('lines')->firstOrFail();
        $line = $c->lines[0];
        $this->assertSame([5, 'active', 250.0], [(int) $line->quantity, $c->status, (float) $c->security_paid]);
        $this->assertSame(1, Rentals::available($this->chair, now(), now()->addHour())['count']);

        // يرجع 3 في الموعد: يُقسم السطر، ولا فاتورة (الإيجار مفوتر)، ولا يُرد التأمين بعد
        $this->post(route('rentals.return', $c), ['cash_register_id' => $this->register->id, 'use_security' => 1,
            'lines' => [$line->id => ['return' => 1, 'quantity' => 3, 'condition' => 'ok']]])->assertSessionHasNoErrors()->assertSessionHas('status');
        $c->refresh()->load('lines');
        $this->assertSame('active', $c->status);
        $this->assertSame([3, 2], $c->lines->sortBy('id')->pluck('quantity')->map(fn ($q) => (int) $q)->values()->all());
        $this->assertSame([true, false], $c->lines->sortBy('id')->map(fn ($l) => $l->returned_at !== null)->values()->all());
        $this->assertEqualsWithDelta(300, (float) $c->lines->sortBy('id')->first()->amount, 0.01);
        $this->assertEqualsWithDelta(0, (float) $c->security_refunded, 0.01);
        $this->assertSame(4, Rentals::available($this->chair, now(), now()->addHour())['count']);
        // تقويم التوفر يتبع إرجاع السطر لا العقد: غدًا القطعتان الباقيتان فقط (TAS-3029)
        $fleet = $this->chair->fresh()->fleet();
        $cal = $this->get(route('rentals.calendar', ['from' => now(config('app.display_timezone'))->addDay()->toDateString(), 'days' => 7]))->assertOk();
        $cal->assertSee('>2/'.$fleet.'<', false)->assertDontSee('>5/'.$fleet.'<', false);

        // الباقي يرجع بعد الموعد بساعتين (بعد مهلة الساعة): التأخير يوم على القطعتين فقط، ويُخصم من التأمين، ويُرد الباقي ويُغلق العقد
        $this->travelTo($c->ends_at->copy()->addHours(2));
        $rest = $c->lines->whereNull('returned_at')->first();
        $this->assertSame([$rest->id], array_keys(Rentals::lateFees($c, now())));
        $this->post(route('rentals.return', $c), ['cash_register_id' => $this->register->id, 'use_security' => 1, 'refund_method' => 'cash'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('returned', $c->status);
        $this->assertEqualsWithDelta(200, (float) $c->late_fee, 0.01);
        $late = Invoice::findOrFail($c->invoice_id);
        $this->assertEqualsWithDelta((float) $late->total, (float) $c->security_applied, 0.01);
        $this->assertEqualsWithDelta(250, (float) $c->security_applied + (float) $c->security_refunded, 0.01);
        $this->assertSame($late->id, $rest->fresh()->return_invoice_id);
    }

    public function test_point_screen_has_no_duplicate_new_button_a_hold_button_and_day_week_month_only(): void
    {
        $html = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('RP.park()', $html);
        $this->assertStringNotContainsString('onclick="RP.newTab()"', $html);
        // نوع العقد: «تسليم فوري» ثم «حجز فقط» (TAS-3232)
        $this->assertStringContainsString('data-flow="deliver"', $html);
        $this->assertLessThan(strpos($html, 'data-flow="reserve"'), strpos($html, 'data-flow="deliver"'));
        $this->assertStringNotContainsString('id="qKind"', $html);
        $this->assertStringNotContainsString('id="q-addr"', $html);
        // وحدة المدة: يوم وأسبوع وشهر فقط، والافتراضي يوم
        preg_match('/<select id="rp-unit"[^>]*>(.*?)<\/select>/su', $html, $m);
        $this->assertSame(3, substr_count($m[1], '<option'));
        $this->assertStringContainsString('selected', $m[1]);
        // العرض الكامل كنقطة البيع: القائمة الجانبية مطوية
        $this->assertMatchesRegularExpression('/<html[^>]*class="[^"]*nav-rail/', $html);
    }

    public function test_contract_discount_and_note_live_in_the_summary_and_the_mobile_bar_uses_the_brand_color(): void
    {
        $html = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->getContent();
        // الخصم والملاحظة في الملخص الجانبي بنافذتين منبثقتين كنقطة البيع (طلب حسن 05/12)
        $side = substr($html, strpos($html, 'id="sideCard"'), strpos($html, 'id="sideFoot"') - strpos($html, 'id="sideCard"'));
        $this->assertStringContainsString('id="cdBtn"', $side);
        $this->assertStringContainsString('onclick="RP.discount()"', $side);
        $this->assertStringContainsString('id="noteAdd"', $side);
        $this->assertStringContainsString('id="noteShow"', $side);
        $this->assertStringContainsString('id="noteDlg"', $html);
        // نافذة الدفع بلا خصم وبلا ملاحظة، والتأمين المسترد باقٍ فيها
        preg_match('/<dialog id="payDlg".*?<\/dialog>/su', $html, $pay);
        $this->assertStringNotContainsString('id="q-disc"', $pay[0]);
        $this->assertStringNotContainsString('id="q-notes"', $pay[0]);
        $this->assertStringContainsString('id="q-sec"', $pay[0]);
        // شريط الجوال: زر الدفع بلون العلامة لا بالأسود الثابت
        preg_match('/<div[^>]*id="rpBar".*?<\/div>/su', $html, $bar);
        $this->assertStringContainsString('btn btn-primary', $bar[0]);
        $this->assertStringNotContainsString('bg-slate-900 p-2', $bar[0]);
        // قائمة «الإجراءات» على الجوال تبدأ من طرف الزر، وفيها الطباعة والوردية
        preg_match('/<details[^>]*data-rp-actions.*?<\/details>/su', $html, $act);
        $this->assertStringContainsString('start-0', $act[0]);
        $this->assertStringContainsString('RP.reprintLast()', $act[0]);
        $this->assertStringContainsString(route('sessions.show', $this->register->openSession), $act[0]);
        // المدة تُعرض بالأيام لا بالساعات (طلب حسن 05/12): «77 يومًا»
        $this->assertStringNotContainsString("__('المدة :n ساعة", $html);
        $this->assertStringContainsString("__(':n يومًا')", $html);
    }

    public function test_summary_note_reaches_the_contract(): void
    {
        $cart = $this->cart(['notes' => 'التسليم عند البوابة الشمالية'], 1);
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $cart)->assertOk()->json();
        $this->postJson(route('rentals.pos.checkout', $this->register), $cart + ['mode' => 'invoice', 'payments' => [['method' => 'credit', 'amount' => $pv['total']]]])->assertOk();
        $this->assertSame('التسليم عند البوابة الشمالية', RentalContract::firstOrFail()->notes);
    }
}
