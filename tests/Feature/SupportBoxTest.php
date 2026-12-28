<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\PlatformAdmin;
use App\Models\PlatformNews;
use App\Models\User;
use App\Support\HelpPanel;
use App\Support\SupportBox;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** صندوق الدعم في نافذة زر المساعدة (TAS-3767): الرئيسية والرسائل والأخبار والتذاكر، وإدارتها من /admin */
class SupportBoxTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    public function test_the_window_has_four_tabs_and_the_home_greets_the_merchant(): void
    {
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSee('data-box-tab="home"', false)->assertSee('data-box-tab="messages"', false)
            ->assertSee('data-box-tab="news"', false)->assertSee('data-box-tab="tickets"', false)
            ->assertSee(str_replace('/', '\\/', route('me.help.chat')), false);

        $this->get(route('me.help', ['screen' => 'products']))->assertOk()
            ->assertSee(SupportBox::firstName($this->owner))->assertSee('جاهزون لمساعدتك.')
            ->assertSee('data-box-pane="messages"', false)->assertSee('data-box-pane="news"', false)->assertSee('data-box-pane="tickets"', false)
            ->assertSee('مساعد لفين')->assertSee('دعم لفين')->assertSee(route('support.store'), false)->assertSee('data-help-center-link', false);
    }

    public function test_live_chat_with_lfeen_support_both_ways_with_unread_counts(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->get(route('me.help.chat'))->assertOk()->assertJsonPath('messages', []);

        $r = $this->post(route('me.help.chat.send'), ['body' => 'كيف أربط جهاز الشبكة؟', 'files' => [UploadedFile::fake()->image('screen.jpg')]])->assertOk();
        $this->assertSame('كيف أربط جهاز الشبكة؟', $r->json('messages.0.body'));
        $this->assertTrue($r->json('messages.0.mine'));
        $this->assertTrue($r->json('messages.0.files.0.image'));
        $c = Conversation::where('kind', 'chat')->firstOrFail();
        $this->assertSame('support', $c->channel);
        $this->assertSame($this->owner->establishment_id, $c->establishment_id);

        // الرسالة الثانية تذهب إلى المحادثة نفسها
        $this->post(route('me.help.chat.send'), ['body' => 'الجهاز من نوع Nexgo'])->assertOk();
        $this->assertSame(1, Conversation::where('kind', 'chat')->count());
        $this->assertSame(2, $c->refresh()->other_unread);

        // المنصة تراها في التذاكر بوسم «محادثة» وترد، فيصل الرد إلى الصندوق بعد آخر رسالة رآها التاجر
        $this->actingAs($this->admin, 'platform')->get(route('admin.support.index', ['kind' => 'chat']))->assertOk()->assertSee('محادثة مع دعم لفين');
        $last = (int) $c->messages()->max('id');
        $this->actingAs($this->admin, 'platform')->get(route('admin.support.poll', $c))->assertOk()->assertJsonPath('last', $last);
        $this->actingAs($this->admin, 'platform')->post(route('admin.support.reply', $c), ['body' => 'من الإعدادات ← الأجهزة.'])->assertRedirect();

        $this->assertSame(['messages' => 1, 'tickets' => 0, 'news' => 0], SupportBox::counts($this->owner));
        Cache::flush();
        $this->assertGreaterThanOrEqual(1, HelpPanel::badge($this->owner));
        $this->actingAs($this->owner)->get(route('me.help.poll'))->assertOk()->assertJsonPath('counts.messages', 1);

        $r = $this->actingAs($this->owner)->get(route('me.help.chat', ['after' => $last]))->assertOk();
        $this->assertCount(1, $r->json('messages'));
        $this->assertSame('من الإعدادات ← الأجهزة.', $r->json('messages.0.body'));
        $this->assertFalse($r->json('messages.0.mine'));
        $this->assertStringContainsString('دعم لفين', $r->json('messages.0.name'));
        $this->assertSame(0, $c->refresh()->merchant_unread);
        $r->assertJsonPath('counts.messages', 0);

        // ملف المحادثة لا يفتحه تاجر آخر
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->whereNotNull('establishment_id')->first();
        if ($other) {
            $this->actingAs($other)->get(route('me.help.chat'))->assertJsonPath('messages', []);
        }
    }

    public function test_chat_and_tickets_need_the_support_permission(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->assertFalse(SupportBox::canChat($cashier) && ! $cashier->canRoute('support.index'));
        if (! $cashier->canRoute('support.index')) {
            $this->actingAs($cashier)->get(route('me.help.chat'))->assertForbidden();
            $this->actingAs($cashier)->post(route('me.help.chat.send'), ['body' => 'مرحبا'])->assertForbidden();
            $this->actingAs($cashier)->get(route('me.help'))->assertOk()->assertDontSee('data-box-support-row', false)->assertSee('مساعد لفين');
        }
        $this->actingAs($this->owner)->postJson(route('me.help.chat.send'), [])->assertStatus(422);
    }

    public function test_lfeen_assistant_answers_from_the_help_center_and_offers_the_team(): void
    {
        $r = $this->actingAs($this->owner)->postJson(route('me.help.ask'), ['q' => 'السجل التجاري'])->assertOk();
        $this->assertNotEmpty($r->json('links'));
        $this->assertNotNull($r->json('links.0.url'));
        $this->assertTrue($r->json('escalate'));

        $r = $this->postJson(route('me.help.ask'), ['q' => 'زززز ققققق'])->assertOk();
        $this->assertSame([], $r->json('links'));
        $this->assertStringContainsString('لم أجد', $r->json('text'));
        // بلا جواب يرد المساعد بمواضيع يختار منها (طلب حسن 28/12)، والضغط على موضوع يجد شرحه
        $this->assertContains('نقطة البيع', $r->json('choices'));
        $this->assertContains('الفواتير والمرتجعات', $r->json('choices'));
        $this->assertContains('نقطة البيع', array_column($this->postJson(route('me.help.ask'), ['q' => 'نقطة البيع'])->assertOk()->json('links'), 'title'));
        // حرف واحد لا يُرفض بخطأ: ترحيب وخيارات وزر الفريق، ولا يُسجَّل بحثًا
        $searches = \App\Models\HelpSearch::count();
        $r = $this->postJson(route('me.help.ask'), ['q' => 'ا'])->assertOk()->assertJsonPath('escalate', true);
        $this->assertStringContainsString('كيف أساعدك', $r->json('text'));
        $this->assertNotEmpty($r->json('choices'));
        $this->assertSame($searches, \App\Models\HelpSearch::count());
        $this->postJson(route('me.help.ask'), ['q' => ''])->assertStatus(422);

        // مراجعة TAS-3767: صيغ الكلمة الواحدة تتطابق (صنفًا/الأصناف، مرتجعًا/المرتجعات)، وشرح الشاشة له رابطها
        $r = $this->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟'])->assertOk();
        $this->assertSame('الفواتير والمرتجعات', $r->json('links.0.title'));
        $this->assertSame(route('invoices.index'), $r->json('links.0.url'));
        $r = $this->postJson(route('me.help.ask'), ['q' => 'كيف أضيف صنفًا جديدًا؟'])->assertOk();
        $this->assertSame('الأصناف والأسعار', $r->json('links.0.title'));
        $this->assertSame(route('products'), $r->json('links.0.url'));
    }

    public function test_news_from_the_admin_with_image_tag_link_and_read_state_per_user(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin, 'platform')->get(route('admin.help.news.index'))->assertOk()->assertSee('لا أخبار بعد');
        $this->actingAs($this->admin, 'platform')->post(route('admin.help.news.store'), [
            'title' => 'الدفع من رصيد الخدمات', 'title_en' => 'Pay from the services balance', 'body' => 'ادفع اشتراكك وشحناتك من رصيد واحد.',
            'tag' => 'feature', 'link_url' => 'https://lfeen.com/help', 'is_published' => 1, 'image' => UploadedFile::fake()->image('n.png', 800, 400),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.help.news.store'), ['title' => 'مسودة لم تنشر', 'body' => 'نص', 'tag' => 'update'])->assertSessionHasNoErrors();
        $this->post(route('admin.help.news.store'), ['title' => 'خبر الفعالية القادمة', 'body' => 'نص', 'tag' => 'event', 'is_published' => 1, 'published_at' => now()->addDays(2)->format('Y-m-d\TH:i')]);
        $this->post(route('admin.help.news.store'), ['title' => 'رابط غير آمن', 'body' => 'نص', 'tag' => 'feature', 'link_url' => 'javascript:alert(1)'])->assertSessionHasErrors('link_url');
        $news = PlatformNews::where('title', 'الدفع من رصيد الخدمات')->firstOrFail();
        Storage::disk('local')->assertExists($news->image_path);

        $this->assertSame(1, SupportBox::counts($this->owner)['news']);
        $this->actingAs($this->owner)->get(route('me.help'))->assertOk()
            ->assertSee('الدفع من رصيد الخدمات')->assertSee('ميزة جديدة')->assertSee('https://lfeen.com/help', false)
            ->assertSee(route('me.help.news.image', $news->id), false)->assertDontSee('مسودة لم تنشر')->assertDontSee('خبر الفعالية القادمة');
        $this->get(route('me.help.news.image', $news->id))->assertOk();
        $draft = PlatformNews::where('title', 'مسودة لم تنشر')->first();
        $this->get(route('me.help.news.image', $draft->id))->assertNotFound();

        $this->post(route('me.help.news.read'))->assertOk()->assertJsonPath('counts.news', 0);
        $this->post(route('me.help.news.read'))->assertOk();
        $this->assertSame(1, $news->reads()->count());
        // مستخدم آخر في المنشأة لم يقرأه بعد
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->assertSame(1, SupportBox::counts($cashier)['news']);

        app()->setLocale('en');
        $this->assertSame('Pay from the services balance', $news->label());
        app()->setLocale('ar');

        $this->actingAs($this->admin, 'platform')->get(route('admin.help.news.index'))->assertOk()->assertSee('الدفع من رصيد الخدمات')->assertSee('مسودة')->assertSee('مجدول');
        $this->put(route('admin.help.news.update', $news->id), ['title' => 'الدفع من الرصيد', 'body' => 'نص', 'tag' => 'improvement', 'is_published' => 1, 'remove_image' => 1])->assertSessionHasNoErrors();
        $this->assertNull($news->refresh()->image_path);
        $this->assertSame('improvement', $news->tag);
        $this->delete(route('admin.help.news.destroy', $news->id))->assertRedirect();
        $this->assertModelMissing($news);
    }

    public function test_tickets_get_a_response_deadline_that_admins_can_change_and_filter(): void
    {
        $this->actingAs($this->owner)->post(route('support.store'), ['subject' => 'الفاتورة لا تصل إلى زاتكا', 'category' => 'zatca', 'priority' => 'urgent', 'body' => 'منذ الصباح'])->assertRedirect();
        $t = Conversation::where('subject', 'الفاتورة لا تصل إلى زاتكا')->firstOrFail();
        $this->assertSame('ticket', $t->kind);
        $this->assertEqualsWithDelta(now()->addHours(4)->timestamp, $t->due_at->timestamp, 60);
        $this->actingAs($this->owner)->get(route('me.help'))->assertSee('الفاتورة لا تصل إلى زاتكا')->assertSee('data-box-ticket', false);

        $t->forceFill(['due_at' => now()->subHour()])->save();
        $this->assertTrue($t->overdue());
        $this->actingAs($this->admin, 'platform')->get(route('admin.support.index', ['overdue' => 1]))->assertOk()->assertSee('الفاتورة لا تصل إلى زاتكا')->assertSee('data-overdue', false);
        $this->get(route('admin.support.index', ['kind' => 'chat']))->assertOk()->assertDontSee('الفاتورة لا تصل إلى زاتكا');
        $this->get(route('admin.support.show', $t))->assertOk()->assertSee('مهلة الرد')->assertSee('تجاوزت المهلة');

        $this->put(route('admin.support.update', $t), ['status' => 'open', 'priority' => 'low', 'category' => 'zatca'])->assertRedirect();
        $this->assertEqualsWithDelta(now()->addHours(72)->timestamp, $t->refresh()->due_at->timestamp, 60);
        $this->put(route('admin.support.update', $t), ['status' => 'open', 'priority' => 'low', 'category' => 'zatca', 'due_at' => '2030-01-02T10:00'])->assertRedirect();
        $this->assertSame('2030-01-02 07:00', $t->refresh()->due_at->utc()->format('Y-m-d H:i'));
        // رد المنصة يوقف «تجاوزت المهلة» لأن الدور على التاجر
        $t->forceFill(['due_at' => now()->subHour()])->save();
        $this->post(route('admin.support.reply', $t), ['body' => 'نراجعها الآن.']);
        $this->assertFalse($t->refresh()->overdue());
    }

    public function test_english_interface(): void
    {
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'en']])->save();
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('Messages')->assertSee('News')->assertSee('Tickets');
        $this->get(route('me.help'))->assertOk()->assertSee('LFEEN assistant')->assertSee('LFEEN support')->assertDontSee('جاهزون لمساعدتك.');

        // السؤال الإنجليزي بكلماته العامة (make وfor وwhere وmy) وصيغة الجمع يجد الشاشة نفسها التي يجدها العربي
        $r = $this->postJson(route('me.help.ask'), ['q' => 'How do I make a return for an invoice?'])->assertOk();
        $this->assertSame('Invoices & returns', $r->json('links.0.title'));
        $this->assertSame(route('invoices.index'), $r->json('links.0.url'));
        $this->assertContains('Invoices & returns', array_column($this->postJson(route('me.help.ask'), ['q' => 'Where are my invoices?'])->json('links'), 'title'));
        $this->assertSame('Items and prices', $this->postJson(route('me.help.ask'), ['q' => 'How can I add new items?'])->json('links.0.title'));
        $this->assertSame('Shifts', $this->postJson(route('me.help.ask'), ['q' => 'How do I close my shift?'])->json('links.0.title'));

        // كلمات التاجر غير الواردة في العنوان (employee، purchase order) تجد الشاشة، وما طابق بنصه فقط لا يُعرض بعد ما طابق بعنوانه
        $urls = fn ($q) => array_column($this->postJson(route('me.help.ask'), ['q' => $q])->assertOk()->json('links'), 'url');
        $this->assertContains(route('users.index'), $urls('How do I add an employee?'));
        $this->assertSame([route('customers')], $urls('How do I add a customer?'));
        $this->assertSame(route('purchases.index'), $urls('How do I create a purchase order?')[0]);
    }

    public function test_shift_questions_and_hindi_or_bengali_questions_find_their_screen(): void
    {
        // «أفتح» تطابق «فتح الوردية»، والوردية لها شرح وصفحتها
        $r = $this->actingAs($this->owner)->postJson(route('me.help.ask'), ['q' => 'كيف أفتح وردية جديدة؟'])->assertOk();
        $this->assertSame('الورديات', $r->json('links.0.title'));
        $this->assertSame(route('sessions.index'), $r->json('links.0.url'));
        // جموع التكسير والتاء المربوطة وأفعال المتكلم: كل سؤال يجد شاشته
        foreach (['كيف أربط الطابعة؟' => 'printers.index', 'كيف أطبع الفاتورة؟' => 'printers.index', 'كيف أحوّل مخزونًا بين الفروع؟' => 'transfers.index',
            'أين تقرير المبيعات اليومي؟' => 'reports.index', 'كيف أعمل عرضًا ترويجيًا؟' => 'promotions.index', 'كيف أضيف عميلًا؟' => 'customers'] as $q => $route) {
            $this->assertContains(route($route), array_column($this->postJson(route('me.help.ask'), ['q' => $q])->assertOk()->json('links'), 'url'), $q);
        }

        // الهندية والبنغالية: كلمات الموضوع تُترجم فتجد الشاشة نفسها، والأدوات والأفعال لا تُشترط
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'hi']])->save();
        $r = $this->postJson(route('me.help.ask'), ['q' => 'मैं बिल का रिटर्न कैसे करूँ?'])->assertOk();
        $this->assertSame(route('invoices.index'), $r->json('links.0.url'));
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'bn']])->save();
        $r = $this->postJson(route('me.help.ask'), ['q' => 'শিফট কীভাবে বন্ধ করব?'])->assertOk();
        $this->assertSame(route('sessions.index'), $r->json('links.0.url'));
        $this->assertContains(route('printers.index'), array_column($this->postJson(route('me.help.ask'), ['q' => 'প্রিন্টার কীভাবে যুক্ত করব?'])->json('links'), 'url'));
    }
}
