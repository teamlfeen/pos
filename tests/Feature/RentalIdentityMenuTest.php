<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\RentalContract;
use App\Models\RentalItem;
use App\Models\RentalRequest;
use App\Models\User;
use App\Services\RentalIdentity;
use App\Services\Rentals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * TAS-3005: حقول هوية المستأجر يحددها التاجر (مخفي، اختياري، مطلوب، وحقول خاصة) وتُحفظ في ملف العميل ونسختها في العقد،
 * وخدمات التجهيز برسومها في الفاتورة، ومنيو التأجير الإلكتروني الذي يصل طلبه إلى نقطة التأجير.
 */
class RentalIdentityMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'سالم العتيبي', 'phone' => '0551112222']);
        $this->actingAs($this->owner);
        $this->post(route('rentals.items.store'), ['name' => 'مولد كهرباء', 'tracking' => 'quantity', 'quantity' => 3, 'rate_day' => 200, 'deposit' => 100])->assertSessionHasNoErrors();
    }

    private function item(): RentalItem
    {
        return RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', 'مولد كهرباء')->firstOrFail();
    }

    private function when(Carbon $at): string
    {
        return $at->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    }

    private function cart(array $extra = []): array
    {
        $from = now()->addDays(2)->startOfHour();

        return $extra + ['party_id' => $this->party->id, 'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()),
            'lines' => [['item_id' => $this->item()->id, 'quantity' => 1]]];
    }

    private function identitySettings(): void
    {
        $this->put(route('rentals.settings.identity'), [
            'modes' => ['id_type' => 'required', 'national_id' => 'required', 'id_version' => 'optional', 'id_expiry' => 'required', 'address' => 'hidden'],
            'custom' => [['label' => 'جهة العمل', 'label_en' => 'Employer', 'type' => 'text', 'mode' => 'required'], ['label' => 'المدينة', 'type' => 'select', 'mode' => 'optional', 'options' => 'الرياض، جدة']],
        ])->assertSessionHasNoErrors();
    }

    public function test_merchant_defines_identity_fields_and_other_settings_stay(): void
    {
        $this->put(route('rentals.settings'), ['grace_hours' => 2, 'late_multiplier' => 1.5, 'terms' => "بند أول\nبند ثان"])->assertSessionHasNoErrors();
        $this->identitySettings();
        $est = $this->owner->establishment->fresh();
        $fields = collect(RentalIdentity::fields($est))->keyBy('key');
        $this->assertSame(['required', 'required', 'optional', 'hidden'], [$fields['id_type']['mode'], $fields['national_id']['mode'], $fields['id_version']['mode'], $fields['address']['mode']]);
        $custom = $fields->where('builtin', false)->values();
        $this->assertSame(['جهة العمل', 'المدينة'], $custom->pluck('label')->all());
        $this->assertSame(['الرياض', 'جدة'], $custom[1]['options']);
        $this->assertMatchesRegularExpression('/^c[a-z0-9]{6}$/', $custom[0]['key']);
        // حفظ إعدادات التأخير بعدها لا يمسح الحقول، والعكس
        $this->put(route('rentals.settings'), ['grace_hours' => 3, 'late_multiplier' => 1])->assertSessionHasNoErrors();
        $est->refresh();
        $this->assertSame(3.0, (float) Rentals::settings($est)['grace_hours']);
        $this->assertCount(2, RentalIdentity::settings($est)['custom']);
        // الاختيار بلا خيارات مرفوض
        $this->put(route('rentals.settings.identity'), ['custom' => [['label' => 'الفئة', 'type' => 'select', 'mode' => 'optional']]])->assertSessionHasErrors('identity_custom');
        $this->get(route('rentals.items'))->assertOk()->assertSee('جهة العمل')->assertSee(__('بيانات هوية المستأجر في العقد'));
    }

    public function test_required_identity_blocks_the_contract_then_is_saved_to_the_customer_and_printed(): void
    {
        $this->identitySettings();
        $employer = collect(RentalIdentity::fields($this->owner->establishment->fresh()))->firstWhere('label', 'جهة العمل')['key'];
        $total = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart())->assertOk()->json('total');
        $pay = ['mode' => 'invoice', 'payments' => [['method' => 'credit', 'amount' => $total]]];

        // المطلوب ناقص: لا عقد
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart($pay + ['identity' => ['national_id' => '1012345678']]))
            ->assertStatus(422)->assertJsonValidationErrors(['identity.id_type', 'identity.id_expiry', 'identity.'.$employer]);
        // هوية منتهية، ورقم بصيغة خاطئة
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart($pay + ['identity' => ['id_type' => 'هوية وطنية', 'national_id' => '12-34', 'id_expiry' => now()->subDay()->toDateString(), $employer => 'أرامكو']]))
            ->assertStatus(422)->assertJsonValidationErrors(['identity.national_id', 'identity.id_expiry']);
        $this->assertSame(0, RentalContract::count());

        $expiry = now()->addYears(2)->toDateString();
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart($pay + ['identity' => [
            'id_type' => 'هوية وطنية', 'national_id' => '1012345678', 'id_version' => '3', 'id_expiry' => $expiry, $employer => 'أرامكو', 'address' => 'مخفي لا يُحفظ',
        ]]))->assertOk();
        $c = RentalContract::latest('id')->firstOrFail();
        $this->party->refresh();
        // الملف: رقم الهوية في عموده، والباقي في identity (الخيار المترجم بقيمته العربية، والمخفي لا يُحفظ)
        $this->assertSame('1012345678', $this->party->national_id);
        $this->assertEquals(['id_type' => 'هوية وطنية', 'id_version' => '3', 'id_expiry' => $expiry, $employer => 'أرامكو'], $this->party->identity);
        $this->assertSame(['id_type', 'national_id', 'id_version', 'id_expiry', $employer], array_column($c->identity, 'key'));
        $this->assertSame('رقم الهوية أو الإقامة', $c->identity[1]['label']);
        $this->get(route('rentals.print', $c))->assertOk()->assertSee('1012345678')->assertSee('جهة العمل')->assertSee('أرامكو')->assertSee('هوية وطنية');
        $this->get(route('rentals.show', $c))->assertOk()->assertSee('1012345678');
        $this->get(route('parties.show', $this->party))->assertOk()->assertSee('أرامكو');

        // العقد التالي للعميل نفسه: المحفوظ يكفي بلا إعادة إدخال، والنافذة تملؤه
        $this->getJson(route('rentals.party-identity', ['party' => $this->party->id]))->assertOk()->assertJsonPath('values.national_id', '1012345678');
        $total = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart())->json('total');
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['mode' => 'invoice', 'payments' => [['method' => 'credit', 'amount' => $total]]]))->assertOk();
        $this->assertSame(2, RentalContract::count());
        $this->assertSame('أرامكو', collect(RentalContract::latest('id')->first()->identity)->firstWhere('key', $employer)['value']);
    }

    public function test_setup_services_are_priced_from_settings_and_invoiced(): void
    {
        $this->put(route('rentals.settings.menu'), ['on' => 1, 'pickup' => 1, 'delivery' => 1, 'delivery_fee' => 50, 'lead_hours' => 2, 'ask_identity' => 1,
            'services' => [['name' => 'تركيب وتشغيل', 'name_en' => 'Installation', 'price' => 150], ['name' => 'إعداد الموقع', 'price' => 80], ['name' => '', 'price' => 10]]])->assertSessionHasNoErrors();
        $svc = Rentals::services($this->owner->establishment->fresh());
        $this->assertSame(['تركيب وتشغيل', 'إعداد الموقع'], array_column($svc, 'name'));
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->cart(['services' => [$svc[0]['key'], 'bogus']]))->assertOk()->json();
        $this->assertEquals(150, $pv['setup']);
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->cart(['services' => [$svc[0]['key']], 'mode' => 'invoice', 'pickup_now' => 1, 'method' => 'cash', 'payments' => [['method' => 'credit', 'amount' => $pv['total']]]]))->assertOk(); // تُسلَّم الآن فتصدر الفاتورة
        $c = RentalContract::latest('id')->firstOrFail();
        $this->assertSame([150.0, 'تركيب وتشغيل'], [(float) $c->setup_fee, $c->services[0]['name']]);
        $invoice = Invoice::with('items')->findOrFail($c->rent_invoice_id);
        $this->assertEqualsWithDelta($pv['total'], (float) $invoice->total, 0.01);
        $this->assertTrue($invoice->items->contains(fn ($i) => \App\Models\Product::withTemplates()->find($i->product_id)?->sku === 'RENT-SETUP'));
        $this->get(route('rentals.print', $c))->assertOk()->assertSee('خدمات التجهيز')->assertSee('تركيب وتشغيل');
    }

    public function test_rental_menu_order_reaches_the_rental_point_and_becomes_a_contract(): void
    {
        $this->identitySettings();
        $this->put(route('rentals.settings.menu'), ['on' => 1, 'pickup' => 1, 'delivery' => 1, 'delivery_fee' => 50, 'lead_hours' => 2, 'ask_identity' => 1,
            'services' => [['name' => 'تركيب وتشغيل', 'price' => 150]]])->assertSessionHasNoErrors();
        $est = $this->owner->establishment->fresh();
        $employer = collect(RentalIdentity::fields($est))->firstWhere('label', 'جهة العمل')['key'];
        $svc = Rentals::services($est)[0]['key'];
        $branch = Branch::findOrFail($this->register->branch_id);
        $token = $branch->menu_token ?: tap($branch)->renewMenuToken()->menu_token;
        auth()->logout();

        $this->withHeader('Accept-Language', 'ar')->get(route('rental.menu', $token))->assertOk()->assertSee('مولد كهرباء')->assertSee('تركيب وتشغيل')->assertSee('جهة العمل');
        $from = now()->addDays(3)->startOfHour();
        $body = ['starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDays(2)), 'fulfilment' => 'delivery',
            'items' => [['item_id' => $this->item()->id, 'quantity' => 2]], 'services' => [$svc]];
        $q = $this->postJson(route('rental.menu.quote', $token), $body)->assertOk()->json();
        $this->assertSame([800.0, 50.0, 150.0, 1000.0], [(float) $q['rent'], (float) $q['delivery'], (float) $q['setup'], (float) $q['total']]);
        // أقرب من مهلة التاجر، وأكثر من المتاح، وبلا عنوان، وبلا هوية مطلوبة
        $this->postJson(route('rental.menu.quote', $token), ['starts_at' => $this->when(now())] + $body)->assertStatus(422);
        $this->postJson(route('rental.menu.order', $token), ['name' => 'سالم', 'phone' => '0551112222', 'items' => [['item_id' => $this->item()->id, 'quantity' => 9]]] + $body)
            ->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson(route('rental.menu.order', $token), ['name' => 'سالم', 'phone' => '0551112222', 'identity' => ['id_type' => 'إقامة', 'national_id' => '2123456789', 'id_expiry' => now()->addYear()->toDateString(), $employer => 'سابك']] + $body)
            ->assertStatus(422)->assertJsonValidationErrors('address');
        $this->postJson(route('rental.menu.order', $token), ['name' => 'سالم', 'phone' => '0551112222', 'address' => 'حي الملقا'] + $body)
            ->assertStatus(422)->assertJsonValidationErrors(['identity.national_id', 'identity.'.$employer]);
        $id = $this->postJson(route('rental.menu.order', $token), ['name' => 'سالم', 'phone' => '0551112222', 'address' => 'حي الملقا، شارع أنس بن مالك', 'notes' => 'التركيب صباحًا',
            'identity' => ['id_type' => 'إقامة', 'national_id' => '2123456789', 'id_expiry' => now()->addYear()->toDateString(), $employer => 'سابك']] + $body)->assertCreated()->json('id');
        $r = RentalRequest::where('public_id', $id)->firstOrFail();
        $this->assertSame(['pending', 'delivery', 1000.0], [$r->status, $r->fulfilment, (float) $r->estimate]);
        $this->getJson(route('rental.menu.status', [$token, 'ids' => $id]))->assertOk()->assertJsonPath('requests.0.status', 'pending');
        $this->assertSame(0, RentalContract::count()); // الطلب لا يحجز شيئًا

        // نقطة التأجير: الطلب يظهر، و«فتح في عقد» يربطه بالعميل من جواله ويحفظ هويته في ملفه
        $this->actingAs($this->owner);
        $list = $this->getJson(route('rentals.requests', ['register' => $this->register->id]))->assertOk()->json();
        $this->assertSame(1, $list['pending']);
        $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->assertSee(__('طلبات المنيو'));
        $open = $this->postJson(route('rentals.requests.open', $r))->assertOk()->json();
        $this->assertSame([$this->party->id, true, [$svc]], [$open['party']['id'], $open['delivery'], $open['services']]);
        $this->assertSame('2123456789', $this->party->fresh()->national_id);
        $this->assertSame('accepted', $r->fresh()->status);

        // الدفع بالسلة المحمّلة: العقد يُربط بالطلب
        $cart = ['party_id' => $open['party']['id'], 'starts_at' => str_replace('T', ' ', $open['from']), 'ends_at' => str_replace('T', ' ', $open['to']),
            'lines' => array_map(fn ($l) => $l + ['fulfilment' => 'delivery'], $open['lines']), 'delivery_address' => $open['address'], 'delivery_fee' => $open['fee'],
            'services' => $open['services'], 'request_id' => $open['id'], 'identity' => $open['identity']];
        $total = $this->postJson(route('rentals.pos.preview', $this->register), $cart)->assertOk()->json('total');
        $this->postJson(route('rentals.pos.checkout', $this->register), $cart + ['mode' => 'invoice', 'payments' => [['method' => 'credit', 'amount' => $total]]])->assertOk();
        $c = RentalContract::latest('id')->firstOrFail();
        $r->refresh();
        $this->assertSame(['done', $c->id], [$r->status, $r->rental_contract_id]);
        $this->assertSame([800.0, 50.0, 150.0, 'delivery'], [(float) $c->rent_total, (float) $c->delivery_fee, (float) $c->setup_fee, $c->fulfilment]);
        $this->postJson(route('rentals.requests.open', $r))->assertStatus(422);
    }

    public function test_menu_is_hidden_when_off_and_requests_are_scoped_and_rejectable(): void
    {
        $branch = Branch::findOrFail($this->register->branch_id);
        $token = $branch->menu_token ?: tap($branch)->renewMenuToken()->menu_token;
        $this->get(route('rental.menu', $token))->assertNotFound();
        $this->put(route('rentals.settings.menu'), ['on' => 1, 'pickup' => 0, 'delivery' => 0, 'lead_hours' => 0])->assertSessionHasErrors('pickup');
        $this->put(route('rentals.settings.menu'), ['on' => 1, 'pickup' => 1, 'delivery' => 0, 'lead_hours' => 0, 'ask_identity' => 0])->assertSessionHasNoErrors();
        $from = now()->addDay()->startOfHour();
        $body = ['name' => 'نورة', 'phone' => '0559998888', 'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()), 'items' => [['item_id' => $this->item()->id, 'quantity' => 1]]];
        // التوصيل غير متاح
        $this->postJson(route('rental.menu.order', $token), $body + ['fulfilment' => 'delivery', 'address' => 'x'])->assertStatus(422)->assertJsonValidationErrors('fulfilment');
        $id = $this->postJson(route('rental.menu.order', $token), $body)->assertCreated()->json('id');
        $r = RentalRequest::where('public_id', $id)->firstOrFail();
        $this->assertNull($r->identity);
        $this->postJson(route('rentals.requests.reject', $r), ['reason' => 'المعدة محجوزة للصيانة'])->assertOk();
        $this->assertSame(['rejected', 'المعدة محجوزة للصيانة'], [$r->fresh()->status, $r->fresh()->reject_reason]);
        $this->getJson(route('rental.menu.status', [$token, 'ids' => $id]))->assertJsonPath('requests.0.status', 'rejected');
        // حد الطلبات المعلقة لجوال واحد
        foreach (range(1, 3) as $_) {
            $this->postJson(route('rental.menu.order', $token), $body)->assertCreated();
        }
        $this->postJson(route('rental.menu.order', $token), $body)->assertStatus(422)->assertJsonValidationErrors('phone');
        // منشأة أخرى لا ترى الطلب
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->postJson(route('rentals.requests.open', $r))->assertNotFound();
        }
    }
}
