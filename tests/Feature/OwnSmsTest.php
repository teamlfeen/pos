<?php

namespace Tests\Feature;

use App\Models\MessageLog;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\OwnSms;
use App\Services\Outbox;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** مزوّد الرسائل الخاص بالتاجر (TAS-3868): الربط والتجربة، والإرسال من حسابه، والرجوع للمنصة، وتحكم المنصة */
class OwnSmsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{token: string, sender: string}> */
    private array $sent = [];

    private bool $ownFails = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        // مزوّد المنصة، ورصيد رسائل المنشأة صفر: الثانوية لا تُرسل عبر المنصة
        PlatformSetting::put('sms', ['driver' => 'madar', 'key' => Crypt::encryptString('platform-key'), 'sender' => 'LFEEN', 'url' => null]);
        PlatformSetting::put('messaging', ['price' => ['sms' => 0.1, 'whatsapp' => 0.06, 'call' => 0.3], 'cost' => ['sms' => 0.04, 'whatsapp' => 0.03, 'call' => 0.2], 'basic_daily' => 2, 'low_alert' => 5, 'packs' => []]);
        Http::fake(function (HttpRequest $r) {
            $token = substr((string) $r->header('Authorization')[0], 7);
            if (str_ends_with($r->url(), '/send')) {
                $this->sent[] = ['token' => $token, 'sender' => (string) $r['senderName']];

                return $this->ownFails && $token === 'merchant-key' ? Http::response(['message' => 'Sender not approved'], 422) : Http::response(['ok' => true]);
            }

            return Http::response(['data' => ['balance' => 420]]);
        });
    }

    private function owner(): User
    {
        return User::where('email', 'admin@lfeen.test')->first();
    }

    private function connect(): void
    {
        $this->actingAs($this->owner())->put(route('message-credits.provider'), ['driver' => 'madar', 'key' => 'merchant-key', 'sender' => 'MyStore', 'fallback' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_merchant_connects_a_provider_that_works_only_after_a_successful_test(): void
    {
        $est = $this->owner()->establishment;
        $this->connect();

        $est->refresh();
        $this->assertSame('pending', OwnSms::state($est));
        $this->assertNotSame('merchant-key', $est->settings['sms']['key']);
        $this->assertSame('merchant-key', Crypt::decryptString($est->settings['sms']['key']));
        // قبل التجربة: الثانوية لا تُرسل (لا رصيد) ولا تمر بمزوّد التاجر
        $this->assertFalse(Outbox::send($est, '0551112222', 'تذكير', 'review_request'));

        $page = $this->get(route('message-credits.show'))->assertOk()->assertSee('data-own-sms="pending"', false)->assertSee('رسالة تجريبية للتفعيل')->assertDontSee('merchant-key');

        $this->post(route('message-credits.provider.test'), ['phone' => '0551112222'])->assertSessionHas('status');
        $this->assertSame(['token' => 'merchant-key', 'sender' => 'MyStore'], end($this->sent));
        $this->assertSame('active', OwnSms::state($est->refresh()));

        // الثانوية تُرسل من حسابه بلا رصيد ولا خصم، وتظهر في السجل «من مزوّدك»
        $this->sent = [];
        $this->assertTrue(Outbox::send($est, '0551112222', 'تذكير', 'review_request'));
        $this->assertSame([['token' => 'merchant-key', 'sender' => 'MyStore']], $this->sent);
        $log = MessageLog::query()->latest('id')->first();
        $this->assertSame(['own', 'sent', 0.0, 0.0], [$log->provider, $log->status, (float) $log->cost, (float) $log->platform_cost]);
        $this->assertTrue(Outbox::canSend($est, 'review_request'));
        $this->get(route('message-credits.show'))->assertSee('data-own-sms="active"', false)->assertSee('data-log-own', false)->assertSee('420 رسالة');
    }

    public function test_changing_the_sender_needs_a_new_test_and_a_blank_key_keeps_the_saved_one(): void
    {
        $est = $this->owner()->establishment;
        $this->connect();
        $this->post(route('message-credits.provider.test'), ['phone' => '0551112222']);
        $this->assertSame('active', OwnSms::state($est->refresh()));

        // حفظ بلا تغيير يُبقي التفعيل
        $this->put(route('message-credits.provider'), ['driver' => 'madar', 'sender' => 'MyStore', 'fallback' => 1])->assertSessionHasNoErrors();
        $this->assertSame('active', OwnSms::state($est->refresh()));

        $this->put(route('message-credits.provider'), ['driver' => 'madar', 'sender' => 'MyShop', 'fallback' => 1])->assertSessionHasNoErrors();
        $est->refresh();
        $this->assertSame('pending', OwnSms::state($est));
        $this->assertSame('merchant-key', OwnSms::settings($est)['key']);

        // اسم المرسل بالعربية أو أطول من 11 حرفًا مرفوض، وتغيير المزوّد يطلب مفتاحه
        $this->put(route('message-credits.provider'), ['driver' => 'madar', 'sender' => 'متجري'])->assertSessionHasErrors('sender');
        $this->put(route('message-credits.provider'), ['driver' => 'madar', 'sender' => 'VeryLongSenderName'])->assertSessionHasErrors('sender');
        $this->put(route('message-credits.provider'), ['driver' => 'taqnyat', 'sender' => 'MyShop'])->assertSessionHasErrors('key');

        $this->delete(route('message-credits.provider.remove'))->assertRedirect();
        $this->assertSame('none', OwnSms::state($est->refresh()));
    }

    public function test_a_failing_provider_falls_back_to_the_platform_unless_the_merchant_turned_it_off(): void
    {
        $est = $this->owner()->establishment;
        $this->connect();
        $this->post(route('message-credits.provider.test'), ['phone' => '0551112222']);
        $this->ownFails = true;

        // رمز الدخول (أساسية) يصل عبر المنصة بحدها المجاني
        $this->sent = [];
        $this->assertTrue(Outbox::send($est->refresh(), '0551112222', '1234', 'login_code'));
        $this->assertSame(['merchant-key', 'platform-key'], array_column($this->sent, 'token'));
        $this->assertSame([['own', 'failed'], [null, 'sent']], MessageLog::query()->latest('id')->limit(2)->get()->reverse()->map(fn ($l) => [$l->provider, $l->status])->values()->all());

        $this->put(route('message-credits.provider'), ['driver' => 'madar', 'sender' => 'MyStore', 'fallback' => 0]);
        $this->sent = [];
        $this->assertFalse(Outbox::send($est->refresh(), '0551112222', '1234', 'login_code'));
        $this->assertSame(['merchant-key'], array_column($this->sent, 'token'));
    }

    public function test_the_platform_blocks_own_providers_for_everyone_or_for_one_store(): void
    {
        $est = $this->owner()->establishment;
        $this->connect();
        $this->post(route('message-credits.provider.test'), ['phone' => '0551112222']);
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->first();

        $this->actingAs($admin, 'platform')->get(route('admin.sms.edit'))->assertOk()->assertSee('data-own-sms="on"', false)->assertSee('1 منشأة ربطت مزوّدها');
        $this->put(route('admin.sms.own'), ['allowed' => 0])->assertRedirect();
        $this->assertFalse(OwnSms::platformAllowed());
        $this->assertSame('blocked', OwnSms::state($est->refresh()));
        $this->assertNull(OwnSms::active($est));
        $this->actingAs($this->owner())->get(route('message-credits.show'))->assertSee('data-own-sms="blocked"', false)->assertSee('data-own-blocked', false)->assertDontSee('data-own-edit', false);
        $this->put(route('message-credits.provider'), ['driver' => 'madar', 'sender' => 'MyStore'])->assertForbidden();

        // الرسائل تعود إلى المنصة، والربط محفوظ فيعود عند السماح
        $this->sent = [];
        $this->assertTrue(Outbox::send($est, '0551112222', '1234', 'login_code'));
        $this->assertSame(['platform-key'], array_column($this->sent, 'token'));
        PlatformSetting::put('sms_own', ['allowed' => true]);
        $this->assertSame('active', OwnSms::state($est->refresh()));

        // ضابط المنشأة يمنعها وحدها مع سبب يراه التاجر
        PosControls::set($est, ['own_sms' => false], 'مراجعة اسم المرسل', $admin);
        $this->assertSame('blocked', OwnSms::state($est->refresh()));
        $this->actingAs($this->owner())->get(route('message-credits.show'))->assertSee('data-platform-lock="own_sms"', false)->assertSee('مراجعة اسم المرسل');
        $this->post(route('message-credits.provider.test'), ['phone' => '0551112222'])->assertForbidden();
    }
}
