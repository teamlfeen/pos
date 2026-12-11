<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\PublicApi\Scopes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * الواجهة البرمجية في الإعدادات (TAS-3371، المرحلة 1): مفاتيح المنشأة (الإنشاء بنطاقات وحد وعناوين IP وانتهاء، والتدوير بمهلة، والإلغاء)،
 * وسجل الطلبات بالحالة والمدة ورقم الطلب. المفتاح يُعرض مرة واحدة بعد إنشائه أو تدويره.
 */
class ApiKeyController extends Controller
{
    /** حد المفاتيح الفعّالة لكل منشأة */
    public const MAX_KEYS = 20;

    private function own(Request $request, ApiKey $apiKey): void
    {
        abort_unless($apiKey->establishment_id === $request->user()->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $keys = ApiKey::query()->where('establishment_id', $estId)->whereNull('api_app_id')->with('creator:id,name')->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('id')->get();
        $stats = ApiRequest::query()->where('establishment_id', $estId)->where('created_at', '>=', now()->subDay())
            ->selectRaw('api_key_id, COUNT(*) AS total, SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END) AS failed')
            ->groupBy('api_key_id')->get()->keyBy('api_key_id');

        return view('developers.index', ['keys' => $keys, 'stats' => $stats, 'scopes' => Scopes::ALL, 'base' => url('/api/public/v1')]);
    }

    public function requests(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $f = $request->validate(['key' => ['nullable', 'string', 'max:20'], 'status' => ['nullable', 'in:ok,client,server'], 'q' => ['nullable', 'string', 'max:60']]);
        $keys = ApiKey::query()->where('establishment_id', $estId)->orderByDesc('id')->get(['id', 'public_id', 'name', 'key_hint']);
        $rows = ApiRequest::query()->where('establishment_id', $estId)->with('key:id,name,key_hint')
            ->when(filled($f['key'] ?? null), fn ($q) => $q->where('api_key_id', $keys->firstWhere('public_id', $f['key'])?->id ?? 0))
            ->when(($f['status'] ?? null) === 'ok', fn ($q) => $q->where('status', '<', 400))
            ->when(($f['status'] ?? null) === 'client', fn ($q) => $q->whereBetween('status', [400, 499]))
            ->when(($f['status'] ?? null) === 'server', fn ($q) => $q->where('status', '>=', 500))
            ->when(filled($f['q'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('request_id', trim($f['q']))->orWhere('path', 'like', '%'.trim($f['q']).'%')))
            ->orderByDesc('id')->paginate(50)->withQueryString();
        $day = ApiRequest::query()->where('establishment_id', $estId)->where('created_at', '>=', now()->subDay());

        return view('developers.requests', ['rows' => $rows, 'keys' => $keys, 'f' => $f,
            'day' => ['total' => (clone $day)->count(), 'failed' => (clone $day)->where('status', '>=', 400)->count(), 'avg' => (int) round((float) (clone $day)->avg('duration_ms'))]]);
    }

    private function data(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['nullable', 'array'], 'scopes.*' => [Rule::in(array_keys(Scopes::ALL))],
            'rate_limit' => ['required', 'integer', Rule::in(ApiKey::LIMITS)],
            'allowed_ips' => ['nullable', 'string', 'max:2000'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);
        // مجموعة مربعات اختيار: لا علامة required في الواجهة، فالحد الأدنى يُفحص هنا
        if (empty($d['scopes'])) {
            throw ValidationException::withMessages(['scopes' => __('اختر نطاقًا واحدًا على الأقل.')]);
        }
        $ips = collect(preg_split('/[\s,،]+/u', (string) ($d['allowed_ips'] ?? '')))->filter()->unique()->values();
        foreach ($ips as $ip) {
            [$addr, $bits] = array_pad(explode('/', $ip, 2), 2, null);
            $v6 = filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
            if (! filter_var($addr, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > ($v6 ? 128 : 32)))) {
                throw ValidationException::withMessages(['allowed_ips' => __('عنوان IP غير صحيح: :ip', ['ip' => $ip])]);
            }
        }

        return ['name' => $d['name'], 'scopes' => Scopes::clean($d['scopes']), 'rate_limit' => (int) $d['rate_limit'],
            'allowed_ips' => $ips->all() ?: null, 'expires_at' => filled($d['expires_at'] ?? null) ? \Illuminate\Support\Carbon::parse($d['expires_at'])->endOfDay() : null];
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $active = ApiKey::query()->where('establishment_id', $estId)->whereNull('api_app_id')->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
        if ($active >= self::MAX_KEYS) {
            throw ValidationException::withMessages(['name' => __('وصلت إلى حد المفاتيح الفعّالة (:n). ألغِ مفتاحًا لا تستعمله أولًا.', ['n' => self::MAX_KEYS])]);
        }
        $key = new ApiKey($this->data($request) + ['establishment_id' => $estId, 'mode' => 'live', 'created_by' => $request->user()->id]);

        return back()->with('status', __('أُنشئ المفتاح. انسخه الآن، فلن يُعرض مرة أخرى.'))->with('api_key', ['name' => $key->name, 'value' => $key->issue()]);
    }

    public function update(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->own($request, $apiKey);
        abort_if($apiKey->revoked_at, 404);
        $apiKey->update($this->data($request));

        return back()->with('status', __('حُفظ المفتاح «:name».', ['name' => $apiKey->name]));
    }

    /** مفتاح جديد بالإعدادات نفسها، والقديم يتوقف فورًا أو بعد المهلة المختارة حتى يُستبدل في الأنظمة المربوطة */
    public function rotate(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->own($request, $apiKey);
        abort_unless($apiKey->isActive(), 404);
        $grace = (int) $request->validate(['grace' => ['required', 'integer', Rule::in(array_keys(ApiKey::GRACE))]])['grace'];
        $new = $apiKey->replicate(['public_id', 'key_hash', 'key_hint', 'last_used_at', 'last_used_ip', 'revoked_at'])
            ->fill(['rotated_from_id' => $apiKey->id, 'created_by' => $request->user()->id]);
        $value = $new->issue();
        $grace === 0 ? $apiKey->update(['revoked_at' => now()]) : $apiKey->update(['expires_at' => min($apiKey->expires_at ?? now()->addHours($grace), now()->addHours($grace))]);

        return back()->with('status', $grace === 0 ? __('أُنشئ مفتاح جديد وأُلغي القديم. انسخ الجديد الآن، فلن يُعرض مرة أخرى.')
            : __('أُنشئ مفتاح جديد، ويتوقف القديم :when. انسخ الجديد الآن، فلن يُعرض مرة أخرى.', ['when' => __(ApiKey::GRACE[$grace])]))
            ->with('api_key', ['name' => $new->name, 'value' => $value]);
    }

    public function revoke(Request $request, ApiKey $apiKey): RedirectResponse
    {
        $this->own($request, $apiKey);
        $apiKey->update(['revoked_at' => $apiKey->revoked_at ?? now()]);

        return back()->with('status', __('أُلغي المفتاح «:name»، وتُرفض الطلبات به من الآن.', ['name' => $apiKey->name]));
    }
}
