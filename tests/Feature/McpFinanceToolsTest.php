<?php

namespace Tests\Feature;

use App\Mailbox\MailService;
use App\Mcp\Access;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/** TAS-3628: المساعد محاسب ومسؤول مشتريات ويرسل البريد — بخدمات النظام نفسها، وبموافقة التاجر، وبلا بيانات العملاء */
class McpFinanceToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        MailService::$transport = new McpFakeTransport;
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        MailService::$transport = null;
        parent::tearDown();
    }

    private function connect(string $template = 'full'): array
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's'];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'template' => $template, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');

        return [$token, McpGrant::latest('id')->first()];
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => (bool) $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse($r['error'], $name.': '.json_encode($r['data'], JSON_UNESCAPED_UNICODE));

        return $r['data'];
    }

    private function names(string $token): array
    {
        return collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->pluck('name')->all();
    }

    private function setAccess(McpGrant $grant, array $modes, array $unlocks = []): void
    {
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['access' => $modes + array_fill_keys(array_keys(Access::SECTIONS), 'off'), 'unlocks' => $unlocks])->assertSessionHas('status');
        auth()->logout();
    }

    private function leaf(string $type): LedgerAccount
    {
        return LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('type', $type)->where('is_group', false)->where('is_active', true)->orderBy('code')->firstOrFail();
    }

    private function customer(): Party
    {
        return Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
    }

    public function test_sections_and_templates_expose_the_finance_tools(): void
    {
        [$token] = $this->connect('full');
        $names = $this->names($token);
        foreach (['list_ledger_accounts', 'get_financial_statement', 'save_journal_entry', 'save_voucher', 'list_invoices', 'list_suppliers', 'save_purchase_order', 'send_email', 'list_mail', 'save_product', 'update_prices'] as $tool) {
            $this->assertContains($tool, $names);
        }
        [$designer] = $this->connect('designer');
        $this->assertEmpty(array_intersect(['get_financial_statement', 'save_journal_entry', 'send_email', 'list_suppliers'], $this->names($designer)));
        // قالب المحاسب: يقرأ ويرحّل بموافقة التاجر
        [$acct, $grant] = $this->connect('accountant');
        $this->assertContains('save_journal_entry', $this->names($acct));
        $this->assertSame('approve', $grant->mode('accounting'));
        $this->assertSame('approve', $grant->mode('mail'));
    }

    public function test_connections_saved_before_the_new_sections_follow_their_template(): void
    {
        [$token, $grant] = $this->connect('full');
        $old = array_diff_key($grant->access, array_flip(['accounting', 'purchases', 'mail']));
        $grant->forceFill(['access' => $old])->save();
        $this->assertSame('write', $grant->fresh()->mode('accounting'));
        $this->assertContains('send_email', $this->names($token));
        // كل الأقسام بموافقتي ← الجديدة بموافقتي أيضًا
        $grant->forceFill(['access' => array_map(fn ($m) => $m === 'write' ? 'approve' : $m, $old)])->save();
        $this->assertSame('approve', $grant->fresh()->mode('mail'));
        // بلا قالب (اختيار يدوي للأقسام) ← الجديدة مخفية حتى يفتحها المالك
        $grant->forceFill(['access' => $old, 'template' => null])->save();
        $this->assertSame('off', $grant->fresh()->mode('accounting'));
        $this->assertNotContains('send_email', $this->names($token));
    }

    public function test_statements_come_from_the_books(): void
    {
        [$token] = $this->connect('full');
        $accounts = $this->ok($token, 'list_ledger_accounts', ['leaves' => true])['accounts'];
        $this->assertNotEmpty($accounts);
        $this->assertFalse(collect($accounts)->contains('group', true));
        $is = $this->ok($token, 'get_financial_statement', ['statement' => 'income_statement']);
        $this->assertArrayHasKey('net_profit', $is);
        $tb = $this->ok($token, 'get_financial_statement', ['statement' => 'trial_balance']);
        $this->assertEqualsWithDelta($tb['totals']['closing_debit'], $tb['totals']['closing_credit'], 0.01);
        $bs = $this->ok($token, 'get_financial_statement', ['statement' => 'balance_sheet']);
        $this->assertTrue($bs['balanced']);
        $this->assertArrayHasKey('diff', $this->ok($token, 'get_vat_summary'));
        $this->assertSame('customers', $this->ok($token, 'get_receivables', ['side' => 'customers'])['side']);
        $this->assertTrue($this->tool($token, 'get_financial_statement', ['statement' => 'income_statement', 'from' => '2026-13-01'])['error']);
        // التاريخ المرحَّل مرفوض مهما كان اليوم (كان 2026-13-01 يُقبل يوم 1 يناير 2027 لأنه يساوي اليوم)
        $this->assertTrue($this->tool($token, 'get_financial_statement', ['statement' => 'income_statement', 'from' => '2026-02-30', 'to' => '2026-12-31'])['error']);
    }

    public function test_journal_entry_dry_run_post_undo_and_reverse(): void
    {
        [$token, $grant] = $this->connect('full');
        $expense = $this->leaf('expense');
        $cash = $this->leaf('asset');
        $before = JournalEntry::count();
        $lines = [['account' => $expense->code, 'debit' => 150], ['account' => $cash->code, 'credit' => 150]];

        $dry = $this->ok($token, 'save_journal_entry', ['description' => 'إيجار المستودع', 'lines' => $lines, 'dry_run' => true]);
        $this->assertTrue($dry['dry_run']);
        $this->assertSame(150, (int) $dry['total']);
        $this->assertSame($before, JournalEntry::count());

        // غير متوازن: يُرفض ولا يبقى في السجل شيء
        $bad = $this->tool($token, 'save_journal_entry', ['description' => 'خطأ', 'lines' => [['account' => $expense->code, 'debit' => 150], ['account' => $cash->code, 'credit' => 100]]]);
        $this->assertTrue($bad['error']);
        $this->assertSame(0, McpChange::where('tool', 'save_journal_entry')->count());

        $res = $this->ok($token, 'save_journal_entry', ['description' => 'إيجار المستودع', 'reference' => 'R-7', 'lines' => $lines]);
        $this->assertSame('applied', $res['status']);
        $entry = JournalEntry::where('reference', 'R-7')->firstOrFail();
        $this->assertSame($this->owner->establishment_id, $entry->establishment_id);
        $this->assertSame('manual', $entry->kind);
        $this->assertEquals(150, (float) $entry->total);

        $got = $this->ok($token, 'get_journal_entry', ['entry' => $entry->number]);
        $this->assertCount(2, $got['lines']);

        // التراجع يعكس القيد بقيد مقابل
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertSame('reversed', $entry->fresh()->status);
        $this->assertTrue(JournalEntry::where('reversal_of_id', $entry->id)->exists());

        // عكس قيد آخر بالأداة، ولا يُتراجع عن العكس
        $res2 = $this->ok($token, 'save_journal_entry', ['description' => 'قيد ثانٍ', 'reference' => 'R-8', 'lines' => $lines]);
        $second = JournalEntry::where('reference', 'R-8')->firstOrFail();
        $rev = $this->ok($token, 'reverse_journal_entry', ['entry' => $second->number, 'reason' => 'خطأ في المبلغ']);
        $this->assertSame('reversed', $second->fresh()->status);
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $rev['change_id']])['error']);
        // القيد التلقائي لا يُعكس هنا
        $auto = JournalEntry::where('establishment_id', $this->owner->establishment_id)->where('kind', 'auto')->first();
        if ($auto) {
            $this->assertTrue($this->tool($token, 'reverse_journal_entry', ['entry' => $auto->number, 'reason' => 'x'])['error']);
        }
    }

    public function test_approve_mode_waits_for_the_owner(): void
    {
        [$token, $grant] = $this->connect('full');
        $this->setAccess($grant, ['accounting' => 'approve']);
        $expense = $this->leaf('expense');
        $cash = $this->leaf('asset');
        $res = $this->ok($token, 'save_journal_entry', ['description' => 'بانتظار الموافقة', 'reference' => 'P-1', 'lines' => [['account' => $expense->code, 'debit' => 40], ['account' => $cash->code, 'credit' => 40]]]);
        $this->assertSame('pending', $res['status']);
        $this->assertFalse(JournalEntry::where('reference', 'P-1')->exists());

        $change = McpChange::where('public_id', $res['change_id'])->firstOrFail();
        $this->actingAs($this->owner)->post(route('ai-assistants.changes', $change), ['action' => 'approve'])->assertSessionMissing('error');
        $this->assertSame('applied', $change->fresh()->status);
        $this->assertTrue(JournalEntry::where('reference', 'P-1')->exists());
    }

    public function test_voucher_and_purchase_order_through_the_services(): void
    {
        [$token] = $this->connect('full');
        $party = $this->customer();
        $party->update(['balance' => 300]);
        $register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();

        $dry = $this->ok($token, 'save_voucher', ['direction' => 'in', 'party' => $party->public_id, 'register' => $register->public_id, 'amount' => 100, 'method' => 'cash', 'dry_run' => true]);
        $this->assertEquals(200, $dry['balance_after']);
        $this->assertEquals(300, (float) $party->fresh()->balance);
        $res = $this->ok($token, 'save_voucher', ['direction' => 'in', 'party' => $party->public_id, 'register' => $register->public_id, 'amount' => 100, 'method' => 'cash']);
        $this->assertEquals(200, (float) $party->fresh()->balance);
        $this->assertNotEmpty($res['voucher_number']);
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertEquals(300, (float) $party->fresh()->balance);

        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->firstOrFail();
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')->where('has_variants', false)->firstOrFail();
        $this->assertNotEmpty($this->ok($token, 'list_suppliers')['suppliers']);
        $count = PurchaseOrder::count();
        $dry = $this->ok($token, 'save_purchase_order', ['supplier' => $supplier->public_id, 'items' => [['product' => $product->public_id, 'quantity' => 10, 'unit_cost' => 5]], 'dry_run' => true]);
        $this->assertGreaterThanOrEqual(50, $dry['total']);
        $this->assertSame($count, PurchaseOrder::count());
        $res = $this->ok($token, 'save_purchase_order', ['supplier' => $supplier->public_id, 'items' => [['product' => $product->public_id, 'quantity' => 10, 'unit_cost' => 5]]]);
        $po = PurchaseOrder::latest('id')->firstOrFail();
        $this->assertSame('draft', $po->status);
        $this->assertSame($res['order']['number'], $po->number);
        $this->assertSame($po->number, $this->ok($token, 'get_purchase_order', ['order' => $po->number])['number']);
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertSame('cancelled', $po->fresh()->status);
    }

    public function test_email_hides_the_customer_address_and_waits_when_asked(): void
    {
        [$token, $grant] = $this->connect('full');
        $this->assertTrue($this->tool($token, 'send_email', ['party' => $this->customer()->public_id, 'subject' => 'x', 'body' => 'y'])['error']); // لا بريد مربوط
        MailAccount::create(['establishment_id' => $this->owner->establishment_id, 'provider' => 'custom', 'from_name' => 'متجر', 'from_address' => 'sales@lfeen.test', 'username' => 'sales@lfeen.test',
            'secret' => 'x', 'smtp_host' => 'smtp.example.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'is_active' => true]);
        $party = $this->customer();
        $party->update(['email' => 'client@example.com']);

        $dry = $this->ok($token, 'send_email', ['document_type' => 'statement', 'document' => $party->public_id, 'dry_run' => true]);
        $this->assertTrue($dry['dry_run']);
        $this->assertStringNotContainsString('client@example.com', json_encode($dry));
        $this->assertSame(0, MailMessage::count());

        $res = $this->ok($token, 'send_email', ['document_type' => 'statement', 'document' => $party->public_id]);
        $this->assertSame('applied', $res['status']);
        $m = MailMessage::firstOrFail();
        $this->assertSame(['client@example.com'], $m->recipients);
        $this->assertSame($party->id, $m->party_id);
        $this->assertStringNotContainsString('client@example.com', json_encode($res).json_encode(McpChange::latest('id')->first()->after));
        $this->assertStringNotContainsString('client@example.com', json_encode($this->ok($token, 'list_mail')));
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $res['change_id']])['error']);

        // وضع «بموافقتي»: لا يُرسل شيء قبل اعتماد المالك
        $this->setAccess($grant, ['mail' => 'approve']);
        $res = $this->ok($token, 'send_email', ['party' => $party->public_id, 'subject' => 'تذكير بالسداد', 'body' => 'نرجو سداد الرصيد.']);
        $this->assertSame('pending', $res['status']);
        $this->assertSame(1, MailMessage::count());
        $this->actingAs($this->owner)->post(route('ai-assistants.changes', McpChange::where('public_id', $res['change_id'])->first()), ['action' => 'approve'])->assertSessionMissing('error');
        $this->assertSame(2, MailMessage::count());
        $this->assertSame('تذكير بالسداد', MailMessage::latest('id')->first()->subject);
    }

    public function test_invoices_and_ledger_stay_in_the_connection_establishment(): void
    {
        [$token] = $this->connect('full');
        $mine = $this->ok($token, 'list_invoices', ['from' => '2000-01-01']);
        $own = Invoice::where('establishment_id', $this->owner->establishment_id)->whereIn('status', ['issued', 'cancelled'])->count();
        $this->assertSame($own, $mine['total']);
        // اسم العميل محجوب ما دام القفل مغلقًا
        $named = collect($mine['invoices'])->pluck('customer.customer_name')->filter()->reject(fn ($n) => $n === __('[محجوب]'));
        $this->assertCount(0, $named);

        $other = Invoice::where('establishment_id', '!=', $this->owner->establishment_id)->where('status', 'issued')->first();
        if ($other) {
            $this->assertTrue($this->tool($token, 'get_invoice', ['invoice' => $other->number.'-nope'])['error']);
            $this->assertTrue($this->tool($token, 'get_invoice', ['invoice' => $other->public_id])['error']);
        }
        $foreign = LedgerAccount::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($foreign) {
            $this->assertTrue($this->tool($token, 'get_account_statement', ['account' => $foreign->public_id])['error']);
        }
    }
}

class McpFakeTransport extends AbstractTransport
{
    public array $sent = [];

    protected function doSend(SentMessage $message): void
    {
        $this->sent[] = $message;
    }

    public function __toString(): string
    {
        return 'fake://';
    }
}
