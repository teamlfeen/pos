<?php

namespace App\Http\Controllers;

use App\Platform\ActivityAccess;
use App\Support\ActivityCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** طلب التاجر فتح فئة نشاط مقفلة (TAS-2972): يصل إلى المنصة للمراجعة، والقرار يصله بالبريد وفي الجرس */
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
}
