<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\User;
use App\Support\PrintTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الطباعة والقوالب: قوالب العميل لكل نوع، والافتراضي للمنشأة ولكل جهاز، والمعاينة الحية */
class PrintTemplatesTest extends TestCase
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

    private function invoice(): Invoice
    {
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->whereNotNull('sku')->first();
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated()->json('id');

        return Invoice::findOrFail($id);
    }

    public function test_owner_creates_a_template_and_the_page_lists_it_with_the_standard_ones(): void
    {
        $this->actingAs($this->owner)->get(route('print-templates.index'))->assertOk()
            ->assertSee('القياسي')->assertSee('حراري 58 ملم')->assertSee('محتوى الفاتورة');

        $this->post(route('print-templates.store'), ['format' => '80'])->assertSessionHasErrors('name');
        $this->post(route('print-templates.store'), ['name' => 'إيصال مختصر', 'format' => '80', 'logo_place' => 'center'])->assertSessionHasNoErrors();
        $tpl = PrintTemplate::where('name', 'إيصال مختصر')->firstOrFail();
        // مكان A4 لا يصلح للحراري فيرجع لأول خيار، والمعرّف عشوائي
        $this->assertSame('top', $tpl->options['logo_place']);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{20}$/', $tpl->public_id);
        $this->get(route('print-templates.index'))->assertSee('إيصال مختصر');

        // صاحب صلاحية الإعدادات غير المالك يرى ولا يعدّل
        $manager = User::where('email', 'manager@lfeen.test')->first();
        $this->actingAs($manager)->post(route('print-templates.store'), ['name' => 'x', 'format' => 'a4'])->assertForbidden();
    }

    public function test_template_flags_shape_the_printed_invoice(): void
    {
        $invoice = $this->invoice();
        $sku = $invoice->items->first()->product->sku;
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertSee('رمز الصنف')->assertSee($sku);

        $this->post(route('print-templates.store'), ['name' => 'A4 بلا رموز', 'format' => 'a4', 'show_sku' => 0, 'show_barcode' => 0, 'closing' => 'نراكم قريبًا'])->assertSessionHasNoErrors();
        $tpl = PrintTemplate::where('name', 'A4 بلا رموز')->firstOrFail();
        $html = $this->get(route('invoices.print', [$invoice, 'format' => 'a4', 'tpl' => $tpl->public_id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('رمز الصنف', $html);
        $this->assertStringContainsString('نراكم قريبًا', $html);
        $this->assertStringContainsString('tpl='.$tpl->public_id, $html, 'تحميل PDF بالقالب نفسه');

        // المعاينة الحية: خيارات غير محفوظة فوق القالب، للمالك فقط
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80, 'preview' => ['font' => 'lg']]))->assertSee('font-size: 13.8px', false);
        $this->get(route('invoices.pdf', [$invoice, 'tpl' => $tpl->public_id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_default_per_format_and_per_register_template(): void
    {
        $invoice = $this->invoice();
        $this->post(route('print-templates.store'), ['name' => 'افتراضي 80', 'format' => '80', 'closing' => 'رسالة الافتراضي'])->assertSessionHasNoErrors();
        $this->post(route('print-templates.store'), ['name' => 'قالب الصندوق', 'format' => '80', 'closing' => 'رسالة الصندوق'])->assertSessionHasNoErrors();
        $this->post(route('print-templates.store'), ['name' => 'قالب A4', 'format' => 'a4'])->assertSessionHasNoErrors();
        [$def, $own, $a4] = PrintTemplate::orderBy('id')->get()->all();

        $thermal = fn () => $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertOk();
        $this->put(route('print-templates.default'), ['format' => '80', 'key' => $def->public_id])->assertSessionHasNoErrors();
        $this->put(route('print-templates.default'), ['format' => '80', 'key' => $a4->public_id])->assertNotFound(); // قالب نوع آخر
        $thermal()->assertSee('رسالة الافتراضي');

        // قالب الجهاز يسبق افتراضي المنشأة، وقالب نوع آخر لا يُربط بالجهاز
        $this->register->update(['printer_type' => 'thermal80']);
        $this->put(route('print-templates.registers'), ['registers' => [$this->register->id => $a4->public_id]])->assertSessionHasNoErrors();
        $this->assertNull($this->register->fresh()->print_template_id);
        $this->put(route('print-templates.registers'), ['registers' => [$this->register->id => $own->public_id]])->assertSessionHasNoErrors();
        $this->assertSame($own->id, $this->register->fresh()->print_template_id);
        $thermal()->assertSee('رسالة الصندوق');
        $this->assertSame('رسالة الصندوق', PrintTemplates::resolve($this->owner->establishment, '80', $this->register->fresh())['options']['closing']);
        // ?tpl=standard يطبع بالقياسي مهما كان الافتراضي
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80, 'tpl' => 'standard']))->assertDontSee('رسالة الصندوق')->assertDontSee('رسالة الافتراضي');

        // حذف القالب: الجهاز والافتراضي يرجعان للقياسي، وحفظ المحتوى لا يمسح الافتراضي
        $this->put(route('manage.invoice-settings'), ['position' => 'front', 'closing' => 'شكرًا'])->assertRedirect(route('print-templates.index').'#tab-content');
        $this->assertSame($def->public_id, PrintTemplates::defaultKey($this->owner->establishment->fresh(), '80'));
        $this->delete(route('print-templates.destroy', $own))->assertSessionHasNoErrors();
        $this->delete(route('print-templates.destroy', $def))->assertSessionHasNoErrors();
        $this->assertNull($this->register->fresh()->print_template_id);
        $this->assertSame(PrintTemplates::STANDARD, PrintTemplates::defaultKey($this->owner->establishment->fresh(), '80'));
    }

    public function test_receipt_banner_prints_above_the_logo_in_thermal_only(): void
    {
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => array_merge($est->settings['invoice'] ?? [], ['logo' => null])])]);
        $invoice = $this->invoice();
        $banner = ['banner_title' => 'بالغوا بالدفاع عن وطنكم', 'banner_text' => "فالوطن عقيدة\nوكرامة", 'banner_tagline' => 'فالأوطان لا تحيا إلا بأبنائها',
            'banner_box_title' => 'المادة الرابعة والثلاثون', 'banner_box_text' => 'الدفاع عن الوطن واجب', 'banner_size' => 'xl', 'banner_frame' => 'double'];

        // القياسي 80: تُحفظ في إعدادات المنشأة وتُطبع أول الإيصال قبل اسم المتجر
        $this->actingAs($this->owner)->put(route('print-templates.standard', '80'), $banner)->assertSessionHasNoErrors();
        $o = PrintTemplates::standard($est->fresh(), '80');
        $this->assertSame(['xl', 'double', 'top'], [$o['banner_size'], $o['banner_frame'], $o['banner_place']]);
        // بلا إطار ما لم يُختر (طلب حسن 08/12: «شيل البوردر»)
        $this->assertSame('none', PrintTemplates::banner(['banner_title' => 'x'], '80')['banner_frame']);
        $html = $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertOk()
            ->assertSeeInOrder(['بالغوا بالدفاع عن وطنكم', 'فالوطن عقيدة', 'فالأوطان لا تحيا إلا بأبنائها', 'المادة الرابعة والثلاثون', 'الدفاع عن الوطن واجب', $est->name])->getContent();
        $this->assertStringContainsString('border:3px double #000', $html);
        $this->assertStringContainsString('font-size:2.8em', $html);

        // 58 وA4 بلا لافتة
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertDontSee('بالغوا بالدفاع');
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertDontSee('بالغوا بالدفاع');
        $this->assertNull(PrintTemplates::normalize($banner, 'a4')['banner_title']);

        // قالب مخصّص: اللافتة آخر الإيصال، والمعاينة الحية تغيّرها قبل الحفظ، والحدود والقيم غير المعروفة
        $this->post(route('print-templates.store'), ['name' => 'رمضان', 'format' => '80', 'banner_title' => 'رمضان كريم', 'banner_place' => 'bottom'])->assertSessionHasNoErrors();
        $tpl = PrintTemplate::where('name', 'رمضان')->firstOrFail();
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80, 'tpl' => $tpl->public_id]))->assertSeeInOrder([$est->name, 'رمضان كريم']);
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80, 'tpl' => $tpl->public_id, 'preview' => ['banner_title' => 'عيد مبارك']]))->assertSee('عيد مبارك')->assertDontSee('رمضان كريم');
        $this->post(route('print-templates.store'), ['name' => 'x', 'format' => '80', 'banner_frame' => 'wavy', 'banner_title' => str_repeat('ب', 121)])->assertSessionHasErrors(['banner_frame', 'banner_title']);

        // تفريغ النصوص يخفي اللافتة
        $this->put(route('print-templates.standard', '80'), ['banner_title' => '', 'banner_text' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(PrintTemplates::hasBanner(PrintTemplates::standard($est->fresh(), '80')));
        $this->get(route('print-templates.index'))->assertOk()->assertSee('لافتة الإيصال')->assertSee('رمضان كريم');
    }

    public function test_standard_template_options_are_kept_in_the_establishment_settings(): void
    {
        $this->actingAs($this->owner)->put(route('print-templates.standard', '58'), ['logo_place' => 'bottom', 'logo_size' => 20, 'footer_place' => 'top', 'show_terms' => 0, 'show_barcode' => 0, 'font' => 'sm'])->assertSessionHasNoErrors();
        $o = PrintTemplates::standard($this->owner->establishment->fresh(), '58');
        $this->assertSame(['bottom', 20, 'top', false, false, 'sm'], [$o['logo_place'], $o['logo_size'], $o['footer_place'], $o['show_terms'], $o['show_barcode'], $o['font']]);
        // الباركود ظاهر افتراضيًا في A4، ومخفي في الحراري حتى يضيفه التاجر (TAS-3701)
        $this->assertTrue(PrintTemplates::standard($this->owner->establishment->fresh(), 'a4')['show_barcode']);
        $this->assertFalse(PrintTemplates::standard($this->owner->establishment->fresh(), '80')['show_barcode']);

        $invoice = $this->invoice();
        $html = $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertOk()->getContent();
        $this->assertStringNotContainsString('alt="'.$invoice->number.'"', $html, 'بلا باركود رقم الفاتورة');
    }

    public function test_receipt_qr_is_large_by_default_and_its_size_is_a_template_option(): void
    {
        $this->actingAs($this->owner);
        $invoice = $this->invoice();
        $qr = fn (int $w, array $q = []) => $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => $w] + $q))->assertOk();

        // الافتراضي «كبير» (TAS-3354): كان 28 ملم في 58 و32 في 80
        $qr(58)->assertSee('width:36mm;height:36mm', false);
        $qr(80)->assertSee('width:44mm;height:44mm', false);
        $qr(58, ['preview' => ['qr_size' => 'xl']])->assertSee('width:42mm;height:42mm', false);

        $this->put(route('print-templates.standard', '58'), ['qr_size' => 'md'])->assertSessionHasNoErrors();
        $this->assertSame('md', PrintTemplates::standard($this->owner->establishment->fresh(), '58')['qr_size']);
        $qr(58)->assertSee('width:28mm;height:28mm', false);

        $this->post(route('print-templates.store'), ['name' => 'رمز كبير جدًا', 'format' => '80', 'qr_size' => 'xl'])->assertSessionHasNoErrors();
        $qr(80, ['tpl' => PrintTemplate::where('name', 'رمز كبير جدًا')->value('public_id')])->assertSee('width:56mm;height:56mm', false);
        $this->post(route('print-templates.store'), ['name' => 'x', 'format' => '80', 'qr_size' => 'huge'])->assertSessionHasErrors('qr_size');
    }

    public function test_receipt_barcode_is_off_by_default_and_the_merchant_adds_it(): void
    {
        $invoice = $this->invoice();
        $alt = 'alt="'.$invoice->number.'"';
        $this->assertStringNotContainsString($alt, $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertOk()->getContent());

        $this->put(route('print-templates.standard', '80'), ['layout' => 1, 'show' => ['shop', 'title', 'meta', 'items', 'totals', 'payments', 'qr', 'closing', 'show_barcode']])->assertSessionHasNoErrors();
        $this->assertStringContainsString($alt, $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->getContent());
    }

    public function test_receipt_promo_qr_points_where_the_merchant_chooses(): void
    {
        $invoice = $this->invoice();
        $est = $invoice->establishment;
        $print = fn (array $q = []) => $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80] + $q))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-promo', $print(), 'بلا وجهة لا يُطبع شيء');

        // بطاقة الولاء: صفحة تسجيل العميل لصندوق الفاتورة، بالنص الافتراضي
        $this->put(route('print-templates.standard', '80'), ['promo_target' => 'loyalty'])->assertSessionHasNoErrors();
        $tpl = PrintTemplates::standard($est->fresh(), '80');
        // رابط قصير بلا توقيع في الرمز (أقل كثافة فيُقرأ من الورق الحراري)، يحوّل إلى صفحة التسجيل الموقّعة
        $short = PrintTemplates::promoUrl($tpl, $invoice);
        $this->assertSame(\App\Http\Controllers\CustomerJoinController::shortUrl($invoice->cashRegister), $short);
        $this->assertStringNotContainsString('signature', $short);
        $this->assertLessThan(70, strlen($short));
        $this->get($short)->assertRedirect(\App\Http\Controllers\CustomerJoinController::url($invoice->cashRegister));
        $this->get(route('join.short', 'nosuchregister000000'))->assertNotFound();
        $html = $print();
        $this->assertMatchesRegularExpression('/data-promo.*?base64,([^"]+)/s', $html);
        preg_match('/data-promo.*?base64,([^"]+)/s', $html, $m);
        $this->assertStringContainsString('shape-rendering="crispEdges"', base64_decode($m[1]), 'حواف حادة بلا رمادي على الورق الحراري');
        $this->assertStringContainsString('data-promo', $html);
        $this->assertStringContainsString('امسح الرمز وانضم لبطاقة الولاء', $html);

        // المنيو: رابط منيو فرع الفاتورة
        $this->put(route('print-templates.standard', '80'), ['promo_target' => 'menu', 'promo_text' => 'منيو الفرع'])->assertSessionHasNoErrors();
        $this->assertSame($invoice->branch->menuUrl(), PrintTemplates::promoUrl(PrintTemplates::standard($est->fresh(), '80'), $invoice));
        $this->assertStringContainsString('منيو الفرع', $print());

        // رابط حر: http/https فقط وإجباري لهذه الوجهة
        $this->put(route('print-templates.standard', '80'), ['promo_target' => 'url'])->assertSessionHasErrors('promo_url');
        $this->put(route('print-templates.standard', '80'), ['promo_target' => 'url', 'promo_url' => 'javascript:alert(1)'])->assertSessionHasErrors('promo_url');
        $this->put(route('print-templates.standard', '80'), ['promo_target' => 'url', 'promo_url' => 'https://example.com/join'])->assertSessionHasNoErrors();
        $this->assertSame('https://example.com/join', PrintTemplates::promoUrl(PrintTemplates::standard($est->fresh(), '80'), $invoice));

        // المتجر الإلكتروني غير موجود: لا يُطبع رمز فارغ
        \App\Models\OnlineStore::where('establishment_id', $est->id)->update(['is_active' => false]);
        $this->assertNull(PrintTemplates::promoUrl(['promo_target' => 'store'], $invoice));

        // إخفاء القسم من قائمة الأقسام يخفيه مع بقاء الوجهة، والمعاينة الحية تتبع النموذج
        $this->put(route('print-templates.standard', '80'), ['layout' => 1, 'show' => ['shop', 'title', 'meta', 'items', 'totals', 'payments', 'qr', 'closing']])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('data-promo', $print());
        $this->assertStringContainsString('عرض خاص', $this->get(route('print-templates.sample', ['doc' => 'invoice', 'format' => '80', 'tpl' => 'standard', 'preview' => ['promo_target' => 'menu', 'promo_text' => 'عرض خاص', 'hide' => '']]))->assertOk()->getContent());

        // A4 لا يحمل الرمز الترويجي
        $this->assertSame('none', PrintTemplates::normalize(['promo_target' => 'menu'], 'a4')['promo_target']);
    }

    public function test_tax_free_merchant_removes_the_receipt_qr_and_sees_plain_invoice_wording(): void
    {
        $est = $this->owner->establishment;
        $vat = $est->vat_number;
        $est->forceFill(['vat_number' => null])->save();
        $invoice = $this->invoice();
        $this->assertEqualsWithDelta(0, (float) $invoice->vat, 0.001);
        $qr = 'alt="QR"';
        $print = fn () => $this->get(route('invoices.print', [$invoice->fresh(), 'format' => 'thermal', 'width' => 80]))->assertOk()->getContent();
        // الافتراضي بلا رمز عرض الفاتورة (طلب حسن 22/12)، ويضيفه التاجر من القالب
        $this->assertStringNotContainsString($qr, $print());
        $this->put(route('print-templates.standard', '80'), ['layout' => 1, 'show' => ['shop', 'title', 'meta', 'items', 'totals', 'payments', 'qr', 'closing']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('امسح الرمز لعرض الفاتورة', $print());

        // صفحة القوالب: «الفاتورة» لا «الفاتورة الضريبية»، والرمز اختياري
        $page = $this->get(route('print-templates.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('الفاتورة الضريبية', $page);
        $this->assertStringContainsString('رمز عرض الفاتورة', $page);
        $this->assertDoesNotMatchRegularExpression('/name="show\[\]" value="qr"[^>]*data-locked/', $page);

        // يزيل الرمز من القالب القياسي فيُطبع الإيصال بلا رمز
        $this->put(route('print-templates.standard', '80'), ['layout' => 1, 'show' => ['shop', 'title', 'meta', 'items', 'totals', 'payments', 'closing']])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($qr, $print());
        $this->assertStringNotContainsString('امسح الرمز لعرض الفاتورة', $print());

        // المسجل في الضريبة: رمز الهيئة إلزامي ويُطبع رغم الإخفاء المحفوظ، والقسم مقفل في النافذة
        $est->forceFill(['vat_number' => $vat])->save();
        $taxed = $this->invoice();
        $this->assertStringContainsString($qr, $this->get(route('invoices.print', [$taxed, 'format' => 'thermal', 'width' => 80]))->assertOk()->getContent());
        $page = $this->get(route('print-templates.index'))->assertOk()->getContent();
        $this->assertStringContainsString('الفاتورة الضريبية', $page);
        $this->assertMatchesRegularExpression('/name="show\[\]" value="qr"[^>]*data-locked/', $page);
        $this->assertTrue(PrintTemplates::blocks('thermal', false)['qr'][1]);
        $this->assertFalse(PrintTemplates::blocks('a4', true)['legal'][1]);
    }
}
