<?php

namespace App\Http\Controllers;

use App\Platform\ActivityAccess;
use App\Platform\ActivityChanges;
use App\Support\ActivityCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** طلبات التاجر في نشاطه: فتح فئة مقفلة (TAS-2972) وإضافة نشاط أو تغييره أو إيقافه (TAS-3141). تصل إلى المنصة، والقرار يصله بالبريد وفي الجرس */
class ActivityAccessController extends Controller
{
    public function request(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'sector' => ['required', Rule::in(array_keys(ActivityCatalog::SECTORS))],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], ['sector' => __('الفئة'), 'reason' => __('السبب')]);
        $req = ActivityAccess::request($request->user()->establishment, $request->user(), $data['sector'], $data['reason'] ?? null);

        return redirect()->to(route('structure').'#activity-access')->with('status', __('أُرسل طلب فتح فئة «:name» إلى المنصة، وستصلك النتيجة بالبريد وفي الإشعارات.', ['name' => $req->sectorLabel()]));
    }

    /** طلب إضافة نشاط أو تغيير نوعه أو إيقافه (TAS-3141): يُطبَّق بعد قبول المنصة */
    public function change(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(['add', 'change', 'stop'])],
            'activity_id' => ['required_unless:type,add', 'nullable', 'integer'],
            'kind' => ['required_unless:type,stop', 'nullable', Rule::in(array_keys(ActivityCatalog::kinds()))],
            'name' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:500'],
        ], [], ['activity_id' => __('النشاط'), 'kind' => __('النشاط المطلوب'), 'name' => __('الاسم'), 'reason' => __('السبب')]);
        $req = ActivityChanges::request($request->user()->establishment, $request->user(), $data['type'], $data['activity_id'] ?? null, $data['kind'] ?? null, $data['name'] ?? null, $data['reason']);

        return redirect()->to(route('structure').'#activity-access')->with('status', __('أُرسل طلبك (:what) إلى المنصة، وستصلك النتيجة بالبريد وفي الإشعارات.', ['what' => $req->summary()]));
    }
}
