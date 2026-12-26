<?php

namespace App\Http\Controllers;

use App\Models\ApiApp;
use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\PublicApi\OAuthApps;
use App\PublicApi\Scopes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * الإعدادات ← الواجهة البرمجية ← التطبيقات (TAS-3371، المرحلة 5): التطبيقات المتصلة بالمنشأة وإلغاء ربطها،
 * وتطبيقات المطوّر نفسه (التسجيل، وروابط الرجوع، والنطاقات، وتدوير السر، والحذف).
 */
class ApiAppController extends Controller
{
    public function __construct(private readonly OAuthApps $oauth) {}

    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $connections = ApiKey::query()->where('establishment_id', $estId)->whereNotNull('api_app_id')->whereNull('revoked_at')
            ->with(['app:id,public_id,name,description,website', 'creator:id,name'])->orderByDesc('id')->get();
        $stats = ApiRequest::query()->where('establishment_id', $estId)->where('created_at', '>=', now()->subDay())->whereIn('api_key_id', $connections->pluck('id'))
            ->selectRaw('api_key_id, COUNT(*) AS total')->groupBy('api_key_id')->pluck('total', 'api_key_id');
        $apps = ApiApp::query()->where('establishment_id', $estId)->withCount(['connections' => fn ($q) => $q->whereNull('revoked_at')])->orderByDesc('id')->get();

        return view('developers.apps', ['connections' => $connections, 'stats' => $stats, 'apps' => $apps, 'scopes' => Scopes::ALL,
            'authorizeUrl' => route('oauth-apps.authorize'), 'tokenUrl' => route('oauth-apps.token')]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$app, $secret] = $this->oauth->register($request->user(), $request->all());

        return back()->with('status', __('سُجّل التطبيق. انسخ السر الآن، فلن يُعرض مرة أخرى.'))
            ->with('app_secret', ['name' => $app->name, 'client_id' => $app->client_id, 'value' => $secret]);
    }

    public function update(Request $request, ApiApp $app): RedirectResponse
    {
        $this->own($request, $app);
        $this->oauth->update($app, $request->all());

        return back()->with('status', __('حُفظ التطبيق.'));
    }

    public function secret(Request $request, ApiApp $app): RedirectResponse
    {
        $this->own($request, $app);

        return back()->with('status', __('أُنشئ سر جديد، وتوقف السر السابق.'))
            ->with('app_secret', ['name' => $app->name, 'client_id' => $app->client_id, 'value' => $app->issueSecret()]);
    }

    public function destroy(Request $request, ApiApp $app): RedirectResponse
    {
        $this->own($request, $app);
        $this->oauth->delete($app);

        return back()->with('status', __('حُذف التطبيق، وأُلغي ربطه بكل المنشآت.'));
    }

    public function disconnect(Request $request, ApiKey $apiKey): RedirectResponse
    {
        abort_unless((int) $apiKey->establishment_id === (int) $request->user()->establishment_id && $apiKey->api_app_id && ! $apiKey->revoked_at, 404);
        $this->oauth->disconnect($apiKey);

        return back()->with('status', __('أُلغي ربط «:name». لم يعد يصل إلى بيانات المنشأة.', ['name' => $apiKey->name]));
    }

    private function own(Request $request, ApiApp $app): void
    {
        abort_unless((int) $app->establishment_id === (int) $request->user()->establishment_id, 404);
    }
}
