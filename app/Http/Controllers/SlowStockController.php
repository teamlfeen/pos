<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\SlowStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** المخزون الراكد (TAS-3181): الأصناف الراكدة بدرجاتها، والعرض المقترح لكل صنف ينشأ بضغطة، وحدود الركود */
class SlowStockController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $branchIds = $this->branches($request);
        $s = SlowStock::settings($est);
        $all = SlowStock::rows($est, $branchIds, $s);
        $grade = $request->query('grade');
        $rows = $grade && isset(SlowStock::GRADES[$grade]) ? $all->where('grade', $grade)->values() : $all;

        return view('slow-stock', [
            'rows' => $rows, 'all' => $all, 'grade' => $grade, 'settings' => $s,
            'branches' => Branch::where('establishment_id', $est->id)->whereIn('id', $request->user()->branchIds())->get(['id', 'public_id', 'name']),
            'branch' => $request->query('branch'),
        ]);
    }

    /** ينشئ العروض المقترحة للصفوف المختارة (items[] = فرع:صنف)، أو لكل الصفوف القابلة */
    public function promote(Request $request): RedirectResponse
    {
        $data = $request->validate(['items' => ['nullable', 'array', 'max:500'], 'items.*' => ['string', 'regex:/^\d+:\d+$/']]);
        $est = $request->user()->establishment;
        $rows = SlowStock::rows($est, $this->branches($request));
        if (! empty($data['items'])) {
            $rows = $rows->whereIn('key', $data['items']);
        }
        $created = SlowStock::promote($est, $rows->values()->all(), $request->user()->id);
        if (! $created) {
            return back()->with('warning', __('لا يوجد صنف مختار له عرض مقترح لم يُنشأ بعد.'));
        }

        return redirect()->route('promotions.index')->with('status', trans_choice('{1} أُنشئ عرض تصريف واحد يبدأ الآن، وتستطيع تعديله من هنا.|{2} أُنشئ عرضا تصريف يبدآن الآن، وتستطيع تعديلهما من هنا.|[3,10] أُنشئت :count عروض تصريف تبدأ الآن، وتستطيع تعديلها من هنا.|[11,*] أُنشئ :count عرضًا للتصريف تبدأ الآن، وتستطيع تعديلها من هنا.', count($created), ['count' => count($created)]));
    }

    public function settings(Request $request): RedirectResponse
    {
        $rules = collect(SlowStock::LIMITS)->map(fn ($l) => ['required', 'integer', 'min:'.$l[0], 'max:'.$l[1]])->all();
        $data = $request->validate(array_merge($rules, ['dead_days' => ['required', 'integer', 'min:30', 'max:730', 'gt:stagnant_days']]),
            ['dead_days.gt' => __('مدة «ميت» يجب أن تكون أطول من مدة «راكد».')]);
        SlowStock::saveSettings($request->user()->establishment, $data);

        return back()->with('status', __('حُفظت حدود المخزون الراكد.'));
    }

    /** فروع المستخدم، أو فرع واحد منها من الفلتر */
    private function branches(Request $request)
    {
        $mine = $request->user()->branchIds();
        $pick = $request->input('branch');
        if ($pick) {
            $id = Branch::where('establishment_id', $request->user()->establishment_id)->where('public_id', $pick)->value('id');

            return $id && $mine->contains($id) ? collect([$id]) : collect();
        }

        return $mine;
    }
}
