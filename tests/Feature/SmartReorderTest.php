<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\SmartReorder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmartReorderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Location $loc;

    private Party $s1;

    private Party $s2;

    /** @var Product[] */
    private array $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->loc = Location::whereIn('branch_id', $this->owner->branchIds())->orderBy('id')->first();
        $this->s1 = Party::where('is_supplier', true)->orderBy('id')->first();
        $this->s2 = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'S-T2', 'name' => 'مورد الاختبار الثاني',
            'is_supplier' => true, 'is_customer' => false, 'phone' => '0559998887']);
        // بداية نظيفة: بدون حركة بيع ولا حدود طلب ولا طلبات/أوامر سابقة
        DB::table('stock_movements')->whereIn('reason', ['sale', 'sale_return', 'production_use'])->delete();
        DB::table('stock_levels')->update(['reorder_level' => 0, 'quantity' => 100]);
        PurchaseRequest::query()->update(['status' => 'cancelled']);
        PurchaseOrder::query()->update(['status' => 'cancelled']);
        DB::table('purchase_items')->delete();
        $this->p = Product::where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->whereDoesntHave('units')->orderBy('id')->take(3)->get()->all();
        $this->assertCount(3, $this->p);
        Product::query()->update(['preferred_supplier_id' => null]);
    }

    private function low(Product $p, float $qty = 2, float $reorder = 10): void
    {
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->loc->id, 'product_id' => $p->id], ['quantity' => $qty, 'reorder_level' => $reorder]);
    }

    private function boughtFrom(Product $p, Party $s, float $cost): void
    {
        $id = DB::table('purchases')->insertGetId([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->loc->branch_id, 'location_id' => $this->loc->id, 'party_id' => $s->id,
            'user_id' => $this->owner->id, 'kind' => 'purchase', 'status' => 'posted', 'number' => 'T-'.uniqid(), 'purchase_date' => now()->toDateString(),
            'subtotal' => $cost, 'vat' => 0, 'total' => $cost, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('purchase_items')->insert(['purchase_id' => $id, 'product_id' => $p->id, 'quantity' => 1, 'unit_cost' => $cost, 'unit_factor' => 1,
            'vat_rate' => 0, 'vat' => 0, 'line_total' => $cost]);
    }

    private function proposals(): \Illuminate\Support\Collection
    {
        return app(SmartReorder::class)->proposals($this->owner->establishment_id, collect([$this->loc->id]), 30)['groups'];
    }

    public function test_groups_shortages_by_supplier_preferred_beats_last_and_unknown_goes_to_no_supplier(): void
    {
        [$a, $b, $c] = $this->p;
        $this->low($a);
        $this->low($b);
        $this->low($c);
        $this->boughtFrom($a, $this->s1, 7.5);
        $this->boughtFrom($b, $this->s1, 3);
        $b->update(['preferred_supplier_id' => $this->s2->id]); // المفضل يغلب آخر مورد

        $groups = $this->proposals()->keyBy(fn ($g) => $g['supplier']?->id ?? 0);
        $this->assertSame([$a->id], array_column($groups[$this->s1->id]['lines'], 'product_id'));
        $this->assertSame([$b->id], array_column($groups[$this->s2->id]['lines'], 'product_id'));
        $this->assertSame([$c->id], array_column($groups[0]['lines'], 'product_id'));
        $line = $groups[$this->s1->id]['lines'][0];
        $this->assertEquals(18, $line['quantity']); // يرجع لضعف حد الطلب: 20 − 2
        $this->assertEquals(7.5, $line['unit_cost']); // آخر سعر عند نفس المورد
        $this->assertSame(['تحت حد الطلب (10)'], $line['reasons']);
        $this->assertSame(null, $this->proposals()->last()['supplier']); // بدون مورد آخر القائمة

        $this->actingAs($this->owner)->get(route('smart-reorder.index'))->assertOk()->assertSee($this->s1->name)->assertSee('أصناف بلا مورد')->assertSee($c->name);
        // تحديد مورد للصنف اليتيم ينقله لمجموعة المورد
        $this->post(route('smart-reorder.assign'), ['product_id' => $c->id, 'supplier_id' => $this->s1->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->s1->id, $c->fresh()->preferred_supplier_id);
        $this->assertCount(2, $this->proposals()->firstWhere('supplier.id', $this->s1->id)['lines']);
    }

    public function test_approved_internal_request_joins_the_order_and_is_marked_ordered(): void
    {
        [$a, $b] = $this->p;
        $this->low($a);
        $this->boughtFrom($a, $this->s1, 5);
        $this->boughtFrom($b, $this->s1, 4);
        $this->actingAs($this->owner)->post(route('purchase-requests.store'), ['location_id' => $this->loc->id, 'priority' => 'normal',
            'items' => [['product_id' => $a->id, 'quantity' => 30], ['product_id' => $b->id, 'quantity' => 6]]])->assertSessionHasNoErrors();
        $pr = PurchaseRequest::latest('id')->first();
        $this->post(route('purchase-requests.approve', $pr))->assertSessionHasNoErrors();

        $g = $this->proposals()->firstWhere('supplier.id', $this->s1->id);
        $lines = collect($g['lines'])->keyBy('product_id');
        $this->assertEquals(30, $lines[$a->id]['quantity']); // الأكبر بين المقترح (18) والطلب (30)
        $this->assertEquals(6, $lines[$b->id]['quantity']);
        $this->assertContains('طلب داخلي '.$pr->number, $lines[$b->id]['reasons']);
        $this->assertSame([$pr->id], $g['request_ids']);

        // إنشاء بكمية معدلة → مسودة smart، والطلب صار «تم الطلب»
        $this->post(route('smart-reorder.store'), ['supplier_id' => $this->s1->id, 'location_id' => $this->loc->id,
            'pick' => [$a->id, $b->id], 'qty' => [$a->id => 25, $b->id => 6]])->assertRedirect(route('smart-reorder.index'))->assertSessionHasNoErrors();
        $po = PurchaseOrder::latest('id')->first();
        $this->assertSame(['draft', 'smart', $this->s1->id], [$po->status, $po->source, $po->party_id]);
        $this->assertEquals([25, 6], $po->items->sortBy('product_id')->pluck('quantity')->map(fn ($v) => (float) $v)->values()->all());
        $this->assertSame(['ordered', $po->id], [$pr->fresh()->status, $pr->fresh()->purchase_order_id]);

        // ما يتكرر: الأصناف في مسودة للموقع
        $r = app(SmartReorder::class)->proposals($this->owner->establishment_id, collect([$this->loc->id]), 30);
        $this->assertCount(0, $r['groups']);
        $this->assertSame(1, $r['drafted']); // الصنف الناقص موجود في المسودة (ينعرض كعدد بس)
    }

    public function test_excluded_item_keeps_the_request_open_and_unpicked_lines_are_not_ordered(): void
    {
        [$a, $b] = $this->p;
        $this->boughtFrom($a, $this->s1, 5);
        $b->update(['preferred_supplier_id' => $this->s2->id]);
        $this->actingAs($this->owner)->post(route('purchase-requests.store'), ['location_id' => $this->loc->id, 'priority' => 'normal',
            'items' => [['product_id' => $a->id, 'quantity' => 3], ['product_id' => $b->id, 'quantity' => 2]]]);
        $pr = PurchaseRequest::latest('id')->first();
        $this->post(route('purchase-requests.approve', $pr));

        // الطلب موزع على موردين: بعد أمر المورد الأول يبقى معتمد، وبعد الثاني يصير «تم الطلب»
        $this->post(route('smart-reorder.store'), ['supplier_id' => $this->s1->id, 'location_id' => $this->loc->id, 'pick' => [$a->id], 'qty' => [$a->id => 3]])->assertSessionHasNoErrors();
        $this->assertSame('approved', $pr->fresh()->status);
        $this->post(route('smart-reorder.store'), ['supplier_id' => $this->s2->id, 'location_id' => $this->loc->id, 'pick' => [], 'qty' => [$b->id => 2]])->assertSessionHasErrors('smart');
        $this->post(route('smart-reorder.store'), ['supplier_id' => $this->s2->id, 'location_id' => $this->loc->id, 'pick' => [$b->id], 'qty' => [$b->id => 2]])->assertSessionHasNoErrors();
        $this->assertSame('ordered', $pr->fresh()->status);
    }

    public function test_create_all_then_send_on_whatsapp_and_permission(): void
    {
        [$a, $b] = $this->p;
        $this->low($a);
        $this->low($b);
        $this->boughtFrom($a, $this->s1, 5);
        $b->update(['preferred_supplier_id' => $this->s2->id]);
        $this->s2->update(['phone' => '0551234567']);
        $this->s2->branches()->update(['phone' => null]);

        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('smart-reorder.index'))->assertForbidden();

        $this->actingAs($this->owner)->post(route('smart-reorder.store-all'), ['location' => $this->loc->id])->assertRedirect()->assertSessionHasNoErrors();
        $pos = PurchaseOrder::where('source', 'smart')->get();
        $this->assertEqualsCanonicalizing([$this->s1->id, $this->s2->id], $pos->pluck('party_id')->all());
        $this->get(route('smart-reorder.index'))->assertOk()->assertSee('بانتظار الإرسال للمورد')->assertSee('المخزون مغطّى');

        $po = $pos->firstWhere('party_id', $this->s2->id);
        $this->post(route('smart-reorder.send', $po))->assertRedirect()->assertSessionHas('wa');
        $this->assertSame('sent', $po->fresh()->status);
        $wa = session('wa')['url'];
        $this->assertStringStartsWith('https://wa.me/966551234567?text=', $wa);
        $this->assertStringContainsString(rawurlencode(route('purchase-orders.public', $po->fresh()->public_token)), $wa);
    }

    public function test_review_creates_one_draft_per_supplier_with_edits_exclusions_and_a_chosen_supplier(): void
    {
        [$a, $b, $c] = $this->p;
        foreach ($this->p as $p) {
            $this->low($p);
        }
        $this->boughtFrom($a, $this->s1, 5);
        $b->update(['preferred_supplier_id' => $this->s2->id]);
        $stock = DB::table('stock_levels')->where('location_id', $this->loc->id)->whereIn('product_id', [$a->id, $b->id, $c->id])->pluck('quantity', 'product_id');
        $k = fn ($p) => $this->loc->id.':'.$p->id;

        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->post(route('smart-reorder.drafts'), ['lines' => [$k($a) => ['pick' => 1, 'qty' => 1]]])->assertForbidden();

        $this->actingAs($this->owner)->post(route('smart-reorder.drafts'), ['save_preferred' => 1, 'lines' => [
            $k($a) => ['pick' => 1, 'qty' => 5, 'supplier_id' => $this->s1->id],
            $k($b) => ['qty' => 9, 'supplier_id' => $this->s2->id],          // مستبعد (غير محدد)
            $k($c) => ['pick' => 1, 'qty' => 4, 'supplier_id' => $this->s2->id], // كان بلا مورد
        ]])->assertRedirect(route('smart-reorder.index'))->assertSessionHasNoErrors();

        $pos = PurchaseOrder::with('items')->where('source', 'smart')->get()->keyBy('party_id');
        $this->assertCount(2, $pos);
        $this->assertSame('draft', $pos[$this->s1->id]->status);
        $this->assertSame([[$a->id, 5.0, 5.0]], $pos[$this->s1->id]->items->map(fn ($i) => [$i->product_id, (float) $i->quantity, (float) $i->unit_cost])->all());
        $this->assertSame([$c->id], $pos[$this->s2->id]->items->pluck('product_id')->all());
        $this->assertSame($this->loc->id, $pos[$this->s2->id]->location_id);
        $this->assertSame($this->s2->id, $c->fresh()->preferred_supplier_id);
        // المسودة لا تمس المخزون، والصنف المطلوب لا يُقترح مرة ثانية
        $this->assertEquals($stock->all(), DB::table('stock_levels')->where('location_id', $this->loc->id)->whereIn('product_id', [$a->id, $b->id, $c->id])->pluck('quantity', 'product_id')->all());
        $this->assertSame([$b->id], $this->proposals()->flatMap(fn ($g) => array_column($g['lines'], 'product_id'))->all());

        // صنف بلا مورد ولا اختيار ← لا ينشأ شيء ورسالة واضحة
        $this->post(route('smart-reorder.drafts'), ['lines' => [$k($b) => ['pick' => 1, 'qty' => 2]]])->assertSessionHas('status');
        $this->assertSame(3, PurchaseOrder::where('source', 'smart')->count()); // b له مورد مفضل s2
        $this->post(route('smart-reorder.drafts'), ['lines' => [$k($b) => ['pick' => 1, 'qty' => 2]]])->assertSessionHasErrors('smart');
    }

    public function test_review_button_for_one_supplier_only_and_links_from_dashboard_and_report(): void
    {
        [$a, $b] = $this->p;
        $this->low($a);
        $this->low($b);
        $this->boughtFrom($a, $this->s1, 5);
        $b->update(['preferred_supplier_id' => $this->s2->id]);
        $k = fn ($p) => $this->loc->id.':'.$p->id;

        $this->actingAs($this->owner)->get(route('smart-reorder.index'))->assertOk()->assertSee(route('smart-reorder.drafts'), false)->assertSee('إنشاء المسودات');
        $this->post(route('smart-reorder.drafts'), ['only' => $this->s2->id.':'.$this->loc->id, 'lines' => [
            $k($a) => ['pick' => 1, 'qty' => 3, 'supplier_id' => $this->s1->id],
            $k($b) => ['pick' => 1, 'qty' => 2, 'supplier_id' => $this->s2->id],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([$this->s2->id], PurchaseOrder::where('source', 'smart')->pluck('party_id')->all());

        $this->get(route('dashboard'))->assertOk()->assertSee(route('smart-reorder.index'), false);
        $this->get(route('reports.show', ['key' => 'stock-planning', 'plan_view' => 'buy']))->assertOk()->assertSee(route('smart-reorder.index', ['target' => 30]), false);
    }

    public function test_daily_command_notifies_or_drafts_without_duplicates(): void
    {
        [$a] = $this->p;
        $this->low($a);
        $this->boughtFrom($a, $this->s1, 5);
        $est = $this->owner->establishment;

        $this->artisan('stock:smart-reorder')->assertSuccessful(); // off: ولا شي
        $this->assertSame(0, PurchaseOrder::where('source', 'auto')->count());

        $this->actingAs($this->owner)->post(route('smart-reorder.settings'), ['mode' => 'notify', 'target' => 30])->assertSessionHasNoErrors();
        $manager = User::where('establishment_id', $est->id)->where('role', '!=', 'owner')->get()->first(fn ($u) => $u->can('purchase'));
        $this->artisan('stock:smart-reorder')->assertSuccessful();
        $this->assertSame(0, PurchaseOrder::where('source', 'auto')->count());
        $this->assertTrue($this->owner->fresh()->notifications()->where('data->kind', 'smart_reorder')->exists());
        if ($manager) {
            $this->assertTrue($manager->notifications()->where('data->kind', 'smart_reorder')->exists());
        }

        $this->post(route('smart-reorder.settings'), ['mode' => 'draft', 'target' => 30]);
        $this->artisan('stock:smart-reorder')->assertSuccessful();
        $this->artisan('stock:smart-reorder')->assertSuccessful();
        $auto = PurchaseOrder::where('source', 'auto')->get();
        $this->assertGreaterThanOrEqual(1, $auto->count());
        $this->assertSame(1, $auto->where('location_id', $this->loc->id)->where('party_id', $this->s1->id)->count()); // ما تكرر

        // إعداد غير المالك ممنوع
        $this->post(route('smart-reorder.settings'), ['mode' => 'bogus', 'target' => 30])->assertSessionHasErrors('mode');
    }

    public function test_product_dialog_saves_preferred_supplier(): void
    {
        [$a] = $this->p;
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('تطلب منه الطلبيات الذكية');
        $vals = $a->load('units', 'barcodes', 'branchPrices')->formValues();
        $this->put(route('products.update', $a), array_merge($vals, ['unit' => $a->unit, 'units' => [], 'has_units' => 0, 'branch_prices' => [], 'preferred_supplier_id' => $this->s2->id, 'barcodes' => '']))->assertSessionHasNoErrors();
        $this->assertSame($this->s2->id, $a->fresh()->preferred_supplier_id);
        $this->put(route('products.update', $a), array_merge($vals, ['unit' => $a->unit, 'units' => [], 'has_units' => 0, 'branch_prices' => [], 'preferred_supplier_id' => Party::where('is_supplier', false)->value('id'), 'barcodes' => '']))->assertSessionHasErrors('preferred_supplier_id');
    }

    public function test_supplier_field_is_optional_shown_in_list_and_set_by_quick_add_from_purchase_order(): void
    {
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('بدون — آخر مورد اشتُري منه');
        // بدون مورد عادي
        $this->postJson(route('products.quick'), ['name' => 'صنف بلا مورد', 'price' => 5])->assertCreated();
        $this->assertNull(Product::where('name', 'صنف بلا مورد')->value('preferred_supplier_id'));
        // من أمر الشراء: ياخذ مورد الأمر، ويظهر تحت اسمه في قائمة الأصناف
        $this->postJson(route('products.quick'), ['name' => 'كرتون مناديل', 'price' => 12, 'preferred_supplier_id' => $this->s2->id])->assertCreated();
        $this->assertSame($this->s2->id, Product::where('name', 'كرتون مناديل')->value('preferred_supplier_id'));
        $this->get(route('products', ['q' => 'كرتون مناديل']))->assertOk()->assertSee($this->s2->name);
    }
}
