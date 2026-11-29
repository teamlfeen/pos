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
            'activities.branches.departments.members:id,public_id,name',
            'activities.branches.cashRegisters',
        ]);

        return view('structure', [
            'establishment' => $est,
            'users' => $est->users()->orderBy('name')->get(['id', 'public_id', 'name']),
            // فريق القسم من الموظفين النشطين (من أي فرع)
            'employees' => \App\Models\Employee::with('branch:id,public_id,name')->where('establishment_id', $est->id)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'code', 'job_title', 'branch_id']),
            // فروع بدون نشاط (لو انحذف النشاط)
            'orphanBranches' => $est->branches()->whereNull('activity_id')->with('locations', 'departments.location', 'departments.members:id,public_id,name', 'cashRegisters')->get(),
            // تبويب «الوثائق»: السارية بفلتر المالك والحالة، وعددها لكل فرع في جدول الفروع
            'documents' => OrgDocumentController::filtered($request, $est->id),
            'docCounts' => \App\Models\OrgDocument::current()->where('establishment_id', $est->id)->whereNotNull('branch_id')
                ->reorder()->groupBy('branch_id')->selectRaw('branch_id, count(*) as n')->pluck('n', 'branch_id'),
            // عمود «الموظفون» في جدول الفروع: النشطون في كل فرع
            'employeeCounts' => \App\Models\Employee::where('establishment_id', $est->id)->where('status', 'active')->whereNotNull('branch_id')
                ->reorder()->groupBy('branch_id')->selectRaw('branch_id, count(*) as n')->pluck('n', 'branch_id'),
        ]);
    }
}
