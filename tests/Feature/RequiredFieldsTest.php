<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as BaseValidator;
use Tests\TestCase;

/**
 * يرسل كل نموذج في صفحات النظام فارغًا، ويقارن الحقول التي يرفضها الخادم بقاعدة required
 * بالحقول التي عليها required في الواجهة (وعلامة * تظهر لها من CSS).
 */
class RequiredFieldsTest extends TestCase
{
    use RefreshDatabase;

    /** حقول اختيارية في الخادم وإجبارية في الواجهة عمدًا: "مسار النموذج|الحقل" */
    private const CLIENT_ONLY = [
        // required_if:method,cheque — قسم الشيك يظهر مع طريقة الشيك فقط
        '/vouchers|cheque_number', '/vouchers|cheque_bank', '/vouchers|due_date',
        // حقول الدفع مع «رد المبلغ من الصندوق» فقط، وتتعطل مع «بدون رد»
        '/gift-cards/{id}/cancel|cash_register_id', '/gift-cards/{id}/cancel|method',
        // حقول دفع العربون في عقد الإيجار: تظهر حين يُكتب مبلغ عربون فقط (TAS-2755)
        '/rentals|cash_register_id', '/rentals|method',
        // required_if استقبال البريد: حقول IMAP مطلوبة مع خانة «استقبال الرسائل» فقط (مفعّلة افتراضيًا)
        '/settings/mail|imap_host', '/settings/mail|imap_port', '/settings/mail|imap_encryption',
        // طلب التوثيق: required_if:legal_type — خطوة السجل التجاري أو وثيقة العمل الحر حسب نوع الكيان (TAS-2958)
        '/settings/legal-request|cr_number', '/settings/legal-request|freelance_number',
        // بيانات المالك للعمل الحر فقط (TAS-3052): التاريخ الميلادي أو الهجري حسب التقويم المختار، والجنسية للإقامة، والصورة بلا نفاذ
        // نافذتا الرفض والإلغاء في شاشة طلبات التوصيل: رابطهما يُضبط لكل طلب عند الفتح (TAS-3065)
        '/restaurant/delivery|reason',
        // نافذة دوام الفرع في صفحة الفروع: رابطها يُضبط لكل فرع عند الفتح (TAS-3204)
        '/settings/branches-page|periods.0.from', '/settings/branches-page|periods.0.to',
        // إثبات ملكية النطاق (TAS-3281): اسم المنصة مع «أخرى» فقط، والوسم مع طريقة Meta فقط (قسماهما يتعطلان مع غيرهما)
        '/settings/domain-ownership|label', '/settings/domain-ownership|meta_tag',
        // التعديل الجماعي للأصناف (TAS-3752): required_if:action — التصنيف مع «تغيير التصنيف» والقيمة مع «تعديل السعر» فقط (قسماهما يتعطلان مع غيرهما)
        '/products/bulk|category_id', '/products/bulk|price_value',
        // شركة الشحن (TAS-3370): المدينتان مع نطاق «مسار محدد»، والحرارة للمبرد والمجمد، ونقطة التسليم لغير الباب والعنوان الوطني للباب
        '/courier/rates|from_city', '/courier/rates|to_city', '/courier/types|temp_min', '/courier/types|temp_max',
        '/courier/shipments|destination_point_id', '/courier/shipments|receiver_national_address',
        '/settings/legal-request|birth_g', '/settings/legal-request|expiry_g', '/settings/legal-request|nationality', '/settings/legal-request|id_image',
    ];

    /** روابط ليست صفحات نماذج (ملفات، طباعة، JSON، روابط عامة…) */
    private const NOT_PAGES = '#(export|download|pdf|print|json|image|xml|logo|ping|lookup|search|quote|quick|voucher|label|bill|release-slip|callback|status|state|files|availability|tracking|seasonality|errors|logout|/storage/|/i/|/g/|/w/)#';

