<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\RegisterSession;
use App\Services\RegisterSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegisterSessionController extends Controller
{
    public function __construct(private readonly RegisterSessionService $sessions) {}

    public function index(Request $request): View
    {
        return view('sessions.index', [
            'sessions' => RegisterSession::with('cashRegister.branch', 'opener', 'closer')
                ->whereHas('cashRegister', fn ($q) => $q->whereIn('branch_id', $request->user()->branchIds()))
                ->latest('opened_at')->paginate(25),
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
