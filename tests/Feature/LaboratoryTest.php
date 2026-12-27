<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\InvoiceRequest;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\LabTestParam;
use App\Models\Role;
use App\Models\User;
use App\Services\Lab;
use App\Support\Permissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** المختبر ومركز الأشعة (TAS-2982): الدليل الجاهز، ودورة الفحص من الطلب والعينة إلى النتيجة والاعتماد والتسليم برابط آمن، والقيم المرجعية، والفاتورة */
class LaboratoryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->branch = (int) $this->owner->branchIds()->first();
        $this->actingAs($this->owner)->post(route('lab.catalog.starter'))->assertRedirect()->assertSessionHasNoErrors();
    }

    private function test(string $code): LabTest
    {
        return LabTest::where('establishment_id', $this->est->id)->where('code', $code)->firstOrFail();
    }

    private function order(array $codes, array $extra = []): LabOrder
    {
        $this->actingAs($this->owner)->post(route('lab.store'), $extra + [
            'branch_id' => $this->branch, 'patient_name' => 'نورة سعد', 'patient_phone' => '0551234567', 'patient_sex' => 'female',
            'patient_birth_date' => now()->subYears(30)->subDays(10)->toDateString(), 'source' => 'doctor', 'doctor_name' => 'خالد العمري', 'referrer' => 'عيادة الشفاء',
            'tests' => array_map(fn ($c) => $this->test($c)->id, $codes),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return LabOrder::latest('id')->firstOrFail();
    }

    private function userWith(array $actions): User
    {
        $role = Role::create(['establishment_id' => $this->est->id, 'name' => 'فني مختبر', 'permissions' => Permissions::compile($actions)]);
        $user = User::create(['establishment_id' => $this->est->id, 'name' => 'فني', 'email' => md5(microtime()).'@test.sa', 'role' => 'employee', 'role_id' => $role->id, 'password' => 'Pass@1234']);
        $user->branches()->attach(Branch::where('establishment_id', $this->est->id)->pluck('id'));

        return $user;
    }

    public function test_starter_catalog_adds_tests_with_reference_ranges_panels_and_service_items(): void
    {
        $cbc = $this->test('CBC');
        $this->assertSame('lab', $cbc->kind);
        $this->assertSame(5, $cbc->params()->count());
        $this->assertSame('service', $cbc->product->type);
        $this->assertSame('LAB-CBC', $cbc->product->sku);
        $this->assertEqualsCanonicalizing(['FBS', 'HBA1C', 'CREA'], $this->test('DIAB')->tests->pluck('code')->all());
        $this->assertStringContainsString('الانطباع', $this->test('CXR')->template);

        // التكرار لا يضيف شيئًا
        $before = LabTest::count();
        $this->actingAs($this->owner)->post(route('lab.catalog.starter'))->assertSessionHas('status', 'الدليل الجاهز مضاف مسبقًا.');
        $this->assertSame($before, LabTest::count());

        $this->actingAs($this->owner)->get(route('lab.catalog.index'))->assertOk()->assertSee('صورة الدم الكاملة')->assertSee('الفحص الشامل');
        $this->actingAs($this->owner)->get(route('lab.catalog.show', $cbc))->assertOk()->assertSee('الهيموغلوبين (HGB)');
    }

    public function test_reference_range_picks_sex_and_age_and_flags_abnormal(): void
    {
        $hgb = LabTestParam::where('lab_test_id', $this->test('CBC')->id)->where('name', 'like', '%HGB%')->sole();
        $this->assertSame([13.5, 17.5], [Lab::rangeFor($hgb, 'male', 40)['low'], Lab::rangeFor($hgb, 'male', 40)['high']]);
        $this->assertSame(12.0, (float) Lab::rangeFor($hgb, 'female', 40)['low']);
        $this->assertSame(11.0, (float) Lab::rangeFor($hgb, 'male', 10)['low']); // الطفل: المدى العام للأطفال
        $this->assertNull(Lab::rangeFor($hgb, null, null)); // بلا جنس ولا عمر لا مدى مناسب

        $this->assertSame('H', Lab::flag('130', 70, 100, null));
        $this->assertSame('L', Lab::flag('٦٥', 70, 100, null)); // أرقام عربية
        $this->assertNull(Lab::flag('85', 70, 100, null));
        $this->assertSame('A', Lab::flag('إيجابي', null, null, 'سلبي'));
        $this->assertNull(Lab::flag('سلبي', null, null, 'سلبي'));
        $this->assertSame('H', Lab::flag('>200', null, 150, null));

        // تعديل المعايير من صفحتها
        $crp = $this->test('CRP');
        $this->actingAs($this->owner)->put(route('lab.catalog.params', $crp), ['params' => [
            ['id' => $crp->params->first()->id, 'name' => 'CRP', 'unit' => 'mg/L', 'ranges' => [['high' => '10'], ['sex' => 'female', 'age_min' => '18', 'high' => '8']]],
            ['name' => 'ESR', 'unit' => 'mm/hr', 'ranges' => [['low' => '0', 'high' => '20']]],
            ['name' => ''],
        ]])->assertSessionHasNoErrors();
        $params = $crp->fresh()->params;
        $this->assertSame(['CRP', 'ESR'], $params->pluck('name')->all());
        $this->assertSame(8.0, (float) Lab::rangeFor($params[0], 'female', 30)['high']);
        $this->assertSame(10.0, (float) Lab::rangeFor($params[0], 'male', 30)['high']);
    }

    public function test_full_cycle_from_order_and_sample_to_approved_result_delivered_by_secure_link(): void
    {
        $order = $this->order(['DIAB', 'CXR']);
        $this->assertSame('ordered', $order->status);
        $this->assertSame(300.0, (float) $order->total); // الباقة 150 + الأشعة 150
        $items = $order->items->keyBy('code');
        $this->assertSame(['FBS', 'HBA1C', 'CREA', 'CXR'], $order->items->pluck('code')->all());
        // أنبوب لكل نوع عينة: السكر والكرياتينين مصل في أنبوب واحد، والتراكمي دم كامل، والأشعة رقم مستقل
        $this->assertSame($items['FBS']->barcode, $items['CREA']->barcode);
        $this->assertNotSame($items['FBS']->barcode, $items['HBA1C']->barcode);
        $this->assertSame('in_lab', $items['CXR']->status);
        $this->assertSame(0.0, (float) $items['FBS']->price);
        $this->actingAs($this->owner)->get(route('lab.orders.label', $order))->assertOk()->assertSee($items['FBS']->barcode);
        $this->actingAs($this->owner)->get(route('lab.index'))->assertOk()->assertSee($order->number);

        // لا نتيجة قبل استلام العينة
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['FBS']]), ['values' => []])->assertSessionHasErrors('item');

        // مسح الباركود: سُحبت ثم في المختبر، والطلب يتبع أبطأ بنوده
        $this->actingAs($this->owner)->post(route('lab.scan'), ['barcode' => strtolower($items['FBS']->barcode)])->assertRedirect(route('lab.orders.show', $order));
        $this->assertSame('collected', $items['FBS']->fresh()->status);
        $this->assertSame('ordered', $order->fresh()->status); // التراكمي لم يُسحب
        $this->actingAs($this->owner)->post(route('lab.orders.advance', $order), ['to' => 'collected'])->assertSessionHasNoErrors();
        $this->assertSame('collected', $order->fresh()->status);
        $this->actingAs($this->owner)->post(route('lab.scan'), ['barcode' => $items['FBS']->barcode]);
        $this->assertSame('in_lab', $items['CREA']->fresh()->status);
        $this->actingAs($this->owner)->post(route('lab.orders.advance', $order), ['to' => 'in_lab'])->assertSessionHasNoErrors();
        $this->assertSame('in_lab', $order->fresh()->status);
        $this->actingAs($this->owner)->post(route('lab.scan'), ['barcode' => 'LAB999999-1'])->assertSessionHasErrors('barcode');

        // النتائج بالمدى المرجعي للمريضة (أنثى، 30 سنة)
        $fbs = LabTestParam::where('lab_test_id', $this->test('FBS')->id)->sole();
        $crea = LabTestParam::where('lab_test_id', $this->test('CREA')->id)->orderBy('sort')->get();
        $a1c = LabTestParam::where('lab_test_id', $this->test('HBA1C')->id)->sole();
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['FBS']]), ['values' => [$fbs->id => '130'], 'ready' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['CREA']]), ['values' => [$crea[0]->id => '1.2'], 'ready' => 1])->assertSessionHasErrors('values'); // ناقص
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['CREA']]), ['values' => [$crea[0]->id => '1.2', $crea[1]->id => '30'], 'ready' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['HBA1C']]), ['values' => [$a1c->id => '5.1'], 'ready' => 0])->assertSessionHasNoErrors();
        $this->assertSame('in_lab', $items['HBA1C']->fresh()->status); // مسودة
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['HBA1C']]), ['values' => [$a1c->id => '5.1'], 'ready' => 1]);

        $r = $items['FBS']->fresh()->results->first();
        $this->assertSame(['130', 'H', 70.0, 100.0], [$r->value, $r->flag, $r->low, $r->high]);
        $creaRes = $items['CREA']->fresh()->results->first();
        $this->assertSame(['H', 1.1], [$creaRes->flag, $creaRes->high]); // مدى النساء 0.6–1.1
        $this->assertNull($items['HBA1C']->fresh()->results->first()->flag);

        // الأشعة: التقرير مطلوب، والمرفقات ورابط PACS
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['CXR']]), ['report' => '', 'ready' => 1])->assertSessionHasErrors('report');
        $this->actingAs($this->owner)->post(route('lab.orders.items.upload', [$order, $items['CXR']]), ['files' => [UploadedFile::fake()->image('chest.jpg')]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['CXR']]), [
            'report' => "النتائج: الرئتان صافيتان.\nالانطباع: طبيعي.", 'pacs_url' => 'https://pacs.example.com/study/1', 'ready' => 1])->assertSessionHasNoErrors();
        $this->assertSame('ready', $order->fresh()->status);
        $this->actingAs($this->owner)->get(route('lab.orders.items.file', [$order, $items['CXR'], 0]))->assertOk();

        // الاعتماد يحتاج صلاحية lab.approve
        $tech = $this->userWith(['lab.view', 'lab.edit', 'lab.create']);
        $this->actingAs($tech)->get(route('lab.orders.show', $order))->assertOk()->assertDontSee('اعتماد النتيجة');
        $this->actingAs($tech)->post(route('lab.orders.items.approve', [$order, $items['FBS']]))->assertForbidden();
        $this->actingAs($this->owner)->get(route('lab.orders.show', $order))->assertOk()->assertSee('اعتماد النتيجة');

        // التسليم قبل اعتماد الكل مرفوض
        $this->actingAs($this->owner)->post(route('lab.orders.deliver', $order))->assertSessionHasErrors('order');
        foreach ($order->items as $item) {
            $this->actingAs($this->owner)->post(route('lab.orders.items.approve', [$order, $item]))->assertSessionHasNoErrors();
        }
        $order->refresh();
        $this->assertSame('approved', $order->status);
        $this->assertNotNull($order->approved_at);
        // المعتمد لا يُعدّل، وإلغاء الاعتماد يعيده قابلًا للتعديل
        $this->actingAs($this->owner)->put(route('lab.orders.items.result', [$order, $items['FBS']]), ['values' => [$fbs->id => '90'], 'ready' => 1])->assertSessionHasErrors('item');
        $this->actingAs($this->owner)->post(route('lab.orders.items.reopen', [$order, $items['FBS']]))->assertSessionHasNoErrors();
        $this->assertSame('ready', $order->fresh()->status);
        $this->actingAs($this->owner)->post(route('lab.orders.items.approve', [$order, $items['FBS']]));

        // التقرير
        $this->actingAs($this->owner)->get(route('lab.orders.print', $order))->assertOk()->assertSee('نورة سعد')->assertSee('سكر الدم الصائم')->assertSee('70 – 100');
        $pdf = $this->actingAs($this->owner)->get(route('lab.orders.pdf', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame(1, preg_match_all('/\/Type \/Page\b/', $pdf->getContent())); // صفحة واحدة (قاعدة @page للمتصفح فقط)

        $this->actingAs($this->owner)->post(route('lab.orders.deliver', $order), ['sms' => 1])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertStringContainsString('/lr/'.$order->token, Lab::text($order));
        $this->assertStringContainsString('wa.me/966551234567', Lab::whatsappUrl($order));
        // إلغاء الاعتماد بعد التسليم مرفوض
        $this->actingAs($this->owner)->post(route('lab.orders.items.reopen', [$order, $items['FBS']]))->assertSessionHasErrors('item');

        // صفحة المريض: آخر 4 أرقام من الجوال أولًا
        auth()->logout();
        $url = route('lab-result.show', $order->token);
        $this->get($url)->assertOk()->assertSee('آخر 4 أرقام')->assertDontSee('سكر الدم الصائم')
            ->assertDontSee('data-made-with-lfeen', false); // صفحة طبية بلا شريط «أنشئ متجرك» (BUG-4573)
        $this->get(route('lab-result.pdf', $order->token))->assertForbidden();
        $this->from($url)->post(route('lab-result.unlock', $order->token), ['digits' => '1111'])->assertRedirect($url)->assertSessionHasErrors('digits');
        $this->post(route('lab-result.unlock', $order->token), ['digits' => '٤٥٦٧'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('سكر الدم الصائم')->assertSee('مرتفع')->assertSee('الرئتان صافيتان');
        $this->get(route('lab-result.pdf', $order->token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('lab-result.file', [$order->token, $items['CXR']->id, 0]))->assertOk();
        $this->assertNotNull($order->fresh()->viewed_at);
        $this->get(route('lab-result.show', str_repeat('a', 43)))->assertNotFound();
    }

    public function test_patient_links_use_the_med_portal_host_and_result_page_has_no_store_ribbon(): void
    {
        config(['app.url' => 'https://pos.lfeen.com', 'brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'med' => 'med.lfeen.com']]);
        $order = $this->order(['FBS']);

        // رابط النتيجة على نطاق البوابة حتى إن أُنشئ من pos أو مهمة خلفية (BUG-4573)
        $this->assertStringStartsWith('https://med.lfeen.com/lr/'.$order->token, Lab::resultUrl($order));
        $this->assertStringContainsString('https://med.lfeen.com/lr/', Lab::text($order));

        // الروابط العامة المنشأة من البوابة الطبية (رابط السند) على نطاقها، ومن pos تبقى على pos
        app()->instance('request', \Illuminate\Http\Request::create('https://med.lfeen.com/lab'));
        $this->assertStringStartsWith('https://med.lfeen.com/v/', \App\Support\StoreDomain::route('vouchers.public', str_repeat('a', 40), true, $this->est));
        app()->instance('request', \Illuminate\Http\Request::create('https://pos.lfeen.com/invoices'));
        $this->assertStringStartsWith('https://pos.lfeen.com/v/', \App\Support\StoreDomain::route('vouchers.public', str_repeat('a', 40), true, $this->est));
    }

    public function test_invoice_request_bills_panel_at_its_price_and_single_tests(): void
    {
        $order = $this->order(['DIAB', 'CBC']);
        $register = CashRegister::where('branch_id', $this->branch)->where('is_active', true)->firstOrFail();
        $this->actingAs($this->owner)->post(route('lab.orders.invoice', $order), ['cash_register_id' => $register->id])->assertSessionHasNoErrors();
        $req = InvoiceRequest::findOrFail($order->fresh()->invoice_request_id);
        $lines = collect($req->items)->map(fn ($i) => [(int) $i['product_id'], (float) $i['price']])->all();
        $this->assertSame([[$this->test('DIAB')->product_id, 150.0], [$this->test('CBC')->product_id, 60.0]], $lines);
        $this->assertSame($order->party_id, $req->party_id);
        // لا يتكرر
        $this->actingAs($this->owner)->post(route('lab.orders.invoice', $order), ['cash_register_id' => $register->id])->assertSessionHasErrors('order');
    }

    public function test_orders_are_scoped_to_the_establishment_and_walk_in_needs_no_doctor(): void
    {
        $this->actingAs($this->owner)->post(route('lab.store'), ['branch_id' => $this->branch, 'patient_name' => 'س', 'source' => 'doctor', 'tests' => [$this->test('CBC')->id]])
            ->assertSessionHasErrors('doctor_name');
        $this->actingAs($this->owner)->post(route('lab.store'), ['branch_id' => $this->branch, 'patient_name' => 'س', 'source' => 'walk_in', 'tests' => []])
            ->assertSessionHasErrors('tests');
        $order = $this->order(['CBC'], ['source' => 'walk_in', 'doctor_name' => null, 'patient_phone' => null]);
        $this->assertNull($order->doctor_name);
        // بلا جوال يفتح الرابط بعد الاعتماد مباشرة، وقبل الاعتماد لا رابط
        $this->get(route('lab-result.show', $order->token))->assertNotFound();

        $other = User::where('establishment_id', '!=', $this->est->id)->where('role', 'owner')->first();
        if ($other) {
            $this->assertNotSame(200, $this->actingAs($other)->get(route('lab.orders.show', $order))->status());
        }
        $this->actingAs($this->owner)->post(route('lab.orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(['cancelled'], $order->items()->pluck('status')->unique()->values()->all());
    }
}
