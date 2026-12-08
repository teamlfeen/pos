<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PrintTemplate;
use App\Models\User;
use App\Support\Letterhead;
use App\Support\PrintTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ترويسة عقد الإيجار (TAS-3230): الشعار بجانب الاسم، وبيانات كل فرع، وخيارات القالب */
class LetterheadTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->branch = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
        $this->owner->establishment->update(['cr_number' => '1010999999', 'name_en' => 'Fares Al-Binaa Est.']);
    }

    private function saveBranch(array $info)
    {
        return $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), [
            'code' => $this->branch->code, 'name' => $this->branch->name, 'phone' => '0551112222', 'whatsapp' => '0553334444', 'contact_info' => $info,
        ]);
    }

    private function sample(array $preview = []): string
    {
        return $this->actingAs($this->owner)->get(route('print-templates.sample', ['rental_contract', 'a4']).'?'.http_build_query(['preview' => $preview]))->assertOk()->getContent();
    }

    public function test_branch_saves_its_document_details_and_validates_them(): void
    {
        $this->saveBranch(['name_en' => 'Jazan Branch', 'landline' => '0173221100', 'email' => 'jazan@fares.sa', 'website' => 'https://fares.sa/', 'cr_number' => '5900134504'])->assertSessionHasNoErrors();
        $b = $this->branch->fresh();
        $this->assertEquals(['name_en' => 'Jazan Branch', 'landline' => '0173221100', 'email' => 'jazan@fares.sa', 'website' => 'fares.sa', 'cr_number' => '5900134504'], $b->contact_info); // MySQL يرتّب مفاتيح JSON
        $this->assertSame('0173221100', $b->formValues()['contact_info[landline]']);

        $this->saveBranch(['email' => 'not-mail', 'cr_number' => '12ab'])->assertSessionHasErrors(['contact_info.email', 'contact_info.cr_number']);
        $this->saveBranch(['name_en' => ' '])->assertSessionHasNoErrors();
        $this->assertNull($this->branch->fresh()->contact_info);
    }

    public function test_contract_header_puts_the_logo_beside_the_name_with_the_branch_details(): void
    {
        $this->saveBranch(['landline' => '0173221100', 'email' => 'jazan@fares.sa', 'cr_number' => '5900134504']);
        $html = $this->sample(['lh_tagline' => 'لتأجير المعدات']);

        $this->assertStringContainsString('lh lh-side', $html);
        $this->assertStringContainsString('لتأجير المعدات', $html);
        foreach (['0551112222', '0173221100', '0553334444', 'jazan@fares.sa', '5900134504', $this->branch->name] as $v) {
            $this->assertStringContainsString($v, $html);
        }
        // سجل الفرع الفرعي يحل محل سجل المنشأة، والشعار لا يتكرر فوق الترويسة
        $this->assertStringNotContainsString('1010999999', $html);
        $this->assertStringNotContainsString('class="pb-logo"', $html);
    }

    public function test_bilingual_layout_hidden_fields_and_contacts_at_the_end(): void
    {
        $this->saveBranch(['name_en' => 'Jazan Branch', 'landline' => '0173221100']);
        $html = $this->sample(['lh_layout' => 'bilingual', 'lh_tagline_en' => 'Equipment Rental', 'lh_hide' => 'phone,vat', 'lh_contacts' => 'footer']);

        $this->assertStringContainsString('lh lh-bilingual', $html);
        foreach (['Fares Al-Binaa Est.', 'Equipment Rental', 'Jazan Branch', 'C.R.', '1010999999', 'class="lh-strip"', '0173221100'] as $v) {
            $this->assertStringContainsString($v, $html);
        }
        $this->assertStringNotContainsString('0551112222', $html);
        $this->assertStringNotContainsString('VAT No.', $html);
    }

    public function test_standard_and_custom_templates_keep_letterhead_options(): void
    {
        $this->actingAs($this->owner)->put(route('print-templates.standard', 'a4'), [
            'document' => 'rental_contract', 'logo_place' => 'center', 'logo_size' => 24, 'footer_place' => 'none',
            'lh_form' => 1, 'lh_layout' => 'stacked', 'lh_tagline' => 'لتأجير المعدات', 'lh_rule' => 'double', 'lh_show' => ['logo', 'branch', 'phone'],
        ])->assertSessionHasNoErrors();
        $o = PrintTemplates::standard($this->owner->establishment->fresh(), 'a4', 'rental_contract');
        $this->assertSame(['stacked', 'لتأجير المعدات', 'double'], [$o['lh_layout'], $o['lh_tagline'], $o['lh_rule']]);
        $this->assertSame(array_values(array_diff(array_keys(Letterhead::FIELDS), ['logo', 'branch', 'phone'])), $o['lh_hide']);

        $this->actingAs($this->owner)->post(route('print-templates.store'), [
            'document' => 'rental_contract', 'name' => 'رسمي', 'format' => 'a4', 'lh_form' => 1, 'lh_layout' => 'bilingual', 'lh_show' => array_keys(Letterhead::FIELDS),
        ])->assertSessionHasNoErrors();
        $t = PrintTemplate::where(['establishment_id' => $this->owner->establishment_id, 'document' => 'rental_contract'])->firstOrFail();
        $this->assertSame(['bilingual', []], [$t->options['lh_layout'], $t->options['lh_hide']]);

        $this->actingAs($this->owner)->post(route('print-templates.store'), ['document' => 'rental_contract', 'name' => 'x', 'format' => 'a4', 'lh_layout' => 'wide'])
            ->assertSessionHasErrors('lh_layout');
    }

    /** TAS-3231: فاتورة A4 تسمّي من أصدرها «مُصدِر الفاتورة» لا «الكاشير» */
    public function test_a4_invoice_names_the_issuer_not_the_cashier(): void
    {
        $html = $this->actingAs($this->owner)->get(route('print-templates.sample', ['invoice', 'a4']))->assertOk()->getContent();
        $this->assertStringContainsString('مُصدِر الفاتورة', $html);
        $this->assertStringContainsString('Issued by', $html);
        $this->assertStringNotContainsString('>Cashier<', $html);
    }
}
