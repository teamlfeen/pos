<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CategoryTree;
use App\Services\QuotationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PriceListTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Product $product;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 500]);
        Promotion::query()->delete();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')->where('price', '>', 10)->first();
        $this->customer = Party::where('is_customer', true)->where('kind', 'individual')->where('name', '!=', 'عميل نقدي')->first();
    }

    private function list(array $attrs = [], array $items = []): PriceList
    {
        $list = PriceList::create($attrs + ['establishment_id' => $this->owner->establishment_id, 'name' => 'الجملة '.uniqid()]);
        foreach ($items as $i) {
            $list->items()->create($i);
        }

        return $list;
    }

    private function sell(array $items, array $extra = [], ?User $as = null): Invoice
    {
        $this->actingAs($as ?? $this->cashier)->postJson(route('pos.store'), $extra + [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 99999]],
        ])->assertCreated();

        return Invoice::with('items')->latest('id')->first();
    }

    private function price(): float
    {
        return $this->product->salePrice(null, (int) $this->register->branch_id);
    }

    public function test_customer_list_applies_general_percent_with_rounding_and_records_saving(): void
    {
        $list = $this->list(['adjust_pct' => -10, 'rounding' => 0.5]);
        $this->customer->update(['price_list_id' => $list->id]);
        $expected = round(round($this->price() * 0.9 / 0.5) * 0.5, 2);

        $inv = $this->sell([['product_id' => $this->product->id, 'quantity' => 2]], ['party_id' => $this->customer->id]);
        $line = $inv->items->first();

        $this->assertSame($list->id, $inv->price_list_id);
        $this->assertSame($list->id, $line->price_list_id);
        $this->assertEqualsWithDelta($this->price(), (float) $line->base_price, 0.001);
        $this->assertEqualsWithDelta(round(2 * ($this->price() - $expected), 2), (float) $line->price_list_saving, 0.001);
        $this->assertEqualsWithDelta(2 * $expected, (float) $inv->total, 0.02 + ($this->owner->establishment->prices_include_vat ? 0 : 2 * $expected * 0.15 + 0.02));
    }

    public function test_quantity_tiers_and_item_beats_category_and_list_percent(): void
    {
        // قاعدة التصنيف على التصنيف الجذر لصنف الاختبار تشمل فروعه (TAS-2798)
        $root = last(CategoryTree::ancestorIds($this->product->category_id));
        $list = $this->list(['adjust_pct' => -5], [
            ['product_id' => $this->product->id, 'min_quantity' => 1, 'price' => 9],
            ['product_id' => $this->product->id, 'min_quantity' => 10, 'price' => 8],
            ['category_id' => $root, 'min_quantity' => 1, 'adjust_pct' => -50],
        ]);
        $other = Product::where('type', 'stock')->whereDoesntHave('units')->whereIn('category_id', Category::subtree($root))->where('id', '!=', $this->product->id)->first();

        $this->assertSame(9.0, $list->priceFor($this->product, null, 3, 100)['price']);
        $this->assertSame(8.0, $list->priceFor($this->product, null, 10, 100)['price']);
        $this->assertSame('category', $list->priceFor($other, null, 1, 40)['source']);
        $this->assertSame(20.0, $list->priceFor($other, null, 1, 40)['price']);
        $foreign = Product::where('type', 'stock')->whereNotIn('category_id', Category::subtree($root))->first();
        $this->assertSame(['price' => 95.0, 'source' => 'list'], $list->priceFor($foreign, null, 1, 100));
    }

    public function test_base_unit_row_applies_to_carton_times_factor_and_unit_row_wins(): void
    {
        $p = Product::whereHas('units')->with('units')->first();
        $carton = $p->units->first();
        $list = $this->list([], [['product_id' => $p->id, 'min_quantity' => 1, 'price' => 10]]);
        $this->assertSame(round(10 * (float) $carton->factor, 2), $list->priceFor($p, $carton, 1, 999)['price']);

        $list->items()->create(['product_id' => $p->id, 'product_unit_id' => $carton->id, 'min_quantity' => 1, 'price' => 7]);
        $this->assertSame(7.0, $list->fresh('items')->priceFor($p, $carton, 1, 999)['price']);
        // شريحة 24 حبة تنطبق على كرتون فيه 24 لو ما فيه سطر للكرتون نفسه
        $list2 = $this->list([], [['product_id' => $p->id, 'min_quantity' => 1, 'price' => 10], ['product_id' => $p->id, 'min_quantity' => (float) $carton->factor, 'price' => 9]]);
        $this->assertSame(round(9 * (float) $carton->factor, 2), $list2->priceFor($p, $carton, 1, 999)['price']);
    }

    public function test_group_list_applies_and_own_list_overrides_group(): void
    {
        $groupList = $this->list(['adjust_pct' => -20]);
        $own = $this->list(['adjust_pct' => -30]);
        $group = CustomerGroup::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مجموعة', 'price_list_id' => $groupList->id]);
        $this->customer->update(['customer_group_id' => $group->id, 'price_list_id' => null]);
        $this->assertSame($groupList->id, $this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->price_list_id);

        $this->customer->update(['price_list_id' => $own->id]);
        $this->assertSame($own->id, $this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->price_list_id);
    }

    public function test_inactive_expired_or_other_branch_lists_do_not_apply(): void
    {
        $this->customer->update(['price_list_id' => $this->list(['adjust_pct' => -20, 'is_active' => false])->id]);
        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->price_list_id);

        $this->customer->update(['price_list_id' => $this->list(['adjust_pct' => -20, 'ends_on' => now()->subDays(2)->toDateString()])->id]);
        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->price_list_id);

        $this->customer->update(['price_list_id' => $this->list(['adjust_pct' => -20, 'branch_ids' => [999999]])->id]);
        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->price_list_id);
    }

    public function test_promotions_are_skipped_on_list_lines_unless_allowed(): void
    {
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'عرض', 'type' => 'percent', 'value' => 10, 'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true]);
        $this->customer->update(['price_list_id' => $this->list(['adjust_pct' => -5])->id]);
        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->items->first()->promotion_id);

        $this->customer->update(['price_list_id' => $this->list(['adjust_pct' => -5, 'with_promotions' => true])->id]);
        $this->assertNotNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id])->items->first()->promotion_id);
    }

    public function test_manual_list_choice_needs_price_override_permission(): void
    {
        $list = $this->list(['adjust_pct' => -10]);
        // الكاشير ما عنده تعديل السعر → القائمة اليدوية تتجاهل
        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['price_list_id' => $list->id])->price_list_id);
        $this->assertSame($list->id, $this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['price_list_id' => $list->id], $this->owner)->price_list_id);
    }

    public function test_quotation_uses_customer_list_and_keeps_it_on_invoice(): void
    {
        $list = $this->list([], [['product_id' => $this->product->id, 'min_quantity' => 1, 'price' => 7.5]]);
        $this->customer->update(['price_list_id' => $list->id]);
        $preview = $this->actingAs($this->owner)->postJson(route('quotations.preview'), ['branch_id' => $this->register->branch_id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk()->json();
        $this->assertEquals(7.5, $preview['lines'][0]['list_price']);
        $this->assertSame($list->name, $preview['price_list']['name']);

        $this->actingAs($this->owner)->post(route('quotations.store'), ['branch_id' => $this->register->branch_id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertRedirect();
        $q = Quotation::with('items')->latest('id')->first();
        $this->assertSame($list->id, $q->price_list_id);
        $this->assertEquals(7.5, $q->items->first()->list_price);

        // القائمة تتغير بعد العرض: الفاتورة تبقى بسعر العرض ومنسوبة للقائمة
        $list->items()->update(['price' => 99]);
        $svc = app(QuotationService::class);
        $svc->confirm($q, $this->owner);
        $inv = $svc->invoice($q->fresh(), $this->register, [['method' => 'cash', 'amount' => 999]], $this->owner, 'simplified', null);
        $line = $inv->items->first();
        $this->assertSame($list->id, $line->price_list_id);
        $this->assertEqualsWithDelta(2 * ($this->price() - 7.5), (float) $line->price_list_saving, 0.01);
    }

    public function test_app_catalog_and_request_estimate_use_customer_list(): void
    {
        $list = $this->list([], [['product_id' => $this->product->id, 'min_quantity' => 1, 'price' => 6]]);
        $this->customer->update(['price_list_id' => $list->id]);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'Employee@123', 'device_name' => 't'])->json('token');
        $h = ['Authorization' => 'Bearer '.$token];
        $row = collect($this->getJson('/api/v1/products?per_page=100&register_id='.$this->register->id.'&party_id='.$this->customer->id, $h)->assertOk()->json('data'))->firstWhere('id', $this->product->id);
        $this->assertEquals(6, $row['price']);
        $this->assertEquals($this->price(), $row['base_price']);
        $c = collect($this->getJson('/api/v1/customers?q='.urlencode($this->customer->name), $h)->json('data'))->firstWhere('id', $this->customer->id);
        $this->assertSame($list->name, $c['price_list']['name']);
    }

    public function test_management_pages_bulk_pricing_and_print(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('price-lists.store'), ['name' => 'VIP', 'adjust_pct' => -3, 'is_active' => 1])->assertRedirect();
        $list = PriceList::where('name', 'VIP')->first();
        $this->get(route('price-lists.index'))->assertOk()->assertSee('VIP');
        $this->get(route('price-lists.index', ['tab' => 'groups']))->assertOk();

        $this->post(route('price-lists.items.store', $list), ['target' => 'product', 'product_id' => $this->product->id, 'min_quantity' => 1, 'mode' => 'price', 'price' => 5])->assertRedirect();
        $this->post(route('price-lists.items.store', $list), ['target' => 'product', 'product_id' => $this->product->id, 'min_quantity' => 1, 'mode' => 'price', 'price' => 4])->assertRedirect();
        $this->assertSame(1, $list->items()->count()); // نفس الشريحة تتحدث
        $this->post(route('price-lists.items.store', $list), ['target' => 'category', 'category_id' => $this->product->category_id, 'mode' => 'price', 'price' => 4])->assertSessionHasErrors('mode');

        $catCount = Product::where('category_id', $this->product->category_id)->where('is_active', true)->count();
        $this->post(route('price-lists.bulk', $list), ['category_id' => $this->product->category_id, 'basis' => 'cost', 'value' => 20, 'rounding' => '0.5', 'skip_existing' => 1])->assertRedirect();
        $this->assertEquals(4, $list->items()->where('product_id', $this->product->id)->value('price')); // ما تغيّر
        $this->assertGreaterThanOrEqual(1, $list->items()->count());
        $this->assertLessThanOrEqual($catCount, $list->items()->count());

        $this->post(route('price-lists.assign', $list), ['party_ids' => [$this->customer->id]])->assertRedirect();
        $this->assertSame($list->id, $this->customer->fresh()->price_list_id);

        $this->get(route('price-lists.show', $list))->assertOk()->assertSee($this->product->name);
        $this->get(route('price-lists.print', [$list, 'party' => $this->customer->id]))->assertOk()->assertSee($this->customer->name)->assertSee('4.00');
        $this->get(route('price-lists.pdf', $list))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('price-lists.export', $list))->assertOk();

        // الكاشير ممنوع من الإدارة
        $this->actingAs($this->cashier)->get(route('price-lists.index'))->assertForbidden();
    }

    public function test_used_list_cannot_be_deleted_and_group_crud(): void
    {
        $this->actingAs($this->owner);
        $list = $this->list(['adjust_pct' => -10]);
        $this->customer->update(['price_list_id' => $list->id]);
        $this->sell([['product_id' => $this->product->id, 'quantity' => 1]], ['party_id' => $this->customer->id]);
        $this->actingAs($this->owner)->delete(route('price-lists.destroy', $list))->assertSessionHasErrors('list');

        $this->post(route('customer-groups.store'), ['name' => 'موظفين', 'price_list_id' => $list->id])->assertRedirect();
        $g = CustomerGroup::where('name', 'موظفين')->first();
        $this->put(route('parties.update', $this->customer), ['kind' => 'individual', 'name' => $this->customer->name, 'customer_group_id' => $g->id, 'is_customer' => 1])->assertRedirect();
        $this->assertSame($g->id, $this->customer->fresh()->customer_group_id);
        $this->delete(route('customer-groups.destroy', $g))->assertRedirect();
        $this->assertNull($this->customer->fresh()->customer_group_id);
    }

    public function test_sales_by_price_list_and_customer_group_report(): void
    {
        $list = $this->list(['adjust_pct' => -10, 'name' => 'قائمة التقرير']);
        $group = CustomerGroup::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مجموعة التقرير', 'price_list_id' => $list->id]);
        $this->customer->update(['customer_group_id' => $group->id, 'price_list_id' => null]);
        $inv = $this->sell([['product_id' => $this->product->id, 'quantity' => 3]], ['party_id' => $this->customer->id]);
        $saving = (float) $inv->items->sum('price_list_saving');
        $this->assertGreaterThan(0, $saving);

        $q = ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()];
        $rows = $this->actingAs($this->owner)->get(route('reports.show', ['sales-by-price-list'] + $q))->assertOk()
            ->assertSee('قائمة التقرير')->viewData('rows');
        $r = $rows->firstWhere('name', 'قائمة التقرير');
        $this->assertSame([1, 1], [$r['count'], $r['customers']]);
        $this->assertEqualsWithDelta((float) $inv->total, $r['net'], 0.01);
        $this->assertEqualsWithDelta($saving, $r['saving'], 0.01);
        $this->assertEqualsWithDelta(10, $r['saving_pct'], 0.6);

        $g = $this->get(route('reports.show', ['sales-by-price-list'] + $q + ['pricing_view' => 'group']))->assertOk()->assertSee('مجموعة العملاء')->viewData('rows');
        $this->assertEqualsWithDelta((float) $inv->total, $g->firstWhere('name', 'مجموعة التقرير')['net'], 0.01);
        $this->get(route('reports.export', ['sales-by-price-list', 'csv'] + $q))->assertOk();
    }
}
