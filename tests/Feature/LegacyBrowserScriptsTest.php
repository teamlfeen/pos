<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Support\LegacyScripts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** TAS-3483: الصفحات تعمل على محرك ويب قديم (حتى Chrome 69) دون أن يتغير شيء للمتصفح الحديث */
class LegacyBrowserScriptsTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'Mozilla/5.0 (Linux; Android 9; V10 POS) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/69.0.3497.100 Mobile Safari/537.36';

    private const MODERN = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        // الكاش فقط: ملف .gitignore في المجلد متتبَّع في المستودع
        File::delete(File::glob(storage_path('framework/legacy-js/*.js')));
    }

    public function test_only_engines_older_than_the_modern_build_target_are_lowered(): void
    {
        foreach ([self::OLD => true, self::MODERN => false,
            'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/97.0.4692.98 Mobile Safari/537.36' => true,
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:102.0) Gecko/20100101 Firefox/102.0' => true,
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0' => false,
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.6 Safari/605.1.15' => true,
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Safari/605.1.15' => false,
            'Mozilla/5.0 (iPhone; CPU iPhone OS 15_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/120.0 Mobile/15E148 Safari/604.1' => true,
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Mobile/15E148 Safari/604.1' => false,
            'curl/8.4.0' => false, '' => false] as $ua => $old) {
            $this->assertSame($old, LegacyScripts::needed($ua), $ua);
        }
    }

    public function test_inline_scripts_and_event_handlers_are_lowered_with_polyfills_for_an_old_engine_only(): void
    {
        $this->requireTools();
        $html = '<html><head><script type="application/json" id="d">{"a":1}</script></head><body>'
            .'<script>const v = window.cfg?.name ?? "x"; let n; n ||= 1;</script><script src="/a.js"></script>'
            .'<button onclick="this.closest(&quot;form&quot;)?.submit(); return false">'
            .'<a onclick="go(a ?? \'b\')">x</a><i onclick="plain()">y</i></body></html>';
        $out = app(LegacyScripts::class)->lower($html);

        $this->assertStringNotContainsString('?.', $out);
        $this->assertStringNotContainsString('??', $out);
        $this->assertStringContainsString('<script type="application/json" id="d">{"a":1}</script>', $out);
        $this->assertStringContainsString('<script src="/a.js"></script>', $out);
        $this->assertStringContainsString('onclick="plain()"', $out);
        $this->assertStringContainsString('closest(&quot;form&quot;)', $out);
        $this->assertStringStartsWith('<html><head><script>/* بدائل', $out);
        $this->assertNoModernSyntax($out);

        // الكاش: المرة الثانية بالناتج نفسه
        $this->assertSame($out, app(LegacyScripts::class)->lower($html));

        // نص لا يُحلَّل يبقى كما هو ولا يكسر بقية الصفحة
        $broken = app(LegacyScripts::class)->lower('<head></head><script>let a = ;</script><script>x?.y</script><b onclick="f(?.)">'.'<b onclick="a?.b()">');
        $this->assertStringContainsString('<script>let a = ;</script>', $broken);
        $this->assertStringContainsString('onclick="f(?.)"', $broken);
        $this->assertStringNotContainsString('a?.b()', $broken);
        $this->assertStringNotContainsString('x?.y', $broken);
    }

    public function test_the_main_pages_run_on_chrome_69_and_stay_untouched_for_modern_browsers(): void
    {
        $this->requireTools();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);

        $login = $this->withHeader('User-Agent', self::MODERN)->get('/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('/* بدائل الدوال', $login);

        $this->assertNoModernSyntax($this->page('/login'), 'login');
        $this->assertNoModernSyntax($this->page(route('screens.code')), 'cs');

        $retail = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($retail);
        $this->assertNoModernSyntax($this->page(route('pos')), 'pos');
        $this->assertNoModernSyntax($this->page(route('dashboard')), 'dashboard');
        auth()->logout();

        $this->signupStore([
            'store_name' => 'مطعم المحرك القديم', 'owner_name' => 'سالم', 'email' => 'old@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        $owner = User::where('email', 'old@food.test')->firstOrFail();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $owner->establishment_id))->firstOrFail();
        app(RegisterSessionService::class)->open($register, 0, $owner);
        $this->actingAs($owner);
        $this->assertNoModernSyntax($this->page(route('pos')), 'restaurant pos');
        $this->assertNoModernSyntax($this->page(route('kitchen.index')), 'kitchen');
    }

    public function test_without_esbuild_the_page_is_served_as_is_with_polyfills(): void
    {
        config(['app.esbuild' => 'none']);
        $out = app(LegacyScripts::class)->lower('<head></head><script>a?.b</script>');
        $this->assertStringContainsString('<script>a?.b</script>', $out);
        $this->assertStringContainsString('/* بدائل الدوال', $out);
    }

    public function test_the_polyfills_are_es5_and_every_late_api_used_by_the_pages_has_one(): void
    {
        $polyfills = LegacyScripts::polyfills();
        $this->assertStringNotContainsString('=>', $polyfills);
        $this->assertDoesNotMatchRegularExpression('/\b(let|const|class)\s/', $polyfills);

        // دوال أحدث من Chrome 69: كل ما يُستعمل منها في الصفحات أو الحزم له بديل
        $late = ['.at(' => "'at'", 'replaceAll(' => "'replaceAll'", 'structuredClone' => "'structuredClone'", 'Object.hasOwn' => "'hasOwn'",
            'fromEntries' => "'fromEntries'", 'allSettled' => "'allSettled'", 'matchAll(' => "'matchAll'", 'replaceChildren' => "'replaceChildren'",
            'findLast' => "'findLast'", 'queueMicrotask' => "'queueMicrotask'", 'randomUUID' => "'randomUUID'", 'AbortSignal.timeout' => "'timeout'",
            'globalThis' => 'globalThis', 'toSorted' => "'toSorted'", 'toReversed' => "'toReversed'", 'Promise.any' => "'any'",
            'Object.groupBy' => "'groupBy'", 'Array.fromAsync' => "'fromAsync'", 'Promise.withResolvers' => "'withResolvers'", 'requestSubmit' => "'requestSubmit'"];
        $files = array_merge(File::allFiles(resource_path('views')), File::allFiles(resource_path('js')));
        foreach ($files as $file) {
            if (str_contains($file->getPathname(), '/legacy/')) {
                continue;
            }
            $code = $file->getContents();
            foreach ($late as $api => $mark) {
                if (str_contains($code, $api)) {
                    $this->assertStringContainsString($mark, $polyfills, "$api في {$file->getRelativePathname()} بلا بديل في resources/js/legacy/polyfills.js");
                }
            }
        }
    }

    private function page(string $url): string
    {
        return $this->withHeader('User-Agent', self::OLD)->get($url)->assertOk()->getContent();
    }

    private function requireTools(): void
    {
        if (LegacyScripts::binary() === null || ! is_file(base_path('node_modules/acorn/package.json'))) {
            $this->markTestSkipped('esbuild وacorn غير مثبتين (npm ci)');
        }
    }

    /** كل سكربت ينفّذه المتصفح وكل سمة حدث في الصفحة يقبلها Chrome 69 (resources/js/legacy/es-check.js) */
    private function assertNoModernSyntax(string $html, string $page = 'html'): void
    {
        $items = [];
        preg_match_all('#<script\b([^>]*)>(.*?)</script\s*>#is', $html, $scripts, PREG_SET_ORDER);
        foreach ($scripts as $i => [, $attrs, $code]) {
            if (! preg_match('/\bsrc\s*=|type\s*=\s*["\']?application\/(ld\+)?json/i', $attrs) && trim($code) !== '') {
                $items[] = ['name' => "$page script $i", 'code' => $code, 'module' => (bool) preg_match('/type\s*=\s*["\']?module/i', $attrs)];
            }
        }
        $rest = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $html);
        preg_match_all('#\son[a-z]+\s*=\s*(["\'])(.*?)\1#is', (string) $rest, $handlers, PREG_SET_ORDER);
        foreach ($handlers as $i => [, , $code]) {
            $items[] = ['name' => "$page handler $i", 'code' => html_entity_decode($code, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'handler' => true];
        }
        $this->assertNotEmpty($items);
        $p = new Process(['node', resource_path('js/legacy/es-check.js')]);
        $p->setInput(json_encode($items))->mustRun();
        $errors = json_decode($p->getOutput(), true);
        $this->assertSame([], $errors, "$page: صيغة لا يفهمها Chrome 69");
    }
}
