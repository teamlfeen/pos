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
        $this->client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'C-COL', 'name' => 'مؤسسة التحصيل',
            'phone' => '0551113355', 'is_customer' => true, 'balance' => 500]);
    }

    public function test_cash_collection_goes_to_collector_custody_and_reduces_customer_balance(): void
    {
        Sanctum::actingAs($this->collector);
        $acc = $this->getJson('/api/v1/customers/'.$this->client->id.'/account')->assertOk();
        $this->assertNotNull($acc->json('data.collect'));

        $res = $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'cash', 'amount' => 200, 'note' => 'دفعة نوفمبر'])->assertCreated()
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
        $this->assertSame(200.0, (float) collect($this->getJson('/api/v1/customers/'.$this->client->id.'/account')->json('data.movements'))->firstWhere('credit', 200)['credit']);
    }

    public function test_card_and_transfer_collections_post_to_their_accounts_and_validate(): void
    {
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->firstOrFail();
        Sanctum::actingAs($this->collector);
        $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'card', 'amount' => 50])->assertUnprocessable()->assertJsonValidationErrors('payment_terminal_id');
        $id = $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'card', 'amount' => 50, 'payment_terminal_id' => $terminal->id])
            ->assertCreated()->assertJsonPath('data.in_custody', false)->json('data.id');
        $this->assertSame($terminal->settlement_account_id, CashMovement::find($id)->financial_account_id);

        $bank = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->where('is_active', true)->firstOrFail();
        $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'transfer', 'amount' => 25, 'financial_account_id' => $bank->id])->assertJsonValidationErrors('reference');
        $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'transfer', 'amount' => 25, 'financial_account_id' => $bank->id, 'reference' => 'TRX-9'])->assertCreated();
        $this->assertEquals(425, $this->client->fresh()->balance);

        // بدون صلاحية collect: يشوف الحساب بدون خيارات تحصيل، والتحصيل ممنوع
        Sanctum::actingAs(User::where('email', 'cashier@sabeel.test')->first());
        $this->getJson('/api/v1/customers/'.$this->client->id.'/account')->assertOk()->assertJsonPath('data.collect', null);
        $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'cash', 'amount' => 10])->assertForbidden();
    }

    public function test_cashier_settles_collections_from_custody_page_and_cancel_returns_them(): void
    {
        Sanctum::actingAs($this->collector);
        $id = $this->postJson('/api/v1/customers/'.$this->client->id.'/payments', ['method' => 'cash', 'amount' => 120])->assertCreated()->json('data.id');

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
}
