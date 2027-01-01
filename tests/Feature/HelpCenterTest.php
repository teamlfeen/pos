<?php

namespace Tests\Feature;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpFeedback;
use App\Models\HelpSearch;
use App\Models\PlatformAdmin;
use App\Models\PlatformRole;
use App\Models\User;
use App\Platform\AdminAccess;
use App\Support\HelpCenter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** مركز المساعدة العام وإدارته من لوحة المنصة (TAS-3748) */
class HelpCenterTest extends TestCase
{
    use RefreshDatabase;

    private function article(string $slug = 'commercial-registration'): HelpArticle
    {
        return HelpArticle::where('slug', $slug)->with('category')->firstOrFail();
    }

    public function test_starter_content_is_published_in_sections_with_english(): void
    {
        $this->assertGreaterThanOrEqual(8, HelpCategory::count());
        $a = $this->article();
        $this->assertSame('verification', $a->category->slug);
        $this->assertSame(HelpArticle::PUBLISHED, $a->status);
        $this->assertNotEmpty($a->body_en);
        $this->assertSame(['SA'], $a->countries);
        $this->assertSame(0, HelpArticle::whereNull('title_en')->count(), 'كل مقالات البداية مترجمة');
        $this->assertStringNotContainsStringIgnoringCase('sabeel', HelpArticle::pluck('body')->implode(' ').HelpArticle::pluck('body_en')->implode(' '));
    }

    public function test_public_home_lists_sections_and_featured_articles_in_both_languages(): void
    {
        $this->get(route('help.home'))->assertOk()
            ->assertSee('كيف نساعدك اليوم؟')->assertSee('توثيق النشاط والوثائق الرسمية')->assertSee('data-help-categories', false)
            ->assertSee('إصدار سجل تجاري إلكتروني')->assertSee(route('help.en.home'), false);

        $this->get(route('help.en.home'))->assertOk()
            ->assertSee('How can we help you today?')->assertSee('Business verification &amp; documents', false)
            ->assertSee('Issuing an electronic commercial registration')->assertSee('dir="ltr"', false);
    }

    public function test_hidden_sections_and_drafts_are_not_public(): void
    {
        $a = $this->article('freelance-document');
        $a->update(['status' => HelpArticle::DRAFT]);
        $this->get(route('help.article', ['verification', 'freelance-document']))->assertNotFound();
        $this->get(route('help.category', 'verification'))->assertOk()->assertDontSee('وثيقة العمل الحر</span>', false);

        HelpCategory::where('slug', 'verification')->update(['is_active' => false]);
        $this->get(route('help.category', 'verification'))->assertNotFound();
        $this->get(route('help.article', ['verification', 'commercial-registration']))->assertNotFound();
        $this->get(route('help.home'))->assertOk()->assertDontSee('توثيق النشاط والوثائق الرسمية');
        $this->assertTrue(HelpCenter::search('السجل التجاري')->doesntContain('slug', 'commercial-registration'));
    }

    public function test_article_page_renders_steps_toc_callouts_faq_and_counts_one_view_per_session(): void
    {
        $url = route('help.article', ['verification', 'commercial-registration']);
        $this->get($url)->assertOk()
            ->assertSee('<h2 id="قبل-أن-تبدأ">', false)->assertSee('href="#قبل-أن-تبدأ"', false)
            ->assertSee('class="help-callout" data-tone="note"', false)->assertSee('data-tone="tip"', false)
            ->assertSee('data-help-faq', false)->assertSee('هل يمكنني فتح متجر إلكتروني دون سجل تجاري؟')
            ->assertSee('متاح في: السعودية')->assertSee('data-help-feedback', false)
            ->assertSee(route('help.en.article', ['verification', 'commercial-registration']), false);
        $this->get($url)->assertOk();
        $this->assertSame(1, $this->article()->views);

        $this->get(route('help.en.article', ['verification', 'commercial-registration']))->assertOk()
            ->assertSee('Before you start')->assertSee('Available in: Saudi Arabia', false)->assertSee('Can I open an online store without a CR?');
    }

