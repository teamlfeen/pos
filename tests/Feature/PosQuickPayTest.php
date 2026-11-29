<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosQuickPayTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    public function test_pos_shows_quick_pay_dialog_with_branch_terminals_parking_and_shortcuts(): void
    {
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->firstOrFail();

        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="payDlg"', false)
            ->assertSee('<option value="'.$terminal->id.'">'.e($terminal->name).' · '.e($terminal->terminal_id), false)
            ->assertSee("'pos.parked.' + register", false)
            ->assertSee('OPEN = true', false)
            ->assertSee('ALLOW_NEG = false', false)
            ->assertSeeInOrder(['اختصارات لوحة المفاتيح', 'نافذة الدفع', 'تعليق الفاتورة', 'الفواتير المعلقة', 'الصنف 1002 بكمية 3']);
    }

    public function test_closed_register_disables_payment_and_shortcuts(): void
    {
        $closed = CashRegister::whereDoesntHave('openSession')->first();
        $this->assertNotNull($closed, 'السيدر فيه صندوق مغلق');

        $this->actingAs($this->owner)->get(route('pos', ['register' => $closed->id]))->assertOk()
            ->assertSee('OPEN = false', false)
            ->assertSee('id="payBtn" class="btn btn-primary col-span-3 py-3 text-base" onclick="POS.quickPay()" disabled', false);
    }

    // شكل الدفعة اللي ترسلها نافذة الدفع السريع: نقد بالمبلغ المستلم (فئة أعلى) → الباقي للعميل
    public function test_quick_cash_with_rounded_note_returns_change(): void
    {
        $product = Product::where('type', 'stock')->first();
        $product->update(['price' => 87.5]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $product->id])->update(['quantity' => 20]);

        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated();

        $invoice = Invoice::latest('id')->first();
        $this->assertEqualsWithDelta(100 - (float) $invoice->total, (float) $res->json('change_due'), 0.001);
        $this->assertEqualsWithDelta((float) $invoice->total, (float) $invoice->paid, 0.001);
        $this->assertSame('paid', $invoice->payment_status);
    }

    public function test_customer_display_follows_register_and_sale_returns_invoice_qr(): void
    {
        $this->actingAs($this->owner)->get(route('pos.display', ['register' => $this->register->id]))->assertOk()
            ->assertSee("new BroadcastChannel('pos-display-{$this->register->id}')", false)
            ->assertSee($this->register->branch->name)
            ->assertSee('أهلًا بك');

        // اسم البراند بدل اسم المنشأة، والشعار المرفوع في الترحيب وأيقونة التبويب
        $est = $this->owner->establishment;
        $est->update(['brand_name' => 'في اي بي', 'settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/x.png']])]);
        $this->get(route('pos.display', ['register' => $this->register->id]))->assertOk()
            ->assertSee('في اي بي')->assertSee(route('brand.logo', ['v' => substr(md5('logos/x.png'), 0, 8)]), false);

        // صندوق فرع ما يتبع المستخدم = 404
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $cashier->branches()->sync([$this->register->branch_id]);
        $other = CashRegister::where('branch_id', '!=', $this->register->branch_id)->firstOrFail();
        $this->actingAs($cashier->fresh())->get(route('pos.display', ['register' => $other->id]))->assertNotFound();
        $this->actingAs($cashier->fresh())->get(route('pos.display', ['register' => $this->register->id]))->assertOk();

        $product = Product::where('type', 'stock')->first();
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $product->id])->update(['quantity' => 20]);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $res->json('public_qr'));
        $this->assertStringContainsString('<svg', base64_decode(substr($res->json('public_qr'), 26)));

        // مشاركة واتساب: النص فيه رقم الفاتورة ورابطها العام، والجوال من العميل
        $invoice = Invoice::latest('id')->first();
        $this->assertStringContainsString($invoice->number, $res->json('share_text'));
        $this->assertStringContainsString(route('invoices.public', $invoice->public_token), $res->json('share_text'));
        $this->assertNull($res->json('phone'));
        $party = \App\Models\Party::where('is_customer', true)->whereNotNull('phone')->firstOrFail();
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated();
        $this->assertSame($party->phone, $res->json('phone'));
    }
}
