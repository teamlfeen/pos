<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\MedicalVisit;
use App\Models\MedicalVisitDrug;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\User;
use App\Services\Alternatives;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** البدائل والمنتجات المشابهة لكل الأنشطة، والصيدلية: بيانات الدواء والبديل الجنيس والوصفة وصرف وصفة الزيارة (TAS-2980) */
class ProductAlternativesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private int $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment_id;
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function item(string $name, float $price, float $stock = 0, array $attrs = []): Product
    {
        $p = Product::create(['establishment_id' => $this->est, 'sku' => 'T-'.substr(md5($name), 0, 10), 'type' => 'stock', 'name' => $name, 'unit' => 'علبة',
            'price' => $price, 'cost' => round($price / 2, 2), 'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true, 'tax_rate_id' => null] + $attrs);
        if ($stock > 0) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $p->id], ['quantity' => $stock]);
        }

        return $p;
    }

    private function sell(array $items, ?array $rx = null)
    {
        $total = collect($items)->sum(fn ($i) => $i[1] * Product::find($i[0])->price) * 1.15;

        return $this->postJson(route('pos.store'), array_filter([
            'cash_register_id' => $this->register->id, 'type' => 'simplified', 'prescription' => $rx,
            'items' => array_map(fn ($i) => ['product_id' => $i[0], 'quantity' => $i[1]], $items),
            'payments' => [['method' => 'cash', 'amount' => ceil($total) + 10]],
        ]));
    }

    public function test_drug_key_matches_the_same_ingredient_and_strength_written_differently(): void
    {
        $this->assertSame('paracetamol|500mg', Alternatives::drugKey(' Paracetamol ', '500 MG'));
        $this->assertSame(Alternatives::drugKey('Amoxicillin + Clavulanic acid', '625 mg'), Alternatives::drugKey('clavulanic acid / amoxicillin', '625mg'));
        $this->assertNotSame(Alternatives::drugKey('Paracetamol', '500 mg'), Alternatives::drugKey('Paracetamol', '1 g'));
        $this->assertNull(Alternatives::drugKey('  ', '500 mg'));
    }

    public function test_generic_alternatives_list_in_stock_first_then_cheapest(): void
    {
        $panadol = $this->item('بنادول 500', 12, 0, ['drug_ingredient' => 'Paracetamol', 'drug_strength' => '500 mg', 'drug_form' => 'tablet']);
        $adol = $this->item('أدول 500', 9, 20, ['drug_ingredient' => 'paracetamol', 'drug_strength' => '500mg']);
        $fevadol = $this->item('فيفادول 500', 7, 0, ['drug_ingredient' => 'PARACETAMOL', 'drug_strength' => '500 mg']);
        $other = $this->item('بنادول إكسترا', 15, 30, ['drug_ingredient' => 'Paracetamol + Caffeine', 'drug_strength' => '500 mg']);

        $rows = app(Alternatives::class)->for($panadol, $this->register->location_id);
        $this->assertSame([$adol->id, $fevadol->id], $rows->pluck('product.id')->all(), 'المتوفر أولًا، والتركيبة المختلفة ليست جنيسة');
        $this->assertSame(['generic', 'generic'], $rows->pluck('kind')->all());
        $this->assertSame(20.0, $rows[0]['stock']);
        $this->assertNotContains($other->id, $rows->pluck('product.id'));

        $this->assertSame([$adol->id, $fevadol->id, $panadol->id], app(Alternatives::class)->byIngredient($this->est, 'parace', $this->register->location_id)
            ->reject(fn ($r) => $r['product']->id === $other->id)->pluck('product.id')->values()->all());
    }

    public function test_product_dialog_saves_drug_data_and_relations_both_ways(): void
    {
        $cat = Category::create(['establishment_id' => $this->est, 'name' => 'أدوية الحرارة']);
        $alt = $this->item('بروفين 400', 14, 5);
        $similar = $this->item('ميجافين 400', 16, 5);
        $comp = $this->item('ميزان حرارة', 35, 5);
        $this->post(route('products.store'), [
            'name' => 'نوروفين 400', 'sku' => 'NUR-400', 'type' => 'stock', 'unit' => 'علبة', 'price' => 18, 'cost' => 9, 'is_active' => 1, 'category_id' => $cat->id,
            'drug_section' => 1, 'drug_ingredient' => 'Ibuprofen', 'drug_strength' => '400 mg', 'drug_form' => 'tablet', 'drug_maker' => 'Reckitt', 'sfda_no' => '1234-56', 'rx_required' => 0,
            'relations_form' => 1, 'relations' => [['related_id' => $alt->id, 'kind' => 'alternative'], ['related_id' => $similar->id, 'kind' => 'similar'], ['related_id' => $comp->id, 'kind' => 'complement'], ['related_id' => $alt->id, 'kind' => 'alternative']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $p = Product::where('sku', 'NUR-400')->where('establishment_id', $this->est)->firstOrFail();
        $this->assertSame('ibuprofen|400mg', $p->drug_key);
        $this->assertSame('Reckitt', $p->drug_maker);
        $this->assertSame(3, ProductRelation::where('product_id', $p->id)->count(), 'المكرر يُحفظ مرة واحدة');
        $this->assertSame(['alternative', 'similar', 'complement'], array_column($this->getJson($p->fresh()->formValues()['relations_url'])->assertOk()->json(), 'kind'));

        // البديل والمشابه في الاتجاهين، والمكمل من الصنف فقط
        $svc = app(Alternatives::class);
        $this->assertSame([$p->id => 'alternative'], $svc->relatedIds($alt));
        $this->assertSame([$p->id => 'similar'], $svc->relatedIds($similar));
        $this->assertSame([], $svc->relatedIds($comp, true));
        $this->assertArrayNotHasKey($comp->id, $svc->relatedIds($p));
        $this->assertSame('complement', $svc->relatedIds($p, true)[$comp->id]);

        // صنف من منشأة أخرى أو الصنف نفسه لا يُحفظ، والحفظ بلا صفوف يمسح العلاقات
        $svc->sync($p, [['related_id' => $p->id, 'kind' => 'alternative'], ['related_id' => 999999, 'kind' => 'alternative']]);
        $this->assertSame(0, ProductRelation::where('product_id', $p->id)->count());

        // نافذة بلا قسم الدواء لا تمسح بياناته
        $this->put(route('products.update', $p), ['name' => 'نوروفين 400', 'sku' => 'NUR-400', 'type' => 'stock', 'unit' => 'علبة', 'price' => 19, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Ibuprofen', $p->fresh()->drug_ingredient);
        $this->post(route('products.store'), ['name' => 'خطأ', 'sku' => 'BAD-1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 1, 'drug_section' => 1, 'sfda_no' => 'رقم عربي'])->assertSessionHasErrors('sfda_no');
    }

    public function test_suggested_alternatives_come_from_the_same_category_at_a_close_price_and_in_stock(): void
    {
        $cat = Category::create(['establishment_id' => $this->est, 'name' => 'شواحن']);
        $p = $this->item('شاحن 20 واط', 50, 0, ['category_id' => $cat->id]);
        $near = $this->item('شاحن 25 واط', 60, 4, ['category_id' => $cat->id]);
        $this->item('شاحن 100 واط', 200, 4, ['category_id' => $cat->id]); // بعيد السعر
        $this->item('شاحن 18 واط', 45, 0, ['category_id' => $cat->id]); // غير متوفر

        $rows = app(Alternatives::class)->for($p, $this->register->location_id);
        $this->assertSame([$near->id], $rows->pluck('product.id')->all());
        $this->assertSame('suggested', $rows[0]['kind']);

        // البديل المحدد يمنع الاقتراح
        app(Alternatives::class)->sync($p, [['related_id' => $this->item('شاحن آخر', 300, 1)->id, 'kind' => 'alternative']]);
        $this->assertSame(['alternative'], app(Alternatives::class)->for($p, $this->register->location_id)->pluck('kind')->all());
    }

    public function test_pos_screen_carries_alternatives_and_drug_data(): void
    {
        $a = $this->item('صنف أ', 10, 0, ['drug_ingredient' => 'Cetirizine', 'drug_strength' => '10 mg', 'rx_required' => true]);
        $b = $this->item('صنف ب', 11, 3);
        app(Alternatives::class)->sync($a, [['related_id' => $b->id, 'kind' => 'similar']]);

        $products = collect($this->get(route('pos', ['register' => $this->register->id]))->assertOk()->viewData('products'))->keyBy('id');
        $this->assertSame([[$b->id, 'similar']], $products[$a->id]['alts']);
        $this->assertSame([[$a->id, 'similar']], $products[$b->id]['alts']);
        $this->assertSame('cetirizine|10mg', $products[$a->id]['gk']);
        $this->assertSame('Cetirizine 10 mg', $products[$a->id]['ing']);
        $this->assertTrue($products[$a->id]['rx']);
        $this->assertFalse($products[$b->id]['rx']);
    }

    public function test_prescription_drug_needs_a_prescription_number_and_it_is_kept_on_the_invoice(): void
    {
        $rx = $this->item('أموكسيسيلين 500', 20, 10, ['drug_ingredient' => 'Amoxicillin', 'drug_strength' => '500 mg', 'rx_required' => true]);
        $otc = $this->item('فيتامين سي', 15, 10);

        $this->sell([[$otc->id, 1]])->assertCreated();
        $this->sell([[$rx->id, 1]])->assertStatus(422)->assertJsonValidationErrors('prescription.number');
        $id = $this->sell([[$rx->id, 1]], ['number' => 'RX-5521', 'doctor' => 'د. منى'])->assertCreated()->json('id');

        $invoice = Invoice::where('kind', 'sale')->latest('id')->firstOrFail();
        $this->assertEquals(['number' => 'RX-5521', 'doctor' => 'د. منى'], $invoice->meta['prescription']); // MySQL يرتب مفاتيح JSON
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('RX-5521')->assertSee('د. منى');
    }

    public function test_visit_prescription_is_written_by_the_doctor_and_dispensed_from_the_pos(): void
    {
        $drug = $this->item('أوجمنتين 625', 45, 10, ['drug_ingredient' => 'Amoxicillin + Clavulanic acid', 'drug_strength' => '625 mg', 'rx_required' => true]);
        $party = Party::create(['establishment_id' => $this->est, 'name' => 'سارة المريض', 'phone' => '0551112233', 'is_customer' => true]);
        $visit = MedicalVisit::create(['establishment_id' => $this->est, 'branch_id' => $this->register->branch_id, 'number' => 'VIS-000777', 'party_id' => $party->id, 'status' => 'done']);

        $this->post(route('medical.visits.drugs.store', $visit), ['product_id' => $drug->id, 'dose' => 'قرص واحد', 'frequency' => 'كل 12 ساعة', 'days' => 7, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post(route('medical.visits.drugs.store', $visit), ['name' => 'مرهم خارجي', 'quantity' => 1])->assertSessionHasNoErrors();
        $this->post(route('medical.visits.drugs.store', $visit), ['quantity' => 1])->assertSessionHasErrors('product_id');
        $this->assertSame('قرص واحد · كل 12 ساعة · 7 أيام', $visit->drugs()->first()->usage());
        $this->get(route('medical.visits.show', $visit))->assertOk()->assertSee('أوجمنتين 625')->assertSee('مرهم خارجي')->assertSee(route('pos', ['rx' => 'VIS-000777']), false);

        // الرابط بلا صندوق يختار صندوق فرع الزيارة ويُبقي الوصفة (لا يقف عند صفحة اختيار الصندوق فتضيع ?rx)
        $this->get(route('pos', ['rx' => 'VIS-000777']))->assertRedirect(route('pos', ['register' => $this->register->id, 'rx' => 'VIS-000777']));
        $this->get(route('pos', ['rx' => 'VIS-404']))->assertOk()->assertViewIs('pos-registers');

        // نقطة البيع تحمّل أدوية الوصفة غير المصروفة، ورقم الزيارة هو رقم الوصفة
        $load = $this->get(route('pos', ['register' => $this->register->id, 'rx' => 'VIS-000777']))->assertOk()->viewData('rxLoad');
        $this->assertSame('VIS-000777', $load['number']);
        $this->assertSame($party->id, $load['party_id']);
        $this->assertSame([$drug->id, null], array_column($load['items'], 'product_id'));

        // تُحمَّل مرة واحدة: لا تُحمَّل والصفحة تنتقل لإعداد الأجهزة (تعود إليها من next)، ولا وهي مفتوحة في فاتورة، ورقمها يُحفظ مع الفاتورة
        $this->get(route('pos', ['register' => $this->register->id, 'rx' => 'VIS-000777']))
            ->assertSee('window.POS_LEAVING = true;', false)
            ->assertSee('if (RX_LOAD && OPEN && !window.POS_LEAVING)', false)
            ->assertSee('t.snap?.rx?.no === RX_LOAD.number', false)
            ->assertSee("rx: \$('rxNo')?.value.trim()", false);

        $this->sell([[$drug->id, 1]], ['number' => 'VIS-000777'])->assertCreated();
        $invoice = Invoice::where('kind', 'sale')->latest('id')->firstOrFail();
        $this->assertSame($visit->id, $invoice->meta['prescription']['visit_id']);
        $this->assertSame('سارة المريض', $invoice->meta['prescription']['patient']);
        $dispensed = MedicalVisitDrug::where('product_id', $drug->id)->firstOrFail();
        $this->assertSame($invoice->id, $dispensed->invoice_id);

        // المصروف لا يُحذف، ولا يُحمَّل مرة أخرى
        $this->delete(route('medical.visits.drugs.destroy', [$visit, $dispensed]))->assertStatus(422);
        $this->assertSame([null], array_column($this->get(route('pos', ['register' => $this->register->id, 'rx' => 'VIS-000777']))->viewData('rxLoad')['items'], 'product_id'));
    }

    public function test_store_product_page_shows_alternatives_complements_and_the_prescription_badge(): void
    {
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pharma', 'name' => 'صيدلية الاختبار', 'is_active' => true, 'pickup' => true]);
        $p = $this->item('زيرتك 10', 25, 5, ['drug_ingredient' => 'Cetirizine', 'drug_strength' => '10 mg', 'rx_required' => true]);
        $generic = $this->item('سيتريزين 10', 12, 5, ['drug_ingredient' => 'cetirizine', 'drug_strength' => '10mg']);
        $comp = $this->item('مناديل مرطبة', 8, 5);
        app(Alternatives::class)->sync($p, [['related_id' => $comp->id, 'kind' => 'complement']]);

        $res = $this->get(route('store.product', ['slug' => $store->slug, 'product' => $p->public_id]))->assertOk();
        $this->assertSame([$generic->public_id], collect($res->viewData('alternatives'))->map(fn ($t) => Product::find((int) substr($t['key'], 1))->public_id)->all());
        $this->assertSame(['p'.$comp->id], collect($res->viewData('complements'))->pluck('key')->all());
        $res->assertSee('يُصرف بوصفة طبية')->assertSee('data-section="alternatives"', false)->assertSee('data-section="complements"', false);
        $this->assertNotContains('p'.$generic->id, collect($res->viewData('similar'))->pluck('key')->all(), 'لا يتكرر في المشابهة');
    }
}
