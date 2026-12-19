<?php

namespace Tests\Feature;

use App\Mailbox\ImapConnection;
use App\Mailbox\InboxSync;
use App\Mailbox\MailService;
use App\Mailbox\MimeMessage;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private FakeTransport $smtp;

    private FakeImap $imap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        MailService::$transport = $this->smtp = new FakeTransport;
        $this->imap = new FakeImap;
        MailService::$imapFactory = fn () => $this->imap;
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        MailService::$transport = null;
        MailService::$imapFactory = null;
        parent::tearDown();
    }

    private function account(array $extra = []): MailAccount
    {
        $this->actingAs($this->owner)->post(route('mail-accounts.store'), $extra + [
            'provider' => 'gmail', 'from_name' => 'متجر سبيل', 'from_address' => 'Sales@Sabeel.test', 'username' => 'sales@sabeel.test', 'secret' => 'app-pass-123',
            'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'imap_enabled' => '1', 'imap_host' => 'imap.gmail.com', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'imap_scope' => 'related',
        ])->assertRedirect(route('mail-accounts.index'))->assertSessionHasNoErrors();

        return MailAccount::latest('id')->first();
    }

    private function invoice(): Invoice
    {
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->first();
        $party->update(['email' => 'client@example.com']);
        $data = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated()->json();

        return Invoice::findOrFail($data['id']);
    }

    private function purchaseOrder(string $then = 'send'): PurchaseOrder
    {
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->actingAs($this->owner)->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id, 'location_id' => Location::orderBy('id')->first()->id, 'then' => $then,
            'items' => [['product_id' => $product->id, 'quantity' => 3, 'unit_cost' => 10]],
        ])->assertRedirect();

        return PurchaseOrder::latest('id')->first();
    }

    public function test_settings_page_and_account_is_stored_encrypted_and_checked(): void
    {
        $this->actingAs($this->owner)->get(route('mail-accounts.index'))->assertOk()->assertSee(__('لم يُربط بريد بعد'));
        $a = $this->account();
        $this->assertSame('sales@sabeel.test', $a->from_address);
        $this->assertSame('ok', $a->status);
        $this->assertSame(['connect', 'select', 'logout'], $this->imap->calls);
        $this->assertNotSame('app-pass-123', DB::table('mail_accounts')->where('id', $a->id)->value('secret'));
        $this->assertSame('app-pass-123', $a->secret);
        $this->actingAs($this->owner)->get(route('mail-accounts.index'))->assertOk()->assertSee('sales@sabeel.test')->assertDontSee('app-pass-123');

        // تعديل بلا كلمة مرور يُبقي المحفوظة، والبريد الافتراضي الثاني مرفوض
        $this->actingAs($this->owner)->put(route('mail-accounts.update', $a), ['provider' => 'gmail', 'from_name' => 'سبيل', 'from_address' => 'sales@sabeel.test', 'username' => 'sales@sabeel.test',
            'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'imap_enabled' => '0'])->assertSessionHasNoErrors();
        $this->assertSame('app-pass-123', $a->fresh()->secret);
        $this->actingAs($this->owner)->post(route('mail-accounts.store'), ['provider' => 'smtp', 'from_name' => 'x', 'from_address' => 'x@sabeel.test', 'username' => 'x', 'secret' => 'y',
            'smtp_host' => 'mail.sabeel.test', 'smtp_port' => 465, 'smtp_encryption' => 'ssl'])->assertSessionHasErrors('branch_id');
    }

    public function test_branch_account_is_used_for_its_documents(): void
    {
        $default = $this->account();
        $branch = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->first();
        $own = $this->account(['branch_id' => $branch->id, 'from_address' => 'branch@sabeel.test', 'username' => 'branch@sabeel.test']);
        $this->assertTrue(MailAccount::for($this->owner->establishment_id, $branch->id)->is($own));
        $this->assertTrue(MailAccount::for($this->owner->establishment_id, 999999)->is($default));
        $this->assertTrue(MailAccount::for($this->owner->establishment_id)->is($default));
    }

    public function test_invoice_is_emailed_with_pdf_and_message_id(): void
    {
        $this->account();
        $inv = $this->invoice();
        $this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->assertSee(__('إرسال بالبريد'))->assertSee('client@example.com');

        $this->actingAs($this->owner)->post(route('invoices.email', $inv), [
            'to' => 'client@example.com, Boss@Example.com', 'cc' => '', 'subject' => 'فاتورة {number}', 'body' => "مرحبًا {name}\nالرابط {link}", 'attach' => '1',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $m = MailMessage::where('document_type', 'invoice')->where('document_id', $inv->id)->firstOrFail();
        $this->assertSame('sent', $m->status);
        $this->assertSame(['client@example.com', 'boss@example.com'], $m->recipients);
        $this->assertSame($inv->party_id, $m->party_id);
        $this->assertSame('فاتورة '.$inv->number, $m->subject);
        $this->assertStringContainsString($inv->party->name, $m->body);
        $this->assertStringContainsString('/i/'.$inv->public_token, $m->body);

        $email = $this->smtp->sent[0];
        $this->assertSame('sales@sabeel.test', $email->getFrom()[0]->getAddress());
        $this->assertSame($m->message_id, $email->getHeaders()->get('Message-ID')->getId());
        $this->assertCount(1, $email->getAttachments());
        $this->assertSame($inv->number.'.pdf', $email->getAttachments()[0]->getFilename());
        $this->assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());
        $this->assertStringContainsString($inv->number, $email->getHtmlBody());
    }

    public function test_failure_is_logged_and_retry_sends(): void
    {
        $this->account();
        $inv = $this->invoice();
        $this->smtp->fail = 'Expected response code "235" but got code "535", with message "535-5.7.8 Username and Password not accepted"';
        $this->actingAs($this->owner)->post(route('invoices.email', $inv), ['to' => 'client@example.com', 'subject' => 's', 'body' => 'b', 'attach' => '0'])->assertSessionHas('error');
        $m = MailMessage::latest('id')->first();
        $this->assertSame('failed', $m->status);
        $this->assertStringContainsString(__('كلمة مرور التطبيق'), $m->error);
        $this->actingAs($this->owner)->get(route('mail.index', ['tab' => 'failed']))->assertOk()->assertSee($m->subject);

        $this->smtp->fail = null;
        $this->actingAs($this->owner)->post(route('mail.retry', $m))->assertSessionHas('status');
        $this->assertSame('sent', $m->fresh()->status);
        $this->assertSame(2, $m->fresh()->attempts);
        $this->assertCount(1, $this->smtp->sent);
    }

    public function test_supplier_reply_is_received_into_the_thread_with_attachment(): void
    {
        $a = $this->account();
        $po = $this->purchaseOrder();
        $po->supplier->update(['email' => 'supplier@vendor.test']);
        $this->actingAs($this->owner)->post(route('purchase-orders.email', $po), ['to' => 'supplier@vendor.test', 'subject' => 'أمر شراء', 'body' => 'مرفق', 'attach' => '1'])->assertSessionHas('status');
        $out = MailMessage::where('document_type', 'purchase_order')->firstOrFail();

        $this->imap->uidvalidity = 7;
        $this->imap->messages = [
            11 => self::raw('supplier@vendor.test', 'Re: أمر شراء', "تم الاستلام، والتوريد يوم الأحد.\n> مرفق", $out->message_id, true),
            12 => self::raw('stranger@spam.test', 'عرض خاص', 'رسالة غير مرتبطة'),
            13 => self::raw('Supplier@Vendor.test', 'كشف حسابنا', 'رسالة جديدة من المورد'),
        ];
        $this->assertSame(2, app(InboxSync::class)->sync($a->fresh()));
        $reply = MailMessage::where('direction', 'in')->where('kind', 'reply')->firstOrFail();
        $this->assertSame($out->thread_id, $reply->thread_id);
        $this->assertSame($po->party_id, $reply->party_id);
        $this->assertSame('purchase_order', $reply->document_type);
        $this->assertSame($po->id, $reply->document_id);
        $this->assertStringContainsString('التوريد يوم الأحد', $reply->body);
        $this->assertSame('عرض_السعر.pdf', preg_replace('/^\d+-/', '', basename($reply->attachments[0]['path'])));
        $this->assertSame('عرض السعر.pdf', $reply->attachments[0]['name']);
        Storage::disk('local')->assertExists($reply->attachments[0]['path']);
        $this->assertNull(MailMessage::where('from_address', 'stranger@spam.test')->first());
        $other = MailMessage::where('subject', 'كشف حسابنا')->firstOrFail();
        $this->assertSame($po->party_id, $other->party_id);
        $this->assertSame(13, (int) $a->fresh()->imap_last_uid);

        // لا تكرار في الجلب التالي، وتظهر في الوارد والسلسلة، ويُحمَّل المرفق
        $this->assertSame(0, app(InboxSync::class)->sync($a->fresh()));
        $this->actingAs($this->owner)->get(route('mail.index'))->assertOk()->assertSee('Re: أمر شراء');
        $this->actingAs($this->owner)->get(route('mail.show', $reply))->assertOk()->assertSee('التوريد يوم الأحد')->assertSee($po->number)->assertSee('عرض السعر.pdf');
        $this->assertNotNull($reply->fresh()->read_at);
        // PDF يُعرض في معاينة الصفحة (inline)، و?download=1 تنزيل
        $this->assertStringStartsWith('inline', $this->actingAs($this->owner)->get(route('mail.file', [$reply, 0]))->assertOk()->assertHeader('content-type', 'application/pdf')->headers->get('content-disposition'));
        $this->assertStringStartsWith('attachment', $this->actingAs($this->owner)->get(route('mail.file', [$reply, 0, 'download' => 1]))->headers->get('content-disposition'));
        $this->actingAs($this->owner)->get(route('mail.show', $reply))->assertSee('data-preview data-preview-group="mail"', false);

        // الرد من السلسلة يحمل In-Reply-To وReferences
        $this->actingAs($this->owner)->post(route('mail.reply', $reply), ['body' => 'شكرًا لكم'])->assertSessionHas('status');
        $email = end($this->smtp->sent);
        $this->assertSame(['supplier@vendor.test'], array_map(fn ($x) => $x->getAddress(), $email->getTo()));
        $this->assertSame($reply->message_id, $email->getHeaders()->get('In-Reply-To')->getId());
        $this->assertContains($out->message_id, $email->getHeaders()->get('References')->getIds());
        $this->assertSame('Re: أمر شراء', $email->getSubject());
        $this->assertSame($out->thread_id, MailMessage::latest('id')->first()->thread_id);
    }

    public function test_mime_parser_decodes_encoded_headers_bodies_and_html_only(): void
    {
        $raw = "From: =?UTF-8?B?2YXZiNix2K8=?= <A@B.test>\r\nTo: x@y.test, \"Ali, Co\" <c@d.test>\r\nSubject: =?UTF-8?B?2LHYrw==?= =?UTF-8?Q?_=D8=B9=D9=84=D9=89?=\r\nMessage-ID: <abc@b.test>\r\n"
            ."Content-Type: multipart/alternative; boundary=\"zz\"\r\n\r\n--zz\r\nContent-Type: text/html; charset=windows-1256\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n<p>=E3=D1=CD=C8=C7</p><br>line2\r\n--zz--\r\n";
        $m = MimeMessage::parse($raw);
        $this->assertSame('رد على', $m->subject());
        $this->assertSame([['address' => 'a@b.test', 'name' => 'مورد']], $m->addresses('from'));
        $this->assertSame(['x@y.test', 'c@d.test'], array_column($m->addresses('to'), 'address'));
        $this->assertSame('abc@b.test', $m->messageId());
        $this->assertSame("مرحبا\nline2", $m->text);
    }

    public function test_auto_send_purchase_order_and_statement_link(): void
    {
        $this->account();
        $this->actingAs($this->owner)->put(route('mail-accounts.templates'), ['auto' => ['purchase_order' => '1', 'invoice' => '0']] + $this->templatePayload())->assertSessionHasNoErrors();
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $supplier->update(['email' => 'auto@vendor.test']);
        $po = $this->purchaseOrder();
        $auto = MailMessage::where('document_type', 'purchase_order')->where('document_id', $po->id)->get();
        $this->assertCount(1, $auto);
        $this->assertTrue($auto[0]->automatic);
        $this->assertSame(['auto@vendor.test'], $auto[0]->recipients);

        // كشف الحساب: يُنشأ الرابط العام عند الإرسال فقط
        $supplier->forceFill(['statement_token' => null])->save();
        $this->actingAs($this->owner)->get(route('parties.show', $supplier))->assertOk();
        $this->assertNull($supplier->fresh()->statement_token);
        $this->actingAs($this->owner)->post(route('parties.email', $supplier), ['to' => 'auto@vendor.test', 'subject' => 'كشف', 'body' => 'الرابط: {link}', 'attach' => '1'])->assertSessionHas('status');
        $token = $supplier->fresh()->statement_token;
        $this->assertNotNull($token);
        $st = MailMessage::where('kind', 'statement')->firstOrFail();
        $this->assertStringContainsString('/st/'.$token, $st->body);
        $this->assertSame('sent', $st->status);
    }

    public function test_production_rejects_internal_mail_hosts(): void
    {
        $check = fn (string $host) => (new \ReflectionMethod(\App\Http\Controllers\MailAccountController::class, 'publicHost'))->invoke(null, $host);
        $this->assertTrue($check('127.0.0.1')); // خارج الإنتاج لا يُفحص
        $this->app['env'] = 'production';
        $this->assertFalse($check('127.0.0.1'));
        $this->assertFalse($check('10.0.0.5'));
        $this->assertFalse($check('localhost'));
        $this->assertTrue($check('8.8.8.8'));
    }

    public function test_other_establishment_cannot_open_messages(): void
    {
        $this->account();
        $inv = $this->invoice();
        $this->actingAs($this->owner)->post(route('invoices.email', $inv), ['to' => 'client@example.com', 'subject' => 's', 'body' => 'b']);
        $m = MailMessage::firstOrFail();
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->where('role', 'owner')->first();
        if (! $other) {
            $this->markTestSkipped('لا توجد منشأة ثانية في بيانات التجربة');
        }
        $this->actingAs($other)->get(route('mail.show', $m))->assertNotFound();
        $this->actingAs($other)->post(route('mail.retry', $m))->assertNotFound();
    }

    private function templatePayload(): array
    {
        return ['templates' => collect(\App\Mailbox\Documents::TEMPLATES)->map(fn ($t) => ['subject' => $t['subject'], 'body' => $t['body']])->all()];
    }

    private static function raw(string $from, string $subject, string $body, ?string $inReplyTo = null, bool $attach = false): string
    {
        $h = "From: {$from}\r\nTo: sales@sabeel.test\r\nSubject: =?UTF-8?B?".base64_encode($subject)."?=\r\nMessage-ID: <".uniqid('m', true)."@vendor.test>\r\nDate: Mon, 30 Nov 2026 10:00:00 +0300\r\nMIME-Version: 1.0\r\n";
        if ($inReplyTo) {
            $h .= "In-Reply-To: <{$inReplyTo}>\r\nReferences: <{$inReplyTo}>\r\n";
        }
        if (! $attach) {
            return $h."Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($body));
        }

        return $h."Content-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n--b1\r\n"
            ."Content-Type: application/pdf; name=\"=?UTF-8?B?".base64_encode('عرض السعر.pdf')."?=\"\r\nContent-Disposition: attachment; filename*=utf-8''".rawurlencode('عرض السعر.pdf')."\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .chunk_split(base64_encode('%PDF-1.4 test'))."--b1--\r\n";
    }
}

class FakeTransport extends AbstractTransport
{
    /** @var list<Email> */
    public array $sent = [];

    public ?string $fail = null;

    protected function doSend(SentMessage $message): void
    {
        if ($this->fail) {
            throw new RuntimeException($this->fail);
        }
        $this->sent[] = $message->getOriginalMessage();
    }

    public function __toString(): string
    {
        return 'fake://';
    }
}

class FakeImap implements ImapConnection
{
    public array $calls = [];

    public int $uidvalidity = 1;

    /** @var array<int, string> */
    public array $messages = [];

    public function connect(string $username, string $password): void
    {
        $this->calls[] = 'connect';
    }

    public function selectInbox(): array
    {
        $this->calls[] = 'select';

        return ['uidvalidity' => $this->uidvalidity, 'exists' => count($this->messages)];
    }

    public function search(string $criteria): array
    {
        if (preg_match('/^UID (\d+):\*$/', $criteria, $m)) {
            $uids = array_filter(array_keys($this->messages), fn ($u) => $u >= (int) $m[1]);

            return $uids ? array_values($uids) : [max(array_keys($this->messages) ?: [0])];
        }

        return array_keys($this->messages);
    }

    public function fetch(int $uid, int $max = 15_000_000): ?string
    {
        return $this->messages[$uid] ?? null;
    }

    public function logout(): void
    {
        $this->calls[] = 'logout';
    }
}
