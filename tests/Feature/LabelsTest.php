<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_builder_prefills_from_product_variants_purchase_and_batch(): void
    {
        $this->actingAs($this->owner);
        $shoe = Product::withoutGlobalScope('templates')->where('sku', 'SHOE')->firstOrFail();
        $preset = $this->get(route('labels.index', ['product' => $shoe->id]))->assertOk()->assertSee('ملصقات الباركود')->viewData('preset');
        $this->assertCount(15, $preset);

        $purchase = Purchase::where('kind', 'purchase')->where('status', 'received')->whereHas('items')->firstOrFail();
        $preset = $this->get(route('labels.index', ['purchase' => $purchase->id]))->assertOk()->viewData('preset');
        $this->assertSame($purchase->items()->count(), count($preset));
        $this->assertSame((int) ceil((float) $purchase->items()->first()->quantity), $preset[0]['copies']);

        $batch = StockBatch::where('quantity', '>', 0)->firstOrFail();
        $preset = $this->get(route('labels.index', ['batch' => $batch->id]))->viewData('preset');
        $this->assertSame($batch->id, $preset[0]['batch_id']);

        // الكاشير بدون صلاحية مخزون ولا مشتريات
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        if ($cashier && ! $cashier->can('stock') && ! $cashier->can('purchase')) {
            $this->actingAs($cashier)->get(route('labels.index'))->assertForbidden();
        }
    }

    public function test_opening_the_print_url_directly_returns_to_the_builder(): void
    {
        // تحديث صفحة الطباعة (أو فتحها برابط) كان يعطي 405
        $this->actingAs($this->owner)->get('/labels/print')->assertRedirect(route('labels.index'));
        // والطباعة تُفتح في نافذة داخل الصفحة: النموذج target=_blank وapp.js يحوّله إلى إطار النافذة
        $this->get(route('labels.index'))->assertOk()->assertSee('target="_blank" id="lblForm"', false);
    }

    public function test_print_renders_copies_with_vat_inclusive_price_unit_barcode_and_batch(): void
    {
        $this->actingAs($this->owner);
        $cable = Product::with('units')->where('name', 'like', 'كيبل%')->firstOrFail();
        $box = $cable->units->first();
        $batch = StockBatch::where('quantity', '>', 0)->with('product')->firstOrFail();
        $est = $this->owner->establishment;

        $res = $this->post(route('labels.print'), [
            'template' => '50x25', 'fields' => ['name', 'price', 'batch'],
            'items' => [
                ['product_id' => $cable->id, 'copies' => 2],
                ['product_id' => $cable->id, 'unit_id' => $box->id, 'copies' => 1],
                ['product_id' => $batch->product_id, 'batch_id' => $batch->id, 'copies' => 3],
            ],
        ])->assertOk();
        $labels = $res->viewData('labels');
        $this->assertCount(6, $labels);
        $this->assertSame($box->barcode ?: ($cable->barcodes()->value('barcode') ?: $cable->sku), $labels[2]['code']);
        $expected = $cable->salePrice(null, null) * ($est->prices_include_vat ? 1 : 1.15);
        $this->assertEqualsWithDelta($expected, $labels[0]['price'], 0.01);
        $this->assertSame($batch->batch_no, $labels[3]['batch']['no']);
        $res->assertSee('طباعة 6 ملصق')->assertSee($batch->batch_no)->assertDontSee('اسم المنشأة');

        // ورق A4 مع تخطي أول 5 خانات مستخدمة
        $a4 = $this->post(route('labels.print'), ['template' => 'a4-24', 'skip' => 5, 'items' => [['product_id' => $cable->id, 'copies' => 20]]])->assertOk();
        $this->assertSame(5, $a4->viewData('skip'));
        $this->assertSame(2, substr_count($a4->getContent(), 'class="sheet a4"'));

        $this->post(route('labels.print'), ['template' => 'nope', 'items' => [['product_id' => $cable->id, 'copies' => 1]]])->assertSessionHasErrors('template');
    }
}
