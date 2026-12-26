<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\User;
use App\Services\BranchesPage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** TAS-3204: صفحة الفروع العامة للمنشأة بلا متجر إلكتروني: النشر والرابط، والفروع وبيانات تواصلها، وساعات الدوام، وصفحة كل فرع ورمزه */
class BranchesPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private Branch $main;

    private Branch $jeddah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->forceFill(['brand_name' => 'قهوة الصباح', 'brand_name_en' => 'Morning Coffee'])->save();
        $this->main = CashRegister::whereHas('openSession')->firstOrFail()->branch;
        $this->main->update(['phone' => '011 222 3344', 'whatsapp' => '0551234567']);
        // فرع جدة من بيانات التجربة: بعنوانه وموقعه، وبلا واتساب
        $this->jeddah = Branch::where(['establishment_id' => $this->est->id, 'code' => 'JED'])->firstOrFail();
        $this->jeddah->update(['phone' => '0126667777', 'address' => ['city' => 'جدة', 'district' => 'الروضة', 'street' => 'شارع الأمير سلطان', 'building_number' => '7001'], 'lat' => 21.56, 'lng' => 39.15]);
    }

    private function save(array $data = []): TestResponse
    {
        return $this->actingAs($this->owner)->put(route('branches-page-settings.update'), $data + [
            'on' => 1, 'branches_slug' => 'morning-coffee', 'view' => 'both', 'shown' => [$this->main->id, $this->jeddah->id],
        ]);
    }

    public function test_settings_page_suggests_a_link_and_lists_branches_with_missing_data(): void
    {
        $page = $this->actingAs($this->owner)->get(route('branches-page-settings.index'))->assertOk();
        $page->assertSee('value="morning-coffee"', false)->assertSee('فرع جدة')->assertSee(__('غير منشورة'))->assertSee(route('branches-page-settings.index'), false);
        // فرع جدة بلا واتساب
        $page->assertSee('badge badge-warn', false);
    }

    public function test_page_is_hidden_until_published_and_staff_can_preview(): void
    {
        $this->get('/b/morning-coffee')->assertNotFound();
        $this->save(['on' => 0])->assertSessionHasNoErrors();
        $this->assertSame('morning-coffee', $this->est->fresh()->branches_slug);
        $this->assertFalse(BranchesPage::enabled($this->est->fresh()));
        // التاجر يعاينها، والعميل لا يصل إليها
        $this->actingAs($this->owner)->get('/b/morning-coffee')->assertOk()->assertSee('data-preview-bar', false)->assertSee('noindex', false);
        auth()->logout();
        $this->get('/b/morning-coffee')->assertNotFound();

        $this->save()->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/b/morning-coffee')->assertOk()->assertDontSee('data-preview-bar', false);
    }

    public function test_public_page_shows_branches_contacts_and_hides_the_legal_name(): void
    {
        $this->save(['social' => ['instagram' => 'https://instagram.com/morning'], 'about' => 'قهوة مختصة كل صباح', 'email' => 'hi@morning.sa'])->assertSessionHasNoErrors();
        auth()->logout();
        $page = $this->get(route('branches-page.show', 'morning-coffee'))->assertOk();
        $page->assertSee('قهوة الصباح')->assertSee('فرع جدة')->assertSee($this->main->name)
            ->assertSee('href="tel:0112223344"', false)->assertSee('https://wa.me/966551234567?text=', false)
            ->assertSee('https://instagram.com/morning', false)->assertSee('قهوة مختصة كل صباح')->assertSee('mailto:hi@morning.sa', false)
            ->assertSee('application/ld+json', false)->assertSee('"@type":"LocalBusiness"', false)
            ->assertSee(route('branches-page.branch', ['morning-coffee', $this->jeddah->public_id]), false)
            ->assertSee('data-made-with-lfeen', false);
        $page->assertDontSee('مؤسسة لفين التجارية')->assertDontSee('Lfeen Trading Est.');
        // الرسالة الجاهزة بالاسم الظاهر واسم الفرع
        $page->assertSee('?text='.rawurlencode('مرحبًا، أتواصل معكم من قهوة الصباح بخصوص '.$this->main->name), false);
    }

    public function test_hidden_cloud_and_other_establishment_branches_do_not_show(): void
    {
        $cloud = Branch::create(['establishment_id' => $this->est->id, 'code' => 'CLD', 'name' => 'فرع سحابي', 'site_type' => 'cloud']);
        $this->save(['shown' => [$this->main->id, $cloud->id]])->assertSessionHasNoErrors();
        $this->assertSame([$this->jeddah->id], BranchesPage::settings($this->est->fresh())['hidden']);
        auth()->logout();
        $this->get('/b/morning-coffee')->assertOk()->assertDontSee('فرع جدة')->assertDontSee('فرع سحابي');
        $this->get(route('branches-page.branch', ['morning-coffee', $this->jeddah->public_id]))->assertNotFound();
        $this->get(route('branches-page.branch', ['morning-coffee', $cloud->public_id]))->assertNotFound();

        // الفرع الجديد يظهر تلقائيًا
        $new = Branch::create(['establishment_id' => $this->est->id, 'code' => 'DMM', 'name' => 'فرع الدمام', 'lat' => 26.4, 'lng' => 50.1]);
        $this->get('/b/morning-coffee')->assertSee('فرع الدمام');

        $other = Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = Branch::create(['establishment_id' => $other->id, 'code' => 'X', 'name' => 'فرع غريب', 'lat' => 24.1, 'lng' => 46.1]);
        $this->get(route('branches-page.branch', ['morning-coffee', $foreign->public_id]))->assertNotFound();
        $this->get(route('branches-page.branch', ['morning-coffee', $new->public_id]))->assertOk();
    }

    public function test_link_is_validated_and_unique(): void
    {
        $this->save(['branches_slug' => 'ab'])->assertSessionHasErrors('branches_slug');
        $this->save(['branches_slug' => 'admin'])->assertSessionHasErrors('branches_slug');
        $this->save(['branches_slug' => 'bad_slug!!'])->assertSessionHasErrors('branches_slug');
        Establishment::create(['name' => 'منشأة أخرى'])->forceFill(['branches_slug' => 'taken-one'])->save();
        $this->save(['branches_slug' => 'taken-one'])->assertSessionHasErrors('branches_slug');
        // يُوحَّد ما يكتبه التاجر
        $this->save(['branches_slug' => '  My Brand_Page '])->assertSessionHasNoErrors();
        $this->assertSame('my-brand-page', $this->est->fresh()->branches_slug);
        $this->save(['social' => ['instagram' => 'not a link']])->assertSessionHasErrors('social.instagram');
    }

    public function test_display_name_is_required_without_a_brand_and_never_falls_back_to_the_legal_name(): void
    {
        $this->est->forceFill(['brand_name' => null, 'brand_name_en' => null])->save();
        $this->save()->assertSessionHasErrors('title');
        $this->save(['title' => 'فروع الصباح'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/b/morning-coffee')->assertOk()->assertSee('فروع الصباح')->assertDontSee('مؤسسة لفين التجارية');
    }

    public function test_branch_hours_show_open_state_on_the_page_and_branch_page(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $this->put(route('branches-page-settings.hours', $this->jeddah), ['on' => 1, 'from' => '09:00', 'to' => '09:00', 'days' => [0]])->assertSessionHasErrors('to');
        $this->put(route('branches-page-settings.hours', $this->jeddah), ['on' => 1, 'from' => '09:00', 'to' => '17:00', 'days' => [0, 1, 2, 3, 4, 5, 6]])->assertSessionHasNoErrors();
        $this->assertEquals(['on' => true, 'from' => '09:00', 'to' => '17:00', 'days' => [0, 1, 2, 3, 4, 5, 6], 'periods' => [['from' => '09:00', 'to' => '17:00']]], $this->jeddah->fresh()->menu_layout['hours']);

        Carbon::setTestNow(Carbon::parse('2027-03-01 12:00', config('app.display_timezone')));
        auth()->logout();
        $this->get(route('branches-page.branch', ['morning-coffee', $this->jeddah->public_id]))->assertOk()
            ->assertSee('فرع جدة')->assertSee('مفتوح الآن')->assertSee("من\u{00A0}09:00\u{00A0}إلى\u{00A0}17:00", false)->assertSee('"opens":"09:00"', false)
            ->assertSee('data-share', false)->assertSee('الروضة');
        Carbon::setTestNow(Carbon::parse('2027-03-01 20:00', config('app.display_timezone')));
        $this->get('/b/morning-coffee')->assertSee('مغلق الآن');
        Carbon::setTestNow();

        // فرع منشأة أخرى لا يُعدَّل
        $other = Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = Branch::create(['establishment_id' => $other->id, 'code' => 'X', 'name' => 'فرع غريب', 'lat' => 24.1, 'lng' => 46.1]);
        $this->actingAs($this->owner)->put(route('branches-page-settings.hours', $foreign), ['on' => 0])->assertNotFound();
    }

    public function test_branch_hours_have_several_periods_a_day(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $url = route('branches-page-settings.hours', $this->jeddah);
        $all = [0, 1, 2, 3, 4, 5, 6];
        $this->put($url, ['on' => 1, 'days' => $all, 'periods' => [['from' => '08:00', 'to' => '13:00'], ['from' => '12:00', 'to' => '18:00']]])->assertSessionHasErrors('periods');
        $this->put($url, ['on' => 1, 'days' => $all, 'periods' => [['from' => '16:00', 'to' => '16:00']]])->assertSessionHasErrors('periods.0.to');
        $this->put($url, ['on' => 1, 'days' => $all, 'periods' => array_fill(0, 5, ['from' => '01:00', 'to' => '02:00'])])->assertSessionHasErrors('periods');
        // فترة تتجاوز منتصف الليل وتتداخل مع أول فترة في اليوم التالي
        $this->put($url, ['on' => 1, 'days' => $all, 'periods' => [['from' => '08:00', 'to' => '12:00'], ['from' => '20:00', 'to' => '09:00']]])->assertSessionHasErrors('periods');
        $this->put($url, ['on' => 1, 'days' => $all, 'periods' => [['from' => '16:00', 'to' => '01:00'], ['from' => '07:00', 'to' => '12:00']]])->assertSessionHasNoErrors();
        $h = $this->jeddah->fresh()->menu_layout['hours'];
        // assertEquals: عمود JSON في MySQL يعيد ترتيب مفاتيح الكائن (to قبل from)، وترتيب الفترات نفسها محفوظ
        $this->assertEquals([['from' => '07:00', 'to' => '12:00'], ['from' => '16:00', 'to' => '01:00']], $h['periods'], 'مرتبة بالبداية');
        $this->assertSame(['07:00', '12:00'], [$h['from'], $h['to']]);

        auth()->logout();
        $page = fn () => $this->get(route('branches-page.branch', ['morning-coffee', $this->jeddah->public_id]));
        foreach (['2027-03-01 08:00' => 'مفتوح الآن', '2027-03-01 14:00' => 'مغلق الآن', '2027-03-01 17:00' => 'مفتوح الآن', '2027-03-02 00:30' => 'مفتوح الآن', '2027-03-02 02:00' => 'مغلق الآن'] as $at => $state) {
            Carbon::setTestNow(Carbon::parse($at, config('app.display_timezone')));
            $page()->assertSee($state);
        }
        $page()->assertSee(str_replace('_', "\u{00A0}", 'من_07:00_إلى_12:00 ومن_16:00_إلى_01:00، كل يوم'), false)
            ->assertSee('"opens":"07:00","closes":"12:00"', false)->assertSee('"opens":"16:00","closes":"01:00"', false);
        $this->get('/b/morning-coffee?lang=en')->assertRedirect();
        $page()->assertSee(str_replace('_', "\u{00A0}", 'from_07:00_to_12:00 and from_16:00_to_01:00, every day'), false);
        Carbon::setTestNow();
    }

    public function test_qr_codes_for_the_page_and_each_branch(): void
    {
        $this->save()->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('branches-page.qr', 'morning-coffee'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get(route('branches-page.branch.qr', ['morning-coffee', $this->jeddah->public_id, 'download' => 1]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="morning-coffee-'.$this->jeddah->public_id.'-qr.svg"');
    }

    public function test_open_online_store_adds_shop_button_and_suspended_establishment_is_hidden(): void
    {
        $this->save()->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/b/morning-coffee')->assertDontSee('data-shop', false);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'slug' => 'morning-shop', 'name' => 'متجر الصباح', 'is_active' => true, 'pickup' => true]);
        $page = $this->get('/b/morning-coffee')->assertSee('data-shop', false)->assertSee($store->url(), false);
        // «تسوّق أونلاين» مرة واحدة في الرأس (TAS-3964)، والشارة «صُنع بحب عبر لفين» بدعوة «ابدأ مع لفين»
        $this->assertSame(1, substr_count($page->getContent(), 'تسوّق أونلاين'));
        // المدن قائمة منسدلة بجوار البحث (TAS-3964) لا أزرار
        $this->assertMatchesRegularExpression('/<select class="input h-11 !py-0" data-cities>\s*<option value="">'.preg_quote(__('كل المدن'), '/').'/u', $page->getContent());
        $page->assertSee('صُنع بحب عبر')->assertSee('ابدأ مع لفين')->assertDontSee('أنشئ متجرك');

        $this->est->subscription()->firstOrFail()->update(['status' => 'suspended']);
        $this->get('/b/morning-coffee')->assertNotFound();
    }

    public function test_english_page_uses_the_english_brand(): void
    {
        $this->save()->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/b/morning-coffee?lang=en')->assertRedirect();
        $this->get('/b/morning-coffee')->assertOk()->assertSee('Morning Coffee')->assertSee('lang="en"', false);
    }

    public function test_platform_maps_domain_serves_short_links_and_old_path_redirects(): void
    {
        config(['brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'menu' => 'menu.lfeen.com', 'maps' => 'maps.lfeen.com']]);
        $this->save()->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        // صفحة الفروع على maps.lfeen.com/b/{slug}
        $page = 'https://maps.lfeen.com/b/morning-coffee';
        $this->assertSame($page, BranchesPage::url($est));
        $this->assertSame($page.'/'.$this->jeddah->public_id, BranchesPage::branchUrl($est, $this->jeddah));
        auth()->logout();

        $this->get($page)->assertOk()->assertSee('قهوة الصباح')
            ->assertSee($page.'/'.$this->jeddah->public_id, false)
            ->assertSee('<link rel="canonical" href="'.$page.'">', false);
        $this->get($page.'/'.$this->jeddah->public_id)->assertOk()->assertSee('فرع جدة');
        $this->get($page.'/qr.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        // الرابط القديم على نطاق اللوحة، والمختصر القديم على نطاق الخرائط (TAS-3204)، يُحوَّلان دائمًا
        $this->get('https://pos.lfeen.com/b/morning-coffee')->assertRedirect($page)->assertStatus(301);
        $this->get('https://maps.lfeen.com/morning-coffee')->assertRedirect($page)->assertStatus(301);
        $this->get('https://maps.lfeen.com/morning-coffee/'.$this->jeddah->public_id.'?x=1')->assertRedirect($page.'/'.$this->jeddah->public_id.'?x=1')->assertStatus(301);
        $this->get('https://maps.lfeen.com/branches/morning-coffee')->assertRedirect($page)->assertStatus(301);
        // البادئة العربية القديمة ‎/فروع/‎ (TAS-3206) تُحوَّل إلى ‎/b/‎
        $old = 'https://maps.lfeen.com/'.rawurlencode('فروع').'/morning-coffee';
        $this->get($old)->assertRedirect($page)->assertStatus(301);
        $this->get($old.'/'.$this->jeddah->public_id.'?x=1')->assertRedirect($page.'/'.$this->jeddah->public_id.'?x=1')->assertStatus(301);
        // زر اللغة يعود إلى الصفحة نفسها
        $this->get($page.'?lang=en')->assertRedirect($page);
        $this->get($page)->assertOk()->assertSee('lang="en"', false);
        // رابط غير معروف لا يفتح صفحة
        $this->get('https://maps.lfeen.com/no-such-page')->assertStatus(301);
    }

    public function test_signed_preview_link_opens_an_unpublished_page_for_a_guest(): void
    {
        $this->save(['on' => 0])->assertSessionHasNoErrors();
        $preview = BranchesPage::previewUrl($this->est->fresh());
        auth()->logout();
        $this->get('/b/morning-coffee')->assertNotFound();
        $this->get($preview)->assertOk()->assertSee('data-preview-bar', false);
        $this->get('/b/morning-coffee?signature=bad')->assertNotFound();
    }
    public function test_page_look_defaults_to_logo_pins_with_a_qr_code_and_poster(): void
    {
        $this->save()->assertSessionHasNoErrors();
        auth()->logout();
        // الافتراضي (TAS-3217): الشعار فقط على العلامة، ورمز QR في الأدوات ونافذته، والبحث
        $this->get('/b/morning-coffee')->assertOk()
            ->assertSee('PIN = "logo"', false)->assertSee('MAP_TYPE = "roadmap"', false)
            ->assertSee('id="qrTitle"', false)
            ->assertSee(route('branches-page.poster', 'morning-coffee'), false)->assertSee(__('فروعنا'));
        // الملصق: الشعار والاسم ورمز QR لرابط الصفحة
        $this->get('/b/morning-coffee/poster')->assertOk()->assertSee('data-poster', false)->assertSee('قهوة الصباح')
            ->assertSee('<svg', false)->assertSee(__('امسح الرمز لتصل إلى فروعنا'));
    }

    public function test_merchant_customizes_heading_pin_map_type_qr_and_filters(): void
    {
        $this->save(['heading' => 'مواقعنا', 'heading_en' => 'Find us', 'pin' => 'name', 'map_type' => 'satellite', 'qr' => 0, 'filters' => 0])->assertSessionHasNoErrors();
        $s = \App\Services\BranchesPage::settings($this->est->fresh());
        $this->assertSame(['مواقعنا', 'Find us', 'name', 'satellite', false, false], [$s['heading'], $s['heading_en'], $s['pin'], $s['map_type'], $s['qr'], $s['filters']]);
        $this->actingAs($this->owner)->get(route('branches-page-settings.index'))->assertOk()->assertSee('data-look', false)->assertSee('value="مواقعنا"', false);
        auth()->logout();
        $this->get('/b/morning-coffee')->assertOk()->assertSee('مواقعنا')->assertSee('PIN = "name"', false)->assertSee('MAP_TYPE = "satellite"', false)
            ->assertDontSee('id="qrTitle"', false)->assertDontSee('data-branch-q>', false);
        $this->get('/b/morning-coffee?lang=en');
        $this->get('/b/morning-coffee')->assertOk()->assertSee('Find us');
        // قيم غير معروفة تُرفض
        $this->save(['pin' => 'big', 'map_type' => 'x'])->assertSessionHasErrors(['pin', 'map_type']);
    }

    public function test_poster_is_hidden_until_the_page_is_published(): void
    {
        $this->save(['on' => 0])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/b/morning-coffee/poster')->assertNotFound();
    }
}
