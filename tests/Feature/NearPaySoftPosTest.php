<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\TerminalTransaction;
use App\Models\User;
use App\Payments\Terminals\NearPay;
use App\Payments\Terminals\TerminalManager;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** الدفع بالبطاقة على جوال الموظف عبر نير باي Terminal SDK (TAS-4030) */
class NearPaySoftPosTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private PaymentTerminal $terminal;

    private string $key = '';

    private const CLIENT = '7c2f8a51-3b6d-4e1f-9a0c-5d4e3b2a1f00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 100]);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->firstOrFail();
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $this->key);
        $this->terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->terminal->update(['integration' => 'integrated', 'driver' => 'nearpay', 'terminal_id' => 'PS239210', 'cash_register_id' => $this->register->id, 'is_active' => true,
            'connection' => ['np_env' => 'sandbox', 'np_login' => 'jwt', 'np_owner' => 'client', 'np_uuid' => self::CLIENT, 'np_key' => $this->key]]);
    }

    private function start(float $amount = 80)
    {
        Sanctum::actingAs($this->cashier);

        return $this->postJson("/api/v1/softpos/terminals/{$this->terminal->id}", ['cash_register_id' => $this->register->id, 'amount' => $amount]);
    }

    private function approve(string $uuid, array $extra = [])
    {
        return $this->postJson("/api/v1/softpos/$uuid/result", $extra + ['status' => 'approved', 'rrn' => '601234567890', 'auth_code' => 'A1B2C3', 'card_scheme' => 'mada', 'masked_pan' => '446404******1234', 'amount' => 80, 'raw' => ['intent' => $uuid]]);
    }

    private function sell(float $amount, ?string $uuid)
    {
        $p = Product::where('price', '>', 0)->firstOrFail();
        $p->update(['price' => $amount]);

        return $this->postJson('/api/v1/pos/sales', ['cash_register_id' => $this->register->id, 'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => $amount, 'payment_terminal_id' => $this->terminal->id, 'terminal_transaction' => $uuid]]]);
    }

    public function test_server_signs_the_terminal_login_jwt_as_nearpay_documents_it(): void
    {
        $jwt = NearPay::jwt($this->terminal);
        [$h, $p, $sig] = explode('.', $jwt);
        $dec = fn ($s) => base64_decode(strtr($s, '-_', '+/'));
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode($dec($h), true));
        $this->assertSame(['ops' => 'auth', 'client_uuid' => self::CLIENT, 'terminal_id' => 'PS239210'], json_decode($dec($p), true)['data']);
        $public = openssl_pkey_get_details(openssl_pkey_get_private($this->key))['key'];
        $this->assertSame(1, openssl_verify("$h.$p", $dec($sig), $public, OPENSSL_ALGO_SHA256));

        // لوحة التاجر في نير باي تستخدم merchant_uuid بدل client_uuid
        $this->terminal->update(['connection' => ['np_owner' => 'merchant'] + $this->terminal->connection]);
        $this->assertArrayHasKey('merchant_uuid', json_decode($dec(explode('.', NearPay::jwt($this->terminal->fresh()))[1]), true)['data']);
    }

    public function test_app_sees_the_terminal_and_pays_on_the_phone_then_the_invoice_keeps_the_card_type_and_reference(): void
    {
        Sanctum::actingAs($this->cashier);
        $p = Product::where('price', '>', 0)->firstOrFail();
        $terminals = $this->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $p->id, 'quantity' => 1]]])->assertOk()->json('data.terminals');
        $row = collect($terminals)->firstWhere('id', $this->terminal->id);
        $this->assertSame('nearpay', $row['softpos']);
        $this->assertSame('PS239210', $row['tid']);

        $start = $this->start(80)->assertOk()->assertJsonPath('data.minor', 8000)->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.nearpay.environment', 'sandbox')->assertJsonPath('data.nearpay.tid', 'PS239210')->assertJsonPath('data.nearpay.login', 'jwt');
        $this->assertNotEmpty($start->json('data.nearpay.jwt'));
        $this->assertStringNotContainsString('PRIVATE KEY', $start->getContent());
        $uuid = $start->json('data.uuid');

        // قبل نتيجة الجهاز لا تصدر الفاتورة
        $this->sell(80, $uuid)->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->approve($uuid)->assertOk()->assertJsonPath('data.approved', true)->assertJsonPath('data.card_label', 'مدى');
        // النتيجة المكررة بعد انقطاع لا تكرر الحركة
        $this->approve($uuid)->assertOk();
        $this->assertSame(1, CashMovement::where('reference', '601234567890')->count());

        $this->sell(80, $uuid)->assertCreated();
        $invoice = Invoice::latest('id')->firstOrFail();
        $pay = $invoice->payments()->sole();
        $this->assertSame('601234567890', $pay->reference);
        $this->assertSame($this->terminal->id, $pay->payment_terminal_id);
        $this->assertEquals(['card_scheme' => 'mada', 'masked_pan' => '446404******1234', 'auth_code' => 'A1B2C3', 'terminal_transaction' => $uuid, 'provider' => 'nearpay'], $pay->meta);
        $this->assertSame('شبكة — مدى •••• 1234', $pay->methodLabel(['card' => 'شبكة']));
        $this->assertSame($invoice->id, TerminalTransaction::where('uuid', $uuid)->value('source_id'));
        // العملية نفسها لا تُستخدم في فاتورة ثانية
        $this->sell(80, $uuid)->assertUnprocessable();
    }

    public function test_declined_or_cancelled_card_does_not_issue_the_invoice(): void
    {
        $before = (int) CashMovement::max('id');
        $uuid = $this->start(80)->json('data.uuid');
        $this->postJson("/api/v1/softpos/$uuid/result", ['status' => 'declined', 'response_code' => '116', 'message' => 'رصيد غير كافٍ'])->assertOk()->assertJsonPath('data.approved', false);
        $this->sell(80, $uuid)->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame(0, CashMovement::where('id', '>', $before)->where('payment_terminal_id', $this->terminal->id)->count());

        // الموافقة بلا رقم عملية لا تُقبل
        $other = $this->start(80)->json('data.uuid');
        $this->postJson("/api/v1/softpos/$other/result", ['status' => 'approved'])->assertUnprocessable()->assertJsonValidationErrors('rrn');
    }

    public function test_a_charge_whose_invoice_failed_is_reversed_with_an_opposite_movement(): void
    {
        $before = (int) CashMovement::max('id');
        $uuid = $this->start(80)->json('data.uuid');
        $this->approve($uuid)->assertOk();
        $this->postJson("/api/v1/softpos/$uuid/reverse", ['message' => 'لم تصدر الفاتورة'])->assertOk()->assertJsonPath('data.status', 'reversed');
        $this->postJson("/api/v1/softpos/$uuid/reverse")->assertOk(); // المكرر لا يكرر الحركة
        $moves = CashMovement::where('id', '>', $before)->where('payment_terminal_id', $this->terminal->id)->get();
        $this->assertSame(['in', 'out'], $moves->pluck('direction')->sort()->values()->all());
        $this->assertEqualsWithDelta(0, $moves->sum(fn ($m) => $m->direction === 'in' ? $m->amount : -$m->amount), 0.001);
        $this->sell(80, $uuid)->assertUnprocessable();

        // عملية صدرت بها فاتورة لا تُعكس (تُسترد)
        $paid = $this->start(80)->json('data.uuid');
        $this->approve($paid, ['rrn' => '601234567891'])->assertOk();
        $this->sell(80, $paid)->assertCreated();
        $this->postJson("/api/v1/softpos/$paid/reverse")->assertUnprocessable();
    }

    public function test_refund_needs_approval_and_cannot_exceed_what_was_paid(): void
    {
        $uuid = $this->start(80)->json('data.uuid');
        $this->approve($uuid)->assertOk();
        $this->sell(80, $uuid)->assertCreated();
        $this->postJson("/api/v1/softpos/$uuid/refund", ['amount' => 30])->assertForbidden();

        Sanctum::actingAs(User::where('email', 'manager@lfeen.test')->firstOrFail());
        $refund = $this->postJson("/api/v1/softpos/$uuid/refund", ['amount' => 30])->assertOk()
            ->assertJsonPath('data.type', 'refund')->assertJsonPath('data.minor', 3000)->assertJsonPath('data.refund_of', $uuid)->json('data.uuid');
        $this->postJson("/api/v1/softpos/$refund/result", ['status' => 'approved', 'rrn' => '701234567890', 'card_scheme' => 'mada', 'masked_pan' => '446404******1234', 'amount' => 30])
            ->assertOk()->assertJsonPath('data.approved', true);
        $out = CashMovement::where('reference', '701234567890')->sole();
        $this->assertSame('out', $out->direction);
        $this->assertSame('sale_return', $out->category);
        $this->assertSame(Invoice::latest('id')->value('id'), TerminalTransaction::where('uuid', $refund)->value('source_id'));

        $this->postJson("/api/v1/softpos/$uuid/refund", ['amount' => 60])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson("/api/v1/softpos/$uuid/refund", ['amount' => 50])->assertOk();
    }

    public function test_otp_login_needs_no_server_key_and_an_incomplete_jwt_setup_is_refused(): void
    {
        $this->terminal->update(['connection' => ['np_login' => 'otp', 'np_env' => 'production']]);
        $this->start()->assertOk()->assertJsonPath('data.nearpay.login', 'otp')->assertJsonPath('data.nearpay.jwt', null)->assertJsonPath('data.nearpay.environment', 'production');

        $this->terminal->update(['connection' => ['np_login' => 'jwt']]);
        $this->start()->assertUnprocessable()->assertJsonValidationErrors('amount');
    }

    public function test_nearpay_terminal_works_from_the_staff_app_or_the_customer_screen_and_only_inside_its_establishment(): void
    {
        $manager = app(TerminalManager::class);
        $this->assertTrue($manager->runsOnApp($this->terminal));
        $this->assertTrue($manager->bridged($this->terminal));

        // نقطة البيع على الموقع تعرضه «شبكة — على شاشة العميل» فقط (TAS-4036)، وبلا شاشة عميل فيها قارئ يُرفض البدء
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('شبكة — على شاشة العميل');
        $this->actingAs($this->cashier)->postJson(route('terminals.bridge.start', $this->terminal), ['cash_register_id' => $this->register->id, 'amount' => 10])
            ->assertUnprocessable()->assertJsonPath('errors.amount.0', __('شاشة العميل غير متصلة. شغّلها أو اختر طريقة دفع أخرى.'));

        // جهاز منشأة أخرى غير موجود لهذا الكاشير، وعملية غيره ممنوعة
        $foreign = PaymentTerminal::whereNotIn('branch_id', $this->cashier->establishment->branches()->pluck('id'))->first();
        if ($foreign) {
            $foreign->update(['integration' => 'integrated', 'driver' => 'nearpay']);
            Sanctum::actingAs($this->cashier);
            $this->postJson("/api/v1/softpos/terminals/{$foreign->id}", ['cash_register_id' => $this->register->id, 'amount' => 10])->assertNotFound();
        }
        $uuid = $this->start()->json('data.uuid');
        Sanctum::actingAs(User::where('email', 'manager@lfeen.test')->firstOrFail());
        $this->approve($uuid)->assertForbidden();
    }

    public function test_merchant_sets_up_the_nearpay_terminal_and_the_key_is_validated_kept_and_never_shown(): void
    {
        $owner = User::where('role', 'owner')->where('establishment_id', $this->cashier->establishment_id)->firstOrFail();
        $base = $this->terminal->only(['branch_id', 'cash_register_id', 'settlement_account_id']) + ['name' => 'جوال الكاشير', 'terminal_id' => 'PS100200', 'integration' => 'integrated', 'driver' => 'nearpay', 'receipt_print' => 'pos', 'is_active' => 1];

        $this->actingAs($owner)->post(route('manage.store', 'terminal'), $base + ['connection' => ['np_login' => 'jwt', 'np_uuid' => self::CLIENT]])->assertSessionHasErrors('connection.np_key');
        $this->actingAs($owner)->post(route('manage.store', 'terminal'), $base + ['connection' => ['np_login' => 'jwt', 'np_uuid' => self::CLIENT, 'np_key' => 'not a key']])->assertSessionHasErrors('connection.np_key');
        $this->actingAs($owner)->post(route('manage.store', 'terminal'), $base + ['connection' => ['np_env' => 'sandbox', 'np_login' => 'jwt', 'np_owner' => 'client', 'np_uuid' => self::CLIENT, 'np_key' => $this->key]])->assertSessionHasNoErrors();
        $t = PaymentTerminal::where('terminal_id', 'PS100200')->sole();
        $this->assertTrue(NearPay::ready($t));
        $this->assertStringNotContainsString('PRIVATE KEY', (string) DB::table('payment_terminals')->where('id', $t->id)->value('connection')); // مشفّر

        // التعديل بلا مفتاح يبقي المحفوظ، والصفحة لا تعرضه
        $this->actingAs($owner)->put(route('manage.update', ['terminal', $t->id]), $base + ['connection' => ['np_env' => 'production', 'np_login' => 'jwt', 'np_uuid' => self::CLIENT]])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertSame('production', $t->connection['np_env']);
        $this->assertStringContainsString('PRIVATE KEY', $t->connection['np_key']);
        $this->actingAs($owner)->get(route('registers'))->assertOk()->assertSee('connection[np_key]', false)->assertDontSee('PRIVATE KEY');
    }
}
