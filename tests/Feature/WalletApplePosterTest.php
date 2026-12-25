<?php

namespace Tests\Feature;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\GiftCardService;
use App\Support\Barcode;
use App\Wallet\ApplePass;
use App\Wallet\CardDesign;
use App\Wallet\GoogleWallet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * بطاقات Apple Wallet في iOS 27 (TAS-3368): نمط Poster Generic بجوار storeCard، وأزرار الإجراءات المميزة بالأولوية (زران)،
 * وباركود Code 39 مع Code 128 بديلًا للأجهزة الأقدم.
 */
class WalletApplePosterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $customer;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wallet.apple.poster' => true]);
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $est = $this->owner->establishment;
        $loyalty = array_merge($est->settings['loyalty'] ?? [], ['enabled' => true, 'point_value' => 0.1]);
        $est->update(['addons' => null, 'settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
        $this->customer = Party::where(['establishment_id' => $est->id, 'is_customer' => true])->whereNotNull('phone')->orderBy('id')->firstOrFail();
        $this->customer->update(['loyalty_points' => 250]);
        $this->store = OnlineStore::where('establishment_id', $est->id)->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);
        $this->store->update(['is_active' => true, 'maintenance' => false]);
        config(['wallet.apple.pass_type_id' => 'pass.test.pos', 'wallet.apple.team_id' => 'TEAM123456', 'wallet.google.issuer_id' => '3388000000012345678']);
    }

    private function design(array $d): void
    {
        $est = $this->owner->establishment->fresh();
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['card'] = CardDesign::normalize(array_replace(CardDesign::for($est), $d));
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
    }

    public function test_the_member_card_has_a_poster_face_beside_the_store_card(): void
    {
        $pass = WalletPass::for($this->customer);
        $json = ApplePass::json($pass);

        // storeCard باقٍ للأجهزة الأقدم، وPoster Generic بحدوده: رأس واحد، و4 رئيسية على الأكثر، وتذييل حقلان، والخلف نفسه
        $this->assertArrayHasKey('storeCard', $json);
        $poster = $json['posterGeneric'];
        $this->assertSame(1, count($poster['headerFields']));
        // رأس Poster بلا تسمية (TAS-3805: تباعد حروف التسمية يفصل العربية)
        // والمفتاح محذوف لا فارغ: التسمية الفارغة تحجز سطرًا فينزل الاسم عن مستوى الشعار (بلاغ حسن 25/12)
        $this->assertSame(['brand', ApplePass::brandName($pass->content())], [$poster['headerFields'][0]['key'], $poster['headerFields'][0]['value']]);
        $this->assertArrayNotHasKey('label', $poster['headerFields'][0]);
        $this->assertNotEmpty($poster['primaryFields']);
        $this->assertLessThanOrEqual(4, count($poster['primaryFields']));
        $this->assertLessThanOrEqual(2, count($poster['footerFields']));
        $this->assertSame('points', $poster['primaryFields'][0]['key']);
        $this->assertSame(250, $poster['primaryFields'][0]['value']);
        $this->assertSame($json['storeCard']['backFields'], $poster['backFields']);

        // الطلب في الرأس الثاني لـ storeCard ينتقل إلى التذييل
        OnlineOrder::create(['establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'branch_id' => $this->store->branch_id,
            'location_id' => $this->store->location_id, 'party_id' => $this->customer->id, 'number' => 'W-'.random_int(1000, 9999), 'customer_name' => $this->customer->name,
            'customer_phone' => $this->customer->phone, 'fulfilment' => 'delivery', 'status' => 'accepted', 'subtotal' => 50, 'total' => 50]);
        $poster = ApplePass::json($pass->fresh())['posterGeneric'];
        $this->assertSame('order', $poster['footerFields'][0]['key']);
        $this->assertSame('طلبك %@', $poster['footerFields'][0]['changeMessage']);
    }

    public function test_the_gift_card_poster_shows_the_balance_as_a_primary_field(): void
    {
        $card = app(GiftCardService::class)->issuePromo($this->owner->establishment, null, ['amount' => 75, 'quantity' => 1, 'recipient_name' => 'ريم', 'expires_on' => now()->addYear()->toDateString()], $this->owner)->first();
        $json = ApplePass::json(WalletPass::for($card));

        // في storeCard الرصيد مرسوم في الشريط، وفي Poster حقل رئيسي (لا شريط فيه) بلا رسالة تغيّر مكررة
        $this->assertSame([], $json['storeCard']['primaryFields']);
        $balance = $json['posterGeneric']['primaryFields'][0];
        $this->assertSame(['p_balance', 75.0, 'SAR'], [$balance['key'], (float) $balance['value'], $balance['currencyCode']]);
        $this->assertArrayNotHasKey('changeMessage', $balance);
        $this->assertSame(['number', 'expires'], array_column($json['posterGeneric']['footerFields'], 'key'));
        $this->assertSame(['title', 'holder'], array_column(array_slice($json['posterGeneric']['primaryFields'], 1), 'key'));

        // الملغاة: الحالة أول التذييل
        $card->update(['status' => 'cancelled']);
        $this->assertSame(['status', 'number'], array_column(ApplePass::json(WalletPass::for($card->fresh()))['posterGeneric']['footerFields'], 'key'));
    }

    public function test_featured_actions_follow_apple_format_and_priority_with_two_at_most(): void
    {
        $pass = WalletPass::for($this->customer);
        $storeUrl = $this->store->url();

        // بلا طلب مفتوح: المتجر ثم مزايا الولاء في صفحة البطاقة
        $actions = ApplePass::featuredActions($pass, $pass->content());
        $this->assertSame(['shop', 'membershipBenefits'], array_column($actions, 'type'));
        $this->assertSame([$storeUrl, $pass->publicUrl()], array_column($actions, 'url'));
        // صيغة Apple: identifier وtype وurl فقط
        $this->assertSame(['identifier' => 'membershipBenefits', 'type' => 'membershipBenefits', 'url' => $pass->publicUrl()], $actions[1]);

        // طلب مفتوح: تتبّعه أولًا، والحد زران
        $order = OnlineOrder::create(['establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'branch_id' => $this->store->branch_id,
            'location_id' => $this->store->location_id, 'party_id' => $this->customer->id, 'number' => 'W-'.random_int(1000, 9999), 'customer_name' => $this->customer->name,
            'customer_phone' => $this->customer->phone, 'fulfilment' => 'delivery', 'status' => 'ready', 'subtotal' => 50, 'total' => 50]);
        $pass = $pass->fresh();
        $actions = ApplePass::featuredActions($pass, $pass->content());
        $this->assertSame(['order', 'shop'], array_column($actions, 'type'));
        $this->assertStringContainsString($order->public_token, $actions[0]['url']);
        $this->assertCount(ApplePass::MAX_ACTIONS, $actions);

        // رابط شحن ذاتي في محتوى البطاقة (المحفظة الموحدة): شحن الرصيد بعد الطلب ويسبق المتجر، وبلا رابط لا زر
        $content = $pass->content();
        $this->assertNotContains('addToBalance', array_column(ApplePass::featuredActions($pass, $content), 'type'));
        $actions = ApplePass::featuredActions($pass, [...$content, 'topup_url' => 'https://example.test/topup']);
        $this->assertSame(['order', 'addToBalance'], array_column($actions, 'type'));
        $this->assertSame('https://example.test/topup', $actions[1]['url']);
        $order->update(['status' => 'completed']);
        $pass = $pass->fresh();
        $this->assertSame(['addToBalance', 'shop'], array_column(ApplePass::featuredActions($pass, [...$pass->content(), 'topup_url' => 'https://example.test/topup']), 'type'));

        // بلا متجر ولا ولاء: لا أزرار المتجر والمزايا
        $this->store->update(['is_active' => false]);
        $est = $this->owner->establishment->fresh();
        $est->update(['settings' => array_merge($est->settings, ['loyalty' => array_merge($est->settings['loyalty'], ['enabled' => false])])]);
        $pass = $pass->fresh();
        $types = array_column(ApplePass::featuredActions($pass, $pass->content()), 'type');
        $this->assertNotContains('shop', $types);
        $this->assertNotContains('membershipBenefits', $types);
        $this->assertNotContains('order', $types);

        // تُكتب في pass.json حين يكون الإعداد مفعّلًا، والإعداد يوقفها (‎.env.example يوقفها، وCI ينسخه)
        config(['wallet.apple.featured_actions' => true]);
        $this->store->update(['is_active' => true]);
        $pass = $pass->fresh();
        $this->assertSame([['identifier' => 'shop', 'type' => 'shop', 'url' => $storeUrl]], ApplePass::json($pass)['featuredActions']);
        config(['wallet.apple.featured_actions' => false]);
        $this->assertArrayNotHasKey('featuredActions', ApplePass::json($pass));
        config(['wallet.apple.featured_actions' => true]);

        // البطاقة الموقوفة بلا أزرار
        $this->customer->delete();
        $this->assertArrayNotHasKey('featuredActions', ApplePass::json($pass->fresh()));
    }

    public function test_code39_barcode_with_a_code128_fallback_on_older_devices(): void
    {
        $this->design(['barcode' => 'code39']);
        $pass = WalletPass::for($this->customer);
        $code = $this->customer->code;

        // يعرض الجهاز أول رمز يدعمه: Code 39 في iOS 27، وCode 128 قبله، بالرسالة نفسها
        $barcodes = ApplePass::json($pass)['barcodes'];
        $this->assertSame(['PKBarcodeFormatCode39', 'PKBarcodeFormatCode128'], array_column($barcodes, 'format'));
        $this->assertSame([$code, $code], array_column($barcodes, 'message'));
        $this->assertSame('CODE_39', GoogleWallet::objectBody($pass)['barcode']['type']);
        $this->get($pass->publicUrl())->assertOk()->assertSee(Barcode::code39Svg($code, 70), false);

        // رقم لا يُكتب بـ Code 39 (حروف صغيرة): Code 128 وحده
        $this->customer->update(['code' => 'c-abc']);
        $pass = $pass->fresh();
        $this->assertSame(['PKBarcodeFormatCode128'], array_column(ApplePass::json($pass)['barcodes'], 'format'));
        $this->assertSame('CODE_128', GoogleWallet::objectBody($pass)['barcode']['type']);

        // الخيار في صفحة التصميم، والخيارات القديمة رمز واحد كما كانت
        $this->actingAs($this->owner)->get(route('loyalty.card'))->assertOk()->assertSee('باركود Code 39');
        $this->design(['barcode' => 'qr']);
        $this->assertSame(['PKBarcodeFormatQR'], array_column(ApplePass::json($pass->fresh())['barcodes'], 'format'));
    }

    public function test_code39_svg_wraps_the_text_in_start_and_stop_characters(): void
    {
        // 3 حروف + نجمتان = 5 حروف، في كل حرف 5 أعمدة
        $svg = Barcode::code39Svg('C-1');
        $this->assertSame(25, substr_count($svg, '<rect x='));
        $this->assertTrue(CardDesign::code39Ok('C-0001'));
        $this->assertFalse(CardDesign::code39Ok('c-0001'));
        $this->assertFalse(CardDesign::code39Ok('ع-1'));
    }
}
