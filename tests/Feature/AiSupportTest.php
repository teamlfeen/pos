<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Employee;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\BranchChannels;
use App\Support\AiModels;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** مساعد لفين الذكي في صندوق الدعم بنماذج المنصة (TAS-4069): الإعداد في /admin/ai-models، والمحادثة، والاحتياطي، والحد اليومي، والتحويل إلى الفريق */
class AiSupportTest extends TestCase
{
    use RefreshDatabase;

    private const CLAUDE = 'https://api.anthropic.com/v1/messages';

    private const OPENAI = 'https://api.openai.com/v1/chat/completions';

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    private function configure(array $extra = []): void
    {
        AiModels::save(array_replace_recursive([
            'on' => true, 'primary' => 'anthropic', 'fallback' => 'openai', 'daily_limit' => 50,
            'providers' => [
                'anthropic' => ['key' => 'sk-ant-test-0000000000000000', 'model' => 'claude-sonnet-5-5', 'price_in' => 3, 'price_out' => 15],
                'openai' => ['key' => 'sk-openai-test-000000000000000'],
            ],
        ], $extra));
    }

    private static function claude(string $text, int $in = 1200, int $out = 80): array
    {
        // جزء من الإدخال يأتي من التخزين المؤقت، فيُجمع مع input_tokens
        return ['content' => [['type' => 'text', 'text' => $text]], 'usage' => ['input_tokens' => $in - intdiv($in, 2), 'cache_read_input_tokens' => intdiv($in, 2), 'output_tokens' => $out]];
    }

    public function test_admin_saves_encrypted_keys_and_tests_a_provider(): void
    {
        $admin = $this->actingAs($this->admin, 'platform');
        $admin->get(route('admin.settings'))->assertOk()->assertSee(route('admin.ai-models.edit'), false);
        $admin->get(route('admin.ai-models.edit'))->assertOk()->assertSee('Claude (Anthropic)')->assertSee('ChatGPT (OpenAI)')->assertSee('Gemini (Google)')
            ->assertSee('data-ai-models="off"', false);

        // التشغيل يحتاج مزودًا أساسيًا له مفتاح
        $admin->put(route('admin.ai-models.update'), ['on' => 1, 'primary' => 'anthropic', 'daily_limit' => 40])->assertSessionHasErrors('primary');

        $admin->put(route('admin.ai-models.update'), ['on' => 1, 'primary' => 'anthropic', 'fallback' => 'gemini', 'daily_limit' => 40, 'providers' => [
            'anthropic' => ['key' => 'sk-ant-api03-secret-key-1234567890', 'model' => 'claude-sonnet-5-5', 'price_in' => '3', 'price_out' => '15'],
            'gemini' => ['key' => 'AIzaSyD-gemini-secret-key-123456'],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('admin.ai-models.edit'));

        $raw = (string) \Illuminate\Support\Facades\DB::table('platform_settings')->where('key', 'ai_models')->value('value');
        $this->assertStringNotContainsString('sk-ant-api03-secret-key-1234567890', $raw);
        $this->assertSame('sk-ant-api03-secret-key-1234567890', AiModels::key('anthropic'));
        $this->assertSame(['anthropic', 'gemini'], AiModels::order());
        $this->assertTrue(AiModels::enabled());
        $this->assertSame(40, AiModels::dailyLimit());

        // المفتاح الفارغ يبقي المحفوظ، ولا يظهر في الصفحة
        $admin->put(route('admin.ai-models.update'), ['on' => 1, 'primary' => 'anthropic', 'daily_limit' => 40, 'providers' => ['anthropic' => ['key' => '', 'model' => 'claude-haiku-5-5']]])->assertSessionHasNoErrors();
        $this->assertSame('sk-ant-api03-secret-key-1234567890', AiModels::key('anthropic'));
        $this->assertSame('claude-haiku-5-5', AiModels::model('anthropic'));
        $admin->get(route('admin.ai-models.edit'))->assertOk()->assertDontSee('sk-ant-api03-secret-key-1234567890')->assertSee('data-ai-models="on"', false);

        Http::fake([self::CLAUDE => Http::response(self::claude('OK', 10, 1))]);
        $admin->post(route('admin.ai-models.test'), ['provider' => 'anthropic'])->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn (Request $r) => $r->url() === self::CLAUDE && $r->hasHeader('x-api-key', 'sk-ant-api03-secret-key-1234567890')
            && $r->hasHeader('anthropic-version', '2023-06-01') && $r['model'] === 'claude-haiku-5-5');
        $this->assertTrue(AiModels::settings()['check']['anthropic']['ok']);

        // مفتاح يرفضه المزود: النتيجة «فشل» برسالته
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);
        $admin->post(route('admin.ai-models.test'), ['provider' => 'gemini'])->assertSessionHas('error');
        $this->assertFalse(AiModels::settings()['check']['gemini']['ok']);
        $this->assertStringContainsString('API key not valid', AiModels::settings()['check']['gemini']['note']);

        // حذف المفتاح
        $admin->put(route('admin.ai-models.update'), ['on' => 1, 'primary' => 'anthropic', 'daily_limit' => 40, 'remove' => ['gemini']])->assertSessionHasNoErrors();
        $this->assertNull(AiModels::key('gemini'));
    }

