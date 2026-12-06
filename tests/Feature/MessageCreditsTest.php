<?php

namespace Tests\Feature;

use App\Models\MessageCreditMove;
use App\Models\MessageLog;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\MessageCredits;
use App\Services\Outbox;
use App\Services\StoreCustomers;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** الرسائل الأساسية والثانوية ورصيد المنشأة (TAS-2883) */
class MessageCreditsTest extends TestCase
{
    use RefreshDatabase;

    private array $paymentResult = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
    }

    private function owner(): User
    {
        return User::where('email', 'admin@sabeel.test')->first();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function pricing(array $over = []): void
    {
        PlatformSetting::put('messaging', $over + ['price' => ['sms' => 0.1, 'whatsapp' => 0.06, 'call' => 0.3], 'cost' => ['sms' => 0.04, 'whatsapp' => 0.03, 'call' => 0.2],
            'basic_daily' => 2, 'low_alert' => 5, 'packs' => [['amount' => 50, 'bonus' => 0], ['amount' => 100, 'bonus' => 10]]]);
    }

    public function test_basic_messages_are_free_up_to_the_daily_limit_then_use_the_balance(): void
    {
        $this->pricing();
        $est = $this->owner()->establishment;

        $this->assertTrue(Outbox::send($est, '0551112222', 'code 1', 'login_code'));
        $this->assertTrue(Outbox::send($est, '0551112222', 'code 2', 'login_code'));
        // الحد اليومي انتهى، والرصيد صفر: تُمنع
        $this->assertFalse(Outbox::canSend($est, 'login_code'));
        $this->assertFalse(Outbox::send($est, '0551112222', 'code 3', 'login_code'));
        $this->assertSame(['sent', 'sent', 'blocked'], MessageLog::where('establishment_id', $est->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame('daily_limit', MessageLog::latest('id')->value('reason'));
        $this->assertEquals(0.08, (float) MessageLog::where('status', 'sent')->sum('platform_cost'));

        // بعد الشحن: ما زاد على الحد يُخصم بسعر الرسالة
        MessageCredits::move($est, 'grant', 1);
        $this->assertTrue(Outbox::send($est, '0551112222', 'code 4', 'login_code'));
        $this->assertEqualsWithDelta(0.9, MessageCredits::balance($est), 0.0001);
        $this->assertEquals(0.1, (float) MessageLog::latest('id')->value('cost'));

        // اليوم التالي: يعود الحد مجانيًا
        $this->travel(1)->days();
        $this->assertTrue(Outbox::send($est, '0551112222', 'code 5', 'login_code'));
        $this->assertEqualsWithDelta(0.9, MessageCredits::balance($est), 0.0001);
    }

    public function test_secondary_messages_are_charged_and_blocked_without_balance(): void
    {
        $this->pricing();
        $est = $this->owner()->establishment;

        $this->assertFalse(Outbox::send($est, '0551112222', 'reminder', 'abandoned_cart'));
        $this->assertSame(['blocked', 'no_balance', 'secondary'], [MessageLog::latest('id')->value('status'), MessageLog::latest('id')->value('reason'), MessageLog::latest('id')->value('tier')]);

        MessageCredits::move($est, 'grant', 0.25, 'ترحيب');
        $this->assertTrue(Outbox::send($est, '0551112222', 'a', 'review_request'));
        $this->assertTrue(Outbox::send($est, '0551112222', 'b', 'back_in_stock'));
        $this->assertFalse(Outbox::send($est, '0551112222', 'c', 'store_open'));
        $this->assertEqualsWithDelta(0.05, MessageCredits::balance($est), 0.0001);
        $this->assertEquals(0.2, (float) MessageLog::where('establishment_id', $est->id)->sum('cost'));

        // رسائل المنصة (تسجيل متجر) لا تمس أي رصيد
        $this->assertTrue(Outbox::send(null, '0551112222', 'signup', 'signup'));
        $this->assertNull(MessageLog::latest('id')->value('establishment_id'));
    }

    public function test_a_failed_send_returns_the_charge(): void
    {
        $this->pricing();
        $est = $this->owner()->establishment;
        MessageCredits::move($est, 'grant', 1);
        PlatformSetting::put('sms', ['driver' => 'taqnyat', 'key' => Crypt::encryptString('k'), 'sender' => 'LFEEN']);
        Http::fake(['api.taqnyat.sa/*' => Http::response(['message' => 'down'], 500)]);

        $this->assertFalse(Outbox::send($est, '0551112222', 'x', 'chat_reply'));
        $this->assertEqualsWithDelta(1.0, MessageCredits::balance($est), 0.0001);
        $this->assertSame(['failed', 'send_failed', '0.000'], [MessageLog::latest('id')->value('status'), MessageLog::latest('id')->value('reason'), (string) MessageLog::latest('id')->value('cost')]);
    }

    public function test_store_login_codes_are_logged_as_free_basic_messages_of_the_store(): void
    {
        $this->pricing();
        $est = $this->owner()->establishment;
        $store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'msg-shop', 'is_active' => true]);
        StoreCustomers::sendCode($store, '0559998888');

        $log = MessageLog::latest('id')->first();
        $this->assertSame([$store->establishment_id, 'login_code', 'basic', 'sent', 0.0], [$log->establishment_id, $log->kind, $log->tier, $log->status, (float) $log->cost]);
    }

    public function test_owner_tops_up_with_a_pack_and_gets_the_bonus(): void
    {
        $this->pricing();
        config([
            'hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token',
            'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD', 'applepay' => 'ENT-APPLE'],
        ]);
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response($this->paymentResult + ['merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference')]),
                default => Http::response([], 404),
            };
        });
        $owner = $this->owner();

        $this->actingAs($owner)->get('/settings/message-credits')->assertOk()->assertSee('data-packs', false)->assertSee('+10% رصيد إضافي')->assertDontSee('data-save-card', false);
        $this->post('/settings/subscription/pay', ['purpose' => 'credits', 'pack' => 7, 'cycle' => 'once', 'method' => 'card'])->assertSessionHasErrors('pack');
        $this->post('/settings/subscription/pay', ['purpose' => 'credits', 'pack' => 1, 'cycle' => 'monthly', 'method' => 'card'])->assertSessionHasErrors('cycle');
        $this->post('/settings/subscription/pay', ['purpose' => 'credits', 'pack' => 1, 'cycle' => 'once', 'method' => 'card', 'save_card' => '1'])->assertSessionHasNoErrors()->assertRedirect();

        $p = OnlinePayment::latest('id')->first();
        $this->assertSame(['credits', '100.00', 110.0, false], [$p->purpose, (string) $p->amount, (float) $p->credits, (bool) $p->save_card]);
        $this->paymentResult = ['id' => 'PAY-'.$p->id, 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => '100.00', 'currency' => 'SAR',
            'result' => ['code' => '000.100.110', 'description' => 'Request successfully processed'], 'card' => ['last4Digits' => '1111']];
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('تم الدفع بنجاح')->assertSee('أُضيف 110.00 ريال إلى رصيد الرسائل.');
        // التحقق مرة ثانية لا يضيف الرصيد مرتين
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertOk();

        $this->assertEqualsWithDelta(110, MessageCredits::balance($owner->establishment), 0.0001);
        $move = MessageCreditMove::where('establishment_id', $owner->establishment_id)->sole();
        $this->assertSame(['topup', $p->id], [$move->type, $move->online_payment_id]);
        $this->get('/settings/message-credits')->assertSee('data-moves', false)->assertSee('110.00');
        $this->get("/settings/subscription/invoices/{$p->public_id}")->assertOk()->assertSee('شحن رصيد الرسائل');
    }

    public function test_page_access_alert_threshold_and_dashboard_alerts(): void
    {
        $this->pricing();
        $owner = $this->owner();
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get('/settings/message-credits')->assertForbidden();

        $this->actingAs($owner)->get('/settings/message-credits')->assertOk()->assertSee('رصيد الرسائل')->assertSee('مجانية حتى 2 رسالة يوميًا');
        $this->put('/settings/message-credits/alert', ['low_alert' => '20'])->assertSessionHasNoErrors();
        $this->assertEquals(20, MessageCredits::lowAlert($owner->establishment));
        $this->put('/settings/message-credits/alert', ['low_alert' => ''])->assertSessionHasNoErrors();
        $this->assertEquals(5, MessageCredits::lowAlert($owner->establishment));

        // رسالة منعها نفاد الرصيد تظهر في مركز التنبيهات، وصفحة السجل تصفّيها
        Outbox::send($owner->establishment, '0551112222', 'x', 'abandoned_cart');
        Alerts::forget($owner);
        $this->assertContains('messages_blocked', array_column(Alerts::for($owner), 'key'));
        $this->get('/settings/message-credits?status=blocked')->assertOk()->assertSee('الرصيد لا يكفي')->assertSee('•••• 2222');

        // بعد الشحن والاستهلاك يقل الرصيد عن الحد: تنبيه الانخفاض
        MessageLog::query()->delete();
        MessageCredits::move($owner->establishment, 'grant', 1);
        Outbox::send($owner->establishment, '0551112222', 'x', 'abandoned_cart');
        Alerts::forget($owner);
        $this->assertContains('messages_low', array_column(Alerts::for($owner), 'key'));
    }

    public function test_platform_sets_prices_and_grants_credit_with_a_reason(): void
    {
        // المتجر المسجّل من المنصة يبدأ برصيد ترحيبي
        $trial = User::where('email', 'trial@sabeel.test')->first()->establishment;
        $this->assertEqualsWithDelta(10, MessageCredits::balance($trial), 0.0001);
        $this->assertSame('رصيد ترحيبي', MessageCreditMove::where('establishment_id', $trial->id)->value('note'));

        $est = $this->owner()->establishment;
        $this->actingAs($this->admin(), 'platform')->get('/admin/messaging')->assertOk()->assertSee('data-pricing', false);

        $this->put('/admin/messaging', [
            'price' => ['sms' => '0.09', 'whatsapp' => '0.05', 'call' => '0.4'], 'cost' => ['sms' => '0.04', 'whatsapp' => '0.03', 'call' => '0.2'],
            'basic_daily' => '150', 'low_alert' => '15', 'welcome' => '0',
            'packs' => [['amount' => '200', 'bonus' => '5'], ['amount' => '', 'bonus' => ''], ['amount' => '30', 'bonus' => '']],
        ])->assertSessionHasNoErrors();
        $s = MessageCredits::settings();
        $this->assertSame([0.09, 150, [30.0, 200.0]], [$s['price']['sms'], $s['basic_daily'], array_column($s['packs'], 'amount')]);

        $this->post("/admin/stores/{$est->public_id}/message-credits", ['type' => 'grant', 'amount' => '-5', 'note' => 'خطأ'])->assertStatus(422);
        $this->post("/admin/stores/{$est->public_id}/message-credits", ['type' => 'grant', 'amount' => '25', 'note' => ''])->assertSessionHasErrors('note');
        $this->post("/admin/stores/{$est->public_id}/message-credits", ['type' => 'grant', 'amount' => '25', 'note' => 'رصيد ترحيبي'])->assertSessionHasNoErrors();
        $this->post("/admin/stores/{$est->public_id}/message-credits", ['type' => 'adjust', 'amount' => '-5', 'note' => 'تصحيح'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(20, MessageCredits::balance($est), 0.0001);
        $this->assertSame('رصيد ترحيبي', MessageCreditMove::where('type', 'grant')->value('note'));

        Outbox::send($est, '0551112222', 'x', 'review_request');
        $this->get('/admin/messaging')->assertOk()->assertSee($est->name);
        $this->get("/admin/stores/{$est->public_id}")->assertOk()->assertSee('data-message-credits', false)->assertSee('رصيد ترحيبي');
        $this->actingAs($this->owner())->get('/settings/message-credits')->assertSee('منحة من المنصة')->assertSee('رصيد ترحيبي');
    }

    /** TAS-3143: مبلغ يختاره التاجر بين حدّي المنصة، ورصيده الإضافي حسب شريحة الباقات */
    public function test_owner_tops_up_a_custom_amount_within_platform_limits(): void
    {
        $this->pricing(['custom_min' => 10, 'custom_max' => 1000]);
        config(['hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token', 'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD', 'applepay' => 'ENT-APPLE']]);
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response($this->paymentResult + ['merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference')]),
                default => Http::response([], 404),
            };
        });
        $owner = $this->owner();
        $this->actingAs($owner)->get('/settings/message-credits')->assertOk()->assertSee('data-custom-pack', false)->assertSee('مبلغ آخر')->assertSee('من 10 إلى 1000 ريال');

        $pay = fn (array $d) => $this->post('/settings/subscription/pay', $d + ['purpose' => 'credits', 'pack' => 'custom', 'cycle' => 'once', 'method' => 'card']);
        $pay([])->assertSessionHasErrors(['credit_amount' => 'اكتب مبلغ الشحن.']);
        $pay(['credit_amount' => '9.5'])->assertSessionHasErrors(['credit_amount' => 'أقل مبلغ للشحن 10 ريال.']);
        $pay(['credit_amount' => '1001'])->assertSessionHasErrors(['credit_amount' => 'أعلى مبلغ للشحن 1000 ريال.']);
        $this->assertSame(0, OnlinePayment::count());

        // 10 ريال تحت أصغر باقة: بلا إضافة
        $pay(['credit_amount' => '10'])->assertSessionHasNoErrors()->assertRedirect();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame(['credits', '10.00', 10.0], [$p->purpose, (string) $p->amount, (float) $p->credits]);
        // 150 ريال فوق باقة 100 (+10%): الإضافة نفسها
        $pay(['credit_amount' => '150'])->assertSessionHasNoErrors();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame(['150.00', 165.0], [(string) $p->amount, (float) $p->credits]);

        $this->paymentResult = ['id' => 'PAY-'.$p->id, 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => '150.00', 'currency' => 'SAR',
            'result' => ['code' => '000.100.110', 'description' => 'Request successfully processed'], 'card' => ['last4Digits' => '1111']];
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('تم الدفع بنجاح');
        $this->assertEqualsWithDelta(165, MessageCredits::balance($owner->establishment), 0.0001);
        $this->get("/settings/subscription/invoices/{$p->public_id}")->assertOk()->assertSee('شحن رصيد الرسائل');
    }

    public function test_platform_sets_the_custom_amount_limits(): void
    {
        $this->pricing();
        $base = ['price' => ['sms' => '0.09', 'whatsapp' => '0.05', 'call' => '0.4'], 'cost' => ['sms' => '0.04', 'whatsapp' => '0.03', 'call' => '0.2'],
            'basic_daily' => '150', 'low_alert' => '15', 'welcome' => '0', 'packs' => [['amount' => '100', 'bonus' => '5']]];
        $this->actingAs($this->admin(), 'platform')->get('/admin/messaging')->assertOk()->assertSee('data-custom-topup', false);
        $this->put('/admin/messaging', $base + ['custom_min' => '0', 'custom_max' => '500'])->assertSessionHasErrors('custom_min');
        $this->put('/admin/messaging', $base + ['custom_min' => '20', 'custom_max' => '500'])->assertSessionHasNoErrors();
        $this->assertSame([20.0, 500.0], [MessageCredits::settings()['custom_min'], MessageCredits::settings()['custom_max']]);
        // بلا الحقلين يبقى الحدان
        $this->put('/admin/messaging', $base)->assertSessionHasNoErrors();
        $this->assertSame([20.0, 500.0], [MessageCredits::settings()['custom_min'], MessageCredits::settings()['custom_max']]);
    }
}