    protected function setUp(): void
    {
        parent::setUp();
        DatabaseSeeder::$full = true; // صفحات التفاصيل (فواتير، موظفون، طلبات…) تحتاج بيانات التجربة كاملة
        $this->seed(DatabaseSeeder::class);
        $this->assertGreaterThan(0, \App\Models\Invoice::count(), 'full seed'); // لا لقطة البذر المختصر (BUG-3998)
        // يفحص قواعد التحقق لا حدود الطلبات، والنماذج كثيرة
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        DatabaseSeeder::$full = false;
        Validator::resolver(fn ($t, $d, $r, $m, $a) => new RecordingValidator($t, $d, $r, $m, $a));
    }

    public function test_store_forms_match_server_rules(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($owner);
        $this->audit('auth', $owner->establishment_id, 100);
    }

    public function test_platform_forms_match_server_rules(): void
    {
        $this->actingAs(PlatformAdmin::where('email', 'platform@lfeen.test')->first(), 'platform');
        $this->audit('auth:platform', null, 5);
    }

    /** يزور صفحات المجموعة (middleware) وصفحات تفاصيلها، ويرسل كل نموذج فارغًا */
    private function audit(string $middleware, ?int $est, int $minForms): void
    {
        $missing = $extra = $noMark = [];
        $seen = $visited = [];
        $queue = $this->pages($middleware);
        foreach ($this->detailPages($middleware, $est) as $uri => $link) {
            $visited[$uri] = true;
            $queue[] = $link;
        }

        while ($queue) {
            $page = array_shift($queue);
            $res = $this->get($page);
            if ($res->status() !== 200 || ! str_contains((string) $res->headers->get('content-type'), 'html')) {
                continue;
            }
            $html = $res->getContent();
            // صفحات تفاصيل أخرى من روابط الصفحة (href وdata-href وروابط السكربت): رابط واحد لكل مسار
            preg_match_all('#["\'](?:'.preg_quote(url('/'), '#').')?(/[a-z][^"\'?\#\s<>{}]*)#', $html, $links);
            foreach (array_unique($links[1]) as $link) {
                $uri = $this->routeUri('GET', $link);
                if ($uri && str_contains($uri, '{') && ! isset($visited[$uri]) && ! preg_match(self::NOT_PAGES, $link)) {
                    $visited[$uri] = true;
                    $queue[] = $link;
                }
            }
            foreach ($this->forms($html) as $form) {
                $id = preg_replace('#/[a-z0-9]{20}(?=/|$)#', '/{id}', (string) parse_url($form['action'], PHP_URL_PATH));
                if (isset($seen[$form['method'].$id]) || $this->skip($form)) {
                    continue;
                }
                $seen[$form['method'].$id] = true;
                RecordingValidator::$required = RecordingValidator::$conditional = [];
                parse_str(http_build_query($form['hidden'] + $form['empty']), $payload); // a[1][b] كما يرسلها المتصفح
                $resp = $this->call($form['method'], $form['action'], $payload, [], [], ['HTTP_REFERER' => url($page)]);
                if ($resp->status() === 405) { // نافذة تعديل: openForm يجعلها PUT
                    $resp = $this->call('PUT', $form['action'], $payload, [], [], ['HTTP_REFERER' => url($page)]);
                }
                if (in_array($resp->status(), [403, 404, 405], true)) { // لم يصل إلى التحقق (حالة السجل لا تسمح بالإجراء الآن، أو يضع السكربت عنوان النافذة لكل سطر)
                    continue;
                }
                $server = array_keys(RecordingValidator::$required);
                $where = "$page → $id".($form['dialog'] ? " [{$form['dialog']}]" : '');
                foreach ($server as $f) {
                    if (in_array($f, $form['fields'], true) && ! in_array($f, $form['required'], true)) {
                        $missing[] = "$where : $f ({$form['types'][$f]})";
                    }
                }
                foreach ($form['required'] as $f) {
                    if (! in_array($f, $server, true) && ! isset(RecordingValidator::$conditional[$f])
                        && ! in_array("$id|$f", self::CLIENT_ONLY, true)) {
                        $extra[] = "$where : $f";
                    }
                }
                foreach ($form['unmarked'] as $f) {
                    $noMark[] = "$where : $f";
                }
            }
        }

        $report = "مطلوب في الخادم بلا required:\n".implode("\n", array_unique($missing))
            ."\n\nrequired في الواجهة واختياري في الخادم:\n".implode("\n", array_unique($extra))
            ."\n\nrequired بلا علامة *:\n".implode("\n", array_unique($noMark));
        $this->assertGreaterThanOrEqual($minForms, count($seen), 'لم يُفحص إلا القليل من النماذج');
        $this->assertSame([], array_merge($missing, $extra, $noMark), $report);
    }