    public function test_the_assistant_answers_with_the_model_cites_help_and_logs_usage(): void
    {
        $this->configure();
        Http::fake([self::CLAUDE => Http::response(self::claude("من شاشة **الفواتير** افتح الفاتورة ثم «مرتجع» [1].\n\nإن احتجت شيئًا آخر فأنا هنا."))]);

        $this->actingAs($this->owner)->get(route('me.help', ['screen' => 'products']))->assertOk()->assertSee('محادثة ذكية تجيبك فورًا');
        $history = [['role' => 'user', 'text' => 'مرحبا'], ['role' => 'assistant', 'text' => 'أهلًا، كيف أساعدك؟']];
        $r = $this->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟', 'history' => $history])->assertOk()
            ->assertJsonPath('ai', true)->assertJsonPath('handoff', false)->assertJsonPath('escalate', true);
        $this->assertSame("من شاشة الفواتير افتح الفاتورة ثم «مرتجع».\n\nإن احتجت شيئًا آخر فأنا هنا.", $r->json('text'));
        $this->assertCount(1, $r->json('links'));
        $this->assertArrayNotHasKey('body', $r->json('links.0'));

        Http::assertSent(function (Request $req) {
            $msgs = $req['messages'];

            return str_contains($req['system'], $this->owner->establishment->name) && str_contains($req['system'], '[1] ')
                && str_contains($req['system'], 'Modern Standard Arabic') && count($msgs) === 3
                && $msgs[0] === ['role' => 'user', 'content' => 'مرحبا'] && $msgs[2] === ['role' => 'user', 'content' => 'كيف أعمل مرتجعًا؟'];
        });
        $u = AiUsage::sole();
        $this->assertSame([$this->owner->establishment_id, 'anthropic', 'claude-sonnet-5-5', 1200, 80], [$u->establishment_id, $u->provider, $u->model, $u->input_tokens, $u->output_tokens]);
        $this->assertEqualsWithDelta(0.0048, $u->cost, 0.000001); // 1200×3 + 80×15 لكل مليون
        $this->actingAs($this->admin, 'platform')->get(route('admin.ai-models.edit'))->assertOk()
            ->assertSee('data-ai-top', false)->assertSee($this->owner->establishment->name)->assertSee('1,200')->assertSee('Claude (Anthropic) ← ChatGPT (OpenAI)');
        $this->actingAs($this->owner);

        // الإنجليزية: يجيب بها
        $this->post(route('locale'), ['locale' => 'en']);
        $this->postJson(route('me.help.ask'), ['q' => 'refund'])->assertOk();
        Http::assertSent(fn (Request $req) => str_contains($req['system'], 'Answer in English'));
    }

