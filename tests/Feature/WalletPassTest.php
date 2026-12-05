<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\Party;
use App\Models\User;
use App\Models\WalletDevice;
use App\Models\WalletPass;
use App\Services\GiftCardService;
use App\Services\Loyalty;
use App\Wallet\GoogleWallet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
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
        $this->assertSame((int) $this->customer->loyalty_points, $json['storeCard']['primaryFields'][0]['value']);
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
        $other = User::where('email', 'restaurant@sabeel.test')->first();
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

    public function test_google_save_link_is_a_signed_jwt_with_class_and_object(): void
    {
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
        // اسم البراند في رأس البطاقة يمينًا، ولا شعار للمنصة إن لم ترفع المنشأة شعارها
        $est->update(['brand_name' => 'براند ريم']);
        $files = $this->unzip($this->get(route('wallet.apple', $pass->serial))->getContent());
        $header = json_decode($files['pass.json'], true)['storeCard']['headerFields'][0];
        $this->assertSame(['براند ريم', 'PKTextAlignmentRight'], [$header['value'], $header['textAlignment']]);
        $this->assertArrayNotHasKey('logoText', json_decode($files['pass.json'], true));
        $this->assertArrayNotHasKey('logo.png', $files);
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
}