    /** صفحات GET بلا معاملات خلف الدخول */
    private function pages(string $middleware): array
    {
        $out = [];
        foreach (Route::getRoutes() as $r) {
            $uri = '/'.ltrim($r->uri(), '/');
            if (in_array('GET', $r->methods(), true) && ! $r->parameterNames() && in_array($middleware, $r->gatherMiddleware(), true)
                && ! str_starts_with($uri, '/api/') && ! preg_match(self::NOT_PAGES, $uri)) {
                $out[] = $uri;
            }
        }
        sort($out);

        return array_values(array_unique($out));
    }

    /** صفحة تفاصيل لكل مسار GET بمعامل نموذج واحد: أحدث سجل من منشأة المالك */
    private function detailPages(string $middleware, ?int $est): array
    {
        $out = [];
        foreach (Route::getRoutes() as $r) {
            $uri = '/'.ltrim($r->uri(), '/');
            if (! in_array('GET', $r->methods(), true) || count($r->parameterNames()) !== 1 || ! $r->getName()
                || ! in_array($middleware, $r->gatherMiddleware(), true) || str_starts_with($uri, '/api/') || preg_match(self::NOT_PAGES, $uri)) {
                continue;
            }
            $param = array_values($r->signatureParameters(['subClass' => \Illuminate\Database\Eloquent\Model::class]))[0] ?? null;
            $class = $param?->getType()?->getName();
            if (! $class || ! class_exists($class)) {
                continue;
            }
            $q = $class::query();
            if ($est && \Illuminate\Support\Facades\Schema::hasColumn((new $class)->getTable(), 'establishment_id')) {
                $q->where('establishment_id', $est);
            }
            if ($m = $q->latest('id')->first()) {
                $out[$uri] = parse_url(route($r->getName(), [$r->parameterNames()[0] => $m]), PHP_URL_PATH);
            }
        }

        return $out;
    }

    private function routeUri(string $method, string $url): ?string
    {
        try {
            $r = Route::getRoutes()->match(\Illuminate\Http\Request::create($url, $method));

            return '/'.ltrim($r->uri(), '/');
        } catch (\Throwable) {
            return null;
        }
    }

    private function skip(array $form): bool
    {
        return $form['method'] !== 'POST' && $form['method'] !== 'PUT' && $form['method'] !== 'PATCH'
            || preg_match('#/(logout|login)$#', parse_url($form['action'], PHP_URL_PATH) ?? '')
            || ! str_starts_with($form['action'], url('/'));
    }