    public function test_markdown_is_safe_and_external_links_open_in_a_new_tab(): void
    {
        $r = HelpCenter::render("## خطوة\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1)) [y](https://business.sa)\n\n## خطوة");
        $this->assertStringNotContainsString('<script', $r['html']);
        $this->assertStringNotContainsString('javascript:', $r['html']);
        $this->assertStringContainsString('href="https://business.sa" target="_blank" rel="noopener nofollow"', $r['html']);
        $this->assertSame([['خطوة', 'خطوة', 2], ['خطوة-2', 'خطوة', 2]], $r['toc']);
    }

    public function test_article_moved_to_another_section_redirects_from_the_old_url(): void
    {
        $a = $this->article('freelance-document');
        $a->update(['help_category_id' => HelpCategory::where('slug', 'account')->value('id')]);
        $this->get(route('help.article', ['verification', 'freelance-document']))
            ->assertRedirect(route('help.article', ['account', 'freelance-document']));
    }

    public function test_search_tolerates_hamza_and_ta_marbuta_records_terms_and_suggests_as_json(): void
    {
        // «الاشتراك» بلا همزة، و«شركات الشحن» بالتاء المربوطة هاء
        $this->get(route('help.search', ['q' => 'الاشتراك']))->assertOk()->assertSee('الاشتراك والفواتير');
        $this->get(route('help.search', ['q' => 'شركات الشحن']))->assertOk()->assertSee('تفعيل شركات الشحن وتحديد أسعارك');
        $this->assertSame('شركات الشحن', HelpCenter::norm('شرِكَات   الشَّحن'));
        $this->assertSame('commercial-registration', HelpCenter::search('commercial registration')->first()?->slug);

        $this->get(route('help.search', ['q' => 'كلمة غير موجودة إطلاقا']))->assertOk()->assertSee('لم نجد مقالة بهذه الكلمات.');
        $this->get(route('help.search', ['q' => 'كلمة غير موجودة إطلاقا']))->assertOk();
        $this->assertSame(2, HelpSearch::where('term', 'كلمه غير موجوده اطلاقا')->value('misses'));
        $this->assertSame(1, HelpSearch::where('term', 'الاشتراك')->value('hits'));

        $this->getJson(route('help.search', ['q' => 'السجل']))->assertOk()
            ->assertJsonPath('results.0.title', 'إصدار سجل تجاري إلكتروني')
            ->assertJsonPath('results.0.url', route('help.article', ['verification', 'commercial-registration']));
        $this->assertNull(HelpSearch::where('term', 'السجل')->first(), 'الاقتراحات الفورية لا تُسجَّل');
    }

    public function test_feedback_is_one_vote_per_visitor_and_changing_it_moves_the_counter(): void
    {
        $a = $this->article();
        $url = route('help.feedback', $a);
        $this->postJson($url, ['helpful' => 1])->assertOk()->assertJsonPath('ok', true);
        $this->postJson($url, ['helpful' => 1])->assertOk();
        $this->assertSame([1, 0], [$a->fresh()->helpful_yes, $a->fresh()->helpful_no]);

        $this->postJson($url, ['helpful' => 0, 'reason' => 'outdated', 'comment' => 'الرسوم تغيرت', 'locale' => 'en'])->assertOk()
            ->assertJsonPath('message', 'Thank you, your rating helps us improve our guides.');
        $this->assertSame([0, 1], [$a->fresh()->helpful_yes, $a->fresh()->helpful_no]);
        $f = HelpFeedback::sole();
        $this->assertSame(['outdated', 'الرسوم تغيرت', 'en'], [$f->reason, $f->comment, $f->locale]);

        $this->postJson($url, ['helpful' => 0, 'reason' => 'bogus'])->assertUnprocessable();
        $a->update(['status' => HelpArticle::DRAFT]);
        $this->postJson($url, ['helpful' => 1])->assertNotFound();
    }

    public function test_merchant_help_panel_shows_articles_for_the_screen_and_links_to_the_center(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($owner)->get(route('me.help', ['screen' => 'shipping.index']))->assertOk()
            ->assertSee('data-help-screen-articles', false)->assertSee('تفعيل شركات الشحن وتحديد أسعارك')
            ->assertSee(route('help.article', ['shipping', 'enable-carriers']), false)
            ->assertSee(route('help.home'), false)->assertSee('إصدار سجل تجاري إلكتروني');
        $this->get(route('me.help', ['screen' => 'products']))->assertOk()->assertDontSee('data-help-screen-articles', false);
    }

