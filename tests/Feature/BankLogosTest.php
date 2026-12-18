<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Support\Banks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شعار البنك بجانب اسمه (TAS-3357): الاستنتاج من الآيبان أو الاسم، والعرض في كل مكان يظهر فيه البنك */
class BankLogosTest extends TestCase
{
    use RefreshDatabase;

    private const RAJHI = 'SA0380000000608010167519';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    public function test_bank_comes_from_the_iban_code_or_a_saved_name_and_every_logo_file_exists(): void
    {
        $this->assertSame(['80', 'مصرف الراجحي'], [Banks::fromIban('sa03 8000 0000 6080 1016 7519')['code'], Banks::fromIban(self::RAJHI)['name']]);
        $this->assertStringEndsWith('/images/banks/80.svg', Banks::fromIban(self::RAJHI)['logo']);
        $this->assertNull(Banks::fromIban('SA0399000000608010167519'), 'رمز غير معروف');

        // أسماء البنك كما يعيدها التحقق بالإنجليزية، والأسماء القديمة، والبنوك المندمجة
        $this->assertSame('80', Banks::find('Al Rajhi Bank')['code']);
        $this->assertSame('45', Banks::find('SABB')['code']);
        $this->assertSame('45', Banks::find('البنك السعودي البريطاني')['code']);
        $this->assertSame('10', Banks::find('Saudi National Bank (SNB)')['code']);
        $this->assertSame('البنك الأهلي السعودي', Banks::get('40')['name'], 'سامبا اندمج في الأهلي');
        $this->assertNull(Banks::find('STC Bank'));
        $this->assertNull(Banks::find('Bank'));
        $this->assertSame('45', Banks::resolve('SA0345000000608010167519', 'Al Rajhi Bank')['code'], 'الآيبان قبل الاسم');

        $this->assertSame('خ', Banks::initial('بنك الخليج الدولي'));
        foreach (Banks::LIST as $code => $b) {
            $b[2] && $this->assertFileExists(public_path('images/banks/'.$b[2]), "شعار $code");
            $this->assertArrayHasKey($b[0], json_decode(file_get_contents(lang_path('en.json')), true), "ترجمة $code");
        }
    }

    public function test_the_logo_shows_beside_the_bank_name_in_the_pages(): void
    {
        $est = $this->owner->establishment;
        StorePayoutAccount::query()->create(['establishment_id' => $est->id, 'iban' => self::RAJHI, 'holder' => $est->name, 'bank_name' => 'مصرف الراجحي',
            'certificate_path' => 'payout/iban.pdf', 'certificate_name' => 'iban.pdf', 'status' => 'pending']);
        $logo = 'images/banks/80.svg';

        $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('data-bank="80"', false)->assertSee($logo, false)->assertSee('\/images\/banks\/45.svg', false);

        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'accounts']))->assertOk()->assertSee('data-bank="80"', false);

        $party = Party::create(['establishment_id' => $est->id, 'kind' => 'company', 'code' => 'S-BNK', 'name' => 'مورد البنك', 'is_supplier' => true]);
        $party->paymentMethods()->create(['type' => 'bank', 'provider' => 'Saudi British Bank', 'iban' => null, 'account_name' => 'مورد البنك']);
        $this->actingAs($this->owner)->get(route('parties.show', $party))->assertOk()->assertSee('data-bank="45"', false)->assertSee('البنك السعودي الأول');

        $employee = Employee::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'code' => 'E-BNK', 'name' => 'موظف البنك',
            'hire_date' => '2026-01-01', 'basic_salary' => 5000, 'iban' => self::RAJHI]);
        $this->actingAs($this->owner)->get(route('hr.employees.show', $employee))->assertOk()->assertSee('data-bank="80"', false);

        // بنك بلا شعار ولا رمز معروف: أول حرف من اسمه
        FinancialAccount::query()->create(['establishment_id' => $est->id, 'type' => 'bank', 'name' => 'حساب بنك رقمي', 'bank_name' => 'بنك فيجن']);
        $this->actingAs($this->owner)->get(route('accounts'))->assertOk()->assertSee('data-bank=""', false)->assertSee('بنك فيجن');
    }

    /** تلميح البنك تحت كل حقل آيبان (نافذة طرق الدفع وغيرها)، والبنك بلا شعار بأول حرف (بنك الخليج الدولي 90) */
    public function test_every_iban_field_gets_the_bank_hint_with_a_letter_for_banks_without_a_logo(): void
    {
        $this->assertNull(\App\Support\Banks::get('90')['logo'] ?? null);
        $page = $this->actingAs($this->owner)->get(route('accounts'))->assertOk()->assertSee('id="pmIban" name="iban"', false);
        $page->assertSee('"90":'.json_encode(['n' => 'بنك الخليج الدولي', 'logo' => null, 'i' => 'خ']), false)
            ->assertSee("input[name=\"iban\"]:not([type=hidden])", false);
        // مرة واحدة في الصفحة ولو ضمّت حساب التسوية
        $this->assertSame(1, substr_count($this->get(route('structure'))->assertOk()->getContent(), 'const SEL = '));
    }
}
