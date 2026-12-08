<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Party;
use App\Models\PrintTemplate;
use App\Models\User;
use App\Support\PrintSamples;
use App\Support\PrintTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** قوالب الطباعة لكل المستندات المطبوعة (غير الفاتورة): الشعار والتذييل وملاحظة المستند، والقياسي والافتراضي والمعاينة */
class PrintDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->est = $this->owner->establishment;
    }

    private function withLogoAndFooter(): void
    {
        Storage::fake('local');
        // صورة PNG بكسل واحد
        Storage::disk('local')->put('logos/t.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $s = $this->est->settings ?? [];
        $s['invoice'] = ['logo' => 'logos/t.png', 'footer' => 'رسالة التذييل للتجربة'] + ($s['invoice'] ?? []);
        $this->est->update(['settings' => $s]);
    }

    private function voucher(): CashMovement
    {
        $register = CashRegister::whereHas('openSession')->first();
        $party = Party::where('establishment_id', $this->est->id)->first();
        $this->actingAs($this->owner)->post(route('vouchers.store'), ['direction' => 'in', 'party_id' => $party->id, 'cash_register_id' => $register->id,
            'method' => 'cash', 'amount' => 100])->assertSessionHasNoErrors();

        return CashMovement::where('establishment_id', $this->est->id)->whereNotNull('voucher_number')->latest('id')->firstOrFail();
    }

    public function test_every_document_has_its_page_and_every_sample_prints_with_the_logo(): void
    {
        $this->withLogoAndFooter();
        $this->actingAs($this->owner);
        foreach (PrintTemplates::DOCUMENTS as $doc => [$name]) {
            $this->get(route('print-templates.index', ['doc' => $doc]))->assertOk()->assertSee($name);
            if ($doc === PrintTemplates::INVOICE) {
                continue;
            }
            foreach (PrintSamples::for($this->est, $doc)['urls'] as $f => $url) {
                // القياسي: الشعار كما في الفاتورة، وبلا رسالة تذييل
                // أوراق أمر الشغل برأسها الخاص (WorkOrderPrint، TAS-3145): الشعار في الرأس
                $this->get($url)->assertOk()->assertSee(match ($doc) { 'work_order' => 'src="data:image/png;base64', 'rental_contract' => 'class="lh-logo"', default => 'class="pb-logo"' }, false)->assertDontSee('رسالة التذييل للتجربة');
            }
        }
        // مستند غير معروف يرجع للفاتورة
        $this->get(route('print-templates.index', ['doc' => 'nope']))->assertOk()->assertSee('الفاتورة الضريبية');
    }

    public function test_document_template_places_logo_footer_and_note_and_becomes_the_default(): void
    {
        $this->withLogoAndFooter();
        $v = $this->voucher();
        $this->actingAs($this->owner)->post(route('print-templates.store'), [
            'document' => 'voucher', 'name' => 'سند مختصر', 'format' => '80', 'logo_place' => 'bottom', 'footer_place' => 'top', 'note' => 'حوّل على الحساب SA00',
        ])->assertSessionHasNoErrors();
        $tpl = PrintTemplate::where('name', 'سند مختصر')->firstOrFail();
        $this->assertSame('voucher', $tpl->document);

        // نوع غير متاح للمستند يُرفض (عرض السعر A4 فقط)
        $this->post(route('print-templates.store'), ['document' => 'quotation', 'name' => 'x', 'format' => '80'])->assertSessionHasErrors('format');

        $thermal = route('vouchers.show', [$v, 'format' => 'thermal', 'width' => 80]);
        $this->get($thermal)->assertOk()->assertDontSee('حوّل على الحساب SA00');
        $this->put(route('print-templates.default'), ['document' => 'voucher', 'format' => '80', 'key' => $tpl->public_id])->assertSessionHasNoErrors();
        $html = $this->get($thermal)->assertOk()->assertSee('حوّل على الحساب SA00')->assertSee('رسالة التذييل للتجربة')->getContent();
        // التذييل أعلى والشعار أسفل
        $this->assertLessThan(strpos($html, 'class="pb-logo"'), strpos($html, 'class="pb-footer"'));

        // افتراضي السند لا يغيّر الفاتورة ولا قوائم الأجهزة
        $this->assertSame(PrintTemplates::STANDARD, PrintTemplates::defaultKey($this->est->fresh(), '80'));
        $this->assertSame([PrintTemplates::STANDARD], collect(PrintTemplates::catalog($this->est->fresh())['80'])->pluck('key')->all());

        // A4 للسند نفسه يبقى بالقياسي، والمعاينة الحية للمالك فقط
        $this->get(route('vouchers.show', $v))->assertOk()->assertDontSee('حوّل على الحساب SA00');
        $this->get(route('vouchers.show', [$v, 'preview' => ['note' => 'ملاحظة معاينة', 'logo_place' => 'none']]))->assertSee('ملاحظة معاينة')->assertDontSee('class="pb-logo"', false);
        $manager = User::where('email', 'manager@sabeel.test')->first();
        if ($manager && $manager->can('manage-cash')) {
            $this->actingAs($manager)->get(route('vouchers.show', [$v, 'preview' => ['note' => 'ملاحظة معاينة']]))->assertDontSee('ملاحظة معاينة');
        }

        // حذف القالب يعيد الافتراضي للقياسي
        $this->actingAs($this->owner)->delete(route('print-templates.destroy', $tpl))->assertSessionHasNoErrors();
        $this->assertSame(PrintTemplates::STANDARD, PrintTemplates::defaultKey($this->est->fresh(), '80', 'voucher'));
    }

    public function test_standard_document_options_are_saved_per_document(): void
    {
        $this->actingAs($this->owner)->put(route('print-templates.standard', 'a4'), ['document' => 'quotation', 'logo_place' => 'start', 'logo_size' => 30, 'footer_place' => 'bottom', 'note' => 'العرض لا يشمل التركيب'])
            ->assertSessionHasNoErrors();
        $o = PrintTemplates::standard($this->est->fresh(), 'a4', 'quotation');
        $this->assertSame(['start', 30, 'bottom', 'العرض لا يشمل التركيب'], [$o['logo_place'], $o['logo_size'], $o['footer_place'], $o['note']]);
        // الفاتورة كما هي
        $this->assertSame('center', PrintTemplates::standard($this->est->fresh(), 'a4')['logo_place']);
        // نوع غير متاح للمستند
        $this->put(route('print-templates.standard', '80'), ['document' => 'quotation'])->assertNotFound();
    }
}
