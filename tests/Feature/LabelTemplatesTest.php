<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\User;
use App\Support\LabelTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LabelTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'ملصق الرفوف', 'size' => '40x30', 'order' => ['logo', 'brand', 'name', 'barcode', 'price', 'sku', 'variant', 'batch'],
            'show' => ['logo', 'brand', 'name', 'barcode', 'price'], 'brand_text' => '', 'logo_style' => 'mono', 'logo_height' => 6, 'font' => 'md', 'align' => 'center'];
    }

    private function withLogo(): void
    {
        $png = imagecreatetruecolor(40, 20);
        imagefill($png, 0, 0, imagecolorallocate($png, 255, 255, 255));
        imagefilledrectangle($png, 5, 5, 20, 15, imagecolorallocate($png, 200, 30, 30)); // ملوّن
        ob_start();
        imagepng($png);
        Storage::disk('local')->put('logos/lbl.png', ob_get_clean());
        $est = $this->owner->establishment;
        $est->update(['brand_name' => 'سبيل', 'settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/lbl.png']])]);
    }

    public function test_owner_creates_label_template_with_order_brand_and_logo(): void
    {
        $this->withLogo();
        $this->actingAs($this->owner)->get(route('label-templates.index'))->assertOk()->assertSee('ملصقات الباركود')->assertSee('القياسي');
        $this->post(route('label-templates.store'), $this->form())->assertRedirect()->assertSessionHas('status');

        $tpl = PrintTemplate::where(['document' => LabelTemplates::DOCUMENT, 'name' => 'ملصق الرفوف'])->firstOrFail();
        $this->assertSame(LabelTemplates::FORMAT, $tpl->format);
        $o = $tpl->options;
        $this->assertSame(['40x30', 40.0, 30.0], [$o['size'], (float) $o['width'], (float) $o['height']]);
        $this->assertSame(['logo', 'brand', 'name', 'barcode', 'price', 'sku', 'variant', 'batch'], $o['order']);
        $this->assertEqualsCanonicalizing(['sku', 'variant', 'batch'], $o['hide']);

        // الطباعة بالقالب: الشعار الأحادي واسم العلامة التجارية في سطر واحد قبل اسم الصنف، والرمز مخفي
        $p = Product::where('is_active', true)->whereNull('parent_id')->where('is_weighed', false)->firstOrFail();
        $res = $this->post(route('labels.print'), ['label_template' => $tpl->public_id, 'items' => [['product_id' => $p->id, 'copies' => 2]]])->assertOk();
        $logo = $this->owner->establishment->fresh()->logoUrl().'&amp;theme=mono';
        $res->assertSeeInOrder(['<div class="head"><img class="logo" src="'.$logo.'"', 'class="brand">سبيل', 'class="name">'.e($p->name), 'class="bc"'], false)
            ->assertSee('size: 40mm 30mm', false)->assertDontSee('<span class="meta" dir="ltr">'.$p->sku.'</span>', false);

        // نص علامة خاص بالقالب، والشعار بألوانه
        $this->put(route('label-templates.update', $tpl), $this->form(['brand_text' => 'سبيل ماركت', 'logo_style' => 'original']))->assertRedirect();
        $this->post(route('labels.print'), ['label_template' => $tpl->public_id, 'items' => [['product_id' => $p->id, 'copies' => 1]]])
            ->assertSee('class="brand">سبيل ماركت', false)->assertDontSee('theme=mono');

        // الشعار الأحادي يُخدم PNG أسود على شفاف
        $mono = $this->get(str_replace('&amp;', '&', $logo))->assertOk()->assertHeader('Content-Type', 'image/png');
        $img = imagecreatefromstring($mono->getContent());
        $this->assertSame(0, imagecolorat($img, 12, 10) & 0xFFFFFF); // الأحمر صار أسود
        $this->assertSame(127, (imagecolorat($img, 1, 1) >> 24) & 0x7F); // الأبيض صار شفافًا
    }

    public function test_live_preview_renders_sample_labels_without_saving(): void
    {
        $this->actingAs($this->owner);
        $q = http_build_query($this->form(['size' => 'custom', 'width' => 60, 'height' => 35, 'show' => ['name', 'price', 'sku'], 'order' => ['price', 'sku', 'name']]));
        $this->get(route('label-templates.preview').'?'.$q)->assertOk()
            ->assertSee('size: 60mm 35mm', false)->assertDontSee('class="toolbar"', false)->assertDontSee('class="bc"', false)
            ->assertSeeInOrder(['class="row"', 'class="price"', 'JU-1001', 'class="name"'], false);
        $this->assertSame(0, PrintTemplate::where('document', LabelTemplates::DOCUMENT)->count());
        $this->get(route('label-templates.preview').'?size=custom&width=5')->assertSessionHasErrors(['width', 'height']);
    }

    /** TAS-3150: موضع كل عنصر يمينًا أو وسطًا أو يسارًا، ولو كانا في سطر واحد، في الحفظ والمعاينة والطباعة */
    public function test_each_element_has_its_own_alignment(): void
    {
        $this->actingAs($this->owner)->get(route('label-templates.index'))->assertOk()->assertSee('data-el-align', false)->assertSee('name="aligns[price]"', false);
        $this->post(route('label-templates.store'), $this->form(['aligns' => ['price' => 'top']]))->assertSessionHasErrors('aligns.price');

        $form = $this->form(['show' => ['name', 'price', 'sku'], 'order' => ['name', 'price', 'sku'], 'aligns' => ['name' => 'right', 'price' => 'left', 'sku' => 'right', 'bogus' => 'left']]);
        $this->post(route('label-templates.store'), $form)->assertSessionHasNoErrors();
        $tpl = PrintTemplate::where(['document' => LabelTemplates::DOCUMENT, 'name' => 'ملصق الرفوف'])->firstOrFail();
        $this->assertEquals(['name' => 'right', 'price' => 'left', 'sku' => 'right'], $tpl->options['aligns']); // MySQL يعيد ترتيب مفاتيح JSON
        $this->assertSame('center', LabelTemplates::alignOf($tpl->options, 'barcode')); // بلا اختيار = المحاذاة العامة

        // السعر يسارًا والرمز يمينًا في السطر نفسه، والاسم يمينًا
        $p = Product::where('is_active', true)->whereNull('parent_id')->where('is_weighed', false)->firstOrFail();
        $this->post(route('labels.print'), ['label_template' => $tpl->public_id, 'items' => [['product_id' => $p->id, 'copies' => 1]]])->assertOk()
            ->assertSee('class="name" style="text-align: right;"', false)
            ->assertSeeInOrder(['class="slots"', 'slot slot-left', 'class="price"', 'slot slot-center', 'slot slot-right', e($p->sku)], false);

        // المعاينة الحية: العكس (السعر يمينًا والرمز يسارًا)
        $q = http_build_query($this->form(['show' => ['price', 'sku'], 'order' => ['price', 'sku'], 'aligns' => ['price' => 'right', 'sku' => 'left']]));
        $this->get(route('label-templates.preview').'?'.$q)->assertOk()->assertSeeInOrder(['slot slot-left', 'JU-1001', 'slot slot-right', 'class="price"'], false);

        // السعر وحده (رمز الصنف مخفي) يتبع محاذاته: يسار ثم وسط
        foreach (['left' => ['slot slot-left', 'class="price"', 'slot slot-center'], 'center' => ['slot slot-center', 'class="price"', 'slot slot-right']] as $a => $order) {
            $q = http_build_query($this->form(['show' => ['name', 'price'], 'order' => ['name', 'price'], 'aligns' => ['price' => $a]]));
            $this->get(route('label-templates.preview').'?'.$q)->assertOk()->assertSeeInOrder(array_merge(['class="slots"'], $order), false);
        }

        // قالب بلا اختيار يبقى كما كان
        $this->get(route('label-templates.preview').'?'.http_build_query($this->form()))->assertOk()->assertDontSee('class="slots"', false)->assertDontSee('style="text-align', false);
    }

    public function test_default_per_establishment_and_per_device(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('label-templates.store'), $this->form(['name' => 'رف', 'size' => '58x40']));
        $this->post(route('label-templates.store'), $this->form(['name' => 'A4', 'size' => 'a4-24']));
        [$shelf, $a4] = [PrintTemplate::where('name', 'رف')->first(), PrintTemplate::where('name', 'A4')->first()];
        $p = Product::where('is_active', true)->whereNull('parent_id')->where('is_weighed', false)->firstOrFail();
        $print = fn (array $extra = []) => $this->post(route('labels.print'), $extra + ['items' => [['product_id' => $p->id, 'copies' => 1]]])->assertOk()->viewData('o')['size'];

        $this->assertSame('50x25', $print()); // القياسي
        $this->put(route('label-templates.default'), ['key' => $shelf->public_id])->assertRedirect();
        $this->assertSame('58x40', $print());
        $this->get(route('labels.index'))->assertOk()->assertViewHas('defaultKey', $shelf->public_id);

        $reg = CashRegister::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->put(route('label-templates.registers'), ['registers' => [$reg->id => $a4->public_id]])->assertRedirect();
        $this->assertSame($a4->id, $reg->fresh()->label_template_id);
        $this->assertSame('a4-24', $print(['register_id' => $reg->id]));
        $this->assertSame('58x40', $print(['register_id' => $reg->id, 'label_template' => $shelf->public_id])); // المختار في الشاشة أولًا
        $this->assertSame('50x25', $print(['register_id' => $reg->id, 'label_template' => 'standard']));
        $regs = $this->get(route('labels.index'))->viewData('registers');
        $this->assertSame($a4->public_id, $regs->firstWhere('id', $reg->id)['template']);

        // حذف القالب: الجهاز والافتراضي يرجعان للقياسي
        $this->delete(route('label-templates.destroy', $a4))->assertRedirect();
        $this->delete(route('label-templates.destroy', $shelf))->assertRedirect();
        $this->assertNull($reg->fresh()->label_template_id);
        $this->assertSame('50x25', $print(['register_id' => $reg->id]));
    }

    public function test_only_owner_edits_and_templates_are_scoped(): void
    {
        $this->actingAs($this->owner)->post(route('label-templates.store'), $this->form());
        $tpl = PrintTemplate::where('document', LabelTemplates::DOCUMENT)->firstOrFail();
        $invoiceTpl = PrintTemplate::create(['establishment_id' => $this->owner->establishment_id, 'document' => 'invoice', 'name' => 'فاتورة', 'format' => '80', 'options' => []]);
        $this->put(route('label-templates.update', $invoiceTpl), $this->form())->assertNotFound(); // قالب فاتورة ليس قالب ملصق
        $this->put(route('label-templates.default'), ['key' => $invoiceTpl->public_id])->assertNotFound();

        $staff = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->get()->first(fn ($u) => $u->can('settings'));
        if ($staff) {
            $this->actingAs($staff)->get(route('label-templates.index'))->assertOk()->assertDontSee('onclick="lblOpen(null)"', false);
            $this->put(route('label-templates.update', $tpl), $this->form())->assertForbidden();
        }
        // قالب منشأة أخرى لا يُطبع به
        $other = User::where('role', 'owner')->where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $p = Product::where('establishment_id', $other->establishment_id)->where('is_active', true)->whereNull('parent_id')->first();
            if ($p) {
                $this->actingAs($other)->post(route('labels.print'), ['label_template' => $tpl->public_id, 'items' => [['product_id' => $p->id, 'copies' => 1]]])
                    ->assertOk()->assertViewHas('tplName', 'القياسي');
            }
        }
    }

    public function test_print_templates_page_lists_label_templates(): void
    {
        $this->actingAs($this->owner)->get(route('print-templates.index'))->assertOk()->assertSee(route('label-templates.index'), false);
        // الشاشة: الجهاز والقالب بدل الورق والحقول
        $this->get(route('labels.index'))->assertOk()->assertSee('name="label_template"', false)->assertDontSee('name="fields[]"', false);
    }
}
