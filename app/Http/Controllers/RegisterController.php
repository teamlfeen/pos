<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\FinancialAccount;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function accounts(Request $request): View
    {
        abort_unless($request->user()->can('settings'), 403);

        return view('accounts', [
            'accounts' => FinancialAccount::with('branch')->where('establishment_id', $request->user()->establishment_id)->orderBy('type')->orderBy('name')->get(),
            'branches' => Branch::where('establishment_id', $request->user()->establishment_id)->get(),
        ]);
    }

    public function __invoke(Request $request): View
    {
        abort_unless($request->user()->can('settings'), 403);
        $branches = Branch::where('establishment_id', $request->user()->establishment_id)
            ->whereIn('id', $request->user()->branchIds())
            ->with([
                'locations', 'departments',
                'cashRegisters.openSession.opener',
                'cashRegisters.cashAccount',
                'cashRegisters.location',
                'paymentTerminals.settlementAccount',
                'paymentTerminals.cashRegister',
                'paymentTerminals.transactions' => fn ($q) => $q->latest('id')->limit(5),
            ])
            ->get();

        return view('registers', [
            'branches' => $branches,
            'accounts' => FinancialAccount::with('branch')->where('establishment_id', $request->user()->establishment_id)->selectable()->orderBy('type')->orderBy('name')->get(),
        ]);
    }
}
