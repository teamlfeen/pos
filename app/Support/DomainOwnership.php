<?php

namespace App\Support;

use App\Models\DomainVerification;
use App\Models\Establishment;
use App\Models\OnlineStore;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * إثبات ملكية نطاق المتجر (TAS-3281):
 * - وسم meta: يُقبل وسم meta واحد بالاسم والمحتوى فقط (أو المحتوى وحده)، ويُحقن في رأس صفحات المتجر والمنيو والدخول وجذر النطاق الخاص.
 * - ملف: اسم آمن بامتداد txt أو html أو xml ونص قصير بلا سكربت، يُخدم على جذر نطاقات المنشأة الخاصة وعلى رابط المتجر في نطاق المنصة.
 * - سجل TXT: لنطاقات المنشأة الخاصة (والنطاق الأعلى لها) فقط، ويُفحص في DNS.
 */
class DomainOwnership
{
    /** صيغة اسم ملف التحقق (للمسار والتحقق) */
    public const FILE_PATTERN = '[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.(?:txt|html|htm|xml)';

    /** أسماء لا تُستخدم لأن للنظام ملفًا بها أو لأنها تغيّر سلوك الموقع */
    private const RESERVED = ['robots.txt', 'sitemap.xml', 'index.html', 'index.htm', 'humans.txt', 'security.txt', 'crossdomain.xml'];

    public const MAX_FILE_BYTES = 16384;

    /** للاختبارات: بديل dns_get_record للسجلات النصية ‏(host) => list<array{type:string, txt?:string, entries?:list<string>}> */
    public static ?Closure $txtResolver = null;

    /** وسوم meta للمنشأة (تُقرأ مرة لكل طلب) @return Collection<int, DomainVerification> */
    public static function metaTags(?Establishment $est): Collection
    {
        if (! $est) {
            return collect();
        }
        $key = 'domain-meta-'.$est->id;
        $attrs = request()->attributes;
        if (! $attrs->has($key)) {
            $attrs->set($key, DomainVerification::query()->where(['establishment_id' => $est->id, 'method' => 'meta'])->orderBy('id')->get(['id', 'name', 'content'])
                ->unique(fn ($m) => $m->name."\n".$m->content)->values());
        }

        return $attrs->get($key);
    }

    /**
     * يقرأ ما لصقه التاجر: وسم meta كامل أو المحتوى وحده (مع اسم الوسم من الحقل أو من المنصة).
     *
     * @return array{name:string, content:string}|array{error:string}
     */
    public static function parseMeta(string $input, ?string $name): array
    {
        $s = trim($input);
        if (str_starts_with($s, '<')) {
            if (! preg_match('~^<meta\s+([^<>]*?)\s*/?>$~is', $s, $m)) {
                return ['error' => __('الصق وسم meta واحدًا فقط فيه الاسم والمحتوى، بلا أي وسم أو نص آخر.')];
            }
            $attr = '~([a-zA-Z][a-zA-Z:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~';
            preg_match_all($attr, $m[1], $found, PREG_SET_ORDER);
            $values = [];
            foreach ($found as $f) {
                $values[strtolower($f[1])] = html_entity_decode($f[2] !== '' ? $f[2] : ($f[3] ?? ''), ENT_QUOTES | ENT_HTML5);
            }
            if (trim(preg_replace($attr, '', $m[1])) !== '' || array_diff(array_keys($values), ['name', 'content']) || ! isset($values['name'], $values['content'])) {
                return ['error' => __('الوسم المقبول فيه name وcontent فقط، بلا سكربت ولا خصائص أخرى.')];
            }
            [$name, $s] = [$values['name'], trim($values['content'])];
        }
        $name = trim((string) $name);
        if ($name === '') {
            return ['error' => __('اكتب اسم الوسم (name) كما تعرضه المنصة، أو الصق الوسم كاملًا.')];
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9:._-]{0,79}$/', $name)) {
            return ['error' => __('اسم الوسم غير صالح: حروف إنجليزية وأرقام و: . _ - فقط.')];
        }
        if (! preg_match('/^[A-Za-z0-9 ._:\/+=@#-]{1,255}$/', $s)) {
            return ['error' => __('قيمة الوسم غير صالحة: حروف إنجليزية وأرقام ورموز التحقق المعتادة فقط، حتى 255 حرفًا.')];
        }

