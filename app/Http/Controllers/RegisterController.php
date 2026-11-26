<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __invoke(Request $request): View
    {
        $branches = Branch::where('establishment_id', $request->user()->establishment_id)
            ->with([
                'cashRegisters.openSession.opener',
                'cashRegisters.cashAccount',
                'cashRegisters.location',
                'paymentTerminals.settlementAccount',
                'paymentTerminals.cashRegister',
            ])
            ->get();

        return view('registers', ['branches' => $branches]);
    }
}
