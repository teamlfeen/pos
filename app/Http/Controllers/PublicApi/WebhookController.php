<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\ApiEvent;
use App\Models\ApiWebhook;
use App\PublicApi\ApiError;
use App\PublicApi\Cursor;
use App\PublicApi\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** نقاط استقبال Webhooks وسجل الأحداث (TAS-3371، المرحلة 3): النطاقان webhooks:read وwebhooks:write */
class WebhookController extends Controller
{
    private function hooks(Request $request)
    {
        return ApiWebhook::query()->where('establishment_id', $this->est($request)->id);
    }

    private function find(Request $request, string $id): ApiWebhook
    {
        return $this->hooks($request)->where('public_id', $id)->first() ?? throw ApiError::notFound('webhook');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->json(Cursor::page($this->hooks($request), $request, fn ($h) => Webhooks::present($h)));
    }

    public function show(Request $request, string $webhook): JsonResponse
    {
        return $this->json(Webhooks::present($this->find($request, $webhook)));
    }

    /** السرّ يُرجع مرة واحدة هنا (ويظهر لاحقًا في الإعدادات لصاحب الصلاحية) */
    public function store(Request $request): JsonResponse
    {
        if ($this->hooks($request)->count() >= ApiWebhook::MAX) {
            throw new ApiError(409, 'invalid_request_error', 'webhook_limit', __('وصلت إلى حد نقاط الاستقبال (:n). احذف نقطة لا تستعملها أولًا.', ['n' => ApiWebhook::MAX]));
        }
        $hook = ApiWebhook::create(Webhooks::endpointData($this->input($request)) + ['establishment_id' => $this->est($request)->id,
            'secret' => ApiWebhook::newSecret(), 'created_by' => $this->key($request)->created_by, 'api_key_id' => $this->key($request)->id]);
        Webhooks::forget();

        return $this->json(Webhooks::present($hook) + ['secret' => $hook->secret], 201);
    }

    /** status=enabled يعيد تشغيل نقطة موقوفة، وdisabled يوقفها */
    public function update(Request $request, string $webhook): JsonResponse
    {
        $hook = $this->find($request, $webhook);
        $in = $this->input($request);
        $status = Validator::make($in, ['status' => ['nullable', Rule::in(['enabled', 'disabled'])]])->validate()['status'] ?? null;
        $hook->fill(Webhooks::endpointData($in, true));
        if ($status) {
            $hook->fill(['is_active' => $status === 'enabled', 'disabled_reason' => $status === 'enabled' ? null : 'manual', 'failing_since' => null]);
        }
        $hook->save();
        Webhooks::forget();

        return $this->json(Webhooks::present($hook));
    }

    public function destroy(Request $request, string $webhook): JsonResponse
    {
        $hook = $this->find($request, $webhook);
        $hook->delete();
        Webhooks::forget();

        return $this->json(['id' => $hook->public_id, 'object' => 'webhook_endpoint', 'deleted' => true]);
    }

    /** الأحداث المسجلة لآخر 30 يومًا (لمنشأة لها نقطة استقبال مشتركة فيها)، و?type= لنوع واحد */
    public function events(Request $request): JsonResponse
    {
        $type = $request->query('type');
        $q = ApiEvent::query()->where('establishment_id', $this->est($request)->id)->when(is_string($type) && $type !== '', fn ($w) => $w->where('type', $type));

        return $this->json(Cursor::page($q, $request, fn ($e) => $e->payload()));
    }

    public function event(Request $request, string $event): JsonResponse
    {
        $e = ApiEvent::query()->where('establishment_id', $this->est($request)->id)->where('public_id', $event)->first() ?? throw ApiError::notFound('event');

        return $this->json($e->payload());
    }
}
