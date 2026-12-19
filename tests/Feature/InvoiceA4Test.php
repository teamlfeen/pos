<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\Tafqeet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** فاتورة A4 ثنائية اللغة: البائع والمشتري، والجدول، والإجمالي بالحروف، والنص النظامي، وPDF والرابط العام */
class InvoiceA4Test extends TestCase
{
    use RefreshDatabase;

    private function sell(?Party $party): Invoice
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $party?->forceFill(['establishment_id' => $owner->establishment_id])->save();
        $total = round((float) $product->price * 2, 2);
        $id = $this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'party_id' => $party?->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => $total + 100]],
        ])->assertCreated()->json('id');

        return Invoice::findOrFail($id);
    }

    public function test_a4_invoice_is_bilingual_with_seller_buyer_totals_in_words_and_legal_note(): void
    {
        $company = new Party(['kind' => 'company', 'name' => 'شركة الاختبار للمقاولات', 'address' => ['city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'postal_code' => '12611'], 'code' => 'C-A4', 'is_customer' => true, 'vat_number' => '310000000000003', 'cr_number' => '1010334455']);
        $invoice = $this->sell($company);

        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('البائع')->assertSee('Seller')->assertSee('المشتري')->assertSee('Buyer')
            ->assertSee($invoice->number)->assertSee($invoice->establishment->vat_number)->assertSee('شركة الاختبار للمقاولات')->assertSee('310000000000003')
            ->assertSee('Taxable')->assertSee('الإجمالي شامل الضريبة')->assertSee('Total incl. VAT')
            ->assertSee(Tafqeet::sar((float) $invoice->total))
            ->assertSee('للمادة 53')->assertSee('Article 53');

        $pdf = $this->get(route('invoices.pdf', $invoice))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    /** BUG-3858: الصفحة تطبع نفسها فور اكتمال تحميلها وخطوطها، بلا انتظار ثابت يؤخر نافذة الطباعة */
    public function test_autoprint_pages_print_as_soon_as_loaded(): void
    {
        $invoice = $this->sell(null);

        foreach (['thermal', 'a4'] as $format) {
            $this->get(route('invoices.print', [$invoice, 'format' => $format, 'autoprint' => 1]))->assertOk()
                ->assertSee("addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()))", false)
                ->assertDontSee('setTimeout(() => print()', false);
            $this->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()->assertDontSee('.then(() => print())', false);
        }
    }

    public function test_public_link_shows_simplified_invoice_for_walk_in_customer(): void
    {
        $invoice = $this->sell(null);
        $this->assertSame('simplified', $invoice->type);

        auth()->logout();
        $this->get(route('invoices.public', $invoice->public_token))->assertOk()
            ->assertSee('فاتورة ضريبية مبسطة')->assertSee('Simplified Tax Invoice')->assertSee('This simplified tax invoice')
            ->assertSee('عميل نقدي');
    }

    public function test_owner_sets_closing_message_and_terms_printed_on_front_back_and_thermal(): void
    {
        $invoice = $this->sell(null);
        $owner = User::where('email', 'admin@sabeel.test')->first();

        $this->actingAs($owner)->put(route('manage.invoice-settings'), [
            'closing' => 'نسعد بخدمتكم دائمًا', 'position' => 'front', 'thermal' => 1,
            'terms' => [
                ['title' => 'الاستبدال', 'text' => 'خلال 7 أيام بالفاتورة'],
                ['title' => '', 'text' => '   '],
                ['title' => null, 'text' => 'لا يُسترجع المنتج المستخدم'],
            ],
        ])->assertRedirect();
        $terms = $owner->establishment->fresh()->settings['invoice']['terms'];
        $this->assertCount(2, $terms, 'البند الفارغ لا يُحفظ');

        $front = $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('نسعد بخدمتكم دائمًا')->assertSee('الشروط والأحكام')->assertSee('الاستبدال:')->assertSee('خلال 7 أيام بالفاتورة')->assertSee('لا يُسترجع المنتج المستخدم')
            ->assertSee('alt="ر.س"', false)->getContent();
        $this->assertStringNotContainsString('class="page back"', $front);

        $this->put(route('manage.invoice-settings'), ['position' => 'back', 'thermal' => 0, 'terms' => [['text' => 'خلال 7 أيام بالفاتورة']]])->assertRedirect();
        $back = $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('في ظهر الفاتورة')->assertSee('class="page back"', false)->assertSee('شكرًا لتعاملكم معنا');
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertDontSee('خلال 7 أيام بالفاتورة');
        $this->assertStringStartsWith('%PDF', $this->get(route('invoices.pdf', $invoice))->getContent());

        $this->put(route('manage.invoice-settings'), ['position' => 'front', 'thermal' => 1, 'terms' => [['text' => 'خلال 7 أيام بالفاتورة']]]);
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('خلال 7 أيام بالفاتورة');

        $this->put(route('manage.invoice-settings'), ['position' => 'side'])->assertSessionHasErrors('position');
        $this->get(route('print-templates.index'))->assertOk()->assertSee('محتوى الفاتورة')->assertSee('خلال 7 أيام بالفاتورة');
        $this->get(route('structure'))->assertOk()->assertDontSee('data-tab="invoice"', false);
    }

    public function test_only_owner_can_change_invoice_terms(): void
    {
        $this->seed(DatabaseSeeder::class);
        $other = User::where('email', '!=', 'admin@sabeel.test')->get()->first(fn ($u) => ! $u->isOwner() && $u->can('settings')) ?? User::where('email', '!=', 'admin@sabeel.test')->get()->first(fn ($u) => ! $u->isOwner());
        $this->assertFalse($other->isOwner());
        $this->actingAs($other)->put(route('manage.invoice-settings'), ['position' => 'front'])->assertForbidden();
    }
}
