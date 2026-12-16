<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\LegalDecision;
use App\Notifications\PlatformEvent;
use App\Payments\LfeenPayments\Merchants;
use App\Services\LegalVerification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2787: نوع الكيان وأرقام التوثيق ورابط منصة الأعمال، واعتمادها من المنصة، وشاراتها في تذييل المتجر */
class StoreLegalBadgesTest extends TestCase
{
    use RefreshDatabase;

    private const SBC = 'https://eauthenticate.saudibusiness.gov.sa/certificate-details/0000123456';

    private User $owner;

    private PlatformAdmin $admin;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        OnlineStore::create(['establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'legal-shop', 'name' => 'متجر التوثيق', 'is_active' => true, 'pickup' => true]);
    }

    /** طلب التوثيق (TAS-2958): بهوية صحيحة، والملف يُرفق ما لم يُطلب غير ذلك */
    private function saveEst(array $legal, bool $file = true)
    {
        return $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), $legal + [
            'id_number' => '1000000008', 'id_name' => 'سالم أحمد', 'id_role' => 'owner', 'confirm' => 1,
            // بيانات المالك للعمل الحر (TAS-3052)
            'birth_cal' => 'g', 'birth_g' => '1990-01-01', 'expiry_cal' => 'g', 'expiry_g' => now()->addYears(2)->format('Y-m-d'),
        ] + ($file ? ['document' => UploadedFile::fake()->create('doc.pdf', 40, 'application/pdf'), 'id_image' => UploadedFile::fake()->image('id.jpg')] : []));
    }

    private function decide(array $data)
    {
        return $this->actingAs($this->admin, 'platform')->from(route('admin.stores.show', $this->est))->post(route('admin.stores.legal', $this->est), $data);
    }

    /** MySQL يرتّب مفاتيح JSON بطريقته، فالمقارنة بعد ترتيب المفاتيح */
    private function sorted(?array $a): ?array
    {
        $a === null || ksort($a);

        return $a;
    }

    public function test_sbc_link_must_be_on_the_official_domain(): void
    {
        foreach (['http://eauthenticate.saudibusiness.gov.sa/x', 'https://saudibusiness.gov.sa.evil.com/x', 'https://evil.com/saudibusiness.gov.sa', 'https://user@saudibusiness.gov.sa/x', 'javascript:alert(1)'] as $bad) {
            $this->assertFalse(LegalVerification::sbcUrlValid($bad), $bad);
            $this->saveEst(['legal_type' => 'company', 'sbc_url' => $bad])->assertSessionHasErrors('sbc_url');
        }
        $this->assertTrue(LegalVerification::sbcUrlValid(self::SBC));
        $this->assertTrue(LegalVerification::sbcUrlValid('https://saudibusiness.gov.sa/verify/1'));

        $this->saveEst(['legal_type' => 'freelance', 'freelance_number' => ''])->assertSessionHasErrors('freelance_number');
        $this->saveEst(['legal_type' => 'freelance', 'freelance_number' => 'ABC-12'])->assertSessionHasErrors('freelance_number');
        $this->assertSame('none', $this->est->fresh()->legal_status);
    }

    public function test_merchant_submits_admin_approves_and_the_store_shows_only_approved_badges(): void
    {
        // التاجر: عمل حر برقم الوثيقة ورابط منصة الأعمال → قيد المراجعة، والمنصة تُبلَّغ، والمتجر بلا شارات
        $this->saveEst(['legal_type' => 'freelance', 'freelance_number' => 'fl 891075461', 'sbc_url' => self::SBC])->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['freelance', 'FL-891075461', 'pending'], [$est->legal_type, $est->freelance_number, $est->legal_status]);
        Notification::assertSentTo($this->admin, PlatformEvent::class);
        $this->get('/s/legal-shop')->assertOk()->assertDontSee('data-footer-badges', false);
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertOk()->assertSee('قيد المراجعة')->assertSee('FL-891075461');

        // لوحة المنصة: تنبيه في النظرة العامة، وتصفية المتاجر، وقسم التوثيق في صفحة المتجر
        $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk()->assertSee('data-legal-pending', false);
        $this->get(route('admin.stores.index', ['legal' => 'pending']))->assertOk()->assertSee($est->name);
        $this->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-admin-legal="pending"', false)->assertSee(self::SBC, false);

        // الاعتماد يحتاج شارة واحدة على الأقل، والرفض يحتاج سببًا
        $this->decide(['action' => 'approve', 'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'sbc_url' => self::SBC])->assertSessionHasErrors('badges');
        $this->decide(['action' => 'reject', 'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'sbc_url' => self::SBC])->assertSessionHasErrors('note');

        // الأدمن يعتمد منصة الأعمال ووثيقة العمل الحر (والرقم الضريبي غير مختار فلا يظهر)
        $this->decide(['action' => 'approve', 'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'sbc_url' => self::SBC, 'badges' => ['sbc', 'freelance']])->assertSessionHasNoErrors();
        $est->refresh();
        $this->assertSame('approved', $est->legal_status);
        $this->assertSame(['freelance' => 'FL-891075461', 'sbc' => self::SBC], $this->sorted($est->legal_approved));
        Notification::assertSentTo($this->owner, LegalDecision::class, fn ($n) => $n->status === 'approved');
        auth()->logout();
        auth('platform')->logout();

        $html = $this->get('/s/legal-shop')->assertOk()->assertSee('data-footer-badges', false)
            ->assertSee('موثّق لدى منصة الأعمال')->assertSee('وثيقة العمل الحر')->assertSee('FL-891075461')
            ->assertDontSee('data-badge="vat"', false)->assertDontSee('data-badge="cr"', false)->getContent();
        $this->assertMatchesRegularExpression('#href="'.preg_quote(self::SBC, '#').'"[^>]*target="_blank" rel="noopener noreferrer"#', $html);
        $this->get('/s/legal-shop?lang=en');
        $this->get('/s/legal-shop')->assertOk()->assertSee('Verified by Saudi Business Center')->assertSee('Freelance certificate');
        $this->get('/s/legal-shop?lang=ar');

        // التاجر يغيّر الرابط → شارة منصة الأعمال تختفي حتى تُعتمد من جديد، ووثيقة العمل الحر المعتمدة تبقى
        $this->saveEst(['legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'sbc_url' => 'https://saudibusiness.gov.sa/other'], false)->assertSessionHasNoErrors();
        $est->refresh();
        $this->assertSame('pending', $est->legal_status);
        $this->assertSame(['freelance' => 'FL-891075461'], $est->legal_approved);
        auth()->logout();
        $this->get('/s/legal-shop')->assertSee('data-badge="freelance"', false)->assertDontSee('data-badge="sbc"', false);

        // عدم الاعتماد يسحب كل الشارات ويصل السبب للتاجر
        $this->decide(['action' => 'reject', 'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'sbc_url' => 'https://saudibusiness.gov.sa/other', 'note' => 'الشهادة لمنشأة أخرى'])->assertSessionHasNoErrors();
        $this->assertNull($est->fresh()->legal_approved);
        Notification::assertSentTo($this->owner, LegalDecision::class, fn ($n) => $n->status === 'rejected' && $n->reason === 'الشهادة لمنشأة أخرى');
        auth('platform')->logout();
        $this->get('/s/legal-shop')->assertDontSee('data-footer-badges', false);
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertSee('لم يُعتمد')->assertSee('الشهادة لمنشأة أخرى');
    }

    /** BUG-3556: نوع الكيان يُظهر حقله وحده، ولا تُعتمد شارة النوع الآخر ولا يُحفظ رقمه */
    public function test_admin_form_shows_only_the_chosen_entity_number_and_drops_the_other(): void
    {
        $this->saveEst(['legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'sbc_url' => self::SBC])->assertSessionHasNoErrors();
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertSee('data-lt-field="company"', false)->assertSee('data-lt-field="freelance"', false)
            ->assertSee('[form:has([data-lt=freelance]:checked)_&]:hidden', false);
        // الأدمن يغيّرها إلى منشأة بسجل تجاري: يُحفظ الرقم الموحد وحده، وشارة العمل الحر لا تُعتمد ولو أُرسلت
        $this->est->forceFill(['legal_doc_path' => 'legal/cr.pdf', 'legal_doc_type' => 'company'])->save();
        $this->decide(['action' => 'approve', 'legal_type' => 'company', 'cr_number' => '7038052044', 'freelance_number' => 'FL-891075461', 'sbc_url' => self::SBC, 'badges' => ['cr', 'freelance', 'sbc']])
            ->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['company', '7038052044', null], [$est->legal_type, $est->cr_number, $est->freelance_number]);
        $this->assertArrayNotHasKey('freelance', (array) $est->legal_approved);
        $this->assertArrayHasKey('cr', (array) $est->legal_approved);
    }

    public function test_company_badges_follow_the_footer_choice_and_vat_is_not_repeated(): void
    {
        $this->est->forceFill(['cr_number' => '1010123456', 'vat_number' => '300000000000003', 'legal_doc_path' => 'legal/cr.pdf', 'legal_doc_type' => 'company',
            'legal_id_number' => '1000000008', 'legal_id_name' => 'سالم أحمد', 'legal_status' => 'pending'])->save();
        $this->decide(['action' => 'approve', 'legal_type' => 'company', 'cr_number' => '1010123456', 'badges' => ['cr', 'vat', 'freelance']])->assertSessionHasNoErrors();
        // العمل الحر لا يُعتمد لمنشأة بسجل تجاري حتى لو اختير
        $this->assertSame(['cr' => '1010123456', 'vat' => '300000000000003'], $this->sorted($this->est->fresh()->legal_approved));
        auth('platform')->logout();

        $html = $this->get('/s/legal-shop')->assertSee('data-badge="cr"', false)->assertSee('data-badge="vat"', false)->assertSee('1010123456')
            ->assertSee('الرقم الموحد')->assertSee('images/mc-emblem.svg', false)->getContent(); // الرقم الموحد بشعار وزارة التجارة (طلب حسن #114)
        $this->assertSame(1, substr_count($html, '300000000000003'), 'الرقم الضريبي في الشارة فقط، لا يتكرر في سطر الحقوق');

        // التاجر يخفي شارة الرقم الضريبي من تبويب التذييل → يعود الرقم إلى سطر الحقوق
        $store = OnlineStore::where('slug', 'legal-shop')->first();
        $this->actingAs($this->owner->fresh())->put(route('online-stores.design.update', $store), ['footer_form' => 1, 'footer' => ['badges' => ['', 'cr']],
            'sections' => [['key' => 'categories', 'on' => 1], ['key' => 'all', 'on' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(['cr'], $store->fresh()->designed()['footer']['badges']);
        $this->actingAs($this->owner->fresh())->get(route('online-stores.design', [$store, 'tab' => 'footer']))->assertOk()->assertSee('data-footer-badge-picks', false)->assertSee('معتمدة');
        auth()->logout();
        $this->get('/s/legal-shop')->assertSee('data-badge="cr"', false)->assertDontSee('data-badge="vat"', false)->assertSee('300000000000003');
    }

    public function test_freelance_has_no_vat_number_or_vat_badge_anywhere(): void
    {
        // BUG-4209 (طلب حسن): العمل الحر بلا ضريبة، فلا حقل للرقم الضريبي ولا شارة له
        $this->est->forceFill(['vat_number' => '300000000000003'])->save();
        $this->saveEst(['legal_type' => 'freelance', 'freelance_number' => 'FL-891075461'])->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertArrayNotHasKey('vat', LegalVerification::claims($est));

        $this->decide(['action' => 'approve', 'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'badges' => ['freelance', 'vat']])->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertArrayNotHasKey('vat', (array) $est->legal_approved);
        $this->assertSame(['freelance'], array_column($est->forceFill(['legal_approved' => ['freelance' => 'FL-891075461', 'vat' => '300000000000003']])->legalBadges(), 'key'));
        $this->assertArrayNotHasKey('vat_number', app(Merchants::class)->payload($est));

        // في لوحة المنصة: لا صف للرقم الضريبي في النظرة العامة، وحقله وشارته يختفيان مع العمل الحر
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertSee('data-lt-field="vat"', false)->assertDontSee('<dd dir="ltr" class="text-end">300000000000003</dd>', false);

        // ولا يغيّره التاجر من نافذة المنشأة، ولا يراه فيها
        $this->actingAs($this->owner->fresh())->put(route('manage.establishment'), ['name' => $est->name, 'vat_number' => '311111111111113', 'cr_number' => '7000000000'])->assertSessionHasNoErrors();
        $this->assertSame(['300000000000003', $est->cr_number], [$this->est->fresh()->vat_number, $this->est->fresh()->cr_number]);
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertOk()->assertDontSee('name="vat_number"', false);
    }
}
