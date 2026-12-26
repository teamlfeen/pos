<?php

namespace App\Http\Controllers;

use App\Integrations\Stores\StoreSync;
use App\Models\FinancialAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\StoreIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/** ربط المتاجر الإلكترونية الخارجية (زد، سلة) */
class StoreIntegrationController extends Controller
{
    public function __construct(private readonly StoreSync $sync) {}

    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $integrations = StoreIntegration::where('establishment_id', $est)->get()->keyBy('provider');

        return view('integrations', [
            'integrations' => $integrations,
            'providers' => collect(StoreIntegration::PROVIDERS)->map(fn ($label, $key) => [
                'label' => $label,
                'available' => isset(StoreSync::DRIVERS[$key]),
                'configured' => isset(StoreSync::DRIVERS[$key]) && $this->sync->provider($key)->configured(),
            ]),
            'stores' => OnlineStore::where('establishment_id', $est)->with('location')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $est)->whereIn('type', ['bank', 'wallet'])->orderBy('name')->get(['id', 'name', 'type']),
            'orders' => OnlineOrder::where('establishment_id', $est)->whereNotNull('source')->latest('id')->limit(10)->get(),
        ]);
    }

    /** يحفظ الإعدادات، ومع «ربط» يحوّل التاجر إلى صفحة الموافقة عند المزود */
    public function save(Request $request, string $provider): RedirectResponse
    {
        abort_unless(isset(StoreSync::DRIVERS[$provider]), 404);
        $est = $request->user()->establishment_id;
        $data = $request->validate([
            'online_store_id' => ['required', Rule::exists('online_stores', 'id')->where('establishment_id', $est)],
            'settlement_account_id' => ['nullable', Rule::exists('financial_accounts', 'id')->where('establishment_id', $est)],
            'import_orders' => ['boolean'],
            'sync_stock' => ['boolean'],
        ], [], ['online_store_id' => __('المتجر المحلي')]);

        $integration = StoreIntegration::firstOrNew(['establishment_id' => $est, 'provider' => $provider]);
        $integration->fill($data + ['import_orders' => $request->boolean('import_orders'), 'sync_stock' => $request->boolean('sync_stock')]);
        $integration->webhook_token ??= Str::random(48);
        $integration->save();

        if (! $request->boolean('connect')) {
            return back()->with('status', __('حُفظت إعدادات ربط :provider.', ['provider' => __(StoreIntegration::PROVIDERS[$provider])]));
        }
        if (! $this->sync->provider($provider)->configured()) {
            return back()->withErrors(['connect' => __('أضف بيانات تطبيق :provider (Client ID وClient Secret) في إعدادات الخادم أولًا.', ['provider' => __(StoreIntegration::PROVIDERS[$provider])])]);
        }

        return redirect()->away($this->sync->begin($integration));
    }

    /** العودة من صفحة موافقة المزود */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(isset(StoreSync::DRIVERS[$provider]), 404);
        $integration = StoreIntegration::where('establishment_id', $request->user()->establishment_id)->where('provider', $provider)->firstOrFail();
        // state يمنع تزوير العودة بكود من متجر آخر
        abort_unless(filled($integration->oauth_state) && hash_equals($integration->oauth_state, (string) $request->query('state')), 403, __('رابط الربط غير صالح أو انتهى. ابدأ الربط من جديد.'));
        if ($request->filled('error') || ! $request->filled('code')) {
            $integration->forceFill(['oauth_state' => null, 'last_error' => 'أُلغي الربط من صفحة '.StoreIntegration::PROVIDERS[$provider].'.'])->save();

            return redirect()->route('integrations.index')->withErrors(['connect' => __('لم تكتمل الموافقة على الربط.')]);
        }

        try {
            $this->sync->complete($integration, (string) $request->query('code'));
        } catch (Throwable $e) {
            report($e);
            $integration->forceFill(['status' => 'error', 'oauth_state' => null, 'last_error' => Str::limit($e->getMessage(), 490)])->save();

            return redirect()->route('integrations.index')->withErrors(['connect' => __('تعذّر إكمال الربط: :error', ['error' => Str::limit($e->getMessage(), 200)])]);
        }

        return redirect()->route('integrations.index')->with('status', __('تم ربط متجر :store.', ['store' => $integration->external_store_name ?: __(StoreIntegration::PROVIDERS[$provider])]));
    }

    public function syncStock(Request $request, string $provider): RedirectResponse
    {
        $integration = StoreIntegration::where('establishment_id', $request->user()->establishment_id)->where('provider', $provider)->firstOrFail();
        if (! $integration->connected()) {
            return back()->withErrors(['connect' => __('المتجر غير مربوط.')]);
        }
        try {
            $n = $this->sync->pushStock($integration);
        } catch (Throwable $e) {
            return back()->withErrors(['connect' => __('تعذّر إرسال المخزون: :error', ['error' => Str::limit($e->getMessage(), 200)])]);
        }

        return back()->with('status', __('أُرسلت كميات :count صنفًا إلى :provider.', ['count' => $n, 'provider' => __(StoreIntegration::PROVIDERS[$provider])]));
    }

    /** منتجات المتجر الخارجي إلى استيراد بمعاينة (TAS-3771)، ثم شاشة المعاينة نفسها لاستيراد الملفات */
    public function importProducts(Request $request, string $provider): RedirectResponse
    {
        $integration = StoreIntegration::where('establishment_id', $request->user()->establishment_id)->where('provider', $provider)->firstOrFail();
        abort_unless($this->sync->importsProducts($provider), 404);
        if (! $integration->connected()) {
            return back()->withErrors(['connect' => __('المتجر غير مربوط.')]);
        }
        try {
            $import = $this->sync->importProducts($integration, $request->user());
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['connect' => __('تعذّرت قراءة المنتجات من :provider: :error', ['provider' => __(StoreIntegration::PROVIDERS[$provider]), 'error' => Str::limit($e->getMessage(), 200)])]);
        }

        return redirect()->route('imports.show', $import)->with('status', __('قُرئ :count منتجًا من :provider. راجعها ثم نفّذ الاستيراد.', ['count' => $import->total_rows, 'provider' => __(StoreIntegration::PROVIDERS[$provider])]));
    }

    public function disconnect(Request $request, string $provider): RedirectResponse
    {
        $integration = StoreIntegration::where('establishment_id', $request->user()->establishment_id)->where('provider', $provider)->firstOrFail();
        $integration->forceFill(['status' => 'disconnected', 'credentials' => null, 'token_expires_at' => null, 'webhook_token' => Str::random(48)])->save();

        return back()->with('status', __('فُصل الربط مع :provider. الطلبات المستوردة باقية.', ['provider' => __(StoreIntegration::PROVIDERS[$provider])]));
    }

    /** إشعارات المزود (عامة): الرمز السري في الرابط يحدد الربط */
    public function webhook(Request $request, string $provider, string $token): JsonResponse
    {
        $integration = StoreIntegration::where('provider', $provider)->where('webhook_token', $token)->first();
        if (! $integration || $integration->status === 'disconnected') {
            return response()->json(['ok' => false], 404);
        }
        if (! $this->sync->provider($provider)->authentic($request)) {
            return response()->json(['ok' => false], 401);
        }
        $order = $this->sync->importOrder($integration, $request->json()->all());

        return response()->json(['ok' => true, 'order' => $order?->number]);
    }
}
