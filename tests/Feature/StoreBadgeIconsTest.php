<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\StoreBadge;
use App\Models\User;
use App\Services\MenuOrdering;
use App\Shipping\BaseRates;
use App\Shipping\Carriers;
use App\Support\StoreMarks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** أيقونة لكل شارة في ذيل المتجر، وشعار نقطة الاستلام المستقل عن شعار المتجر (TAS-3776، طلبا حسن #40 و#42) */
class StoreBadgeIconsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->branch = $register->branch;
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'icons-shop', 'name' => 'متجر الأيقونات', 'is_active' => true, 'pickup' => true]);
    }

    private function badge(array $data)
    {
        return $this->actingAs($this->owner)->post(route('online-stores.badges.store', $this->store), $data + ['is_visible' => 1]);
    }

    private function footerIcon(string $title): ?string
    {
        $html = $this->get('/s/icons-shop')->assertOk()->getContent();
        $id = StoreBadge::where(['online_store_id' => $this->store->id, 'title' => $title])->value('id');
        preg_match('#data-custom-badge="'.$id.'">(.*?)</(a|span)></li>#s', $html, $m);

        return $m[1] ?? null;
    }

    /** نقطة استلام الفرع من نافذته، بشعار أو بدونه */
    private function point(array $extra = []): void
    {
        $values = array_filter($this->branch->refresh()->formValues(), fn ($v) => $v !== '' && $v !== null); // بقنواته بعد المتجر (TAS-3866)
        unset($values['point_logo_url']);
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), $values
            + ['point' => ['on' => 1, 'name' => 'مطعم سباجيتي دجاج', 'address' => 'جيزان'] + $extra])->assertSessionHasNoErrors();
        $this->branch->refresh();
    }

    public function test_carriers_show_their_official_logo_and_a_written_name_only_without_one(): void
    {
        // الشعار الرسمي (png) لكل شركة له شعار، والاسم المكتوب (svg) لمن لا شعار له، والرسمي وحده عند الطلب (TAS-3791)
        $this->assertStringEndsWith('/images/carriers/smsa.png', Carriers::localLogo('smsa'));
        $this->assertStringEndsWith('/images/carriers/spl.svg', Carriers::localLogo('spl'));
        $this->assertNull(Carriers::localLogo('spl', true));
        $this->assertNull(Carriers::localLogo('../x'));
        $this->assertStringEndsWith('/images/carriers/redbox.png', BaseRates::logos()['redbox']);
    }

    public function test_badges_get_their_icon_automatically_from_their_text(): void
    {
        $this->badge(['title' => 'شحن سمسا إكسبريس', 'subtitle' => 'شحن اعتيادي'])->assertSessionHasNoErrors();
        $this->badge(['title' => 'شحن ريد بوكس'])->assertSessionHasNoErrors();
        $this->badge(['title' => 'استلام من مطعم سباجيتي دجاج'])->assertSessionHasNoErrors();
        $this->badge(['title' => 'هدية مع كل طلب'])->assertSessionHasNoErrors();
        $this->assertSame([null, null, null, null], StoreBadge::where('online_store_id', $this->store->id)->orderBy('sort')->pluck('icon')->all());

        // شركات الشحن بشعارها، والاستلام بأيقونة متجر ما دامت النقطة بلا شعار، وغيرهما أقرب أيقونة لنصها
        $this->assertStringContainsString('images/carriers/smsa.png', $this->footerIcon('شحن سمسا إكسبريس'));
        $this->assertStringContainsString('data-badge-icon="carrier"', $this->footerIcon('شحن سمسا إكسبريس'));
        $this->assertStringContainsString('images/carriers/redbox.png', $this->footerIcon('شحن ريد بوكس'));
        // الشعار الرسمي واضح بلا إطار ولا خلفية بيضاء حوله (TAS-3791)
        $this->assertDoesNotMatchRegularExpression('/ring-1|bg-white|p-0\.5/', $this->footerIcon('شحن سمسا إكسبريس'));
        $this->assertStringContainsString('data-badge-icon="svg"', $this->footerIcon('استلام من مطعم سباجيتي دجاج'));
        $this->assertStringContainsString('data-badge-icon="svg"', $this->footerIcon('هدية مع كل طلب'));

        // شعار نقطة الاستلام من نافذة الفرع يظهر في شارة الاستلام، وهو غير شعار المتجر
        $this->point(['logo' => UploadedFile::fake()->image('spaghetti.png', 300, 300)]);
        $logo = MenuOrdering::rawPoints($this->branch)[0]['logo'];
        $this->assertNotNull($logo);
        Storage::disk('local')->assertExists($logo);
        $this->assertSame(MenuOrdering::pointLogo($this->branch), $this->store->fresh()->pickupLogo());
        $icon = $this->footerIcon('استلام من مطعم سباجيتي دجاج');
        $this->assertStringContainsString('data-badge-icon="pickup"', $icon);
        $this->assertStringContainsString(basename($logo), $icon);

        // حفظ النافذة بلا ملف يُبقي الشعار، وحذفه يعيد أيقونة المتجر ويحذف الملف
        $this->point();
        $this->assertSame($logo, MenuOrdering::rawPoints($this->branch)[0]['logo']);
        $this->assertSame(['point_logo_url' => MenuOrdering::pointLogo($this->branch)], array_intersect_key($this->branch->formValues(), ['point_logo_url' => 1]));
        $this->point(['logo_remove' => 1]);
        $this->assertNull(MenuOrdering::rawPoints($this->branch)[0]['logo']);
        Storage::disk('local')->assertMissing($logo);
        $this->assertStringContainsString('data-badge-icon="svg"', $this->footerIcon('استلام من مطعم سباجيتي دجاج'));
    }

    public function test_merchant_picks_a_library_icon_a_carrier_logo_an_image_or_none(): void
    {
        $this->badge(['title' => 'ضمان سنتين', 'icon_mode' => 'icon', 'icon_key' => 't-shield-check'])->assertSessionHasNoErrors();
        $b = StoreBadge::where('online_store_id', $this->store->id)->firstOrFail();
        $this->assertSame('t-shield-check', $b->icon);
        $this->assertStringContainsString('data-badge-icon="svg"', $this->footerIcon('ضمان سنتين'));

        // شعار شركة اختارها التاجر ولو لم يذكرها النص
        $this->actingAs($this->owner)->put(route('online-stores.badges.update', [$this->store, $b->id]), ['title' => 'ضمان سنتين', 'icon_mode' => 'carrier', 'carrier' => 'aramex', 'is_visible' => 1])->assertSessionHasNoErrors();
        $this->assertSame('carrier:aramex', $b->fresh()->icon);
        $this->assertStringContainsString('images/carriers/aramex.png', $this->footerIcon('ضمان سنتين'));

        // صورة مرفوعة، ثم التحويل إلى أيقونة يحذفها
        $this->actingAs($this->owner)->put(route('online-stores.badges.update', [$this->store, $b->id]), ['title' => 'ضمان سنتين', 'icon_mode' => 'image', 'image' => UploadedFile::fake()->image('w.png', 120, 120), 'is_visible' => 1])->assertSessionHasNoErrors();
        $image = $b->fresh()->image;
        $this->assertNotNull($image);
        $this->assertNull($b->fresh()->icon);
        $this->assertStringContainsString('data-badge-icon="image"', $this->footerIcon('ضمان سنتين'));
        $this->actingAs($this->owner)->put(route('online-stores.badges.update', [$this->store, $b->id]), ['title' => 'ضمان سنتين', 'icon_mode' => 'none', 'is_visible' => 1])->assertSessionHasNoErrors();
        $this->assertSame([null, 'none'], [$b->fresh()->image, $b->fresh()->icon]);
        Storage::disk('local')->assertMissing($image);
        $this->assertStringNotContainsString('data-badge-icon', $this->footerIcon('ضمان سنتين'));

        // «شعار نقطة الاستلام» ولو لم يذكر النص الاستلام
        $this->actingAs($this->owner)->put(route('online-stores.badges.update', [$this->store, $b->id]), ['title' => 'ضمان سنتين', 'icon_mode' => 'pickup', 'is_visible' => 1])->assertSessionHasNoErrors();
        $this->assertSame('pickup', $b->fresh()->icon);

        // المدخلات الخاطئة
        $this->badge(['title' => 'أ', 'icon_mode' => 'icon', 'icon_key' => 'x-unknown'])->assertSessionHasErrors('icon_key');
        $this->badge(['title' => 'ب', 'icon_mode' => 'icon'])->assertSessionHasErrors('icon_key');
        $this->badge(['title' => 'ج', 'icon_mode' => 'carrier', 'carrier' => 'torod'])->assertSessionHasErrors('carrier');
        $this->badge(['title' => 'د', 'icon_mode' => 'image'])->assertSessionHasErrors('image');
        $this->assertSame(1, StoreBadge::where('online_store_id', $this->store->id)->count());

        // صفحة الإعداد: الوضع والأيقونة المحفوظة في قيم نافذة التعديل، والمعاينة في الصف
        $this->actingAs($this->owner)->put(route('online-stores.badges.update', [$this->store, $b->id]), ['title' => 'ضمان سنتين', 'icon_mode' => 'icon', 'icon_key' => 't-gift', 'is_visible' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->assertOk()
            ->assertSee('&quot;icon_mode&quot;:&quot;icon&quot;,&quot;icon_saved&quot;:&quot;t-gift&quot;', false)->assertSee('data-badge-visual="svg"', false)->assertSee('name="icon_mode"', false)->assertSee('data-sb-grid', false);
        $this->assertSame('icon', StoreMarks::iconMode($b->fresh()));
    }

    public function test_menu_pickup_points_keep_their_own_logo(): void
    {
        $point = fn (array $extra = []) => ['id' => 'p1', 'on' => 1, 'name' => 'بوابة 3'] + $extra;
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['pickup' => ['on' => 1], 'point' => ['on' => 1], 'points_sent' => 1,
            'points' => [$point(['logo' => UploadedFile::fake()->image('gate.png', 200, 200)])]]])->assertSessionHasNoErrors();
        $this->branch->refresh();
        $logo = MenuOrdering::point($this->branch)['logo'];
        $this->assertNotNull($logo);
        // بطاقة النقطة في إعداد المنيو تعرض الشعار الحالي وخيار حذفه
        $card = view('settings.partials.pickup-point', ['i' => 0, 'p' => MenuOrdering::rawPoints($this->branch)[0], 'center' => null, 'open' => true])->render();
        $this->assertStringContainsString('data-pt-logo', $card);
        $this->assertStringContainsString($logo, $card);
        $this->assertStringContainsString('ordering[points][0][logo_remove]', $card);

        // الحفظ بلا ملف يُبقيه، و«حذف الشعار» يحذفه
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['pickup' => ['on' => 1], 'point' => ['on' => 1], 'points_sent' => 1, 'points' => [$point()]]])->assertSessionHasNoErrors();
        $this->assertSame($logo, MenuOrdering::point($this->branch->refresh())['logo']);
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['pickup' => ['on' => 1], 'point' => ['on' => 1], 'points_sent' => 1, 'points' => [$point(['logo_remove' => 1])]]])->assertSessionHasNoErrors();
        $this->assertNull(MenuOrdering::point($this->branch->refresh())['logo']);
    }
}
