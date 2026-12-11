<?php

namespace App\Http\Controllers;

use App\Models\ApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\PublicApi\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Webhooks في الإعدادات (TAS-3371، المرحلة 3): نقاط الاستقبال بأحداثها، وسرّ التوقيع (يُعرض عند الطلب ويُدوَّر)،
 * والإيقاف والتفعيل، وحدث ping تجريبي، وسجل الإرسال بإعادة الإرسال اليدوية.
 */
class WebhookController extends Controller
{
    private function own(Request $request, ApiWebhook $webhook): void
    {
        abort_unless($webhook->establishment_id === $request->user()->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $hooks = ApiWebhook::query()->where('establishment_id', $estId)->orderByDesc('id')->get();
        $stats = ApiWebhookDelivery::query()->whereIn('api_webhook_id', $hooks->pluck('id'))->where('created_at', '>=', now()->subDay())
            ->selectRaw("api_webhook_id, COUNT(*) AS total, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending")
            ->groupBy('api_webhook_id')->get()->keyBy('api_webhook_id');

        return view('developers.webhooks', ['hooks' => $hooks, 'stats' => $stats, 'events' => Webhooks::EVENTS, 'groups' => Webhooks::GROUPS]);
    }

    public function deliveries(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $f = $request->validate(['webhook' => ['nullable', 'string', 'max:20'], 'status' => ['nullable', Rule::in(array_keys(ApiWebhookDelivery::STATUSES))],
            'type' => ['nullable', 'string', 'max:40'], 'q' => ['nullable', 'string', 'max:40']]);
        $hooks = ApiWebhook::query()->where('establishment_id', $estId)->orderByDesc('id')->get(['id', 'public_id', 'url', 'description']);
        $rows = ApiWebhookDelivery::query()->whereIn('api_webhook_id', $hooks->pluck('id'))->with(['webhook:id,public_id,url,description', 'event'])
            ->when(filled($f['webhook'] ?? null), fn ($q) => $q->where('api_webhook_id', $hooks->firstWhere('public_id', $f['webhook'])?->id ?? 0))
            ->when(filled($f['status'] ?? null), fn ($q) => $q->where('status', $f['status']))
            ->when(filled($f['type'] ?? null), fn ($q) => $q->whereHas('event', fn ($e) => $e->where('type', $f['type'])))
            ->when(filled($f['q'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('public_id', trim($f['q']))->orWhereHas('event', fn ($e) => $e->where('public_id', trim($f['q'])))))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('developers.deliveries', ['rows' => $rows, 'hooks' => $hooks, 'f' => $f, 'events' => Webhooks::EVENTS]);
    }

    private function data(Request $request): array
    {
        return Webhooks::endpointData($request->only(['url', 'description', 'events']));
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        if (ApiWebhook::query()->where('establishment_id', $estId)->count() >= ApiWebhook::MAX) {
            throw ValidationException::withMessages(['url' => __('وصلت إلى حد نقاط الاستقبال (:n). احذف نقطة لا تستعملها أولًا.', ['n' => ApiWebhook::MAX])]);
        }
        $hook = ApiWebhook::create($this->data($request) + ['establishment_id' => $estId, 'secret' => ApiWebhook::newSecret(), 'created_by' => $request->user()->id]);
        Webhooks::forget();

        return back()->with('status', __('أُضيفت نقطة الاستقبال. تحقق من التوقيع بسرّها في الخادم المستقبِل.'))
            ->with('webhook_secret', ['url' => $hook->url, 'value' => $hook->secret]);
    }

    public function update(Request $request, ApiWebhook $webhook): RedirectResponse
    {
        $this->own($request, $webhook);
        $webhook->update($this->data($request));
        Webhooks::forget();

        return back()->with('status', __('حُفظت نقطة الاستقبال.'));
    }

    /** الإيقاف اليدوي والتفعيل؛ التفعيل يبدأ سلسلة فشل جديدة */
    public function toggle(Request $request, ApiWebhook $webhook): RedirectResponse
    {
        $this->own($request, $webhook);
        $on = ! $webhook->is_active;
        $webhook->update(['is_active' => $on, 'disabled_reason' => $on ? null : 'manual', 'failing_since' => null]);
        Webhooks::forget();

        return back()->with('status', $on ? __('فُعّلت نقطة الاستقبال.') : __('أُوقفت نقطة الاستقبال، ولن تُرسل إليها أحداث جديدة.'));
    }

    public function secret(Request $request, ApiWebhook $webhook): RedirectResponse
    {
        $this->own($request, $webhook);

        return back()->with('webhook_secret', ['url' => $webhook->url, 'value' => $webhook->secret]);
    }

    /** سرّ جديد فورًا: حدّثه في الخادم المستقبِل، فالتوقيعات التالية به */
    public function rotate(Request $request, ApiWebhook $webhook): RedirectResponse
    {
        $this->own($request, $webhook);
        $webhook->update(['secret' => ApiWebhook::newSecret()]);

        return back()->with('status', __('أُنشئ سرّ توقيع جديد، والإرسالات التالية موقّعة به.'))->with('webhook_secret', ['url' => $webhook->url, 'value' => $webhook->secret]);
    }

    public function destroy(Request $request, ApiWebhook $webhook): RedirectResponse
    {
        $this->own($request, $webhook);
        $webhook->delete();
        Webhooks::forget();

        return back()->with('status', __('حُذفت نقطة الاستقبال وسجل إرسالها.'));
    }

    public function test(Request $request, ApiWebhook $webhook, Webhooks $webhooks): RedirectResponse
    {
        $this->own($request, $webhook);
        $d = $webhooks->ping($webhook);

        return $d->status === 'succeeded'
            ? back()->with('status', __('وصل الحدث التجريبي، ورد الخادم :code.', ['code' => $d->response_status]))
            : back()->with('error', __('لم يصل الحدث التجريبي: :error', ['error' => $d->error]));
    }

    public function resend(Request $request, ApiWebhookDelivery $delivery, Webhooks $webhooks): RedirectResponse
    {
        abort_unless($delivery->webhook && $delivery->webhook->establishment_id === $request->user()->establishment_id, 404);
        $d = $webhooks->resend($delivery);

        return $d->status === 'succeeded'
            ? back()->with('status', __('أُعيد الإرسال، ورد الخادم :code.', ['code' => $d->response_status]))
            : back()->with('error', __('تعذّرت إعادة الإرسال: :error', ['error' => $d->error]));
    }
}
