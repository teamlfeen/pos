<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * نماذج الذكاء الاصطناعي باشتراك المنصة (TAS-4069): مفاتيح API لـ Claude وChatGPT وGemini تُضبط من /admin/ai-models،
 * والمساعد يسأل المزود الأساسي ثم الاحتياطي إن تعطل. الإعداد في platform_settings «ai_models»:
 * on، primary، fallback، daily_limit، وproviders.{مزود}.{key (enc:)، model، price_in، price_out (دولار لكل مليون رمز)}، وcheck.{مزود}.
 */
class AiModels
{
    public const KEY = 'ai_models';

    /** المزود => [الاسم، النموذج الافتراضي، رابط إنشاء المفتاح] */
    public const PROVIDERS = [
        'anthropic' => ['Claude (Anthropic)', 'claude-sonnet-5-5', 'https://console.anthropic.com/settings/keys'],
        'openai' => ['ChatGPT (OpenAI)', 'gpt-4.1-mini', 'https://platform.openai.com/api-keys'],
        'gemini' => ['Gemini (Google)', 'gemini-2.5-flash', 'https://aistudio.google.com/apikey'],
    ];

    public const DAILY_LIMIT = 60;

    public const TIMEOUT = 45;

    public static function settings(): array
    {
        return PlatformSetting::get(self::KEY);
    }

    public static function name(string $p): string
    {
        return self::PROVIDERS[$p][0] ?? $p;
    }

    public static function key(string $p): ?string
    {
        $v = self::settings()['providers'][$p]['key'] ?? null;

        return is_string($v) && str_starts_with($v, 'enc:') ? rescue(fn () => Crypt::decryptString(substr($v, 4)), null, false) : null;
    }

    /** توكن اشتراك Claude من «claude setup-token» (sk-ant-oat…) بدل مفتاح API */
    public static function isClaudeToken(?string $key): bool
    {
        return is_string($key) && str_starts_with($key, 'sk-ant-oat');
    }

    public static function model(string $p): string
    {
        return (string) (self::settings()['providers'][$p]['model'] ?? null ?: self::PROVIDERS[$p][1]);
    }

    public static function dailyLimit(): int
    {
        return (int) (self::settings()['daily_limit'] ?? self::DAILY_LIMIT);
    }

    /** المزودون بالترتيب (الأساسي ثم الاحتياطي) ممن لهم مفتاح */
    public static function order(): array
    {
        $s = self::settings();

        return array_values(array_filter(array_unique([$s['primary'] ?? null, $s['fallback'] ?? null]),
            fn ($p) => isset(self::PROVIDERS[$p]) && filled(self::key($p))));
    }

    public static function enabled(): bool
    {
        return (bool) (self::settings()['on'] ?? false) && self::order() !== [];
    }

    /** تكلفة الطلب بالدولار من سعر المزود المحفوظ (null إن لم يُحدَّد سعر) */
    public static function cost(string $p, int $in, int $out): ?float
    {
        $pr = self::settings()['providers'][$p] ?? [];
        if (! is_numeric($pr['price_in'] ?? null) && ! is_numeric($pr['price_out'] ?? null)) {
            return null;
        }

        return round(($in * (float) ($pr['price_in'] ?? 0) + $out * (float) ($pr['price_out'] ?? 0)) / 1_000_000, 6);
    }

    /**
     * يسأل المزودين بالترتيب حتى يجيب أحدهم.
     * $messages: [['role' => user|assistant, 'text' => …]] والأخيرة من المستخدم.
     *
     * @return array{text: string, provider: string, model: string, in: int, out: int, failed: array}
     */
    public static function chat(string $system, array $messages, int $maxTokens = 900, ?array $only = null): array
    {
        $failed = [];
        foreach ($only ?? self::order() as $p) {
            try {
                return self::call($p, $system, $messages, $maxTokens) + ['failed' => $failed];
            } catch (\Throwable $e) {
                report($e);
                $failed[$p] = mb_substr($e->getMessage(), 0, 200);
            }
        }
        throw new RuntimeException($failed ? implode(' | ', $failed) : 'no provider');
    }

