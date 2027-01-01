<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DisplayScreen;
use App\Models\DisplayScreenPairing;
use App\Models\Product;
use App\Models\User;
use App\Services\DisplayScreens;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** شاشات العرض (TAS-3939): الربط برمز، ونوع اللمس وتصفح القائمة، والجدولة، و«تعريف الشاشة»، والسؤال كل 5 ثوانٍ وحالة الاتصال */
class DisplayScreensTouchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_unique([...Addons::enabled($est), 'signage']))]);
        $this->branch = Branch::where('establishment_id', $est->id)->orderBy('id')->firstOrFail();
    }

    private function create(array $over = [])
    {
        return $this->actingAs($this->owner)->post(route('display-screens.store'), $over + [
            'name' => 'شاشة المدخل', 'branch_id' => $this->branch->id, 'orientation' => 'landscape', 'lang' => 'ar', 'theme' => 'dark', 'mode' => 'display', 'hide_out_of_stock' => 1, 'show_header' => 1,
        ]);
    }

    private function pairCode(): DisplayScreenPairing
    {
        $this->get(route('display.pair'))->assertOk()->assertSee('ربط شاشة العرض');

        return DisplayScreenPairing::latest('id')->firstOrFail();
    }

    public function test_the_tv_shows_a_code_and_the_owner_pairs_it_while_adding_the_screen(): void
    {
        $page = $this->get(route('display.pair'))->assertOk()->assertCookie('tv_wait');
        $p = DisplayScreenPairing::latest('id')->firstOrFail();
        $page->assertSee(substr($p->code, 0, 3).' '.substr($p->code, 3));
        $this->getJson(route('display.pair.status', $p->secret))->assertOk()->assertJson(['status' => 'waiting']);

        // الرمز يُكتب بأرقام عربية ومسافات
        $arabic = strtr(substr($p->code, 0, 3).' '.substr($p->code, 3), ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
        $this->create(['code' => $arabic])->assertSessionHasNoErrors()->assertSessionHas('status');
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $this->assertSame($screen->id, $p->fresh()->display_screen_id);
        $this->getJson(route('display.pair.status', $p->secret))->assertOk()->assertJson(['status' => 'paired', 'url' => $screen->url()]);
        // التلفزيون يعيد فتح /tv فيذهب إلى شاشته، واسمها ظاهر عليه للتعريف
        $this->withCookie('tv_wait', $p->secret)->get(route('display.pair'))->assertRedirect($screen->url());
        $this->getJson(route('display.ping', $screen->token))->assertOk()->assertJson(['name' => 'شاشة المدخل'])->assertJsonPath('identify', fn ($n) => $n > 0);

        // الرمز لا يُستعمل مرتين
        $this->create(['code' => $p->code])->assertSessionHasErrors('code');
    }

    public function test_a_wrong_or_expired_code_adds_nothing_and_attempts_are_limited(): void
    {
        $p = $this->pairCode();
        $before = DisplayScreen::count();
        $this->create(['code' => '000000' === $p->code ? '111111' : '000000'])->assertSessionHasErrors('code');
        $p->update(['expires_at' => now()->subMinute()]);
        $this->create(['code' => $p->code])->assertSessionHasErrors('code');
        $this->assertSame($before, DisplayScreen::count());
        $this->getJson(route('display.pair.status', $p->secret))->assertJson(['status' => 'expired']);
        // صفحة الرمز المنتهي تعطي رمزًا جديدًا
        $this->withCookie('tv_wait', $p->secret)->get(route('display.pair'))->assertOk();
        $this->assertNotSame($p->id, DisplayScreenPairing::latest('id')->value('id'));

        for ($i = 0; $i < 10; $i++) {
            $this->create(['code' => '999999'])->assertSessionHasErrors('code');
        }
        $fresh = DisplayScreenPairing::latest('id')->firstOrFail();
        $this->create(['code' => $fresh->code])->assertSessionHasErrors(['code' => __('محاولات خاطئة كثيرة. أعد المحاولة بعد :m دقائق.', ['m' => 10])]);
    }

    public function test_pairing_a_new_device_to_an_existing_screen(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $p = $this->pairCode();
        $this->actingAs($this->owner)->post(route('display-screens.pair', $screen), ['code' => $p->code])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->getJson(route('display.pair.status', $p->secret))->assertJson(['status' => 'paired', 'url' => $screen->url()]);

        // شاشة منشأة أخرى لا تُربط ولا تُعرَّف
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->post(route('display-screens.pair', $screen), ['code' => $this->pairCode()->code])->assertNotFound();
            $this->actingAs($other)->post(route('display-screens.identify', $screen))->assertNotFound();
        }
    }

    public function test_identify_shows_the_name_on_the_screen_for_seconds_and_ping_marks_it_online(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $this->assertFalse($screen->isOnline());
        $this->getJson(route('display.ping', $screen->token))->assertOk()->assertJson(['identify' => 0]);
        $this->assertTrue($screen->fresh()->isOnline());
        // المعاينة لا تجعلها متصلة
        $screen->refresh()->forceFill(['last_seen_at' => null])->saveQuietly();
        $this->getJson(route('display.ping', [$screen->token, 'preview' => 1]))->assertOk();
        $this->assertNull($screen->fresh()->last_seen_at);

        $this->actingAs($this->owner)->post(route('display-screens.identify', $screen))->assertSessionHas('warning'); // غير متصلة
        $this->getJson(route('display.ping', $screen->token))->assertJsonPath('identify', fn ($n) => $n > 0 && $n <= DisplayScreen::IDENTIFY_SECONDS);
        $this->actingAs($this->owner)->post(route('display-screens.identify', $screen))->assertSessionHas('status'); // متصلة الآن
        $this->travel(DisplayScreen::IDENTIFY_SECONDS + 1)->seconds();
        $this->getJson(route('display.ping', $screen->token))->assertJson(['identify' => 0]);
        // تنقطع بعد دقيقة بلا اتصال
        $this->travel(DisplayScreen::ONLINE_SECONDS + 1)->seconds();
        $this->assertFalse($screen->fresh()->isOnline());

        $this->actingAs($this->owner)->get(route('display-screens.index'))->assertOk()->assertSee(route('display-screens.identify', $screen))->assertSee('غير متصلة');
        $screen->update(['is_active' => false]);
        $this->getJson(route('display.ping', $screen->token))->assertStatus(410);
    }

    public function test_ping_version_changes_with_content_only_so_updates_arrive_live(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $v = $this->getJson(route('display.ping', $screen->token))->json('v');
        // الاتصال والتعريف لا يغيّران النسخة
        $this->travel(30)->seconds();
        $this->getJson(route('display.ping', $screen->token));
        $this->actingAs($this->owner)->post(route('display-screens.identify', $screen));
        $this->assertSame($v, $this->getJson(route('display.ping', $screen->token))->json('v'));

        $this->travel(2)->seconds();
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'جديد', 'seconds' => 6, 'is_active' => 1])->assertSessionHasNoErrors();
        $v2 = $this->getJson(route('display.ping', $screen->token))->json('v');
        $this->assertNotSame($v, $v2);
        $this->travel(2)->seconds();
        $slide = $screen->slides()->first();
        $this->actingAs($this->owner)->post(route('display-screens.slides.toggle', [$screen, $slide]));
        $this->assertNotSame($v2, $this->getJson(route('display.ping', $screen->token))->json('v'));
    }

    public function test_touch_screen_sends_categories_to_browse_and_display_screen_does_not(): void
    {
        $est = $this->owner->establishment;
        $cat = Category::create(['establishment_id' => $est->id, 'name' => 'حلويات اللمس', 'name_en' => 'Touch sweets']);
        $product = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('is_active', true)->firstOrFail();
        $product->update(['category_id' => $cat->id, 'is_sellable' => true, 'price' => 20, 'name_en' => 'Kunafa']);

        $this->create(['mode' => 'touch'])->assertSessionHasNoErrors();
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $this->assertSame('touch', $screen->mode);
        $feed = $this->getJson(route('display.data', $screen->token))->assertOk()->json();
        $this->assertSame('touch', $feed['screen']['mode']);
        $browse = collect($feed['browse'])->firstWhere('id', $cat->id);
        $this->assertNotNull($browse);
        $this->assertSame('Touch sweets', $browse['name_en']);
        $this->assertContains($product->name, array_column($browse['items'], 'name'));
        $this->get($screen->url())->assertOk()->assertSee('تصفح القائمة');

        $this->actingAs($this->owner)->put(route('display-screens.update', $screen), ['name' => $screen->name, 'branch_id' => $this->branch->id, 'orientation' => 'landscape', 'lang' => 'ar', 'theme' => 'dark', 'mode' => 'display', 'is_active' => 1])->assertSessionHasNoErrors();
        $feed = $this->getJson(route('display.data', $screen->token))->json();
        $this->assertSame('display', $feed['screen']['mode']);
        $this->assertSame([], $feed['browse']);
        $this->actingAs($this->owner)->put(route('display-screens.update', $screen), ['name' => 'x', 'branch_id' => $this->branch->id, 'orientation' => 'landscape', 'lang' => 'ar', 'theme' => 'dark', 'mode' => 'kiosk'])->assertSessionHasErrors('mode');
    }

    public function test_several_images_at_once_become_a_slideshow(): void
    {
        Storage::fake('local');
        $this->create()->assertSessionHasNoErrors();
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'media', 'fit' => 'cover', 'seconds' => 5, 'is_active' => 1,
            'files' => [UploadedFile::fake()->image('a.jpg', 1920, 1080), UploadedFile::fake()->image('b.jpg', 1920, 1080), UploadedFile::fake()->image('c.png', 1920, 1080)]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', __('أُضيفت :n شرائح متتابعة.', ['n' => 3]));
        $media = $screen->slides()->where('type', 'media')->get();
        $this->assertCount(3, $media);
        $this->assertSame([5, 5, 5], $media->pluck('seconds')->all());
        $this->assertSame(['text', 'media', 'media', 'media'], array_column($this->getJson(route('display.data', $screen->token))->json('slides'), 'type'));

        // بلا ملف لا تُضاف، وعند التعديل ملف واحد فقط
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'media', 'fit' => 'cover', 'seconds' => 5])->assertSessionHasErrors('files');
        $this->actingAs($this->owner)->put(route('display-screens.slides.update', [$screen, $media[0]]), ['fit' => 'contain', 'seconds' => 7, 'is_active' => 1,
            'files' => [UploadedFile::fake()->image('d.jpg'), UploadedFile::fake()->image('e.jpg')]])->assertSessionHasErrors('files');
        $this->actingAs($this->owner)->put(route('display-screens.slides.update', [$screen, $media[0]]), ['fit' => 'contain', 'seconds' => 7, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('contain', $media[0]->fresh()->conf('fit'));
        $this->assertSame($media[0]->conf('path'), $media[0]->fresh()->conf('path'));
    }

    public function test_slide_schedule_is_saved_sent_to_the_screen_and_evaluated_in_store_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-04 10:00', config('app.display_timezone'))); // الاثنين
        $this->create()->assertSessionHasNoErrors();
        $screen = DisplayScreen::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'فطور', 'seconds' => 6, 'is_active' => 1,
            'days' => [0, 1, 2], 'from' => '07:00', 'to' => '11:00', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31'])->assertSessionHasNoErrors();
        $slide = $screen->slides()->where('type', 'text')->reorder()->latest('id')->firstOrFail();
        $sched = DisplayScreens::schedule($slide);
        $this->assertSame(['days' => [0, 1, 2], 'from' => '07:00', 'to' => '11:00', 'start' => '2027-01-01', 'end' => '2027-01-31'], $sched);
        $feed = collect($this->getJson(route('display.data', $screen->token))->json('slides'));
        $this->assertSame($sched, $feed->firstWhere('id', $slide->public_id)['schedule']);
        $this->assertNull($feed->first()['schedule']); // شريحة الترحيب بلا جدولة

        $tz = config('app.display_timezone');
        $this->assertTrue(DisplayScreens::onAir($sched, Carbon::parse('2027-01-04 10:59', $tz)));
        $this->assertFalse(DisplayScreens::onAir($sched, Carbon::parse('2027-01-04 11:00', $tz)));
        $this->assertFalse(DisplayScreens::onAir($sched, Carbon::parse('2027-01-06 08:00', $tz))); // الأربعاء
        $this->assertFalse(DisplayScreens::onAir($sched, Carbon::parse('2027-02-01 08:00', $tz))); // بعد آخر يوم
        // فترة بعد منتصف الليل تتبع يوم بدايتها
        $night = ['days' => [4], 'from' => '22:00', 'to' => '02:00', 'start' => null, 'end' => null];
        $this->assertTrue(DisplayScreens::onAir($night, Carbon::parse('2027-01-07 23:00', $tz))); // الخميس
        $this->assertTrue(DisplayScreens::onAir($night, Carbon::parse('2027-01-08 01:30', $tz))); // فجر الجمعة
        $this->assertFalse(DisplayScreens::onAir($night, Carbon::parse('2027-01-08 23:00', $tz)));

        $this->actingAs($this->owner)->get(route('display-screens.show', $screen))->assertOk()->assertSee('مجدولة')->assertSee('07:00–11:00');
        // بعد آخر يوم لا تُرسل إلى الشاشة أبدًا
        Carbon::setTestNow(Carbon::parse('2027-02-02 09:00', $tz));
        $this->assertNull(collect($this->getJson(route('display.data', $screen->token))->json('slides'))->firstWhere('id', $slide->public_id));

        // التحقق: ساعتان متطابقتان، وآخر يوم قبل أوله، ويوم خارج الأسبوع
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'x', 'seconds' => 6, 'from' => '09:00', 'to' => '09:00'])->assertSessionHasErrors('to');
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'x', 'seconds' => 6, 'start_date' => '2027-03-02', 'end_date' => '2027-03-01'])->assertSessionHasErrors('end_date');
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'x', 'seconds' => 6, 'days' => [7]])->assertSessionHasErrors('days.0');
        Carbon::setTestNow();
    }
}
