<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Plan;
use App\Models\RentalContract;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\Rentals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** إيجار المعدات (TAS-2755): التسعير، والتوفر ومنع التداخل، والحجز بعربون، والتسليم بالتأمين، والتمديد، والإرجاع بالرسوم، والفاتورة والقيود، والتقارير */
class RentalTest extends TestCase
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
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'مؤسسة البناء الحديث', 'phone' => '0551112233']);
        $this->actingAs($this->owner);
    }

    private function items(): array
    {
        $this->post(route('rentals.items.store'), ['name' => 'سقالة حديد', 'category' => 'سقالات', 'tracking' => 'quantity', 'quantity' => 10,
            'rate_day' => 20, 'rate_week' => 100, 'deposit' => 50, 'replacement_value' => 300])->assertSessionHasNoErrors();
        $this->post(route('rentals.items.store'), ['name' => 'مولد كهربائي', 'tracking' => 'serial', 'serials' => "GEN-1\nGEN-2",
            'rate_hour' => 30, 'rate_day' => 200, 'rate_week' => 1000, 'deposit' => 1000])->assertSessionHasNoErrors();

        return [RentalItem::where('name', 'سقالة حديد')->firstOrFail(), RentalItem::where('name', 'مولد كهربائي')->firstOrFail()];
    }

    private function when(Carbon $at): string
    {
        return $at->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    }

    private function contract(array $lines, Carbon $from, Carbon $to, array $extra = [])
    {
        return $this->post(route('rentals.store'), $extra + ['branch_id' => $this->register->branch_id, 'party_id' => $this->party->id,
            'starts_at' => $this->when($from), 'ends_at' => $this->when($to), 'fulfilment' => 'pickup', 'lines' => $lines]);
    }

    public function test_pricing_picks_the_cheapest_combination_or_the_chosen_period(): void
    {
        [$scaffold, $gen] = $this->items();
        $from = now()->startOfHour();
        // 10 أيام: أسبوع + 3 أيام (160) أرخص من أسبوعين (200) ومن 10 أيام (200)
        $q = Rentals::quote($scaffold, $from, $from->copy()->addDays(10));
        $this->assertSame([160.0, ['week' => 1, 'day' => 3]], [$q['amount'], $q['parts']]);
        $this->assertSame(200.0, Rentals::quote($scaffold, $from, $from->copy()->addDays(10), 'day')['amount']);
        // 5 ساعات للمولد: 150 بالساعة أرخص من يوم (200)، و9 ساعات = يوم (200) لا 270
        $this->assertSame(150.0, Rentals::quote($gen, $from, $from->copy()->addHours(5))['amount']);
        $this->assertSame(['day' => 1], Rentals::quote($gen, $from, $from->copy()->addHours(9))['parts']);
        // سعر غير معرّف للصنف
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Rentals::quote($scaffold, $from, $from->copy()->addHours(3), 'hour');
    }

    public function test_full_contract_lifecycle_with_fees_invoice_and_ledger(): void
    {
        [$scaffold, $gen] = $this->items();
        $from = now()->addHour()->startOfHour();
        $to = $from->copy()->addDays(10);
        $pay = ['cash_register_id' => $this->register->id, 'method' => 'cash'];

        // الحجز: 4 سقالات بأوفر سعر، والمولد (قطعة تلقائية)، وعربون 200
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 4], ['item_id' => $gen->id, 'unit_id' => $gen->units()->where('serial', 'GEN-1')->value('id')]], $from, $to,
            ['down_amount' => 200] + $pay)->assertSessionHasNoErrors();
        $c = RentalContract::firstOrFail();
        $this->assertStringStartsWith('RC-', $c->number);
        $this->assertSame(['reserved', 4 * 160 + 1600.0, 4 * 50 + 1000.0, 200.0], [$c->status, (float) $c->rent_total, (float) $c->security_amount, (float) $c->down_payment]);
        $this->assertSame('open', CustomerDeposit::findOrFail($c->customer_deposit_id)->status);

        // التوفر: المولد GEN-1 محجوز، و7 سقالات أكثر من المتبقي (6)، والمولد التلقائي يأخذ GEN-2 ثم لا يبقى شيء
        $this->contract([['item_id' => $gen->id, 'unit_id' => $gen->units()->where('serial', 'GEN-1')->value('id')]], $from->copy()->addDay(), $to)->assertSessionHasErrors('lines');
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 7]], $from->copy()->addDays(2), $from->copy()->addDays(3))->assertSessionHasErrors('lines');
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 6], ['item_id' => $gen->id]], $from->copy()->addDays(2), $from->copy()->addDays(3))->assertSessionHasNoErrors();
        $this->assertSame('GEN-2', RentalContract::latest('id')->first()->lines()->whereNotNull('rental_unit_id')->first()->unit->serial);
        $this->contract([['item_id' => $gen->id]], $from->copy()->addDays(2), $from->copy()->addDays(2)->addHours(5))->assertSessionHasErrors('lines');
        // بعد انتهاء العقدين: متاح
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 10]], $to->copy()->addDays(3), $to->copy()->addDays(4))->assertSessionHasNoErrors();

        // السعر والمتاح للنافذة
        $this->getJson(route('rentals.quote', ['item' => $scaffold->id, 'from' => $this->when($from->copy()->addDays(2)), 'to' => $this->when($from->copy()->addDays(3))]))
            ->assertOk()->assertJson(['amount' => 20, 'available' => 0]);

        // التسليم يحتاج تحصيل التأمين كاملًا
        $this->post(route('rentals.pickup', $c), ['amount' => 500] + $pay)->assertSessionHasErrors('amount');
        $this->post(route('rentals.pickup', $c), ['amount' => 1200] + $pay)->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['active', 1200.0], [$c->status, (float) $c->security_paid]);
        $this->assertSame(1200.0, (float) CashMovement::where('category', 'rental_security')->where('source_id', $c->id)->sum('amount'));
        // الفاتورة تصدر عند التسليم (طلب حسن #68): الإيجار والتوصيل، ويُخصم منها العربون 200
        $rentInv = Invoice::findOrFail($c->rent_invoice_id);
        $this->assertSame($c->id, $rentInv->meta['rental']);
        $this->assertEqualsWithDelta(200.0, (float) $rentInv->payments()->where('method', 'deposit')->sum('amount'), 0.001);

        // التمديد يعيد حساب الإيجار من البداية (12 يومًا)، ويرفض موعدًا أقدم
        $this->post(route('rentals.extend', $c), ['ends_at' => $this->when($to->copy()->subDay())])->assertSessionHasErrors('ends_at');
        $this->post(route('rentals.extend', $c), ['ends_at' => $this->when($to->copy()->addDays(2))])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame([4 * 200 + 2000.0, 1], [(float) $c->rent_total, count($c->extensions)]);
        // التمديد لا يتجاوز حجزًا لاحقًا لنفس الكمية (10 سقالات بعد 13 يومًا)
        $this->post(route('rentals.extend', $c), ['ends_at' => $this->when($to->copy()->addDays(3)->addHours(2))])->assertSessionHasErrors('lines');

        // التأخير: بعد الموعد بيومين صار متأخرًا
        $this->travelTo($c->ends_at->copy()->addDays(2));
        $this->get(route('rentals.index', ['state' => 'overdue']))->assertOk()->assertSee($c->number);
        $this->get(route('reports.show', 'rental-overdue'))->assertOk()->assertSee($c->number);
        $late = Rentals::lateFees($c->load('lines.item', 'establishment'), now());
        $this->assertSame(4 * 40 + 400.0, round(array_sum($late), 2));

        // الإرجاع: سقالة ناقصة (قيمة الاستبدال تلقائيًا) والمولد تالف برسوم 150، ويُخصم من العربون ثم التأمين والباقي نقدًا
        [$sl, $gl] = [$c->lines()->where('rental_item_id', $scaffold->id)->first(), $c->lines()->where('rental_item_id', $gen->id)->first()];
        $this->post(route('rentals.return', $c), ['lines' => [$sl->id => ['condition' => 'missing', 'missing_qty' => 1], $gl->id => ['condition' => 'damaged', 'damage_fee' => 150, 'note' => 'كسر في المقبض']],
            'use_security' => 1, 'amount' => 100000] + $pay)->assertSessionHasNoErrors();
        $c->refresh();
        $invoice = Invoice::findOrFail($c->invoice_id);
        $this->assertSame(['returned', 560.0, 450.0, 1200.0, 0.0], [$c->status, (float) $c->late_fee, (float) $c->damage_fee, (float) $c->security_applied, (float) $c->security_refunded]);
        $this->assertSame($c->id, $invoice->meta['rental']);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->payments()->where('method', 'deposit')->sum('amount'), 0.001); // خُصم من فاتورة التسليم
        $this->assertEqualsWithDelta(1200.0, (float) $invoice->payments()->where('method', 'rental_security')->sum('amount'), 0.001);
        $this->assertSame('maintenance', $gl->unit->fresh()->status);
        $this->assertSame(9, (int) $scaffold->fresh()->quantity);
        $this->assertStringContainsString($c->number, $invoice->notes);
        // صفحة العقد: الفاتورة وسند العربون يُطبعان في نافذة الصفحة (رابط طباعة في target=_blank)، و«فتح» ينقل إلى المستند
        $this->get(route('rentals.show', $c))->assertOk()
            ->assertSee(route('invoices.print', $invoice).'" target="_blank"', false)->assertSee(route('invoices.show', $invoice), false)
            ->assertSee(route('deposits.voucher', CustomerDeposit::findOrFail($c->customer_deposit_id)).'" target="_blank"', false);

        // القيود: الإيراد في إيرادات التأجير، والتأمين التزام صفّاه الخصم، والدفاتر متوازنة
        $acc = fn ($k) => LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $k)->value('id');
        $this->assertGreaterThan(0, -(float) JournalLine::where('ledger_account_id', $acc('rental_revenue'))->sum(\DB::raw('debit - credit')));
        $this->assertEqualsWithDelta(0.0, (float) JournalLine::where('ledger_account_id', $acc('rental_security'))->sum(\DB::raw('debit - credit')), 0.001);
        $this->artisan('accounting:check', ['establishment' => $this->owner->establishment_id])->assertExitCode(0);

        // الشاشات والطباعة والتقارير
        $this->get(route('rentals.show', $c))->assertOk()->assertSee($invoice->number)->assertSee('كسر في المقبض');
        $this->get(route('rentals.print', $c))->assertOk()->assertSee($c->number)->assertSee('الشروط والأحكام')->assertSee('GEN-1');
        $this->get(route('rentals.calendar'))->assertOk()->assertSee('GEN-2');
        $this->get(route('reports.show', ['rental-revenue', 'range' => 'today']))->assertOk()->assertSee('سقالة حديد')->assertSee('560.00');
        $this->get(route('reports.show', ['rental-utilization', 'range' => 'month']))->assertOk()->assertSee('مولد كهربائي');
    }

    public function test_contracts_list_shows_the_issue_date_and_filters(): void
    {
        [$scaffold] = $this->items();
        $from = now()->addHour()->startOfHour();
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 1]], $from, $from->copy()->addDay())->assertSessionHasNoErrors();
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 1]], $from->copy()->addDays(20), $from->copy()->addDays(22), ['fulfilment' => 'delivery', 'delivery_address' => 'حي الملقا'])->assertSessionHasNoErrors();
        [$near, $far] = RentalContract::orderBy('id')->get()->all();
        $far->forceFill(['created_at' => now()->subDays(40)])->save();
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();

        $this->get(route('rentals.index', ['state' => 'all']))->assertOk()->assertSee('تاريخ الإصدار')->assertSee($near->created_at->timezone($tz)->format('Y-m-d'))->assertSee('تصفية وترتيب');
        // الإصدار اليوم: الأول فقط، وبداية الإيجار بعد 15 يومًا: الثاني فقط
        $this->get(route('rentals.index', ['state' => 'all', 'from' => $today, 'to' => $today]))->assertSee($near->number)->assertDontSee($far->number);
        $this->get(route('rentals.index', ['state' => 'all', 'by' => 'starts', 'from' => now($tz)->addDays(15)->toDateString()]))->assertSee($far->number)->assertDontSee($near->number);
        $this->get(route('rentals.index', ['state' => 'all', 'fulfilment' => 'delivery']))->assertSee($far->number)->assertDontSee($near->number);
        // الترتيب: الأحدث إصدارًا أولًا
        $this->get(route('rentals.index', ['state' => 'all', 'sort' => 'newest']))->assertSeeInOrder([$near->number, $far->number]);
        $this->get(route('rentals.index', ['state' => 'all', 'sort' => 'oldest']))->assertSeeInOrder([$far->number, $near->number]);
        // قيم غير صالحة تُتجاهل
        $this->get(route('rentals.index', ['state' => 'all', 'from' => 'x', 'sort' => 'x', 'fulfilment' => 'x']))->assertOk()->assertSee($near->number)->assertSee($far->number);
    }

    public function test_on_time_return_refunds_the_rest_of_the_security(): void
    {
        [$scaffold] = $this->items();
        $from = now()->addHour()->startOfHour();
        $pay = ['cash_register_id' => $this->register->id, 'method' => 'cash'];
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 2, 'period' => 'day']], $from, $from->copy()->addDay(), ['security_amount' => 500])->assertSessionHasNoErrors();
        $c = RentalContract::firstOrFail();
        $this->post(route('rentals.pickup', $c), ['amount' => 500] + $pay)->assertSessionHasNoErrors();
        $this->travelTo($c->ends_at->copy()->subHour());
        $this->post(route('rentals.return', $c), ['use_security' => 1] + $pay)->assertSessionHasNoErrors();
        $c->refresh();
        // الإيجار فُوتر عند التسليم (طلب حسن #68) ودُفع نقدًا، فلا فاتورة عند الإرجاع في الموعد ويُرد التأمين كاملًا
        $this->assertGreaterThan(0, (float) $c->rentInvoice->total);
        $this->assertNull($c->invoice_id);
        $this->assertSame(0.0, (float) $c->late_fee);
        $this->assertEqualsWithDelta(0.0, (float) $c->security_applied, 0.001);
        $this->assertEqualsWithDelta(500.0, (float) CashMovement::where('category', 'rental_security_refund')->where('direction', 'out')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(0.0, $c->securityHeld(), 0.001);
        $this->artisan('accounting:check', ['establishment' => $this->owner->establishment_id])->assertExitCode(0);
    }

    public function test_cancel_permissions_addon_and_security_payment_guard(): void
    {
        [$scaffold] = $this->items();
        $from = now()->addHour()->startOfHour();
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 1]], $from, $from->copy()->addDay())->assertSessionHasNoErrors();
        $c = RentalContract::firstOrFail();
        $this->post(route('rentals.return', $c), ['cash_register_id' => $this->register->id])->assertSessionHasErrors('status');
        $this->post(route('rentals.cancel', $c))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $c->fresh()->status);
        // الملغي لا يشغل القطع
        $this->assertSame(10, Rentals::available($scaffold, $from, $from->copy()->addDay())['count']);

        // الخصم من التأمين لا يُقبل من نقطة البيع
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => \App\Models\Product::where('establishment_id', $this->owner->establishment_id)->where('price', '>', 0)->value('id'), 'quantity' => 1]],
            'payments' => [['method' => 'rental_security', 'amount' => 1000]]])->assertStatus(422);

        // الكاشير: العقود نعم، وإدارة المعدات لا
        $cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $this->actingAs($cashier)->get(route('rentals.index'))->assertOk();
        $this->actingAs($cashier)->get(route('rentals.items'))->assertForbidden();

        // الإضافة موقوفة: الشاشات تحوّل إلى الإضافات
        $this->actingAs($this->owner)->put(route('addons.update', 'rental'), ['on' => 0]);
        $this->get(route('rentals.index'))->assertRedirect();
    }

    public function test_rejected_quantity_reopens_the_contract_dialog_on_the_equipment_line(): void
    {
        [$scaffold] = $this->items();
        $from = now()->addHour()->startOfHour();
        $old = ['_fd' => 'dlg-rent', '_fd_action' => route('rentals.store')];
        // كمية أكبر من المتاح: يرجع الخادم بالخطأ على السطور (TAS-2755)
        $this->from(route('rentals.index'))->contract([['item_id' => $scaffold->id, 'quantity' => 14]], $from, $from->copy()->addDay(), $old)
            ->assertRedirect(route('rentals.index'))->assertSessionHasErrors(['lines' => 'المتاح من «سقالة حديد» في هذه الفترة 10 قطعة فقط.']);
        $this->assertSame(0, \App\Models\RentalContract::count());
        $page = $this->get(route('rentals.index'))->assertOk();
        // الأخطاء تُعرض بعد أن تعيد النافذة بناء سطورها، والواجهة تمنع الحفظ ما دامت الكمية غير متاحة
        $page->assertSee('reopen ? setTimeout(() => fdShowErrors(dialog, E)) : fdShowErrors(dialog, E);', false)->assertSee('qty.setCustomValidity(short', false);
    }

    /** BUG-4308: فحص التوفر يقرأ المعدات بقفل، فلا يحجز عقدان متزامنان القطعة نفسها في الفترة نفسها */
    public function test_booking_locks_the_equipment_before_checking_availability(): void
    {
        [, $gen] = $this->items();
        $from = now()->addHour()->startOfHour();
        $sql = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });
        $this->contract([['item_id' => $gen->id, 'quantity' => 1]], $from, $from->copy()->addDay())->assertSessionHasNoErrors();
        $read = collect($sql)->first(fn ($q) => str_contains($q, 'from `rental_items`') || str_contains($q, 'from "rental_items"'));
        $this->assertNotNull($read);
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'mysql') {
            $this->assertStringContainsString('for update', $read);
        }
    }

    /** BUG-4308: نسخة قديمة من العقد (طلب متزامن) لا تلغيه بعد تسليمه، ولا تسلّمه أو ترجعه مرة ثانية */
    public function test_a_stale_contract_cannot_be_cancelled_picked_up_or_returned_twice(): void
    {
        [$scaffold] = $this->items();
        $from = now()->addHour()->startOfHour();
        $pay = ['cash_register_id' => $this->register->id, 'method' => 'cash'];
        $this->contract([['item_id' => $scaffold->id, 'quantity' => 2, 'period' => 'day']], $from, $from->copy()->addDay(), ['security_amount' => 100])->assertSessionHasNoErrors();
        $c = RentalContract::firstOrFail();
        $rentals = app(Rentals::class);
        $stale = RentalContract::find($c->id);
        $stale2 = RentalContract::find($c->id);
        $rentals->pickup(RentalContract::find($c->id), ['amount' => 100] + $pay, $this->owner);

        foreach (['cancel' => fn () => $rentals->cancel($stale), 'pickup' => fn () => $rentals->pickup($stale2, ['amount' => 100] + $pay, $this->owner)] as $op => $call) {
            try {
                $call();
                $this->fail("$op نجح على عقد مُسلَّم");
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        $c->refresh();
        $this->assertSame(['active', 100.0], [$c->status, (float) $c->security_paid]);
        $this->assertSame(100.0, (float) CashMovement::where('category', 'rental_security')->where('source_id', $c->id)->sum('amount'));
        $this->assertSame(1, Invoice::where('meta->rental', $c->id)->count());

        // إرجاعان: الثاني بنسخة قرأت العقد مؤجَّرًا قبل أن يُرجَع
        $stale = RentalContract::find($c->id);
        $stale->load('lines');
        $rentals->return(RentalContract::find($c->id), $pay, $this->owner);
        try {
            $rentals->return($stale, $pay, $this->owner);
            $this->fail('الإرجاع الثاني نجح');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame('returned', $c->fresh()->status);
        $this->assertEqualsWithDelta(100.0, (float) CashMovement::where('category', 'rental_security_refund')->where('source_id', $c->id)->sum('amount'), 0.001);
        $this->artisan('accounting:check', ['establishment' => $this->owner->establishment_id])->assertExitCode(0);
    }

    public function test_signup_as_equipment_rental_enables_the_addon(): void
    {
        auth()->logout();
        $this->signupStore(['store_name' => 'تأجير الاختبار', 'owner_name' => 'خالد', 'email' => 'rent@store.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'retail', 'business_kind' => 'event_rental'])->assertSessionHasNoErrors();
        $est = User::where('email', 'rent@store.test')->firstOrFail()->establishment;
        $this->assertContains('rental', $est->addons);
        $this->assertTrue(\App\Support\Addons::on($est, 'rental'));
    }
}
