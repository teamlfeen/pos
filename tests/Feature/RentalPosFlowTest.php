<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\RentalContract;
use App\Models\RentalItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * نقطة التأجير (TAS-3232، طلب حسن 08/12): اختيار «تسليم فوري» أو «حجز فقط» عند إصدار العقد، والدفع بأكثر من طريقة،
 * والبحث برمز الصنف كنقطة البيع.
 */
class RentalPosFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $party;

    private RentalItem $tent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'مؤسسة الحفلات', 'phone' => '0553338888']);
        $this->actingAs($this->owner);
        $this->post(route('rentals.items.store'), ['name' => 'منصة عرض', 'tracking' => 'quantity', 'quantity' => 3, 'rate_day' => 200, 'deposit' => 100])->assertSessionHasNoErrors();
        $this->tent = RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', 'منصة عرض')->firstOrFail();
    }

    private function period(): array
    {
        $from = now()->startOfHour()->addHour();
        $fmt = fn (Carbon $at) => $at->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');

        return ['starts_at' => $fmt($from), 'ends_at' => $fmt($from->copy()->addDay())];
    }

    public function test_pos_offers_deliver_or_reserve_and_searchable_codes(): void
    {
        $sku = $this->tent->card?->sku;
        $page = $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('data-flow="deliver"', false)->assertSee('data-flow="reserve"', false)
            ->assertSee('تسليم فوري')->assertSee('حجز فقط')->assertSee('إصدار فاتورة الإيجار الآن');
        if ($sku) {
            $page->assertSee($sku, false);
        }
        $this->get(route('rentals.items', ['new' => 'رافعة']))->assertOk();
    }

    public function test_deliver_now_issues_invoice_hands_over_and_takes_split_payment(): void
    {
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->period() + ['lines' => [['item_id' => $this->tent->id]]])->assertOk()->json();
        $due = round($pv['total'] + $pv['security'], 2);
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->first();
        $payments = $terminal
            ? [['method' => 'cash', 'amount' => 50, 'tendered' => 50], ['method' => 'card', 'amount' => round($due - 50, 2), 'payment_terminal_id' => $terminal->id, 'reference' => 'A1']]
            : [['method' => 'cash', 'amount' => 50, 'tendered' => 50], ['method' => 'cash', 'amount' => round($due - 50, 2), 'tendered' => round($due - 50, 2)]];
        $j = $this->postJson(route('rentals.pos.checkout', $this->register), $this->period() + [
            'mode' => 'invoice', 'pickup_now' => 1, 'with_security' => 1, 'party_id' => $this->party->id,
            'lines' => [['item_id' => $this->tent->id]], 'payments' => $payments,
        ])->assertOk()->json();
        $c = RentalContract::latest('id')->firstOrFail();
        $this->assertSame('active', $c->status);
        $this->assertNotNull($j['invoice']);
        $this->assertEqualsWithDelta($pv['total'], (float) Invoice::findOrFail($c->rent_invoice_id)->total, 0.01);
        $this->assertEqualsWithDelta($pv['security'], $c->securityHeld(), 0.01);
        $this->assertStringContainsString('سُلّمت المعدات', $j['message']);
    }

    public function test_reserve_only_keeps_equipment_reserved_with_a_down_payment(): void
    {
        $j = $this->postJson(route('rentals.pos.checkout', $this->register), $this->period() + [
            'mode' => 'contract', 'pickup_now' => 0, 'with_security' => 1, 'party_id' => $this->party->id,
            'lines' => [['item_id' => $this->tent->id]], 'payments' => [['method' => 'cash', 'amount' => 80, 'tendered' => 100]],
        ])->assertOk()->json();
        $c = RentalContract::with('lines')->latest('id')->firstOrFail();
        $this->assertSame(['reserved', null], [$c->status, $c->rent_invoice_id]);
        $this->assertTrue($c->lines->every(fn ($l) => $l->handed_at === null));
        $this->assertEqualsWithDelta(80, $c->paidTotal(), 0.01);
        $this->assertStringContainsString('حُجزت المعدات', $j['message']);
        $this->assertEquals(20, $j['change']);
    }

    public function test_reserve_with_invoice_now_is_not_handed_over(): void
    {
        $pv = $this->postJson(route('rentals.pos.preview', $this->register), $this->period() + ['lines' => [['item_id' => $this->tent->id]]])->assertOk()->json();
        $j = $this->postJson(route('rentals.pos.checkout', $this->register), $this->period() + [
            'mode' => 'invoice', 'pickup_now' => 0, 'with_security' => 1, 'party_id' => $this->party->id,
            'lines' => [['item_id' => $this->tent->id]], 'payments' => [['method' => 'cash', 'amount' => $pv['total'], 'tendered' => $pv['total']]],
        ])->assertOk()->json();
        $c = RentalContract::latest('id')->firstOrFail();
        $this->assertSame('reserved', $c->status);
        $this->assertNotNull($c->rent_invoice_id);
        $this->assertStringContainsString('حُجزت المعدات', $j['message']);
    }

    private function reserve(): RentalContract
    {
        $this->postJson(route('rentals.pos.checkout', $this->register), $this->period() + [
            'mode' => 'contract', 'pickup_now' => 0, 'with_security' => 1, 'party_id' => $this->party->id,
            'lines' => [['item_id' => $this->tent->id]], 'payments' => [['method' => 'cash', 'amount' => 80, 'tendered' => 80]],
        ])->assertOk();

        return RentalContract::latest('id')->firstOrFail();
    }

    /** نافذة «العقود» كنافذة الفواتير في نقطة البيع (طلب حسن 09/12) */
    public function test_contracts_window_lists_branch_contracts_with_their_action(): void
    {
        $c = $this->reserve();
        $url = fn (array $q = []) => route('rentals.pos.contracts', ['register' => $this->register->id] + $q);
        $j = $this->getJson($url())->assertOk()->json();
        $this->assertSame([$c->number], array_column($j['items'], 'number'));
        $row = $j['items'][0];
        $this->assertSame(['reserved', 'pickup', true, 'مؤسسة الحفلات'], [$row['state'], $row['action'], $row['can_extend'], $row['party']]);
        $this->assertStringContainsString('q='.urlencode($c->number), $row['open_url']);
        $this->assertStringContainsString('منصة عرض × 1', $row['items']);
        $this->assertSame($c->number, $j['last']['number']);
        $this->assertSame(1, $j['counts']['open']);
        $this->assertSame(1, $j['counts']['reserved']);
        // الحالة والبحث
        $this->assertSame([], $this->getJson($url(['state' => 'returned']))->json('items'));
        $this->assertCount(1, $this->getJson($url(['q' => '0553338888', 'state' => 'all']))->json('items'));
        $none = $this->getJson($url(['q' => 'لا-يوجد']))->assertOk()->json();
        $this->assertSame([[], null], [$none['items'], $none['last']]);
        // صندوق ليس للمستخدم
        $this->getJson(route('rentals.pos.contracts', ['register' => 999999]))->assertNotFound();
    }

    public function test_pos_opens_the_contracts_window_and_an_action_straight_from_it(): void
    {
        $c = $this->reserve();
        $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="ctDlg"', false)->assertSee('data-contracts-open', false)->assertSee('RPC.open()', false)->assertDontSee('id="findDlg"', false);
        // من النافذة: «تسليم المعدات» يفتح العقد على الصندوق ونافذة التسليم مباشرة
        $this->get(route('rentals.pos', ['register' => $this->register->id, 'q' => $c->number, 'do' => 'pickup']))->assertOk()
            ->assertSee('data-contract="'.$c->number.'"', false)->assertSee("rentDialog('dlg-pickup'", false);
        // إجراء لا يناسب الحالة لا يُفتح (المحجوز لا يُرجَع)
        $this->get(route('rentals.pos', ['register' => $this->register->id, 'q' => $c->number, 'do' => 'return']))->assertOk()
            ->assertDontSee("rentDialog('dlg-return'", false);
    }

    /** معدة جديدة من بحث نقطة التأجير: تُحفظ وتعود بشكلها في نقطة التأجير لتدخل العقد مباشرة */
    public function test_new_equipment_from_the_search_returns_the_pos_item(): void
    {
        $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="niDlg"', false)->assertSee('حفظ وإضافة للعقد');
        $j = $this->postJson(route('rentals.items.store'), ['name' => 'رافعة شوكية', 'category' => 'رفع', 'tracking' => 'quantity', 'quantity' => 2, 'rate_day' => 300, 'deposit' => 500, 'is_active' => 1])
            ->assertCreated()->json('item');
        $this->assertSame(['رافعة شوكية', 'رفع', 2], [$j['name'], $j['cat'], $j['fleet']]);
        $this->assertEquals(500, $j['deposit']);
        $this->assertNotEmpty($j['pricing']);
        $this->assertTrue(RentalItem::whereKey($j['id'])->where('establishment_id', $this->owner->establishment_id)->exists());
        // بلا سعر: خطأ على حقل السعر لتعرضه النافذة
        $this->postJson(route('rentals.items.store'), ['name' => 'بلا سعر', 'tracking' => 'quantity', 'quantity' => 1])->assertUnprocessable()->assertJsonValidationErrors('rate_day');
        // القطع التسلسلية
        $s = $this->postJson(route('rentals.items.store'), ['name' => 'مولد صغير', 'tracking' => 'serial', 'serials' => "G-1\nG-2", 'rate_day' => 90])->assertCreated()->json('item');
        $this->assertSame([true, ['G-1', 'G-2']], [$s['serial'], array_column($s['units'], 'serial')]);
    }
}
