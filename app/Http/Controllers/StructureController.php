<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class StructureController extends Controller
{
    public function __invoke(Request $request): View
    {
        $est = $request->user()->establishment->load([
            'activities.branches.locations',
            'activities.branches.departments.location',
            'activities.branches.cashRegisters',
        ]);

        return view('structure', ['establishment' => $est]);
    }
}
