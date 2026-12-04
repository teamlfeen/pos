<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NafathRequest;
use App\Services\Nafath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** نفاذ في «التكاملات» (TAS-3050): الوضع والمفاتيح المشفّرة، وطلبات التوثيق بنفاذ، واختبار برقم هوية المشرف */
class NafathSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.nafath', [
            'state' => ['mode' => Nafath::mode(), 'mode_saved' => Nafath::saved()['mode'], 'enabled' => Nafath::enabled(), 'production' => app()->isProduction()] + Nafath::saved(),
            'callback' => route('nafath.callback'),
            'stats' => [
                'total' => NafathRequest::count(),
                'completed' => NafathRequest::where('status', 'completed')->count(),
                'failed' => NafathRequest::whereIn('status', ['rejected', 'expired', 'failed'])->count(),
                'last' => NafathRequest::max('created_at'),
            ],
            'recent' => NafathRequest::with('establishment:id,public_id,name')->latest('id')->limit(10)->get(),
            'probe' => session('nf_probe'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(Nafath::MODES)],
            'nf.base_url' => ['nullable', 'url:https', 'max:200'],
            'nf.app_id' => ['nullable', 'string', 'max:200'],
            'nf.app_key' => ['nullable', 'string', 'max:600'],
            'nf.service' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'nf.platform_ip' => ['nullable', 'ip'],
        ], [], ['nf.base_url' => __('رابط نفاذ'), 'nf.app_id' => 'App ID', 'nf.app_key' => 'App Key', 'nf.service' => __('الخدمة'), 'nf.platform_ip' => __('عنوان IP الخادم')]);
        if (($data['mode'] ?? null) === 'mock' && app()->isProduction()) {
            return back()->withErrors(['mode' => __('الوضع التجريبي لا يعمل على الإنتاج.')]);
        }
        Nafath::save($data['mode'] ?? null, $data['nf'] ?? [], $request->boolean('clear'));
        $request->session()->forget('nf_probe');

        return redirect()->route('admin.nafath.edit')->with('status', __('تم حفظ إعداد نفاذ.'));
    }

    /** يرسل طلب نفاذ برقم هوية المشرف، ويعرض الرقم الذي يختاره في التطبيق */
    public function test(Request $request, Nafath $nafath): RedirectResponse
    {
        $data = $request->validate(['id_number' => ['required', 'string', 'max:12']], [], ['id_number' => __('رقم الهوية')]);
        $back = redirect()->route('admin.nafath.edit');
        if (! Nafath::enabled()) {
            return $back->with('error', __('أكمل الإعداد أولًا: اختر الوضع وأدخل الرابط وApp ID وApp Key.'))->withInput();
        }
        $r = $nafath->probe($data['id_number'], $request->ip());
        if (! $r['ok']) {
            $request->session()->forget('nf_probe');

            return $back->withInput()->with('error', __('لم يقبل نفاذ الطلب (:note). راجع المفاتيح وعنوان IP الخادم المسجّل لدى نفاذ.', ['note' => $r['note']]));
        }
        $request->session()->put('nf_probe', ['id' => \App\Support\SaudiId::normalize($data['id_number']), 'trans_id' => $r['trans_id'], 'random' => $r['random'], 'mock' => $r['note'] === 'mock', 'status' => 'WAITING', 'at' => now()->toIso8601String()]);

        return $back->withInput()->with('status', __('وصل الطلب إلى نفاذ. اختر الرقم :n في تطبيق نفاذ، ثم اضغط «تحديث الحالة».', ['n' => $r['random']]));
    }

    /** حالة طلب الاختبار المحفوظ في الجلسة */
    public function status(Request $request, Nafath $nafath): RedirectResponse
    {
        $probe = $request->session()->get('nf_probe');
        abort_unless(is_array($probe), 404);
        $status = $nafath->probeStatus($probe['id'], $probe['trans_id'], $probe['random'], $request->ip());
        $request->session()->put('nf_probe', ['status' => $status ?? 'UNKNOWN'] + $probe);

        return redirect()->route('admin.nafath.edit');
    }
}
