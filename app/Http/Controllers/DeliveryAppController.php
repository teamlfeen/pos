<?php

namespace App\Http\Controllers;

use App\Delivery\DeliveryApps;
use App\Models\Branch;
use App\Models\DeliveryChannel;
use App\Models\DeliveryItemLink;
use App\Models\FinancialAccount;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** إعدادات تطبيقات التوصيل (TAS-3065): حساب لكل منصة في كل فرع، وربط الأصناف، وتسوية المستحقات */
class DeliveryAppController extends Controller
{
    /** مفاتيح الربط لكل طريقة؛ الفارغ عند التعديل يُبقي القيمة المحفوظة */
    private const KEYS = [
        'deliverect' => ['client_id', 'client_secret', 'account_id', 'location_id', 'hmac_secret'],
        'direct' => ['callback_url'],
    ];

    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;

        return view('settings.delivery-apps', [
            'channels' => DeliveryChannel::query()->with('branch:id,name', 'account')->where('establishment_id', $est)->orderBy('branch_id')->orderBy('platform')->get(),
            'branches' => Branch::query()->where('establishment_id', $est)->orderBy('name')->get(['id', 'name']),
            'accounts' => FinancialAccount::query()->where(['establishment_id' => $est, 'is_active' => true])->whereIn('type', ['delivery', 'bnpl', 'bank', 'wallet'])->orderBy('type')->orderBy('name')->get(),
            'banks' => FinancialAccount::query()->where(['establishment_id' => $est, 'is_active' => true])->whereIn('type', ['bank', 'wallet', 'cash'])
                ->orderByRaw("CASE type WHEN 'bank' THEN 0 WHEN 'wallet' THEN 1 ELSE 2 END")->orderBy('name')->get(), // التسوية تصل البنك غالبًا
            'links' => DeliveryItemLink::query()->with('product:id,name')->where('establishment_id', $est)->orderBy('platform')->orderBy('external_id')->get(),
            'products' => Product::query()->where(['establishment_id' => $est, 'is_active' => true])->orderBy('name')->get(['id', 'name', 'sku']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $creds = $this->credentials($request, $data['connector'], []);
        if ($data['connector'] === 'direct') {
            $creds['secret'] = Str::random(40);
        }
        $data['financial_account_id'] ??= $this->platformAccount($request->user()->establishment_id, $data['platform'])->id;
        $channel = DeliveryChannel::create($data + ['establishment_id' => $request->user()->establishment_id, 'credentials' => $creds]);

        return redirect()->route('restaurant.delivery-apps.index')->with('status', __('أُضيف حساب :platform. انسخ رابط استقبال الطلبات وأرسله إلى :connector.', [
            'platform' => $channel->label(), 'connector' => $channel->connector === 'deliverect' ? 'Deliverect' : $channel->label(),
        ]));
    }

    public function update(Request $request, DeliveryChannel $channel): RedirectResponse
    {
        $this->own($request, $channel);
        $data = $this->validated($request, $channel);
        $creds = $this->credentials($request, $data['connector'], (array) $channel->credentials);
        if ($data['connector'] === 'direct' && empty($creds['secret'])) {
            $creds['secret'] = Str::random(40);
        }
        $channel->update($data + ['credentials' => $creds]);

        return redirect()->route('restaurant.delivery-apps.index')->with('status', __('حُفظ حساب :platform.', ['platform' => $channel->label()]));
    }

    public function destroy(Request $request, DeliveryChannel $channel): RedirectResponse
    {
        $this->own($request, $channel);
        if ($channel->orders()->exists()) {
            $channel->update(['is_active' => false]);

            return redirect()->route('restaurant.delivery-apps.index')->with('status', __('أُوقف حساب :platform، وبقيت طلباته في السجل.', ['platform' => $channel->label()]));
        }
        $channel->delete();

        return redirect()->route('restaurant.delivery-apps.index')->with('status', __('حُذف حساب :platform.', ['platform' => $channel->label()]));
    }

    /** رمز جديد لرابط الاستقبال وسر جديد للتوقيع (إذا تسرّب الرابط) */
    public function rotate(Request $request, DeliveryChannel $channel): RedirectResponse
    {
        $this->own($request, $channel);
        $creds = (array) $channel->credentials;
        if ($channel->connector === 'direct') {
            $creds['secret'] = Str::random(40);
        }
        $channel->forceFill(['webhook_token' => Str::random(48), 'credentials' => $creds])->save();

        return redirect()->route('restaurant.delivery-apps.index')->with('status', __('تغيّر رابط استقبال الطلبات. أرسل الجديد إلى :platform، فالقديم لم يعد يعمل.', ['platform' => $channel->label()]));
    }

    public function link(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment_id;
        $data = $request->validate([
            'platform' => ['required', Rule::in(array_keys(DeliveryChannel::PLATFORMS))], 'external_id' => ['required', 'string', 'max:80'],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('establishment_id', $est)],
        ]);
        app(DeliveryApps::class)->link($est, $data['platform'], trim($data['external_id']), (int) $data['product_id']);

        return redirect()->route('restaurant.delivery-apps.index', ['#links'])->with('status', __('حُفظ ربط الصنف.'));
    }

    public function unlink(Request $request, DeliveryItemLink $link): RedirectResponse
    {
        abort_unless($link->establishment_id === $request->user()->establishment_id, 404);
        $link->delete();

        return redirect()->route('restaurant.delivery-apps.index', ['#links'])->with('status', __('حُذف ربط الصنف.'));
    }

    public function settle(Request $request, DeliveryChannel $channel, DeliveryApps $apps): RedirectResponse
    {
        $this->own($request, $channel);
        $data = $request->validate([
            'to_account_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'min:0.01'], 'commission' => ['nullable', 'numeric', 'min:0'],
            'date' => ['nullable', 'date'], 'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $t = $apps->settle($channel, $request->user(), $data);

        return redirect()->route('restaurant.delivery-apps.index')->with('status', __('سُجّلت تسوية :platform بالتحويل :n.', ['platform' => $channel->label(), 'n' => $t->number]));
    }

    private function validated(Request $request, ?DeliveryChannel $channel = null): array
    {
        $est = $request->user()->establishment_id;
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('establishment_id', $est)],
            'platform' => ['required', Rule::in(array_keys(DeliveryChannel::PLATFORMS)),
                Rule::unique('delivery_channels', 'platform')->where('branch_id', $request->integer('branch_id'))->ignore($channel?->id)],
            'connector' => ['required', Rule::in(array_keys(DeliveryChannel::CONNECTORS))],
            'store_ref' => [Rule::requiredIf($request->input('connector') === 'deliverect'), 'nullable', 'string', 'max:80'],
            'financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('establishment_id', $est)],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'prep_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'auto_accept' => ['boolean'], 'is_active' => ['boolean'],
            'callback_url' => ['nullable', 'url:https', 'max:300'],
            'sandbox' => ['boolean'],
        ], [], ['store_ref' => __('رقم المتجر لدى المنصة'), 'platform' => __('المنصة')]);
        $data['commission_rate'] = (float) ($data['commission_rate'] ?? 0);
        $data['auto_accept'] = (bool) ($data['auto_accept'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        unset($data['callback_url'], $data['sandbox']);

        return $data;
    }

    private function credentials(Request $request, string $connector, array $old): array
    {
        $creds = array_intersect_key($old, array_flip([...self::KEYS[$connector], 'secret', 'sandbox']));
        foreach (self::KEYS[$connector] as $k) {
            $v = trim((string) $request->input($k, ''));
            if ($v !== '') {
                $creds[$k] = mb_substr($v, 0, 300);
            } elseif ($k === 'callback_url' && $request->has($k)) {
                unset($creds[$k]);
            }
        }
        if ($connector === 'deliverect') {
            $creds['sandbox'] = $request->boolean('sandbox');
        }

        return $creds;
    }

    /** حساب مستحقات المنصة (يُنشأ أول مرة باسمها) */
    private function platformAccount(int $establishmentId, string $platform): FinancialAccount
    {
        return FinancialAccount::query()->firstOrCreate(
            ['establishment_id' => $establishmentId, 'type' => 'delivery', 'name' => __('مستحقات :platform', ['platform' => DeliveryChannel::name($platform)])],
            ['is_active' => true],
        );
    }

    private function own(Request $request, DeliveryChannel $channel): void
    {
        abort_unless($channel->establishment_id === $request->user()->establishment_id, 404);
    }
}