    private static function call(string $p, string $system, array $messages, int $max): array
    {
        $key = self::key($p) ?? throw new RuntimeException('no key');
        $model = self::model($p);
        $http = Http::timeout(self::TIMEOUT)->acceptJson()->asJson();
        $turns = array_map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'text' => (string) $m['text']], $messages);

        [$r, $text, $in, $out] = match ($p) {
            'anthropic' => (function () use ($http, $key, $model, $system, $turns, $max) {
                // توكن اشتراك Claude (claude setup-token) يعمل عبر برنامج Claude Code في حاوية المشغّل، كوكيل Flow
                if (self::isClaudeToken($key)) {
                    return self::claudeCode($key, $model, $system, $turns);
                }
                $r = self::ok($http->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->post('https://api.anthropic.com/v1/messages', [
                    'model' => $model, 'max_tokens' => $max, 'system' => $system,
                    'messages' => array_map(fn ($m) => ['role' => $m['role'], 'content' => $m['text']], $turns),
                ]));

                return [$r, collect($r->json('content') ?? [])->where('type', 'text')->pluck('text')->implode(''), (int) $r->json('usage.input_tokens') + (int) $r->json('usage.cache_creation_input_tokens') + (int) $r->json('usage.cache_read_input_tokens'), (int) $r->json('usage.output_tokens')];
            })(),
            'openai' => (function () use ($http, $key, $model, $system, $turns, $max) {
                $r = self::ok($http->withToken($key)->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $model, 'max_completion_tokens' => $max,
                    'messages' => [['role' => 'system', 'content' => $system], ...array_map(fn ($m) => ['role' => $m['role'], 'content' => $m['text']], $turns)],
                ]));

                return [$r, (string) $r->json('choices.0.message.content'), (int) $r->json('usage.prompt_tokens'), (int) $r->json('usage.completion_tokens')];
            })(),
            'gemini' => (function () use ($http, $key, $model, $system, $turns, $max) {
                $r = self::ok($http->withHeaders(['x-goog-api-key' => $key])->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => array_map(fn ($m) => ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $m['text']]]], $turns),
                    'generationConfig' => ['maxOutputTokens' => $max],
                ]));

                return [$r, collect($r->json('candidates.0.content.parts') ?? [])->pluck('text')->implode(''), (int) $r->json('usageMetadata.promptTokenCount'), (int) $r->json('usageMetadata.candidatesTokenCount')];
            })(),
        };
        $text = trim((string) $text);
        if ($text === '') {
            throw new RuntimeException('empty reply');
        }

        return ['text' => $text, 'provider' => $p, 'model' => $model, 'in' => $in, 'out' => $out];
    }

    /** هل ضُبط مشغّل Claude Code (للاشتراك) */
    public static function runner(): bool
    {
        return filled(config('services.claude_runner.url')) && filled(config('services.claude_runner.key'));
    }

    /**
     * سؤال Claude Code في حاوية المشغّل (POST /llm): البرنامج يأخذ نصًّا واحدًا، فتُكتب المحادثة السابقة قبل السؤال الأخير.
     * التكلفة على الاشتراك، فلا سعر لكل طلب.
     */
    private static function claudeCode(string $token, string $model, string $system, array $turns): array
    {
        if (! self::runner()) {
            throw new RuntimeException(__('توكن الاشتراك يعمل عبر مشغّل Claude Code، ولم يُضبط المشغّل على هذا الخادم (CLAUDE_RUNNER_URL).'));
        }
        $last = array_pop($turns);
        $prompt = $turns === [] ? $last['text'] : "المحادثة السابقة:\n".implode("\n", array_map(fn ($m) => ($m['role'] === 'assistant' ? 'المساعد: ' : 'التاجر: ').$m['text'], $turns))
            ."\n\nرسالة التاجر الآن:\n".$last['text'];
        $r = Http::timeout(self::TIMEOUT + 45)->acceptJson()->asJson()->withHeaders(['X-Runner-Key' => config('services.claude_runner.key')])
            ->post(rtrim(config('services.claude_runner.url'), '/').'/llm', ['token' => $token, 'model' => $model, 'system' => $system, 'prompt' => $prompt]);
        // أخطاء المشغّل المعروفة تُشرح في «آخر فحص» بدل نص Claude Code الإنجليزي
        $err = (string) $r->json('error');
        if ($r->status() === 502 && preg_match('/authenticate|\b401\b|invalid api key|token (is )?(invalid|expired|revoked)/i', $err)) {
            throw new RuntimeException(__('Anthropic رفض توكن الاشتراك: التوكن غير صالح أو انتهى أو أُلغي. أنشئ توكنًا جديدًا بالأمر «claude setup-token» والصقه مكانه.'));
        }
        if ($r->status() === 429) {
            throw new RuntimeException(__('مشغّل Claude Code مشغول بأسئلة أخرى الآن. أعد المحاولة بعد قليل.'));
        }
        if ($r->status() === 502 && $err === 'timeout') {
            throw new RuntimeException(__('لم يرد Claude Code خلال المهلة. أعد المحاولة بعد قليل.'));
        }
        $r = self::ok($r);

        return [$r, (string) $r->json('text'), (int) $r->json('in'), (int) $r->json('out')];
    }

    private static function ok(Response $r): Response
    {
        if ($r->failed()) {
            $err = $r->json('error');
            $msg = (is_string($err) ? $err : null) ?? $r->json('error.message') ?? $r->json('error.type') ?? $r->json('0.error.message') ?? mb_substr($r->body(), 0, 160);
            throw new RuntimeException('HTTP '.$r->status().': '.(is_string($msg) ? $msg : json_encode($msg)));
        }

        return $r;
    }

    /** يحفظ الإعداد من اللوحة: المفتاح الفارغ يبقي المحفوظ، وremove يحذفه، ونتيجة الاختبار تُمسح لمن تغيّر مفتاحه أو نموذجه */
    public static function save(array $data, array $remove = []): void
    {
        $old = self::settings();
        $providers = [];
        $check = $old['check'] ?? [];
        foreach (array_keys(self::PROVIDERS) as $p) {
            $in = $data['providers'][$p] ?? [];
            $o = $old['providers'][$p] ?? [];
            $key = trim((string) ($in['key'] ?? ''));
            $model = trim((string) ($in['model'] ?? '')) ?: null;
            $providers[$p] = [
                'key' => in_array($p, $remove, true) ? null : ($key !== '' ? 'enc:'.Crypt::encryptString($key) : ($o['key'] ?? null)),
                'model' => $model,
                'price_in' => is_numeric($in['price_in'] ?? null) ? (float) $in['price_in'] : null,
                'price_out' => is_numeric($in['price_out'] ?? null) ? (float) $in['price_out'] : null,
            ];
            if ($key !== '' || in_array($p, $remove, true) || $model !== ($o['model'] ?? null)) {
                unset($check[$p]);
            }
        }
        PlatformSetting::put(self::KEY, [
            'on' => (bool) ($data['on'] ?? false),
            'primary' => $data['primary'] ?? null,
            'fallback' => ($data['fallback'] ?? null) !== ($data['primary'] ?? null) ? ($data['fallback'] ?? null) : null,
            'daily_limit' => (int) ($data['daily_limit'] ?? self::DAILY_LIMIT),
            'providers' => $providers,
            'check' => $check ?: null,
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    public static function recordCheck(string $p, bool $ok, ?string $note): void
    {
        $s = self::settings();
        $s['check'][$p] = ['ok' => $ok, 'note' => $note ? mb_substr($note, 0, 200) : null, 'model' => self::model($p), 'at' => now()->toIso8601String()];
        PlatformSetting::put(self::KEY, $s);
    }
}
