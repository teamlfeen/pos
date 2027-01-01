<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\EstablishmentDomain;
use App\Models\LfeenPaymentCall;
use App\Models\LfeenPayMerchant;
use App\Models\PlatformAdmin;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Payments\LfeenPayments\Client;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Merchants;
use App\Payments\LfeenPayments\Mock;
use App\Payments\LfeenPayments\MockMerchants;
use App\Services\PayoutAccounts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** بوابة دفع لفين، المرحلة 2 (TAS-2851): تسجيل المنشأة ومستنداتها ونطاقاتها على المحاكي، وربطها بالمنشأة */
class LfeenPaymentsMerchantsTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n% test\n";

    private PlatformAdmin $admin;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['lfeenpay.mode' => 'mock', 'lfeenpay.client_id' => null, 'lfeenpay.client_secret' => null, 'lfeenpay.scope' => null]);
        Storage::fake('local');
        $this->admin = PlatformAdmin::query()->firstOrFail();
        $this->est = $this->owner()->establishment;
        Storage::disk('local')->put('legal/cr.pdf', self::PDF.'cr');
        Storage::disk('local')->put('payout/iban.pdf', self::PDF.'iban');
        $this->est->forceFill(['legal_type' => 'company', 'cr_number' => '1010123456', 'vat_number' => '300000000000003', 'legal_doc_path' => 'legal/cr.pdf', 'legal_doc_name' => 'cr.pdf'])->save();
        StorePayoutAccount::query()->create(['establishment_id' => $this->est->id, 'iban' => 'SA0380000000608010167519', 'holder' => 'شركة سبيل التجارية',
            'certificate_path' => 'payout/iban.pdf', 'certificate_name' => 'iban.pdf', 'status' => 'approved']);
    }

    private function owner(): User
    {
        return User::query()->where('role', 'owner')->orderBy('id')->firstOrFail();
    }

    /** اعتماد المنصة حساب التسوية هو القرار الوحيد (TAS-3546): يسجّل المنشأة لدى لفين بلا زر */
    private function register(): LfeenPayMerchant
    {
        $acc = PayoutAccounts::for($this->est->id);
        $acc->update(['status' => 'pending']);
        app(PayoutAccounts::class)->decide($acc->refresh(), 'approve', null, $this->admin->id);
        $this->actingAs($this->admin, 'platform');

        return LfeenPayMerchant::query()->where('establishment_id', $this->est->id)->whereNotNull('merchant_id')->firstOrFail();
    }

    private function event(array $event)
    {
        $body = json_encode($event);

        return $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, config('lfeenpay.mock.webhook_secret'))], $body);
    }

    public function test_the_platform_registers_the_store_from_its_verified_data_and_uploads_what_it_already_has(): void
    {
        EstablishmentDomain::query()->create(['establishment_id' => $this->est->id, 'purpose' => 'store', 'domain' => 'shop.sabeel-test.com', 'verified_at' => now()]);
        EstablishmentDomain::query()->create(['establishment_id' => $this->est->id, 'purpose' => 'menu', 'domain' => 'menu.sabeel-test.com', 'verified_at' => now()]);

        $link = $this->register();
        $this->assertStringStartsWith('mer_', $link->merchant_id);
        $this->assertSame('mock', $link->mode);
        // عميلنا موثوق لدى لفين: مفعّلة من رد التسجيل نفسه بطرق البطاقات، ولا مستند مطلوب
        $this->assertSame('active', $link->status);
        $this->assertSame('active', $link->capabilityStatus('card'));
        $this->assertSame('active', $link->capabilityStatus('apple_pay'));
        $this->assertSame([], $link->documentsDue());
        $this->assertSame('7519', $link->iban_last4);
        $this->assertSame(5_000_000, $link->limits['per_transaction']);
        // ومع ذلك يُرفع ما نملكه من مستندات للسجل لديهم
        $this->assertEqualsCanonicalizing(['commercial_registration', 'iban_letter'], array_column($link->documents, 'type'));
        // نطاق المتجر الموثق فقط (لا المنيو)
        $this->assertSame(['shop.sabeel-test.com'], array_column($link->return_domains, 'domain'));
        $this->assertSame('active', $link->return_domains[0]['status']);

        $this->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertSee('data-lfeen-merchant="active"', false)->assertSee($link->merchant_id)
            ->assertSee(__('خطاب الآيبان من البنك'))->assertSee('data-lfeen-mock', false)->assertDontSee(__('مطلوب مستند جديد'))
            // لا أزرار تسجيل أو مزامنة أو رفع مستندات في لوحة المنصة
            ->assertDontSee('data-lfeen-register', false)->assertDontSee('data-lfeen-sync', false)->assertDontSee('data-lfeen-upload', false);
        $this->assertFalse(Route::has('admin.stores.lfeen.register'));
        $this->assertFalse(Route::has('admin.stores.lfeen.document'));
    }

    public function test_the_pay_button_takes_the_store_colour_and_returns_to_black_when_the_theme_is_reset(): void
    {
        $mock = fn (LfeenPayMerchant $l) => Cache::get('lfeenpay:mock:m:'.$l->merchant_id)['branding'] ?? null;
        // مظهر النظام الافتراضي: لا لون، فيبقى زر لفين الأسود
        $link = $this->register();
        $this->assertNull($mock($link));
        $this->assertArrayNotHasKey('branding', app(Merchants::class)->payload($this->est));

        // المتجر يرث مظهر لوحة التحكم: لونه الأساسي في الوضعين
        $this->est->update(['settings' => ['theme' => ['light' => ['primary' => '#8B1E3F', 'background' => '#f8f3f4'], 'dark' => ['primary' => '#f29ab4', 'background' => '#13090c']]] + (array) $this->est->settings]);
        app(Merchants::class)->syncBranding($this->est->fresh());
        $this->assertSame(['color' => '#8b1e3f', 'color_dark' => '#f29ab4'], $mock($link));

        // مظهر خاص للمتجر يتقدّم، والداكن الافتراضي لا يُرسل
        $this->est->update(['settings' => ['theme_store' => ['light' => ['primary' => '#0f766e', 'background' => '#ffffff']]] + (array) $this->est->fresh()->settings]);
        app(Merchants::class)->syncBranding($this->est->fresh());
        $this->assertSame(['color' => '#0f766e'], $mock($link)); // "" مسح الداكن السابق

        // الرجوع إلى الافتراضي يمسح اللون لدى لفين ("")
        $this->est->update(['settings' => ['theme_store' => 'default'] + (array) $this->est->fresh()->settings]);
        app(Merchants::class)->syncBranding($this->est->fresh());
        $this->assertNull($mock($link));
        $this->assertArrayNotHasKey('branding', (array) $link->fresh()->sent);
    }

    public function test_the_payment_page_shows_the_brand_not_the_legal_name_and_a_new_brand_reaches_lfeen(): void
    {
        $mock = fn (LfeenPayMerchant $l) => Cache::get('lfeenpay:mock:m:'.$l->merchant_id)['display_name'] ?? null;
        // بلا علامة: اسم المنشأة، ولا إنجليزي بحروف عربية
        $this->est->forceFill(['name' => 'مؤسسة الشخص المهم', 'name_en' => null, 'brand_name' => null, 'brand_name_en' => null])->save();
        $this->assertSame(['ar' => 'مؤسسة الشخص المهم'], app(Merchants::class)->payload($this->est)['display_name']);

        $this->est->forceFill(['brand_name' => 'في اي بي', 'brand_name_en' => 'VIP'])->save();
        $payload = app(Merchants::class)->payload($this->est);
        $this->assertSame(['ar' => 'في اي بي', 'en' => 'VIP'], $payload['display_name']);
        $this->assertSame('شركة سبيل التجارية', $payload['legal_name']);

        // التاجر يغيّر علامته من بيانات المنشأة: تصل إلى لفين بلا مزامنة يدوية
        $link = $this->register();
        $this->actingAs($this->owner())->put(route('manage.establishment'), ['name' => 'مؤسسة الشخص المهم', 'brand_name' => 'لفين ستور', 'brand_name_en' => 'Lfeen Store'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['ar' => 'لفين ستور', 'en' => 'Lfeen Store'], $mock($link));
    }

    public function test_registration_waits_for_complete_data_and_then_happens_on_its_own(): void
    {
        StorePayoutAccount::query()->update(['status' => 'pending']);
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertDontSee('data-lfeen-missing', false)->assertDontSee('data-lfeen-register', false)
            // BUG-4209: الحساب الذي أرسله التاجر ظاهر بحالته، ويُعتمد من مكانه
            ->assertSee('data-lfeen-account="pending"', false)->assertSee('وهو بانتظار اعتمادك')->assertSee('SA03 8000 0000 6080 1016 7519')
            ->assertSee('data-lfeen-approve-account', false)->assertSee('?tab=accounts', false);
        StorePayoutAccount::query()->update(['status' => 'rejected', 'reason' => 'الشهادة غير واضحة']);
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertSee('data-lfeen-account="rejected"', false)->assertSee('الشهادة غير واضحة')->assertDontSee('data-lfeen-approve-account', false);
        StorePayoutAccount::query()->update(['status' => 'pending', 'reason' => null]);

        // اعتماد الحساب والرقم الموحد ناقص: لا تسجيل
        $this->est->forceFill(['cr_number' => '123'])->save();
        app(PayoutAccounts::class)->decide(PayoutAccounts::for($this->est->id), 'approve', null, $this->admin->id);
        $this->assertContains(__('الرقم الموحد للمنشأة (10 أرقام)'), app(Merchants::class)->missing($this->est->refresh()));
        $this->assertSame(0, LfeenPayMerchant::query()->whereNotNull('merchant_id')->count());

        // اكتمل لاحقًا: المهمة الدورية تسجّلها، ولا تكرر المسجلة
        $this->est->forceFill(['cr_number' => '1010123456'])->save();
        $this->artisan('lfeen-pay:enroll')->assertSuccessful();
        $this->artisan('lfeen-pay:enroll')->assertSuccessful();
        $this->assertSame(1, LfeenPayMerchant::query()->whereNotNull('merchant_id')->count());
        $this->assertSame(1, LfeenPaymentCall::query()->where('method', 'POST')->where('path', 'like', '%merchants')->count());
    }

    public function test_lfeen_decisions_reach_the_merchant_through_the_merchant_updated_event(): void
    {
        $link = $this->register();
        $owner = $this->owner();

        // مفعّلة فور اعتماد المنصة، بلا انتظار لفين
        $this->assertTrue($link->isActive());
        $this->actingAs($owner)->get(route('structure'))->assertOk()->assertSee('data-payout-lfeen="active"', false)->assertSee(__('الدفع الإلكتروني مفعّل لمنشأتك.'));

        // لفين يحتفظ بالتقييد والإيقاف: يصل بالحدث ويراه التاجر
        MockMerchants::review($link->merchant_id, ['status' => 'restricted']);
        $this->event(['id' => 'evt_m1', 'type' => 'merchant.updated', 'livemode' => false, 'data' => ['object' => ['id' => $link->merchant_id]]])->assertOk();
        $this->assertSame('restricted', $link->refresh()->status);
        $this->actingAs($owner)->get(route('structure'))->assertOk()->assertSee('data-payout-lfeen-hold', false)
            ->assertSee(__('قيّدت بوابة الدفع بعض طرق الدفع الإلكتروني لمنشأتك. تواصل مع الدعم لمعرفة السبب.'));

        MockMerchants::review($link->merchant_id, ['status' => 'suspended']);
        $this->event(['id' => 'evt_m2', 'type' => 'merchant.updated', 'livemode' => false, 'data' => ['object' => ['id' => $link->merchant_id]]])->assertOk();
        $this->assertSame('suspended', $link->refresh()->status);
        $this->actingAs($owner)->get(route('structure'))->assertOk()->assertSee('data-payout-lfeen-hold', false)
            ->assertSee(__('أوقفت بوابة الدفع الدفع الإلكتروني لمنشأتك. تواصل مع الدعم لمعرفة السبب.'));

        // إعادة التفعيل تصل بالطريقة نفسها
        MockMerchants::review($link->merchant_id, ['status' => 'active']);
        $this->event(['id' => 'evt_m4', 'type' => 'merchant.updated', 'livemode' => false, 'data' => ['object' => ['id' => $link->merchant_id]]])->assertOk();
        $this->assertTrue($link->refresh()->isActive());

        // منشأة ليست عندنا، أو بلا توقيع
        $this->event(['id' => 'evt_m3', 'type' => 'merchant.updated', 'data' => ['object' => ['id' => 'mer_unknown']]])->assertOk();
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"type":"merchant.updated"}')->assertStatus(400);
    }

    public function test_a_lost_link_is_recovered_from_merchant_already_exists_instead_of_a_second_merchant(): void
    {
        $first = $this->register()->merchant_id;
        LfeenPayMerchant::query()->delete();
        // اسم مختلف = طلب مختلف بالمرجع نفسه، فيرد لفين 409 مع existing_id
        $this->est->forceFill(['name' => 'سبيل الجديدة'])->save();

        $this->assertSame($first, $this->register()->merchant_id);
    }

    public function test_sync_sends_only_changed_fields_and_a_new_approved_iban_keeps_the_merchant_active(): void
    {
        $this->register();
        $link = app(Merchants::class)->sync($this->est);
        $this->assertTrue($link->isActive());
        $this->assertSame('active', $link->capabilityStatus('mada'));

        // التاجر غيّر الآيبان والمنصة اعتمدته: يصل إلى لفين تلقائيًا مع شهادته الجديدة
        Storage::disk('local')->put('payout/iban2.pdf', self::PDF.'new');
        $acc = PayoutAccounts::for($this->est->id);
        $acc->update(['iban' => 'SA4420000001234567891234', 'certificate_path' => 'payout/iban2.pdf', 'status' => 'pending']);
        app(PayoutAccounts::class)->decide($acc->refresh(), 'approve', null, $this->admin->id);

        $link->refresh();
        // التحقق مسؤوليتنا: تبقى مفعّلة
        $this->assertTrue($link->isActive());
        $this->assertSame('1234', $link->iban_last4);
        $this->assertSame(2, collect($link->documents)->where('type', 'iban_letter')->count());
        $this->assertSame(1, LfeenPaymentCall::query()->where('method', 'PATCH')->count());

        // بلا تغيير: قراءة فقط، ولا يُعاد رفع الملف نفسه
        app(Merchants::class)->sync($this->est);
        $this->assertSame(1, LfeenPaymentCall::query()->where('method', 'PATCH')->count());
        $this->assertSame(2, collect($link->refresh()->documents)->where('type', 'iban_letter')->count());
    }

    public function test_the_owner_has_no_document_step_and_the_old_upload_route_is_gone(): void
    {
        $this->register();
        $this->actingAs($this->owner())->get(route('structure'))->assertOk()
            ->assertSee('data-payout-lfeen="active"', false)->assertDontSee('data-payout-lfeen-due', false)->assertDontSee('lfeen-document', false);
        $this->assertFalse(Route::has('payout-account.lfeen-document'));
    }

    public function test_the_mock_checks_uploaded_document_content(): void
    {
        $link = $this->register();
        $doc = app(Client::class)->upload('merchants/'.$link->merchant_id.'/documents', ['type' => 'authorized_id'], self::PDF.'id', 'id.pdf');
        $this->assertSame('authorized_id', $doc['type']);
        $this->assertSame([], $doc['requirements']);

        // ملف بامتداد PDF ومحتوى ليس PDF يرفضه لفين
        try {
            app(Client::class)->upload('merchants/'.$link->merchant_id.'/documents', ['type' => 'vat_certificate'], 'not a pdf', 'vat.pdf');
            $this->fail('expected document_invalid');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame('document_invalid', $e->errorCode);
        }
    }

    public function test_return_domains_reject_reserved_names_and_platform_domains_wait_for_lfeen(): void
    {
        $this->register();
        $this->post(route('admin.stores.lfeen.domains.store', $this->est), ['domain' => 'pay.example.com'])->assertSessionHasErrors('domain');
        $this->post(route('admin.stores.lfeen.domains.store', $this->est), ['domain' => 'x.lfeen.com'])->assertSessionHasErrors('domain');
        $this->post(route('admin.stores.lfeen.domains.store', $this->est), ['domain' => 'Shop.Example.com'])->assertSessionHas('status');
        $link = LfeenPayMerchant::query()->firstOrFail();
        $this->assertSame(['shop.example.com'], array_column($link->return_domains, 'domain'));
        $this->delete(route('admin.stores.lfeen.domains.destroy', [$this->est, $link->return_domains[0]['domain']]))->assertSessionHas('status');
        $this->assertSame([], $link->refresh()->return_domains);

        $this->post(route('admin.store-payments.lfeen-payments.domains.store'), ['domain' => 'pos.roydigi.com'])->assertSessionHas('status');
        $this->post(route('admin.store-payments.lfeen-payments.domains.store'), ['domain' => 'pos.roydigi.com'])->assertSessionHas('warning', __('النطاق مسجّل من قبل.'));
        $this->assertSame('pending_review', app(Merchants::class)->platformDomains()[0]['status']);
        MockMerchants::review($link->merchant_id, ['domains' => true]);
        $this->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-lp-domains', false)->assertSee('pos.roydigi.com')->assertSee(__('يعمل'))->assertSee('data-lp-merchants', false)
            ->assertSee(route('admin.store-payments.lfeen-payments.domains.destroy', 'pos.roydigi.com'), false);
        // لفين لا يعطي النطاق معرّفًا (كانت الصفحة تتوقف بخطأ 500): الحذف بالنطاق نفسه
        $this->assertArrayNotHasKey('id', app(Merchants::class)->platformDomains()[0]);
        $this->delete(route('admin.store-payments.lfeen-payments.domains.destroy', 'pos.roydigi.com'))->assertSessionHas('status');
        $this->assertSame([], app(Merchants::class)->platformDomains());
    }

    public function test_the_mock_follows_the_contract_for_idempotency_validation_pagination_and_isolation(): void
    {
        $lp = app(Client::class);
        $body = ['reference' => 'ref_1', 'legal_name' => 'Test Co', 'display_name' => ['ar' => 'تجربة'], 'cr_number' => '1010000001',
            'bank_account' => ['iban' => 'SA0380000000608010167519', 'holder_name' => 'Test Co'], 'contact' => ['email' => 'a@b.sa', 'phone' => '0500000000']];
        // الآيبان حقلًا مستقلًا (الشكل القديم) مرفوض كما في test-api
        try {
            $lp->post('merchants', ['reference' => 'ref_old', 'iban' => 'SA0380000000608010167519'] + array_diff_key($body, ['bank_account' => 1, 'reference' => 1]));
            $this->fail('top-level iban');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame('bank_account.iban', $e->param);
        }
        $a = $lp->post('merchants', $body, 'key-1');
        $this->assertSame(['iban_last4' => '7519', 'holder_name' => 'Test Co'], $a['bank_account']);
        $b = $lp->post('merchants', $body, 'key-1');
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame(201, $b['_status']);

        try {
            $lp->post('merchants', ['reference' => 'ref_2'] + $body, 'key-1');
            $this->fail('reused key');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame('idempotency_key_reused', $e->errorCode);
        }
        try {
            $lp->post('merchants', ['reference' => 'ref_3', 'vat_number' => '300000000000001'] + $body);
            $this->fail('bad vat');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame([422, 'parameter_invalid', 'vat_number'], [$e->status, $e->errorCode, $e->param]);
        }
        try {
            $lp->post('merchants', ['reference' => 'ref_4', 'bank_account' => ['iban' => 'SA0310000000000000000001']] + $body);
            $this->fail('bad iban');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame('bank_account.iban', $e->param);
        }

        $lp->post('merchants', ['reference' => 'ref_2'] + $body);
        $lp->post('merchants', ['reference' => 'ref_3'] + $body);
        $page = $lp->get('merchants', ['limit' => 2]);
        $this->assertCount(2, $page['data']);
        $this->assertTrue($page['has_more']);
        $next = $lp->get('merchants', ['limit' => 2, 'starting_after' => $page['next_cursor']]);
        $this->assertSame(['ref_3'], array_column($next['data'], 'reference'));
        $this->assertFalse($next['has_more']);
        $this->assertArrayNotHasKey('iban', $a);
        $this->assertSame('7519', $a['bank_account']['iban_last4']);

        // عميل آخر لا يرى المنشأة
        $this->assertSame(404, (new MockMerchants('cli_test_other'))->route('GET', 'merchants/'.$a['id'], [], [], [])[0]);
    }

    public function test_english_labels_exist_for_the_new_texts(): void
    {
        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['بوابة دفع لفين', 'تسجيل المنشأة لدى لفين', 'نطاقات الرجوع', 'نطاقات المنصة', 'بوابة الدفع', 'قيد المراجعة لدى لفين', 'هوية المفوض بالتوقيع', 'خطاب الآيبان من البنك'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }

    public function test_documents_due_reads_the_live_flat_requirements_list(): void
    {
        // كما ردّ test-api لمطعم الواحة (TAS-3093): بلا هذا لا يُرفع السجل ولا خطاب الآيبان تلقائيًا
        $live = new LfeenPayMerchant(['requirements' => ['document.commercial_registration', 'document.iban_letter', 'document.vat_certificate', 'bank_account.verification']]);
        $this->assertSame(['commercial_registration', 'iban_letter', 'vat_certificate'], $live->documentsDue());
        $this->assertSame([], (new LfeenPayMerchant(['requirements' => []]))->documentsDue());
        $this->assertSame(['vat_certificate'], (new LfeenPayMerchant(['requirements' => ['documents_due' => ['vat_certificate']]]))->documentsDue());

        // القدرات نصوص في العقد الحي {"card":"active"}، فتمر الدفعة عبر لفين (بدونها لا يمر شيء)
        $m = new LfeenPayMerchant(['status' => 'active', 'capabilities' => ['card' => 'active', 'mada' => 'pending']]);
        $this->assertTrue($m->can('card'));
        $this->assertFalse($m->can('mada'));
        $this->assertTrue((new LfeenPayMerchant(['status' => 'active', 'capabilities' => ['card' => ['status' => 'active']]]))->can('card'));
    }

    public function test_a_lfeen_rejection_shows_its_message_and_the_hourly_retry_on_the_store_page(): void
    {
        // BUG-4209: «هاء» — منشأة عمل حر رفضت لفين تسجيلها لأن cr_number إجباري عندها
        $this->est->forceFill(['legal_type' => 'freelance', 'freelance_number' => 'FL-393289609', 'cr_number' => null, 'vat_number' => null])->save();
        LfeenPayMerchant::create(['establishment_id' => $this->est->id, 'mode' => 'mock', 'reference' => 'est_test',
            'last_error' => ['at' => now()->toIso8601String(), 'code' => 'parameter_invalid', 'param' => 'cr_number', 'message' => 'cr_number must be 10 digits.', 'request_id' => '0HNQPTN1L6CS8:00000001']]);
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertSee('data-lfeen-error', false)->assertSee('cr_number must be 10 digits.')->assertSee('تعيد المنصة المحاولة آليًا كل ساعة')
            ->assertDontSee('data-lfeen-account=', false); // الحساب معتمد: لا ينتظر شيئًا من المنصة
    }

    /** العمل الحر لدى لفين (TAS-3569): رقم الوثيقة بدل السجل، والوثيقة بنوعها، وتغيير النوع على التاجر نفسه */
    public function test_a_freelance_store_registers_with_its_certificate_and_can_switch_type_on_the_same_merchant(): void
    {
        Storage::disk('local')->put('legal/fl.pdf', self::PDF.'fl');
        $this->est->forceFill(['legal_type' => 'freelance', 'freelance_number' => 'FL-393289609', 'cr_number' => null, 'vat_number' => null,
            'legal_doc_path' => 'legal/fl.pdf', 'legal_doc_name' => 'fl.pdf'])->save();

        $link = $this->register();
        $this->assertSame('active', $link->status);
        $this->assertSame([], $link->documentsDue());
        $this->assertEqualsCanonicalizing(['freelance_certificate', 'iban_letter'], array_column($link->documents, 'type'));
        $remote = app(Client::class)->get('merchants/'.$link->merchant_id);
        $this->assertSame(['freelance', 'FL-393289609', null, null], [$remote['business_type'], $remote['freelance_number'], $remote['cr_number'], $remote['vat_number']]);
        $this->get(route('admin.stores.show', $this->est))->assertOk()->assertSee(__('وثيقة العمل الحر'));

        // صار سجلًا تجاريًا ثم عاد عملًا حرًا: PATCH على التاجر نفسه، ورقم النوع الآخر يُمسح
        $this->est->forceFill(['legal_type' => 'company', 'cr_number' => '1010123456'])->save();
        app(Merchants::class)->sync($this->est->refresh());
        $remote = app(Client::class)->get('merchants/'.$link->merchant_id);
        $this->assertSame(['commercial_registration', '1010123456', null], [$remote['business_type'], $remote['cr_number'], $remote['freelance_number']]);

        $this->est->forceFill(['legal_type' => 'freelance'])->save();
        app(Merchants::class)->sync($this->est->refresh());
        $remote = app(Client::class)->get('merchants/'.$link->merchant_id);
        $this->assertSame(['freelance', 'FL-393289609', null], [$remote['business_type'], $remote['freelance_number'], $remote['cr_number']]);
        $this->assertSame(1, LfeenPayMerchant::query()->where('establishment_id', $this->est->id)->count());
        $this->assertSame('active', $link->refresh()->status);
    }
}
