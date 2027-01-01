<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbsherOtp;
use App\Models\Establishment;
use App\Services\Absher;
use App\Support\SaudiId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** رمز أبشر (TAS-3220) صفحة في «التكاملات»: الوضع والمفاتيح وشهادة العميل، والحالة، وإرسال تجريبي، وسجل العمليات */
class AbsherSettingsController extends Controller
{
    public function edit(): View
    {
        $counts = AbsherOtp::query()->whereNotNull('establishment_id')->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.absher', [
            'state' => ['mode' => Absher::mode(), 'mode_saved' => Absher::saved()['mode'], 'enabled' => Absher::enabled(), 'production' => app()->isProduction()] + Absher::saved(),
            'stats' => [
                'sent' => (int) $counts->sum(), 'verified' => (int) ($counts['verified'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0), 'error' => (int) ($counts['error'] ?? 0),
                'stores' => Establishment::whereNotNull('legal_absher_at')->count(),
                'last' => AbsherOtp::whereNotNull('establishment_id')->max('created_at'),
            ],
            'log' => AbsherOtp::with('establishment:id,name', 'user:id,name')->latest('id')->limit(25)->get(),
            'certSaved' => filled(Absher::value('cert_path')) && is_file((string) Absher::value('cert_path')),
        ]);
    }

    /** الوضع والرابط والمفاتيح: الأسرار مشفّرة والحقل الفارغ يبقي المحفوظ. الشهادة تُرفع إلى التخزين الخاص ويُحفظ مسارها */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(Absher::MODES)],
            'ab.base_url' => ['nullable', 'url:https', 'max:200'],
            'ab.endpoint' => ['nullable', 'string', 'max:120', 'regex:/^\/?[A-Za-z0-9\/_\-.]*$/'],
            'ab.soap_action' => ['nullable', 'string', 'max:200'],
            'ab.client_id' => ['nullable', 'string', 'max:120'],
            'ab.client_authorization' => ['nullable', 'string', 'max:600'],
            'ab.template_id' => ['nullable', 'string', 'max:120'],
            'ab.reason' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_]+$/'],
            'ab.cert_password' => ['nullable', 'string', 'max:200'],
            'ab.proxy' => ['nullable', 'string', 'max:300', 'regex:/^https?:\/\/\S+$/'],
            'cert' => ['nullable', 'file', 'max:64', 'extensions:p12,pfx,pem'],
        ], [], ['ab.base_url' => __('رابط الخدمة'), 'ab.endpoint' => __('المسار'), 'ab.client_id' => 'Client ID', 'ab.client_authorization' => 'Client Authorization',
            'ab.template_id' => __('قالب الرسالة'), 'ab.reason' => __('سبب الرمز'), 'ab.proxy' => __('خادم الخروج'), 'cert' => __('شهادة العميل')]);
        if (($data['mode'] ?? null) === 'mock' && app()->isProduction()) {
            return back()->withErrors(['mode' => __('الوضع التجريبي لا يعمل على الإنتاج.')]);
        }
        $fields = $data['ab'] ?? [];
        if ($file = $request->file('cert')) {
            $ext = strtolower($file->getClientOriginalExtension());
            $fields['cert_path'] = \Illuminate\Support\Facades\Storage::disk('local')->path($file->storeAs('integrations', 'absher-client.'.$ext, 'local'));
        }
        Absher::save($data['mode'] ?? null, $fields, $request->boolean('clear'));

        return redirect()->route('admin.absher.edit')->with('status', __('تم حفظ إعداد أبشر.'));
    }

    /** إرسال تجريبي إلى هوية يكتبها المشرف: يصل الرمز فعلًا إلى جوال صاحبها المسجّل، ونجاح الإرسال يثبت أن الاتصال يعمل */
    public function test(Request $request, Absher $absher): RedirectResponse
    {
        $data = $request->validate(['id_number' => ['required', 'string', 'max:20']], [], ['id_number' => __('رقم الهوية')]);
        $back = redirect()->route('admin.absher.edit');
        if (! SaudiId::valid(SaudiId::normalize($data['id_number']))) {
            return $back->withErrors(['id_number' => __('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.')])->withInput();
        }
        if (! Absher::enabled()) {
            return $back->with('error', __('أكمل الإعداد أولًا: اختر الوضع وأدخل الرابط وClient ID وClient Authorization.'))->withInput();
        }
        $r = $absher->probe($data['id_number'], $request->ip());
        Absher::recordCheck($r['ok'], $r['ok'] ? ($r['tx'] ? 'tx '.$r['tx'] : null) : $r['note']);

        return $back->with($r['ok'] ? 'status' : 'error', $r['ok'] ? __('أرسل أبشر الرمز إلى الجوال المسجّل لصاحب الهوية.') : __('لم يُرسل أبشر الرمز. راجع الإعداد وسبب الرفض في «آخر فحص».'));
    }
}
