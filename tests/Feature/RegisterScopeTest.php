<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\User;
use App\Services\InvoiceRequestService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** حركات المال تبقى في صناديق المستخدم: فروعه، والمسموحة له إن رُبط بصناديق محددة */
class RegisterScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $mine;

    private CashRegister $sibling;

    private CashRegister $otherBranch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $branch = Branch::where('establishment_id', $est)->whereHas('cashRegisters', null, '>=', 2)->firstOrFail();
        [$this->mine, $this->sibling] = $branch->cashRegisters()->orderBy('id')->take(2)->get()->all();
        $this->otherBranch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est)->where('id', '!=', $branch->id))->firstOrFail();

        $role = Role::create(['establishment_id' => $est, 'name' => 'كاشير مقيد', 'permissions' => ['sell', 'manage-cash', 'quote', 'request-invoice']]);
        $this->cashier = User::create([
            'establishment_id' => $est, 'role_id' => $role->id, 'name' => 'كاشير مقيد', 'email' => 'scoped@sabeel.test',
            'password' => 'Scoped1234', 'is_active' => true, 'cash_register_ids' => [$this->mine->id],
        ]);
        $this->cashier->branches()->sync([$branch->id]);
    }

    public function test_manual_cash_movement_is_limited_to_the_users_registers(): void
    {
        $move = fn (CashRegister $r) => ['cash_register_id' => $r->id, 'direction' => 'out', 'method' => 'cash', 'category' => 'withdrawal', 'amount' => 50];

        foreach ([$this->sibling, $this->otherBranch] as $r) {
            $this->actingAs($this->cashier)->post(route('cash.store'), $move($r))->assertSessionHasErrors('cash_register_id');
        }
        $this->assertDatabaseMissing('cash_movements', ['user_id' => $this->cashier->id]);
        $this->actingAs($this->cashier)->post(route('cash.store'), $move($this->mine))->assertSessionHasNoErrors();
    }

    public function test_invoice_request_is_accepted_only_on_its_own_register(): void
    {
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)
            ->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $req = app(InvoiceRequestService::class)->submit($this->sibling, ['items' => [['product_id' => $product->id, 'quantity' => 1]]], $this->owner);

        $this->actingAs($this->cashier)->postJson(route('invoice-requests.accept', $req), ['payments' => [['method' => 'cash', 'amount' => 100000]]])->assertForbidden();
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_quotation_is_invoiced_only_on_the_users_register(): void
    {
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)
            ->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('quotations.store'), [
            'branch_id' => $this->mine->branch_id, 'location_id' => $this->mine->location_id, 'buyer_name' => 'عميل',
            'valid_until' => now()->addWeek()->toDateString(), 'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $q = Quotation::latest('id')->firstOrFail();

        $this->actingAs($this->cashier)->post(route('quotations.invoice', $q), ['cash_register_id' => $this->sibling->id, 'method' => 'cash'])->assertNotFound();
        $this->assertNull($q->fresh()->invoice_id);
    }

    public function test_app_requests_and_quotations_go_to_the_users_registers_only(): void
    {
        Sanctum::actingAs($this->cashier);
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')->value('id');

        $this->postJson('/api/v1/invoice-requests', ['cash_register_id' => $this->sibling->id, 'items' => [['product_id' => $product, 'quantity' => 1]]])
            ->assertJsonValidationErrors('cash_register_id');
        $this->postJson('/api/v1/quotations', ['cash_register_id' => $this->sibling->id, 'buyer_name' => 'عميل', 'items' => [['product_id' => $product, 'quantity' => 1]]])
            ->assertJsonValidationErrors('cash_register_id');
    }
}
