<?php

namespace Tests\Feature;

use App\Jobs\RefreshLoyaltyCards;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\GiftCard;
use App\Models\Party;
use App\Models\User;
use App\Models\WalletDevice;
use App\Models\WalletPass;
use App\Services\GiftCardService;
use App\Services\Loyalty;
use App\Wallet\ApplePass;
use App\Wallet\CardDesign;
use App\Wallet\GoogleWallet;
use App\Wallet\RealCup;
use App\Wallet\StampArt;
use App\Wallet\Stamps;
use App\Wallet\StoreInfo;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** بطاقات المحفظة: صفحة بطاقة العميل، وملف Apple Wallet الموقّع وخدمة تحديثه، ورابط Google Wallet، والتحديث بعد تغيّر الرصيد */
class WalletPassTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $customer;

    private string $dir;

    private string $googleKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->customer = Party::where(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true])->whereNotNull('phone')->orderBy('id')->firstOrFail();

        // شهادة موقّعة ذاتيًا بدل شهادة Pass Type ID، ومفتاح حساب خدمة Google للتجربة
        $this->dir = sys_get_temp_dir().'/wallet-test-'.uniqid();
        mkdir($this->dir);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.pos'], $key), null, $key, 30);
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem);
        file_put_contents($this->dir.'/pass.pem', $certPem.$keyPem);
        file_put_contents($this->dir.'/wwdr.pem', $certPem);
        $gkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($gkey, $gPem);
        $this->googleKey = openssl_pkey_get_details($gkey)['key'];
        file_put_contents($this->dir.'/google.json', json_encode(['client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $gPem]));
        config([
            'wallet.apple' => ['pass_type_id' => 'pass.test.pos', 'team_id' => 'TEAM123456', 'certificate' => $this->dir.'/pass.pem', 'password' => '', 'wwdr' => $this->dir.'/wwdr.pem', 'push_url' => 'https://apns.test'],
            'wallet.google' => ['issuer_id' => '3388000000012345678', 'service_account' => $this->dir.'/google.json', 'api_url' => 'https://wallet.test/v1'],
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function unzip(string $data): array
    {
        $file = $this->dir.'/p.pkpass';
        file_put_contents($file, $data);
        $zip = new ZipArchive;
        $zip->open($file);
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $out[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $out;
    }

    public function test_member_card_page_and_signed_apple_pass(): void
    {
        $this->actingAs($this->owner)->get(route('parties.show', $this->customer))->assertOk()->assertSee(route('parties.wallet-card', $this->customer));
        $url = $this->actingAs($this->owner)->get(route('parties.wallet-card', $this->customer))->assertRedirect()->headers->get('Location');
        $pass = WalletPass::where('party_id', $this->customer->id)->firstOrFail();
        $this->assertSame(route('wallet.member', $pass->serial), $url);
        $this->assertStringStartsWith('https://wa.me/966', $this->actingAs($this->owner)->get(route('parties.wallet-card', [$this->customer, 'via' => 'whatsapp']))->headers->get('Location'));

        auth()->logout();
        $this->get($url)->assertOk()->assertSee($this->customer->name)->assertSee($this->customer->code)
            ->assertSee('أضف إلى Apple Wallet')->assertSee('أضف إلى Google Wallet')->assertSee(number_format($this->customer->loyalty_points));

        $r = $this->get(route('wallet.apple', $pass->serial))->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
        $files = $this->unzip($r->getContent());
        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'icon@2x.png', 'strip.png', 'strip@2x.png', 'strip@3x.png'] as $f) {
            $this->assertArrayHasKey($f, $files);
        }
        $json = json_decode($files['pass.json'], true);
        $this->assertSame([$pass->serial, 'pass.test.pos', 'TEAM123456'], [$json['serialNumber'], $json['passTypeIdentifier'], $json['teamIdentifier']]);
        $this->assertSame($this->customer->code, $json['barcodes'][0]['message']);
        $this->assertSame((int) $this->customer->loyalty_points, $json['storeCard']['headerFields'][0]['value']);
        $this->assertSame(url('/api/wallet/apple'), $json['webServiceURL']);
        // البصمات تطابق الملفات، والتوقيع CMS منفصل يتحقق مع manifest.json
        $manifest = json_decode($files['manifest.json'], true);
        foreach ($manifest as $name => $sha) {
            $this->assertSame(sha1($files[$name]), $sha, $name);
        }
        file_put_contents($this->dir.'/m.json', $files['manifest.json']);
        file_put_contents($this->dir.'/sig.der', $files['signature']);
        // (openssl_cms_verify في PHP يكتب على ملف المحتوى بدل قراءته، فالتحقق بأداة openssl)
        $verify = new \Symfony\Component\Process\Process(['openssl', 'cms', '-verify', '-binary', '-inform', 'DER', '-in', $this->dir.'/sig.der', '-content', $this->dir.'/m.json', '-noverify', '-out', $this->dir.'/out']);
        $this->assertSame(0, $verify->run(), $verify->getErrorOutput());

        // منشأة أخرى لا تفتح بطاقة عميل غيرها
        $other = User::where('email', 'restaurant@lfeen.test')->first();
        $this->actingAs($other)->get(route('parties.wallet-card', $this->customer))->assertNotFound();
    }

    public function test_buttons_are_hidden_and_downloads_closed_without_keys(): void
    {
        config(['wallet.apple.certificate' => null, 'wallet.google.issuer_id' => null]);
        $pass = WalletPass::for($this->customer);
        $this->get(route('wallet.member', $pass->serial))->assertOk()->assertDontSee('أضف إلى Apple Wallet')->assertDontSee('أضف إلى Google Wallet');
        $this->get(route('wallet.apple', $pass->serial))->assertNotFound();
        $this->get(route('wallet.google', $pass->serial))->assertNotFound();
        $this->get(route('wallet.member', str_repeat('a', 32)))->assertNotFound();
    }

    /** BUG-3859، BUG-3855: زر محفظة الجهاز وحدها يُختار في الخادم، ومنه أندرويد بوضع سطح المكتب (وكيل جهاز حسن من سجل الإنتاج)، ولا تظهر محفظة الجهاز الآخر على الجوال أبدًا */
    public function test_each_device_sees_only_its_own_wallet_button(): void
    {
        $url = route('wallet.member', WalletPass::for($this->customer)->serial);
        $shown = function (string $ua, array $headers = []) use ($url): array {
            $html = $this->flushHeaders()->withHeaders(['User-Agent' => $ua] + $headers)->get($url)->assertOk()->assertDontSee('data-wallet-more', false)->getContent();
            preg_match_all('/<a [^>]*data-wallet="(apple|google)"/', $html, $m);

            return $m[1];
        };
        $android = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/160.0 Mobile Safari/537.36';
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

        $this->assertSame(['google'], $shown('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36'));
        $this->assertSame(['google'], $shown($android));
        $this->assertSame(['google'], $shown('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/160.0', ['Sec-CH-UA-Platform' => '"Android"']));
        $this->assertSame(['google'], $shown('Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) Chrome/160.0 Safari/537.36'));
        $this->assertSame(['apple'], $shown($iphone));
        $this->assertSame(['apple'], $shown('Mozilla/5.0 (iPad; CPU OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148'));
        // الحاسب: الزران (iPad بوضع سطح المكتب يحذف سكربت الصفحة زر Google باللمس)
        $this->assertSame(['apple', 'google'], $shown('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15'));
        $this->assertSame(['apple', 'google'], $shown('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/160.0'));

        // محفظة الجهاز غير مضبوطة: لا زر على الجوال (لا Google على الآيفون ولا Apple على أندرويد)، والحاسب يعرض المضبوط
        config(['wallet.apple.certificate' => null]);
        $this->assertSame([], $shown($iphone));
        $this->assertSame(['google'], $shown($android));
        $this->assertSame(['google'], $shown('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/160.0'));
        config(['wallet.google.issuer_id' => null]);
        $this->assertSame([], $shown($android));
    }

    /** BUG-3859: وجه بطاقة الهدية في صفحتها العامة (وبطاقة الخصم بالطريقة نفسها) بألوان بطاقات المحفظة المختارة، لا بلون ثابت ولا بهوية المتجر */
    public function test_public_gift_card_page_uses_the_chosen_card_colors(): void
    {
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => ['card' => ['template' => 'custom', 'bg' => '#1d4ed8']]])]);
        $card = app(GiftCardService::class)->issuePromo($est, null, ['amount' => 100, 'quantity' => 1], $this->owner)->first();
        $this->get(route('gift-cards.public', $card->public_token))->assertOk()
            ->assertSee('style="background: #1d4ed8; color: #ffffff" data-card-face', false);

        $est->update(['settings' => array_merge($est->fresh()->settings, ['loyalty' => ['card' => ['template' => 'midnight']]])]);
        $this->get(route('gift-cards.public', $card->public_token))->assertOk()
            ->assertSee('style="background: '.\App\Wallet\CardDesign::TEMPLATES['midnight']['bg'].';', false);
    }

    public function test_apple_web_service_registers_devices_and_serves_updates(): void
    {
        $pass = WalletPass::for($this->customer);
        $base = '/api/wallet/apple/v1';
        $auth = ['Authorization' => 'ApplePass '.$pass->auth_token];
        $reg = "$base/devices/dev1/registrations/pass.test.pos/{$pass->serial}";

        $this->postJson($reg, ['pushToken' => 'tok1'], ['Authorization' => 'ApplePass wrong'])->assertUnauthorized();
        $this->postJson($reg, ['pushToken' => 'tok1'], $auth)->assertCreated();
        $this->postJson($reg, ['pushToken' => 'tok2'], $auth)->assertOk();
        $this->assertSame('tok2', WalletDevice::where('device_id', 'dev1')->value('push_token'));
        $this->postJson("$base/devices/dev1/registrations/pass.other/{$pass->serial}", ['pushToken' => 'x'], $auth)->assertNotFound();

        $list = $this->getJson("$base/devices/dev1/registrations/pass.test.pos")->assertOk()->json();
        $this->assertSame([$pass->serial], $list['serialNumbers']);
        $this->get("$base/devices/dev1/registrations/pass.test.pos?passesUpdatedSince=".$list['lastUpdated'])->assertNoContent();

        $r = $this->get("$base/passes/pass.test.pos/{$pass->serial}", $auth)->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
        $this->get("$base/passes/pass.test.pos/{$pass->serial}", $auth + ['If-Modified-Since' => $r->headers->get('Last-Modified')])->assertStatus(304);
        $this->get("$base/passes/pass.test.pos/{$pass->serial}")->assertUnauthorized();
        $this->postJson("$base/log", ['logs' => ['x']])->assertOk();

        $this->deleteJson($reg, [], $auth)->assertOk();
        $this->assertSame(0, WalletDevice::count());
    }

    public function test_google_save_link_creates_class_and_object_first_and_carries_only_the_object_id(): void
    {
        // بلاغ حسن 11/12: الرابط بالجسمين كاملين تجاوز حد رؤوس nginx (502)، فتُنشأ الفئة والبطاقة عبر الواجهة أولًا
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'g-token', 'expires_in' => 3600]),
            'wallet.test/v1/loyaltyClass' => Http::response(['error' => ['code' => 409]], 409),
            'wallet.test/v1/loyaltyClass/*' => Http::response(['id' => 'c']),
            'wallet.test/v1/loyaltyObject' => Http::response(['id' => 'o']),
        ]);
        $pass = WalletPass::for($this->customer);
        $location = $this->get(route('wallet.google', $pass->serial))->assertRedirect()->headers->get('Location');
        $this->assertLessThan(1500, strlen($location));
        [, $p] = explode('.', substr($location, strlen('https://pay.google.com/gp/v/save/')));
        $claims = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
        $this->assertSame(['loyaltyObjects' => [['id' => GoogleWallet::objectId($pass), 'classId' => '3388000000012345678.est'.$pass->establishment_id.'-member']]], $claims['payload']);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === 'https://wallet.test/v1/loyaltyObject'
            && $r['id'] === GoogleWallet::objectId($pass) && $r['barcode']['value'] === $this->customer->code && $r->hasHeader('Authorization', 'Bearer g-token'));
        // الفئة موجودة (409): تُحدَّث بدل الإنشاء
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && $r->url() === 'https://wallet.test/v1/loyaltyClass/3388000000012345678.est'.$pass->establishment_id.'-member');
    }

    public function test_google_save_link_falls_back_to_a_signed_jwt_with_class_and_object(): void
    {
        // تعذّر إنشاء البطاقة عبر الواجهة: يحمل الرابط الجسمين كاملين كما كان
        Http::fake(['*' => Http::response('', 500)]);
        $pass = WalletPass::for($this->customer);
        $location = $this->get(route('wallet.google', $pass->serial))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $location);
        [$h, $p, $s] = explode('.', substr($location, strlen('https://pay.google.com/gp/v/save/')));
        $dec = fn ($x) => base64_decode(strtr($x, '-_', '+/'));
        $this->assertSame(1, openssl_verify("$h.$p", $dec($s), $this->googleKey, OPENSSL_ALGO_SHA256));
        $claims = json_decode($dec($p), true);
        $this->assertSame(['wallet@test.iam.gserviceaccount.com', 'savetowallet'], [$claims['iss'], $claims['typ']]);
        $object = $claims['payload']['loyaltyObjects'][0];
        $this->assertSame(GoogleWallet::objectId($pass), $object['id']);
        $this->assertSame($claims['payload']['loyaltyClasses'][0]['id'], $object['classId']);
        $this->assertSame($this->customer->code, $object['barcode']['value']);
        $this->assertSame((int) $this->customer->loyalty_points, $object['loyaltyPoints']['balance']['int']);
        $this->assertSame(route('wallet.logo', [$pass->serial, 'v' => $pass->designVersion()]), $claims['payload']['loyaltyClasses'][0]['programLogo']['sourceUri']['uri']);
        $this->assertNotNull($pass->fresh()->google_issued_at);
        $this->get(route('wallet.logo', $pass->serial))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_points_change_pushes_to_apple_devices_and_updates_google(): void
    {
        Http::fake([
            'apns.test/*' => Http::response('', 200),
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'g-token', 'expires_in' => 3600]),
            'wallet.test/*' => Http::response(['id' => 'x']),
        ]);
        $pass = WalletPass::for($this->customer);
        $pass->devices()->create(['device_id' => 'dev1', 'push_token' => 'tok1']);
        GoogleWallet::saveUrl($pass);
        $before = $pass->fresh()->updated_at;
        $this->travel(2)->seconds();

        app(Loyalty::class)->adjust($this->customer->fresh(), 40, 'مكافأة', $this->owner);

        $this->assertTrue($pass->fresh()->updated_at->gt($before));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok1' && $r->hasHeader('apns-topic', 'pass.test.pos'));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/loyaltyObject/'.GoogleWallet::objectId($pass))
            && $r['loyaltyPoints']['balance']['int'] === (int) $this->customer->fresh()->loyalty_points && $r->hasHeader('Authorization', 'Bearer g-token'));
    }

    public function test_refresh_command_renews_passes_and_notifies_registered_devices(): void
    {
        Http::fake(['apns.test/*' => Http::response('', 200)]);
        $pass = WalletPass::for($this->customer);
        $pass->devices()->create(['device_id' => 'dev1', 'push_token' => 'tok1']);
        $before = $pass->fresh()->updated_at;
        $this->travel(2)->seconds();

        $this->artisan('wallet:refresh')->expectsOutputToContain('devices notified 1')->assertSuccessful();

        $this->assertTrue($pass->fresh()->updated_at->gt($before));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok1');
    }

    public function test_gift_card_page_offers_the_wallet_and_a_cancelled_card_is_voided(): void
    {
        Http::fake(['apns.test/*' => Http::response('', 410)]);
        $est = $this->owner->establishment;
        $card = app(GiftCardService::class)->issuePromo($est, null, ['amount' => 75, 'quantity' => 1, 'recipient_name' => 'ريم', 'expires_on' => now()->addYear()->toDateString()], $this->owner)->first();
        $this->get(route('gift-cards.public', $card->public_token))->assertOk()->assertSee('أضف إلى Apple Wallet');
        $pass = WalletPass::where('gift_card_id', $card->id)->firstOrFail();
        $json = json_decode($this->unzip($this->get(route('wallet.apple', $pass->serial))->getContent())['pass.json'], true);
        // الرصيد مرسوم في الشريط برمز الريال، ونسخته النصية في ظهر البطاقة (لرسالة التغيّر)
        $this->assertSame([], $json['storeCard']['primaryFields']);
        $balance = collect($json['storeCard']['backFields'])->firstWhere('key', 'balance');
        $this->assertSame([75.0, 'SAR'], [(float) $balance['value'], $balance['currencyCode']]);
        $this->assertSame('rgb(9,9,11)', $json['backgroundColor']);
        // اسم البراند مرسوم بخط Cairo Bold في logo.png بجانب الشعار (بلاغ حسن 25/12)، لا حقل رأس ينزل تحته،
        // وبلا شعار مرفوع: الاسم وحده (لا شعار للمنصة)
        $est->update(['brand_name' => 'براند ريم']);
        $files = $this->unzip($this->get(route('wallet.apple', $pass->serial))->getContent());
        $this->assertSame([], json_decode($files['pass.json'], true)['storeCard']['headerFields']);
        [$lw, $lh] = getimagesizefromstring($files['logo@3x.png']);
        $this->assertSame(150, $lh);
        $this->assertTrue($lw > 150 && $lw <= 480);
        $this->assertArrayNotHasKey('logoText', json_decode($files['pass.json'], true));
        $this->assertSame($card->code, $json['barcodes'][0]['message']);
        $this->assertArrayNotHasKey('voided', $json);
        // الآيفون يرفض البطاقة إذا كان حقل التاريخ بلا وقت
        $this->assertContains('expires', array_column($json['storeCard']['auxiliaryFields'], 'key'));
        foreach (array_merge(...array_values(array_filter($json['storeCard'], 'is_array'))) as $field) {
            if (isset($field['dateStyle'])) {
                $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $field['value']);
            }
        }

        // الإلغاء يحدّث البطاقة: الجهاز الذي حذفها (410) يُزال، والنسخة الجديدة ملغاة
        $pass->devices()->create(['device_id' => 'dev9', 'push_token' => 'gone']);
        GiftCard::whereKey($card->id)->first()->update(['status' => 'cancelled']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/gone');
        $this->assertSame(0, $pass->devices()->count());
        $json = json_decode($this->unzip($this->get(route('wallet.apple', $pass->serial))->getContent())['pass.json'], true);
        $this->assertTrue($json['voided']);
        $this->get(route('gift-cards.public', $card->public_token))->assertOk()->assertDontSee('أضف إلى Apple Wallet');
    }

    public function test_a_new_customer_gets_the_wallet_card_after_joining_but_an_existing_phone_does_not(): void
    {
        $register = \App\Models\CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->orderBy('id')->firstOrFail();
        $url = \App\Http\Controllers\CustomerJoinController::url($register);
        $this->post($url, ['name' => 'سلمى', 'phone' => '0551230987', 'consent' => 1])->assertOk()->assertSee('أضف إلى Apple Wallet');
        $this->assertTrue(WalletPass::whereHas('party', fn ($q) => $q->where('name', 'سلمى'))->exists());
        $this->post($url, ['name' => 'غيرها', 'phone' => $this->customer->phone, 'consent' => 1])->assertOk()->assertDontSee('أضف إلى Apple Wallet');
    }

    /** TAS-3218: ظهر البطاقة فيه المتجر وفروعه (العنوان والهاتف والدوام والاتجاهات) وصفحة الفروع والتواصل، ومواقع الفروع لشاشة القفل */
    public function test_the_back_of_every_card_lists_the_store_branches_links_and_contacts(): void
    {
        $est = $this->owner->establishment;
        // أول فرعين للمنشأة يبقيان فعّالين (بلا أرقام id ثابتة: تختلف على MySQL)
        $keep = Branch::where('establishment_id', $est->id)->orderBy('id')->limit(2)->pluck('id');
        Branch::where('establishment_id', $est->id)->whereNotIn('id', $keep)->update(['is_active' => false]);
        $main = Branch::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        $main->forceFill(['map_url' => null, 'address' => ['building_number' => '7781', 'street' => 'طريق الملك فهد', 'district' => 'العليا', 'city' => 'الرياض'], 'lat' => 24.6907, 'lng' => 46.6853, 'phone' => '0110000000'])->saveQuietly();
        $est->update(['branches_slug' => 'vip-test', 'settings' => array_replace_recursive($est->settings ?? [], ['branches_page' => [
            'on' => true, 'title' => 'في آي بي', 'website' => 'https://vip.test', 'email' => 'hi@vip.test', 'social' => ['instagram' => 'https://instagram.com/vip.sa'],
        ]])]);
        $card = app(GiftCardService::class)->issuePromo($est, null, ['amount' => 50, 'quantity' => 1, 'expires_on' => now()->addYear()->toDateString()], $this->owner)->first();
        $pass = WalletPass::for($card);

        $json = json_decode($this->unzip($this->get(route('wallet.apple', $pass->serial))->getContent())['pass.json'], true);
        $back = collect($json['storeCard']['backFields'])->keyBy('key');
        $keys = $back->keys()->all();
        // الترتيب: الرصيد، وطريقة الاستخدام، والمتجر، ثم الفروع، ثم التواصل، ثم رابط التفاصيل أخيرًا
        $this->assertSame(['balance', 'how', 'store', 'branches'], array_slice($keys, 0, 4));
        $this->assertSame('link', end($keys));
        $this->assertLessThan(array_search('c_email', $keys), array_search('br_'.$main->id, $keys));
        $branch = $back['br_'.$main->id];
        $this->assertSame($main->name, $branch['label']);
        $this->assertStringContainsString('طريق الملك فهد', $branch['value']);
        $this->assertStringContainsString('<a href="tel:0110000000">0110000000</a>', $branch['attributedValue']);
        $this->assertStringContainsString('الاتجاهات على الخريطة</a>', $branch['attributedValue']);
        $this->assertStringContainsString('vip-test', $back['branches']['value']);
        $this->assertStringContainsString('فرعان', $back['branches']['value']);
        $this->assertSame(['https://vip.test', 'hi@vip.test', '@vip.sa'], [$back['c_website']['value'], $back['c_email']['value'], collect($back['c_instagram']['attributedValue'])->map(fn ($v) => strip_tags($v))->first()]);
        // الفرع ذو الإحداثيات يظهر على شاشة القفل قربه
        $this->assertSame([24.6907, 46.6853], [$json['locations'][0]['latitude'], $json['locations'][0]['longitude']]);
        $this->assertStringContainsString($main->name, $json['locations'][0]['relevantText']);

        // Google: وحدة الفروع، وروابط صفحة الفروع والاتجاهات والتواصل، ومواقع التاجر في الفئة
        $o = GoogleWallet::objectBody($pass);
        $branches = collect($o['textModulesData'])->firstWhere('id', 'branches');
        $this->assertSame('الفروع (2)', $branches['header']);
        $this->assertStringContainsString($main->name."\n", $branches['body']);
        $uris = array_column($o['linksModuleData']['uris'], 'id');
        $this->assertSame(['details', 'branches', 'br_'.$main->id], array_slice($uris, 0, 3));
        $this->assertContains('c_instagram', $uris);
        $this->assertSame([['latitude' => 24.6907, 'longitude' => 46.6853]], GoogleWallet::classBody($pass)['merchantLocations']);

        // تعديل الفرع يحدّث البطاقات المحفوظة
        Queue::fake();
        $main->update(['phone' => '0119999999']);
        Queue::assertPushed(RefreshLoyaltyCards::class, fn ($job) => $job->establishmentId === $est->id && $job->kind === null);
    }

    /** TAS-3218: الفرع الرئيسي بلا عنوان خاص يرث عنوان المنشأة واتجاهاتها (لا غيره)، ورابط «كل الفروع» صفحة فروع المتجر إن لم تُفعّل الصفحة العامة */
    public function test_main_branch_inherits_the_establishment_address_and_the_store_branches_page_is_the_fallback_link(): void
    {
        $est = $this->owner->establishment;
        $keep = Branch::where('establishment_id', $est->id)->where('site_type', '!=', 'cloud')->orderBy('id')->limit(2)->pluck('id');
        Branch::where('establishment_id', $est->id)->whereNotIn('id', $keep)->update(['is_active' => false]);
        Branch::whereIn('id', $keep)->update(['address' => null, 'map_url' => null, 'lat' => null, 'lng' => null, 'phone' => '0110000000']);
        [$main, $other] = Branch::whereIn('id', $keep)->orderBy('id')->get()->all();
        $est->forceFill(['branches_slug' => null, 'address' => ['building_number' => '2322', 'street' => 'طريق الملك فهد', 'district' => 'العليا', 'city' => 'الرياض']])->save();
        $register = \App\Models\CashRegister::where('branch_id', $main->id)->first();
        \App\Models\OnlineStore::create(['require_login' => false, 'establishment_id' => $est->id, 'branch_id' => $main->id, 'location_id' => $register?->location_id,
            'slug' => 'wallet-shop', 'name' => 'متجر البطاقة', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $card = app(GiftCardService::class)->issuePromo($est, null, ['amount' => 20, 'quantity' => 1], $this->owner)->first();

        $back = collect(ApplePass::json(WalletPass::for($card))['storeCard']['backFields'])->keyBy('key');
        $this->assertStringContainsString('طريق الملك فهد', $back['br_'.$main->id]['value']);
        $this->assertStringContainsString('الاتجاهات على الخريطة</a>', $back['br_'.$main->id]['attributedValue']);
        // الفرع الآخر لا يُنسب إليه عنوان المنشأة
        $this->assertStringNotContainsString('طريق الملك فهد', $back['br_'.$other->id]['value']);
        $this->assertStringContainsString('wallet-shop', $back['branches']['value']);
        $this->assertStringContainsString('كل الفروع على الخريطة', $back['branches']['attributedValue']);
    }

    /** المنشأة بفروع كثيرة: عشرة مفصّلة، والبقية عدد في الملخص */
    public function test_many_branches_are_capped_on_the_back(): void
    {
        $est = $this->owner->establishment;
        $base = Branch::where('establishment_id', $est->id)->orderBy('id')->firstOrFail();
        foreach (range(1, 12) as $i) {
            $base->replicate()->fill(['name' => 'فرع تجربة '.$i, 'code' => 'T'.$i])->save();
        }
        $total = Branch::where('establishment_id', $est->id)->where('is_active', true)->where('site_type', '!=', 'cloud')->count();
        $card = app(GiftCardService::class)->issuePromo($est, null, ['amount' => 20, 'quantity' => 1], $this->owner)->first();
        $json = ApplePass::json(WalletPass::for($card));
        $back = collect($json['storeCard']['backFields']);
        $this->assertCount(StoreInfo::MAX_BRANCHES, $back->filter(fn ($f) => str_starts_with($f['key'], 'br_')));
        $this->assertStringContainsString((string) $total, $back->firstWhere('key', 'branches')['value']);
        $this->assertLessThanOrEqual(StoreInfo::MAX_LOCATIONS, count($json['locations'] ?? []));
    }

    public function test_stamp_card_draws_stamps_and_the_logo_on_the_ios27_poster_even_without_points(): void
    {
        // بلاغ حسن 22/12 (كوفي رشا V60): بطاقة أختام والنقاط موقوفة، فظهرت البطاقة سوداء بلا شعار ولا أختام
        config(['wallet.apple.poster' => true]);
        Storage::fake('local');
        $est = $this->owner->establishment;
        $logo = imagecreatetruecolor(400, 200);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 120, 20, 40));
        ob_start();
        imagepng($logo);
        Storage::disk('local')->put('logos/t3805.png', (string) ob_get_clean());
        $settings = $est->settings ?? [];
        $settings['invoice']['logo'] = 'logos/t3805.png';
        $settings['loyalty'] = ['enabled' => false, 'goals' => [['key' => 'g1', 'name' => 'بطاقة القهوة', 'metric' => 'visits', 'amount' => 6, 'period' => 'lifetime', 'type' => 'voucher', 'reward' => 10, 'active' => true]]] + ($settings['loyalty'] ?? []);
        $est->forceFill(['settings' => $settings])->save();
        $this->assertFalse(Loyalty::enabled($est->fresh()));
        $pass = WalletPass::for($this->customer->fresh());

        $files = $this->unzip(ApplePass::build($pass->fresh()));
        foreach (['artwork.png', 'artwork@2x.png', 'artwork@3x.png', 'primaryLogo.png', 'primaryLogo@2x.png', 'primaryLogo@3x.png', 'strip@3x.png'] as $f) {
            $this->assertArrayHasKey($f, $files, $f);
        }
        $this->assertSame([1074, 1344], array_slice(getimagesizefromstring($files['artwork@3x.png']), 0, 2));
        [$lw, $lh] = getimagesizefromstring($files['primaryLogo@3x.png']);
        $this->assertSame(90, $lh);
        $this->assertTrue($lw >= 90 && $lw <= 378);
        $json = json_decode($files['pass.json'], true);
        // الأختام مرسومة في الشريط فلا حقل رئيسي فوقها، وعددها أول حقل في وجه Poster
        $this->assertSame([], $json['storeCard']['primaryFields']);
        // وعددها في الرأس مقابل الشعار والاسم (مرجع حسن IMG_6723)
        $this->assertSame('visits', $json['storeCard']['headerFields'][0]['key']);
        $this->assertSame('visits', $json['posterGeneric']['primaryFields'][0]['key']);
        $this->assertSame(['الأختام', '0/6'], [$json['storeCard']['headerFields'][0]['label'], $json['posterGeneric']['primaryFields'][0]['value']]);
        $this->assertSame(['have' => 0, 'of' => 6], array_intersect_key($pass->fresh()->content()['stamps'], ['have' => 1, 'of' => 1]));
        // القسائم المجانية أول الحقول بدل خانة الهدية (طلب حسن BUG-5124): قسائم «صنف مجاني» المعلّقة فقط
        $this->assertSame(['free', 'قسائم مجانية', 0], [$json['storeCard']['secondaryFields'][0]['key'], $json['storeCard']['secondaryFields'][0]['label'], $json['storeCard']['secondaryFields'][0]['value']]);
        $reward = fn (int $cycle, array $extra = []) => \App\Models\CustomerGoalReward::create(['establishment_id' => $est->id, 'party_id' => $this->customer->id, 'period_key' => 'life', 'cycle' => $cycle,
            'goal_amount' => 6, 'reward_type' => 'item', 'product_id' => \App\Models\Product::where('establishment_id', $est->id)->value('id'), 'quantity' => 1] + $extra);
        $reward(1);
        $reward(2);
        $reward(3, ['cancelled_at' => now()]);
        $this->assertSame(2, ApplePass::json($pass->fresh())['storeCard']['secondaryFields'][0]['value']);
        // صفحة البطاقة على الويب: شريط الأختام كاملًا داخل البطاقة، لا خلفية مقصوصة باهتة (TAS-3944)
        $this->get(route('wallet.member', $pass->serial))->assertOk()->assertSee('data-stamps', false)->assertSee('alt="0/6"', false)
            ->assertDontSee('object-cover opacity-40', false);
        $this->assertSame(['free', '2'], [GoogleWallet::objectBody($pass->fresh())['textModulesData'][0]['id'], GoogleWallet::objectBody($pass->fresh())['textModulesData'][0]['body']]);

        // بلا بطاقة أختام: الشعار كبيرًا بدل الأختام، فيختلف الرسم
        $settings['loyalty']['goals'] = [];
        $est->forceFill(['settings' => $settings])->save();
        $plain = $this->unzip(ApplePass::build($pass->fresh()));
        $this->assertNull($pass->fresh()->content()['stamps']);
        $this->assertNotSame(md5($files['artwork@3x.png']), md5($plain['artwork@3x.png']));
        // بلا شعار مرفوع: لا primaryLogo (لا يظهر شعار المنصة)
        unset($settings['invoice']['logo']);
        $est->forceFill(['settings' => $settings])->save();
        $this->assertArrayNotHasKey('primaryLogo.png', $this->unzip(ApplePass::build($pass->fresh())));
    }

    public function test_merchant_stamp_images_spread_over_the_whole_strip_without_their_transparent_margin(): void
    {
        // كوب ضيق طويل (80×160) وسط صورة 400×400 هامشها شفاف، كصورة كيان كافيه (IMG_6734)
        Storage::fake('local');
        $cup = imagecreatetruecolor(400, 400);
        imagesavealpha($cup, true);
        imagealphablending($cup, false);
        imagefill($cup, 0, 0, imagecolorallocatealpha($cup, 0, 0, 0, 127));
        imagefilledrectangle($cup, 160, 120, 239, 279, imagecolorallocate($cup, 255, 255, 255));
        ob_start();
        imagepng($cup);
        Storage::disk('local')->put('stamps/cup.png', (string) ob_get_clean());

        // بنسبة مساحة الأختام في الشريط (90%×80% من 375×144)
        $img = imagecreatetruecolor(1350, 460);
        Stamps::draw($img, 0, 0, 1350, 460, ['have' => 6, 'of' => 6], '#ffffff', '#000000', 'img:stamps/cup.png');
        $white = fn (int $x, int $y) => (imagecolorat($img, $x, $y) & 0xFFFFFF) === 0xFFFFFF;
        // صفان من ثلاثة أعمدة على العرض كله: مراكزها 225 و675 و1125، لا مجتمعة في الوسط
        foreach ([225, 675, 1125] as $x) {
            foreach ([115, 345] as $y) {
                $this->assertTrue($white($x, $y), "ختم عند {$x}، {$y}");
            }
        }
        $this->assertFalse($white(450, 115), 'فراغ بين العمودين');
        // الهامش الشفاف مقصوص: الكوب يأخذ معظم ارتفاع الصف (230)، لا 40% منه
        $h = 0;
        for ($y = 0; $y < 230; $y++) {
            $h += $white(225, $y) ? 1 : 0;
        }
        $this->assertGreaterThan(150, $h);
    }

    public function test_cafe_stamp_is_a_real_paper_cup_with_the_logo_wrapped_on_it(): void
    {
        // طلب حسن 26/12 (TAS-3949): «جيب كوب حقيقي وضع عليه الشعار»
        $png = function (int $w, int $h, callable $paint) {
            $img = imagecreatetruecolor($w, $h);
            imagesavealpha($img, true);
            imagealphablending($img, false);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            $paint($img);

            return $img;
        };
        $rgb = fn (\GdImage $img, int $x, int $y) => imagecolorsforindex($img, imagecolorat($img, $x, $y));
        // شعار أبيض على شفاف (شعار الخلفيات الداكنة)، وحروف بيضاء داخل مربع أخضر
        $white = $png(200, 100, fn ($i) => imagefilledrectangle($i, 20, 20, 179, 79, imagecolorallocate($i, 255, 255, 255)));
        $plate = $png(200, 100, function ($i) {
            imagefilledrectangle($i, 0, 0, 199, 99, imagecolorallocate($i, 10, 130, 80));
            imagefilledrectangle($i, 80, 30, 119, 69, imagecolorallocate($i, 255, 255, 255));
        });

        $cup = RealCup::image(400, $white, true);
        $this->assertSame([(int) round(400 * RealCup::ASPECT), 400], [imagesx($cup), imagesy($cup)]);
        [$cx, $w] = [intdiv(imagesx($cup), 2), imagesx($cup)];
        // ورق أبيض بتظليل أسطواني: اليسار المضاء أفتح من الحافة اليمنى، والزوايا خارج الكوب شفافة
        $this->assertGreaterThan(225, $rgb($cup, (int) ($cx - $w * 0.2), 330)['red']);
        $this->assertGreaterThan($rgb($cup, (int) ($cx + $w * 0.3), 330)['red'] + 25, $rgb($cup, (int) ($cx - $w * 0.2), 330)['red']);
        $this->assertSame(127, $rgb($cup, 2, 390)['alpha']);
        // الغطاء فوق الجسم
        $this->assertLessThan(20, $rgb($cup, $cx, 40)['alpha']);
        // الشعار الأبيض يُطبع داكنًا على الورق الأبيض
        $this->assertLessThan(90, $rgb($cup, $cx, 212)['red']);

        // الحروف البيضاء داخل المربع الأخضر تبقى بيضاء، والمربع بلونه
        $cup = RealCup::image(400, $plate, true);
        $this->assertGreaterThan(200, $rgb($cup, $cx, 212)['red']);
        $green = $rgb($cup, (int) ($cx - $w * 0.15), 212);
        $this->assertGreaterThan($green['red'] + 40, $green['green']);

        // غير المكتسب رمادي باهت
        $off = $rgb(RealCup::image(400, $plate, false), (int) ($cx - $w * 0.15), 212);
        $this->assertSame($off['red'], $off['green']);
        $this->assertGreaterThan(70, $off['alpha']);

        // صفحة التصميم: المعاينة بصورتي الكوب الواقعي من الخادم لنشاط المقهى
        $est = $this->owner->establishment;
        $primary = Activity::where(['establishment_id' => $est->id, 'is_primary' => true])->first()
            ?? Activity::create(['establishment_id' => $est->id, 'name' => 'رئيسي', 'is_primary' => true]);
        $primary->update(['mode' => 'restaurant', 'kind' => 'cafe']);
        $real = $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()->viewData('stampArt')['real'];
        $this->assertCount(2, $real);
        $this->assertStringStartsWith('data:image/png;base64,', $real[0]);
    }

    public function test_default_stamp_is_the_activity_drawing_with_the_logo_on_earned_stamps(): void
    {
        // طلب حسن 25/12 (كوفي رشا V60): علامة الصح الافتراضية غير احترافية؛ الكوب الأبيض للمقهى، والسيارة للمغسلة، وعليه الشعار، وغير المكتسب محجوب
        $est = $this->owner->establishment;
        $primary = Activity::where(['establishment_id' => $est->id, 'is_primary' => true])->first()
            ?? Activity::create(['establishment_id' => $est->id, 'name' => 'رئيسي', 'is_primary' => true]);
        $shape = function (?string $kind, ?string $stamp = null) use ($est, $primary) {
            $primary->update(['mode' => in_array($kind, ['cafe', 'sweets'], true) ? 'restaurant' : 'retail', 'kind' => $kind]);
            $settings = $est->fresh()->settings ?? [];
            $settings['loyalty']['card'] = array_filter(['stamp' => $stamp]);
            $est->forceFill(['settings' => $settings])->save();

            return CardDesign::for($est->fresh())['stamp_shape'];
        };
        $this->assertSame('art:cup', $shape('cafe'));
        $this->assertSame('art:car', $shape('car_wash'));
        $this->assertSame('art:car', $shape('auto_parts'));
        $this->assertSame('art:cupcake', $shape('sweets'));
        $this->assertSame('art:bag', $shape('unknown_kind'));
        // الشكل الذي يختاره التاجر يبقى كما هو
        $this->assertSame('star', $shape('cafe', 'star'));
        foreach (array_keys(StampArt::ICONS) as $k) {
            $this->assertInstanceOf(\GdImage::class, StampArt::png($k), $k);
        }

        // الرسم: ختم مكتسب أبيض عليه الشعار بلون الخلفية، وغير مكتسب باهت، بلا دائرة ولا خانة هدية (BUG-5124)
        $logo = imagecreatetruecolor(100, 100);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 200, 30, 30));
        $img = imagecreatetruecolor(600, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 0, 0, 0));
        Stamps::draw($img, 0, 0, 600, 200, ['have' => 1, 'of' => 2], '#ffffff', '#000000', 'art:cup', $logo);
        // خانتان من اليمين موزعتان على العرض كله (IMG_6734): المكتسب في منتصف النصف الأيمن، ثم غير المكتسب
        $bright = function (int $x0) use ($img) {
            [$max, $dark] = [0, 0];
            for ($x = $x0 - 50; $x < $x0 + 50; $x++) {
                for ($y = 50; $y < 150; $y++) {
                    $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
                    $max = max($max, $c['red']);
                    // الشعار المصمت (مربع أحمر) يُطبع بألوانه على الكوب
                    $dark += $c['red'] > 150 && $c['green'] < 90 && $x > $x0 - 8 && $x < $x0 + 8 && $y > 95 && $y < 120 ? 1 : 0;
                }
            }

            return [$max, $dark];
        };
        [$on, $logoPixels] = $bright(450);
        [$off, $offDark] = $bright(150);
        $this->assertGreaterThan(240, $on);
        $this->assertGreaterThan(0, $logoPixels, 'الشعار مطبوع على الكوب المكتسب');
        $this->assertLessThan(160, $off, 'الختم غير المكتسب باهت');
        // لا خانة هدية بعد الأختام: يسار الخانتين فارغ
        $this->assertSame(0, imagecolorat($img, 40, 100) & 0xFFFFFF);

        // صفحة التصميم: «بحسب النشاط» أول الخيارات ومختار افتراضيًا
        $shape('cafe');
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()->assertSee('بحسب النشاط')->assertSee('name="stamp" value="auto" class="sr-only" checked', false);

        // الترحيل: علامة الصح المحفوظة (الافتراضي القديم) تنتقل إلى «بحسب النشاط»
        $settings = $est->fresh()->settings;
        $settings['loyalty']['card'] = ['stamp' => 'check'];
        $est->forceFill(['settings' => $settings])->save();
        (require database_path('migrations/2027_06_15_000000_loyalty_stamp_by_activity.php'))->up();
        $this->assertSame('auto', $est->fresh()->settings['loyalty']['card']['stamp']);
    }
}
