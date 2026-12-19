<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** طريقة الاستلام لكل سطر في نقطة البيع (TAS-2903): الآن، أو لاحقًا، أو توصيل — حسب الصنف */
class PosLineFulfilmentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')
            ->whereNull('parent_id')->where('has_variants', false)->where('track_serials', false)->where('is_active', true)->doesntHave('components')->orderBy('id')->firstOrFail();
        DB::table('stock_levels')->where('product_id', $this->product->id)->delete();
        DB::table('stock_levels')->insert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id, 'quantity' => 10, 'reorder_level' => 0]);
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-FUL', 'name' => 'منى السالم', 'phone' => '0551112266', 'is_customer' => true]);
        PartyAddress::create(['party_id' => $this->customer->id, 'kind' => 'address', 'label' => 'المنزل', 'city' => 'الرياض', 'district' => 'الملقا', 'street' => 'طريق أنس بن مالك', 'is_default' => true]);
    }

    private function sell(array $item, array $more = [])
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 2] + $item], 'payments' => [['method' => 'cash', 'amount' => 100000]],
        ] + $more);
    }

    public function test_delivery_line_needs_a_customer_and_keeps_the_address_on_the_invoice_and_release_slip(): void
    {
        $this->sell(['fulfilment' => 'delivery'])->assertUnprocessable()->assertJsonValidationErrors('party_id');

        $res = $this->sell(['fulfilment' => 'delivery'], ['party_id' => $this->customer->id])->assertCreated();
        $invoice = Invoice::with('items')->findOrFail($res->json('id') ?? Invoice::latest('id')->value('id'));
        $this->assertSame('delivery', $invoice->items[0]->fulfilment);
        $this->assertStringContainsString('الملقا', $invoice->meta['delivery']['address']);
        $this->assertEquals(8, (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->value('quantity'));

        // يُسلَّم بورقة فسح من موقع الفاتورة نفسه، وفيها عنوان التوصيل
        $this->assertCount(1, $res->json('release_slips'));
        $this->actingAs($this->owner)->get(route('invoices.release-slip', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('توصيل إلى')->assertSee('الملقا')->assertSee('توصيل');
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('Delivery');
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('[توصيل]', false);
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('🚚');
    }

    public function test_pickup_later_gets_a_release_slip_and_now_stays_plain(): void
    {
        $later = $this->sell(['fulfilment' => 'later'])->assertCreated();
        $this->assertSame('later', Invoice::latest('id')->first()->items[0]->fulfilment);
        $this->assertCount(1, $later->json('release_slips'));

        $now = $this->sell(['fulfilment' => 'now'])->assertCreated();
        $this->assertNull(Invoice::latest('id')->first()->items[0]->fulfilment);
        $this->assertEmpty($now->json('release_slips'));
    }

    public function test_only_the_ways_allowed_for_the_item_are_accepted(): void
    {
        $this->product->update(['fulfilments' => ['delivery']]);

        $this->sell(['fulfilment' => 'later'], ['party_id' => $this->customer->id])->assertUnprocessable()->assertJsonValidationErrors('items');
        // بلا اختيار: يأخذ الطريقة الوحيدة المتاحة له (التوصيل)، فيحتاج إلى عميل
        $this->sell([])->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $this->sell([], ['party_id' => $this->customer->id])->assertCreated();
        $this->assertSame('delivery', Invoice::latest('id')->first()->items[0]->fulfilment);

        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('"ful":["delivery"]', false)->assertSee('REG_LOC_NAME', false);
        $this->assertSame([], Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'service')->first()?->fulfilmentOptions() ?? []);
    }

    public function test_item_dialog_saves_the_allowed_ways(): void
    {
        $base = collect($this->product->fresh()->formValues())->only(['name', 'sku', 'unit', 'type', 'price'])->all();
        $this->assertSame(['now', 'later', 'delivery'], $this->product->formValues()['fulfilments']);
        $save = fn (array $more) => $this->actingAs($this->owner)->put(route('products.update', $this->product), $base + $more);

        $save(['fulfilment_form' => 1, 'fulfilments' => ['later', 'delivery']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['later', 'delivery'], $this->product->fresh()->fulfilments);
        // الحفظ السريع بلا القسم يُبقيها
        $save([])->assertSessionHasNoErrors();
        $this->assertSame(['later', 'delivery'], $this->product->fresh()->fulfilments);
        // الكل = null، ولا شيء = خطأ
        $save(['fulfilment_form' => 1, 'fulfilments' => ['now', 'later', 'delivery']])->assertSessionHasNoErrors();
        $this->assertNull($this->product->fresh()->fulfilments);
        $save(['fulfilment_form' => 1])->assertSessionHasErrors('fulfilments');
    }
}