    public function test_fallback_provider_handoff_marker_and_transfer_to_the_team(): void
    {
        $this->configure();
        Http::fake([
            self::CLAUDE => Http::response(['error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 529),
            self::OPENAI => Http::response(['choices' => [['message' => ['content' => 'تغيير اسم المنشأة يحتاج فريق الدعم، وسيكمل معك الآن. [[HANDOFF]]']]], 'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 40]]),
        ]);
        $this->actingAs($this->owner);
        $r = $this->postJson(route('me.help.ask'), ['q' => 'اريد تحديث اسم الشركة'])->assertOk()->assertJsonPath('ai', true)->assertJsonPath('handoff', true);
        $this->assertSame('تغيير اسم المنشأة يحتاج فريق الدعم، وسيكمل معك الآن.', $r->json('text'));
        Http::assertSent(fn (Request $req) => $req->url() === self::OPENAI && $req['messages'][0]['role'] === 'system' && $req->hasHeader('Authorization', 'Bearer sk-openai-test-000000000000000'));
        $this->assertSame('openai', AiUsage::sole()->provider);

        // التحويل: المحادثة كلها تصل إلى الفريق في محادثة دعم لفين
        $history = [['role' => 'user', 'text' => 'اريد تحديث اسم الشركة'], ['role' => 'assistant', 'text' => $r->json('text')]];
        $res = $this->postJson(route('me.help.handoff'), ['history' => $history])->assertOk();
        $c = Conversation::where('establishment_id', $this->owner->establishment_id)->where('kind', 'chat')->sole();
        $body = $c->messages()->sole()->body;
        $this->assertStringContainsString('محوَّل من مساعد لفين', $body);
        $this->assertStringContainsString('اريد تحديث اسم الشركة', $body);
        $this->assertStringContainsString('المساعد: تغيير اسم المنشأة', $body);
        $this->assertSame($body, $res->json('messages.0.body'));
        $this->actingAs($this->admin, 'platform')->get(route('admin.support.show', $c))->assertOk()->assertSee('محوَّل من مساعد لفين');

        $this->actingAs($this->owner)->postJson(route('me.help.handoff'), ['history' => [['role' => 'robot', 'text' => 'x']]])->assertUnprocessable();
    }

    public function test_daily_limit_failures_and_switched_off_fall_back_to_the_help_search(): void
    {
        $this->configure(['daily_limit' => 1]);
        $down = false;
        Http::fake(function () use (&$down) {
            return $down ? Http::response('down', 503) : Http::response(self::claude('جواب [1]'));
        });
        $this->actingAs($this->owner);
        $this->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟'])->assertJsonPath('ai', true);
        // انتهى حد اليوم للمنشأة: البحث كما كان بلا طلب جديد للمزود
        $this->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟'])->assertOk()->assertJsonMissingPath('ai')->assertJsonPath('text', 'هذا أقرب ما وجدته في مركز المساعدة:');
        Http::assertSentCount(1);

        // المزودان معطلان: البحث بلا خطأ ظاهر
        AiUsage::query()->delete();
        $down = true;
        $this->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟'])->assertOk()->assertJsonMissingPath('ai');
        $this->assertSame(0, AiUsage::count());
        Http::assertSentCount(3); // الأساسي ثم الاحتياطي
        // والمزودان معطلان بلا شرح يطابق: رد آلي بمواضيع يختار منها التاجر وزر الفريق، لا «تعذّر»
        $r = $this->postJson(route('me.help.ask'), ['q' => 'زززز ققققق'])->assertOk()->assertJsonMissingPath('ai')->assertJsonPath('escalate', true);
        $this->assertContains('الأصناف والأسعار', $r->json('choices'));
        Http::assertSentCount(5);
        // التحية يُرد عليها بتحية والمواضيع فورًا، بلا «لم أجد شرحًا» وبلا طلب للمزود
        foreach (['هلا', 'اخبارك؟', 'السلام عليكم', 'شكرًا', 'नमस्ते', 'হ্যালো', 'আসসালামু আলাইকুম', 'Hello, thanks'] as $hi) {
            $r = $this->postJson(route('me.help.ask'), ['q' => $hi])->assertOk()->assertJsonPath('text', 'أهلًا بك! أنا مساعد لفين. اختر موضوعًا مما يلي، أو اكتب سؤالك، أو تحدّث مع فريق الدعم:');
            $this->assertContains('الأصناف والأسعار', $r->json('choices'));
        }
        Http::assertSentCount(5);

        // الإيقاف من اللوحة: لا طلب للمزود، والصندوق بنصه القديم
        $this->configure(['on' => false]);
        $this->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟'])->assertOk()->assertJsonMissingPath('ai');
        Http::assertSentCount(5);
        $this->get(route('me.help', ['screen' => 'products']))->assertOk()->assertSee('إجابة فورية من الشرح والمقالات');
    }

    public function test_a_business_without_a_shop_is_never_sent_to_the_point_of_sale(): void
    {
        $this->configure();
        Http::fake([self::CLAUDE => Http::response(self::claude('من «الطلبات» تتابع طلبات متجرك.'))]);
        $q = 'كيف أسجّل أول عملية بيع في نقطة البيع؟';

        // المحل: مقالة نقطة البيع مرجع، ولا قاعدة تمنعها
        $this->actingAs($this->owner)->postJson(route('me.help.ask'), ['q' => $q])->assertOk();
        Http::assertSent(fn (Request $req) => str_contains($req['system'], 'Your first sale at the POS') || str_contains($req['system'], 'أول عملية بيع في نقطة البيع'));
        Http::assertNotSent(fn (Request $req) => str_contains($req['system'], 'does not sell from a physical shop'));

        // متجر إلكتروني ومنيو بلا محل: لا مقالة لنقطة البيع، والقنوات والقاعدة في التعليمات
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['store', 'menu']), 'site_type' => 'cloud']);
        BranchChannels::forget();
        Http::fake([self::CLAUDE => Http::response(self::claude('من «الطلبات» تتابع طلبات متجرك.'))]);
        $this->actingAs($this->owner->fresh())->postJson(route('me.help.ask'), ['q' => $q])->assertOk()->assertJsonPath('ai', true);
        Http::assertSent(fn (Request $req) => str_contains($req['system'], 'Sales channels: online store («المتجر الإلكتروني»), digital menu («المنيو الإلكتروني»).')
            && str_contains($req['system'], 'does not sell from a physical shop') && ! str_contains($req['system'], 'أول عملية بيع في نقطة البيع'));

        // والبحث بلا ذكاء لا يقترحها أيضًا
        AiModels::save(['on' => false]);
        $titles = collect($this->postJson(route('me.help.ask'), ['q' => $q])->assertOk()->json('links'))->pluck('title');
        $this->assertNotContains('أول عملية بيع في نقطة البيع', $titles);
    }

    public function test_long_questions_reach_the_model_with_their_screen_and_an_english_question_gets_english(): void
    {
        $this->configure();
        // النموذج لم يُشر إلى مرجع: يبقى للتاجر رابط أقرب شاشة
        Http::fake([self::CLAUDE => Http::response(self::claude('افتح الشاشة واتبع الخطوات.'))]);
        $ask = fn (string $q) => $this->actingAs($this->owner)->postJson(route('me.help.ask'), ['q' => $q])->assertOk()->assertJsonPath('ai', true);
        $sent = fn (string $needle) => Http::assertSent(fn (Request $r) => str_contains($r['system'], $needle));

        $r = $ask('أين أجد تقرير المبيعات اليومي حسب الكاشير؟');
        $sent('] التقارير ('.route('reports.index').')');
        $this->assertSame([route('reports.index')], array_column($r->json('links'), 'url'));
        $sent('Answer in clear Modern Standard Arabic');
        $sent('Never guess the merchant\'s gender');

        $ask('كيف أضيف موظف كاشير جديد وأعطيه صلاحية نقطة البيع فقط؟');
        $sent('] المستخدمون والصلاحيات ('.route('users.index').')');

        // سؤال إنجليزي في الواجهة العربية: الجواب بالإنجليزية، وشرح الأصناف يصل مع أن الواجهة الإنجليزية تسميها Items
        $ask('How do I add a new product with a barcode?');
        $sent('] الأصناف والأسعار ('.route('products').')');
        $sent('Answer in English');

        // البحث الاحتياطي (بلا نموذج) يجد الجواب مع كلمات زائدة في السؤال
        $this->configure(['on' => false]);
        $r = $this->postJson(route('me.help.ask'), ['q' => 'QA اختبار التحويل 4069: كيف أعمل مرتجع لفاتورة بيع؟'])->assertOk();
        $this->assertNull($r->json('ai'));
        $this->assertContains(__('الفواتير والمرتجعات'), array_column($r->json('links'), 'title'));
    }

    public function test_the_answer_follows_the_interface_language_including_hindi_and_bengali(): void
    {
        $this->configure();
        Http::fake([self::CLAUDE => Http::response(self::claude('ok'))]);
        $ask = fn () => $this->actingAs($this->owner->fresh())->postJson(route('me.help.ask'), ['q' => 'كيف أعمل مرتجعًا؟'])->assertOk()->assertJsonPath('ai', true);

        $ask();
        Http::assertSent(fn (Request $r) => str_contains($r['system'], 'Answer in clear Modern Standard Arabic'));

        // موظف هندي اختار الهندية: الجواب بالهندية لا بالعربية
        Employee::create([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->owner->establishment->branches()->value('id'), 'user_id' => $this->owner->id,
            'code' => 'EMP-AI', 'name' => 'موظف هندي', 'nationality' => 'IN', 'hire_date' => '2026-01-01', 'basic_salary' => 3000,
            'housing_allowance' => 0, 'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '17:00', 'weekly_off' => [5],
        ]);
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'hi']])->save();
        $ask();
        Http::assertSent(fn (Request $r) => str_contains($r['system'], 'Answer in simple Hindi'));

        $this->owner->employee()->update(['nationality' => 'BD']);
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'bn']])->save();
        $ask();
        Http::assertSent(fn (Request $r) => str_contains($r['system'], 'Answer in simple Bengali'));

        // الرد الآلي ومواضيعه بلغة الواجهة أيضًا، لا بالإنجليزية الاحتياطية
        $bn = json_decode(file_get_contents(lang_path('bn.json')), true);
        $greet = $this->actingAs($this->owner->fresh())->postJson(route('me.help.ask'), ['q' => 'هلا'])->assertOk();
        $this->assertSame($bn['أهلًا بك! أنا مساعد لفين. اختر موضوعًا مما يلي، أو اكتب سؤالك، أو تحدّث مع فريق الدعم:'], $greet->json('text'));
        $this->assertContains($bn['الأصناف والأسعار'], $greet->json('choices'));
    }

    public function test_gemini_request_shape(): void
    {
        $this->configure(['primary' => 'gemini', 'fallback' => null, 'providers' => ['gemini' => ['key' => 'AIzaSyD-gemini-key-000000000000']]]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'من الإعدادات ← الأجهزة.']]]]], 'usageMetadata' => ['promptTokenCount' => 700, 'candidatesTokenCount' => 12]])]);
        $this->actingAs($this->owner)->postJson(route('me.help.ask'), ['q' => 'كيف أربط الطابعة', 'history' => [['role' => 'user', 'text' => 'مرحبا'], ['role' => 'assistant', 'text' => 'أهلًا']]])
            ->assertOk()->assertJsonPath('text', 'من الإعدادات ← الأجهزة.');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/models/gemini-2.5-flash:generateContent') && $r->hasHeader('x-goog-api-key', 'AIzaSyD-gemini-key-000000000000')
            && $r['contents'][1]['role'] === 'model' && $r['systemInstruction']['parts'][0]['text'] !== '');
        $this->assertSame(['gemini', 700, 12], [AiUsage::sole()->provider, AiUsage::sole()->input_tokens, AiUsage::sole()->output_tokens]);
    }

    public function test_claude_subscription_token_runs_through_the_claude_code_runner(): void
    {
        // توكن الاشتراك لا يُرسل إلى API، بل إلى مشغّل Claude Code (docker/claude-runner) مع المحادثة نصًّا واحدًا
        config(['services.claude_runner.url' => 'http://claude:8787', 'services.claude_runner.key' => 'runner-secret']);
        $token = 'sk-ant-oat01-subscription-token-1234567890';
        $this->configure(['primary' => 'anthropic', 'fallback' => null, 'providers' => ['anthropic' => ['key' => $token]]]);
        $this->assertTrue(AiModels::isClaudeToken($token));
        Http::fake(['http://claude:8787/llm' => Http::response(['text' => 'من المنتجات ← إضافة صنف.', 'in' => 800, 'out' => 20])]);
        $history = [['role' => 'user', 'text' => 'مرحبا'], ['role' => 'assistant', 'text' => 'أهلًا، كيف أساعدك؟']];
        $this->actingAs($this->owner)->postJson(route('me.help.ask'), ['q' => 'كيف أضيف صنفًا', 'history' => $history])->assertOk()->assertJsonPath('text', 'من المنتجات ← إضافة صنف.');
        Http::assertSent(fn (Request $r) => $r->url() === 'http://claude:8787/llm' && $r->hasHeader('X-Runner-Key', 'runner-secret') && $r['token'] === $token
            && $r['model'] === 'claude-sonnet-5-5' && $r['system'] !== '' && str_contains($r['prompt'], 'التاجر: مرحبا') && str_ends_with($r['prompt'], 'كيف أضيف صنفًا'));
        Http::assertNotSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.anthropic.com'));
        $this->assertSame([800, 20], [AiUsage::sole()->input_tokens, AiUsage::sole()->output_tokens]);
        $this->actingAs($this->admin, 'platform')->get(route('admin.ai-models.edit'))->assertOk()->assertSee('claude setup-token')->assertSee('في مشغّل الخادم')->assertDontSee($token);

    }

    public function test_a_subscription_token_without_a_runner_explains_the_cause(): void
    {
        config(['services.claude_runner.url' => null]);
        $this->configure(['primary' => 'anthropic', 'fallback' => null, 'providers' => ['anthropic' => ['key' => 'sk-ant-oat01-subscription-token-1234567890']]]);
        Http::fake();
        $this->actingAs($this->admin, 'platform')->post(route('admin.ai-models.test'), ['provider' => 'anthropic'])->assertSessionHas('error');
        $this->assertStringContainsString('CLAUDE_RUNNER_URL', AiModels::settings()['check']['anthropic']['note']);
        Http::assertNothingSent();
        $this->actingAs($this->admin, 'platform')->get(route('admin.ai-models.edit'))->assertSee('فلا يعمل إلا مفتاح API');
    }

    public function test_a_runner_error_shows_its_cause_in_the_last_check(): void
    {
        // أخطاء المشغّل المعروفة (توكن مرفوض، أو مشغول، أو مهلة) تُشرح في «آخر فحص»، وغيرها يظهر كما هو
        config(['services.claude_runner.url' => 'http://claude:8787', 'services.claude_runner.key' => 'runner-secret']);
        $this->configure(['primary' => 'anthropic', 'fallback' => null, 'providers' => ['anthropic' => ['key' => 'sk-ant-oat01-subscription-token-1234567890']]]);
        $cases = [
            [502, 'Failed to authenticate. API Error: 401 OAuth access token is invalid.', 'claude setup-token'],
            [502, 'Invalid API key · Please run /login', 'claude setup-token'],
            [429, 'busy', 'مشغول'],
            [502, 'timeout', 'خلال المهلة'],
            [502, 'spawn claude ENOENT', 'spawn claude ENOENT'],
        ];
        $seq = Http::sequence();
        foreach ($cases as [$status, $error]) {
            $seq->push(['error' => $error], $status);
        }
        Http::fake(['http://claude:8787/llm' => $seq]);
        foreach ($cases as [$status, $error, $note]) {
            $this->actingAs($this->admin, 'platform')->post(route('admin.ai-models.test'), ['provider' => 'anthropic'])->assertSessionHas('error');
            $this->assertStringContainsString($note, AiModels::settings()['check']['anthropic']['note'], $error);
        }
        // «آخر فحص» يُحفظ بالعربية ولو جرى الفحص من اللوحة الإنجليزية، ويُعرض بلغة من يفتحها
        $seq->push(['error' => 'Failed to authenticate. 401'], 502);
        $this->withSession(['locale' => 'en'])->actingAs($this->admin, 'platform')->post(route('admin.ai-models.test'), ['provider' => 'anthropic'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'Anthropic rejected the subscription token'));
        $this->assertStringStartsWith('Anthropic رفض توكن الاشتراك', AiModels::settings()['check']['anthropic']['note']);
        $this->withSession(['locale' => 'en'])->get(route('admin.ai-models.edit'))->assertOk()->assertSee('Anthropic rejected the subscription token')->assertDontSee('رفض توكن الاشتراك');
        $this->withSession(['locale' => 'ar'])->get(route('admin.ai-models.edit'))->assertOk()->assertSee('رفض توكن الاشتراك');
    }

    public function test_a_token_pasted_from_the_terminal_with_wrapped_spaces_is_saved_clean(): void
    {
        // claude setup-token يلتف على أسطر في الطرفية، فيُنسخ بمسافات وأسطر وحروف خفية
        $token = 'sk-ant-oat01-subscription-token-1234567890';
        $this->actingAs($this->admin, 'platform')->put(route('admin.ai-models.update'), ['on' => 1, 'primary' => 'anthropic', 'daily_limit' => 40, 'providers' => [
            'anthropic' => ['key' => "  sk-ant-oat01-subscription-\n    token-12345\u{200B}67890 \r\n"],
        ]])->assertSessionHasNoErrors();
        $this->assertSame($token, AiModels::key('anthropic'));
        // العنوان الذي قبل التوكن يُحذف، والنص بعده يُرفض برسالة واضحة
        $this->actingAs($this->admin, 'platform')->put(route('admin.ai-models.update'), ['daily_limit' => 40, 'providers' => ['anthropic' => ['key' => "Your OAuth token (valid for 1 year):\n\n{$token}"]]])->assertSessionHasNoErrors();
        $this->assertSame($token, AiModels::key('anthropic'));
        $this->actingAs($this->admin, 'platform')->put(route('admin.ai-models.update'), ['daily_limit' => 40, 'providers' => ['anthropic' => ['key' => "{$token}\n\nStore this token securely."]]])
            ->assertSessionHasErrors(['providers.anthropic.key' => __('في المفتاح رمز غير مقبول. انسخ المفتاح وحده كما ظهر، دون أي نص قبله أو بعده.')]);
        $this->actingAs($this->admin, 'platform')->put(route('admin.ai-models.update'), ['daily_limit' => 40, 'providers' => ['anthropic' => ['key' => 'sk-ant-oat01-bad/token+1234567890']]])
            ->assertSessionHasErrors('providers.anthropic.key');
    }
}
