<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\ZatcaEgsUnit;
use App\Zatca\Onboarding;
use App\Zatca\Reporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** الفوترة الإلكترونية (المرحلة الثانية): ربط كل فرع ببوابة فاتورة، ومتابعة إرسال الفواتير */
class ZatcaController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $branches = Branch::with('zatcaEgs')->where('establishment_id', $est->id)->orderBy('code')->get();
        $counts = DB::table('invoices')->where('establishment_id', $est->id)
            ->selectRaw('branch_id, zatca_status, COUNT(*) n')->groupBy('branch_id', 'zatca_status')->get()
            ->groupBy('branch_id')->map(fn ($rows) => $rows->pluck('n', 'zatca_status'));

        return view('zatca', [
            'est' => $est,
            'branches' => $branches,
            'missing' => $branches->mapWithKeys(fn ($b) => [$b->id => Onboarding::missingItems($b->setRelation('establishment', $est))]),
            'counts' => $counts,
            'attention' => Invoice::with('branch:id,public_id,code')->where('establishment_id', $est->id)
                ->whereIn('zatca_status', ['rejected', ...Reporter::PENDING])->orderByRaw("zatca_status = 'rejected' desc")->latest('id')->limit(15)->get(),
            'checks' => session('zatca_checks'),
        ]);
    }

    public function prepare(Request $request, Branch $branch, Onboarding $onboarding): RedirectResponse
    {
        $this->own($request, $branch->establishment_id);
        $data = $request->validate(['environment' => ['required', Rule::in(array_keys(ZatcaEgsUnit::environments()))]]);
        $this->once($branch->id, fn () => $onboarding->prepare($branch, $data['environment']));

        return back()->with('status', __('تم تجهيز وحدة الفرع «:branch» على :environment. أدخل رمز OTP من بوابة فاتورة.', ['branch' => $branch->name, 'environment' => __(ZatcaEgsUnit::ENVIRONMENTS[$data['environment']])]));
    }

    public function otp(Request $request, ZatcaEgsUnit $egs, Onboarding $onboarding): RedirectResponse
    {
        $this->own($request, $egs->establishment_id);
        $data = $request->validate(['otp' => ['required', 'string']]);
        $this->once($egs->branch_id, fn () => $onboarding->otp($egs->refresh(), trim($data['otp'])));

        return back()->with('status', __('تم استلام شهادة الامتثال. شغّل فحوصات الامتثال الآن.'));
    }

    public function checks(Request $request, ZatcaEgsUnit $egs, Onboarding $onboarding): RedirectResponse
    {
        $this->own($request, $egs->establishment_id);
        $results = $this->once($egs->branch_id, fn () => $onboarding->complianceChecks($egs->refresh()));
        $ok = collect($results)->every('ok');

        return back()->with('zatca_checks', ['egs' => $egs->id, 'results' => $results])
            ->with($ok ? 'status' : 'error', $ok ? __('نجحت كل فحوصات الامتثال (6/6). فعّل الفرع.') : __('بعض الفحوصات فشلت — راجع التفاصيل.'));
    }

    public function activate(Request $request, ZatcaEgsUnit $egs, Onboarding $onboarding): RedirectResponse
    {
        $this->own($request, $egs->establishment_id);
        $this->once($egs->branch_id, fn () => $onboarding->activate($egs->refresh()));

        return back()->with('status', __('تم تفعيل الفوترة الإلكترونية للفرع. كل فاتورة جديدة تُوقَّع وتُرسل إلى الهيئة تلقائيًا.'));
    }

    /** تعطيل / إعادة تفعيل / إعادة التسجيل من البداية */
    public function state(Request $request, ZatcaEgsUnit $egs, string $action, Onboarding $onboarding): RedirectResponse
    {
        $this->own($request, $egs->establishment_id);
        $this->once($egs->branch_id, fn () => match ($action) {
            'deactivate' => $onboarding->deactivate($egs->refresh()),
            'reactivate' => $onboarding->reactivate($egs->refresh()),
            'reset' => $onboarding->reset($egs->refresh()),
        });

        return back()->with('status', ['deactivate' => __('تم تعطيل الفرع؛ الفواتير الجديدة تعود إلى المرحلة الأولى.'), 'reactivate' => __('تمت إعادة التفعيل.'), 'reset' => __('تمت إعادة ضبط التسجيل؛ ابدأ من جديد.')][$action]);
    }

    /**
     * خطوة ربط واحدة لكل فرع في الوقت نفسه: الضغط مرتين (أو من جهازين) لا يرسل الطلب إلى الهيئة مرتين،
     * والخطوة تقرأ حالة الوحدة من جديد داخل القفل فترفض ما اكتمل.
     */
    private function once(int $branchId, callable $step): mixed
    {
        $lock = Cache::lock('zatca-onboarding:'.$branchId, 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['egs' => __('طلب الربط مع الهيئة قيد التنفيذ لهذا الفرع؛ انتظر حتى يكتمل.')]);
        }
        try {
            return $step();
        } finally {
            $lock->release();
        }
    }

    /** إرسال كل الفواتير المعلّقة الآن (بدل انتظار الجدولة كل دقيقة) */
    public function run(Request $request, Reporter $reporter): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        Invoice::where('establishment_id', $request->user()->establishment_id)->whereIn('zatca_status', Reporter::PENDING)->update(['zatca_next_attempt_at' => null]);
        $stats = $reporter->run(200);

        return back()->with('status', __('أُرسلت :sent فاتورة: :accepted مقبولة و:failed لم تُقبل.', ['sent' => $stats['sent'], 'accepted' => $stats['accepted'], 'failed' => $stats['failed']]));
    }

    /** XML الموقّع كما انرسل للهيئة */
    public function xml(Request $request, Invoice $invoice): Response
    {
        $this->own($request, $invoice->establishment_id, 'sell');
        abort_unless($invoice->zatca_xml, 404);

        return response(base64_decode($invoice->zatca_xml), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.xml"',
        ]);
    }

    /** إعادة إرسال فاتورة معلّقة أو مرفوضة الآن */
    public function resubmit(Request $request, Invoice $invoice, Reporter $reporter): RedirectResponse
    {
        $this->own($request, $invoice->establishment_id);
        abort_unless($invoice->zatca_xml && in_array($invoice->zatca_status, ['rejected', ...Reporter::PENDING], true), 422);
        $invoice->forceFill([
            'zatca_status' => $invoice->zatca_status === 'rejected' ? ($invoice->type === 'standard' ? 'pending_clearance' : 'pending_report') : $invoice->zatca_status,
            'zatca_next_attempt_at' => null,
        ])->save();
        $result = $reporter->submit($invoice->fresh());
        [$label] = Invoice::ZATCA_STATUSES[$result ?? $invoice->fresh()->zatca_status] ?? [$result];

        return back()->with($result && ! in_array($result, ['rejected', ...Reporter::PENDING], true) ? 'status' : 'error',
            $result ? __('نتيجة الإرسال: :label.', ['label' => __($label)]) : __('لم تُرسل: وحدة الفرع غير مفعّلة.'));
    }

    private function own(Request $request, int $estId, string $permission = 'settings'): void
    {
        abort_unless($request->user()->can($permission) && $estId === $request->user()->establishment_id, 403);
    }
}
