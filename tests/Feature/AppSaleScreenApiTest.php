<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** شاشة البيع في تطبيق الموظف بمستوى نقطة البيع في الويب (TAS-3695): الهوية والوردية، والعميل وعناوينه، وطرق الدفع، والخريطة */
class AppSaleScreenApiTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 100]);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
    }

    private function register(): CashRegister
    {
        return CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->firstOrFail();
    }

    public function test_registers_and_me_carry_the_shift_start_category_layout_and_store_logo(): void
    {
        Sanctum::actingAs($this->cashier);
        $register = $this->register();
        $register->update(['cat_layout' => 'top']);
        $row = collect($this->getJson('/api/v1/registers')->assertOk()->json('data'))->firstWhere('id', $register->id);
        $this->assertSame('top', $row['cat_layout']);
        $this->assertNotNull($row['opened_at']);
        $this->assertSame($register->openSession->opened_at->timestamp, strtotime($row['opened_at']));

        $est = $this->getJson('/api/v1/me')->assertOk()->json('user.establishment');
        $this->assertArrayHasKey('logo', $est);
        $this->assertFalse($est['logo_mono']);
    }

    public function test_cashier_adds_a_customer_and_a_phone_already_used_returns_the_existing_customer(): void
    {
        Sanctum::actingAs($this->cashier);
        $party = $this->postJson('/api/v1/customers', ['name' => 'نورة سالم', 'phone' => '0551234567'])->assertCreated()->json('party');
        $this->assertSame('نورة سالم', $party['name']);
        $saved = Party::findOrFail($party['id']);
        $this->assertTrue((bool) $saved->is_customer);
        $this->assertSame('individual', $saved->kind);
        $this->assertSame($this->cashier->establishment_id, $saved->establishment_id);

        $dup = $this->postJson('/api/v1/customers', ['name' => 'شخص آخر', 'phone' => '0551234567'])->assertStatus(422);
        $this->assertSame($party['id'], $dup->json('existing.id'));
        $this->postJson('/api/v1/customers', ['phone' => '0559999999'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertSame($party['id'], collect($this->getJson('/api/v1/customers?q=0551234567')->assertOk()->json('data'))->first()['id']);
    }

    public function test_customer_addresses_are_listed_and_added_with_a_map_pin_and_stay_inside_the_establishment(): void
    {
        Sanctum::actingAs($this->cashier);
        $party = Party::create(['establishment_id' => $this->cashier->establishment_id, 'name' => 'خالد', 'kind' => 'individual', 'phone' => '0561112233', 'is_customer' => true]);
        $this->getJson("/api/v1/customers/{$party->id}/addresses")->assertOk()->assertExactJson(['addresses' => []]);

        // أول عنوان يصير الافتراضي، ومعه الموقع من الخريطة
        $first = $this->postJson("/api/v1/customers/{$party->id}/addresses", ['label' => 'البيت', 'district' => 'النرجس', 'street' => 'طريق الملك سلمان', 'lat' => 24.85, 'lng' => 46.66])
            ->assertCreated()->json('address');
        $this->assertTrue($first['default']);
        $this->assertTrue($first['pin']);
        $this->assertEqualsWithDelta(24.85, $first['lat'], 0.0001);
        $this->postJson("/api/v1/customers/{$party->id}/addresses", ['label' => 'العمل', 'city' => 'الرياض'])->assertCreated();
        $list = $this->getJson("/api/v1/customers/{$party->id}/addresses")->assertOk()->json('addresses');
        $this->assertCount(2, $list);
        $this->assertSame('البيت', $list[0]['label']);
        $this->assertStringContainsString('النرجس', $list[0]['line']);
        $this->postJson("/api/v1/customers/{$party->id}/addresses", ['district' => 'بلا تسمية'])->assertStatus(422)->assertJsonValidationErrors('label');

        // عميل منشأة أخرى غير موجود لهذا الكاشير
        $otherEst = User::where('establishment_id', '!=', $this->cashier->establishment_id)->value('establishment_id');
        if ($otherEst) {
            $foreign = Party::create(['establishment_id' => $otherEst, 'name' => 'غريب', 'kind' => 'individual', 'is_customer' => true]);
            $this->getJson("/api/v1/customers/{$foreign->id}/addresses")->assertNotFound();
            $this->postJson("/api/v1/customers/{$foreign->id}/addresses", ['label' => 'x'])->assertNotFound();
        }
    }

    public function test_sale_total_lists_transfer_accounts_like_the_web_payment_dialog(): void
    {
        Sanctum::actingAs($this->cashier);
        $register = $this->register();
        $bank = FinancialAccount::create(['establishment_id' => $this->cashier->establishment_id, 'name' => 'تحويل الراجحي', 'type' => 'bank', 'bank_name' => 'الراجحي', 'is_active' => true]);
        FinancialAccount::create(['establishment_id' => $this->cashier->establishment_id, 'name' => 'حساب موقوف', 'type' => 'bank', 'is_active' => false]);
        $product = Product::where('name', 'كيبل USB-C')->firstOrFail();

        $data = $this->postJson('/api/v1/pos/total', ['cash_register_id' => $register->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertOk()->json('data');
        $accounts = collect($data['accounts']);
        $row = $accounts->firstWhere('id', $bank->id);
        $this->assertSame('bank', $row['type']);
        $this->assertSame('رقم التحويل', collect($row['req']['fields'])->firstWhere('key', 'reference')['label'] ?? 'رقم التحويل');
        $this->assertNull($accounts->firstWhere('name', 'حساب موقوف'));
    }

    public function test_map_page_opens_for_the_cashier_register_with_its_start_pin_only(): void
    {
        $register = $this->register();
        $this->actingAs($this->cashier)->get(route('pos.map-pick', ['register' => $register->id, 'lat' => 24.7, 'lng' => 46.6]))
            ->assertOk()->assertSee('mpBox', false)->assertSee('[24.7,46.6]', false)->assertSee(__('تأكيد الموقع'));
        $this->actingAs($this->cashier)->get(route('pos.map-pick', ['register' => 999999]))->assertNotFound();
    }
}
