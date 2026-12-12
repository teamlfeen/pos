<?php

namespace Tests\Feature;

use App\Courier\Shipments;
use App\Models\CodRemittance;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تسوية التجار والتقارير، المرحلة 7 (TAS-3370): الكشف بالمحصَّل ناقص الرسوم، والقيد عند الدفع، وعدم التكرار، وتقارير بأرقام معروفة */
class CourierSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'شركة السريع للشحن', 'owner_name' => 'ماجد', 'email' => 'ship@courier.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'courier', 'business_kind' => 'courier',
        ])->assertSessionHasNoErrors();
        $this->owner = User::where('email', 'ship@courier.test')->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'name' => 'متجر الورد', 'is_customer' => true]);
        // عقد التاجر: 15 للشحنة حتى 5 كجم، وبلا رسوم تحصيل
        $this->actingAs($this->owner)->post(route('courier.rates.store'), ['name' => 'عقد الورد', 'scope' => 'any', 'party_id' => $this->party->id,
            'base_weight' => 5, 'base_price' => 15, 'extra_kg_price' => 0, 'cod_fee' => 0, 'cod_percent' => 0, 'is_active' => 1])->assertSessionHasNoErrors();
    }

    private function shipment(float $cod, ?int $party = null, string $city = 'جدة'): Shipment
    {
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), [
            'shipment_type_id' => ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => 'PARCEL'])->value('id'),
            'party_id' => $party ?? $this->party->id, 'method' => 'door', 'cod_amount' => $cod,
            'sender_name' => 'متجر الورد', 'sender_phone' => '0551112233', 'sender_city' => 'الرياض',
            'receiver_name' => 'سارة أحمد', 'receiver_phone' => '0559876543', 'receiver_city' => $city, 'receiver_national_address' => 'JEDA1234',
            'pieces' => [['weight' => 1]],
        ])->assertSessionHasNoErrors();

        return Shipment::latest('id')->firstOrFail();
    }

    private function deliver(Shipment $s, bool $retry = false): void
    {
        Shipments::advance($s, 'picked_up');
        Shipments::advance($s, 'at_hub');
        Shipments::advance($s, 'out_for_delivery');
        if ($retry) {
            $this->post(route('courier.shipments.fail', $s), ['note' => 'العميل لا يرد'])->assertSessionHasNoErrors();
            Shipments::advance($s->refresh(), 'out_for_delivery');
        }
        $this->post(route('courier.shipments.deliver', $s), ['recipient_name' => 'سارة', 'code' => $s->refresh()->delivery_code, 'cod_method' => $s->cod_amount > 0 ? 'cash' : null])
            ->assertSessionHasNoErrors();
    }

    private function ledger(string $key): float
    {
        $a = LedgerAccount::where(['establishment_id' => $this->owner->establishment_id, 'system_key' => $key])->firstOrFail();
        $lines = $a->hasMany(\App\Models\JournalLine::class, 'ledger_account_id');

        return $a->natural((float) $lines->sum('debit'), (float) $lines->sum('credit'));
    }

    public function test_remittance_nets_collected_cash_against_fees_posts_once_and_never_repeats(): void
    {
        $a = $this->shipment(200);
        $b = $this->shipment(120);
        $c = $this->shipment(0);
        $open = $this->shipment(80); // لم تنتهِ بعد: لا تدخل الكشف
        $this->deliver($a);
        $this->deliver($b, true);
        Shipments::advance($c, 'picked_up');
        Shipments::advance($c, 'at_hub');
        Shipments::advance($c, 'returning');
        Shipments::advance($c, 'returned');

        // لم يُسوَّ: 3 شحنات، المحصَّل 320، الرسوم 15+15+(15 + رسوم الفرق إن وُجدت)
        $fees = round((float) Shipment::whereIn('id', [$a->id, $b->id, $c->id])->sum('price'), 2);
        $this->get(route('courier.remittances.index'))->assertOk()->assertSee('متجر الورد')->assertSee(number_format(320 - $fees, 2));

        $this->post(route('courier.remittances.store'), ['party_id' => $this->party->id])->assertSessionHasNoErrors();
        $r = CodRemittance::firstOrFail();
        $this->assertSame([3, 320.0, $fees, round(320 - $fees, 2), 'draft'], [$r->shipments_count, $r->collected, $r->fees, $r->net, $r->status]);
        $this->assertNull($open->fresh()->remittance_id);
        // لا كشف ثانٍ بالشحنات نفسها
        $this->post(route('courier.remittances.store'), ['party_id' => $this->party->id])->assertSessionHasErrors('party_id');

        // حذف المسودة يعيد الشحنات، ثم كشف جديد
        $this->delete(route('courier.remittances.destroy', $r))->assertRedirect(route('courier.remittances.index'));
        $this->assertSame(0, Shipment::whereNotNull('remittance_id')->count());
        $this->post(route('courier.remittances.store'), ['party_id' => $this->party->id])->assertSessionHasNoErrors();
        $r = CodRemittance::firstOrFail();
        $this->get(route('courier.remittances.show', $r))->assertOk()->assertSee($a->number)->assertSee('تأكيد الدفع للتاجر');
        $this->get(route('courier.remittances.show', [$r, 'print' => 1]))->assertOk()->assertSee('كشف تسوية التاجر')->assertSee($r->number);

        $cash = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $before = $this->ledger('income_service');
        $this->post(route('courier.remittances.pay', $r), ['financial_account_id' => $cash->id, 'reference' => 'TRX-55'])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(['paid', 'TRX-55'], [$r->status, $r->reference]);
        $entry = JournalEntry::where(['source_type' => 'cod_remittance', 'source_id' => $r->id])->firstOrFail();
        $this->assertEqualsWithDelta(320.0, (float) $entry->total, 0.001);
        $this->assertEqualsWithDelta($fees, $this->ledger('income_service') - $before, 0.001);
        $this->post(route('courier.remittances.pay', $r), ['financial_account_id' => $cash->id])->assertSessionHasErrors('remittance');
        $this->delete(route('courier.remittances.destroy', $r))->assertSessionHasErrors('remittance');

        // التقارير بأرقام معروفة
        $this->get(route('reports.show', 'courier-merchants'))->assertOk()->assertSee('متجر الورد')->assertSee(number_format(320 - $fees, 2));
        $this->get(route('reports.show', 'courier-shipments'))->assertOk()->assertSee('جدة');
        $this->get(route('reports.show', 'courier-failures'))->assertOk()->assertSee('العميل لا يرد');
        $this->get(route('reports.show', 'courier-drivers'))->assertOk();
        $this->get(route('reports.show', 'courier-lockers'))->assertOk();
        $rows = (new \App\Reports\Courier\CourierShipments)->rows(new \App\Reports\ReportContext(request(), $this->owner, \App\Support\DateRange::fromRequest(request())));
        $jed = $rows->firstWhere('city', 'جدة');
        $this->assertSame([4, 2, 50.0, 1, 1], [$jed['total'], $jed['delivered'], $jed['first'], $jed['returned'], $jed['open']]);

        // كشف شركة أخرى لا يُفتح
        $other = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->assertContains($this->actingAs($other)->get(route('courier.remittances.show', $r))->status(), [403, 404]);
    }
}
