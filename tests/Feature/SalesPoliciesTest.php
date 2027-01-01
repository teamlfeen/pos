<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\EstablishmentDomain;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\OrgDocument;
use App\Models\Product;
use App\Models\User;
use App\Services\DashboardFigures;
use App\Services\PosApprovalService;
use App\Services\SalesAnalytics;
use App\Support\BusinessDay;
use App\Support\DateRange;
use App\Support\DocumentNumber;
use App\Support\InvoiceView;
use App\Support\SalesPolicy;
use App\Support\StoreDomain;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2769: الوثائق داخل بطاقة المنشأة، وصفحتا «النطاقات» و«البيع والسياسات» وما تفرضه السياسات */
class SalesPoliciesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    protected function tearDown(): void
    {
        StoreDomain::$resolver = null;
        StoreDomain::$sslProbe = null;
        parent::tearDown();
    }

    private function sale(): Invoice
    {
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->first();
        $product->update(['price' => 50]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $product->id])->update(['quantity' => 20]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated()->json('id');

        return Invoice::findOrFail($id);
    }

    private function returnAs(User $user, Invoice $invoice, string $method = 'cash')
    {
        return $this->actingAs($user)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]],
            'refund' => ['method' => $method],
        ]);
    }

    public function test_structure_page_holds_documents_in_the_card_and_links_the_new_pages(): void
    {
        OrgDocument::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'cr', 'number' => '1010999888', 'expires_on' => now()->subDay(), 'alert_days' => 30]);
        $html = $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('data-documents', false)->assertSee('1010999888')->assertSee('data-doc-alerts', false)
            ->assertSee(route('domains.index'), false)->assertSee(route('sales-policies.index'), false)
            ->assertDontSee('data-tabs="structure"', false)->assertDontSee('dlg-sales', false)->getContent();
        // الوثائق داخل بطاقة المنشأة نفسها: بعد النشاط وقبل روابط الصفحتين
        $this->assertLessThan(strpos($html, 'data-link="domains"'), strpos($html, 'data-documents'));
        $this->assertLessThan(strpos($html, 'data-documents'), strpos($html, 'data-activities'));
        // الرابطان في القائمة الجانبية للإعدادات
        $this->actingAs($this->owner)->get(route('settings.home'))->assertOk()->assertSee(route('domains.index'), false)->assertSee(route('sales-policies.index'), false);
    }

    public function test_sales_policies_page_shows_every_section_and_only_the_owner_edits(): void
    {
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()
            ->assertSee('data-policy="rules"', false)->assertSee('data-policy="discount"', false)->assertSee('data-policy="returns"', false)
            ->assertSee('data-policy="rounding"', false)->assertSee('data-policy="warranty"', false)->assertSee('data-policy="terms"', false)
            ->assertSee('data-policy="store"', false)->assertSee('كاشير');
        $this->actingAs($this->cashier)->get(route('sales-policies.index'))->assertForbidden();
        $manager = User::where('email', 'manager@lfeen.test')->first();
        if ($manager->can('settings')) {
            $this->actingAs($manager)->put(route('sales-policies.update', 'discount'), ['discount_cap' => 5])->assertForbidden();
        }
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 500])->assertSessionHasErrors('days');
    }

    public function test_return_fee_shipping_and_refund_period_enter_the_policy_text(): void
    {
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 7, 'fee' => 150, 'fee_type' => 'percent'])->assertSessionHasErrors('fee');
        $this->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 7, 'fee' => 15, 'fee_type' => 'fixed', 'shipping' => 'customer', 'refund_days' => 5, 'conditions' => 'بحالته الأصلية'])->assertSessionHasNoErrors();
        $text = SalesPolicy::returnsText($this->owner->establishment->fresh());
        $this->assertStringContainsString('خلال 7 أيام', $text);
        $this->assertStringContainsString('رسوم استرجاع 15 ريال', $text);
        $this->assertStringContainsString('شحن المرتجع على العميل', $text);
        $this->assertStringContainsString('يُرد المبلغ خلال 5 أيام', $text);
        $this->assertStringEndsWith('بحالته الأصلية', $text);

        $this->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 7, 'fee' => 10, 'fee_type' => 'percent']);
        $text = SalesPolicy::returnsText($this->owner->establishment->fresh());
        $this->assertStringContainsString('10٪ من قيمة المنتج', $text);
        $this->assertStringNotContainsString('شحن المرتجع', $text);
    }

    public function test_establishment_discount_cap_limits_every_role(): void
    {
        $this->assertSame(10.0, PosApprovalService::limit($this->cashier));
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'discount'), ['discount_cap' => 5])
            ->assertRedirect(route('sales-policies.index').'#discount');
        $this->cashier->unsetRelation('establishment');
        $this->assertSame(5.0, PosApprovalService::limit($this->cashier->fresh()), 'الأقل بين حد الدور (10) وحد المنشأة (5)');
        $this->assertNull(PosApprovalService::limit($this->owner->fresh()), 'المالك بلا حد');

        $this->actingAs($this->owner)->put(route('sales-policies.update', 'discount'), ['discount_cap' => '']);
        $this->assertSame(10.0, PosApprovalService::limit($this->cashier->fresh()));
    }

    public function test_return_and_exchange_periods_are_enforced_unless_approved(): void
    {
        $invoice = $this->sale();
        $invoice->forceFill(['issued_at' => now()->subDays(10)])->save();
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 7, 'exchange_days' => 14, 'conditions' => 'بحالته الأصلية', 'print' => 1])->assertSessionHasNoErrors();

        // الاسترجاع بعد 7 أيام مرفوض للكاشير، والاستبدال (14 يومًا) مقبول
        $this->returnAs($this->cashier->fresh(), $invoice)->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->returnAs($this->cashier->fresh(), $invoice->fresh(), 'exchange')->assertCreated();
        // صاحب صلاحية الموافقة يتجاوز المدة
        $this->returnAs($this->owner->fresh(), $invoice->fresh())->assertCreated();

        // إيقاف المرتجع يمنعه كله عن الكاشير
        $fresh = $this->sale();
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 0]);
        $this->returnAs($this->cashier->fresh(), $fresh)->assertUnprocessable();
    }

    public function test_returns_policy_prints_on_the_invoice_and_shows_in_the_store(): void
    {
        $est = $this->owner->establishment;
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 3, 'conditions' => 'بحالته الأصلية', 'print' => 1]);
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'store'), ['show' => 1, 'shipping' => 'التوصيل خلال يومين', 'warranty' => '', 'privacy' => '']);
        $text = SalesPolicy::returnsText($est->fresh());
        $this->assertStringContainsString('خلال 3 أيام', $text);
        $this->assertStringContainsString('بحالته الأصلية', $text);

        $invoice = $this->sale();
        $terms = InvoiceView::data($invoice->fresh())['terms']['terms'] ?? null;
        $this->assertNotNull($terms);
        $this->assertSame('الاسترجاع والاستبدال', collect($terms)->last()['title']);

        $store = OnlineStore::where('establishment_id', $est->id)->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);
        auth()->logout();
        $this->get(route('store.policies', $store->slug))->assertOk()->assertSee('data-store-policy="returns"', false)
            ->assertSee('التوصيل خلال يومين')->assertDontSee('data-store-policy="warranty"', false);
        $this->get(route('store.show', $store->slug))->assertOk()->assertSee('data-store-policies', false);

        $this->actingAs($this->owner)->put(route('sales-policies.update', 'store'), ['show' => 0]);
        auth()->logout();
        $this->get(route('store.policies', $store->slug))->assertNotFound();
    }

    /** TAS-3280: التاجر يضبط بادئة كل مستند وخاناته ورقم بدايته، ولا ينزل الرقم عن آخر ما صدر ولا تتكرر بادئة. وفاتورة المبيعات أرقام فقط (BUG-5335) */
    public function test_document_numbering_is_configurable_and_never_repeats_a_number(): void
    {
        $first = $this->sale();
        $this->assertMatchesRegularExpression('/^\d+-\d{6}$/', $first->number); // رقم الصندوق ثم تسلسله، بلا حروف
        [$no] = explode('-', $first->number);

        $conf = collect(DocumentNumber::CONFIGURABLE)->map(fn ($l, $t) => ['prefix' => DocumentNumber::PREFIXES[$t], 'digits' => 6])->all();
        $conf['invoice'] = ['digits' => 8, 'start' => 5000];
        $conf['credit_note'] = ['prefix' => 'ret', 'digits' => 6, 'start' => 1];
        $this->actingAs($this->cashier)->put(route('sales-policies.update', 'numbering'), ['numbering' => $conf])->assertForbidden();
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'numbering'), ['numbering' => $conf])->assertSessionHasNoErrors();
        $this->assertSame($no.'-00005000', $this->sale()->number);
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()->assertSee('1-00005001');

        // رقم بداية أقل من الحالي لا يرجع بالتسلسل، والفاتورة لا تقبل بادئة
        $conf['invoice'] = ['digits' => 8, 'start' => 1];
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'numbering'), ['numbering' => $conf])->assertSessionHasNoErrors();
        $this->assertSame($no.'-00005001', $this->sale()->number);
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'numbering'), ['numbering' => ['invoice' => ['prefix' => 'FAC', 'digits' => 8]] + $conf])->assertSessionHasErrors('numbering.invoice.prefix');

        // بادئة مستند آخر، أو بادئة كانت للفواتير، أو بادئتان متماثلتان: مرفوضة
        $bad = $conf;
        $bad['credit_note']['prefix'] = 'INV';
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'numbering'), ['numbering' => $bad])->assertSessionHasErrors('numbering.credit_note.prefix');
        $bad['credit_note']['prefix'] = 'QT';
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'numbering'), ['numbering' => $bad])->assertSessionHasErrors('numbering.credit_note.prefix');
        $bad['credit_note']['prefix'] = 'A-B';
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'numbering'), ['numbering' => $bad])->assertSessionHasErrors('numbering.credit_note.prefix');

        // فرع جديد يبدأ تسلسله من رقم البداية المحفوظ (آخر ما حُفظ 1)
        $branch = $this->register->branch->replicate(['public_id']);
        $branch->code = 'NORTH-2';
        $branch->save();
        $this->assertSame('RET-NORTH-2-000001', DocumentNumber::next($branch->establishment_id, $branch->id, 'credit_note', $branch->code));
    }

    public function test_rounding_policy_hides_the_fraction_button(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('const FRACTION_OK = true', false);
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'rounding'), ['fraction' => 0])->assertSessionHasNoErrors();
        $this->owner->unsetRelation('establishment');
        $this->actingAs($this->owner->fresh())->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('const FRACTION_OK = false', false);

        // خطوة التقريب (TAS-3280): تصل نقطة البيع، والقيمة الغريبة مرفوضة
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'rounding'), ['fraction' => 1, 'step' => '0.25'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner->fresh())->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('const FRACTION_STEP = 0.25', false);
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'rounding'), ['fraction' => 1, 'step' => '0.3'])->assertSessionHasErrors('step');
        $this->actingAs($this->owner->fresh())->get(route('sales-policies.index'))->assertSee(__('إلى أقرب 0.25'));
    }

    /** TAS-3280: القفل التلقائي لنقطة البيع: المدة من السياسات، والقفل في الجلسة، ويفتحه المستخدم برمزه أو بكلمة مروره */
    public function test_pos_auto_lock_survives_reload_and_unlocks_with_the_users_own_secret(): void
    {
        $pos = SalesPolicy::for($this->owner->establishment)['pos'];
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'pos'), ['customer_prompt' => $pos['customer_prompt'], 'lock_minutes' => 5] + Arr::only($pos, ['credit', 'bnpl', 'shift_denominations']))->assertSessionHasNoErrors();
        $this->assertSame(5, SalesPolicy::for($this->owner->establishment->fresh())['pos']['lock_minutes']);
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'pos'), ['customer_prompt' => 'always', 'lock_minutes' => 7])->assertSessionHasErrors('lock_minutes');

        $this->cashier->forceFill(['pos_pin' => '4821'])->save();
        $this->actingAs($this->cashier)->postJson(route('pos.lock'))->assertOk();
        $page = $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="lockDlg"', false);
        $this->assertStringContainsString('if (true) show();', $page->getContent()); // التحديث لا يفتح القفل

        $this->postJson(route('pos.unlock'), ['secret' => '0000'])->assertUnprocessable()->assertJsonValidationErrors('secret');
        $this->postJson(route('pos.unlock'), ['secret' => 'password'])->assertUnprocessable(); // له رمز: كلمة المرور لا تفتح
        $this->postJson(route('pos.unlock'), ['secret' => '4821'])->assertOk();
        $this->assertStringContainsString('if (false) show();', $this->get(route('pos', ['register' => $this->register->id]))->getContent());

        // بلا رمز سري: كلمة المرور، ومحاولات كثيرة تُوقف
        $this->cashier->forceFill(['pos_pin' => null, 'password' => 'Secret#123'])->save();
        $this->postJson(route('pos.lock'))->assertOk();
        foreach (range(1, 5) as $i) {
            $this->postJson(route('pos.unlock'), ['secret' => 'wrong'.$i])->assertUnprocessable();
        }
        $this->assertStringContainsString('محاولات كثيرة', $this->postJson(route('pos.unlock'), ['secret' => 'Secret#123'])->assertUnprocessable()->json('errors.secret.0'));
        $this->travel(61)->seconds();
        $this->postJson(route('pos.unlock'), ['secret' => 'Secret#123'])->assertOk();
    }

    public function test_domains_page_tracks_ssl_and_redirects_platform_links(): void
    {
        config(['platform.domain_ip' => '203.0.113.10', 'platform.domain_cname' => null, 'platform.reserved_suffix' => 'platform.test']);
        StoreDomain::$resolver = fn ($d) => [['type' => 'A', 'ip' => '203.0.113.10']];
        $ssl = false;
        StoreDomain::$sslProbe = function () use (&$ssl) {
            return $ssl ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'لم تصدر الشهادة'];
        };
        $est = $this->owner->establishment;
        $est->forceFill(['addons' => null])->save();
        $store = OnlineStore::where('establishment_id', $est->id)->where('is_active', true)->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);

        $this->actingAs($this->owner)->put(route('manage.domain'), ['purpose' => 'store', 'custom_domain' => 'shop.mystore.test'])->assertSessionHas('status');
        $d = EstablishmentDomain::where('domain', 'shop.mystore.test')->firstOrFail();
        $this->assertNotNull($d->verified_at);
        $this->assertNull($d->ssl_ok_at);
        $this->assertSame('لم تصدر الشهادة', $d->ssl_error);
        $this->actingAs($this->owner)->get(route('domains.index'))->assertOk()->assertSee('data-domain-overview', false)
            ->assertSee('data-step="ssl"', false)->assertSee('الشهادة قيد الإصدار');

        $ssl = true;
        $this->actingAs($this->owner)->post(route('manage.domain.verify', $d))->assertSessionHas('status');
        $this->assertNotNull($d->fresh()->ssl_ok_at);
        $this->actingAs($this->owner)->get(route('domains.index'))->assertSee('مفعّل وآمن');

        // التحويل: صفحات المتجر على نطاق المنصة تُحوَّل إلى نطاقه، والطلبات POST لا
        $this->get('http://localhost/s/'.$store->slug)->assertOk();
        $this->actingAs($this->owner)->put(route('manage.domain.redirect', $d), ['redirect' => 1])->assertSessionHas('status');
        auth()->logout();
        $this->get('http://localhost/s/'.$store->slug.'/products?q=x')->assertStatus(301)->assertRedirect('https://shop.mystore.test/s/'.$store->slug.'/products?q=x');
        $this->actingAs($this->owner)->put(route('manage.domain.redirect', $d), ['redirect' => 0]);
        auth()->logout();
        $this->get('http://localhost/s/'.$store->slug)->assertOk();

        // النطاق الأساسي لا تحويل له، وغير المالك لا يغيّره
        $this->actingAs($this->cashier)->put(route('manage.domain.redirect', $d), ['redirect' => 1])->assertForbidden();
    }

    public function test_business_day_start_moves_after_midnight_sales_to_the_previous_day(): void
    {
        $this->actingAs($this->cashier)->put(route('sales-policies.update', 'day'), ['start' => 4])->assertForbidden();
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'day'), ['start' => 7])->assertSessionHasErrors('start');
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'day'), ['start' => 4])->assertSessionHasNoErrors();
        $est = $this->owner->establishment->fresh();
        $this->assertSame(4, BusinessDay::hour($est));
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()->assertSee('04:00');

        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'Asia/Riyadh'));
        $invoice = $this->sale();
        DB::table('invoices')->where('id', '!=', $invoice->id)->where('establishment_id', $est->id)->update(['issued_at' => '2026-11-01 12:00:00']);
        $invoice->forceFill(['issued_at' => CarbonImmutable::parse('2026-12-22 02:30', 'Asia/Riyadh')])->save();
        $branches = collect([$this->register->branch_id]);

        $count = function (int $hour, string $preset) use ($est, $branches) {
            [, $a, $b] = DashboardFigures::period($preset, null, null, $hour);

            return (new DashboardFigures($est->id, $branches, $hour))->kpi($a, $b)['count'];
        };
        $this->assertSame(1, $count(0, 'today'));
        $this->assertSame(0, $count(4, 'today'));
        $this->assertSame(1, $count(4, 'yesterday'));

        // التقارير بالفترة نفسها، والرسم يجمّع الفاتورة على يوم أمس
        $range = DateRange::fromRequest(Request::create('/', 'GET', ['from' => '2026-12-21', 'to' => '2026-12-21'])->setUserResolver(fn () => $this->owner));
        $this->assertSame(1, Invoice::whereKey($invoice->id)->whereBetween('issued_at', $range->between())->count());
        $series = app(SalesAnalytics::class)->series($est->id, $branches, CarbonImmutable::parse('2026-12-21'), CarbonImmutable::parse('2026-12-22'), hour: 4)->keyBy('key');
        $this->assertSame(1, $series['2026-12-21']['count']);
        $this->assertSame(0, $series['2026-12-22']['count']);
    }
}
