<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\RegisterSession;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Support\Barcode;
use App\Support\DateRange;
use App\Support\InvoicePdf;
use App\Support\SalesPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class RegisterSessionController extends Controller
{
    public function __construct(private readonly RegisterSessionService $sessions) {}

    public function index(Request $request): View
    {
        $branchIds = $request->user()->branchIds();
        $range = DateRange::fromRequest($request);
        $status = $request->query('status');
        $filtered = RegisterSession::whereHas('cashRegister', fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->where(fn ($q) => $q->whereBetween('opened_at', $range->between())->orWhereNull('closed_at'))
            ->when($request->integer('register'), fn ($q, $v) => $q->where('cash_register_id', $v))
            ->when($request->integer('user'), fn ($q, $v) => $q->where('opened_by', $v))
            ->when($status === 'open', fn ($q) => $q->whereNull('closed_at'))
            ->when($status === 'closed', fn ($q) => $q->whereNotNull('closed_at'))
            ->when($status === 'short', fn ($q) => $q->whereColumn('counted_cash', '<', 'expected_cash'))
            ->when($status === 'over', fn ($q) => $q->whereColumn('counted_cash', '>', 'expected_cash'));
        $closed = (clone $filtered)->whereNotNull('closed_at')->get(['expected_cash', 'counted_cash']);
        $diffs = $closed->map(fn ($s) => (float) $s->counted_cash - (float) $s->expected_cash);
        $registers = CashRegister::with('branch')->whereIn('branch_id', $branchIds)->orderBy('branch_id')->get();

        return view('sessions.index', [
            'range' => $range,
            'stats' => [
                'open' => (clone $filtered)->whereNull('closed_at')->count(),
                'closed' => $closed->count(),
                'expected' => (float) $closed->sum('expected_cash'),
                'short' => (float) $diffs->filter(fn ($d) => $d < 0)->sum(),
                'short_n' => $diffs->filter(fn ($d) => $d < -0.004)->count(),
                'over' => (float) $diffs->filter(fn ($d) => $d > 0)->sum(),
            ],
            'registers' => $registers,
            'users' => User::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->get(['id', 'public_id', 'name']),
            'sessions' => (clone $filtered)->with('cashRegister.branch', 'opener', 'closer')->latest('opened_at')->paginate(25)->withQueryString(),
        ]);
    }

    public function open(Request $request, CashRegister $register): RedirectResponse
    {
        abort_unless($request->user()->can('open-registers') && $request->user()->canAccessBranch($register->branch_id), 403, __('فتح الصناديق يحتاج صلاحية «فتح الصناديق وإغلاقها».'));
        abort_unless($request->user()->canUseRegister($register), 403, __('هذا الصندوق غير مخصص لك.'));
        $data = $request->validate([
            'opening_cash' => ['required_without:denominations', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'denominations' => ['nullable', 'array'], 'denominations.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [], ['opening_cash' => __('العهدة النقدية')]);
        $this->sessions->open($register, (float) ($data['opening_cash'] ?? 0), $request->user(), $data['denominations'] ?? []);

        // من نقطة التأجير يعود إليها على الصندوق نفسه
        return redirect()->route($request->input('next') === 'rentals' ? 'rentals.pos' : 'pos', ['register' => $register->id])->with('status', __('تم فتح الوردية.'));
    }

    public function show(Request $request, RegisterSession $session): View
    {
        $session->load('cashRegister.branch', 'opener', 'closer');
        abort_unless($request->user()->canAccessBranch($session->cashRegister->branch_id), 404);
        $summary = $session->isOpen() ? $this->sessions->summary($session) : $session->totals;

        return view('sessions.show', [
            'session' => $session,
            'summary' => $summary,
            'denominations' => RegisterSessionService::DENOMINATIONS,
            // التاجر فرض عدّ الفئات (TAS-3705): المجموع يُحسب منها ولا يُكتب
            'mustCount' => SalesPolicy::for($session->cashRegister->branch->establishment)['pos']['shift_denominations'],
            'terms' => $session->isOpen() ? $this->sessions->terminalsFor($session, $summary) : collect(),
        ]);
    }

    public function close(Request $request, RegisterSession $session): RedirectResponse
    {
        $session->load('cashRegister');
        abort_unless($request->user()->can('open-registers') && $request->user()->canAccessBranch($session->cashRegister->branch_id), 403, __('إغلاق الصناديق يحتاج صلاحية «فتح الصناديق وإغلاقها».'));
        $data = $request->validate([
            'counted_cash' => ['required_without:denominations', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'denominations' => ['nullable', 'array'], 'denominations.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'terminals' => ['nullable', 'array'], 'terminals.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['counted_cash' => __('النقد المعدود')]);
        $denoms = $this->sessions->assertCount($session, $data);
        $s = $this->sessions->close($session, (float) ($data['counted_cash'] ?? 0), $request->user(), $data['notes'] ?? null, $denoms, $data['terminals'] ?? []);
        $d = $s->totals['difference'];

        return redirect()->route('sessions.show', $session)->with('status', abs($d) >= 0.01
            ? __($d < 0 ? 'تم إغلاق الوردية — عجز :amount سُجّل في حساب عجز وزيادة الصناديق.' : 'تم إغلاق الوردية — زيادة :amount سُجّل في حساب عجز وزيادة الصناديق.', ['amount' => number_format(abs($d), 2)])
            : __('تم إغلاق الوردية بدون فروقات.'));
    }

    /** تقرير Z للوردية: حراري 80/58 ملم أو PDF */
    public function report(Request $request, RegisterSession $session): View|Response
    {
        $session->load('cashRegister.branch.establishment', 'opener', 'closer');
        abort_unless($request->user()->canAccessBranch($session->cashRegister->branch_id), 404);
        $pdf = $request->routeIs('sessions.report.pdf');
        $data = [
            'session' => $session, 'est' => $session->cashRegister->branch->establishment, 'forPdf' => $pdf,
            'summary' => $session->isOpen() ? $this->sessions->summary($session) : $session->totals,
            'width' => in_array($request->integer('width'), [58, 80], true) ? $request->integer('width') : 80,
            'pdfUrl' => route('sessions.report.pdf', $session), 'backUrl' => route('sessions.show', $session),
            'number' => $number = $session->zNumber(), 'barcode' => Barcode::code128DataUri($number, 40),
        ];
        if (! $pdf) {
            return view('sessions.z-report', $data);
        }

        return response(InvoicePdf::fromHtml(view('sessions.z-report', $data)->render(), __('تقرير وردية :id', ['id' => $data['number']]), $data['width']), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$data['number'].'.pdf"',
        ]);
    }

    /** قفل الصندوق: لا تُفتح عليه وردية حتى يُفك (للمالك ومن لديه صلاحية الإعدادات). الوردية المفتوحة تُغلق من صفحتها */
    public function lock(Request $request, CashRegister $register): RedirectResponse
    {
        abort_unless($request->user()->can('settings') && $request->user()->canAccessBranch($register->branch_id), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $register->forceFill(['is_locked' => true, 'locked_reason' => $data['reason'] ?? null, 'locked_by' => $request->user()->id, 'locked_at' => now()])->save();

        return back()->with('status', __('تم قفل «:name».', ['name' => $register->name]));
    }

    public function unlock(Request $request, CashRegister $register): RedirectResponse
    {
        abort_unless($request->user()->can('settings') && $request->user()->canAccessBranch($register->branch_id), 403);
        $register->forceFill(['is_locked' => false, 'locked_reason' => null, 'locked_by' => null, 'locked_at' => null])->save();

        return back()->with('status', __('تم فك قفل «:name».', ['name' => $register->name]));
    }

    /** صفحة اختبار الطابعة بمقاس طابعة الصندوق، تُطبع فور تحميلها */
    public function testPrint(Request $request, CashRegister $register): View
    {
        abort_unless($request->user()->canAccessBranch($register->branch_id), 404);

        return view('registers-test-print', ['register' => $register->load('branch')]);
    }
}
