<?php

namespace Tests\Feature;

use App\Models\CommunityCategory;
use App\Models\CommunityMember;
use App\Models\CommunityReply;
use App\Models\CommunityReport;
use App\Models\CommunityTopic;
use App\Models\HelpArticle;
use App\Models\PlatformAdmin;
use App\Models\PlatformRole;
use App\Models\User;
use App\Platform\AdminAccess;
use App\Services\Community;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** مجتمع تجار لفين: القراءة العامة والفهرسة، والكتابة باسم ظاهر، والمتابعة والإشعار، والإشراف من لوحة المنصة (TAS-3768) */
class CommunityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        // أسماء قانونية مميزة للتحقق من أنها لا تظهر في المجتمع
        $this->owner->establishment->forceFill(['name' => 'مؤسسة الاختبار القانونية للتجارة'])->save();
        $this->owner->forceFill(['name' => 'عبدالله القانوني'])->save();
    }

    private function cat(string $slug = 'pos'): CommunityCategory
    {
        return CommunityCategory::where('slug', $slug)->firstOrFail();
    }

    private function topic(User $by, array $data = [], string $name = 'تاجر الرياض'): CommunityTopic
    {
        Community::member($by) ?? Community::setDisplayName($by, $name);

        return Community::createTopic($by, $data + [
            'community_category_id' => $this->cat()->id, 'title' => 'كيف أربط طابعة الإيصالات؟',
            'body' => "جربت الربط من الإعدادات ولم تظهر الطابعة.\nما الخطوات الصحيحة؟", 'tags' => 'طابعة, نقطة بيع',
        ]);
    }

    public function test_categories_are_seeded_and_public_pages_are_indexable_in_both_languages(): void
    {
        $this->assertSame(['getting-started', 'online-store', 'pos', 'shipping', 'payments', 'marketing', 'suggestions'],
            CommunityCategory::orderBy('sort')->pluck('slug')->all());
        $this->assertSame(0, CommunityCategory::whereNull('name_en')->count());

        $this->get(route('community.home'))->assertOk()
            ->assertSee('<title>مجتمع تجار لفين</title>', false)
            ->assertSee('<meta name="description"', false)->assertSee('<link rel="canonical" href="'.route('community.home').'"', false)
            ->assertSee('hreflang="en" href="'.route('community.en.home').'"', false)
            ->assertSee('نقطة البيع')->assertSee('الاقتراحات')->assertDontSee('noindex');

        $this->get(route('community.en.home'))->assertOk()->assertSee('dir="ltr"', false)->assertSee('Point of sale')->assertSee('LFEEN Merchant Community');
        $this->get(route('community.category', 'shipping'))->assertOk()->assertSee('<h1', false)->assertSee('الشحن');
        $this->get(route('community.home', ['q' => 'x']))->assertOk()->assertSee('noindex, follow', false);

        $this->cat('shipping')->update(['is_active' => false]);
        $this->get(route('community.category', 'shipping'))->assertNotFound();
        $this->assertStringNotContainsStringIgnoringCase('sabeel', $this->get(route('community.home'))->getContent());
    }

    public function test_guests_read_but_cannot_write(): void
    {
        $t = $this->topic($this->owner);
        $this->get(Community::topicUrl($t))->assertOk()->assertSee('سجّل الدخول بحساب متجرك');
        $this->get(route('community.new'))->assertRedirect(route('login'));
        $this->post(route('community.store'), ['title' => 'x'])->assertRedirect(route('login'));
        $this->post(route('community.reply', $t->id), ['body' => 'رد'])->assertRedirect(route('login'));
        $this->post(route('community.like', ['topic', $t->id]))->assertRedirect(route('login'));
        $this->post(route('community.report'), [])->assertRedirect(route('login'));
        $this->assertSame(0, CommunityReply::count());
    }

    public function test_first_post_asks_for_a_display_name_and_stores_tags_and_images(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->get(route('community.new', ['title' => 'سؤال عن الطابعة']))->assertOk()
            ->assertSee('data-community-name-first', false)->assertSee('value="سؤال عن الطابعة"', false);

        $valid = ['community_category_id' => $this->cat()->id, 'title' => 'كيف أربط طابعة الإيصالات؟', 'body' => 'جربت الربط من الإعدادات ولم تظهر الطابعة، ما الحل؟'];
        $this->post(route('community.store'), $valid)->assertSessionHasErrors('display_name');
        $this->post(route('community.store'), $valid + ['display_name' => 'فريق لفين'])->assertSessionHasErrors('display_name');
        $this->post(route('community.store'), ['title' => 'قصير', 'body' => 'قصير', 'display_name' => 'تاجر الرياض'] + $valid)->assertSessionHasErrors(['title', 'body']);
        $this->post(route('community.store'), $valid + ['display_name' => 'تاجر الرياض', 'images' => array_fill(0, 5, UploadedFile::fake()->image('a.jpg'))])->assertSessionHasErrors('images');
        $this->post(route('community.store'), $valid + ['display_name' => 'تاجر الرياض', 'images' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('images.0');
        $this->assertSame(0, CommunityTopic::count());

        $res = $this->post(route('community.store'), $valid + ['display_name' => 'تاجر الرياض', 'tags' => '#طابعة، باركود, POS printer, طابعة, a, ب ت ث ج ح خ',
            'images' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.png', 400, 400)]]);
        $t = CommunityTopic::sole();
        $res->assertRedirect(Community::topicUrl($t));
        $this->assertSame('تاجر الرياض', CommunityMember::where('user_id', $this->owner->id)->value('display_name'));
        $this->assertSame(['طابعة', 'باركود', 'pos-printer', 'ب-ت-ث-ج-ح-خ'], $t->tagList());
        $this->assertCount(2, $t->images);
        Storage::disk('local')->assertExists($t->images[0]);
        $this->assertTrue(Community::isFollowing($t, $this->owner), 'الكاتب يتابع موضوعه');
        $this->get(route('community.image', [$t->id, 1]))->assertOk();
        $this->get(route('community.image', [$t->id, 3]))->assertNotFound();

        // الاسم محفوظ: الموضوع الثاني بلا حقل الاسم
        $this->post(route('community.store'), ['title' => 'اقتراح: تقرير مبيعات بالساعة', 'body' => 'أتمنى إضافة تقرير يوضح المبيعات لكل ساعة في اليوم.', 'community_category_id' => $this->cat('suggestions')->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, CommunityTopic::count());
        // الاسم فريد
        $this->actingAs($this->cashier)->post(route('community.profile'), ['display_name' => 'تاجر الرياض'])->assertSessionHasErrors('display_name');
        $this->post(route('community.profile'), ['display_name' => 'كاشير جدة'])->assertSessionHas('status');
    }

    public function test_topic_page_has_seo_tags_and_never_shows_the_legal_name(): void
    {
        $t = $this->topic($this->owner);
        $url = Community::topicUrl($t);
        $html = $this->get($url)->assertOk()
            ->assertSee('<title>كيف أربط طابعة الإيصالات؟ — مجتمع تجار لفين</title>', false)
            ->assertSee('<link rel="canonical" href="'.$url.'"', false)
            ->assertSee('"@type":"DiscussionForumPosting"', false)->assertSee('"headline":"كيف أربط طابعة الإيصالات؟"', false)
            ->assertSee('تاجر الرياض')->assertSee('data-community-tags', false)
            ->assertSee("جربت الربط من الإعدادات ولم تظهر الطابعة.\nما الخطوات الصحيحة؟", false)
            ->getContent();
        $this->assertStringNotContainsString('مؤسسة الاختبار القانونية للتجارة', $html);
        $this->assertStringNotContainsString('عبدالله القانوني', $html);
        $this->get(route('community.home'))->assertOk()->assertSee('كيف أربط طابعة الإيصالات؟')->assertDontSee('مؤسسة الاختبار القانونية للتجارة')->assertDontSee('عبدالله القانوني');
        $this->actingAs($this->owner)->get($url)->assertOk()->assertDontSee('مؤسسة الاختبار القانونية للتجارة')->assertDontSee('عبدالله القانوني');

        $this->get(route('community.topic', [$t->id, 'old-slug']))->assertRedirect($url)->assertStatus(301);
        $this->get(route('community.topic', [$t->id]))->assertStatus(301);
        $this->get(Community::topicUrl($t, 'en'))->assertOk()->assertSee('lang="en"', false)->assertSee('Replies: 0');
        $this->assertSame(1, $t->fresh()->views);

        // نص المستخدم يُعرض آمنًا
        $x = $this->topic($this->owner, ['title' => '<script>alert(1)</script> عنوان', 'body' => '<img src=x onerror=alert(1)> نص طويل بما يكفي هنا']);
        $this->get(Community::topicUrl($x))->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false);

        $this->get(route('community.sitemap'))->assertOk()->assertHeader('Content-Type', 'application/xml')
            ->assertSee(e($url), false)->assertSee(route('community.en.category', 'pos'), false);
    }

    public function test_reply_notifies_followers_except_the_replier(): void
    {
        $t = $this->topic($this->owner);
        $this->actingAs($this->cashier)->post(route('community.reply', $t->id), ['body' => 'من الإعدادات ثم الطابعات ثم إضافة.'])->assertSessionHasErrors('display_name');
        $this->post(route('community.reply', $t->id), ['body' => 'من الإعدادات ثم الطابعات ثم إضافة.', 'display_name' => 'كاشير جدة'])->assertRedirect();
        $this->assertSame(1, $t->fresh()->replies_count);
        $this->assertSame(0, $this->cashier->notifications()->count());
        $n = $this->owner->notifications()->sole();
        $this->assertSame('community_reply', $n->data['ref_type']);
        $this->assertSame($t->id, $n->data['ref_id']);
        $this->assertStringContainsString('كاشير جدة', $n->data['body']);
        $this->assertSame('New reply on “كيف أربط طابعة الإيصالات؟”', $n->data['i18n']['en']['title']);

        $this->actingAs($this->owner)->get(route('my-notifications.open', $n->id))->assertRedirect(Community::topicUrl($t));
        $this->get(route('dashboard'))->assertOk()->assertSee('رد جديد على «كيف أربط طابعة الإيصالات؟»');

        // كاتب الرد يتابع تلقائيًا، وإلغاء المتابعة يوقف الإشعار
        $this->post(route('community.reply', $t->id), ['body' => 'شكرًا، نجحت الطريقة.']);
        $this->assertSame(1, $this->cashier->notifications()->count());
        $this->actingAs($this->cashier)->postJson(route('community.follow', $t->id))->assertOk()->assertJsonPath('following', false);
        $this->actingAs($this->owner)->post(route('community.reply', $t->id), ['body' => 'إضافة أخيرة.']);
        $this->assertSame(1, $this->cashier->notifications()->count());
    }

    public function test_like_is_one_per_user_and_toggles(): void
    {
        $t = $this->topic($this->owner);
        $r = Community::reply($t, 'جرّب إعادة تشغيل الطابعة.', $this->owner);
        $this->actingAs($this->cashier)->postJson(route('community.like', ['topic', $t->id]))->assertOk()->assertJson(['liked' => true, 'count' => 1]);
        $this->postJson(route('community.like', ['topic', $t->id]))->assertOk()->assertJson(['liked' => false, 'count' => 0]);
        $this->postJson(route('community.like', ['reply', $r->id]))->assertOk()->assertJson(['liked' => true, 'count' => 1]);
        $this->actingAs($this->owner)->postJson(route('community.like', ['reply', $r->id]))->assertOk()->assertJson(['liked' => true, 'count' => 2]);
        $this->assertSame(2, $r->fresh()->likes_count);
        $this->postJson(route('community.like', ['topic', 999999]))->assertNotFound();
    }

    public function test_best_answer_by_author_or_platform_admin_only(): void
    {
        $t = $this->topic($this->owner);
        Community::setDisplayName($this->cashier, 'كاشير جدة');
        $first = Community::reply($t, 'رد أول عام.', $this->cashier);
        $good = Community::reply($t, 'الحل: الإعدادات ثم الطابعات.', $this->cashier);

        $this->actingAs($this->cashier)->post(route('community.best', $t->id), ['reply_id' => $good->id])->assertForbidden();
        $this->actingAs($this->owner)->get(Community::topicUrl($t))->assertSee('data-mark-best', false);
        $this->post(route('community.best', $t->id), ['reply_id' => $good->id])->assertSessionHas('status');
        $this->assertSame($good->id, $t->fresh()->best_reply_id);

        $this->get(Community::topicUrl($t))->assertOk()
            ->assertSee('"@type":"QAPage"', false)->assertSee('"acceptedAnswer"', false)->assertDontSee('DiscussionForumPosting')
            ->assertSee('data-best-badge', false)->assertSeeInOrder(['data-reply="'.$good->id.'"', 'data-reply="'.$first->id.'"'], false);
        $this->get(route('community.home'))->assertSee('مُجاب');

        // فريق المنصة يغيّرها من لوحته
        $this->actingAs($this->admin, 'platform')->post(route('admin.community.topics.best', $t->id), ['reply_id' => $first->id])->assertRedirect();
        $this->assertSame($first->id, $t->fresh()->best_reply_id);
        $other = $this->topic($this->owner, ['title' => 'موضوع آخر للتجربة هنا']);
        $this->post(route('admin.community.topics.best', $other->id), ['reply_id' => $good->id])->assertNotFound();
    }

    public function test_closed_topic_rejects_new_replies_and_team_replies_show_the_badge(): void
    {
        $t = $this->topic($this->owner);
        $this->actingAs($this->admin, 'platform')->post(route('admin.community.topics.close', $t->id))->assertRedirect();
        $this->assertNotNull($t->fresh()->closed_at);

        $this->actingAs($this->owner)->post(route('community.reply', $t->id), ['body' => 'رد بعد الإغلاق'])->assertSessionHasErrors('body');
        $this->get(Community::topicUrl($t))->assertSee('أُغلق هذا الموضوع، فلا يقبل ردودًا جديدة.')->assertSee('data-community-closed', false);

        $this->actingAs($this->admin, 'platform')->post(route('admin.community.topics.reply', $t->id), ['body' => 'أهلًا، الشرح في مركز المساعدة.'])->assertRedirect();
        $reply = CommunityReply::sole();
        $this->assertSame($this->admin->id, $reply->platform_admin_id);
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->get(Community::topicUrl($t))->assertSee('data-team-badge', false)->assertSee('فريق لفين');

        $this->post(route('admin.community.topics.close', $t->id));
        $this->actingAs($this->owner)->post(route('community.reply', $t->id), ['body' => 'رد بعد إعادة الفتح'])->assertSessionHasNoErrors();
    }

    public function test_search_sort_category_and_tag_filters(): void
    {
        $a = $this->topic($this->owner, ['title' => 'طابعة الإيصالات لا تطبع', 'tags' => 'طابعة']);
        $b = $this->topic($this->owner, ['title' => 'تفعيل شركة الشحن سمسا', 'body' => 'كيف أفعل شركة الشحن وأحدد السعر للعميل؟', 'tags' => 'شحن', 'community_category_id' => $this->cat('shipping')->id]);
        $c = $this->topic($this->owner, ['title' => 'رسوم الدفع الإلكتروني بالبطاقة', 'body' => 'ما نسبة الرسوم على مدى وفيزا في المتجر؟', 'tags' => 'مدفوعات', 'community_category_id' => $this->cat('payments')->id]);
        $this->travel(1)->minutes();
        Community::reply($b, 'من صفحة الشحن.', $this->owner);
        Community::toggleLike($this->cashier, $c);
        Community::toggleLike($this->owner, $c);

        $this->get(route('community.home', ['q' => 'الشحن']))->assertOk()->assertSee('تفعيل شركة الشحن سمسا')->assertDontSee('طابعة الإيصالات لا تطبع');
        $this->get(route('community.home', ['q' => 'مدى فيزا']))->assertSee('رسوم الدفع الإلكتروني بالبطاقة')->assertDontSee('تفعيل شركة الشحن سمسا');
        $this->get(route('community.home', ['q' => '%']))->assertOk();
        $this->get(route('community.home', ['tag' => 'طابعة']))->assertSee('طابعة الإيصالات لا تطبع')->assertDontSee('رسوم الدفع الإلكتروني بالبطاقة')->assertSee('data-community-tag-filter', false);
        $this->get(route('community.category', 'payments'))->assertSee('رسوم الدفع الإلكتروني بالبطاقة')->assertDontSee('طابعة الإيصالات لا تطبع');
        $this->get(route('community.home', ['sort' => 'unanswered']))->assertSee('طابعة الإيصالات لا تطبع')->assertDontSee('تفعيل شركة الشحن سمسا');

        $ids = fn ($sort) => Community::topics(['sort' => $sort])->pluck('id')->all();
        $this->assertSame([$c->id, $b->id, $a->id], $ids('active'));
        $this->assertSame($b->id, $ids('latest')[0], 'آخر نشاط أولًا');
    }

    public function test_reports_and_admin_moderation(): void
    {
        $t = $this->topic($this->owner);
        $t2 = $this->topic($this->owner, ['title' => 'سؤال ثانٍ عن الضريبة', 'body' => 'كيف أضيف الرقم الضريبي في الفاتورة المبسطة؟']);
        Community::setDisplayName($this->cashier, 'كاشير جدة');
        $bad = Community::reply($t, 'تواصل معي على الرقم 0500000000 لخدمات أرخص', $this->cashier);

        $this->actingAs($this->owner)->post(route('community.report'), ['topic_id' => $t->id, 'reply_id' => $bad->id, 'reason' => 'spam', 'note' => 'إعلان'])->assertSessionHas('status');
        $this->post(route('community.report'), ['topic_id' => $t->id, 'reply_id' => $bad->id, 'reason' => 'spam'])->assertSessionHas('status');
        $this->post(route('community.report'), ['topic_id' => $t->id, 'reason' => 'bogus'])->assertSessionHasErrors('reason');
        $this->assertSame(1, CommunityReport::count(), 'بلاغ مفتوح واحد لكل مستخدم ومحتوى');

        $this->actingAs($this->admin, 'platform');
        $this->get(route('admin.dashboard'))->assertSee(route('admin.community.index'), false);
        $this->get(route('admin.community.index'))->assertOk()->assertSee('data-community-stats', false)->assertSee('كيف أربط طابعة الإيصالات؟')->assertSee('تاجر الرياض');
        $this->get(route('admin.community.index', ['status' => 'reported']))->assertSee('كيف أربط طابعة الإيصالات؟')->assertDontSee('سؤال ثانٍ عن الضريبة');
        $this->get(route('admin.community.index', ['tab' => 'reports']))->assertOk()->assertSee('0500000000')->assertSee('إعلان أو رسائل مزعجة');
        $this->get(route('admin.community.topics.show', $t->id))->assertOk()->assertSee('data-community-moderation', false)->assertSee('data-community-topic-reports', false);

        $this->post(route('admin.community.topics.pin', $t2->id))->assertRedirect();
        $this->assertTrue($t2->fresh()->is_pinned);
        $this->assertSame($t2->id, Community::topics([])->first()->id);
        $this->get(route('admin.community.index', ['status' => 'pinned']))->assertSee('سؤال ثانٍ عن الضريبة')->assertDontSee('كيف أربط طابعة الإيصالات؟');

        $this->put(route('admin.community.topics.move', $t2->id), ['community_category_id' => $this->cat('payments')->id])->assertRedirect();
        $this->assertSame($this->cat('payments')->id, $t2->fresh()->community_category_id);

        $report = CommunityReport::sole();
        $this->post(route('admin.community.reports.remove', $report->id))->assertRedirect();
        $this->assertNull(CommunityReply::find($bad->id));
        $this->assertSame(0, $t->fresh()->replies_count);
        $this->assertNull($report->fresh(), 'بلاغات المحتوى المحذوف تُحذف معه');

        $r2 = Community::reply($t, 'رد عادي.', $this->cashier);
        $rep2 = Community::report($this->owner, $t, null, 'other', null);
        $this->post(route('admin.community.reports.dismiss', $rep2->id))->assertRedirect();
        $this->assertSame('dismissed', $rep2->fresh()->status);
        $this->delete(route('admin.community.replies.destroy', $r2->id))->assertRedirect();
        $this->assertSame(0, $t->fresh()->replies_count);

        $this->delete(route('admin.community.topics.destroy', $t->id))->assertRedirect(route('admin.community.index'));
        $this->assertNull(CommunityTopic::find($t->id));
        $this->get(route('community.topic', [$t->id, 'x']))->assertNotFound();

        // الأقسام قابلة للتعديل
        $this->post(route('admin.community.categories.store'), ['name' => 'المخزون', 'name_en' => 'Inventory', 'is_active' => 1])->assertRedirect();
        $inv = CommunityCategory::where('slug', 'inventory')->firstOrFail();
        $this->put(route('admin.community.categories.update', $inv->id), ['name' => 'المخزون والمستودعات', 'name_en' => 'Inventory', 'slug' => 'inventory', 'sort' => 5])->assertRedirect();
        $this->assertFalse($inv->fresh()->is_active);
        $this->delete(route('admin.community.categories.destroy', $this->cat('payments')->id))->assertSessionHas('error');
        $this->delete(route('admin.community.categories.destroy', $inv->id))->assertSessionHas('status');
    }

    public function test_banned_member_cannot_write_until_unbanned(): void
    {
        $t = $this->topic($this->cashier, [], 'كاشير جدة');
        $member = CommunityMember::where('user_id', $this->cashier->id)->firstOrFail();
        $this->actingAs($this->admin, 'platform')->post(route('admin.community.members.ban', $member->id), [])->assertSessionHasErrors('ban_reason');
        $this->post(route('admin.community.members.ban', $member->id), ['ban_reason' => 'إعلانات متكررة'])->assertRedirect();
        $this->get(route('admin.community.index', ['tab' => 'members']))->assertSee('كاشير جدة')->assertSee('إعلانات متكررة');

        $this->actingAs($this->cashier);
        $this->post(route('community.reply', $t->id), ['body' => 'رد ممنوع'])->assertSessionHasErrors('community');
        $this->post(route('community.store'), ['community_category_id' => $this->cat()->id, 'title' => 'موضوع ممنوع جديد', 'body' => 'نص طويل بما يكفي لموضوع ممنوع.'])->assertSessionHasErrors('community');
        $this->postJson(route('community.like', ['topic', $t->id]))->assertUnprocessable();
        $this->get(Community::topicUrl($t))->assertSee('data-community-banned', false)->assertSee('إعلانات متكررة');
        $this->assertSame(0, CommunityReply::count());

        $this->actingAs($this->admin, 'platform')->delete(route('admin.community.members.unban', $member->id))->assertRedirect();
        $this->actingAs($this->cashier)->post(route('community.reply', $t->id), ['body' => 'عدت للمشاركة'])->assertSessionHasNoErrors();
    }

    public function test_topic_converts_to_a_draft_help_article(): void
    {
        $t = $this->topic($this->owner);
        $best = Community::reply($t, 'افتح الإعدادات ثم الطابعات ثم اضغط إضافة طابعة.', null, $this->admin);
        Community::markBest($t, $best);

        $res = $this->actingAs($this->admin, 'platform')->post(route('admin.community.topics.article', $t->id));
        $a = HelpArticle::where('slug', 'community-'.$t->id)->firstOrFail();
        $res->assertRedirect(route('admin.help.articles.edit', $a->id));
        $this->assertSame(HelpArticle::DRAFT, $a->status);
        $this->assertSame('كيف أربط طابعة الإيصالات؟', $a->title);
        $this->assertStringContainsString('ما الخطوات الصحيحة؟', $a->body);
        $this->assertStringContainsString('افتح الإعدادات ثم الطابعات', $a->body);
        $this->get(route('admin.help.articles.edit', $a->id))->assertOk();
        // مرة ثانية: معرّف جديد
        $this->post(route('admin.community.topics.article', $t->id));
        $this->assertTrue(HelpArticle::where('slug', 'community-'.$t->id.'-2')->exists());
    }

    public function test_community_has_its_own_permission_area(): void
    {
        $this->assertSame('community', AdminAccess::areaOf('admin.community.topics.pin'));
        $sales = PlatformRole::where('name', 'مسؤول مبيعات')->firstOrFail();
        $member = PlatformAdmin::create(['name' => 'مبيعات', 'email' => 'sales-c@lfeen.test', 'password' => 'Secret#12345', 'role_id' => $sales->id, 'department_id' => $sales->department_id]);
        $this->actingAs($member, 'platform')->get(route('admin.community.index'))->assertForbidden();
    }

    public function test_help_center_and_support_box_link_to_the_community(): void
    {
        $this->get(route('help.article', ['verification', 'commercial-registration']))->assertOk()
            ->assertSee('لم تجد إجابة؟ اسأل المجتمع')->assertSee('data-help-community', false)->assertSee(route('community.home'), false);
        $this->get(route('help.search', ['q' => 'كلمة غير موجودة إطلاقا']))->assertOk()
            ->assertSee('data-help-community', false)->assertSee(e(route('community.new', ['title' => 'كلمة غير موجودة إطلاقا'])), false);
        $this->get(route('help.en.search', ['q' => 'zzzz']))->assertOk()->assertSee(route('community.en.new', ['title' => 'zzzz']), false);
        $this->actingAs($this->owner)->get(route('me.help'))->assertOk()->assertSee('data-help-community-link', false)->assertSee(route('community.home'), false);
    }
}
