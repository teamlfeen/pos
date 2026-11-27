<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StructureController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        // المستخدم اللي عنده «المستخدمين» بس يروح لصفحتها
        if (! $request->user()->can('settings')) {
            abort_unless($request->user()->can('users'), 403);

            return redirect()->route('users.index');
        }
        $est = $request->user()->establishment->load([
            'activities.branches.locations',
            'activities.branches.departments.location',
            'activities.branches.cashRegisters',
        ]);

        return view('structure', [
            'establishment' => $est,
            'users' => $est->users()->orderBy('name')->get(['id', 'name']),
            // فروع بدون نشاط (لو انحذف النشاط)
            'orphanBranches' => $est->branches()->whereNull('activity_id')->with('locations', 'departments.location', 'cashRegisters')->get(),
        ]);
    }
}
