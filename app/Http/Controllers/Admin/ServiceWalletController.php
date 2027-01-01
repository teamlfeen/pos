<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\StoreScope;
use App\Models\Establishment;
use App\Models\ServiceWallet;
use App\Models\ServiceWalletEntry;
use App\Platform\ServiceBalance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** رصيد الخدمات للمنشآت في لوحة المنصة (TAS-3762): الأرصدة، وحركات كل منشأة، والتعديل اليدوي بسبب، والشحن بتحويل بنكي، والاسترداد */
class ServiceWalletController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $month = now(config('app.display_timezone'))->startOfMonth()->setTimezone(config('app.timezone'));
        $sum = fn ($types, bool $credit) => round(abs((float) StoreScope::apply(ServiceWalletEntry::query(), 'establishment')->whereIn('type', $types)->where('amount', $credit ? '>' : '<', 0)->where('created_at', '>=', $month)->sum('amount')), 2);

        return view('admin.service-wallets', [
            'wallets' => StoreScope::apply(ServiceWallet::query(), 'establishment')->with('establishment:id,name,public_id')
                ->when($q !== '', fn ($b) => $b->whereHas('establishment', fn ($e) => $e->where('name', 'like', "%{$q}%")))
                ->orderByDesc('balance')->orderBy('id')->paginate(25)->withQueryString(),
            'stats' => [
                'balance' => round((float) StoreScope::apply(ServiceWallet::query(), 'establishment')->sum('balance'), 2),
                'wallets' => StoreScope::apply(ServiceWallet::query(), 'establishment')->where('balance', '>', 0)->count(),
                'topups' => $sum(['topup', 'transfer'], true),
                'spent' => $sum(['subscription', 'addon', 'shipment', 'messages', 'ai', 'service'], false),
            ],
            'q' => $q,
        ]);
    }

    public function show(Request $request, Establishment $store): View
    {
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(ServiceWalletEntry::TYPES))]])['type'] ?? null;

        return view('admin.service-wallet', [
            'store' => $store,
            'wallet' => ServiceBalance::wallet($store),
            'storeAvailable' => ServiceBalance::storeAvailable($store),
            'entries' => ServiceWalletEntry::query()->where('establishment_id', $store->id)->when($type, fn ($q, $t) => $q->where('type', $t))
                ->with('user:id,name')->latest('id')->paginate(30)->withQueryString(),
            'type' => $type,
        ]);
    }

    /** تعديل بسبب (موجب أو سالب)، أو شحن بتحويل بنكي مع مرجعه */
    public function adjust(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['bank', 'adjust'])],
            'amount' => ['required', 'numeric', 'not_in:0', 'min:-100000', 'max:100000'],
            'reference' => ['required_if:kind,bank', 'nullable', 'string', 'max:100'],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ], [], ['amount' => __('المبلغ'), 'note' => __('السبب'), 'reference' => __('مرجع التحويل')]);
        if ($data['kind'] === 'bank' && $data['amount'] < 0) {
            return back()->withErrors(['amount' => __('الشحن بتحويل بنكي مبلغ موجب.')])->withInput();
        }
        ServiceBalance::adjust($store, (float) $data['amount'], trim($data['note']), auth('platform')->user()?->name, $data['reference'] ?? null, $data['kind'] === 'bank');

        return back()->with('status', __('حُدّث رصيد الخدمات: :amount ريال.', ['amount' => number_format(ServiceBalance::balance($store), 2)]));
    }

    /** رد خصم (كله أو بعضه) إلى رصيد المنشأة */
    public function refund(Request $request, Establishment $store, ServiceWalletEntry $entry): RedirectResponse
    {
        abort_unless($entry->establishment_id === $store->id, 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ], [], ['amount' => __('المبلغ'), 'note' => __('السبب')]);
        try {
            ServiceBalance::refund($entry, (float) $data['amount'], trim($data['note']), auth('platform')->user()?->name);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()]);
        }

        return back()->with('status', __('رُدّ :amount ريال إلى رصيد الخدمات.', ['amount' => number_format((float) $data['amount'], 2)]));
    }
}
