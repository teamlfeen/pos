<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\StorePage;
use App\Models\User;
use App\Services\OnlineOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2785: صف الأقسام بالصور، والتذييل الذي يبنيه التاجر، وصفحات المتجر */
class StoreFooterCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'foot-shop', 'name' => 'متجر التذييل', 'is_active' => true, 'pickup' => true, 'phone' => '0551234567']);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), $data + ['sections' => [['key' => 'categories', 'on' => 1], ['key' => 'all', 'on' => 1]]]);
    }

    /** أقسام فيها منتجات معروضة في المتجر، بترتيبها في الكتالوج */
    private function storeCategories()
    {
        $ids = OnlineOrderService::catalogQuery($this->store)->whereNotNull('category_id')->pluck('category_id')->unique();

        return Category::whereIn('id', $ids)->orderBy('id')->get();
    }

    public function test_default_footer_shows_important_links_and_store_phone_and_hides_empty_parts(): void
    {
        $html = $this->get('/s/foot-shop')->assertOk()->assertSee('روابط مهمة')->assertSee(route('privacy'), false)->assertSee(route('terms'), false)
            ->assertSee('data-footer-contact', false)->assertSee('https://wa.me/966551234567', false)
            ->assertDontSee('data-footer-social', false)->assertDontSee('data-footer-badges', false)->assertDontSee('data-wa-float', false)->getContent();
        $this->assertStringContainsString('جميع الحقوق محفوظة', $html);
    }

    public function test_owner_builds_the_footer_with_links_contacts_badges_and_payment_logos(): void
    {
        $page = $this->store->pages()->create(['slug' => 'about', 'title' => 'من نحن', 'title_en' => 'About us', 'body' => 'نص الصفحة']);
        $hidden = $this->store->pages()->create(['slug' => 'draft', 'title' => 'مسودة', 'body' => 'x', 'is_active' => false]);
        $cat = $this->storeCategories()->first();
        $product = OnlineOrderService::catalogQuery($this->store)->first();
        $footer = [
            'about' => 'متجر عطور منذ 2010', 'about_en' => 'Perfumes since 2010', 'logo' => 1,
            'social' => ['instagram' => 'https://instagram.com/shop', 'x' => null],
            'contact' => ['whatsapp' => '0559998877', 'phone' => '920000000', 'telegram' => '@shop_sa', 'email' => 'hi@shop.sa'],
            'groups' => [
                ['title' => 'روابط مهمة', 'title_en' => 'Important links', 'links' => [
                    ['kind' => 'page', 'target' => 'about'],
                    ['kind' => 'page', 'target' => 'draft'],
                    ['kind' => 'policies', 'label' => 'سياساتنا'],
                    ['kind' => 'category', 'target' => $cat->public_id],
                    ['kind' => 'product', 'target' => $product->public_id],
                    ['kind' => 'url', 'target' => 'https://maroof.sa/1', 'label' => 'معروف', 'label_en' => 'Maroof'],
                ]],
                ['title' => 'فارغة', 'links' => [['kind' => 'page', 'target' => 'gone']]],
            ],
            'badges' => ['sbc', 'freelance'],
            'copyright' => '© متجر التذييل',
            'whatsapp_float' => 1,
        ];

        // رابط خارجي بغير https، وحساب تواصل بغير رابط → مرفوضان
        $bad = $footer;
        $bad['groups'][0]['links'][5]['target'] = 'javascript:alert(1)';
        $this->save(['footer_form' => 1, 'footer' => $bad])->assertSessionHasErrors('footer.groups.0.links.5.target');
        $this->save(['footer_form' => 1, 'footer' => ['social' => ['instagram' => 'my shop']] + $footer])->assertSessionHasErrors(['footer.social.instagram' => 'اكتب اسم حسابك في إنستغرام أو رابط الحساب كاملًا.']);
        $this->save(['footer_form' => 1, 'footer' => ['groups' => [['title' => 'x', 'links' => [['kind' => 'page']]]]] + $footer])->assertSessionHasErrors('footer.groups.0.links.0.target');

        $this->save(['footer_form' => 1, 'footer' => $footer, 'tab' => 'footer'])->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'footer']));
        auth()->logout();

        $html = $this->get('/s/foot-shop')->assertOk()
            ->assertSee('متجر عطور منذ 2010')->assertSee('https://instagram.com/shop', false)
            ->assertSee('https://wa.me/966559998877', false)->assertSee('tel:920000000', false)->assertSee('https://t.me/shop_sa', false)->assertSee('mailto:hi@shop.sa', false)
            ->assertSee($page->url($this->store), false)->assertSee('من نحن')->assertDontSee('مسودة')->assertSee('سياساتنا')
            ->assertSee('?c='.$cat->public_id, false)->assertSee($cat->label())->assertSee('/p/'.$product->public_id, false)
            ->assertDontSee('data-footer-badges', false) // الشارات تظهر بعد اعتماد المنصة فقط (StoreLegalBadgesTest)
            ->assertSee('data-wa-float', false)->assertSee('© متجر التذييل')->assertDontSee('فارغة')->getContent();
        // الرابط الخارجي في تبويب جديد بلا وصول للصفحة الأصلية
        $this->assertMatchesRegularExpression('#href="https://maroof\.sa/1"[^>]*target="_blank" rel="noopener"#', $html);
        // على الجوال لا يغطي زر واتساب زر «متابعة الشراء» في السلة، ويبقى في باقي الصفحات (طلب حسن 02/12)
        $this->assertDoesNotMatchRegularExpression('#class="[^"]*store-wa-float[^"]*max-lg:!hidden#', $html);
        $this->assertMatchesRegularExpression('#class="[^"]*store-wa-float[^"]*max-lg:!hidden#', $this->get('/s/foot-shop/cart')->assertOk()->getContent());
        // زر الوضع في القائمة الجانبية يعرض الوضع الذي ينقل إليه، ورأسها ثابت، وصورة المعرض بلا src فارغ
        $this->assertStringContainsString('<span class="hidden dark:inline">'.__('الوضع الفاتح').'</span>', $html);
        $this->assertMatchesRegularExpression('#class="sticky z-10 flex items-center justify-between[^"]* top-(0|3\.5)[ "]#', $html); // ثابت تحت مقبض اللوحة السفلية (TAS-3950)
        $this->assertStringNotContainsString('<img src="" alt=""', $html);
        // الشعارات من الطرق المفعّلة فعلًا (TAS-3067): بلا دفع إلكتروني مفعّل يبقى الاستلام وحده بأيقونته، ولا تظهر مدى ولا تابي رغم اختيارهما
        $this->assertStringContainsString('data-pay-icon="cod"', $html);
        $this->assertStringNotContainsString('aria-label="mada"', $html);
        $this->assertStringNotContainsString('images/pay/tabby.png', $html);
        $this->store->update(['addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        \Illuminate\Support\Facades\DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $html = $this->get('/s/foot-shop')->assertOk()->getContent();
        $this->assertStringContainsString('aria-label="mada"', $html);
        // شعارات الدفع الأصلية داخل عمود النبذة أعلى التذييل، لا في شريط مستقل (#122)
        $this->assertStringContainsString('images/pay/tabby.png', $html);
        $this->assertMatchesRegularExpression('#data-footer-about[\s\S]*?data-payment-methods[\s\S]*?aria-label="تسوّق"#', $html);
        $this->assertStringContainsString('aria-label="Mastercard"', $html); // كل المفعّل يظهر بلا اختيار يدوي (TAS-3771)

        // بالإنجليزية: العناوين والنبذة والأسماء بالإنجليزية
        $this->get('/s/foot-shop?lang=en');
        $this->get('/s/foot-shop')->assertOk()->assertSee('Perfumes since 2010')->assertSee('Important links')->assertSee('About us')->assertSee('Maroof');
        $this->get('/s/foot-shop?lang=ar');

        // تذييل فارغ: لا تواصل ولا روابط ولا شارات ولا زر عائم — إلا «راسلنا» ما دامت المراسلة ظاهرة في المتجر (TAS-2916). وشعارات الدفع تتبع المفعّل وحده (TAS-3771)
        $this->save(['footer_form' => 1, 'footer' => ['groups' => null, 'payments' => null, 'logo' => 0]]);
        $est = $this->store->establishment;
        $this->get('/s/foot-shop')->assertOk()->assertSee('data-contact="chat"', false);
        $est->update(['settings' => [...($est->settings ?? []), 'messaging' => ['store_button' => false]]]);
        auth()->logout();
        $this->get('/s/foot-shop')->assertOk()->assertDontSee('data-footer-contact', false)->assertDontSee('data-footer-group', false)
            ->assertSee('data-payment-methods', false)->assertDontSee('data-wa-float', false)->assertDontSee('data-footer-logo', false)->assertDontSee('روابط مهمة');

        // الحفظ من تبويب آخر بلا حقول التذييل يبقيه كما هو
        $this->save(['footer_form' => 1, 'footer' => $footer]);
        $this->save(['announcement_text' => 'إعلان']);
        $this->assertSame('متجر عطور منذ 2010', $this->store->fresh()->designed()['footer']['about']);
    }

    /** طلب حسن 07/12: تابي وتمارا مفعّلان ولا يظهران في التذييل لأنه حُفظ قبل تفعيلهما */
    public function test_social_usernames_become_profile_links_and_the_default_group_keeps_its_english_title(): void
    {
        // يحفظ التاجر التذييل كما عرضه النموذج دون أن يلمس المجموعة الافتراضية، ويكتب أسماء حسابات لا روابط
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->assertOk()->assertSee('"title_en":"Important links"', false);
        $this->save(['footer_form' => 1, 'footer' => [
            'social' => ['instagram' => '@qa2785', 'tiktok' => 'qa.shop', 'x' => 'x.com/qa', 'facebook' => 'https://facebook.com/qa'],
            'groups' => [['title' => 'روابط مهمة', 'title_en' => null, 'links' => [['kind' => 'privacy']]]],
        ]])->assertSessionHasNoErrors();

        $social = $this->store->fresh()->designed()['footer']['social'];
        $this->assertSame('https://www.instagram.com/qa2785', $social['instagram']);
        $this->assertSame('https://www.tiktok.com/@qa.shop', $social['tiktok']);
        $this->assertSame('https://x.com/qa', $social['x']);
        $this->assertSame('https://facebook.com/qa', $social['facebook']);

        auth()->logout();
        // مجموعة حُفظت قبل الإصلاح بعنوان إنجليزي فارغ تُترجم في الواجهة الإنجليزية
        $this->followingRedirects()->get('/s/foot-shop?lang=en')->assertOk()->assertSee('Important links')->assertDontSee('روابط مهمة');
        $this->followingRedirects()->get('/s/foot-shop?lang=ar')->assertOk()->assertSee('روابط مهمة');

        // BUG-4407: عنوان «إنجليزي» حُفظ بالعربية يُترجم من نصوص النظام
        $design = (array) $this->store->fresh()->design;
        $design['footer']['groups'][0]['title_en'] = 'روابط مهمة';
        $this->store->update(['design' => $design]);
        $this->followingRedirects()->get('/s/foot-shop?lang=en')->assertOk()->assertSee('Important links')->assertDontSee('روابط مهمة');
        $this->followingRedirects()->get('/s/foot-shop?lang=ar');
    }

    public function test_footer_payment_logos_follow_the_enabled_methods_without_manual_setup(): void
    {
        // TAS-3771: الشعارات تلقائية من الطرق المفعّلة؛ لا خانات في التصميم، وما حُفظ قديمًا لإخفائها لا يؤثر
        $tabby = fn () => str_contains($this->get('/s/foot-shop')->assertOk()->getContent(), 'images/pay/tabby.png');
        $enable = function () {
            $this->store->update(['addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
            \Illuminate\Support\Facades\DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        };

        $design = $this->store->design ?? [];
        $design['footer'] = ['saved' => true, 'payments_off' => ['tabby', 'mada']];
        $this->store->update(['design' => $design]);
        $this->assertFalse($tabby());
        $page = fn () => $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'footer']))->assertOk();
        $page()->assertDontSee('name="footer[payments][]"', false)->assertSee('data-pay-state="tabby:off"', false)
            ->assertSee('data-pay-state="cod:on"', false)->assertSee(route('online-stores.payments', $this->store), false);

        $enable();
        $this->assertTrue($tabby());
        $page()->assertSee('data-pay-state="tabby:on"', false)->assertSee('data-pay-state="mada:on"', false);

        // حفظ التذييل لا يخفي شيئًا، والإيقاف يخفي الشعار وحده
        $this->save(['footer_form' => 1, 'footer' => ['copyright' => 'حقوق']]);
        $this->assertTrue($tabby());
        $this->store->update(['addons' => [], 'payments_status' => null]);
        auth()->logout();
        $this->assertFalse($tabby());
    }

    public function test_category_row_follows_the_merchant_order_images_and_visibility(): void
    {
        Storage::fake('local');
        $cats = $this->storeCategories();
        $this->assertGreaterThanOrEqual(3, $cats->count(), 'بيانات التجربة فيها ثلاثة أقسام على الأقل');
        [$a, $b, $c] = [$cats[0], $cats[1], $cats[2]];
        $foreign = Category::where('establishment_id', '!=', $this->owner->establishment_id)->value('public_id') ?? 'nope';

        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'categories']))->assertOk()
            ->assertSee('صف الأقسام')->assertSee('id="panel-categories"', false)->assertSee($a->label());

        $this->save(['catrow_form' => 1, 'catrow_shape' => 'square', 'catrow_size' => 'lg', 'catrow_count' => 0, 'catrow_arrows' => 1, 'catrow_subs' => 1, 'catrow' => [
            ['cat' => $c->public_id, 'on' => 1, 'file' => UploadedFile::fake()->image('c.jpg', 600, 600)],
            ['cat' => $foreign, 'on' => 1],
            ['cat' => $a->public_id, 'on' => 1],
            ['cat' => $b->public_id, 'on' => 0],
        ]])->assertRedirect();

        $row = $this->store->fresh()->designed()['catrow'];
        $this->assertSame([$c->public_id, $a->public_id, $b->public_id], array_column($row['items'], 'cat'));
        $this->assertSame(['square', 'lg', false], [$row['shape'], $row['size'], $row['count']]);
        $image = $row['items'][0]['image'];
        Storage::disk('local')->assertExists($image);
        auth()->logout();

        $html = $this->get('/s/foot-shop')->assertOk()->assertSee('data-catrow', false)->assertSee('data-cr-nav', false)->assertSee(':from–:to من :total', false)->getContent();
        $section = substr($html, strpos($html, 'data-catrow'), strpos($html, '</section>', strpos($html, 'data-catrow')) - strpos($html, 'data-catrow'));
        $this->assertLessThan(strpos($section, '?c='.$a->public_id), strpos($section, '?c='.$c->public_id));
        $this->assertStringNotContainsString('?c='.$b->public_id.'"', $section);
        $this->assertStringContainsString('rounded-none', $section);
        $this->assertStringContainsString($this->store->catImageUrl($image), $section);
        $this->get(route('store.cat-image', ['foot-shop', basename($image)], false))->assertOk();
        $this->get(route('store.cat-image', ['foot-shop', 'aaaaaaaaaaaaaaaa.webp'], false))->assertNotFound();
        $this->get('/s/foot-shop?lang=en');
        $this->get('/s/foot-shop')->assertOk()->assertSee(':from–:to of :total', false);

        // حذف الصورة يحذفها من القرص
        $this->save(['catrow_form' => 1, 'catrow' => [['cat' => $c->public_id, 'on' => 1, 'remove_image' => 1]]]);
        Storage::disk('local')->assertMissing($image);
        $this->assertNull($this->store->fresh()->designed()['catrow']['items'][0]['image']);
    }

    public function test_category_image_shape_sets_the_crop_frame_and_the_storefront_proportions(): void
    {
        Storage::fake('local');
        [$a, $b] = [$this->storeCategories()[0], $this->storeCategories()[1]];
        $page = fn () => $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'categories']))->assertOk();

        // الافتراضي دائرة بإطار قص مربع، والمستطيل خيار رابع
        $page()->assertSee('name="catrow_shape" value="wide"', false)->assertSee('مستطيل')->assertSee('data-crop="480x480" data-crop-shape="circle"', false)->assertDontSee('data-cr-recrop=', false);

        // المستطيل: صورة 720×480 تُحفظ بمقاسها (لا تُصغَّر إلى 480)، وإطار القص يتبعه
        $this->save(['catrow_form' => 1, 'catrow_shape' => 'wide', 'catrow' => [
            ['cat' => $a->public_id, 'on' => 1, 'file' => UploadedFile::fake()->image('a.jpg', 720, 480)],
            ['cat' => $b->public_id, 'on' => 1],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $row = $this->store->fresh()->designed()['catrow'];
        $this->assertSame('wide', $row['shape']);
        $image = $row['items'][0]['image'];
        $this->assertSame([720, 480], array_slice(getimagesize(Storage::disk('local')->path($image)), 0, 2));
        $page()->assertSee('data-crop="720x480" data-crop-shape="wide"', false)->assertSee('h-14 w-[5.25rem]', false)
            ->assertSee('data-cr-recrop="'.$this->store->catImageUrl($image).'"', false)->assertSee('إعادة القص');
        $this->withSession(['locale' => 'en'])->get(route('online-stores.design', [$this->store, 'tab' => 'categories']))->assertOk()
            ->assertSee('Rectangle')->assertSee('Re-crop')->assertSee('<bdi dir="ltr">720×480</bdi> for the rectangle', false);
        $this->withSession(['locale' => 'ar']);
        auth()->logout();

        // المتجر: بطاقات أفقية 3:2 أعرض في الصف، والصورة تملؤها
        $html = $this->get('/s/foot-shop')->assertOk()->getContent();
        $section = substr($html, strpos($html, 'data-catrow'), strpos($html, '</section>', strpos($html, 'data-catrow')) - strpos($html, 'data-catrow'));
        $this->assertStringContainsString('aspect-[3/2]', $section);
        $this->assertStringNotContainsString('aspect-square', $section);
        $this->assertStringContainsString('w-36 sm:w-48', $section);
        $this->assertStringContainsString('rounded-xl', $section);

        // شكل مربع بعده: يعود إطار 480×480 والبطاقات المربعة، والصورة المستطيلة باقية حتى يعيد قصها
        $this->save(['catrow_form' => 1, 'catrow_shape' => 'rounded', 'catrow' => [['cat' => $a->public_id, 'on' => 1], ['cat' => $b->public_id, 'on' => 1]]])->assertRedirect();
        $this->assertSame($image, $this->store->fresh()->designed()['catrow']['items'][0]['image']);
        $this->get('/s/foot-shop')->assertOk()->assertSee('aspect-square', false);
        $page()->assertSee('data-crop="480x480" data-crop-shape="rounded"', false);

        // بطاقات بالاسم فوق الصورة (TAS-3771): الصورة تملأ بطاقة 4:3 كبيرة، فالقص 960×720 ويُحفظ بمقاسه
        $this->save(['catrow_form' => 1, 'catrow_shape' => 'rounded', 'catrow_layout' => 'overlay', 'catrow' => [
            ['cat' => $a->public_id, 'on' => 1, 'file' => UploadedFile::fake()->image('a.jpg', 960, 720)], ['cat' => $b->public_id, 'on' => 1],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $big = $this->store->fresh()->designed()['catrow']['items'][0]['image'];
        $this->assertSame([960, 720], array_slice(getimagesize(Storage::disk('local')->path($big)), 0, 2));
        $page()->assertSee('data-crop="960x720" data-crop-shape="rounded"', false);
        auth()->logout();
        $this->get('/s/foot-shop')->assertOk()->assertSee('aspect-[4/3]', false);
        $this->actingAs($this->owner);

        // شكل غير معروف يُرفض
        $this->save(['catrow_form' => 1, 'catrow_shape' => 'hexagon'])->assertSessionHasErrors('catrow_shape');
    }

    public function test_owner_writes_store_pages_shown_on_the_store_domain(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'pages']))->assertOk()->assertSee('لا توجد صفحات بعد.');
        $this->post(route('online-stores.pages.store', $this->store), ['title' => 'من نحن', 'title_en' => 'About Us', 'body' => "فقرة أولى\n\nفقرة ثانية", 'is_active' => 1])
            ->assertRedirect(route('online-stores.pages.edit', [$this->store, StorePage::where('slug', 'about-us')->first()])); // الإنشاء يفتح محرر الأقسام (TAS-2837)
        $this->post(route('online-stores.pages.store', $this->store), ['title' => 'من نحن', 'title_en' => 'About Us', 'body' => 'نسخة', 'is_active' => 1]);
        $this->post(route('online-stores.pages.store', $this->store), ['title' => 'الأسئلة الشائعة', 'body' => 'س وج', 'is_active' => 1]);
        $this->post(route('online-stores.pages.store', $this->store), ['title' => '', 'body' => ''])->assertSessionHasErrors(['title']);
        $slugs = $this->store->pages()->pluck('slug')->all();
        $this->assertSame('about-us', $slugs[0]);
        $this->assertSame('about-us-2', $slugs[1]);
        $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slugs[2]);

        $page = StorePage::where('slug', 'about-us')->first();
        auth()->logout();
        $this->get(route('store.page', ['foot-shop', 'about-us'], false))->assertOk()->assertSee('فقرة ثانية')->assertSee('<title>من نحن', false);
        $this->get(route('store.page', ['foot-shop', 'about-us'], false).'?lang=en');
        $this->get(route('store.page', ['foot-shop', 'about-us'], false))->assertOk()->assertSee('About Us');

        // تعديل وإخفاء: الرابط ثابت، والمخفية 404
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), ['title' => 'قصتنا', 'title_en' => 'Our story', 'body' => 'جديد', 'is_active' => 0])->assertRedirect();
        $this->assertSame('about-us', $page->fresh()->slug);
        auth()->logout();
        $this->get(route('store.page', ['foot-shop', 'about-us'], false))->assertNotFound();

        // صفحة متجر آخر لا تُعدّل من هذا المتجر
        $other = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id, 'slug' => 'other-shop', 'name' => 'آخر']);
        $this->actingAs($this->owner)->delete(route('online-stores.pages.destroy', [$other, $page]))->assertNotFound();
        $this->delete(route('online-stores.pages.destroy', [$this->store, $page]))->assertRedirect();
        $this->assertModelMissing($page);
    }
}
