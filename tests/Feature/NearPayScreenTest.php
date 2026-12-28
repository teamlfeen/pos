<?php

namespace Tests\Feature;

use App\Http\Controllers\TerminalBridgeController;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\TerminalTransaction;
use App\Models\User;
use App\Payments\Terminals\ScreenCard;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** «شبكة — على شاشة العميل» بنير باي: تطبيق الموظف في وضع شاشة العميل يقرأ البطاقة لنقطة البيع على الموقع (TAS-4036) */
class NearPayScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private PaymentTerminal $terminal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 100]);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->firstOrFail();
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $key);
        $this->terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->terminal->update(['integration' => 'integrated', 'driver' => 'nearpay', 'terminal_id' => 'PS239210', 'cash_register_id' => null, 'is_active' => true,
            'connection' => ['np_env' => 'sandbox', 'np_login' => 'jwt', 'np_owner' => 'client', 'np_uuid' => '7c2f8a51-3b6d-4e1f-9a0c-5d4e3b2a1f00', 'np_key' => $key]]);
    }

    private function screen(?string $reader = 'on', bool $online = true): DisplayPairing
    {
        return DisplayPairing::create([
            'cash_register_id' => $this->register->id, 'origin' => 'pos', 'status' => 'paired', 'paired_at' => now(), 'card_reader' => $reader,
            'token' => Str::random(40), 'secret' => Str::random(48), 'last_seen_at' => $online ? now() : now()->subMinutes(10),
        ]);
    }

    private function start(float $amount = 80)
    {
        return $this->actingAs($this->cashier)->postJson(route('terminals.bridge.start', $this->terminal), ['cash_register_id' => $this->register->id, 'amount' => $amount]);
    }

    private function sell(float $amount, ?string $uuid)
    {
        $p = Product::first();
        $p->update(['price' => $amount]);

        return $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => $amount, 'payment_terminal_id' => $this->terminal->id, 'terminal_transaction' => $uuid]]]);
    }

    public function test_the_screen_reports_its_reader_and_the_pos_offers_card_on_the_customer_screen(): void
    {
        $screen = $this->screen(null);
        // الشاشة تبلّغ عن قارئها مع حالتها
        $this->getJson(route('screens.state', ['secret' => $screen->secret, 'reader' => 'off']));
        $this->assertSame('off', $screen->fresh()->card_reader);
        $this->assertStringContainsString('NFC', ScreenCard::forPos($this->register)['off']);

        $this->getJson(route('screens.state', ['secret' => $screen->secret, 'reader' => 'on']));
        $card = ScreenCard::forPos($this->register);
        $this->assertSame([$this->terminal->id, true, null], [$card['id'], $card['screen'], $card['off']]);
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('tapDlg', false);

        // تحديث الحالة مع كل إرسال للشاشة
        $this->postJson(route('pos.screens.push'), ['register' => $this->register->id, 'state' => ['type' => 'cart']])
            ->assertOk()->assertJsonPath('screen_card.off', null)->assertJsonPath('screen_card.id', $this->terminal->id);
    }

    public function test_the_method_is_disabled_with_its_reason(): void
    {
        // شاشة لفين بلا جهاز نير باي: تظهر معطّلة بسببها
        $this->terminal->update(['is_active' => false]);
        $this->screen('on');
        $this->assertStringContainsString('نير باي', ScreenCard::forPos($this->register)['off']);
        $this->assertNull(ScreenCard::forPos($this->register)['id']);
        $this->terminal->update(['is_active' => true]);

        // الدخول برمز OTP لا يصلح لشاشة العميل
        $this->terminal->update(['connection' => ['np_login' => 'otp']]);
        $this->start()->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->terminal->update(['connection' => ['np_login' => 'jwt']]);
        $this->start()->assertUnprocessable(); // بلا مفتاح التوقيع
    }

    public function test_no_reader_or_offline_screen_refuses_to_start(): void
    {
        DisplayPairing::query()->delete();
        $this->screen('none');
        $this->start()->assertUnprocessable()->assertJsonPath('errors.amount.0', __('جهاز شاشة العميل لا يدعم NFC، فلا يقرأ البطاقات.'));
        DisplayPairing::query()->update(['card_reader' => 'on', 'last_seen_at' => now()->subMinutes(10)]);
        $this->start()->assertUnprocessable()->assertJsonPath('errors.amount.0', __('شاشة العميل غير متصلة. شغّلها أو اختر طريقة دفع أخرى.'));
        $this->assertSame(0, TerminalTransaction::count());
    }

    public function test_the_screen_reads_the_card_reports_stages_and_the_approval_issues_the_invoice(): void
    {
        $screen = $this->screen();
        $start = $this->start(80)->assertOk()->assertJsonPath('terminal.mode', 'screen')->assertJsonPath('minor', 8000);
        $uuid = $start->json('uuid');
        auth()->logout();

        $pay = $this->getJson(route('screens.state', $screen->secret))->assertOk()
            ->assertJsonPath('pay.uuid', $uuid)->assertJsonPath('pay.provider.driver', 'nearpay')
            ->assertJsonPath('pay.provider.nearpay.tid', 'PS239210')->assertJsonPath('pay.provider.nearpay.login', 'jwt')->json('pay');
        $this->assertNotEmpty($pay['provider']['nearpay']['jwt']);
        $this->postJson($pay['stage_url'], ['stage' => 'reading'])->assertStatus(409); // قبل أن تبدأها الشاشة
        $this->postJson($pay['claim_url'], ['nfc' => 'on', 'app' => 'lfeen'])->assertOk();
        foreach (['waiting', 'reading', 'processing'] as $stage) {
            $this->postJson($pay['stage_url'], ['stage' => $stage])->assertOk();
            $this->actingAs($this->cashier)->getJson($start->json('status_url'))->assertJson(['claimed' => true, 'stage' => $stage]);
            auth()->logout();
        }
        $this->postJson($pay['stage_url'], ['stage' => 'hacked'])->assertUnprocessable();

        $this->postJson($pay['result_url'], ['status' => 'approved', 'rrn' => '601234567890', 'auth_code' => 'A1B2C3', 'card_scheme' => 'mada', 'masked_pan' => '446404******1234', 'amount' => 80])
            ->assertOk()->assertJson(['approved' => true]);
        $this->actingAs($this->cashier)->getJson($start->json('status_url'))->assertJson(['status' => 'approved', 'stage' => null, 'card_label' => 'مدى']);

        $payment = Invoice::find($this->sell(80, $uuid)->assertCreated()->json('id'))->payments->first();
        $this->assertSame('601234567890', $payment->reference);
        $this->assertSame(1, CashMovement::where('reference', '601234567890')->count());
        $this->sell(80, $uuid)->assertUnprocessable(); // المرجع لا يُستعمل مرتين
    }

    public function test_a_declined_card_lets_the_cashier_retry_and_a_claimed_attempt_is_awaited_not_duplicated(): void
    {
        $screen = $this->screen();
        $moves = CashMovement::where('payment_terminal_id', $this->terminal->id)->count();
        $first = $this->start(80)->json('uuid');
        // محاولة جديدة قبل أن يبدأ العميل تلغي السابقة
        $second = $this->start(80)->assertOk()->json('uuid');
        $this->assertSame('cancelled', TerminalTransaction::where('uuid', $first)->value('status'));
        auth()->logout();

        $pay = $this->getJson(route('screens.state', $screen->secret))->assertJsonPath('pay.uuid', $second)->json('pay');
        $this->postJson($pay['claim_url'])->assertOk();
        // بدأ العميل: لا تبدأ محاولة أخرى، بل تُنتظر هذه
        $this->start(50)->assertStatus(409)->assertJsonPath('pending.uuid', $second)->assertJsonPath('pending.amount', 80);
        auth()->logout();
        $this->postJson($pay['result_url'], ['status' => 'declined', 'response_code' => '51', 'message' => 'الرصيد غير كافٍ'])->assertOk()->assertJson(['approved' => false]);
        $this->sell(80, $second)->assertUnprocessable();

        // يعدّل الكاشير المبلغ: 50 بالبطاقة والباقي بطريقة أخرى
        $third = $this->start(50)->assertOk()->json('uuid');
        $this->assertSame(50.0, (float) TerminalTransaction::where('uuid', $third)->value('amount'));
        $this->assertSame($moves, CashMovement::where('payment_terminal_id', $this->terminal->id)->count());
    }

    public function test_the_cashier_cancels_after_the_customer_started_and_the_screen_stops_reading(): void
    {
        $screen = $this->screen();
        $start = $this->start(80)->assertOk();
        auth()->logout();
        $pay = $this->getJson(route('screens.state', $screen->secret))->json('pay');
        $this->postJson($pay['claim_url'])->assertOk();
        $this->assertFalse($this->getJson(route('screens.state', $screen->secret))->json('pay.cancel'));

        // الإلغاء للكاشير لا للعميل (BUG-5211): يصل الشاشة، وتبقى العملية معلّقة حتى ترد «أُلغيت»
        $this->actingAs($this->cashier)->postJson($start->json('cancel_url'))->assertOk()->assertJson(['status' => 'pending']);
        auth()->logout();
        $this->assertTrue($this->getJson(route('screens.state', $screen->secret))->json('pay.cancel'));
        $this->postJson($pay['result_url'], ['status' => 'cancelled'])->assertOk();
        $this->actingAs($this->cashier)->getJson($start->json('status_url'))->assertJson(['status' => 'cancelled']);
    }

    public function test_a_cancel_the_device_never_answers_closes_after_the_wait_and_a_late_approval_is_not_recorded(): void
    {
        $screen = $this->screen();
        $start = $this->start(19.5)->assertOk();
        auth()->logout();
        $pay = $this->getJson(route('screens.state', $screen->secret))->json('pay');
        $this->postJson($pay['claim_url'])->assertOk();
        $this->postJson($pay['stage_url'], ['stage' => 'waiting'])->assertOk();

        // BUG-5211: قارئ نير باي لم يفتح، فلا يرد الجهاز على الإلغاء. لا تبقى نقطة البيع على «جارٍ الإلغاء»
        $this->actingAs($this->cashier)->postJson($start->json('cancel_url'))->assertOk()->assertJson(['status' => 'pending']);
        $this->getJson($start->json('status_url'))->assertJson(['status' => 'pending']);
        $this->travel(TerminalBridgeController::CANCEL_WAIT_SECONDS + 1)->seconds();
        $this->getJson($start->json('status_url'))->assertJson(['status' => 'cancelled']);

        // موافقة متأخرة بعد الإقفال: لا تُسجَّل، فتعكسها الشاشة على البطاقة
        auth()->logout();
        $this->postJson($pay['result_url'], ['status' => 'approved', 'rrn' => '601234567891', 'amount' => 19.5])->assertOk()->assertJson(['approved' => false, 'status' => 'cancelled']);
        $this->sell(19.5, $start->json('uuid'))->assertUnprocessable();
    }

    public function test_phone_payments_never_reach_the_customer_screen(): void
    {
        $screen = $this->screen();
        Sanctum::actingAs($this->cashier);
        $this->postJson("/api/v1/softpos/terminals/{$this->terminal->id}", ['cash_register_id' => $this->register->id, 'amount' => 30])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('screens.state', ['secret' => $screen->secret, 'pay' => 'x']))->assertOk()->assertJsonPath('pay', null);
    }
}
