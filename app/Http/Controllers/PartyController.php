<?php

namespace App\Http\Controllers;

use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PartyController extends Controller
{
    public function __invoke(Request $request): View
    {
        $type = $request->query('type');

        $parties = Party::where('establishment_id', $request->user()->establishment_id)
            ->when($type === 'customers', fn ($q) => $q->where('is_customer', true))
            ->when($type === 'suppliers', fn ($q) => $q->where('is_supplier', true))
            ->when($type === 'companies', fn ($q) => $q->where('kind', 'company'))
            ->orderBy('code')
            ->paginate(20)->withQueryString();

        return view('parties', ['parties' => $parties, 'type' => $type]);
    }
}
