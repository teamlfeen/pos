<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** رمز العميل/المورد يولّده النظام دائمًا، ورمز النظام السابق يُحفظ في legacy_code عند الاستيراد */
class PartyAutoCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function csv(array $rows): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('customers_export.csv', stream_get_contents($h));
    }

    public function test_code_is_always_generated_and_never_typed(): void
    {
        $est = $this->owner->establishment_id;
        $this->actingAs($this->owner)->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'عميل الرمز', 'code' => 'MY-CODE', 'gender' => 'female'])->assertSessionHasNoErrors();
        $c = Party::where('establishment_id', $est)->where('name', 'عميل الرمز')->firstOrFail();
        $this->assertMatchesRegularExpression('/^C-\d{4,}$/', $c->code);
        $this->assertSame('female', $c->gender);

        // التعديل لا يغيّر الرمز، والشركة بلا جنس
        $this->put(route('parties.update', $c), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'company', 'name' => 'عميل الرمز', 'vat_number' => '310000000000003', 'code' => 'X-1', 'gender' => 'male'])->assertSessionHasNoErrors();
        $this->assertSame([$c->code, null], [$c->fresh()->code, $c->fresh()->gender]);

        // الإضافة السريعة والمورد ومن أي مكان آخر (Party::create)
        $this->postJson(route('parties.quick'), ['type' => 'supplier', 'kind' => 'company', 'name' => 'مورد سريع', 'vat_number' => '311111111111113'])->assertCreated();
        $this->assertMatchesRegularExpression('/^S-\d{4,}$/', Party::where('name', 'مورد سريع')->value('code'));
        $online = Party::create(['establishment_id' => $est, 'name' => 'من المتجر', 'kind' => 'individual', 'is_customer' => true]);
        $this->assertMatchesRegularExpression('/^C-\d{4,}$/', $online->code);
        $this->assertNotSame($c->code, $online->code);
    }

    public function test_customers_export_from_another_system_imports_every_field(): void
    {
        $est = $this->owner->establishment_id;
        $head = ['Customer code', 'Customer name', 'Customer email', 'Customer phone', 'Vat Number', 'Birthdate', 'Gender', 'total paid', 'debit amount', 'Building No', 'Street Name', 'City', 'District Name', 'Zip Code', 'Additional Number', 'Country', 'Note', 'National ID', 'Commercial Register Number'];
        $rows = [$head,
            ['7731307', ' سلطان يحيي', '', '+966571151304', '', '1990-05-14', 'Male', '450', '120', '', '', 'جازان', 'المحمدية', '0', '', 'SA', 'ضمان سنة', '0000000000', ''],
            ['1405786', 'شركة أثير', 'info@atheer.sa', '0537277448', '312468702400003', '', '', '0', '0', '6629', 'طريق الملك فهد', 'جدة', 'الخالدية', '23423', '2324', 'SA', '', '', '7041387338'],
            ['9900001', 'رقم ناقص', '', '056464646', '', '', '', '0', '0', '', '', '', '', '0', '', 'SA', '', '', ''],
        ];
        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => 'customers', 'file' => $this->csv($rows)])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $map = $import->mapping();
        $this->assertSame('legacy_code', $map[0]);
        $this->assertNotContains('code', $map);
        $this->post(route('imports.run', $import))->assertRedirect();
        $this->assertSame(3, $import->fresh()->created_count);

        $s = Party::where('establishment_id', $est)->where('legacy_code', '7731307')->firstOrFail();
        $this->assertMatchesRegularExpression('/^C-\d{4,}$/', $s->code);
        $this->assertSame(['سلطان يحيي', '0571151304', 'male', 120.0, null, 'ضمان سنة'], [$s->name, $s->phone, $s->gender, (float) $s->opening_balance, $s->national_id, strtok($s->notes, "\n")]);
        $this->assertStringContainsString('total paid: 450', $s->notes); // العمود غير المربوط يُحفظ في الملاحظات
        $this->assertSame(['جازان', null], [$s->addresses()->first()->city, $s->addresses()->first()->postal_code]);

        $co = Party::where('establishment_id', $est)->where('legacy_code', '1405786')->firstOrFail();
        $this->assertSame(['company', '312468702400003', '7041387338', 'info@atheer.sa'], [$co->kind, $co->vat_number, $co->cr_number, $co->email]);
        $this->assertSame(['6629', '23423', '2324'], [$co->address['building'], $co->address['postal_code'], $co->address['additional_number']]);

        $bad = Party::where('establishment_id', $est)->where('legacy_code', '9900001')->firstOrFail();
        $this->assertNull($bad->phone);
        $this->assertTrue(collect($import->fresh()->results)->firstWhere('key', '9900001')['warnings'] !== []);

        // إعادة الملف نفسه بوضع التحديث تطابق برمز النظام السابق بلا تكرار
        $this->post(route('imports.store'), ['type' => 'customers', 'file' => $this->csv($rows)])->assertRedirect();
        $again = DataImport::latest('id')->firstOrFail();
        $this->put(route('imports.update', $again), ['mode' => 'upsert', 'mapping' => $again->mapping()])->assertRedirect();
        $this->post(route('imports.run', $again->fresh()))->assertRedirect();
        $this->assertSame([0, 3], [$again->fresh()->created_count, $again->fresh()->updated_count]);
        $this->assertSame($s->code, $s->fresh()->code);
        $this->get(route('customers', ['q' => '7731307']))->assertOk()->assertSee('سلطان يحيي');
    }

    public function test_existing_typed_codes_move_to_legacy_code(): void
    {
        $est = $this->owner->establishment_id;
        $id = \Illuminate\Support\Facades\DB::table('parties')->insertGetId(['establishment_id' => $est, 'code' => '0078388', 'name' => 'من استيراد قديم', 'kind' => 'individual', 'is_customer' => true, 'is_supplier' => false, 'created_at' => now(), 'updated_at' => now()]);
        $kept = Party::where('establishment_id', $est)->where('code', 'like', 'C-%')->orderBy('id')->first();
        (require database_path('migrations/2026_11_29_090000_move_typed_party_codes_to_legacy_code.php'))->up();
        $p = Party::find($id);
        $this->assertSame('0078388', $p->legacy_code);
        $this->assertMatchesRegularExpression('/^C-\d{4,}$/', $p->code);
        $this->assertSame($kept->code, $kept->fresh()->code);
        $this->assertNull($kept->fresh()->legacy_code);
    }
}
