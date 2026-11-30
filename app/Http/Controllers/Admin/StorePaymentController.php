<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Services\StoreApproval;
use App\Services\StorePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * مدفوعات المتاجر الإلكترونية في لوحة المنصة (TAS-2771): التسويات المستحقة وتنفيذها، وأرصدة المحافظ،
 * والعمولات ومدة الحجز ويوم التسوية، ومفاتيح تابي وتمارا لحساب المنصة.
 */
class StorePaymentController extends Controller
{
    public const TABS = ['approvals' => 'اعتماد المتاجر', 'payouts' => 'التسويات', 'wallets' => 'أرصدة المنشآت', 'payments' => 'مدفوعات العملاء', 'settings' => 'الإعداد'];

    public function index(Request $request): View
    {
        $pendingCount = OnlineStore::where('payments_status', 'pending')->count();
        // تفتح على طلبات الاعتماد حين يوجد طلب ينتظر، وإلا على التسويات
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : ($pendingCount ? 'approvals' : 'payouts');
        $status = array_key_exists((string) $request->query('status'), StoreApproval::STATUSES) ? $request->query('status') : null;
        $now = now();

        return view('admin.store-payments', [
            'tab' => $tab,
            'settings' => StorePayments::platform(),
            'totals' => [
                'pending' => (float) StoreWalletEntry::whereNull('store_payout_id')->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '>', $now))->sum('amount'),
                'available' => (float) StoreWalletEntry::whereNull('store_payout_id')->whereNotNull('available_at')->where('available_at', '<=', $now)->sum('amount'),
                'due' => (float) StorePayout::where('status', 'pending')->sum('net'),
                'fees' => (float) -StoreWalletEntry::whereIn('kind', ['fee', 'fee_refund'])->sum('amount'),
            ],
            'pendingCount' => $pendingCount,
            'status' => $status,
            'stores' => $tab === 'approvals' ? OnlineStore::with(['establishment:id,public_id,name,cr_number,vat_number,settings', 'paymentReviews' => fn ($q) => $q->with('user:id,name', 'admin:id,name')->latest('id')])
                ->whereNotNull('payments_status')->when($status, fn ($q) => $q->where('payments_status', $status))
                ->orderByRaw("CASE payments_status WHEN 'pending' THEN 0 ELSE 1 END")->orderByDesc('payments_requested_at')->paginate(30)->withQueryString() : null,
            'payouts' => $tab === 'payouts' ? StorePayout::with('establishment:id,public_id,name')->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(30)->withQueryString() : null,
            'wallets' => $tab === 'wallets' ? Establishment::whereIn('id', StoreWalletEntry::distinct()->pluck('establishment_id'))->orderBy('name')->get(['id', 'public_id', 'name', 'settings'])
                ->map(fn ($e) => ['est' => $e, 'b' => StorePayments::balances($e->id), 'account' => StorePayments::payoutAccount($e->id)]) : null,
            'payments' => $tab === 'payments' ? OnlinePayment::with('establishment:id,public_id,name', 'order:id,public_id,number')->where('purpose', 'store_order')->latest('id')->paginate(40)->withQueryString() : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'card_fee_percent' => ['required', 'numeric', 'min:0', 'max:20'],
            'card_fee_fixed' => ['required', 'numeric', 'min:0', 'max:100'],
            'bnpl_fee_percent' => ['required', 'numeric', 'min:0', 'max:30'],
            'hold_days' => ['required', 'integer', 'min:0', 'max:60'],
            'payout_weekday' => ['required', 'integer', Rule::in(range(0, 6))],
            'tabby.secret_key' => ['nullable', 'string', 'max:600'],
            'tabby.merchant_code' => ['nullable', 'string', 'max:120'],
            'tamara.token' => ['nullable', 'string', 'max:2000'],
            'tamara.notification_key' => ['nullable', 'string', 'max:600'],
        ]);
        $old = PlatformSetting::get('store_payments');
        $out = array_map('floatval', array_intersect_key($data, array_flip(['card_fee_percent', 'card_fee_fixed', 'bnpl_fee_percent'])))
            + ['hold_days' => (int) $data['hold_days'], 'payout_weekday' => (int) $data['payout_weekday']];
        foreach (['tabby' => ['secret_key' => true, 'merchant_code' => false], 'tamara' => ['token' => true, 'notification_key' => true]] as $p => $fields) {
            $out[$p] = ['live' => $request->boolean($p.'.live')];
            foreach ($fields as $k => $secret) {
                $v = trim((string) data_get($data, $p.'.'.$k));
                $out[$p][$k] = $v === '' ? ($request->boolean($p.'.remove') ? null : ($old[$p][$k] ?? null)) : ($secret ? 'enc:'.Crypt::encryptString($v) : $v);
            }
        }
        PlatformSetting::put('store_payments', $out);

        return back()->with('status', 'تم حفظ إعداد مدفوعات المتاجر.');
    }

    /** إنشاء التسويات المستحقة الآن (بدل انتظار يوم التسوية) */
    /** قرار اعتماد المتجر للدفع الإلكتروني بحساب المنصة: اعتماد، أو رفض أو إيقاف بسبب (TAS-2774) */
    public function review(Request $request, OnlineStore $store, StoreApproval $approval): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['approved', 'rejected', 'suspended'])], 'reason' => ['nullable', 'string', 'max:500']]);
        $approval->decide($store, $data['action'], $data['reason'] ?? null, auth('platform')->id());

        return back()->with('status', match ($data['action']) {
            'approved' => 'اعتُمد «'.$store->name.'»، وتظهر طرق الدفع الإلكتروني لعملائه الآن.',
            'rejected' => 'رُفض طلب «'.$store->name.'»، وأُبلغ التاجر بالسبب.',
            default => 'أُوقف الدفع الإلكتروني في «'.$store->name.'»، وبقي الدفع عند الاستلام.',
        });
    }

    public function prepare(StorePayments $payments): RedirectResponse
    {
        $n = $payments->preparePayouts();

        return redirect()->route('admin.store-payments.index', ['tab' => 'payouts'])->with('status', $n ? "أُنشئت {$n} تسوية مستحقة." : 'لا توجد أرصدة متاحة لمنشآت حددت حساب الاستلام.');
    }

    /** تنفيذ التسوية بعد التحويل البنكي: رقم الحوالة، ويُسجَّل سند التحويل في دفاتر المنشأة */
    public function pay(Request $request, StorePayout $payout, StorePayments $payments): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:80']], [], ['reference' => 'رقم الحوالة']);
        try {
            $payments->markPaid($payout, $data['reference'], auth('platform')->id());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('status', "نُفّذت التسوية {$payout->number}.");
    }

    public function cancel(StorePayout $payout): RedirectResponse
    {
        abort_unless($payout->status === 'pending', 404);
        StoreWalletEntry::where('store_payout_id', $payout->id)->update(['store_payout_id' => null]);
        $payout->update(['status' => 'cancelled']);

        return back()->with('status', "أُلغيت التسوية {$payout->number}، وعادت حركاتها إلى الرصيد المتاح.");
    }

    public function show(StorePayout $payout): View
    {
        return view('store-payout', ['payout' => $payout->load('entries.order:id,public_id,number', 'establishment'), 'admin' => true]);
    }
}