    public function test_platform_admin_manages_sections_and_articles(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform');
        HelpCenter::record('الضريبة', 0);

        $this->get(route('admin.help.index'))->assertOk()
            ->assertSee('data-help-stats', false)->assertSee('إصدار سجل تجاري إلكتروني')->assertSee('بحث التجار ولم يجدوا نتيجة')->assertSee('الضريبة')
            ->assertSee(route('admin.help.articles.create', ['title' => 'الضريبة']), false);
        $this->get(route('admin.dashboard'))->assertSee(route('admin.help.index'), false);

        $this->post(route('admin.help.categories.store'), ['name' => 'الضريبة والزكاة', 'name_en' => 'Tax & Zakat', 'icon' => 'chart', 'is_active' => 1])->assertRedirect();
        $cat = HelpCategory::where('slug', 'tax-zakat')->firstOrFail();
        $this->post(route('admin.help.categories.store'), ['name' => 'مكرر', 'slug' => 'tax-zakat', 'icon' => 'chart'])->assertSessionHasErrors('slug');
        $this->post(route('admin.help.categories.store'), ['name' => 'بحث', 'slug' => 'search', 'icon' => 'book'])->assertSessionHasErrors('slug');

        $this->post(route('admin.help.articles.store'), [
            'help_category_id' => $cat->id, 'title' => 'التسجيل في ضريبة القيمة المضافة', 'title_en' => 'VAT registration',
            'summary' => 'متى يلزمك التسجيل.', 'body' => "## الخطوات\n\n1. ادخل إلى البوابة.\n2. سجّل.", 'status' => 'draft',
            'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'countries' => ['SA'], 'screens' => 'zatca.index, settings.tax',
            'faqs' => [['q' => 'هل يلزمني؟', 'a' => 'إذا تجاوزت الحد.', 'q_en' => '', 'a_en' => ''], ['q' => '', 'a' => '']],
        ])->assertRedirect();
        $a = HelpArticle::where('slug', 'vat-registration')->firstOrFail();
        $this->assertSame(['zatca.index', 'settings.tax'], $a->screens);
        $this->assertCount(1, $a->faqs);
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $a->embedUrl());
        $this->assertNull($a->published_at);
        $this->get(route('help.article', ['tax-zakat', 'vat-registration']))->assertNotFound();

        $this->post(route('admin.help.articles.toggle', $a->id))->assertRedirect();
        $this->assertNotNull($a->fresh()->published_at);
        $this->get(route('help.article', ['tax-zakat', 'vat-registration']))->assertOk()->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
        $this->get(route('admin.help.articles.edit', $a->id))->assertOk()->assertSee('VAT registration')->assertSee('data-preview', false);

        $this->put(route('admin.help.articles.update', $a->id), ['help_category_id' => $cat->id, 'title' => 'x', 'slug' => 'vat-registration',
            'body' => 'y', 'status' => 'published', 'video_url' => 'https://evil.example/v'])->assertSessionHasErrors('video_url');

        $this->delete(route('admin.help.categories.destroy', $cat->id))->assertSessionHas('error');
        $this->delete(route('admin.help.articles.destroy', $a->id))->assertRedirect(route('admin.help.index'));
        $this->delete(route('admin.help.categories.destroy', $cat->id))->assertSessionHas('status');
        $this->assertNull(HelpCategory::find($cat->id));

        $this->delete(route('admin.help.searches.destroy', HelpSearch::where('term', 'الضريبه')->firstOrFail()))->assertRedirect();
        $this->assertSame(0, HelpSearch::count());
    }

    public function test_help_center_has_its_own_permission_area(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sales = PlatformRole::where('name', 'مسؤول مبيعات')->firstOrFail();
        $member = PlatformAdmin::create(['name' => 'مبيعات', 'email' => 'sales@lfeen.test', 'password' => 'Secret#12345', 'role_id' => $sales->id, 'department_id' => $sales->department_id]);
        $this->actingAs($member, 'platform')->get(route('admin.help.index'))->assertForbidden();

        $this->assertSame('help_center', AdminAccess::areaOf('admin.help.articles.update'));
    }
}
