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
        $est = $request->user()->establishment->load(['activities' => fn ($q) => $q->withCount('branches')->orderBy('id')]);

        // الفروع صارت صفحة مستقلة (branches.index)؛ هنا تبقى أسماؤها لفلتر الوثائق ونافذتها
        return view('structure', [
            'establishment' => $est,
            'branches' => $est->branches()->orderBy('code')->get(['id', 'public_id', 'name', 'code']),
            'documents' => OrgDocumentController::filtered($request, $est->id),
        ]);
    }
}
