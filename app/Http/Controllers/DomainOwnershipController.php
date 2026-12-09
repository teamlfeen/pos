<?php

namespace App\Http\Controllers;

use App\Models\DomainVerification;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Support\DomainOwnership;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * صفحة «إثبات ملكية النطاق» في الإعدادات (TAS-3281): التحققات التي تطلبها المنصات الخارجية (Meta وGoogle وTikTok…)
 * بإحدى ثلاث طرق، مع «تحقق من الظهور» وسجل لكل تحقق. وخدمة ملفات التحقق للعموم على نطاقات المنشأة.
 */
class DomainOwnershipController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.domain-ownership', [
            'est' => $est,
            'items' => DomainVerification::query()->where('establishment_id', $est->id)->latest('id')->get(),
            'domains' => $est->domains()->orderBy('id')->get(),
            'storeUrls' => DomainOwnership::storeUrls($est),
            'txtHosts' => DomainOwnership::txtHosts($est),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $v = new DomainVerification(['establishment_id' => $est->id, 'created_by' => $request->user()->id]);
        $this->fill($request, $est, $v);
        $v->remember('created', $request->user());
        $v->save();

        return $this->back($v)->with('status', __('أُضيف التحقق لـ :platform. اضغط «تحقق من الظهور» للتأكد ثم أكمل التحقق من المنصة.', ['platform' => $v->platformLabel()]));
    }

    public function update(Request $request, DomainVerification $verification): RedirectResponse
    {
        $this->own($request, $verification);
        $this->fill($request, $request->user()->establishment, $verification);
        if ($verification->isDirty(['method', 'name', 'content'])) {
            $verification->forceFill(['checked_at' => null, 'check_ok' => null, 'check_result' => null]);
        }
        $verification->updated_by = $request->user()->id;
        $verification->remember('updated', $request->user());
        $verification->save();

        return $this->back($verification)->with('status', __('حُفظ التحقق.'));
    }

    public function destroy(Request $request, DomainVerification $verification): RedirectResponse
    {
        $this->own($request, $verification);
        $verification->delete();

        return redirect(route('domain-ownership.index'))->with('status', __('حُذف التحقق لـ :platform، ولم يعد ظاهرًا على نطاقاتك.', ['platform' => $verification->platformLabel()]));
    }

    /** «تحقق من الظهور»: الوسم أو الملف على الروابط الحية، أو السجل في DNS */
    public function check(Request $request, DomainVerification $verification): RedirectResponse
    {
        $this->own($request, $verification);
        $result = DomainOwnership::check($verification);
        $verification->remember('checked', $request->user(), $result['ok'] ? __('ظاهر') : __('غير ظاهر'));
        $verification->save();
        if (! $result['results']) {
            return $this->back($verification)->with('warning', __('لا يوجد رابط حي للفحص بعد: فعّل متجرك الإلكتروني أو اربط نطاقًا خاصًا.'));
        }

        return $this->back($verification)->with($result['ok'] ? 'status' : 'warning', $result['ok']
            ? __('التحقق ظاهر. أكمل الآن «تحقق» من لوحة :platform.', ['platform' => $verification->platformLabel()])
            : (DomainOwnership::noteText(collect($result['results'])->firstWhere('ok', false)['note'] ?? null) ?? __('غير ظاهر بعد.')));
    }

    /** ملف التحقق على جذر نطاق المنشأة الخاص (/google1234.html) */
    public function file(string $verifyFile): Response
    {
        $est = StoreDomain::current();
        abort_unless($est, 404);

        return $this->serve($est, $verifyFile);
    }

    /** ملف التحقق تحت رابط المتجر على نطاق المنصة (store.lfeen.com/{slug}/google1234.html) */
    public function storeFile(string $slug, string $verifyFile): Response
    {
        $store = OnlineStore::query()->where(['slug' => $slug, 'is_active' => true])->with('establishment')->firstOrFail();

        return $this->serve($store->establishment, $verifyFile);
    }

    private function serve(Establishment $est, string $name): Response
    {
        $file = DomainOwnership::file($est, $name);
        abort_unless($file, 404);

        // لا يُنفَّذ في الملف أي سكربت أو مورد مهما كان محتواه
        return response($file->content, 200, [
            'Content-Type' => DomainOwnership::contentType($name),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** يتحقق من المدخلات ويملأ التحقق بحسب طريقته */
    private function fill(Request $request, Establishment $est, DomainVerification $v): void
    {
        $data = $request->validate([
            'platform' => ['required', Rule::in(array_keys(DomainVerification::PLATFORMS))],
            'label' => ['nullable', 'string', 'max:120', Rule::requiredIf($request->input('platform') === 'other')],
            'method' => ['required', Rule::in(array_keys(DomainVerification::METHODS))],
            'meta_tag' => ['nullable', 'required_if:method,meta', 'string', 'max:600'],
            'meta_name' => ['nullable', 'string', 'max:80'],
            'file_upload' => ['nullable', 'file', 'max:16', 'extensions:txt,html,htm,xml'],
            'file_name' => ['nullable', 'string', 'max:104'],
            'file_content' => ['nullable', 'string', 'max:'.DomainOwnership::MAX_FILE_BYTES],
            'txt_host' => ['nullable', 'required_if:method,dns', 'string'],
            'txt_value' => ['nullable', 'required_if:method,dns', 'string', 'max:255'],
        ], [], [
            'platform' => __('المنصة'), 'label' => __('اسم المنصة'), 'method' => __('الطريقة'), 'meta_tag' => __('الوسم أو قيمته'), 'meta_name' => __('اسم الوسم'),
            'file_upload' => __('الملف'), 'file_name' => __('اسم الملف'), 'file_content' => __('محتوى الملف'), 'txt_host' => __('النطاق'), 'txt_value' => __('القيمة'),
        ]);
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        [$name, $content] = match ($data['method']) {
            'meta' => $this->metaValues($data, $fail),
            'file' => $this->fileValues($request, $data, $est, $v, $fail),
            'dns' => $this->dnsValues($data, $est, $fail),
        };
        $v->fill(['platform' => $data['platform'], 'label' => $data['platform'] === 'other' ? trim((string) $data['label']) : null, 'method' => $data['method'], 'name' => $name, 'content' => $content]);
    }

    private function metaValues(array $data, \Closure $fail): array
    {
        $parsed = DomainOwnership::parseMeta((string) $data['meta_tag'], ($data['meta_name'] ?? null) ?: DomainVerification::PLATFORMS[$data['platform']][1]);
        if (isset($parsed['error'])) {
            $fail('meta_tag', $parsed['error']);
        }

        return [$parsed['name'], $parsed['content']];
    }

    private function fileValues(Request $request, array $data, Establishment $est, DomainVerification $v, \Closure $fail): array
    {
        if ($upload = $request->file('file_upload')) {
            [$name, $content] = [$upload->getClientOriginalName(), (string) file_get_contents($upload->getRealPath())];
        } elseif (filled($data['file_name'] ?? null) && filled($data['file_content'] ?? null)) {
            [$name, $content] = [trim($data['file_name']), $data['file_content']];
        } elseif ($v->exists && $v->method === 'file' && filled($data['file_name'] ?? null) && trim($data['file_name']) === $v->name) {
            [$name, $content] = [$v->name, $v->content];
        } else {
            $fail('file_upload', __('ارفع ملف التحقق، أو اكتب اسمه ومحتواه.'));
        }
        if ($reason = DomainOwnership::invalidFileName($name)) {
            $fail($request->file('file_upload') ? 'file_upload' : 'file_name', $reason);
        }
        if ($reason = DomainOwnership::invalidFileContent($content, $name)) {
            $fail($request->file('file_upload') ? 'file_upload' : 'file_content', $reason);
        }
        $taken = DomainVerification::query()->where(['establishment_id' => $est->id, 'method' => 'file', 'name' => $name])->when($v->exists, fn ($q) => $q->whereKeyNot($v->id))->exists();
        if ($taken) {
            $fail($request->file('file_upload') ? 'file_upload' : 'file_name', __('يوجد ملف تحقق بهذا الاسم، فعدّله بدل إضافة غيره.'));
        }

        return [$name, $content];
    }

    private function dnsValues(array $data, Establishment $est, \Closure $fail): array
    {
        $hosts = DomainOwnership::txtHosts($est);
        if (! $hosts) {
            $fail('method', __('سجل TXT لنطاقك الخاص فقط. متجرك على نطاق المنصة، فاستخدم وسم HTML أو ملف الجذر، أو اربط نطاقك أولًا.'));
        }
        if (! in_array($data['txt_host'], $hosts, true)) {
            $fail('txt_host', __('اختر نطاقًا من نطاقاتك المربوطة.'));
        }
        $value = trim((string) $data['txt_value'], " \"'");
        if (! preg_match('/^[\x21-\x7E]([\x20-\x7E]{0,253}[\x21-\x7E])?$/', $value)) {
            $fail('txt_value', __('قيمة السجل نص إنجليزي كما تعرضه المنصة، بلا علامات تنصيص.'));
        }

        return [$data['txt_host'], $value];
    }

    private function own(Request $request, DomainVerification $v): void
    {
        abort_unless($v->establishment_id === $request->user()->establishment_id, 404);
    }

    private function back(DomainVerification $v): RedirectResponse
    {
        return redirect(route('domain-ownership.index').'#v-'.$v->public_id);
    }
}
