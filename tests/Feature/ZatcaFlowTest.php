<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\ZatcaEgsUnit;
use App\Support\ZatcaQr;
use App\Zatca\Certificate;
use App\Zatca\Onboarding;
use App\Zatca\Qr;
use App\Zatca\Reporter;
use App\Zatca\Signer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZatcaFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    /** شهادة ذاتية التوقيع بصيغة binarySecurityToken = base64(base64 DER) */
    private static function token(?string &$keyPem = null): string
    {
        $key = openssl_pkey_new(['ec' => ['curve_name' => 'secp256k1']]);
        openssl_pkey_export($key, $keyPem);
        $x509 = openssl_csr_sign(openssl_csr_new(['CN' => 'TST'], $key, ['digest_alg' => 'sha256']), null, $key, 365, ['digest_alg' => 'sha256']);
        openssl_x509_export($x509, $pem);

        return base64_encode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));
    }

    private function fakeZatca(array $reporting = []): void
    {
        Http::fake([
            '*/compliance' => Http::response(['requestID' => 1234567890123, 'dispositionMessage' => 'ISSUED', 'binarySecurityToken' => self::token(), 'secret' => 'cmp-secret']),
            '*/compliance/invoices' => Http::response(['validationResults' => ['status' => 'PASS'], 'reportingStatus' => 'REPORTED']),
            '*/production/csids' => Http::response(['requestID' => 1, 'binarySecurityToken' => self::token(), 'secret' => 'prod-secret']),
            ...$reporting,
        ]);
    }

    private function onboard(): ZatcaEgsUnit
    {
        $svc = app(Onboarding::class);
        $egs = $svc->prepare($this->register->branch, 'simulation');
        $svc->otp($egs, '123456');
        $svc->complianceChecks($egs->refresh());

        return $svc->activate($egs->refresh());
    }

    private function sell(float $price = 115): Invoice
    {
        $p = Product::first();
        $p->update(['price' => $price]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => $price]],
        ])->assertCreated();

        return Invoice::find($res->json('id'));
    }

    public function test_onboarding_runs_otp_six_compliance_samples_and_activation(): void
    {
        $this->fakeZatca();
        $egs = $this->onboard();

        $this->assertSame('active', $egs->status);
        $this->assertSame(0, (int) $egs->invoice_counter);
        $this->assertNotNull($egs->certificate_expires_at);
        $this->assertStringStartsWith('1-LFEEN|2-1.0|3-', $egs->serial);

        $samples = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/compliance/invoices'));
        $this->assertCount(6, $samples);
        $codes = $samples->map(fn ($pair) => preg_match('#name="(\d+)">(\d+)<#', base64_decode($pair[0]['invoice']), $m) ? $m[1].'/'.$m[2] : null)->values()->all();
        $this->assertSame(['0100000/388', '0100000/383', '0100000/381', '0200000/388', '0200000/383', '0200000/381'], $codes);

        $otpCall = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/compliance'))->first()[0];
        $this->assertSame('123456', $otpCall->header('OTP')[0]);
        $this->assertSame('V2', $otpCall->header('Accept-Version')[0]);
        $this->assertStringStartsWith('-----BEGIN CERTIFICATE REQUEST-----', base64_decode($otpCall['csr']));
        $this->assertStringContainsString('simulation/', $otpCall->url());
    }

    /** الضغط مرتين أو من جهازين: طلب الربط يُرسل إلى الهيئة مرة واحدة، والتجهيز يُرفض أثناء التسجيل */
    public function test_onboarding_request_is_never_sent_twice(): void
    {
        $this->fakeZatca();
        $egs = app(Onboarding::class)->prepare($this->register->branch, 'simulation');

        // طلب آخر قيد التنفيذ لنفس الفرع (القفل مأخوذ): يُرفض دون أي اتصال بالهيئة
        $lock = \Illuminate\Support\Facades\Cache::lock('zatca-onboarding:'.$egs->branch_id, 120);
        $this->assertTrue($lock->get());
        $this->actingAs($this->owner)->post(route('zatca.otp', $egs), ['otp' => '123456'])->assertSessionHasErrors('egs');
        Http::assertNothingSent();
        $lock->release();

        $this->post(route('zatca.otp', $egs), ['otp' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame('compliance_pending', $egs->refresh()->status);
        // الضغطة الثانية بعد اكتمال الأولى: الحالة تغيّرت فتُرفض، ولا طلب OTP ثانٍ
        $this->post(route('zatca.otp', $egs), ['otp' => '123456'])->assertSessionHasErrors('otp');
        $this->post(route('zatca.prepare', $egs->branch), ['environment' => 'simulation'])->assertSessionHasErrors('egs');
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/compliance')));
        $this->get(route('zatca.index'))->assertOk()->assertSee('data-once', false);
    }

    public function test_rejected_otp_keeps_unit_unchanged(): void
    {
        Http::fake(['*/compliance' => Http::response(['errors' => [['code' => 'Invalid-OTP', 'message' => 'The provided OTP is invalid']]], 400)]);
        $svc = app(Onboarding::class);
        $egs = $svc->prepare($this->register->branch, 'simulation');

        try {
            $svc->otp($egs, '000000');
            $this->fail('expected validation error');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('OTP', $e->getMessage());
        }
        $egs->refresh();
        $this->assertSame('not_onboarded', $egs->status);
        $this->assertNull($egs->private_key);
    }

    public function test_sales_are_signed_in_chain_and_reported(): void
    {
        $this->fakeZatca(['*/invoices/reporting/single' => Http::response(['reportingStatus' => 'REPORTED', 'validationResults' => ['status' => 'PASS', 'warningMessages' => []]])]);
        $egs = $this->onboard();

        $a = $this->sell();
        $b = $this->sell();
        $this->assertSame('pending_report', $a->zatca_status);
        $this->assertSame([1, 2], [(int) $a->zatca_icv, (int) $b->zatca_icv]);
        $this->assertSame(ZatcaEgsUnit::GENESIS_PIH, $a->zatca_pih);
        $this->assertSame($a->zatca_hash, $b->zatca_pih);
        $this->assertSame($b->zatca_hash, $egs->refresh()->previous_hash);

        // الهاش يتحسب من XML الموقّع نفسه، والتوقيع يتحقق بمفتاح الشهادة
        $xml = base64_decode($a->zatca_xml);
        $this->assertSame($a->zatca_hash, Signer::hash($xml));
        $tags = Qr::decode($a->zatca_qr);
        $this->assertCount(9, $tags);
        $this->assertSame('115.00', $tags[4]);
        $pub = openssl_pkey_get_details(openssl_pkey_get_private($egs->private_key))['key'];
        $this->assertSame(1, openssl_verify(base64_decode($a->zatca_hash), base64_decode($tags[7]), $pub, OPENSSL_ALGO_SHA256));
        $this->assertStringContainsString((new Certificate($egs->production_token))->base64Der, $xml);

        $this->artisan('zatca:report')->assertSuccessful();
        $this->assertSame('reported', $a->refresh()->zatca_status);
        $this->assertSame('reported', $b->refresh()->zatca_status);
        $this->assertSame(1, $a->zatcaSubmissions()->count());
        $call = Http::recorded(fn (Request $r) => str_contains($r->url(), 'reporting/single'))->first()[0];
        $this->assertSame('0', $call->header('Clearance-Status')[0]);
        $this->assertSame('Basic '.base64_encode($egs->production_token.':prod-secret'), $call->header('Authorization')[0]);
        $this->assertSame($a->uuid, $call['uuid']);
    }

    /** بيع دون اتصال (التطبيق أو المتصفح) يصل عند عودة الشبكة: يُوقَّع بوقت البيع الفعلي ويُرفع للهيئة، وإعادة الإرسال لا تكرره */
    public function test_offline_sale_synced_later_is_signed_with_sale_time_and_reported_once(): void
    {
        $this->fakeZatca(['*/invoices/reporting/single' => Http::response(['reportingStatus' => 'REPORTED', 'validationResults' => ['status' => 'PASS', 'warningMessages' => []]])]);
        $this->onboard();
        $online = $this->sell();

        $p = Product::first();
        $at = now()->subHours(5)->startOfMinute();
        $body = [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 115]],
            'client_uuid' => (string) \Illuminate\Support\Str::uuid(), 'offline_at' => $at->toIso8601String(), 'expected_total' => 115,
        ];
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), $body)->assertCreated();
        $off = Invoice::find($res->json('id'));

        $this->assertSame('pending_report', $off->zatca_status);
        $this->assertSame((int) $online->zatca_icv + 1, (int) $off->zatca_icv); // يكمل السلسلة بترتيب الوصول
        $this->assertSame($online->zatca_hash, $off->zatca_pih);
        $ksa = $at->copy()->timezone('Asia/Riyadh');
        $xml = base64_decode($off->zatca_xml);
        $this->assertStringContainsString('<cbc:IssueDate>'.$ksa->format('Y-m-d').'</cbc:IssueDate>', $xml);
        $this->assertStringContainsString('<cbc:IssueTime>'.$ksa->format('H:i:s').'</cbc:IssueTime>', $xml);
        $this->assertSame($ksa->format('Y-m-d\TH:i:s'), Qr::decode($off->zatca_qr)[3]);

        // الرد ضاع فأعاد الجهاز الإرسال: الفاتورة نفسها، ولا توقيع ثانٍ
        $this->postJson(route('pos.store'), $body)->assertOk()->assertJson(['duplicate' => true, 'number' => $off->number]);
        $this->assertSame((int) $off->zatca_icv, (int) ZatcaEgsUnit::first()->invoice_counter);

        $this->artisan('zatca:report')->assertSuccessful();
        $this->assertSame('reported', $off->refresh()->zatca_status);
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'reporting/single') && $r['uuid'] === $off->uuid));
    }

    public function test_credit_note_continues_chain(): void
    {
        $this->fakeZatca();
        $this->onboard();
        $sale = $this->sell();
        $this->actingAs($this->owner)->post(route('invoices.returns', $sale), [
            'cash_register_id' => $this->register->id,
            'items' => [['invoice_item_id' => $sale->items()->first()->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'عيب',
        ])->assertRedirect();
        $note = Invoice::where('kind', 'credit_note')->first();

        $this->assertSame(2, (int) $note->zatca_icv);
        $this->assertSame($sale->zatca_hash, $note->zatca_pih);
        $xml = base64_decode($note->zatca_xml);
        $this->assertStringContainsString('>381</cbc:InvoiceTypeCode>', $xml);
        $this->assertStringContainsString('<cac:BillingReference><cac:InvoiceDocumentReference><cbc:ID>'.$sale->number.'</cbc:ID>', $xml);
    }

    public function test_branch_without_egs_keeps_phase_one_qr(): void
    {
        $inv = $this->sell();
        $this->assertSame('not_applicable', $inv->zatca_status);
        $this->assertNull($inv->zatca_xml);
        $this->assertCount(5, ZatcaQr::decode($inv->zatca_qr));
    }

    public function test_transient_errors_back_off_then_reject_after_six_attempts(): void
    {
        $this->fakeZatca(['*/invoices/reporting/single' => Http::response(['message' => 'down'], 503)]);
        $this->onboard();
        $inv = $this->sell();

        $this->travelTo(now());
        app(Reporter::class)->run();
        $inv->refresh();
        $this->assertSame('pending_report', $inv->zatca_status);
        $this->assertSame(1, (int) $inv->zatca_attempts);
        $this->assertEqualsWithDelta(now()->addMinute()->timestamp, $inv->zatca_next_attempt_at->timestamp, 2);

        app(Reporter::class)->run(); // لسه ما حان وقتها
        $this->assertSame(1, (int) $inv->refresh()->zatca_attempts);

        foreach ([1, 5, 15, 60, 180] as $m) {
            $this->travel($m + 1)->minutes();
            app(Reporter::class)->run();
        }
        $inv->refresh();
        $this->assertSame(6, (int) $inv->zatca_attempts);
        $this->assertSame('rejected', $inv->zatca_status);
    }

    public function test_auth_failure_suspends_unit_and_blocks_signing(): void
    {
        $this->fakeZatca(['*/invoices/reporting/single' => Http::response(['message' => 'Unauthorized'], 401)]);
        $egs = $this->onboard();
        $inv = $this->sell();
        app(Reporter::class)->run();

        $this->assertSame('suspended', $egs->refresh()->status);
        $this->assertSame('pending_report', $inv->refresh()->zatca_status);
        $this->assertSame('not_applicable', $this->sell()->zatca_status);
    }

    public function test_gateway_403_without_zatca_body_is_transient_and_keeps_the_unit_active(): void
    {
        // ما حدث في في اي بي (08/12): 429 و5xx ثم 403 بصفحة فارغة من البوابة
        $this->fakeZatca(['*/invoices/reporting/single' => Http::response('', 403)]);
        $egs = $this->onboard();
        $inv = $this->sell();
        app(Reporter::class)->run();

        $this->assertSame('active', $egs->refresh()->status);
        $this->assertSame('pending_report', $inv->refresh()->zatca_status);
        $this->assertEqualsWithDelta(now()->addMinute()->timestamp, $inv->zatca_next_attempt_at->timestamp, 2);
        $this->assertSame('pending_report', $this->sell()->zatca_status, 'تبقى الفواتير الجديدة موقّعة');
    }

    public function test_suspended_unit_is_rechecked_hourly_and_comes_back_on_first_acceptance(): void
    {
        $this->fakeZatca(['*/invoices/reporting/single' => Http::sequence()
            ->push(['message' => 'Unauthorized'], 401)
            ->push(['reportingStatus' => 'REPORTED', 'validationResults' => ['warningMessages' => []]])
            ->push(['reportingStatus' => 'REPORTED', 'validationResults' => ['warningMessages' => []]])]);
        $egs = $this->onboard();
        $first = $this->sell();
        $second = $this->sell();
        $this->travelTo(now());
        app(Reporter::class)->run();

        $this->assertSame('suspended', $egs->refresh()->status);
        $this->assertSame(1, $first->zatcaSubmissions()->count() + $second->zatcaSubmissions()->count(), 'فاتورة واحدة تفحص الصلاحية');

        $this->travel(30)->minutes();
        app(Reporter::class)->run();
        $this->assertSame('suspended', $egs->refresh()->status, 'لا فحص قبل ساعة');

        $this->travel(31)->minutes();
        app(Reporter::class)->run();
        $this->assertSame('active', $egs->refresh()->status);
        $this->assertNull($egs->last_error);
        $this->assertSame('reported', $first->refresh()->zatca_status);
        $this->assertSame('reported', $second->refresh()->zatca_status);
    }

    public function test_follow_up_table_explains_gateway_errors_and_shows_the_next_attempt_date(): void
    {
        $this->fakeZatca();
        $egs = $this->onboard();
        $inv = $this->sell();
        $inv->forceFill(['zatca_attempts' => 2, 'zatca_next_attempt_at' => now()->addDay(), 'zatca_response' => ['http' => 0, 'status' => null, 'warnings' => [],
            'errors' => ['NETWORK cURL error 28: Operation timed out after 30001 milliseconds']]])->save();
        $egs->forceFill(['status' => 'suspended', 'last_error' => ['step' => 'report', 'status' => 403, 'message' => 'بدون تفاصيل']])->save();

        $html = $this->actingAs($this->owner)->get(route('zatca.index'))->assertOk()
            ->assertSee('تعذّر الاتصال ببوابة الهيئة (انقطاع أو انتهاء المهلة).')
            ->assertSee(now()->addDay()->timezone(config('app.display_timezone'))->format('Y-m-d'))
            ->assertSee('data-zatca-recheck', false)->getContent();
        $this->assertStringNotContainsString('cURL', $html);
    }

    public function test_classification_rules(): void
    {
        $this->assertSame('accepted', Reporter::classify(409, ['reportingStatus' => 'REPORTED_SUCCESSFULLY_EARLIER'], false));
        $this->assertSame('auth_failed', Reporter::classify(403, ['errorMessages' => [['message' => 'Forbidden']]], false));
        $this->assertSame('transient', Reporter::classify(403, ['raw' => ''], false));
        $this->assertSame('transient', Reporter::classify(403, ['raw' => '<html>Access Denied</html>'], true));
        $this->assertSame('accepted', Reporter::classify(200, ['reportingStatus' => 'REPORTED'], false));
        $this->assertSame('rejected', Reporter::classify(200, ['reportingStatus' => 'NOT_REPORTED'], false));
        $this->assertSame('rejected', Reporter::classify(400, [], false));
        $this->assertSame('transient', Reporter::classify(429, [], false));
        $this->assertSame('transient', Reporter::classify(0, [], true));
        $this->assertSame('switched_off', Reporter::classify(303, [], true));
        $this->assertSame('accepted', Reporter::classify(202, ['clearanceStatus' => 'CLEARED'], true));
        $this->assertSame('accepted', Reporter::classify(409, [], false, true));
        $this->assertSame('rejected', Reporter::classify(409, [], false, false));
    }

    public function test_standard_invoice_is_cleared_and_takes_zatca_qr(): void
    {
        $cleared = '<Invoice><cac:AdditionalDocumentReference><cbc:ID>QR</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">Q0xFQVJFRA==</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference></Invoice>';
        $this->fakeZatca(['*/invoices/clearance/single' => Http::response(['clearanceStatus' => 'CLEARED', 'clearedInvoice' => base64_encode($cleared)])]);
        $this->onboard();
        $inv = $this->sell();
        $inv->forceFill(['zatca_status' => 'pending_clearance'])->save();

        app(Reporter::class)->run();
        $inv->refresh();
        $this->assertSame('cleared', $inv->zatca_status);
        $this->assertSame('Q0xFQVJFRA==', $inv->zatca_qr);
        $this->assertSame(base64_encode($cleared), $inv->zatca_xml);
    }

    public function test_production_server_registers_on_the_real_environment_only(): void
    {
        $branch = $this->register->branch;
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(['production'], array_keys(ZatcaEgsUnit::environments()));
        $page = $this->actingAs($this->owner)->get(route('zatca.index'))->assertOk();
        $page->assertSee('التسجيل على بيئة الهيئة الفعلية (الإنتاج).')->assertDontSee('<option value="simulation"', false);
        $this->withSession(['_token' => 'csrf-test']); // خارج testing يُفعَّل فحص CSRF
        $this->post(route('zatca.prepare', $branch), ['_token' => 'csrf-test', 'environment' => 'simulation'])->assertSessionHasErrors('environment');
        $this->post(route('zatca.prepare', $branch), ['_token' => 'csrf-test', 'environment' => 'sandbox'])->assertSessionHasErrors('environment');
    }

    public function test_settings_screens_walk_a_branch_through_onboarding_and_follow_up_invoices(): void
    {
        $this->fakeZatca(['*/invoices/reporting/single' => Http::sequence()
            ->push(['validationResults' => ['status' => 'ERROR', 'errorMessages' => [['code' => 'BR-KSA-37', 'message' => 'seller address']]], 'reportingStatus' => 'NOT_REPORTED'], 400)
            ->push(['reportingStatus' => 'REPORTED', 'validationResults' => ['status' => 'PASS']])]);
        $branch = $this->register->branch;
        $this->actingAs($this->owner)->get(route('zatca.index'))->assertOk()->assertSee('تجهيز الوحدة')->assertSee($branch->name);

        $this->post(route('zatca.prepare', $branch), ['environment' => 'simulation'])->assertSessionHasNoErrors();
        $egs = ZatcaEgsUnit::where('branch_id', $branch->id)->first();
        $this->get(route('zatca.index'))->assertSee('رمز OTP من بوابة فاتورة');
        $this->post(route('zatca.otp', $egs), ['otp' => '12'])->assertSessionHasErrors('otp');
        $this->post(route('zatca.otp', $egs), ['otp' => '123456'])->assertSessionHasNoErrors();
        $this->post(route('zatca.checks', $egs))->assertSessionHas('zatca_checks');
        $this->assertSame('compliance_ready', $egs->refresh()->status);
        $this->post(route('zatca.activate', $egs))->assertSessionHasNoErrors();
        $this->assertSame('active', $egs->refresh()->status);
        $this->get(route('zatca.index'))->assertSee('عدّاد الفواتير (ICV)')->assertSee('تعطيل');

        // فاتورة مرفوضة: تظهر في المتابعة، ونحمّل XML، ونعيد إرسالها بعد التصحيح
        $inv = $this->sell();
        $this->post(route('zatca.run'))->assertSessionHas('status');
        $this->assertSame('rejected', $inv->refresh()->zatca_status);
        $this->get(route('zatca.index'))->assertSee($inv->number)->assertSee('BR-KSA-37');
        $this->get(route('invoices.index', ['zatca_status' => 'rejected']))->assertSee($inv->number);
        $this->get(route('invoices.show', $inv))->assertSee('مرفوضة')->assertSee('تحميل XML');
        $xml = $this->get(route('invoices.zatca-xml', $inv))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString('<cbc:ID>'.$inv->number.'</cbc:ID>', $xml->getContent());

        $this->post(route('invoices.zatca-resubmit', $inv))->assertSessionHas('status');
        $this->assertSame('reported', $inv->refresh()->zatca_status);

        // تعطيل ثم إعادة تفعيل
        $this->post(route('zatca.state', [$egs, 'deactivate']));
        $this->assertSame('deactivated', $egs->refresh()->status);
        $this->post(route('zatca.state', [$egs, 'reactivate']))->assertSessionHasNoErrors();
        $this->assertSame('active', $egs->refresh()->status);
    }

    public function test_zatca_settings_are_owner_only(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('zatca.index'))->assertForbidden();
        $this->post(route('zatca.prepare', $this->register->branch), ['environment' => 'simulation'])->assertForbidden();
    }
}