    /** النماذج ذات الحقول الظاهرة: الحقول، والإجبارية منها، والإجبارية بلا علامة * */
    private function forms(string $html): array
    {
        $doc = new \DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        $xp = new \DOMXPath($doc);
        $out = [];
        foreach ($xp->query('//form[@method]') as $form) {
            $method = strtoupper($form->getAttribute('method'));
            $hidden = $empty = $fields = $types = $required = $unmarked = [];
            $dialog = '';
            foreach ($xp->query('.//input|.//select|.//textarea', $form) as $el) {
                $name = $el->getAttribute('name');
                if ($name === '' || $el->hasAttribute('disabled')) {
                    continue;
                }
                $type = strtolower($el->getAttribute('type'));
                if ($type === 'hidden') {
                    if ($name === '_method') {
                        $method = strtoupper($el->getAttribute('value'));
                    } elseif ($name === '_fd') {
                        $dialog = $el->getAttribute('value');
                    } elseif (! str_starts_with($name, '_')) {
                        $hidden[$name] = $el->getAttribute('value');
                    }

                    continue;
                }
                if (in_array($type, ['submit', 'button', 'reset'], true)) {
                    continue;
                }
                if (! in_array($type, ['checkbox', 'radio', 'file'], true) && ! str_contains($name, '[]')) {
                    $empty[$name] = '';
                }
                $dot = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
                $fields[] = $dot;
                $types[$dot] = $el->nodeName.($type ? ":$type" : '').($el->getAttribute('id') ? ' #'.$el->getAttribute('id') : '');
                if ($el->hasAttribute('required')) {
                    $required[] = $dot;
                    if ($type !== 'checkbox' && $this->labelled($xp, $el) && ! $this->marked($el)) {
                        $unmarked[] = $dot;
                    }
                }
            }
            if (! $fields) {
                continue;
            }
            $out[] = [
                'method' => $method,
                'action' => $form->getAttribute('action'),
                'hidden' => $hidden,
                'dialog' => $dialog,
                'empty' => $empty,
                'fields' => array_values(array_unique($fields)),
                'types' => $types,
                'required' => array_values(array_unique($required)),
                'unmarked' => array_values(array_unique($unmarked)),
            ];
        }

        return $out;
    }

    /** للحقل تسمية ظاهرة (.label بـ for، أو .label في الغلاف نفسه)؛ الحقول بلا تسمية (placeholder) لا علامة لها */
    private function labelled(\DOMXPath $xp, \DOMElement $el): bool
    {
        $id = $el->getAttribute('id');
        if ($id !== '' && $xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " label ")][@for="'.$id.'"]')->length) {
            return true;
        }
        $wrap = $el->parentNode;
        if ($wrap instanceof \DOMElement && $wrap->nodeName !== 'div') { // داخل .relative أو label بطاقة
            $wrap = $wrap->parentNode;
        }

        return $wrap instanceof \DOMElement && $xp->query('./*[contains(concat(" ", normalize-space(@class), " "), " label ")]', $wrap)->length > 0;
    }

    /** يطابق قاعدة CSS في app.css: div:has(> .label + [required]) أو div:has(> .label + * [required])، وfieldset:has(> legend.label ~ * [required]) */
    private function marked(\DOMElement $el): bool
    {
        for ($node = $el; $node->parentNode instanceof \DOMElement && $node->nodeName !== 'form'; $node = $node->parentNode) {
            $prev = $node->previousSibling;
            while ($prev && ! $prev instanceof \DOMElement) {
                $prev = $prev->previousSibling;
            }
            if ($prev instanceof \DOMElement && preg_match('/(^|\s)label(\s|$)/', $prev->getAttribute('class')) && $node->parentNode->nodeName === 'div') {
                return true;
            }
            if ($node->parentNode->nodeName === 'fieldset') { // fieldset:has(> legend.label ~ * [required])
                foreach ($node->parentNode->childNodes as $c) {
                    if ($c instanceof \DOMElement && $c->nodeName === 'legend' && preg_match('/(^|\s)label(\s|$)/', $c->getAttribute('class'))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}

class RecordingValidator extends BaseValidator
{
    public static array $required = [];

    public static array $conditional = [];

    public function passes(): bool
    {
        $ok = parent::passes();
        foreach ($this->failed() as $field => $rules) {
            if (isset($rules['Required'])) {
                static::$required[$field] = true;
            } elseif (preg_grep('/^(Required|Accepted)/', array_keys($rules))) {
                static::$conditional[$field] = true;
            }
        }

        return $ok;
    }
}
