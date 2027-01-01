<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** TAS-3702: كود خصم على الفاتورة كاملة، وإظهار أزرار الخصم في نقطة البيع من سياسات البيع */
class InvoiceDiscountCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 500]);
        Promotion::query()->delete();
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        [$this->a, $this->b] = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')
            ->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->take(2)->get()->all();
        $this->a->update(['price' => 100, 'no_discount' => false, 'min_price' => null]);
        $this->b->update(['price' => 50, 'no_discount' => false, 'min_price' => null]);
    }

    private function code(array $attrs = []): Promotion
    {
        return Promotion::create($attrs + ['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم الفاتورة', 'code' => 'BILL10', 'type' => 'order_percent', 'value' => 10, 'scope' => 'all', 'is_active' => true]);
    }

    private function sale(?string $code, array $items = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->postJson(route('pos.store'), array_filter([
            'cash_register_id' => $this->register->id, 'promo_code' => $code,
            'items' => $items ?: [['product_id' => $this->a->id, 'quantity' => 1], ['product_id' => $this->b->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 99999]],
        ]));
    }

    private function last(): Invoice
    {
        return Invoice::with('items')->latest('id')->first();
    }

    private function policy(array $discounts): void
    {
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'discount'), ['discount_cap' => null] + $discounts)->assertSessionHasNoErrors();
        $this->owner->refresh();
        $this->cashier->refresh();
    }

    public function test_a_percent_code_discounts_the_whole_invoice_spread_over_its_items(): void
    {
        $promo = $this->code();
        $this->sale('bill10')->assertCreated();
        $inv = $this->last();
        $this->assertEquals([10.0, 10.0], $inv->items->pluck('promotion_discount')->map(fn ($v) => (float) $v)->all()); // 10% من 100 ومن 2×50
        $this->assertSame([$promo->id, $promo->id], $inv->items->pluck('promotion_id')->all());
        $this->assertSame(1, $promo->fresh()->uses_count); // استخدام واحد للفاتورة
        $this->assertSame('خصم 10% على الفاتورة', $promo->summary());
        // سطر واحد للكود في الإيصال، بأساس سطر «الخصم» (قبل الضريبة)
        $net = $inv->establishment->prices_include_vat ? round(20 / (1 + (float) $inv->items->first()->vat_rate / 100), 2) : 20.0;
        $this->assertSame(['id' => $promo->id, 'code' => 'BILL10', 'name' => 'خصم الفاتورة', 'discount' => $net], $inv->meta['promo_code']);
        $this->actingAs($this->owner)->get(route('invoices.print', $inv))->assertOk()->assertSee('منه كود الخصم BILL10');
    }

    public function test_an_amount_code_with_a_minimum_and_a_capped_percent(): void
    {
        $this->code(['code' => 'OFF30', 'type' => 'order_amount', 'value' => 30, 'min_total' => 150]);
        // 30 ريالًا تتوزع بنسبة القيمة: 100 → 15، و100 → 15
        $this->sale('OFF30')->assertCreated();
        $this->assertEqualsWithDelta(30, $this->last()->items->sum('promotion_discount'), 0.001);

        // تحت الحد الأدنى: يُرفض بسبب واضح
        $this->sale('OFF30', [['product_id' => $this->b->id, 'quantity' => 1]])->assertStatus(422)
            ->assertJsonPath('errors.promo_code.0', 'كود الخصم «OFF30» لفاتورة من 150.00 ر.س، والمشمول في السلة 50.00 ر.س.');

        // النسبة بسقف: 50% من 200 = 100، والسقف 25 يتوزع على السطرين (الفرق من التقريب على الأكبر)
        $this->code(['code' => 'HALF', 'type' => 'order_percent', 'value' => 50, 'max_discount' => 25]);
        $this->sale('HALF', [['product_id' => $this->a->id, 'quantity' => 1], ['product_id' => $this->b->id, 'quantity' => 1]])->assertCreated();
        $this->assertEquals([16.67, 8.33], $this->last()->items->pluck('promotion_discount')->map(fn ($v) => (float) $v)->all());
    }

    public function test_the_receipt_code_line_never_exceeds_the_discount_line(): void
    {
        // حالة المراجع (INV-MAIN-000017): 10% على 19 + 10 + 12، فالمجموع قبل التقريب 3.565 والسطور بعد التقريب 3.56
        $this->owner->establishment->update(['prices_include_vat' => true]);
        $c = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereKeyNot([$this->a->id, $this->b->id])->whereDoesntHave('units')->whereDoesntHave('branchPrices')
            ->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        $this->a->update(['price' => 19]);
        $this->b->update(['price' => 10]);
        $c->update(['price' => 12, 'no_discount' => false, 'min_price' => null]);
        $this->code();
        $this->sale('BILL10', [['product_id' => $this->a->id, 'quantity' => 1], ['product_id' => $this->b->id, 'quantity' => 1], ['product_id' => $c->id, 'quantity' => 1]])->assertCreated();
        $inv = $this->last();
        $split = \App\Support\InvoiceView::discountSplit($inv);
        $line = \App\Support\InvoiceView::promoCodeLine($inv, $split);
        $this->assertSame($split['discount'], $line['discount']); // الكود هو الخصم الوحيد: يساوي «الخصم»

        // مع خصم يدوي على سطر آخر: جزء من «الخصم» لا يزيد عنه
        $this->sale('BILL10', [['product_id' => $this->a->id, 'quantity' => 1, 'discount' => 1], ['product_id' => $this->b->id, 'quantity' => 1], ['product_id' => $c->id, 'quantity' => 1]])->assertCreated();
        $inv = $this->last();
        $split = \App\Support\InvoiceView::discountSplit($inv);
        $line = \App\Support\InvoiceView::promoCodeLine($inv, $split);
        $this->assertLessThan($split['discount'], $line['discount']);
        $this->actingAs($this->owner)->get(route('invoices.print', $inv))->assertOk()->assertSee('منه كود الخصم BILL10');
    }

    public function test_items_with_their_own_offer_or_a_final_price_are_not_part_of_the_invoice_code(): void
    {
        $this->b->update(['no_discount' => true]);
        $this->code();
        $this->sale('BILL10')->assertCreated();
        $items = $this->last()->items->keyBy('product_id');
        $this->assertEquals(10.0, (float) $items[$this->a->id]->promotion_discount);
        $this->assertEquals(0.0, (float) $items[$this->b->id]->promotion_discount);

        // صنف خارج نطاق الكود فقط في السلة: الكود لا يشمله
        Promotion::where('code', 'BILL10')->update(['scope' => 'products', 'product_ids' => [$this->a->id]]);
        $this->sale('BILL10', [['product_id' => $this->b->id, 'quantity' => 1]])->assertStatus(422)->assertJsonPath('errors.promo_code.0', 'كود الخصم «BILL10» لا يشمل أصناف السلة.');
    }

    public function test_the_promotion_form_requires_a_code_for_an_invoice_discount(): void
    {
        $base = ['name' => 'خصم الفاتورة', 'type' => 'order_percent', 'value' => 15, 'scope' => 'all', 'is_active' => 1, 'min_total' => 200, 'max_discount' => 40, 'min_qty' => 3];
        $this->actingAs($this->owner)->post(route('promotions.store'), $base + ['apply' => 'auto'])->assertSessionHasErrors('apply');
        $this->actingAs($this->owner)->post(route('promotions.store'), ['value' => 120, 'apply' => 'code', 'code' => 'big'] + $base)->assertSessionHasErrors('value');
        $this->actingAs($this->owner)->post(route('promotions.store'), $base + ['apply' => 'code', 'code' => 'save15'])->assertSessionHasNoErrors();
        $p = Promotion::where('code', 'SAVE15')->firstOrFail();
        $this->assertSame([200.0, 40.0, null], [$p->min_total, $p->max_discount, $p->min_qty]);
        $this->actingAs($this->owner)->get(route('promotions.index'))->assertOk()->assertSee('خصم نسبة % على الفاتورة')->assertSee('أقل مبلغ للفاتورة (اختياري)');
    }

    public function test_the_merchant_hides_the_pos_discount_buttons_and_the_server_refuses_them(): void
    {
        // الافتراضي: كلها ظاهرة
        $this->code();
        $view = $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk();
        $this->assertSame(['line' => true, 'invoice' => true, 'codes' => true], $view->viewData('discounts'));
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()->assertSee('خصم السطر في نقطة البيع')->assertSee('كود الخصم في نقطة البيع');

        // حفظ الحد الأعلى وحده لا يغيّر الأزرار
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'discount'), ['discount_cap' => 20])->assertSessionHasNoErrors();
        $this->assertSame(['line' => true, 'invoice' => true, 'codes' => true], \App\Support\SalesPolicy::for($this->owner->establishment->fresh())['discounts']);

        $this->policy(['line' => 0, 'invoice' => 0, 'codes' => 0]);
        $view = $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk();
        $this->assertSame(['line' => false, 'invoice' => false, 'codes' => false], $view->viewData('discounts'));
        $this->assertFalse($view->viewData('promoCodes'));
        $this->sale(null, [['product_id' => $this->a->id, 'quantity' => 1, 'discount' => 5]], $this->owner)->assertStatus(422)->assertJsonValidationErrors('items');
        $this->sale('BILL10', [], $this->owner)->assertStatus(422)->assertJsonPath('errors.promo_code.0', 'كود الخصم غير متاح في نقطة البيع (سياسات البيع).');
        $this->getJson(route('pos.promo-code', ['register' => $this->register->id, 'code' => 'BILL10']))->assertStatus(422);
        // السطر بسعر مثبّت (من طلب أو أمر بيع) يبقى بخصمه، وتطبيق الموظف يرفض مثل الويب
        $this->sale(null, [['product_id' => $this->a->id, 'quantity' => 1, 'price' => 100, 'discount' => 5]], $this->owner)->assertCreated();
        Sanctum::actingAs($this->cashier);
        $this->postJson('/api/v1/pos/sales', ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->a->id, 'quantity' => 1, 'discount' => 5]],
            'payments' => [['method' => 'cash', 'amount' => 999]]])->assertStatus(422);

        // خصم الفاتورة وحده ظاهر: الخصم اليدوي مقبول (يتوزع على البنود كخصم سطر)
        $this->policy(['line' => 0, 'invoice' => 1, 'codes' => 1]);
        $this->sale(null, [['product_id' => $this->a->id, 'quantity' => 1, 'discount' => 5]], $this->owner)->assertCreated();
        $this->sale('BILL10', [], $this->owner)->assertCreated();
    }

    public function test_the_staff_app_previews_the_code_and_reads_the_discount_buttons(): void
    {
        $this->code(['type' => 'order_amount', 'value' => 30, 'min_total' => 150, 'code' => 'OFF30']);
        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/v1/registers')->assertOk()->assertJsonPath('data.0.discounts', ['line' => true, 'invoice' => true, 'codes' => true]);
        $body = ['cash_register_id' => $this->register->id, 'promo_code' => 'off30', 'items' => [['product_id' => $this->a->id, 'quantity' => 1], ['product_id' => $this->b->id, 'quantity' => 2]]];
        $plain = $this->postJson('/api/v1/pos/total', ['promo_code' => null] + $body)->assertOk()->assertJsonPath('data.promo', null)->json('data.total');
        $res = $this->postJson('/api/v1/pos/total', $body)->assertOk()
            ->assertJsonPath('data.promo.code', 'OFF30')->assertJsonPath('data.promo.invoice', true)->assertJsonPath('data.promo.lines', [15, 15]);
        $this->assertEquals(30.0, $res->json('data.promo.discount'));
        $this->assertEqualsWithDelta($plain - 30 * ($this->a->establishment->prices_include_vat ? 1 : 1.15), $res->json('data.total'), 0.02);
        // تحت الحد الأدنى: سبب واضح قبل الدفع
        $this->postJson('/api/v1/pos/total', ['items' => [['product_id' => $this->b->id, 'quantity' => 1]]] + $body)->assertStatus(422)->assertJsonValidationErrors('promo_code');
    }
}
