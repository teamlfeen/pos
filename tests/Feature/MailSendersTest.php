<?php

namespace Tests\Feature;

use App\Mail\AccountNotice;
use App\Mail\PlatformTransport;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Notifications\SubscriptionEnding;
use App\Support\MailSenders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** عناوين بريد الإرسال من لوحة المنصة (TAS-3942) */
class MailSendersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['mail.from.address' => 'noreply@pos.roydigi.com', 'mail.from.name' => 'LFEEN', 'platform.support_email' => 'help@lfeen.com']);
        $answer = fn (array $data) => Http::response(['Status' => 0, 'Answer' => array_map(fn ($d) => ['data' => $d], $data)]);
        Http::fake(function ($req) use ($answer) {
            parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);

            return match ([$q['name'] ?? '', $q['type'] ?? '']) {
                ['lfeen.com', 'MX'] => $answer(['5 mail.roydigi.com.']),
                ['lfeen.com', 'TXT'] => $answer(['"google-site-verification=x"', '"v=spf1 include:roydigi.com" " mx ~all"']),
                ['_dmarc.lfeen.com', 'TXT'] => $answer(['"v=DMARC1; p=quarantine;"']),
                default => $answer([]),
            };
        });
    }

    private function admin(): static
    {
        return $this->actingAs(PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail(), 'platform');
    }

    private function form(array $over = []): array
    {
        return array_replace_recursive([
            'domain' => 'lfeen.com', 'name' => 'نظام لفين | LFEEN System', 'dkim' => 'mail',
            'purposes' => ['account' => ['local' => 'no-reply'], 'billing' => ['local' => 'billing', 'password' => 'bill-pass'], 'support' => ['local' => 'support'], 'orders' => ['local' => 'orders']],
            'smtp' => ['host' => 'mail.roydigi.com', 'port' => 465, 'scheme' => 'smtps', 'username' => 'no-reply@lfeen.com', 'password' => 'main-pass'],
        ], $over);
    }

    /** @return list<Email> */
    private function sent(): array
    {
        return collect(Mail::mailer('array')->getSymfonyTransport()->messages())->map->getOriginalMessage()->all();
    }

    private function last(): Email
    {
        $all = $this->sent();

        return end($all);
    }

    public function test_without_a_domain_mail_keeps_the_env_sender_and_the_purpose_headers_never_leave(): void
    {
        Mail::raw('x', fn ($m) => MailSenders::tag($m->to('a@example.com')->subject('s'), 'support', 'متجر'));
        $m = $this->last();
        $this->assertSame('noreply@pos.roydigi.com', $m->getFrom()[0]->getAddress());
        $this->assertFalse($m->getHeaders()->has(MailSenders::HEADER));
        $this->assertFalse($m->getHeaders()->has(MailSenders::STORE_HEADER));
    }

    public function test_admin_saves_the_addresses_and_each_kind_of_mail_leaves_from_its_purpose_with_the_right_reply_to(): void
    {
        $this->admin()->get(route('admin.mail.edit'))->assertOk()->assertSee('من ملف البيئة')->assertDontSee('سجلات النطاق');
        $this->admin()->put(route('admin.mail.update'), $this->form())->assertRedirect()->assertSessionHas('status');
        $this->assertTrue(MailSenders::on());

        // الحساب والأمان: رسالة بيانات الدخول
        Mail::to('owner@example.com')->send(new AccountNotice('رمز', 'سارة', ['سطر'], code: '123456'));
        $m = $this->last();
        $this->assertSame('no-reply@lfeen.com', $m->getFrom()[0]->getAddress());
        $this->assertSame('نظام لفين | LFEEN System', $m->getFrom()[0]->getName());
        $this->assertSame([], $m->getReplyTo());

        // الدعم: رمز الشكوى، والرد إلى صندوق الدعم
        Mail::raw('رمز', fn ($msg) => MailSenders::tag($msg->to('c@example.com')->subject('s'), 'support'));
        $m = $this->last();
        $this->assertSame('support@lfeen.com', $m->getFrom()[0]->getAddress());
        $this->assertSame('help@lfeen.com', $m->getReplyTo()[0]->getAddress());

        // رسالة المتجر لعميله: باسم المتجر، والرد إلى بريد تواصله
        Mail::raw('رد', fn ($msg) => MailSenders::tag($msg->to('c@example.com')->subject('s'), 'orders', 'كوكي مي', 'hi@cookieme.sa'));
        $m = $this->last();
        $this->assertSame('orders@lfeen.com', $m->getFrom()[0]->getAddress());
        $this->assertSame('كوكي مي', $m->getFrom()[0]->getName());
        $this->assertSame('hi@cookieme.sa', $m->getReplyTo()[0]->getAddress());
        $this->assertFalse($m->getHeaders()->has(MailSenders::REPLY_HEADER));

        // الفواتير والاشتراك من صنف الإشعار
        $email = (new Email)->from('noreply@pos.roydigi.com')->to('o@example.com')->text('x');
        MailSenders::apply($email, ['__laravel_notification' => SubscriptionEnding::class]);
        $this->assertSame('billing@lfeen.com', $email->getFrom()[0]->getAddress());

        foreach ($this->sent() as $m) {
            $raw = $m->toString();
            $this->assertStringNotContainsString('roydigi', $m->getHeaders()->get('From')->getBodyAsString());
            $this->assertStringNotContainsStringIgnoringCase('sabeel', $raw);
        }
    }

    public function test_passwords_are_stored_encrypted_kept_when_empty_and_the_address_password_logs_in_as_that_address(): void
    {
        $this->admin()->put(route('admin.mail.update'), $this->form())->assertRedirect();
        $saved = PlatformSetting::get('mail');
        $this->assertSame('main-pass', Crypt::decryptString($saved['smtp']['password']));
        $this->assertSame('bill-pass', Crypt::decryptString($saved['purposes']['billing']['password']));
        $page = $this->admin()->get(route('admin.mail.edit'))->assertOk()->assertSee('billing@lfeen.com')->assertSee('سجلات النطاق')->getContent();
        $this->assertStringNotContainsString('main-pass', $page);
        $this->assertStringNotContainsString('bill-pass', $page);

        $c = MailSenders::credentials('billing@lfeen.com');
        $this->assertSame(['billing@lfeen.com', 'bill-pass', 'mail.roydigi.com', 465, 'smtps'], [$c['username'], $c['password'], $c['host'], $c['port'], $c['scheme']]);
        $c = MailSenders::credentials('no-reply@lfeen.com');
        $this->assertSame(['no-reply@lfeen.com', 'main-pass'], [$c['username'], $c['password']]);

        // الحقول الفارغة تبقي المحفوظ، و«احذفها» يرجع العنوان إلى الحساب العام
        $form = $this->form(['smtp' => ['password' => ''], 'purposes' => ['billing' => ['password' => '']]]);
        $this->admin()->put(route('admin.mail.update'), $form)->assertRedirect();
        $this->assertSame('bill-pass', MailSenders::credentials('billing@lfeen.com')['password']);
        $this->assertSame('main-pass', MailSenders::credentials('no-reply@lfeen.com')['password']);
        $form['purposes']['billing']['forget'] = 1;
        $this->admin()->put(route('admin.mail.update'), $form)->assertRedirect();
        $this->assertSame('no-reply@lfeen.com', MailSenders::credentials('billing@lfeen.com')['username']);

        // بلا خادم في اللوحة: دخول ملف البيئة
        $this->admin()->put(route('admin.mail.update'), $this->form(['smtp' => ['host' => '', 'port' => '', 'scheme' => '', 'username' => '', 'password' => '']]))->assertRedirect();
        $this->assertNull(MailSenders::credentials('no-reply@lfeen.com'));
    }

    public function test_the_platform_transport_falls_back_to_the_env_mailer_without_panel_smtp(): void
    {
        $before = count($this->sent());
        (new PlatformTransport('array'))->send((new Email)->from('no-reply@lfeen.com')->to('a@example.com')->subject('s')->text('x'));
        $this->assertCount($before + 1, $this->sent());
    }

    public function test_a_failing_panel_login_falls_back_to_the_env_sender_but_the_test_message_reports_it(): void
    {
        $this->admin()->put(route('admin.mail.update'), $this->form(['smtp' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'smtp']]))->assertRedirect();
        $before = count($this->sent());
        $email = (new Email)->from(new \Symfony\Component\Mime\Address('no-reply@lfeen.com', 'نظام لفين'))->to('a@example.com')->subject('رمز')->text('123456');
        (new PlatformTransport('array'))->send($email);
        $this->assertCount($before + 1, $this->sent());
        $this->assertSame('noreply@pos.roydigi.com', $this->last()->getFrom()[0]->getAddress());
        $this->assertSame('نظام لفين', $this->last()->getFrom()[0]->getName());

        $email = (new Email)->from('no-reply@lfeen.com')->to('a@example.com')->subject('s')->text('x');
        $email->getHeaders()->addTextHeader(MailSenders::STRICT_HEADER, '1');
        $this->expectException(\Symfony\Component\Mailer\Exception\TransportExceptionInterface::class);
        (new PlatformTransport('array'))->send($email);
    }

    public function test_an_empty_domain_is_taken_from_the_server_account_and_the_page_warns_while_addresses_are_off(): void
    {
        $this->admin()->get(route('admin.mail.edit'))->assertOk()->assertSee('العناوين أدناه غير مفعّلة لأن النطاق فارغ')->assertSee('noreply@pos.roydigi.com');
        // بلاغ حسن: حفظ العنوان والاسم بلا نطاق كان يُتجاهل فتبقى الرسائل من عنوان ملف البيئة
        $this->admin()->put(route('admin.mail.update'), $this->form(['domain' => '', 'purposes' => ['account' => ['local' => 'noreply', 'name' => 'LFEEN']], 'smtp' => ['username' => 'noreply@lfeen.com']]))->assertRedirect()->assertSessionHas('status');
        $this->assertSame('lfeen.com', MailSenders::settings()['domain']);
        $this->assertSame(['noreply@lfeen.com', 'LFEEN', null], MailSenders::sender('account'));
        $this->admin()->get(route('admin.mail.edit'))->assertOk()->assertDontSee('العناوين أدناه غير مفعّلة');

        // بلا خادم في اللوحة لا يُخمَّن نطاق
        $this->admin()->put(route('admin.mail.update'), $this->form(['domain' => '', 'smtp' => ['host' => '', 'port' => '', 'scheme' => '', 'username' => '', 'password' => '']]))->assertRedirect();
        $this->assertNull(MailSenders::settings()['domain']);
    }

    public function test_a_purpose_address_the_server_rejects_is_sent_from_the_general_account(): void
    {
        $this->admin()->put(route('admin.mail.update'), $this->form())->assertRedirect();
        $manager = new class(app()) extends \Illuminate\Mail\MailManager
        {
            public array $tried = [];

            public function createSymfonyTransport(array $config)
            {
                return new class($this) implements \Symfony\Component\Mailer\Transport\TransportInterface
                {
                    public function __construct(private $manager) {}

                    public function send(\Symfony\Component\Mime\RawMessage $message, ?\Symfony\Component\Mailer\Envelope $envelope = null): ?\Symfony\Component\Mailer\SentMessage
                    {
                        $from = $message->getHeaders()->get('From')->getAddresses()[0]->getAddress();
                        $this->manager->tried[] = $from;
                        if ($from !== 'no-reply@lfeen.com') {
                            throw new \Symfony\Component\Mailer\Exception\TransportException('553 5.7.1 Sender address rejected: not owned by user no-reply@lfeen.com');
                        }

                        return new \Symfony\Component\Mailer\SentMessage($message, $envelope ?? \Symfony\Component\Mailer\Envelope::create($message));
                    }

                    public function __toString(): string
                    {
                        return 'fake';
                    }
                };
            }
        };
        $this->app->instance('mail.manager', $manager);
        $email = (new Email)->from(new \Symfony\Component\Mime\Address('orders@lfeen.com', 'متجر'))->to('a@example.com')->subject('s')->text('x');
        $sent = (new PlatformTransport('array'))->send($email);
        $this->assertSame(['orders@lfeen.com', 'no-reply@lfeen.com'], $manager->tried);
        $this->assertSame('no-reply@lfeen.com', $sent->getOriginalMessage()->getHeaders()->get('From')->getAddresses()[0]->getAddress());
        $this->assertSame('متجر', $sent->getOriginalMessage()->getHeaders()->get('From')->getAddresses()[0]->getName());
    }

    public function test_validation_rejects_a_bad_domain_or_local_part_and_requires_the_smtp_password_once(): void
    {
        $this->admin()->put(route('admin.mail.update'), $this->form(['domain' => 'https://lfeen.com']))->assertSessionHasErrors('domain');
        $this->admin()->put(route('admin.mail.update'), $this->form(['purposes' => ['account' => ['local' => 'no reply@']]]))->assertSessionHasErrors('purposes.account.local');
        $this->admin()->put(route('admin.mail.update'), $this->form(['smtp' => ['password' => '']]))->assertSessionHasErrors('smtp.password');
        $this->assertFalse(MailSenders::on());
    }

    public function test_the_admin_sends_a_test_message_from_each_purpose(): void
    {
        $this->admin()->put(route('admin.mail.update'), $this->form())->assertRedirect();
        foreach (['account' => 'no-reply', 'billing' => 'billing', 'support' => 'support', 'orders' => 'orders'] as $p => $local) {
            $this->admin()->post(route('admin.mail.test'), ['purpose' => $p, 'email' => 'qa@example.com'])->assertRedirect()->assertSessionHas('status');
            $m = $this->last();
            $this->assertSame($local.'@lfeen.com', $m->getFrom()[0]->getAddress());
            $this->assertSame('qa@example.com', $m->getTo()[0]->getAddress());
        }
        $this->assertSame('متجر تجريبي', $m->getFrom()[0]->getName());
        $this->admin()->post(route('admin.mail.test'), ['purpose' => 'other', 'email' => 'qa@example.com'])->assertSessionHasErrors('purpose');
    }

    public function test_hidden_direction_marks_copied_with_an_address_are_removed(): void
    {
        // عنوان منسوخ من نص عربي يحمل حروف اتجاه لا تُرى (U+200E وU+202A وU+202C)، فيرفضه التحقق لولا التنظيف
        $this->admin()->put(route('admin.mail.update'), $this->form())->assertRedirect();
        $this->admin()->post(route('admin.mail.test'), ['purpose' => 'account', 'email' => "\u{202A}\u{200E}fatmh161@gmail.com\u{00A0}\u{202C}"])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame('fatmh161@gmail.com', $this->last()->getTo()[0]->getAddress());
        $this->assertSame("a\u{200E}b", (new \App\Http\Middleware\CleanEmailInput)->handle(request()->duplicate(['note' => "a\u{200E}b"]), fn ($r) => $r->input('note')));
    }

    public function test_the_domain_records_are_read_over_https_and_cached(): void
    {
        $dns = MailSenders::dns('lfeen.com');
        $this->assertSame(['mail.roydigi.com'], $dns['mx']);
        $this->assertSame('v=spf1 include:roydigi.com mx ~all', $dns['spf']);
        $this->assertSame('v=DMARC1; p=quarantine;', $dns['dmarc']);
        $this->assertNull($dns['dkim']);
        $this->assertFalse($dns['failed']);
        Http::assertSentCount(4);
        MailSenders::dns('lfeen.com');
        Http::assertSentCount(4);

        $this->admin()->put(route('admin.mail.update'), $this->form())->assertRedirect();
        $this->admin()->get(route('admin.mail.edit'))->assertOk()->assertSee('v=spf1 include:roydigi.com mx ~all')->assertSee('غير موجود');
    }

    public function test_the_page_is_for_admins_with_the_integrations_permission(): void
    {
        $this->get(route('admin.mail.edit'))->assertRedirect();
        $this->admin()->get(route('admin.settings'))->assertOk()->assertSee(route('admin.mail.edit'));
    }
}
