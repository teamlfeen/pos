<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\PartyStatement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PartyVoucherTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Party $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-RV', 'name' => 'عميل السندات',
            'phone' => '0551112299', 'is_customer' => true]);
    }

    private function creditSale(float $amount, int $daysAgo): Invoice
    {
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => $amount]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 50]);
        $res = $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->client->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'credit', 'amount' => $amount]]])->assertCreated();
        $invoice = Invoice::find($res->json('id'));
        $invoice->update(['issued_at' => now()->subDays($daysAgo), 'due_date' => now()->subDays($daysAgo)->toDateString()]);

        return $invoice;
    }

    private function receipt(float $amount): CashMovement
    {
        $this->actingAs($this->owner)->post(route('vouchers.store'), ['direction' => 'in', 'party_id' => $this->client->id, 'cash_register_id' => $this->register->id,
            'method' => 'cash', 'amount' => $amount])->assertRedirect()->assertSessionHasNoErrors();

        return CashMovement::whereNotNull('voucher_number')->latest('id')->first();
    }

    public function test_receipt_is_numbered_allocated_to_oldest_invoices_and_lowers_balance(): void
    {
        $old = $this->creditSale(100, 40);
        $new = $this->creditSale(250, 5);
        $cashBefore = (float) FinancialAccount::find($this->register->cash_account_id)->balance;

        $v = $this->receipt(150);

        $this->assertMatchesRegularExpression('/^RV-.+-000001$/', $v->voucher_number);
        $this->assertSame('customer_payment', $v->category);
        $this->assertSame(40, strlen($v->voucher_token));
        $this->assertSame([[$old->number, 100.0], [$new->number, 50.0]], collect($v->allocations)->map(fn ($a) => [$a['number'], (float) $a['applied']])->all());
        $this->assertEqualsWithDelta(200, (float) $this->client->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta($cashBefore + 150, (float) FinancialAccount::find($this->register->cash_account_id)->balance, 0.001);

        // الطباعة: A4 وحراري وPDF، والرابط العام بدون دخول
        $this->actingAs($this->owner)->get(route('vouchers.show', $v))->assertOk()->assertSee($v->voucher_number)->assertSee($old->number)->assertSee('سند قبض');
        $this->actingAs($this->owner)->get(route('vouchers.show', [$v, 'format' => 'thermal']))->assertOk()->assertSee('امسح لعرض السند');
        $this->assertStringStartsWith('%PDF', $this->actingAs($this->owner)->get(route('vouchers.show', [$v, 'format' => 'pdf']))->assertOk()->getContent());
        auth()->logout();
        $this->get($v->voucherPublicUrl())->assertOk()->assertSee($v->voucher_number)->assertDontSee('السندات</a>', false);
        $this->get('/v/'.str_repeat('a', 40))->assertNotFound();

        // الكشف يعرض رقم السند
        $row = PartyStatement::rows($this->client->fresh())->firstWhere('doc', $v->voucher_number);
        $this->assertEqualsWithDelta(150, $row['credit'], 0.001);
        $this->assertSame(route('vouchers.show', $v), $row['url']);
    }

    public function test_branch_debts_are_settled_by_other_branches_only_when_allowed(): void
    {
        $other = Branch::where('establishment_id', $this->owner->establishment_id)->whereKeyNot($this->register->branch_id)->firstOrFail();
        $far = $this->creditSale(100, 40);
        $far->update(['branch_id' => $other->id]);
        $near = $this->creditSale(80, 5);

        // الافتراضي: سند فرع الصندوق يسدد فواتير فرعه فقط، والباقي دفعة على الحساب
        $docs = $this->actingAs($this->owner)->getJson(route('vouchers.open-docs', [$this->client, 'direction' => 'in', 'register' => $this->register->id]))->json('data.docs');
        $this->assertSame([$near->number], array_column($docs, 'number'));
        $this->assertSame($this->register->branch->name, $docs[0]['branch']);
        $v = $this->receipt(150);
        $this->assertSame([[$near->number, 80.0]], collect($v->allocations)->map(fn ($a) => [$a['number'], (float) $a['applied']])->all());
        $this->actingAs($this->owner)->post(route('vouchers.store'), ['direction' => 'in', 'party_id' => $this->client->id, 'cash_register_id' => $this->register->id,
            'method' => 'cash', 'amount' => 10, 'allocations' => [$far->id => 10]])->assertSessionHasErrors('allocations');

        // بعد السماح: يسدد فاتورة الفرع الآخر
        $this->actingAs($this->owner)->put(route('manage.sales-settings'), ['cross_branch_payments' => 1])->assertRedirect();
        $docs = $this->actingAs($this->owner)->getJson(route('vouchers.open-docs', [$this->client, 'direction' => 'in', 'register' => $this->register->id]))->json('data.docs');
        $this->assertSame([$far->number], array_column($docs, 'number'));
        $v = $this->receipt(30);
        $this->assertSame($far->number, $v->allocations[0]['number']);

        // الكشف يعرض الفرع الذي أصدر كل مستند
        $this->assertSame($other->name, PartyStatement::rows($this->client->fresh())->firstWhere('doc', $far->number)['branch']);
        $this->actingAs($this->owner)->get(route('parties.show', $this->client))->assertOk()->assertSee($other->name);
    }

    public function test_receipt_can_settle_chosen_invoices_instead_of_oldest(): void
    {
        $old = $this->creditSale(100, 40);
        $mid = $this->creditSale(200, 20);
        $new = $this->creditSale(250, 5);
        $this->actingAs($this->owner)->getJson(route('vouchers.open-docs', $this->client))->assertOk()
            ->assertJsonPath('data.docs.0.number', $old->number)->assertJsonPath('data.docs.2.open', 250);

        $post = fn (float $amount, array $alloc) => $this->actingAs($this->owner)->post(route('vouchers.store'), ['direction' => 'in', 'party_id' => $this->client->id,
            'cash_register_id' => $this->register->id, 'method' => 'cash', 'amount' => $amount, 'allocations' => $alloc]);
        // أكثر من المتبقي في الفاتورة، أو المجموع أكبر من السند
        $post(300, [$new->id => 260])->assertSessionHasErrors('allocations');
        $post(100, [$new->id => 150])->assertSessionHasErrors('allocations');
        $this->assertEqualsWithDelta(550, (float) $this->client->fresh()->balance, 0.001);

        // 250 كاملة على الأحدث + 30 تتوزع على الأقدم
        $post(280, [$new->id => 250, $mid->id => ''])->assertSessionHasNoErrors();
        $v = CashMovement::whereNotNull('voucher_number')->latest('id')->first();
        $this->assertSame([[$new->number, 250.0, true], [$old->number, 30.0, false]], collect($v->allocations)->map(fn ($a) => [$a['number'], (float) $a['applied'], ! empty($a['manual'])])->all());
        $this->assertEqualsWithDelta(250, (float) $new->fresh()->allocated, 0.001);
        $this->assertEqualsWithDelta(0, (float) $new->fresh()->paid, 0.001); // الكشف ما يتأثر

        // الأعمار: الأحدث مسددة، والمتبقي على الأقدم والوسطى
        $docs = collect(\App\Services\Aging::forParty($this->client->fresh())['docs'])->pluck('open', 'number')->all();
        $this->assertEquals([$old->number => 70.0, $mid->number => 200.0], $docs);
        $this->assertEqualsWithDelta(270, (float) $this->client->fresh()->balance, 0.001);

        // إلغاء السند يفك الربط
        $this->post(route('vouchers.cancel', $v), ['reason' => 'خطأ'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0, (float) $new->fresh()->allocated, 0.001);
        $this->assertCount(3, \App\Services\Aging::forParty($this->client->fresh())['docs']);
    }

    public function test_extra_amount_stays_on_account_and_list_filters_work(): void
    {
        $inv = $this->creditSale(80, 3);
        $v = $this->receipt(100);
        $this->assertCount(1, $v->allocations);
        $this->assertEqualsWithDelta(80, $v->allocations[0]['applied'], 0.001);
        $this->assertEqualsWithDelta(-20, (float) $this->client->fresh()->balance, 0.001);

        $this->actingAs($this->owner)->get(route('vouchers.index', ['type' => 'in', 'q' => 'السندات']))->assertOk()->assertSee($v->voucher_number)->assertSee($inv->number);
        $this->actingAs($this->owner)->get(route('vouchers.index', ['type' => 'out']))->assertOk()->assertDontSee($v->voucher_number);
        $this->actingAs($this->owner)->get(route('vouchers.show', [$v, 'format' => 'a4']))->assertSee('دفعة على الحساب');
    }

    public function test_cancel_reverses_cash_and_balance_and_cannot_repeat(): void
    {
        $this->creditSale(300, 10);
        $cash = FinancialAccount::find($this->register->cash_account_id);
        $before = (float) $cash->balance;
        $v = $this->receipt(300);
        $this->assertEqualsWithDelta(0, (float) $this->client->fresh()->balance, 0.001);

        $this->actingAs($this->owner)->post(route('vouchers.cancel', $v), ['reason' => 'تسجيل مكرر'])->assertRedirect()->assertSessionHasNoErrors();
        $v->refresh();
        $this->assertTrue($v->isCancelled());
        $this->assertSame('تسجيل مكرر', $v->cancel_reason);
        $this->assertEqualsWithDelta(300, (float) $this->client->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta($before, (float) $cash->fresh()->balance, 0.001);
        $rev = CashMovement::where('reversal_of_id', $v->id)->first();
        $this->assertSame('out', $rev->direction);
        $this->assertNull($rev->voucher_number);

        $this->actingAs($this->owner)->post(route('vouchers.cancel', $v), ['reason' => 'مرة ثانية'])->assertSessionHasErrors('voucher');
        $this->actingAs($this->owner)->get(route('vouchers.show', $v))->assertSee('ملغي')->assertSee('تسجيل مكرر');
        // الملغي ما يظهر في الفعّالة
        $this->actingAs($this->owner)->get(route('vouchers.index'))->assertDontSee($v->voucher_number);
        $this->actingAs($this->owner)->get(route('vouchers.index', ['status' => 'cancelled']))->assertSee($v->voucher_number);
    }

    public function test_supplier_payment_voucher_from_party_page(): void
    {
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->where('balance', '<', 0)->first()
            ?? tap(Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first())->update(['balance' => -500]);
        $before = (float) $supplier->fresh()->balance;
        $this->actingAs($this->owner)->post(route('parties.payment', $supplier), ['direction' => 'out', 'cash_register_id' => $this->register->id,
            'method' => 'cash', 'amount' => 50])->assertRedirect()->assertSessionHas('print_voucher');
        $v = CashMovement::find(session('print_voucher'));
        $this->assertStringStartsWith('PV-', $v->voucher_number);
        $this->assertSame('supplier_payment', $v->category);
        $this->assertEqualsWithDelta($before + 50, (float) $supplier->fresh()->balance, 0.001);
        $this->actingAs($this->owner)->get(route('vouchers.show', $v))->assertSee('سند صرف')->assertSee('صرفنا للسيد/ة');
    }

    public function test_cashier_without_cash_permission_cannot_list_or_cancel(): void
    {
        $this->creditSale(50, 1);
        $v = $this->receipt(50);
        $employee = User::where('email', 'employee@sabeel.test')->first();
        $this->actingAs($employee)->get(route('vouchers.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('vouchers.cancel', $v), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($employee)->get(route('vouchers.show', $v))->assertForbidden();
    }
}
