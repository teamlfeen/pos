<?php

namespace App\Mcp;

use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\PlatformSetting;
use Illuminate\Support\Collection;

/**
 * أزرار «الربط مع ChatGPT» و«الربط مع Claude» (TAS-3061): رابط الإضافة المباشر لكل مساعد (من لوحة المنصة، أو من البيئة)،
 * ومعرفة المساعد من روابط الرجوع التي سجّلها عميل OAuth، والاتصالات القائمة لكل منشأة.
 */
class Assistants
{
    /** key => [الاسم، نطاقات روابط الرجوع والإضافة، صفحة الموصلات للطريقة اليدوية] */
    public const ALL = [
        'chatgpt' => ['ChatGPT', ['chatgpt.com', 'openai.com'], 'https://chatgpt.com/#settings/Connectors'],
        'claude' => ['Claude', ['claude.ai', 'claude.com', 'anthropic.com'], 'https://claude.ai/settings/connectors'],
    ];

    public static function name(string $key): string
    {
        return self::ALL[$key][0];
    }

    /** رابط الإضافة المنشورة، أو null فيُستخدم الربط اليدوي برابط MCP */
    public static function link(string $key): ?string
    {
        $url = PlatformSetting::get('ai_assistants')[$key] ?? config('services.ai_assistants.'.$key);

        return is_string($url) && self::validLink($key, $url) ? $url : null;
    }

    public static function settingsUrl(string $key): string
    {
        return self::ALL[$key][2];
    }

    /** رابط https على نطاق المساعد نفسه (أو نطاق فرعي منه) فقط */
    public static function validLink(string $key, string $url): bool
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? null) === 'https' && isset($p['host']) && self::hostOf($key, $p['host']);
    }

    /** المساعد الذي سجّل العميل: من نطاق روابط الرجوع (والاسم إن لم تدل الروابط عليه) */
    public static function of(?McpClient $client): ?string
    {
        if (! $client) {
            return null;
        }
        foreach (self::ALL as $key => $a) {
            foreach ((array) $client->redirect_uris as $uri) {
                if (is_string($uri) && ($host = parse_url($uri, PHP_URL_HOST)) && self::hostOf($key, $host)) {
                    return $key;
                }
            }
        }
        foreach (self::ALL as $key => [$name]) {
            if (stripos((string) $client->name, $name) !== false) {
                return $key;
            }
        }

        return null;
    }

    /** الاتصالات القائمة لكل مساعد في المنشأة، الأحدث أولًا: key => Collection<McpGrant> */
    public static function connections(int $establishmentId): array
    {
        $grants = McpGrant::with('client', 'user:id,name')->where('establishment_id', $establishmentId)->whereNull('revoked_at')->latest('id')->get();

        return collect(array_keys(self::ALL))->mapWithKeys(fn ($k) => [$k => $grants->filter(fn ($g) => self::of($g->client) === $k)->values()])->all();
    }

    /** ملخص الحالة للاستطلاع من الصفحة بعد الضغط على الزر */
    public static function status(int $establishmentId): array
    {
        return collect(self::connections($establishmentId))->map(fn (Collection $g) => ['connected' => $g->isNotEmpty(), 'count' => $g->count(), 'latest' => $g->first()?->public_id])->all();
    }

    private static function hostOf(string $key, string $host): bool
    {
        $host = strtolower($host);

        return collect(self::ALL[$key][1])->contains(fn ($d) => $host === $d || str_ends_with($host, '.'.$d));
    }
}
