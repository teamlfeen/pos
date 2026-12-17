<?php

namespace Tests\Feature;

use App\Models\AccountTransfer;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountTransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerCollectionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $collector;

    private CashRegister $register;

    private Party $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->with('openSession')->firstOrFail();
        $this->collector = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'سامي المحصّل', 'email' => 'collector@test.sa', 'role' => 'employee',
            'role_id' => Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مندوب توصيل')->value('id'), 'password' => 'Pass@1234', 'phone' => '0550002222']);
        $this->collector->branches()->attach($this->register->branch_id);
        $this->client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'C-COL', 'name' => 'مؤسسة التحصيل', 'cr_number' => '1010556677', 'address' => ['city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'postal_code' => '12611'], 
            'phone' => '0551113355', 'is_customer' => true, 'balance' => 500]);
    }

    public function test_cash_collection_goes_to_collector_custody_and_reduces_customer_balance(): void
    {
        Sanctum::actingAs($this->collector);
        $acc = $this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->assertOk();
        $this->assertNotNull($acc->json('data.collect'));

        $res = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 200, 'note' => 'دفعة نوفمبر'])->assertCreated()
            ->assertJsonPath('data.in_custody', true)->assertJsonPath('data.balance', 300);
        $this->assertStringStartsWith('https://wa.me/966551113355', $res->json('data.receipt_whatsapp_url'));
        $this->assertStringContainsString('الرصيد المتبقي: 300.00', urldecode($res->json('data.receipt_whatsapp_url')));

        $m = CashMovement::findOrFail($res->json('data.id'));
        $custody = FinancialAccount::where('custodian_id', $this->collector->id)->firstOrFail();
        $this->assertSame($custody->id, $m->financial_account_id);
        $this->assertNull($m->register_session_id); // خارج درج الكاشير
        $this->assertSame('customer_payment', $m->category);
        $this->assertEquals(300, $this->client->fresh()->balance);
        $this->assertEquals(200, $this->getJson('/api/v1/deliveries')->assertOk()->json('custody.amount'));
        // يظهر في كشف العميل كسند قبض
        $this->assertSame(200.0, (float) collect($this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->json('data.movements'))->firstWhere('credit', 200)['credit']);
    }

    public function test_card_and_transfer_collections_post_to_their_accounts_and_validate(): void
    {
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->firstOrFail();
        Sanctum::actingAs($this->collector);
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'card', 'amount' => 50])->assertUnprocessable()->assertJsonValidationErrors('payment_terminal_id');
        $id = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'card', 'amount' => 50, 'payment_terminal_id' => $terminal->id])
            ->assertCreated()->assertJsonPath('data.in_custody', false)->json('data.id');
        $this->assertSame($terminal->settlement_account_id, CashMovement::find($id)->financial_account_id);

        $bank = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->where('is_active', true)->firstOrFail();
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'transfer', 'amount' => 25, 'financial_account_id' => $bank->id])->assertJsonValidationErrors('reference');
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'transfer', 'amount' => 25, 'financial_account_id' => $bank->id, 'reference' => 'TRX-9'])->assertCreated();
        $this->assertEquals(425, $this->client->fresh()->balance);

        // بدون صلاحية collect: يشوف الحساب بدون خيارات تحصيل، والتحصيل ممنوع
        Sanctum::actingAs(User::where('email', 'cashier@sabeel.test')->first());
        $this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->assertOk()->assertJsonPath('data.collect', null);
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 10])->assertForbidden();
    }

    public function test_cheque_collection_goes_under_collection_not_custody(): void
    {
        Sanctum::actingAs($this->collector);
        $url = '/api/v1/customers/'.$this->client->public_id.'/payments';
        $this->postJson($url, ['method' => 'cheque', 'amount' => 400])->assertUnprocessable()->assertJsonValidationErrors(['cheque_number', 'cheque_bank', 'due_date']);
        $res = $this->postJson($url, ['method' => 'cheque', 'amount' => 400, 'cheque_number' => '778812', 'cheque_bank' => 'بنك البلاد', 'due_date' => now()->addDays(15)->toDateString()])
            ->assertCreated()->assertJsonPath('data.in_custody', false)->assertJsonPath('data.balance', 100)->assertJsonPath('data.method_label', 'شيك');
        $m = CashMovement::findOrFail($res->json('data.id'));
        $this->assertSame('cheque_in', $m->financialAccount->type);
        $this->assertSame('app', $m->channel);
        $this->assertSame(['778812', 'pending'], [$m->cheque->number, $m->cheque->status]);
        $this->assertEqualsWithDelta(0, $this->collector->custodyBalance(), 0.001);

        $mine = $this->getJson('/api/v1/collections/mine')->assertOk();
        $item = collect($mine->json('data.items'))->firstWhere('id', $m->id);
        $this->assertSame('cheque_held', $item['status']);
        $this->assertStringContainsString('سلّمه للمكتب', $item['status_label']);
        $mine->assertJsonPath('data.cheques_held.count', 1)->assertJsonPath('data.cheques_held.amount', 400);
        $this->assertEqualsWithDelta(400, collect($mine->json('data.today.by_method'))->firstWhere('method', 'cheque')['amount'], 0.001);
    }

    public function test_collector_can_settle_chosen_invoices(): void
    {
        $make = function (string $no, float $total, int $daysAgo) {
            $p = \App\Models\Product::where('type', 'stock')->first();
            $p->update(['price' => $total]);
            \Illuminate\Support\Facades\DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 50]);
            $id = $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->client->id,
                'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'credit', 'amount' => $total]]])->assertCreated()->json('id');
            $inv = \App\Models\Invoice::findOrFail($id);
            $inv->forceFill(['issued_at' => now()->subDays($daysAgo), 'due_date' => now()->subDays($daysAgo)->toDateString()])->save();

            return $inv;
        };
        $this->client->update(['balance' => 0]);
        $old = $make('T-OLD', 300, 30);
        $new = $make('T-NEW', 200, 2);
        Sanctum::actingAs($this->collector);
        $docs = collect($this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->assertOk()->json('data.open_documents'));
        $this->assertEquals([$old->id, $new->id], $docs->pluck('id')->all());

        $id = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'card', 'amount' => 200,
            'payment_terminal_id' => \App\Models\PaymentTerminal::where('branch_id', $this->register->branch_id)->where('integration', '!=', 'integrated')->value('id'),
            'allocations' => [$new->id => 200]])->assertCreated()->json('data.id');
        $this->assertSame([[$new->number, 200.0]], collect(CashMovement::find($id)->allocations)->map(fn ($a) => [$a['number'], (float) $a['applied']])->all());
        $this->assertEqualsWithDelta(200, (float) $new->fresh()->allocated, 0.001);
        $open = collect($this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->json('data.open_documents'));
        $this->assertEquals([$old->number], $open->pluck('number')->all());
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 50, 'allocations' => [$new->id => 50]])
            ->assertUnprocessable()->assertJsonValidationErrors('allocations');
    }

    public function test_cheque_paper_must_reach_the_office_before_deposit(): void
    {
        Sanctum::actingAs($this->collector);
        $id = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cheque', 'amount' => 250, 'cheque_number' => '55120',
            'cheque_bank' => 'البنك الأهلي', 'due_date' => now()->toDateString()])->assertCreated()->json('data.id');
        $cheque = CashMovement::findOrFail($id)->cheque;
        $this->assertSame($this->collector->id, $cheque->holder_id);
        $this->assertTrue($cheque->isWithCollector());

        $bank = \App\Models\FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->where('is_active', true)->first();
        $this->actingAs($this->owner)->get(route('cheques.index', ['dir' => 'in', 'holder' => 'collector']))->assertOk()
            ->assertSee('أوراق شيكات مع المحصّلين')->assertSee('الورقة مع المحصّل سامي المحصّل')->assertSee('استلام الكل');
        // ما يتحصّل والورقة مع المحصّل
        $this->post(route('cheques.collect', $cheque), ['bank_account_id' => $bank->id, 'settled_on' => now()->toDateString()])->assertSessionHasErrors('cheque');
        $this->assertSame('pending', $cheque->fresh()->status);

        $this->post(route('cheques.receive'), ['holder_id' => $this->collector->id])->assertSessionHasNoErrors()->assertSessionHas('status');
        $cheque->refresh();
        $this->assertFalse($cheque->isWithCollector());
        $this->assertSame($this->owner->id, $cheque->received_by);
        // استلام مرة ثانية مرفوض
        $this->post(route('cheques.receive'), ['ids' => [$cheque->id]])->assertSessionHasErrors('cheque');

        Sanctum::actingAs($this->collector);
        $mine = $this->getJson('/api/v1/collections/mine')->assertOk()->assertJsonPath('data.cheques_held.count', 0);
        $this->assertStringContainsString('في المكتب', collect($mine->json('data.items'))->firstWhere('id', $id)['status_label']);

        $this->actingAs($this->owner)->post(route('cheques.collect', $cheque), ['bank_account_id' => $bank->id, 'settled_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('collected', $cheque->fresh()->status);
    }

    public function test_cashier_settles_collections_from_custody_page_and_cancel_returns_them(): void
    {
        Sanctum::actingAs($this->collector);
        $id = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 120])->assertCreated()->json('data.id');

        $this->actingAs($this->owner)->get(route('online-orders.drivers'))->assertOk()->assertSee('سامي المحصّل')->assertSee('مؤسسة التحصيل')->assertSee('120.00');
        $cashBefore = (float) FinancialAccount::find($this->register->cash_account_id)->balance;
        $this->post(route('online-orders.drivers.settle', $this->collector), ['cash_register_id' => $this->register->id, 'payments' => [$id]])
            ->assertRedirect(route('online-orders.drivers'))->assertSessionHasNoErrors();
        $transferId = CashMovement::find($id)->custody_transfer_id;
        $this->assertNotNull($transferId);
        $this->assertEqualsWithDelta($cashBefore + 120, (float) FinancialAccount::find($this->register->cash_account_id)->balance, 0.001);
        $this->assertEquals(0, (float) FinancialAccount::where('custodian_id', $this->collector->id)->value('balance'));
        // ما يتسلّم مرتين
        $this->post(route('online-orders.drivers.settle', $this->collector), ['cash_register_id' => $this->register->id, 'payments' => [$id]])->assertSessionHasErrors('orders');

        app(AccountTransferService::class)->cancel(AccountTransfer::find($transferId), $this->owner, 'خطأ');
        $this->assertNull(CashMovement::find($id)->custody_transfer_id);
    }

    public function test_my_collections_show_today_totals_and_custody_until_settled(): void
    {
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->firstOrFail();
        Sanctum::actingAs($this->collector);
        $cash = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 150])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'card', 'amount' => 40, 'payment_terminal_id' => $terminal->id])->assertCreated();
        $this->assertSame('app', CashMovement::find($cash)->channel);
        // نقد قديم ما تسلّم يظهر حتى لو خارج اليوم
        $old = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 60])->assertCreated()->json('data.id');
        CashMovement::whereKey($old)->update(['created_at' => now()->subDays(5)]);

        $res = $this->getJson('/api/v1/collections/mine')->assertOk()
            ->assertJsonPath('data.today.count', 2)->assertJsonPath('data.today.total', 190)
            ->assertJsonPath('data.custody.amount', 210)->assertJsonPath('data.custody.count', 2);
        $this->assertCount(3, $res->json('data.items'));
        $this->assertSame(150.0, (float) collect($res->json('data.today.by_method'))->firstWhere('method', 'cash')['amount']);
        $this->assertSame('direct', collect($res->json('data.items'))->firstWhere('method', 'card')['status']);

        $this->actingAs($this->owner)->post(route('online-orders.drivers.settle', $this->collector), ['cash_register_id' => $this->register->id, 'payments' => [$cash]])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->collector);
        $res = $this->getJson('/api/v1/collections/mine')->assertOk()->assertJsonPath('data.custody.amount', 60);
        $settled = collect($res->json('data.items'))->firstWhere('id', $cash);
        $this->assertSame('settled', $settled['status']);
        $this->assertNotNull($settled['settlement']['number']);

        // بدون collect ممنوع
        Sanctum::actingAs(User::where('email', 'cashier@sabeel.test')->first());
        $this->getJson('/api/v1/collections/mine')->assertForbidden();
    }

    public function test_collector_report_by_collector_and_details(): void
    {
        Sanctum::actingAs($this->collector);
        $cash = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 200])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 80])->assertCreated();
        $this->actingAs($this->owner)->post(route('online-orders.drivers.settle', $this->collector), ['cash_register_id' => $this->register->id, 'payments' => [$cash]])->assertSessionHasNoErrors();

        $this->get(route('reports.show', ['collector-collections', 'collection_channel' => 'app']))->assertOk()
            ->assertSee('سامي المحصّل')->assertSee('280.00')->assertSee('200.00')->assertSee('80.00');
        $this->get(route('reports.show', ['collector-collections', 'collection_view' => 'details', 'collector' => $this->collector->id]))->assertOk()
            ->assertSee('مؤسسة التحصيل')->assertSee('في العهدة')->assertSee('مسلّم');
        $this->get(route('reports.export', ['collector-collections', 'csv']))->assertOk();
    }

    public function test_custody_limit_blocks_field_cash_and_raises_alert(): void
    {
        $this->actingAs($this->owner)->put(route('users.update', $this->collector), ['name' => $this->collector->name, 'email' => $this->collector->email, 'phone' => '0550002222',
            'role_id' => $this->collector->role_id, 'branches' => [$this->register->branch_id], 'is_active' => 1, 'custody_limit' => 250])->assertSessionHasNoErrors();
        $this->assertEquals(250, (float) $this->collector->fresh()->custody_limit);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->collector->fresh());
        $this->assertEquals(250, $this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->json('data.collect.custody.available'));
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 200])->assertCreated();
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 100])->assertUnprocessable()->assertJsonValidationErrors('amount');
        // الشبكة ما تدخل العهدة فتمشي
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->firstOrFail();
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'card', 'amount' => 100, 'payment_terminal_id' => $terminal->id])->assertCreated();
        $this->getJson('/api/v1/collections/mine')->assertJsonPath('data.custody.limit', 250)->assertJsonPath('data.custody.balance', 200);

        // المدير يرفع العهدة فوق الحد بنقد توصيل (ما يتوقف) ← تنبيه «تجاوزت الحد»
        $this->collector->update(['custody_limit' => 150]);
        \App\Support\Alerts::forget($this->owner);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('عهدة نقدية تجاوزت الحد');
        $this->get(route('online-orders.drivers'))->assertSee('متجاوز');
    }

    public function test_cash_collection_locks_the_collector_before_reading_custody(): void
    {
        // تحصيلان نقديان متزامنان: كل منهما يقرأ العهدة قبل أن يُحفظ الآخر فيتجاوزان الحد معًا،
        // وأول تحصيل لهما يُنشئ حسابَي عهدة للمحصّل نفسه. القفل على صف المحصّل يرتّبهما.
        $this->collector->update(['custody_limit' => 250]);
        $locked = false;
        $order = [];
        DB::listen(function ($q) use (&$locked, &$order) {
            if (preg_match('/from [`"]users[`"].* for update/i', $q->sql)) {
                $locked = true;
            }
            if (preg_match('/from [`"]financial_accounts[`"].*custodian_id/i', $q->sql)) {
                $order[] = $locked;
            }
        });
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->collector->fresh());
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 120])->assertCreated();
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 120])->assertCreated();
        $this->postJson('/api/v1/customers/'.$this->client->public_id.'/payments', ['method' => 'cash', 'amount' => 20])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame(1, \App\Models\FinancialAccount::where('custodian_id', $this->collector->id)->count());
        $this->assertEquals(240, $this->collector->fresh()->custodyBalance());
        if (DB::connection()->getDriverName() === 'mysql') {
            // SQLite لا يكتب FOR UPDATE، فالترتيب يُفحص على MySQL
            $this->assertNotEmpty($order);
            $this->assertNotContains(false, $order, 'قُرئت العهدة قبل قفل صف المحصّل');
        }
    }
}
