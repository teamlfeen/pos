<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** معاينة القوالب على فاتورة عيّنة لا تُحفظ، وتخطيط الفاتورة: ترتيب الأقسام وإخفاء الحقول وأعمدة الرأس */
class PrintSampleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->est = $this->owner->establishment;
    }

    public function test_invoice_sample_renders_every_format_without_saving_anything(): void
    {
        $before = Invoice::count();
        foreach (['a4', '80', '58'] as $f) {
            $this->actingAs($this->owner)->get(route('print-templates.sample', ['invoice', $f]))->assertOk()
                ->assertSee('INV-2026-000123')->assertSee('قهوة عربية فاخرة 500 غ');
        }
        $this->assertSame($before, Invoice::count());
        $this->get(route('print-templates.sample', ['quotation', '80']))->assertNotFound();
    }

    public function test_the_sample_renders_for_a_store_without_a_vat_number(): void
    {
        // BUG-4577: متجر غير مسجل في الضريبة: فاتورة العيّنة بلا رمز للهيئة، والمعاينة لا ترمي خطأ 500
        $this->est->forceFill(['vat_number' => null])->save();
        foreach (['a4', '80', '58'] as $f) {
            $html = $this->actingAs($this->owner)->get(route('print-templates.sample', ['invoice', $f, 'tpl' => 'standard']))->assertOk()
                ->assertSee('INV-2026-000123')->getContent();
            $this->assertStringNotContainsString('alt="ZATCA QR"', $html);
            $this->assertStringNotContainsString('حتى ‎‎', $html); // سطر الضمان بتاريخ انتهائه لا «حتى» فارغ
            $this->assertStringContainsString(now()->addYear()->format('Y-m-d'), $html);
        }
    }

    public function test_layout_orders_blocks_hides_fields_and_keeps_mandatory_ones(): void
    {
        $this->actingAs($this->owner)->post(route('print-templates.store'), [
            'document' => 'invoice', 'name' => 'فاتورة مرتبة', 'format' => 'a4', 'layout' => 1, 'header' => 'qr,logo,title',
            'order' => ['items', 'meta', 'parties', 'summary', 'extras', 'closing', 'terms', 'legal'],
            // meta والأصناف إلزاميان: غيابهما من show لا يخفيهما، وتاريخ التوريد وبطاقة الدفع مخفيان
            'show' => ['parties', 'summary', 'extras', 'closing', 'legal', 'cashier', 'currency', 'seller_cr', 'seller_address', 'seller_branch',
                'buyer_phone', 'buyer_address', 'row_number', 'name_en', 'col_discount', 'savings', 'words', 'legal_text', 'show_barcode', 'link_qr'],
            'swap' => ['parties'],
        ])->assertSessionHasNoErrors();
        $tpl = \App\Models\PrintTemplate::where('name', 'فاتورة مرتبة')->firstOrFail();
        $o = $tpl->options;
        $this->assertSame(['items', 'meta', 'parties', 'summary', 'extras', 'closing', 'terms', 'legal'], $o['order']);
        $this->assertEqualsCanonicalizing(['supply_date', 'payment'], $o['hide']);
        $this->assertFalse($o['show_terms']);
        $this->assertFalse($o['show_sku']);
        $this->assertSame(['parties'], $o['swap']);

        $html = $this->get(route('print-templates.sample', ['invoice', 'a4', 'tpl' => $tpl->public_id]))->assertOk()
            ->assertDontSee('تاريخ التوريد')->assertDontSee('رمز الصنف')->assertSee('تاريخ الإصدار')->getContent();
        // الأصناف قبل شريط البيانات، والمشتري قبل البائع، ورمز الهيئة قبل العنوان
        $this->assertLessThan(strpos($html, 'class="meta"'), strpos($html, 'class="items"'));
        $this->assertLessThan(strpos($html, 'البائع <span'), strpos($html, 'المشتري <span'));
        $this->assertLessThan(strpos($html, 'class="doc-title"'), strpos($html, 'alt="ZATCA QR"'));

        // الحراري: ترتيب ناقص يكمَّل، ومفتاح غير معروف يُهمل، وإخفاء الرمز يُحفظ لغير المسجل ولا يُطبَّق على الفاتورة الضريبية (BUG-4628)
        $o = \App\Support\PrintTemplates::normalize(['order' => 'totals,nope,items', 'hide' => 'qr,cashier,loyalty,shop'], '80');
        $this->assertLessThan(array_search('items', $o['order']), array_search('totals', $o['order']));
        $this->assertCount(10, $o['order']);
        $this->assertEqualsCanonicalizing(['cashier', 'loyalty', 'qr'], $o['hide']);
        $this->assertTrue(\App\Support\PrintTemplates::shows($o, 'qr', '80', false));
        $this->assertFalse(\App\Support\PrintTemplates::shows($o, 'qr', '80', true));
        $this->get(route('print-templates.sample', ['invoice', '80', 'preview' => ['hide' => 'cashier,payments']]))->assertOk()
            ->assertDontSee('الكاشير')->assertDontSee('نقاط الولاء')->assertSee('الإجمالي');
    }
}