        return ['name' => $name, 'content' => $s];
    }

    /** سبب رفض اسم الملف، أو null */
    public static function invalidFileName(string $name): ?string
    {
        if (! preg_match('/^'.self::FILE_PATTERN.'$/', $name) || str_contains($name, '..')) {
            return __('اسم الملف بحروف إنجليزية وأرقام و . _ - فقط، وامتداده txt أو html أو xml، مثل google1234abcd.html.');
        }
        if (in_array(strtolower($name), self::RESERVED, true) || file_exists(public_path($name))) {
            return __('هذا الاسم يستخدمه النظام، فاختر اسم الملف كما تطلبه المنصة.');
        }

        return null;
    }

    /** سبب رفض محتوى الملف، أو null: نص قصير بترميز UTF-8، وصفحات html وxml بلا سكربت ولا عناصر تفاعلية */
    public static function invalidFileContent(string $content, string $name): ?string
    {
        if (trim($content) === '') {
            return __('محتوى الملف فارغ.');
        }
        if (strlen($content) > self::MAX_FILE_BYTES || str_contains($content, "\0") || ! mb_check_encoding($content, 'UTF-8')) {
            return __('ملف التحقق نص قصير (حتى 16 كيلوبايت)، وهذا الملف ليس كذلك.');
        }
        if (! str_ends_with(strtolower($name), '.txt') && preg_match('~<\s*/?\s*(script|iframe|frame|object|embed|link|style|form|base|svg|img|video|audio|input|button|meta\s[^>]*http-equiv)\b|\son[a-z]+\s*=|javascript\s*:|data\s*:\s*text/html~i', $content)) {
            return __('ملف التحقق لا يحتوي سكربتًا ولا عناصر صفحة؛ ارفع الملف كما نزّلته من المنصة.');
        }

        return null;
    }

    /** نوع المحتوى بحسب الامتداد */
    public static function contentType(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'html', 'htm' => 'text/html; charset=UTF-8',
            'xml' => 'application/xml; charset=UTF-8',
            default => 'text/plain; charset=UTF-8',
        };
    }

    /** ملف تحقق بالاسم للمنشأة */
    public static function file(Establishment $est, string $name): ?DomainVerification
    {
        return DomainVerification::query()->where(['establishment_id' => $est->id, 'method' => 'file'])->where('name', $name)->first();
    }

    /** مضيفات سجل TXT المتاحة: كل نطاق خاص مربوط ونطاقه الأعلى (mystore.com من shop.mystore.com) @return list<string> */
    public static function txtHosts(Establishment $est): array
    {
        $hosts = [];
        foreach ($est->domains()->orderBy('id')->pluck('domain') as $domain) {
            $hosts[] = $domain;
            $hosts[] = self::apex($domain);
        }

        return array_values(array_unique($hosts));
    }

    /** النطاق الأعلى: آخر جزأين، أو ثلاثة لنطاقات مثل mystore.com.sa */
    public static function apex(string $domain): string
    {
        $parts = explode('.', $domain);
        $n = count($parts);
        $take = $n >= 3 && strlen($parts[$n - 1]) === 2 && in_array($parts[$n - 2], ['com', 'net', 'org', 'edu', 'gov', 'sch', 'med', 'co'], true) ? 3 : 2;

        return implode('.', array_slice($parts, -$take));
    }

    /** روابط المتاجر المفعّلة على نطاق المنصة (store.lfeen.com/{slug}) @return list<string> */
    public static function storeUrls(Establishment $est): array
    {
        $root = Brand::root('store');

        return OnlineStore::query()->where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('id')->pluck('slug')
            ->map(fn ($slug) => $root ? $root.'/'.$slug : route('store.show', $slug))->all();
    }

    /** النطاقات الخاصة المفعّلة @return list<string> */
    public static function customDomains(Establishment $est): array
    {
        return $est->domains()->whereNotNull('verified_at')->orderBy('id')->pluck('domain')->all();
    }

    /** الروابط التي يُفحص عليها التحقق: الجذر لكل نطاق خاص ورابط كل متجر @return list<string> */
    public static function targets(DomainVerification $v): array
    {
        $est = $v->establishment;
        if ($v->method === 'dns') {
            return [$v->name];
        }
        $suffix = $v->method === 'file' ? $v->name : '';
        $roots = [...array_map(fn ($d) => 'https://'.$d.'/', self::customDomains($est)), ...array_map(fn ($u) => $u.($suffix ? '/' : ''), self::storeUrls($est))];

        return array_map(fn ($r) => $r.$suffix, $roots);
    }

    /**
     * «تحقق من الظهور»: يفحص الوسم أو الملف على الروابط الحية، أو السجل في DNS، ويحفظ النتيجة.
     *
     * الملاحظة تُحفظ بمفتاحها ومتغيراتها ({k, p}) فتُعرض بلغة من يفتح الصفحة.
     *
     * @return array{ok:bool, results:list<array{target:string, ok:bool, note:?array}>}
     */
    public static function check(DomainVerification $v): array
    {
        $results = [];
        foreach (self::targets($v) as $target) {
            $results[] = ['target' => $target] + match ($v->method) {
                'dns' => self::checkTxt($target, $v->content),
                'file' => self::checkUrl($target, fn (string $body) => trim($body) === trim($v->content), ['k' => 'الملف موجود لكن محتواه مختلف.']),
                default => self::checkUrl($target, fn (string $body) => self::hasMeta($body, $v->name, $v->content), ['k' => 'الصفحة تعمل لكن الوسم غير موجود فيها.']),
            };
        }
        $ok = collect($results)->contains('ok', true);
        $v->forceFill(['checked_at' => now(), 'check_ok' => $ok, 'check_result' => $results]);

        return ['ok' => $ok, 'results' => $results];
    }

    /** @return array{ok:bool, note:?array} */
    private static function checkTxt(string $host, string $value): array
    {
        $records = self::$txtResolver ? (self::$txtResolver)($host) : (@dns_get_record($host, DNS_TXT) ?: []);
        $want = trim($value, " \"'");
        $found = collect($records)->filter(fn ($r) => ($r['type'] ?? 'TXT') === 'TXT')
            ->map(fn ($r) => trim((string) ($r['txt'] ?? implode('', $r['entries'] ?? [])), " \"'"))->filter()->values();
        if ($found->contains($want)) {
            return ['ok' => true, 'note' => null];
        }

        return ['ok' => false, 'note' => ['k' => $found->isEmpty()
            ? 'لم نجد سجل TXT على :host بعد. قد يستغرق انتشار السجل حتى ساعة.'
            : 'وجدنا سجلات TXT أخرى على :host، وليس فيها القيمة المطلوبة.', 'p' => ['host' => $host]]];
    }

    /** @return array{ok:bool, note:?array} */
    private static function checkUrl(string $url, Closure $matches, array $mismatch): array
    {
        try {
            $res = Http::timeout(8)->connectTimeout(5)->withHeaders(['User-Agent' => 'LFEEN-DomainCheck/1.0'])->get($url);
        } catch (Throwable) {
            return ['ok' => false, 'note' => ['k' => 'تعذّر الوصول إلى الرابط.']];
        }
        if (! $res->successful()) {
            return ['ok' => false, 'note' => ['k' => 'الرابط أعاد الحالة :status.', 'p' => ['status' => $res->status()]]];
        }

        return $matches($res->body()) ? ['ok' => true, 'note' => null] : ['ok' => false, 'note' => $mismatch];
    }

    /** نص ملاحظة الفحص بلغة الواجهة (والملاحظات القديمة نصًا كما هي) */
    public static function noteText(mixed $note): ?string
    {
        return is_array($note) ? __($note['k'] ?? '', $note['p'] ?? []) : $note;
    }

    /** هل في الصفحة وسم meta بهذا الاسم والمحتوى */
    public static function hasMeta(string $html, string $name, string $content): bool
    {
        preg_match_all('~<meta\b[^>]*>~i', $html, $tags);
        foreach ($tags[0] as $tag) {
            preg_match_all('~([a-zA-Z][a-zA-Z:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~', $tag, $found, PREG_SET_ORDER);
            $a = [];
            foreach ($found as $f) {
                $a[strtolower($f[1])] = html_entity_decode($f[2] !== '' ? $f[2] : ($f[3] ?? ''), ENT_QUOTES | ENT_HTML5);
            }
            if (strcasecmp($a['name'] ?? '', $name) === 0 && trim($a['content'] ?? '') === $content) {
                return true;
            }
        }

        return false;
    }
}
