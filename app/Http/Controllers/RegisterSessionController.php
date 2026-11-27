<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\RegisterSession;
use App\Services\RegisterSessionService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'users' => \App\Models\User::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->get(['id', 'name']),
            'sessions' => (clone $filtered)->with('cashRegister.branch', 'opener', 'closer')->latest('opened_at')->paginate(25)->withQueryString(),
        ]);
    }

    public function open(Request $request, CashRegister $register): RedirectResponse
    {
        abort_unless($request->user()->can('manage-cash') && $request->user()->canAccessBranch($register->branch_id), 403);
        $data = $request->validate(['opening_cash' => ['required', 'numeric', 'min:0', 'max:9999999']]);
        $this->sessions->open($register, (float) $data['opening_cash'], $request->user());

        return redirect()->route('pos', ['register' => $register->id])->with('status', 'تم فتح الوردية.');
    }

    public function show(Request $request, RegisterSession $session): View
    {
        $session->load('cashRegister.branch', 'opener', 'closer');
        abort_unless($request->user()->canAccessBranch($session->cashRegister->branch_id), 404);

        return view('sessions.show', [
            'session' => $session,
            'summary' => $session->isOpen() ? $this->sessions->summary($session) : $session->totals,
        ]);
    }

    public function close(Request $request, RegisterSession $session): RedirectResponse
    {
        $session->load('cashRegister');
        abort_unless($request->user()->can('manage-cash') && $request->user()->canAccessBranch($session->cashRegister->branch_id), 403);
        $data = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->sessions->close($session, (float) $data['counted_cash'], $request->user(), $data['notes'] ?? null);

        return redirect()->route('sessions.show', $session)->with('status', 'تم إغلاق الوردية.');
    }
}
