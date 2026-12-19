<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PaymentAttachment;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** طرق الدفع (TAS-2696): النوع ثم الطريقة، ولكل طريقة حقول ومرفقات يطلبها المالك */
class PaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private FinancialAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->bank = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->where('is_active', true)->firstOrFail();
    }

    private function sell(array $payment)
    {
        $p = Product::first();
        $p->update(['price' => 100]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);

        return $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['amount' => 100, ...$payment]]]);
    }

    private function upload(string $kind, ?User $as = null): string
    {
        return $this->actingAs($as ?? $this->cashier)->post(route('payment-attachments.store'), ['kind' => $kind, 'file' => UploadedFile::fake()->image('receipt.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
    }

    public function test_settings_page_groups_methods_by_type_and_saves_type_and_method_rules(): void
    {
        $this->actingAs($this->owner)->get(route('accounts'))->assertOk()
            ->assertSee('طرق الدفع')->assertSee('تحويل بنكي')->assertSee('اشترِ الآن وادفع لاحقًا')->assertSee('شيك')
            ->assertSee($this->bank->name)->assertSee('id="pm-card"', false)->assertSee('رقم التحويل (إجباري)');

        // النوع: كل البنوك تطلب اسم المحوِّل وإيصال التحويل
        $this->put(route('payment-methods.type', 'bank'), ['req' => ['fields' => ['reference' => 'required', 'sender_name' => 'optional', 'card_last4' => 'required'], 'attachments' => ['transfer_receipt' => 'required']]])
            ->assertRedirect()->assertSessionHas('status');
        $types = Establishment::find($this->owner->establishment_id)->settings['payment_types'];
        $this->assertEquals(['fields' => ['reference' => 'required', 'sender_name' => 'optional'], 'attachments' => ['transfer_receipt' => 'required']], $types['bank']); // آخر 4 أرقام ليس من حقول التحويل
        $this->put(route('payment-methods.type', 'nope'))->assertNotFound();

        // الطريقة نفسها: إعداد خاص، ثم «حسب النوع» يعيده null
        $data = $this->bank->only(['type', 'name', 'bank_name', 'iban', 'branch_id']) + ['is_active' => 1];
        $this->put(route('manage.update', ['account', $this->bank->id]), $data + ['req' => ['inherit' => 0, 'fields' => ['reference' => 'optional']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['fields' => ['reference' => 'optional']], $this->bank->fresh()->requirements);
        $this->put(route('manage.update', ['account', $this->bank->id]), $data + ['req' => ['inherit' => 1, 'fields' => ['reference' => 'optional']]])->assertSessionHasNoErrors();
        $this->assertNull($this->bank->fresh()->requirements);

        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->put(route('payment-methods.terminal', $terminal), ['req' => ['inherit' => 0, 'fields' => ['card_last4' => 'required'], 'attachments' => ['card_slip' => 'optional']]])->assertRedirect();
        $this->assertEquals(['fields' => ['card_last4' => 'required'], 'attachments' => ['card_slip' => 'optional']], $terminal->fresh()->requirements);
        $this->get('/settings/accounts')->assertRedirect('/settings/payment-methods');
        $this->actingAs($this->cashier)->get(route('accounts'))->assertForbidden();
    }

    public function test_pos_sale_requires_the_method_fields_and_attachments_and_keeps_them(): void
    {
        $this->bank->update(['requirements' => ['fields' => ['reference' => 'required', 'sender_name' => 'required', 'payer_phone' => 'optional'], 'attachments' => ['transfer_receipt' => 'required']]]);
        $pay = ['method' => 'transfer', 'financial_account_id' => $this->bank->id, 'reference' => 'TRX-77'];

        $this->sell($pay)->assertUnprocessable()->assertJsonValidationErrors('payments');
        $msg = $this->sell($pay + ['details' => ['sender_name' => 'خالد']])->json('errors.payments.0');
        $this->assertStringContainsString('إيصال التحويل', $msg);
        $this->sell($pay + ['details' => ['sender_name' => 'خالد', 'payer_phone' => '123'], 'attachments' => ['transfer_receipt' => $this->upload('transfer_receipt')]])
            ->assertJsonValidationErrors('payments'); // جوال غير صحيح
        // مرفق مستخدم آخر لا يُقبل
        $this->sell($pay + ['details' => ['sender_name' => 'خالد'], 'attachments' => ['transfer_receipt' => $this->upload('transfer_receipt', $this->owner)]])->assertJsonValidationErrors('payments');

        $att = $this->upload('transfer_receipt');
        $res = $this->sell($pay + ['details' => ['sender_name' => 'خالد', 'payer_phone' => '٠٥٥١٢٣٤٥٦٧', 'card_last4' => '1234'], 'attachments' => ['transfer_receipt' => $att]])->assertCreated();
        $invoice = Invoice::where('number', $res->json('number'))->firstOrFail();
        $m = CashMovement::findOrFail($invoice->payments()->value('cash_movement_id'));
        $this->assertEquals(['sender_name' => 'خالد', 'payer_phone' => '0551234567'], $m->details); // ترتيب مفاتيح JSON يختلف في MySQL // ما لا تطلبه الطريقة لا يُحفظ
        $this->assertSame('TRX-77', $m->reference);
        $a = PaymentAttachment::where('public_id', $att)->firstOrFail();
        $this->assertSame($m->id, $a->cash_movement_id);
        Storage::disk('local')->assertExists($a->path);

        // تظهر في الفاتورة وسجل الحركات، والمرفق يُفتح للمنشأة فقط
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('اسم المحوِّل')->assertSee('خالد')->assertSee($a->url(), false)
            ->assertSee('data-preview="image"', false); // المرفق يُعاين في نافذة
        $this->get(route('cash.index'))->assertOk()->assertSee('إيصال التحويل');
        $this->get($a->url())->assertOk();
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->get($a->url())->assertNotFound();
        }
        // المرفق المربوط لا يُستخدم مرة ثانية
        $this->sell($pay + ['details' => ['sender_name' => 'خالد'], 'attachments' => ['transfer_receipt' => $att]])->assertJsonValidationErrors('payments');
    }

    public function test_owner_can_make_the_transfer_reference_optional_and_the_default_still_requires_it(): void
    {
        $this->sell(['method' => 'transfer', 'financial_account_id' => $this->bank->id])->assertJsonValidationErrors('payments');
        $this->bank->update(['requirements' => ['fields' => ['reference' => 'optional']]]);
        $this->sell(['method' => 'transfer', 'financial_account_id' => $this->bank->id])->assertCreated();

        // النوع يطلب جوال الدافع في النقد
        $est = Establishment::find($this->owner->establishment_id);
        $est->forceFill(['settings' => ['payment_types' => ['cash' => ['fields' => ['payer_phone' => 'required']]]] + ($est->settings ?? [])])->save();
        $this->sell(['method' => 'cash'])->assertJsonValidationErrors('payments');
        $this->sell(['method' => 'cash', 'details' => ['payer_phone' => '0551234567']])->assertCreated();
    }

    public function test_pos_receives_each_method_rules_and_groups_bnpl(): void
    {
        $this->bank->update(['requirements' => ['attachments' => ['transfer_receipt' => 'required']]]);
        $html = $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('"transfer_receipt"', $html);
        $this->assertStringContainsString('payment-attachments', $html);
        $this->assertStringContainsString("__('اشترِ الآن وادفع لاحقًا')", $html);
    }

    public function test_receipt_voucher_takes_fields_and_uploaded_files(): void
    {
        $this->bank->update(['requirements' => ['fields' => ['reference' => 'required', 'transfer_date' => 'required'], 'attachments' => ['transfer_receipt' => 'required']]]);
        $client = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $base = ['direction' => 'in', 'party_id' => $client->id, 'cash_register_id' => $this->register->id, 'method' => 'transfer', 'amount' => 50, 'financial_account_id' => $this->bank->id];

        $this->actingAs($this->owner)->post(route('vouchers.store'), $base)->assertSessionHasErrors(['reference', 'details.transfer_date', 'attachments.transfer_receipt']);
        $this->post(route('vouchers.store'), $base + ['reference' => 'T-1', 'details' => ['transfer_date' => now()->addDays(3)->toDateString()], 'attachments' => ['transfer_receipt' => UploadedFile::fake()->image('r.png')]])
            ->assertSessionHasErrors('details.transfer_date'); // تاريخ في المستقبل
        $this->post(route('vouchers.store'), $base + ['reference' => 'T-1', 'details' => ['transfer_date' => now()->toDateString()], 'attachments' => ['transfer_receipt' => UploadedFile::fake()->image('r.png')]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $m = CashMovement::where('category', 'customer_payment')->latest('id')->firstOrFail();
        $this->assertSame(now()->toDateString(), $m->details['transfer_date']);
        $this->assertSame(1, $m->attachments()->count());
        $this->get(route('vouchers.index'))->assertOk()->assertSee('data-pay-req', false);
    }

    public function test_api_lists_the_payment_method_tree_and_collection_checks_rules(): void
    {
        $this->bank->update(['requirements' => ['fields' => ['reference' => 'required', 'sender_name' => 'required'], 'attachments' => ['transfer_receipt' => 'optional']]]);
        $collector = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'محصّل', 'email' => 'col@test.sa', 'role' => 'employee',
            'role_id' => Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مندوب توصيل')->value('id'), 'password' => 'Pass@1234', 'phone' => '0550003333']);
        $collector->branches()->attach($this->register->branch_id);
        $client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-PM', 'name' => 'عميل الطرق', 'phone' => '0551119999', 'is_customer' => true, 'balance' => 300]);
        Sanctum::actingAs($collector);

        $tree = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'));
        $this->assertSame('cash', $tree->first()['type']);
        $bank = collect($tree->firstWhere('type', 'bank')['methods'])->firstWhere('id', $this->bank->id);
        $this->assertSame('transfer', $bank['method']);
        $this->assertSame(['reference', 'sender_name'], array_column($bank['fields'], 'key'));
        $this->assertSame([false], array_column($bank['attachments'], 'required'));
        $this->assertNotNull($this->getJson('/api/v1/customers/'.$client->public_id.'/account')->json('data.collect.accounts.0.fields'));

        $url = '/api/v1/customers/'.$client->public_id.'/payments';
        $this->postJson($url, ['method' => 'transfer', 'amount' => 40, 'financial_account_id' => $this->bank->id, 'reference' => 'X1'])->assertJsonValidationErrors('details.sender_name');
        $att = $this->postJson('/api/v1/payment-attachments', ['kind' => 'transfer_receipt', 'file' => UploadedFile::fake()->create('r.pdf', 20, 'application/pdf')])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/payment-attachments', ['kind' => 'nope', 'file' => UploadedFile::fake()->image('a.jpg')])->assertJsonValidationErrors('kind');
        $id = $this->postJson($url, ['method' => 'transfer', 'amount' => 40, 'financial_account_id' => $this->bank->id, 'reference' => 'X1', 'details' => ['sender_name' => 'نورة'], 'attachments' => ['transfer_receipt' => $att]])
            ->assertCreated()->json('data.id');
        $this->assertSame(['sender_name' => 'نورة'], CashMovement::find($id)->details);
        $this->assertSame($id, PaymentAttachment::where('public_id', $att)->value('cash_movement_id'));
    }
}
