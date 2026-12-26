<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2891: رأس نقطة البيع في صف واحد بقوائم منسدلة. TAS-2892: نافذة الفواتير وإعادة طباعة آخر فاتورة أو أي فاتورة */
class PosInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function sell(?int $party = null): Invoice
    {
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 50]);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), array_filter([
            'cash_register_id' => $this->register->id,
            'party_id' => $party,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ]))->assertCreated();

        return Invoice::findOrFail($res->json('id'));
    }

    public function test_header_is_one_row_with_dropdown_menus(): void
    {
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $bar = substr($html, strpos($html, 'id="posBar"'), 12000);
        foreach (['id="invTabs"', 'data-pos-menu="requests"', 'data-req-total', 'data-pos-menu="ops"', 'data-pos-menu="shift"', 'POS.invoices()', 'POS.reprintLast()', 'POS.returns()', 'POS.cashDlg()', 'POS.screens()', 'إغلاق الوردية', 'تفاصيل الوردية', 'role="menu"'] as $needle) {
            $this->assertStringContainsString($needle, $bar, $needle);
        }
        // الصف الثاني القديم (أزرار الطلبات ظاهرة على xl) لم يعد موجودًا، ورأس الصفحة يُخفى من sm مع وردية مفتوحة
        $this->assertStringNotContainsString('hidden shrink-0 items-center gap-2 xl:flex', $html);
        $this->assertStringContainsString('#pageHead { display: none }', $html);
        $this->assertSame(1, substr_count($html, 'id="netBadge"'));
        $this->assertSame(1, substr_count($html, 'data-req-total>'));
    }

    public function test_invoices_list_last_invoice_scopes_and_search(): void
    {
        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-IV', 'name' => 'نورة العتيبي', 'phone' => '0551234987', 'is_customer' => true]);
        $first = $this->sell();
        $second = $this->sell($party->id);

        $res = $this->getJson(route('pos.invoices', ['register' => $this->register->id]))->assertOk();
        $this->assertSame($second->id, $res->json('last.id'));
        $this->assertSame([$second->id, $first->id], array_slice(array_column($res->json('items'), 'id'), 0, 2));
        $this->assertStringContainsString('copy=reprint', $res->json('last.print_url'));
        $this->assertTrue($res->json('items.0.can_return'));
        $this->assertSame('966551234987', $res->json('items.0.wa.phone'));

        foreach (['نورة', '1234987', $second->number] as $q) {
            $ids = array_column($this->getJson(route('pos.invoices', ['register' => $this->register->id, 'q' => $q]))->json('items'), 'id');
            $this->assertSame([$second->id], $ids, $q);
        }
        $this->getJson(route('pos.invoices', ['register' => $this->register->id, 'scope' => 'today']))->assertOk()->assertJsonPath('items.0.id', $second->id);
        $this->getJson(route('pos.invoices', ['register' => $this->register->id, 'scope' => 'register']))->assertOk()->assertJsonPath('items.0.id', $second->id);
        $this->getJson(route('pos.invoices', ['register' => $this->register->id, 'scope' => 'week']))->assertStatus(422);
    }

    public function test_reprint_is_marked_as_copy_and_logged(): void
    {
        $invoice = $this->sell();
        // رقم الإعادة على النسخة (طلب حسن 21/12)
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'copy' => 'reprint']))->assertOk()->assertSee('نسخة — إعادة طباعة رقم 1');
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'copy' => 'reprint']))->assertOk()->assertSee('إعادة طباعة رقم 1'); // تحديث خلال دقيقة لا يُكرر السطر ولا الرقم
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4', 'copy' => 'reprint']))->assertOk()->assertSee('نسخة — إعادة طباعة رقم 2');
        // معاينة نقطة البيع (تُسجَّل عند «طباعة»): تعرض رقم الإعادة القادمة
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'copy' => 'reprint', 'log' => 'print']))->assertOk()->assertSee('إعادة طباعة رقم 3');

        $log = $invoice->fresh()->meta['reprints'];
        $this->assertCount(2, $log);
        $this->assertSame(['thermal', 'a4'], array_column($log, 'format'));
        $this->assertSame($this->owner->id, $log[0]['user_id']);

        // الطباعة العادية بلا علامة ولا تسجيل، وسجل الطباعة يظهر في صفحة الفاتورة
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertDontSee('نسخة — إعادة طباعة');
        $this->assertCount(2, $invoice->fresh()->meta['reprints']);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('سجل الطباعة');
        $this->getJson(route('pos.invoices', ['register' => $this->register->id]))->assertJsonPath('last.reprints', 2);

        // «طباعة آخر فاتورة» (autoprint): كل طبعة بعد ثوانٍ تحمل رقمًا جديدًا، والنقرة المزدوجة طبعة واحدة
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'copy' => 'reprint', 'autoprint' => 1]))->assertSee('إعادة طباعة رقم 3');
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'copy' => 'reprint', 'autoprint' => 1]))->assertSee('إعادة طباعة رقم 3');
        $this->travel(10)->seconds();
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'copy' => 'reprint', 'autoprint' => 1]))->assertSee('إعادة طباعة رقم 4');
    }

    /** TAS-3387: A4 والعرض في نوافذ منبثقة داخل نقطة البيع: معاينة الطباعة بمقاساتها وPDF، والتفاصيل بنافذة الفاتورة */
    public function test_a4_and_view_open_in_dialogs_inside_the_pos(): void
    {
        $invoice = $this->sell();
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        // «طباعة» واحدة تفتح المعاينة ويُختار منها المقاس (TAS-3608)، بلا زرّي «حراري» و«A4» منفصلين
        $this->assertStringContainsString("window.printDialog.open(v.preview_url)", $html);
        // والإجراءات كلها قائمة واحدة لكل فاتورة (طلب حسن 18/12)، تُرسم فوق القائمة المتمررة
        $this->assertStringContainsString('data-iv-menu', $html);
        $this->assertStringContainsString("['preview', __('طباعة')", $html);
        $this->assertStringContainsString("['show', __('عرض')", $html);
        $this->assertStringNotContainsString('data-do="thermal"', $html);
        $this->assertStringNotContainsString('data-do="a4"', $html);
        $this->assertStringContainsString("window.peek.open(v.show_url)", $html);
        $this->assertStringNotContainsString("window.open(v.a4_url", $html);
        $this->assertStringNotContainsString('href="${esc(v.show_url)}" target="_blank"', $html);

        $row = collect($this->getJson(route('pos.invoices', ['register' => $this->register->id]))->assertOk()->json('items'))->firstWhere('id', $invoice->id);
        $this->assertSame(route('invoices.print', [$invoice, 'format' => 'a4', 'copy' => 'reprint']), $row['a4_url']);
        $this->assertStringNotContainsString('autoprint', $row['a4_url']); // المعاينة لا تطبع نفسها عند الفتح
        $this->assertSame(route('invoices.print', [$invoice, 'copy' => 'reprint', 'log' => 'print']), $row['preview_url']); // بمقاس طابعة الصندوق

        // صفحة الطباعة فيها شريط النافذة: المقاسات الثلاثة وتحميل PDF، والمعاينة بمقاس الصندوق كذلك
        $preview = $this->get($row['preview_url'])->assertOk()->getContent();
        $this->assertSame(3, substr_count($preview, 'data-pd-format'));

        // فتح المعاينة وتبديل مقاسها لا يُسجَّل طباعة؛ «طباعة» في النافذة تسجّل نسخة واحدة بالمقاس المعروض (TAS-3608)
        $this->assertStringContainsString('format=a4&amp;copy=reprint&amp;log=print', $preview);
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4', 'copy' => 'reprint', 'log' => 'print']))->assertOk()
            ->assertSee('<meta name="pd-print-log" content="'.e(route('invoices.reprinted', [$invoice, 'format' => 'a4'])).'"', false);
        $this->assertEmpty($invoice->fresh()->meta['reprints'] ?? []);
        $this->postJson(route('invoices.reprinted', [$invoice, 'format' => 'a4']))->assertOk()->assertJsonPath('reprints', 1);
        $this->postJson(route('invoices.reprinted', [$invoice, 'format' => 'a4']))->assertOk()->assertJsonPath('reprints', 1); // نقرة مزدوجة
        $this->travel(10)->seconds();
        $this->postJson(route('invoices.reprinted', [$invoice, 'format' => 'a4']))->assertOk()->assertJsonPath('reprints', 2); // طبعة جديدة بعد ثوانٍ: رقم جديد
        $this->assertSame('a4', $invoice->fresh()->meta['reprints'][0]['format']);
        $this->assertStringContainsString("querySelector('meta[name=\"pd-print-log\"]')", file_get_contents(resource_path('js/app.js')));
        $print = $this->get($row['a4_url'])->assertOk()->getContent();
        $this->assertStringContainsString('data-pd-toolbar', $print);
        $this->assertSame(3, substr_count($print, 'data-pd-format'));
        $this->assertStringContainsString('data-pd-pdf', $print);
        $this->assertStringContainsString('format=thermal&amp;width=80&amp;copy=reprint', $print);

        // «عرض» يأخذ جزء النافذة لا الصفحة كاملة
        $peek = $this->get($row['show_url'], ['X-Peek' => '1'])->assertOk()->getContent();
        $this->assertStringContainsString($invoice->number, $peek);
        $this->assertStringNotContainsString('<html', $peek);
    }

    public function test_cashier_without_sell_permission_cannot_list(): void
    {
        $user = User::factory()->create(['establishment_id' => $this->owner->establishment_id]);
        $this->actingAs($user)->getJson(route('pos.invoices', ['register' => $this->register->id]))->assertForbidden();
    }
}
