<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NafathCall;
use App\Models\NafathRequest;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Services\LfeenIdentity;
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
            'state' => ['mode' => Nafath::mode(), 'mode_saved' => Nafath::saved()['mode'], 'enabled' => Nafath::enabled(), 'production' => app()->isProduction(),
                'via' => Nafath::via(), 'proxy_host' => Nafath::proxyHost(), 'require_proxy' => (bool) config('nafath.require_proxy')] + Nafath::saved(),
            'calls' => NafathCall::latest('id')->limit(15)->get(),
            'callback' => route('nafath.callback'),
            'lfeen_webhook' => route('nafath.lfeen.webhook'),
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
            'nf.proxy' => ['nullable', 'string', 'max:300', 'url:http,https,socks5,socks5h'],
            'nf.identity_url' => ['nullable', 'url:https', 'max:200'],
            'nf.identity_client_id' => ['nullable', 'string', 'max:200', 'regex:/^idc_(test|live)_[A-Za-z0-9_\-]+$/'],
            'nf.identity_client_secret' => ['nullable', 'string', 'max:300'],
        ], ['nf.identity_client_id.regex' => __('معرّف العميل يبدأ بـ idc_test_ أو idc_live_.')], ['nf.identity_url' => __('رابط Lfeen Identity'), 'nf.identity_client_id' => 'Client ID', 'nf.identity_client_secret' => 'Client Secret', 'nf.proxy' => __('خادم الخروج (وسيط لفين)'), 'nf.base_url' => __('رابط نفاذ'), 'nf.app_id' => 'App ID', 'nf.app_key' => 'App Key', 'nf.service' => __('الخدمة'), 'nf.platform_ip' => __('عنوان IP الخادم')]);
        if (($data['mode'] ?? null) === 'mock' && app()->isProduction()) {
            return back()->withErrors(['mode' => __('الوضع التجريبي لا يعمل على الإنتاج.')]);
        }
        Nafath::save($data['mode'] ?? null, $data['nf'] ?? [], $request->boolean('clear'));
        $request->session()->forget('nf_probe');

        return redirect()->route('admin.nafath.edit')->with('status', __('تم حفظ إعداد نفاذ.'));
    }

    /** فحص الاتصال بنفاذ عبر مسار الخروج دون إرسال طلب إلى أي جوال */
    public function ping(Nafath $nafath): RedirectResponse
    {
        $back = redirect()->route('admin.nafath.edit');
        if (! Nafath::enabled()) {
            return $back->with('error', __('أكمل الإعداد أولًا: اختر الوضع وأدخل الرابط وApp ID وApp Key وخادم الخروج.'));
        }
        $r = $nafath->ping();

        if (Nafath::via() === 'lfeen') {
            return $r['ok']
                ? $back->with('status', __('وصل الاتصال إلى موديول Lfeen Identity (:note).', ['note' => $r['note'] ?? 'ok']))
                : $back->with('error', __('تعذّر الوصول إلى موديول Lfeen Identity (:note). راجع الرابط ومعرّف العميل وسره.', ['note' => $r['note']]));
        }

        return $r['ok']
            ? $back->with('status', Nafath::via() === 'proxy' ? __('وصل الاتصال إلى نفاذ عبر خادم لفين (:host).', ['host' => Nafath::proxyHost()]) : __('وصل الاتصال إلى نفاذ مباشرة من هذا الخادم.'))
            : $back->with('error', __('تعذّر الوصول إلى نفاذ (:note). تحقّق من خادم الخروج وأن عنوانه مسجَّل لدى نفاذ.', ['note' => $r['note']]));
    }

    /** يرسل طلب نفاذ برقم هوية المشرف، ويعرض الرقم الذي يختاره في التطبيق */
    public function test(Request $request, Nafath $nafath): RedirectResponse
    {
        $data = $request->validate(['id_number' => ['required', 'string', 'max:12']], [], ['id_number' => __('رقم الهوية')]);
        $back = redirect()->route('admin.nafath.edit');
        if (! Nafath::enabled()) {
            return $back->with('error', __('أكمل الإعداد أولًا: اختر الوضع وأدخل الرابط وApp ID وApp Key وخادم الخروج.'))->withInput();
        }
        $r = $nafath->probe($data['id_number'], $request->ip());
        if (! $r['ok']) {
            $request->session()->forget('nf_probe');
            if (Nafath::via() === 'lfeen') {
                return $back->withInput()->with('error', __('لم يقبل لفين طلب التحقق (:note).', ['note' => $r['note']]));
            }

            return $back->withInput()->with('error', __('لم يقبل نفاذ الطلب (:note). راجع المفاتيح وعنوان IP الخادم المسجّل لدى نفاذ.', ['note' => $r['note']]));
        }
        $request->session()->put('nf_probe', ['id' => \App\Support\SaudiId::normalize($data['id_number']), 'trans_id' => $r['trans_id'], 'random' => $r['random'], 'mock' => $r['note'] === 'mock', 'status' => 'WAITING', 'at' => now()->toIso8601String()]);

        return $back->withInput()->with('status', __('وصل الطلب إلى نفاذ. اختر الرقم :n في تطبيق نفاذ، ثم اضغط «تحديث الحالة».', ['n' => $r['random']]));
    }

    /** يسجّل رابط إشعارات نفاذ لدى موديول لفين ويحفظ السر، ثم يرسل إشعارًا تجريبيًا */
    public function webhook(LfeenIdentity $identity): RedirectResponse
    {
        $back = redirect()->route('admin.nafath.edit');
        if (Nafath::via() !== 'lfeen' || ! $identity->configured()) {
            return $back->with('error', __('أدخل معرّف عميل Lfeen Identity وسره أولًا.'));
        }
        try {
            $saved = $identity->registerWebhook(route('nafath.lfeen.webhook'));
            $identity->testWebhook();
        } catch (LfeenPaymentsException $e) {
            return $back->with('error', __('لم يقبل لفين تسجيل الرابط (:note).', ['note' => trim(($e->status ? 'http '.$e->status.' ' : '').$e->errorCode)]));
        }

        return $back->with('status', $saved ? __('سُجّل رابط الإشعارات لدى لفين، وحُفظ السر، وأُرسل إشعار تجريبي.') : __('سُجّل رابط الإشعارات لدى لفين، ولم يصل سر جديد فبقي المحفوظ.'));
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
