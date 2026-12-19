<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\CustomerMeasurement;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\Party;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkOrder;
use App\Platform\StoreProvisioner;
use App\Support\Tailoring;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** محلات الخياطة: مقاسات العميل، وأمر التفصيل بالمقاس والتفصيلات والقماش والبروفة، والعربون، والطباعة، والتجهيز لنشاط الخياطة */
class TailoringTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $customer;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'سالم الخياط', 'phone' => '0551112233', 'is_customer' => true]);
    }

    /** خريطة JSON: المفاتيح والقيم بلا اعتبار للترتيب (MySQL يرتّب مفاتيح JSON)، والأرقام بقيمتها */
    private function assertSameMap(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        $this->assertEquals($expected, $actual);
    }

    /** مشغل خياطة في فرع الصندوق يشغّل الدعم */
    private function workroom(): Location
    {
        return Location::create(['branch_id' => $this->register->branch_id, 'type' => 'service_center', 'service_kind' => 'tailoring', 'code' => 'TLX', 'name' => 'المشغل', 'is_sellable' => false]);
    }

    private function thobeOrder(array $extra = []): WorkOrder
    {
        $this->actingAs($this->owner)->post(route('work-orders.store'), array_replace([
            'branch_id' => $this->register->branch_id, 'kind' => 'tailoring', 'party_id' => $this->customer->id,
            'item' => 'ثوبان شتويان', 'problem' => 'ثوبان بقماش ياباني', 'promised_on' => now()->addDays(7)->toDateString(),
            'intake' => [
                'pieces' => 2, 'fitting_on' => now()->addDays(3)->toDateString(), 'save_measure' => 1,
                'measure' => ['template' => 'thobe', 'person' => 'الابن فهد', 'notes' => 'قصة واسعة', 'values' => ['الطول' => '١٤٨٫٥', 'الكتف' => '46', 'الرقبة' => '', 'مقاس غريب' => 'abc']],
                'style' => ['الياقة' => 'سعودي', 'الكبك' => 'كبك كفلينك', 'ليس من القالب' => 'x'],
                'style_notes' => 'تطريز الاسم على الكبك',
                'fabric' => ['source' => 'shop', 'text' => 'ياباني أبيض', 'meters' => '7.5'],
                // حقول الأنواع الأخرى لا تُحفظ لأمر التفصيل
                'odometer' => 1000, 'condition' => 'لا شيء',
            ],
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        return WorkOrder::latest('id')->firstOrFail();
    }

    public function test_tailoring_is_off_until_the_store_has_a_workroom_or_the_activity(): void
    {
        $est = $this->owner->establishment;
        $this->assertFalse(Tailoring::on($est));
        $this->actingAs($this->owner)->get(route('work-orders.index'))->assertOk()->assertDontSee('value="tailoring"', false)->assertDontSee('قوالب القطع');
        $this->get(route('parties.show', $this->customer))->assertOk()->assertDontSee('data-tab="measurements"', false);

        $this->workroom();
        $this->assertTrue(Tailoring::on($est->fresh()));
        $this->get(route('work-orders.index'))->assertOk()->assertSee('value="tailoring"', false)->assertSee('قوالب القطع')->assertSee('data-tailor', false);
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('data-tab="measurements"', false);

        // بلا إضافة الورشة لا يعمل
        $est->update(['addons' => ['promotions']]);
        $this->assertFalse(Tailoring::on($est->fresh()));
    }

    public function test_tailoring_order_keeps_a_snapshot_of_the_measure_and_saves_it_to_the_customer(): void
    {
        $this->workroom();
        $wo = $this->thobeOrder();
        $in = $wo->intake;
        $this->assertSame('tailoring', $wo->kind);
        $this->assertSame(2, $in['pieces']);
        // الأرقام العربية تُقرأ، والفارغ وغير الرقمي يُحذفان
        $this->assertSameMap(['الطول' => 148.5, 'الكتف' => 46], $in['measure']['values']);
        $this->assertSame(['ثوب رجالي', 'الابن فهد', 'قصة واسعة'], [$in['measure']['title'], $in['measure']['person'], $in['measure']['notes']]);
        $this->assertSameMap(['الياقة' => 'سعودي', 'الكبك' => 'كبك كفلينك'], $in['style']);
        $this->assertSameMap(['source' => 'shop', 'text' => 'ياباني أبيض', 'meters' => 7.5], $in['fabric']);
        $this->assertArrayNotHasKey('odometer', $in);
        $this->assertArrayNotHasKey('condition', $in);

        // حُفظ المقاس في ملف العميل وربط بالأمر
        $m = CustomerMeasurement::where('party_id', $this->customer->id)->sole();
        $this->assertSame([$m->id, 'thobe', 'الابن فهد'], [$in['measure']['id'], $m->template, $m->person]);

        // تعديل المقاس من الأمر يحدّث المقاس نفسه، ونسخة الأمر لا تتغير بتعديل الملف لاحقًا
        $this->put(route('work-orders.update', $wo), ['intake_form' => 1, 'intake' => ['pieces' => 2, 'save_measure' => 1,
            'measure' => ['id' => $m->id, 'template' => 'thobe', 'person' => 'الابن فهد', 'values' => ['الطول' => '150', 'الكتف' => '46']], 'style' => ['الكبك' => 'كبك كفلينك'], 'fabric' => ['source' => 'shop', 'text' => 'ياباني أبيض'], 'fitting_on' => now()->addDays(3)->toDateString()]])->assertSessionHasNoErrors();
        $this->assertSame(1, CustomerMeasurement::where('party_id', $this->customer->id)->count());
        $this->assertEquals(150, $m->fresh()->measures['الطول']);
        $this->put(route('work-orders.measurements.update', $m), ['template' => 'thobe', 'measures' => ['الطول' => '155']])->assertSessionHasNoErrors();
        $this->assertEquals(150, $wo->fresh()->intake['measure']['values']['الطول']);

        // الصفحة والإيصال وبطاقة الخياط
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('أمر التفصيل')->assertSee('كبك كفلينك')->assertSee('بطاقة الخياط');
        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee('إيصال أمر تفصيل')->assertSee('ياباني أبيض')->assertSee('موعد البروفة');
        $this->get(route('work-orders.tailor', $wo))->assertOk()->assertSee('بطاقة الخياط')->assertSee('150')->assertSee('كبك كفلينك')->assertDontSee('0551112233');

        // أمر التفصيل يصير جاهزًا بلا تقرير فني
        $this->post(route('work-orders.status', $wo), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->post(route('work-orders.status', $wo), ['status' => 'ready'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $wo->fresh()->status);
    }

    public function test_display_follows_the_template_order(): void
    {
        $this->assertSame(['الطول', 'الكتف', 'الحوض', 'غير معروف'], array_keys(Tailoring::ordered(['غير معروف' => 1, 'الحوض' => 2, 'الكتف' => 3, 'الطول' => 4], 'thobe', null)));
        $this->assertSame(['الياقة', 'الأزرار'], array_keys(Tailoring::ordered(['الأزرار' => 'مخفية', 'الياقة' => 'سعودي'], 'thobe', null, 'styles')));
    }

    public function test_order_without_saving_keeps_the_customer_file_untouched_and_other_kinds_have_no_tailor_card(): void
    {
        $this->workroom();
        $wo = $this->thobeOrder(['intake' => ['measure' => ['template' => 'thobe', 'values' => ['الطول' => '140']]]]);
        $this->assertSame(0, CustomerMeasurement::count());
        $this->assertEquals(['الطول' => 140], $wo->intake['measure']['values']);

        $this->post(route('work-orders.store'), ['branch_id' => $this->register->branch_id, 'kind' => 'device', 'item' => 'جوال', 'problem' => 'الشاشة', 'customer_name' => 'أحمد'])->assertSessionHasNoErrors();
        $device = WorkOrder::latest('id')->first();
        $this->get(route('work-orders.tailor', $device))->assertNotFound();
    }

    public function test_customer_measurements_crud_and_json_for_the_order_form(): void
    {
        $this->workroom();
        $this->actingAs($this->owner)->post(route('work-orders.measurements.store', $this->customer), ['template' => 'abaya', 'person' => 'أم سالم', 'measures' => ['الطول' => '', 'الكتف' => '']])
            ->assertSessionHasErrors('measures');
        $this->post(route('work-orders.measurements.store', $this->customer), ['template' => 'nope', 'measures' => ['الطول' => '140']])->assertSessionHasErrors('template');
        $this->post(route('work-orders.measurements.store', $this->customer), ['template' => 'abaya', 'person' => 'أم سالم', 'measures' => ['الطول' => '140', 'الكتف' => '38.3']])
            ->assertSessionHasNoErrors();
        $m = CustomerMeasurement::sole();
        $this->assertSameMap(['الطول' => 140, 'الكتف' => 38.5], $m->measures); // لأقرب نصف سنتيمتر
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('أم سالم')->assertSee('38.5');
        $this->getJson(route('work-orders.measurements', $this->customer))->assertOk()->assertJsonPath('0.title', 'أم سالم — عباية')->assertJsonPath('0.measures.الطول', 140);

        // منشأة أخرى لا ترى المقاس ولا تعدّله
        $est = Establishment::create(['name' => 'منشأة أخرى']);
        $other = Party::create(['establishment_id' => $est->id, 'name' => 'غريب', 'is_customer' => true]);
        $this->getJson(route('work-orders.measurements', $other))->assertNotFound();

        $this->delete(route('work-orders.measurements.destroy', $m))->assertSessionHasNoErrors();
        $this->assertSame(0, CustomerMeasurement::count());
    }

    public function test_merchant_edits_piece_templates_and_old_values_survive(): void
    {
        $this->workroom();
        $this->actingAs($this->owner)->put(route('work-orders.tailoring.templates'), ['templates' => [
            ['key' => 'thobe', 'label' => 'ثوب', 'fields' => "الطول\nالكتف\nالطول", 'styles' => "الياقة: سعودي، قطري\nبلا خيارات"],
            ['label' => 'ثوب أطفال', 'fields' => "الطول\nالصدر", 'styles' => ''],
            ['label' => '', 'fields' => 'ناقص', 'styles' => ''],
        ]])->assertSessionHasNoErrors();
        $t = Tailoring::templates($this->owner->establishment->fresh());
        $this->assertSame(['thobe', 't2'], array_keys($t));
        $this->assertSame(['الطول', 'الكتف'], $t['thobe']['fields']);
        $this->assertSame(['الياقة' => ['سعودي', 'قطري']], $t['thobe']['styles']);

        // مقاس محفوظ بحقل لم يعد في القالب يبقى كما هو
        $wo = $this->thobeOrder();
        $this->assertArrayHasKey('الطول', $wo->intake['measure']['values']);
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('ثوب أطفال');

        $this->put(route('work-orders.tailoring.templates'), ['templates' => [['label' => '', 'fields' => '']]])->assertSessionHasErrors('templates');
        $this->put(route('work-orders.tailoring.templates'), ['restore' => 1])->assertSessionHasNoErrors();
        $this->assertSame(Tailoring::TEMPLATES, Tailoring::templates($this->owner->establishment->fresh()));
    }

    public function test_deposit_on_a_tailoring_order_returns_to_the_order(): void
    {
        $this->workroom();
        $wo = $this->thobeOrder();
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('dlg-wo-deposit', false);
        $this->post(route('deposits.store'), ['party_id' => $this->customer->id, 'work_order_id' => $wo->id, 'amount' => 120, 'purpose' => 'أمر تفصيل',
            'cash_register_id' => $this->register->id, 'method' => 'cash', 'taxable' => 0])->assertSessionHasNoErrors()->assertRedirect(route('work-orders.show', $wo));
        $d = CustomerDeposit::sole();
        $this->assertSame($wo->id, $d->work_order_id);
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee($d->number)->assertSee('120.00');
        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee('العربون');

        // عربون على أمر عميل آخر يُرفض
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'آخر', 'is_customer' => true]);
        $this->post(route('deposits.store'), ['party_id' => $other->id, 'work_order_id' => $wo->id, 'amount' => 10,
            'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('work_order_id');
    }

    public function test_signup_as_tailoring_shop_turns_it_on(): void
    {
        $plan = Plan::create(['code' => 'tl', 'name' => 'خطة', 'price_monthly' => 49, 'price_yearly' => 490, 'max_branches' => 1, 'max_users' => 3, 'max_registers' => 1, 'sort' => 9]);
        $owner = app(StoreProvisioner::class)->create(['store_name' => 'مشغل الأناقة', 'owner_name' => 'خالد', 'email' => 'tailor@example.test', 'password' => 'Secret123',
            'business_mode' => 'retail', 'business_kind' => 'tailoring'], $plan);
        $est = $owner->establishment;
        $this->assertContains('workshop', $est->addons);
        $this->assertContains('deposits', $est->addons);
        $this->assertSame('tailoring', WorkOrder::defaultKind($est));
        $this->assertTrue(Location::where('type', 'service_center')->where('service_kind', 'tailoring')->whereHas('branch', fn ($b) => $b->where('establishment_id', $est->id))->exists());
    }
}
