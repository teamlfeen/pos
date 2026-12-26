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
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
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
        // كل أنواع البطاقات تتحدث (kind = null)، وبطاقة الهدية بألوان القالب نفسه لا بلون المتجر (بلاغ حسن 11/12)
        Queue::assertPushed(RefreshLoyaltyCards::class, fn ($j) => $j->establishmentId === $this->owner->establishment_id && $j->kind === null);
        $gift = (new WalletPass(['kind' => 'gift']))->setRelation('establishment', $this->owner->establishment->fresh());
        $this->assertSame(['bg' => '#1c1917', 'fg' => '#fef3c7', 'label' => '#d4a017'], $gift->colors());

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
        // التصميم المحفوظ قبل TAS-3364 (بلا fields_v) يُضاف إليه آخر طلب ورصيد البطاقات مرة واحدة، وقبل TAS-3373 الكاش باك، وبعد حفظه يبقى اختيار التاجر
        $this->assertSame(['brand', ['code', 'order', 'cards', 'cashback', 'visits'], null, 'pattern', 40], [$n['template'], $n['fields'], $n['logo'], $n['strip'], mb_strlen($n['title'])]);
        $this->assertSame(['code', 'cashback', 'visits'], CardDesign::normalize(['fields' => ['code'], 'fields_v' => 2])['fields']);
        $this->assertSame(['code', 'visits'], CardDesign::normalize(['fields' => ['code'], 'fields_v' => 3])['fields']);
        $this->assertSame(['code'], CardDesign::normalize(['fields' => ['code'], 'fields_v' => 4])['fields']);
        $this->assertSame(['points', 'order', 'tier', 'cards', 'cashback', 'visits'], CardDesign::normalize(['fields' => ['points', 'tier']])['fields']);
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

    /** TAS-3946: ختم من صورة التاجر (المكتمل، وغير المكتمل أو المكتمل باهتًا)، والشعار بلا لوحة، وقسم بطاقة الموظف ومعاينتها */
    public function test_own_stamp_images_logo_plate_and_staff_section(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()
            ->assertSee('صورة من اختيارك')->assertSee('name="stamp_on_file"', false)->assertSee('name="logo_plate"', false)
            ->assertSee('بطاقة الموظف')->assertSee('name="staff_follow"', false)->assertSee('data-pv="staff"', false);
        // «صورة من اختيارك» بلا صورة مرفوضة
        $this->save(['stamp' => 'image'])->assertSessionHasErrors('stamp_on_file');

        $green = imagecreatetruecolor(200, 200);
        imagefill($green, 0, 0, imagecolorallocate($green, 20, 200, 60));
        ob_start();
        imagepng($green);
        $this->save(['stamp' => 'image', 'stamp_on_file' => UploadedFile::fake()->createWithContent('on.png', (string) ob_get_clean()), 'logo_plate' => '0'])->assertSessionHasNoErrors();
        $d = $this->design();
        $this->assertSame(['image', false, null], [$d['stamp'], $d['logo_plate'], $d['stamp_off']]);
        Storage::disk('local')->assertExists($d['stamp_on']);
        $this->assertSame('img:'.$d['stamp_on'].'|', $d['stamp_shape']);

        // تُملأ من اليمين: الختم المكتسب بالصورة كما هي، وغير المكتسب باهت على الخلفية
        $img = imagecreatetruecolor(600, 200);
        \App\Wallet\Stamps::draw($img, 0, 0, 600, 200, ['have' => 1, 'of' => 2], '#ffffff', '#000000', $d['stamp_shape']);
        $rgb = fn (int $x, int $y) => array_values(array_slice(imagecolorsforindex($img, imagecolorat($img, $x, $y)), 0, 3));
        $this->assertSame([20, 200, 60], $rgb(450, 100));
        [, $g] = $rgb(150, 100);
        $this->assertTrue($g > 20 && $g < 100);

        // صورة غير المكتمل تُستخدم كما هي، وحذفها يرجع إلى الباهت، والشكل الآخر يحذف الصورتين من التخزين
        $red = imagecreatetruecolor(200, 200);
        imagefill($red, 0, 0, imagecolorallocate($red, 210, 20, 20));
        ob_start();
        imagepng($red);
        $this->save(['stamp' => 'image', 'stamp_off_file' => UploadedFile::fake()->createWithContent('off.png', (string) ob_get_clean())])->assertSessionHasNoErrors();
        $d2 = $this->design();
        $this->assertSame($d['stamp_on'], $d2['stamp_on']);
        $img = imagecreatetruecolor(600, 200);
        \App\Wallet\Stamps::draw($img, 0, 0, 600, 200, ['have' => 1, 'of' => 2], '#ffffff', '#000000', $d2['stamp_shape']);
        $this->assertSame([210, 20, 20], array_values(array_slice(imagecolorsforindex($img, imagecolorat($img, 150, 100)), 0, 3)));
        $this->save(['stamp' => 'image', 'remove_stamp_off' => 1]);
        $this->assertNull($this->design()['stamp_off']);
        Storage::disk('local')->assertMissing($d2['stamp_off']);

        // الشعار بلا لوحة يصل إلى بطاقة العميل
        $this->assertFalse(WalletPass::for($this->customer)->logoPlate());
    }

    public function test_pkpass_fields_follow_the_design(): void
    {
        Queue::fake();
        $this->customer->forceFill(['loyalty_points' => 300, 'balance' => -45.5])->save();
        $pass = WalletPass::for($this->customer);
        $this->save(['template' => 'emerald', 'fields' => ['points', 'balance', 'code'], 'title' => 'نادي القهوة', 'footer' => 'اشرب عشرة والحادي عشر علينا']);
        $json = ApplePass::json($pass->fresh());

        $this->assertSame(['rgb(6,78,59)', 'rgb(255,255,255)', 'rgb(110,231,183)'], [$json['backgroundColor'], $json['foregroundColor'], $json['labelColor']]);
        $this->assertSame('نادي القهوة', collect($json['storeCard']['backFields'])->firstWhere('key', 'title')['value']);
        // بلا حقول رأس في التصميم: النقاط في الجهة المقابلة للشعار والاسم (بلاغ حسن IMG_6723)، ولا حقل فوق الشريط
        $this->assertSame([['points', 300]], array_map(fn ($f) => [$f['key'], $f['value']], $json['storeCard']['headerFields']));
        $this->assertSame([], $json['storeCard']['primaryFields']);
        $keys = array_column([...$json['storeCard']['secondaryFields'], ...$json['storeCard']['auxiliaryFields']], 'key');
        $this->assertSame(['credit', 'number'], $keys);
        // رقم العميل في الصف الأخير قبل الرمز ولو قلّت الحقول، والقيم فوقه (بلاغ حسن IMG_6723)
        $this->assertSame(['number'], array_column($json['storeCard']['auxiliaryFields'], 'key'));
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
        $this->assertSame(['credit', 'footer', 'branches'], array_column($o['textModulesData'], 'id'));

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
        $this->save(['template' => 'plum', 'fields' => ['points', 'balance'], 'title' => 'نادي الورد', 'footer' => 'هدية في عيد ميلادك', 'barcode_text' => 'none']);

        $this->get(route('wallet.member', $pass->serial))->assertOk()
            ->assertSee('نادي الورد')->assertSee('هدية في عيد ميلادك')->assertSee('background: #4a044e', false)
            ->assertSee('20.00')->assertDontSee($this->customer->code)->assertSee(route('wallet.strip', $pass->serial));
    }

    /** TAS-2966: سبب «عدلت التصميم وما انعكس» كان محددًا معطوبًا في سكربت المعاينة أوقفها بعد الألوان */
    public function test_settings_page_has_every_section_and_no_broken_preview_selector(): void
    {
        $html = $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()
            ->assertSee('name="bg_style"', false)->assertSee('name="logo_place"', false)->assertSee('name="font"', false)->assertSee('name="strip_text"', false)
            ->assertSee('name="places[points]"', false)->assertSee('name="labels[code][en]"', false)->assertSee('name="barcode"', false)
            ->assertSee('name="contacts[whatsapp]"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/querySelector(All)?\(\'[^\']*" dir=/', $html);
    }

    /** الهوية الكاملة: ترتيب الحقول وأماكنها وتسمياتها، ونص الشريط، والعلامة، والرمز ونصه، والتواصل، في Apple وGoogle */
    public function test_full_identity_reaches_apple_and_google(): void
    {
        Queue::fake();
        $this->customer->forceFill(['loyalty_points' => 640, 'balance' => -12])->save();
        $pass = WalletPass::for($this->customer);
        $this->save([
            'template' => 'custom', 'bg' => '#0b3d2e', 'fg' => '#ffffff', 'label' => '#facc15', 'title' => 'نادي الهيل',
            'order' => ['tier', 'points', 'name', 'balance', 'code', 'value'], 'fields' => ['points', 'tier', 'name', 'balance', 'code'],
            'places' => ['tier' => 'secondary', 'points' => 'primary', 'name' => 'header', 'balance' => 'back', 'code' => 'secondary'],
            'labels' => ['points' => ['ar' => 'حبات الهيل', 'en' => 'Beans'], 'name' => ['ar' => 'العضو']],
            'strip_text' => 'رصيدك من الحبات', 'brand' => '1', 'brand_text' => 'هيل وزعفران',
            'barcode' => 'code128', 'barcode_text' => 'custom', 'barcode_custom' => 'امسح لتجمع',
            'contacts' => ['website' => 'hail.sa', 'whatsapp' => '+966 55 123 4567', 'instagram' => 'https://instagram.com/hail.sa', 'address' => 'الرياض، حي الملقا'],
        ])->assertSessionHasNoErrors();
        $d = $this->design();
        $this->assertSame(['tier', 'points', 'name', 'balance', 'code'], $d['fields']);
        $this->assertSame(['https://hail.sa', '+966551234567', 'hail.sa'], [$d['contacts']['website'], $d['contacts']['whatsapp'], $d['contacts']['instagram']]);

        $json = ApplePass::json($pass->fresh());
        $card = $json['storeCard'];
        // العلامة مرسومة بجانب الشعار (logo.png)، واسم البطاقة في الخلف، والرأس لحقول التصميم (بلاغ حسن 25/12)
        $this->assertSame(['هيل وزعفران', 'نادي الهيل'], [ApplePass::brandName($pass->fresh()->content()), collect($card['backFields'])->firstWhere('key', 'title')['value']]);
        $this->assertSame(['holder', 'العضو', $this->customer->name], [$card['headerFields'][0]['key'], $card['headerFields'][0]['label'], $card['headerFields'][0]['value']]);
        $this->assertSame(['points', 'رصيدك من الحبات', 640], [$card['primaryFields'][0]['key'], $card['primaryFields'][0]['label'], $card['primaryFields'][0]['value']]);
        $keys = array_column([...$card['secondaryFields'], ...$card['auxiliaryFields']], 'key');
        $this->assertSame('number', end($keys));
        $back = collect($card['backFields'])->keyBy('key');
        $this->assertSame(12.0, (float) $back['b_balance']['value']);
        $this->assertSame(['https://hail.sa', 'https://wa.me/966551234567', 'https://instagram.com/hail.sa', 'الرياض، حي الملقا'], [$back['c_website']['value'], $back['c_whatsapp']['value'], $back['c_instagram']['value'], $back['c_address']['value']]);
        $this->assertSame(['PKBarcodeFormatCode128', 'امسح لتجمع'], [$json['barcodes'][0]['format'], $json['barcodes'][0]['altText']]);

        $class = GoogleWallet::classBody($pass->fresh());
        $this->assertSame(['هيل وزعفران', 'العضو'], [$class['issuerName'], $class['accountNameLabel']]);
        $this->assertStringContainsString('v='.$pass->fresh()->designVersion(), $class['programLogo']['sourceUri']['uri']);
        $o = GoogleWallet::objectBody($pass->fresh());
        $this->assertSame(['رصيدك من الحبات', 640], [$o['loyaltyPoints']['label'], $o['loyaltyPoints']['balance']['int']]);
        $this->assertSame(['العضو', $this->customer->name], [$o['secondaryLoyaltyPoints']['label'], $o['secondaryLoyaltyPoints']['balance']['string']]);
        $this->assertSame($this->customer->code, $o['accountId']);
        $this->assertSame(['credit', 'branches', 'c_address'], array_values(array_diff(array_column($o['textModulesData'], 'id'), ['tier'])));
        // التواصل بعد التفاصيل واتجاهات الفروع: المباشر أولًا ثم الحسابات (TAS-3218)
        $this->assertSame(['details', 'c_whatsapp', 'c_website', 'c_instagram'], array_values(preg_grep('/^br_/', array_column($o['linksModuleData']['uris'], 'id'), PREG_GREP_INVERT)));
        $this->assertSame('https://wa.me/966551234567', collect($o['linksModuleData']['uris'])->firstWhere('id', 'c_whatsapp')['uri']);
        $this->assertSame(['CODE_128', 'امسح لتجمع'], [$o['barcode']['type'], $o['barcode']['alternateText']]);

        // التسمية الإنجليزية في الواجهة الإنجليزية، وبلا رمز لا barcode
        app()->setLocale('en');
        $this->assertSame('Beans', CardDesign::label($d, 'points'));
        $this->assertSame('Customer no.', CardDesign::label($d, 'code'));
        app()->setLocale('ar');
        $this->save(['barcode' => 'none', 'fields' => ['code']]);
        $this->assertArrayNotHasKey('barcodes', ApplePass::json($pass->fresh()));
        $this->assertArrayNotHasKey('barcode', GoogleWallet::objectBody($pass->fresh()));
    }

    /** الحقول الزائدة عن حد مكانها تنتقل إلى المكان التالي: الرأس والرئيسي إلى الحقول، والحقول إلى خلف البطاقة */
    public function test_overflowing_places_move_to_the_next_place(): void
    {
        $d = CardDesign::normalize(['fields' => array_keys(CardDesign::FIELDS), 'places' => array_fill_keys(array_keys(CardDesign::FIELDS), 'primary')]);
        $e = CardDesign::entries($d, ['points' => 1, 'value' => 2.5, 'tier' => 'ذهبي', 'balance' => 3.0, 'name' => 'سارة', 'code' => 'C-1']);
        $this->assertSame(['points'], array_column($e['primary'], 'field'));
        $this->assertSame(['value', 'tier', 'balance', 'name'], array_column($e['secondary'], 'field'));
        $this->assertSame(['code'], array_column($e['back'], 'field'));
        // القيمة الفارغة لا تشغل مكانًا
        $e = CardDesign::entries($d, ['points' => null, 'value' => null, 'tier' => null, 'balance' => 3.0, 'name' => 'سارة', 'code' => 'C-1']);
        $this->assertSame(['balance'], array_column($e['primary'], 'field'));
    }

    /** الصفحة العامة: التدرج، والشعار في مكانه، والخط، وصورة الخلفية، وحقول الخلف، وروابط التواصل */
    public function test_public_page_renders_background_logo_font_and_contacts(): void
    {
        Queue::fake();
        $pass = WalletPass::for($this->customer);
        $this->save(['bg_style' => 'image'])->assertSessionHasErrors('bg_file');
        $this->save(['template' => 'navy', 'bg_style' => 'gradient', 'bg2' => '#0a0a0a', 'font' => 'naskh', 'logo_place' => 'center', 'logo_size' => 'lg',
            'logo_file' => UploadedFile::fake()->image('l.png', 300, 300), 'fields' => ['points', 'code'], 'places' => ['code' => 'back'],
            'contacts' => ['phone' => '0112345678', 'email' => 'hi@hail.sa']])->assertSessionHasNoErrors();
        $this->get(route('wallet.member', $pass->serial))->assertOk()
            ->assertSee('linear-gradient(135deg, #172554, #0a0a0a)', false)->assertSee('Noto Naskh Arabic', false)->assertSee('max-h-12', false)
            ->assertSee(route('wallet.mark', [$pass->serial, 'v' => $pass->fresh()->designVersion()]), false)
            ->assertSee('href="tel:0112345678"', false)->assertSee('href="mailto:hi@hail.sa"', false)->assertSee($this->customer->code);
        $this->get(route('wallet.mark', $pass->serial))->assertOk();

        $this->save(['bg_style' => 'image', 'bg_file' => UploadedFile::fake()->image('b.jpg', 1600, 1600)])->assertSessionHasNoErrors();
        $d = $this->design();
        $this->assertSame([1012, 638], array_slice(getimagesizefromstring(Storage::disk('local')->get($d['bg_image'])), 0, 2));
        $this->get(route('wallet.member', $pass->serial))->assertSee(route('wallet.bg', [$pass->serial, 'v' => $pass->fresh()->designVersion()]), false);
        $this->get(route('wallet.bg', $pass->serial))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->save(['remove_bg' => 1]);
        Storage::disk('local')->assertMissing($d['bg_image']);
        $this->assertSame('solid', $this->design()['bg_style']);
    }
}
