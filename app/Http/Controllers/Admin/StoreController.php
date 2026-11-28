<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Platform\PlanLimits;
use App\Platform\StoreProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** إدارة المتاجر: القائمة، والتفاصيل، والاشتراك، وتسجيل الدفعات، والإيقاف والتشغيل */
class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $state = $request->query('state');
        $stores = Establishment::query()->with(['subscription.plan', 'users' => fn ($u) => $u->where('role', 'owner')])
            ->withCount(['branches', 'users'])
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('vat_number', 'like', "%{$q}%")
                ->orWhereHas('users', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
            ->when($request->filled('plan'), fn ($b) => $b->whereHas('subscription', fn ($s) => $s->where('plan_id', $request->integer('plan'))))
            ->latest('id')->get();
        if ($state) {
            $stores = $stores->filter(fn ($e) => ($e->subscription?->state() ?? 'none') === $state)->values();
        }

        return view('admin.stores', ['stores' => $stores, 'plans' => Plan::orderBy('sort')->get(), 'q' => $q, 'state' => $state]);
    }

    public function show(Establishment $store, PlanLimits $limits): View
    {
        $store->load('subscription.plan', 'subscription.requestedPlan', 'branches');

        return view('admin.store', [
            'store' => $store,
            'sub' => $store->subscription,
            'owner' => $store->users()->where('role', 'owner')->first(),
            'usage' => $limits->usage($store->id),
            'plans' => Plan::orderBy('sort')->get(),
            'payments' => $store->subscriptionPayments()->with('plan', 'recorder')->latest('id')->get(),
            'stats' => [
                'invoices' => DB::table('invoices')->where('establishment_id', $store->id)->where('status', 'issued')->where('kind', 'sale')->count(),
                'sales' => (float) DB::table('invoices')->where('establishment_id', $store->id)->where('status', 'issued')->where('kind', 'sale')->sum('total'),
                'products' => DB::table('products')->where('establishment_id', $store->id)->count(),
                'last_login' => DB::table('users')->where('establishment_id', $store->id)->max('last_login_at'),
            ],
        ]);
    }

    public function store(Request $request, StoreProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'regex:/^05\d{8}$/'],
            'password' => ['required', Password::min(8)],
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
        ], ['phone.regex' => 'اكتب رقم الجوال بالصيغة 05XXXXXXXX.']);
        $owner = $provisioner->create($data, Plan::findOrFail($data['plan_id']), $data['cycle'], $data['trial_days']);

        return redirect()->route('admin.stores.show', $owner->establishment_id)->with('status', 'تم إنشاء المتجر «'.$data['store_name'].'».');
    }

    /** تعديل الاشتراك مباشرة (الباقة، والدورة، والحالة، والتواريخ، والملاحظات) */
    public function subscription(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'status' => ['required', Rule::in(['pending', 'trial', 'active', 'cancelled'])],
            'pay_by' => ['nullable', 'date', 'required_if:status,pending'],
            'trial_ends_at' => ['nullable', 'date', 'required_if:status,trial'],
            'ends_at' => ['nullable', 'date'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ], ['trial_ends_at.required_if' => 'حدد نهاية المهلة.', 'pay_by.required_if' => 'حدد آخر موعد للدفع.']);
        $sub = $store->subscription ?? new Subscription(['establishment_id' => $store->id]);
        $sub->fill($data + ['suspend_reason' => null])->save();

        return back()->with('status', 'تم تحديث الاشتراك.');
    }

    /** تسجيل دفعة: تمدد الفترة من نهايتها الحالية (أو من اليوم إذا انتهت) وتفعّل الاشتراك */
    public function payment(Request $request, Establishment $store): RedirectResponse
    {
        $sub = $store->subscription;
        abort_unless($sub, 404);
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            'periods' => ['required', 'integer', 'min:1', 'max:36'],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'method' => ['required', Rule::in(array_keys(SubscriptionPayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($sub, $store, $data, $request) {
            $sub = Subscription::whereKey($sub->id)->lockForUpdate()->first();
            $from = $sub->status === 'active' && $sub->ends_at && $sub->ends_at->isFuture() ? $sub->ends_at->copy() : now();
            $to = $data['cycle'] === 'yearly' ? $from->copy()->addYearsNoOverflow($data['periods']) : $from->copy()->addMonthsNoOverflow($data['periods']);
            SubscriptionPayment::create($data + [
                'establishment_id' => $store->id, 'period_from' => $from, 'period_to' => $to,
                'recorded_by' => $request->user('platform')->id,
            ]);
            // أول دفعة فعلية تبدأ ضمان الاسترداد، والاشتراك الملغى يعود بدفعة جديدة (والضمان لا يتكرر بعد استرداد سابق)
            $sub->update([
                'plan_id' => $data['plan_id'], 'cycle' => $data['cycle'], 'status' => 'active', 'ends_at' => $to, 'pay_by' => null,
                'suspend_reason' => null, 'requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null,
                'started_at' => $sub->started_at ?? ($data['method'] !== 'free' ? $from : null),
            ] + ($sub->status === 'cancelled' ? ['cancel_requested_at' => null, 'cancel_reason' => null, 'cancel_refund' => false, 'cancelled_at' => null] : []));
        });

        return back()->with('status', 'تم تسجيل الدفعة وتفعيل الاشتراك.');
    }

    /** تنفيذ طلب الإلغاء بالضمان: يُسجَّل المبلغ المحوَّل ومرجعه، ويُلغى الاشتراك فيتوقف الدخول */
    public function refund(Request $request, Establishment $store): RedirectResponse
    {
        $sub = $store->subscription;
        abort_unless($sub && $sub->hasOpenCancellation() && $sub->cancel_refund, 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:'.$sub->paidTotal()],
            'reference' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [], ['amount' => 'المبلغ المسترد', 'reference' => 'مرجع التحويل']);
        $sub->update([
            'status' => 'cancelled', 'cancelled_at' => now(), 'refunded_at' => now(), 'refund_amount' => $data['amount'], 'refund_reference' => $data['reference'],
            'admin_notes' => trim(($sub->admin_notes ? $sub->admin_notes."\n" : '').($data['note'] ?? '')) ?: null,
        ]);

        return back()->with('status', 'تم تسجيل الاسترداد وإلغاء الاشتراك.');
    }

    public function suspend(Request $request, Establishment $store): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        abort_unless($store->subscription, 404);
        $store->subscription->update(['status' => 'suspended', 'suspend_reason' => $data['reason']]);

        return back()->with('status', 'تم إيقاف المتجر. لا يستطيع مستخدموه الدخول إلى النظام.');
    }

    public function resume(Establishment $store): RedirectResponse
    {
        $sub = $store->subscription;
        abort_unless($sub && $sub->status === 'suspended', 404);
        // يعود إلى حالته قبل الإيقاف: فعال إن دفع، وإلا بانتظار الدفع (أو المهلة التي منحها المشرف)
        $paid = $sub->ends_at || $store->subscriptionPayments()->exists();
        $sub->update(['status' => $paid ? 'active' : ($sub->pay_by ? 'pending' : 'trial'), 'suspend_reason' => null]);

        return back()->with('status', 'تم تشغيل المتجر.');
    }
}
