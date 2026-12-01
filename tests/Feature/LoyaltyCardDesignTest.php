<?php

namespace Tests\Feature;

use App\Jobs\RefreshLoyaltyCards;
use App\Jobs\RefreshWalletPass;
use App\Models\Party;
use App\Models\User;
use App\Models\WalletPass;
use App\Wallet\ApplePass;
use App\Wallet\CardDesign;
use App\Wallet\GoogleWallet;
use App\Wallet\Strip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تصميم بطاقة العميل (TAS-2874): الحفظ والتطبيع، وحقول pkpass وكائن Google، والصفحة العامة، وتحديث البطاقات الموجودة */
class LoyaltyCardDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->customer = Party::where(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true])->orderBy('id')->firstOrFail();
        config(['wallet.google' => ['issuer_id' => '3388000000012345678', 'service_account' => null, 'api_url' => 'https://wallet.test/v1']]);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('loyalty.card.update'), $data + ['template' => 'brand', 'strip' => 'pattern']);
    }

    private function design(): array
    {
        return CardDesign::for($this->owner->establishment->fresh());
    }

    public function test_page_shows_templates_and_live_preview(): void
    {
        $this->actingAs($this->owner)->get(route('loyalty.index'))->assertOk()->assertSee(route('loyalty.card'));
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()
            ->assertSee('أسود كلاسيكي')->assertSee('ألوان مخصصة')->assertSee('data-pv="apple"', false)->assertSee('data-pv="google"', false)->assertSee('data-pv="page"', false);
        // صلاحية الإعدادات مطلوبة
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('settings'));
        if ($cashier) {
            $this->actingAs($cashier)->get(route('loyalty.card'))->assertForbidden();
        }
    }

    public function test_saving_normalizes_and_refreshes_existing_cards(): void
    {
        Queue::fake();
        $this->save(['template' => 'gold', 'fields' => ['points', 'tier', 'nonsense'], 'title' => '  بطاقة   الذهب  ', 'footer' => 'قهوة مجانية كل 1000 نقطة'])
            ->assertSessionHasErrors('fields.2');
        $this->save(['template' => 'gold', 'fields' => ['points', 'tier'], 'title' => '  بطاقة   الذهب  ', 'footer' => 'قهوة مجانية كل 1000 نقطة'])
            ->assertRedirect(route('loyalty.card'))->assertSessionHas('status');
        $d = $this->design();
        $this->assertSame(['gold', ['points', 'tier'], 'بطاقة الذهب', 'قهوة مجانية كل 1000 نقطة', 'pattern'], [$d['template'], $d['fields'], $d['title'], $d['footer'], $d['strip']]);
        $this->assertSame(['bg' => '#1c1917', 'fg' => '#fef3c7', 'label' => '#d4a017'], CardDesign::colors($this->owner->establishment->fresh()));
        Queue::assertPushed(RefreshLoyaltyCards::class, fn ($j) => $j->establishmentId === $this->owner->establishment_id);

        // قيم غير صالحة: قالب مجهول ولون ليس سداسيًا يُرفضان، والمخصص يحتاج خلفية
        $this->save(['template' => 'neon'])->assertSessionHasErrors('template');
        $this->save(['template' => 'custom', 'bg' => 'red'])->assertSessionHasErrors('bg');
        $this->save(['template' => 'custom'])->assertSessionHasErrors('bg');
        // صورة الشريط مطلوبة لنوع «صورة»
        $this->save(['strip' => 'image'])->assertSessionHasErrors('strip_file');

        // المخصص: نص غير مقروء يُستبدل بالأعلى تباينًا مع تنبيه
        $this->save(['template' => 'custom', 'bg' => '#FFFFFF', 'fg' => '#fefefe', 'label' => '#0f766e', 'fields' => ['code']])->assertSessionHas('warning');
        $c = CardDesign::colors($this->owner->establishment->fresh());
        $this->assertSame(['#ffffff', '#09090b', '#0f766e'], [$c['bg'], $c['fg'], $c['label']]);
        // التطبيع يُهمل المفاتيح المجهولة والصور غير الموجودة
        $n = CardDesign::normalize(['template' => 'x', 'fields' => ['code', 'hack'], 'logo' => 'missing.png', 'strip' => 'image', 'title' => str_repeat('أ', 90)]);
        $this->assertSame(['brand', ['code'], null, 'pattern', 40], [$n['template'], $n['fields'], $n['logo'], $n['strip'], mb_strlen($n['title'])]);
    }

    public function test_uploaded_logo_and_strip_are_stored_and_replaced(): void
    {
        Queue::fake();
        $this->save(['strip' => 'image', 'strip_file' => UploadedFile::fake()->image('s.jpg', 2000, 600), 'logo_file' => UploadedFile::fake()->image('l.png', 1200, 1200)])->assertSessionHasNoErrors();
        $d = $this->design();
        $this->assertSame('image', $d['strip']);
        Storage::disk('local')->assertExists([$d['strip_image'], $d['logo']]);
        $this->assertSame([1125, 432], array_slice(getimagesizefromstring(Storage::disk('local')->get($d['strip_image'])), 0, 2));
        $this->assertSame(660, getimagesizefromstring(Storage::disk('local')->get($d['logo']))[0]);

        // الشريط في البطاقة من الصورة، والشعار من الشعار الخاص، والصفحة تعرض الشريط
        $pass = WalletPass::for($this->customer);
        $this->assertArrayHasKey('strip@3x.png', Strip::apple($pass->content(), $pass->design(), $pass->colors()));
        $this->get(route('wallet.strip', $pass->serial))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('wallet.logo', $pass->serial))->assertOk();
        $this->assertSame($d['logo'], $pass->logoPath());

        // استبدال الشعار يحذف القديم، وحذفه يرجع إلى شعار المنشأة، وبلا شريط لا صورة
        $this->save(['strip' => 'none', 'logo_file' => UploadedFile::fake()->image('l2.png', 200, 200)]);
        Storage::disk('local')->assertMissing($d['logo']);
        $this->save(['strip' => 'none', 'remove_logo' => 1]);
        $this->assertNull($this->design()['logo']);
        $this->assertSame([], Strip::apple($pass->content(), $pass->fresh()->design(), $pass->colors()));
        $this->get(route('wallet.strip', $pass->serial))->assertNotFound();
    }

    public function test_pkpass_fields_follow_the_design(): void
    {
        Queue::fake();
        $this->customer->forceFill(['loyalty_points' => 300, 'balance' => -45.5])->save();
        $pass = WalletPass::for($this->customer);
        $this->save(['template' => 'emerald', 'fields' => ['points', 'balance', 'code'], 'title' => 'نادي القهوة', 'footer' => 'اشرب عشرة والحادي عشر علينا']);
        $json = ApplePass::json($pass->fresh());

        $this->assertSame(['rgb(6,78,59)', 'rgb(255,255,255)', 'rgb(110,231,183)'], [$json['backgroundColor'], $json['foregroundColor'], $json['labelColor']]);
        $this->assertSame('نادي القهوة', $json['storeCard']['headerFields'][0]['label']);
        $this->assertSame([300], array_column($json['storeCard']['primaryFields'], 'value'));
        $keys = array_column([...$json['storeCard']['secondaryFields'], ...$json['storeCard']['auxiliaryFields']], 'key');
        $this->assertSame(['credit', 'number'], $keys);
        $this->assertSame(45.5, collect($json['storeCard']['secondaryFields'])->firstWhere('key', 'credit')['value']);
        $this->assertSame('اشرب عشرة والحادي عشر علينا', collect($json['storeCard']['backFields'])->firstWhere('key', 'footer')['value']);

        // بلا النقاط: رقم العميل رئيسي، ولا اسم ولا قيمة
        $this->save(['template' => 'emerald', 'fields' => ['code']]);
        $json = ApplePass::json($pass->fresh());
        $this->assertSame([['code', $this->customer->code]], array_map(fn ($f) => [$f['key'], $f['value']], $json['storeCard']['primaryFields']));
        $this->assertSame([], [...$json['storeCard']['secondaryFields'], ...$json['storeCard']['auxiliaryFields']]);

        // كل الحقول: أربعة على الأكثر تحت النقاط
        $this->save(['template' => 'emerald', 'fields' => array_keys(CardDesign::FIELDS)]);
        $json = ApplePass::json($pass->fresh());
        $this->assertLessThanOrEqual(4, count([...$json['storeCard']['secondaryFields'], ...$json['storeCard']['auxiliaryFields']]));
    }

    public function test_google_class_and_object_follow_the_design_and_existing_cards_update(): void
    {
        Queue::fake();
        $this->customer->forceFill(['loyalty_points' => 120, 'balance' => -10])->save();
        $pass = WalletPass::for($this->customer);
        $this->save(['template' => 'navy', 'fields' => ['points', 'name', 'balance'], 'title' => 'بطاقة النخبة', 'footer' => 'شكرًا لولائك']);
        $pass = $pass->fresh();

        $class = GoogleWallet::classBody($pass);
        $this->assertSame(['#172554', 'بطاقة النخبة'], [$class['hexBackgroundColor'], $class['programName']]);
        $this->assertStringContainsString(route('wallet.strip', $pass->serial), $class['heroImage']['sourceUri']['uri']);
        $o = GoogleWallet::objectBody($pass);
        $this->assertSame([120, $this->customer->name], [$o['loyaltyPoints']['balance']['int'], $o['accountName']]);
        $this->assertArrayNotHasKey('accountId', $o);
        $this->assertArrayNotHasKey('secondaryLoyaltyPoints', $o);
        $this->assertSame(['credit', 'footer'], array_column($o['textModulesData'], 'id'));

        // التحديث: تتغير كل البطاقات، وتُحدَّث فئة Google، ثم البطاقات المضافة إلى المحافظ فقط
        $other = WalletPass::for(Party::where(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true])->where('id', '!=', $this->customer->id)->firstOrFail());
        $pass->forceFill(['google_issued_at' => now()])->save();
        $dir = sys_get_temp_dir().'/card-'.uniqid();
        mkdir($dir);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        file_put_contents($dir.'/g.json', json_encode(['client_email' => 'w@test.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['wallet.google.service_account' => $dir.'/g.json']);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 't']), 'wallet.test/*' => Http::response(['id' => 'x'])]);
        $this->travel(2)->seconds();

        (new RefreshLoyaltyCards($this->owner->establishment_id))->handle();

        $this->assertTrue($other->fresh()->updated_at->gt($other->updated_at));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_contains($r->url(), '/loyaltyClass/') && $r['programName'] === 'بطاقة النخبة');
        Queue::assertPushed(RefreshWalletPass::class, fn ($j) => $j->passId === $pass->id);
        Queue::assertNotPushed(RefreshWalletPass::class, fn ($j) => $j->passId === $other->id);
        @unlink($dir.'/g.json');
        @rmdir($dir);
    }

    public function test_public_page_uses_the_design(): void
    {
        Queue::fake();
        $this->customer->forceFill(['loyalty_points' => 75, 'balance' => -20])->save();
        $pass = WalletPass::for($this->customer);
        $this->save(['template' => 'plum', 'fields' => ['points', 'balance'], 'title' => 'نادي الورد', 'footer' => 'هدية في عيد ميلادك']);

        $this->get(route('wallet.member', $pass->serial))->assertOk()
            ->assertSee('نادي الورد')->assertSee('هدية في عيد ميلادك')->assertSee('background: #4a044e', false)
            ->assertSee('20.00')->assertDontSee($this->customer->code)->assertSee(route('wallet.strip', $pass->serial));
    }
}
