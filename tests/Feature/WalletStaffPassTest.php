<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\TableRequest;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\RegisterSessionService;
use App\Wallet\ApplePass;
use App\Wallet\GoogleWallet;
use App\Wallet\StaffPass;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** TAS-3938: بطاقة الموظف في Apple Wallet وGoogle Wallet — إشعار على شاشة القفل حين يصل طلب جديد يخصه */
class WalletStaffPassTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signupStore([
            'store_name' => 'مطعم البطاقة', 'owner_name' => 'ريم', 'email' => 'staffpass@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'staffpass@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->register->openSession || app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        $this->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1, 'minutes' => 15]]])->assertSessionHasNoErrors();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');

        // شهادة موقّعة ذاتيًا ومفتاح حساب خدمة Google للتجربة (كما في WalletOrderPassTest)
        $this->dir = sys_get_temp_dir().'/wallet-staff-'.uniqid();
        mkdir($this->dir);
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'Pass Type ID: pass.test.pos'], $key), null, $key, 30), $certPem);
        openssl_pkey_export($key, $keyPem);
        file_put_contents($this->dir.'/pass.pem', $certPem.$keyPem);
        file_put_contents($this->dir.'/wwdr.pem', $certPem);
        $gkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($gkey, $gPem);
        file_put_contents($this->dir.'/google.json', json_encode(['client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $gPem]));
        config([
            'wallet.apple' => ['pass_type_id' => 'pass.test.pos', 'team_id' => 'TEAM123456', 'certificate' => $this->dir.'/pass.pem', 'password' => '', 'wwdr' => $this->dir.'/wwdr.pem', 'push_url' => 'https://apns.test'],
            'wallet.google' => ['issuer_id' => '3388000000012345678', 'service_account' => $this->dir.'/google.json', 'api_url' => 'https://wallet.test/v1'],
        ]);
        Http::fake([
            'apns.test/*' => Http::response('', 200),
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'g-token', 'expires_in' => 3600]),
            'wallet.test/*' => Http::response(['id' => 'x']),
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** طلب منيو للاستلام من جوال الزبون (ينتظر قبول المطعم) */
    private int $phone = 0;

    private function menuOrder(): TableRequest
    {
        auth()->logout();
        $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), ['method' => 'pickup', 'name' => 'شهد', 'phone' => '053073103'.$this->phone++, 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertCreated();

        return TableRequest::latest('id')->first();
    }

    /** يضيف الموظف بطاقته ويسجّلها جهازه في Apple Wallet ويحفظها في Google Wallet */
    private function addPass(User $user): WalletPass
    {
        $this->actingAs($user)->get(route('me.account.wallet', 'apple'))->assertRedirect();
        $pass = WalletPass::where('user_id', $user->id)->sole();
        $this->postJson("/api/wallet/apple/v1/devices/dev{$user->id}/registrations/pass.test.pos/{$pass->serial}", ['pushToken' => 'tok'.$user->id], ['Authorization' => 'ApplePass '.$pass->auth_token])->assertCreated();
        $pass->forceFill(['google_issued_at' => now()])->save();
        Cache::flush();

        return $pass;
    }

    private function kitchenUser(): User
    {
        $role = Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'المطبخ'])->firstOrFail();
        $user = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'سالم الطاهي', 'email' => 'chef@food.test', 'password' => 'Secret123', 'role' => 'employee', 'role_id' => $role->id, 'is_active' => true]);
        $user->branches()->attach($this->register->branch_id);

        return $user;
    }

    private function field(WalletPass $pass, string $key): ?array
    {
        $card = ApplePass::json($pass->fresh())['storeCard'];

        return collect([...$card['primaryFields'], ...$card['secondaryFields'], ...$card['auxiliaryFields'], ...$card['backFields']])->firstWhere('key', $key);
    }

    public function test_the_account_page_adds_the_staff_pass_and_it_shows_the_name_store_branch_and_waiting_count(): void
    {
        $this->actingAs($this->owner)->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
            ->get(route('me.account'))->assertOk()->assertSee('data-account-wallet', false)->assertSee('أضف بطاقتي إلى المحفظة')
            ->assertSee('أضف إلى Apple Wallet')->assertDontSee('أضف إلى Google Wallet')->assertSee('طلبات المنيو')->assertSee('تذاكر المطبخ');
        $this->assertSame(0, WalletPass::where('kind', 'staff')->count()); // لا تُصدر حتى يضغط

        $go = $this->get(route('me.account.wallet', 'apple'));
        $pass = WalletPass::where('user_id', $this->owner->id)->sole();
        $go->assertRedirect(route('wallet.apple', $pass->serial));
        $this->assertSame(['staff', '0'], [$pass->kind, $pass->state]);
        $this->get(route('wallet.apple', $pass->serial))->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
        $json = ApplePass::json($pass);
        $this->assertSame(['waiting', 0], [$json['storeCard']['headerFields'][0]['key'], $json['storeCard']['headerFields'][0]['value']]);
        $this->assertSame('ريم', $this->field($pass, 'holder')['value']);
        $this->assertSame($this->register->branch->name, $this->field($pass, 'branch')['value']);
        $this->assertSame('مطعم البطاقة', $json['organizationName']);
        $this->assertSame('طلب جديد %@', $this->field($pass, 'latest')['changeMessage']);
        // اسم المتجر مرسوم بجانب الشعار في logo.png، والعدد مقابله، و«آخر طلب» في الخلف لا يتكرر على الوجه (بلاغ حسن 25/12)
        $this->assertSame('مطعم البطاقة', ApplePass::brandName($pass->content()));
        $this->assertSame('—', $this->field($pass, 'recent')['value']);
        $this->assertNotNull(collect($json['storeCard']['backFields'])->firstWhere('key', 'latest'));
        $this->assertArrayNotHasKey('posterGeneric', $json);
        $this->assertArrayNotHasKey('barcodes', $json);
        $this->assertArrayNotHasKey('expirationDate', $json);
        // البطاقة الذكية في iOS 27 (TAS-3940): نمط Poster بالحقول نفسها، وزر «الطلبات» يفتح الطلبات المنتظرة، وصور Poster في الملف
        config(['wallet.apple.poster' => true]);
        $this->assertSame(['brand', 'waiting'], [ApplePass::json($pass)['posterGeneric']['headerFields'][0]['key'], ApplePass::json($pass)['posterGeneric']['footerFields'][0]['key']]);
        $this->assertSame('طلب جديد %@', collect(ApplePass::json($pass)['posterGeneric']['backFields'])->firstWhere('key', 'latest')['changeMessage']);
        config(['wallet.apple.featured_actions' => true]);
        $this->assertSame([['identifier' => 'order', 'type' => 'order', 'url' => route('menu-orders.index', ['tab' => 'pending'])]], ApplePass::json($pass)['featuredActions']);
        $zip = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($zip, ApplePass::build($pass->fresh()));
        $files = new \ZipArchive;
        $files->open($zip);
        $this->assertNotFalse($files->locateName('artwork@2x.png'));
        // بلا شعار مرفوع: لا شريط (BUG-5124)
        $this->assertFalse($files->locateName('strip@3x.png'));
        $this->assertNotFalse($files->locateName('icon.png'));
        $files->close();
        unlink($zip);
        // الرابط العام لا يعرض شيئًا بلا دخول: يحوّل إلى صفحة الطلبات
        $this->get(route('wallet.member', $pass->serial))->assertRedirect(route('menu-orders.index', ['tab' => 'pending']));
        // Google: الفئة والكائن
        $this->assertSame('بطاقة الموظف', GoogleWallet::classBody($pass)['programName']);
        $this->assertSame(['int' => 0], GoogleWallet::objectBody($pass)['loyaltyPoints']['balance']);
    }

    public function test_a_new_menu_order_reaches_the_lock_screen_and_accepting_it_updates_the_count_quietly(): void
    {
        $pass = $this->addPass($this->owner);
        $req = $this->menuOrder();
        // طلب حسن (25/12): آخر طلب برقمه وعميله ومبلغه، وآخر الطلبات على الوجه وفي الخلف
        $ref = '#'.\App\Support\MenuReceipt::ref($req).' — شهد — '.rtrim(rtrim(number_format((float) $req->total, 2), '0'), '.').' ر.س';
        $pass->refresh();
        $this->assertSame(['1', $ref], [$pass->state, $pass->notice]);
        $this->assertSame(1, ApplePass::json($pass)['storeCard']['headerFields'][0]['value']);
        $this->assertSame($ref, $this->field($pass, 'latest')['value']);
        $this->assertSame($ref, $this->field($pass, 'recent')['value']);
        $this->assertSame($ref, $this->field($pass, 'recent_all')['value']);
        $this->assertSame($ref, collect(GoogleWallet::objectBody($pass->fresh())['textModulesData'])->firstWhere('id', 'recent')['body']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok'.$this->owner->id);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'loyaltyObject/') && $r->method() === 'PATCH'
            && ($r['messages'][0]['body'] ?? null) === 'طلب جديد '.$ref && $r['messages'][0]['messageType'] === 'TEXT_AND_NOTIFY');

        // القبول يُخرجه من الانتظار ويرسله للمطبخ: تذكرة المطبخ طلب منتظر جديد للمالك (له صلاحية المطبخ)
        Cache::flush();
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $pass->refresh();
        $this->assertSame(['1', '#'.$order->number.' — المطبخ'], [$pass->state, $pass->notice]);

        // التحضير تغيّر حالة لا طلب جديد: يتحدث العدد بلا إشعار جديد
        Http::fake(['*' => Http::response(['id' => 'x'])]);
        Cache::flush();
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'preparing'])->assertOk();
        $this->assertSame('0', $pass->fresh()->state);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'loyaltyObject/') && ! isset($r['messages']));
        Http::assertNotSent(fn (HttpRequest $r) => isset($r['messages']));
    }

    /** طلب حسن (25/12): طلب المنيو المدفوع إلكترونيًا يُنشأ «unpaid» ولا يصل المطعم إلا بعد الدفع، فالإشعار عند الدفع لا عند الإنشاء */
    public function test_a_paid_menu_order_notifies_when_its_payment_arrives(): void
    {
        $pass = $this->addPass($this->owner);
        $req = $this->menuOrder();
        $req->forceFill(['status' => \App\Services\MenuPayments::UNPAID])->saveQuietly();
        $pass->forceFill(['state' => '0', 'notice' => null])->saveQuietly();
        Http::fake(['*' => Http::response(['id' => 'x'])]);
        Cache::flush();

        $this->assertSame('—', $this->field($pass, 'recent')['value']); // غير المدفوع لم يصل المطعم
        $req->update(['status' => 'pending', 'paid_at' => now()]);
        $ref = \App\Wallet\StaffPass::line('#'.\App\Support\MenuReceipt::ref($req), 'شهد', $req->total);
        $pass->refresh();
        $this->assertSame(['1', $ref], [$pass->state, $pass->notice]);
        $this->assertSame($ref, $this->field($pass, 'latest')['value']);
        Http::assertSent(fn (HttpRequest $r) => ($r['messages'][0]['body'] ?? null) === 'طلب جديد '.$ref);

        // الرفض بعدها تغيّر حالة: يصفر العدد بلا إشعار
        Http::fake(['*' => Http::response(['id' => 'x'])]);
        Cache::flush();
        $req->update(['status' => 'rejected']);
        $this->assertSame(['0', $ref], [$pass->fresh()->state, $pass->fresh()->notice]);
        Http::assertNotSent(fn (HttpRequest $r) => isset($r['messages']));
    }

    public function test_updates_are_throttled_and_the_employee_chooses_the_order_types(): void
    {
        $pass = $this->addPass($this->owner);
        $this->menuOrder();
        $this->menuOrder();
        // الطلبان المتلاحقان: تحديث فوري للأول، والثاني في تحديث مؤجل واحد (طابور الاختبار متزامن)، وما بعدهما داخل المدة لا يُرسل
        $this->menuOrder();
        $this->assertSame('3', $pass->fresh()->state);
        $this->assertCount(2, collect(Http::recorded())->filter(fn ($x) => str_contains($x[0]->url(), 'apns.test')));

        // يوقف إشعارات المنيو: لا تُحسب ولا تُشعر
        Cache::flush();
        $this->actingAs($this->owner)->post(route('me.account.wallet.channels'), ['channels' => ['kitchen']])->assertRedirect()->assertSessionHas('status', 'حُفظت إشعارات بطاقة المحفظة.');
        $this->assertSame(['kitchen'], StaffPass::chosen($this->owner->fresh()));
        $this->assertSame(0, ApplePass::json($pass->fresh())['storeCard']['headerFields'][0]['value']);
        Http::fake(['*' => Http::response(['id' => 'x'])]);
        Cache::flush();
        $this->menuOrder();
        Http::assertNothingSent();
        $this->assertSame('تذاكر المطبخ', __(StaffPass::CHANNELS['kitchen']));
        $this->assertSame('المطبخ', $this->field($pass, 'channels')['value']);
    }

    public function test_the_kitchen_employee_gets_only_kitchen_tickets_and_the_pass_stops_when_deactivated(): void
    {
        $chef = $this->kitchenUser();
        $this->assertSame(['kitchen'], StaffPass::available($chef));
        $pass = $this->addPass($chef);
        $req = $this->menuOrder();
        $this->assertSame('0', $pass->fresh()->state); // طلب المنيو ليس من صلاحياته
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok'.$chef->id);

        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $this->assertSame(['1', '#'.$order->number.' — المطبخ'], [$pass->fresh()->state, $pass->fresh()->notice]);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok'.$chef->id);

        // الإيقاف: البطاقة موقوفة في Apple وGoogle، ولا تُشعر بعدها
        $chef->createToken('app');
        Cache::flush();
        $this->actingAs($this->owner)->put(route('users.update', $chef), ['name' => $chef->name, 'email' => $chef->email, 'role_id' => $chef->role_id, 'branches' => [$this->register->branch_id], 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertTrue(ApplePass::json($pass->fresh())['voided']);
        $this->assertSame('INACTIVE', GoogleWallet::objectBody($pass->fresh())['state']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'loyaltyObject/') && $r['state'] === 'INACTIVE');
        $this->actingAs($chef->fresh())->get(route('me.account.wallet', 'apple'))->assertRedirect(route('login')); // الموقوف يخرج من جلسته (BUG-4574)
        $this->assertSame(0, $chef->tokens()->count()); // مستمع الرسوم الإضافية لم يعد يوقف بقية مستمعي User::updated (إخراج الموقوف من التطبيق، TAS-3066)
        Http::fake(['*' => Http::response(['id' => 'x'])]);
        Cache::flush();
        $this->menuOrder();
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === 'https://apns.test/3/device/tok'.$chef->id);

        // الحذف: تبقى البطاقة بلا صاحب فتظهر موقوفة
        $chef->delete();
        $this->assertNull($pass->fresh()->user_id);
        $this->assertTrue(ApplePass::json($pass->fresh())['voided']);
        config(['wallet.apple.featured_actions' => true]);
        $this->assertArrayNotHasKey('featuredActions', ApplePass::json($pass->fresh())); // الموقوفة بلا أزرار
    }

    public function test_the_staff_app_gets_the_wallet_link_for_its_device_and_saves_the_choice(): void
    {
        $token = $this->owner->createToken('app')->plainTextToken;
        $android = ['Authorization' => 'Bearer '.$token, 'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36'];
        $res = $this->getJson('/api/v1/wallet-pass', $android)->assertOk();
        $pass = WalletPass::where('user_id', $this->owner->id)->sole();
        $this->assertSame(['menu', 'kitchen'], $res->json('data.channels'));
        $this->assertSame(route('wallet.google', $pass->serial), $res->json('data.google_url'));
        $this->assertNull($res->json('data.apple_url'));
        $this->putJson('/api/v1/wallet-pass', ['channels' => ['menu']], $android)->assertOk()->assertJsonPath('data.channels', ['menu']);
        $this->putJson('/api/v1/wallet-pass', ['channels' => ['bad']], $android)->assertUnprocessable();
    }

    public function test_the_staff_pass_shows_the_store_logo_large_in_the_middle_of_the_strip(): void
    {
        // طلب حسن (BUG-5124، IMG_6722): الشعار كبير في الوسط على لون البطاقة بلا تدرج ولا نقش
        \Illuminate\Support\Facades\Storage::fake('local');
        $logo = imagecreatetruecolor(300, 300);
        imagesavealpha($logo, true);
        imagealphablending($logo, false);
        imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
        imagefilledellipse($logo, 150, 150, 260, 260, imagecolorallocate($logo, 220, 30, 40));
        ob_start();
        imagepng($logo);
        \Illuminate\Support\Facades\Storage::disk('local')->put('logos/b5124.png', (string) ob_get_clean());
        $est = $this->owner->establishment;
        $settings = $est->settings ?? [];
        $settings['invoice']['logo'] = 'logos/b5124.png';
        $est->forceFill(['settings' => $settings])->save();
        $this->actingAs($this->owner)->get(route('me.account.wallet', 'apple'));
        $pass = WalletPass::where('user_id', $this->owner->id)->sole();
        $zip = tempnam(sys_get_temp_dir(), 'pk');
        file_put_contents($zip, ApplePass::build($pass->fresh()));
        $files = new \ZipArchive;
        $files->open($zip);
        $strip = imagecreatefromstring((string) $files->getFromName('strip@3x.png'));
        $files->close();
        unlink($zip);
        $this->assertSame([1125, 432], [imagesx($strip), imagesy($strip)]);
        $rgb = fn (int $x, int $y) => array_values(array_slice(imagecolorsforindex($strip, imagecolorat($strip, $x, $y)), 0, 3));
        // الشعار الملوّن في الوسط على لوحة بيضاء (البطاقة داكنة)، والأطراف لون البطاقة نفسه في الأعلى والأسفل (بلا تدرج)
        [$r, $g] = $rgb(562, 216);
        $this->assertTrue($r > 200 && $g < 80);
        $this->assertSame([255, 255, 255], $rgb(562, 70));
        $bg = array_map(fn ($i) => hexdec(substr($pass->colors()['bg'], $i, 2)), [1, 3, 5]);
        $this->assertSame($bg, $rgb(20, 10));
        $this->assertSame($bg, $rgb(20, 420));
    }

    /** TAS-3946: بطاقة الموظف تتبع تصميم بطاقة العميل، أو قالبًا وشعارًا مستقلين، والشعار بلا لوحة إن اختار التاجر ذلك */
    public function test_the_staff_pass_follows_the_customer_card_or_its_own_design(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Queue::fake();
        $this->actingAs($this->owner)->get(route('me.account.wallet', 'apple'));
        $pass = WalletPass::where('user_id', $this->owner->id)->sole();
        $save = fn (array $d) => $this->actingAs($this->owner)->put(route('loyalty.card.update'), $d + ['template' => 'gold', 'strip' => 'pattern'])->assertSessionHasNoErrors();

        // يتبع بطاقة العميل افتراضيًا: ألوانها
        $save([]);
        $this->assertSame(['bg' => '#1c1917', 'fg' => '#fef3c7', 'label' => '#d4a017'], $pass->fresh()->colors());
        $version = $pass->fresh()->designVersion();

        // تصميم مستقل بألوان مخصصة وشعار خاص بلا لوحة
        $logo = imagecreatetruecolor(300, 300);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 220, 30, 40));
        ob_start();
        imagepng($logo);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('staff.png', (string) ob_get_clean());
        $save(['staff_follow' => '0', 'staff_template' => 'custom', 'staff_bg' => '#0b3d2e', 'staff_fg' => '#ffffff', 'staff_label' => '#9ae6b4', 'staff_logo_file' => $file, 'staff_logo_plate' => '0']);
        $staff = \App\Wallet\CardDesign::staff($this->owner->establishment->fresh());
        $this->assertSame([false, 'custom', false], [$staff['follow'], $staff['template'], $staff['logo_plate']]);
        $fresh = $pass->fresh();
        $this->assertSame(['bg' => '#0b3d2e', 'fg' => '#ffffff', 'label' => '#9ae6b4'], $fresh->colors());
        $this->assertSame($staff['logo'], $fresh->logoPath());
        $this->assertNotSame($version, $fresh->designVersion());
        // بطاقة العميل لا تتأثر
        $this->assertSame('#1c1917', \App\Wallet\CardDesign::colors($this->owner->establishment->fresh())['bg']);

        // الشريط: الشعار الأحمر في الوسط بلا لوحة بيضاء حوله، على لون البطاقة المستقل
        $strip = imagecreatefromstring(\App\Wallet\Strip::staff($fresh->establishment, $fresh->logoPath(), $fresh->colors(), $fresh->logoPlate())['strip@3x.png']);
        $rgb = fn (int $x, int $y) => array_values(array_slice(imagecolorsforindex($strip, imagecolorat($strip, $x, $y)), 0, 3));
        [$r, $g] = $rgb(562, 216);
        $this->assertTrue($r > 200 && $g < 80);
        $this->assertSame([11, 61, 46], $rgb(20, 10));
        $this->assertSame([11, 61, 46], $rgb(762, 216));

        // الرجوع إلى «مثل بطاقة العميل» يعيد ألوانها
        $save(['staff_follow' => '1']);
        $this->assertSame('#1c1917', $pass->fresh()->colors()['bg']);
    }

    /** TAS-3945: منبّه الطلب الجديد في المتصفح — ما ينتظر الموظف في قنوات بطاقته، وأعلى رقم في كل قناة ليرن المتصفح حتى يُسكت أو يُقبل الطلب */
    public function test_the_order_alarm_reports_waiting_orders_until_they_are_accepted(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee('data-order-alarm="'.route('me.order-alarm', [], false).'"', false);
        $this->getJson(route('me.order-alarm'))->assertOk()->assertJson(['count' => 0, 'last' => [], 'lines' => []]);

        $req = $this->menuOrder();
        $this->actingAs($this->owner)->getJson(route('me.order-alarm'))->assertOk()
            ->assertJson(['count' => 1, 'last' => ['menu' => $req->id], 'lines' => ['طلبات المنيو: 1'], 'url' => route('menu-orders.index', ['tab' => 'pending'])]);
        $second = $this->menuOrder();
        $this->actingAs($this->owner)->getJson(route('me.order-alarm'))->assertJson(['count' => 2, 'last' => ['menu' => $second->id], 'lines' => ['طلبات المنيو: 2']]);

        // القبول يُخرجه من الانتظار، وتذكرة المطبخ طلب منتظر جديد للمالك (له صلاحية المطبخ)
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $second), ['register' => $this->register->id])->assertOk();
        $res = $this->getJson(route('me.order-alarm'))->assertJson(['count' => 2, 'last' => ['menu' => $req->id]]);
        $this->assertSame(KitchenTicket::max('id'), $res->json('last.kitchen'));
        $this->assertSame(['طلبات المنيو: 1', 'تذاكر المطبخ: 1'], $res->json('lines'));
    }

    public function test_the_order_alarm_follows_the_preferences_and_the_staff_pass_channels(): void
    {
        $this->actingAs($this->owner)->get(route('preferences'))->assertOk()->assertSee('نغمة الطلب الجديد')->assertSee('البيجر')->assertSee('data-tone-try', false);
        // صفحة تفضيلات قديمة بلا الحقلين الجديدين تُحفظ كما هي
        $base = \App\Support\UserPrefs::get($this->owner);
        $form = array_merge(\Illuminate\Support\Arr::except($base, ['order_alarm', 'order_tone', 'bell_hide']), ['bell_hide' => [], 'locale' => 'ar']);
        $this->put(route('preferences.update'), $form)->assertSessionHasNoErrors();
        $this->assertTrue(\App\Support\UserPrefs::get($this->owner->fresh())['order_alarm']);

        $this->put(route('preferences.update'), $form + ['order_alarm' => '0', 'order_tone' => 'bell'])->assertSessionHasNoErrors();
        $prefs = \App\Support\UserPrefs::get($this->owner->fresh());
        $this->assertSame([false, 'bell'], [$prefs['order_alarm'], $prefs['order_tone']]);
        $this->get(route('dashboard'))->assertDontSee('data-order-alarm', false);
        $this->put(route('preferences.update'), $form + ['order_tone' => 'siren'])->assertSessionHasErrors('order_tone');

        // من أوقف كل قنوات بطاقته لا منبّه له ولا تفضيل
        $this->post(route('me.account.wallet.channels'), ['channels' => []])->assertRedirect();
        $this->getJson(route('me.order-alarm'))->assertNotFound();
        $this->get(route('preferences'))->assertDontSee('نغمة الطلب الجديد');
    }

    public function test_the_staff_app_reads_the_order_alarm_and_saves_its_preference(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/order-alarm')->assertOk()
            ->assertJson(['data' => ['available' => true, 'on' => true, 'tone' => 'pager', 'poll' => 10, 'count' => 0, 'lines' => []]])
            ->assertJsonPath('data.tones.0', ['key' => 'pager', 'name' => 'البيجر']);

        $this->app['auth']->shouldUse('web');
        $req = $this->menuOrder();
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/order-alarm')->assertJson(['data' => ['count' => 1, 'last' => ['menu' => $req->id], 'lines' => ['طلبات المنيو: 1']]]);

        $this->putJson('/api/v1/order-alarm', ['on' => false, 'tone' => 'bell'])->assertOk()->assertJson(['data' => ['on' => false, 'tone' => 'bell', 'count' => 1]]);
        $prefs = \App\Support\UserPrefs::get($this->owner->fresh());
        $this->assertSame([false, 'bell'], [$prefs['order_alarm'], $prefs['order_tone']]);
        $this->putJson('/api/v1/order-alarm', ['tone' => 'siren'])->assertJsonValidationErrors('tone');

        // من أوقف كل قنوات بطاقته: لا منبّه له ولا أرقام
        $this->putJson('/api/v1/wallet-pass', ['channels' => []])->assertOk();
        $this->getJson('/api/v1/order-alarm')->assertOk()->assertJson(['data' => ['available' => false, 'count' => 0, 'lines' => [], 'url' => null]]);
    }
}
