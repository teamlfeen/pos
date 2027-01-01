<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** طلبات أصحاب البيانات (حذف، نسخة، تصحيح) من الصفحة العامة */
class DataRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'new');

        return view('admin.data-requests', [
            'status' => $status,
            'counts' => DataRequest::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'requests' => DataRequest::query()->when(isset(DataRequest::STATUSES[$status]), fn ($q) => $q->where('status', $status))->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function update(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(DataRequest::STATUSES))], 'note' => ['nullable', 'string', 'max:2000']]);
        $dataRequest->update($data + ['handled_at' => $data['status'] === 'new' ? null : now()]);

        return back()->with('status', __('حُدّث الطلب #:id.', ['id' => $dataRequest->id]));
    }
}
