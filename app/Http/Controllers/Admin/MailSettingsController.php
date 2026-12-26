<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountNotice;
use App\Models\PlatformSetting;
use App\Support\Brand;
use App\Support\MailSenders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** عناوين بريد الإرسال (TAS-3942): النطاق والاسم، وعنوان لكل غرض مع Reply-To، ودخول خادم البريد، وسجلات النطاق، ورسالة تجربة لكل عنوان */
class MailSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $s = MailSenders::settings();

        return view('admin.mail', [
            's' => $s,
            'senders' => collect(MailSenders::PURPOSES)->map(fn ($v, $p) => MailSenders::sender($p))->all(),
            'dns' => filled($s['domain']) ? MailSenders::dns($s['domain'], $s['dkim'], $request->boolean('recheck')) : null,
            'env' => ['address' => config('mail.from.address'), 'host' => config('mail.mailers.smtp.host')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $saved = PlatformSetting::get('mail');
        $rules = [
            'domain' => ['nullable', 'string', 'max:100', 'regex:/^(?=.{3,100}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
            'name' => ['nullable', 'string', 'max:100'],
            'dkim' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9._-]+$/i'],
            'smtp.host' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9.-]+$/i'],
            'smtp.port' => ['required_with:smtp.host', 'nullable', 'integer', 'between:1,65535'],
            'smtp.scheme' => ['required_with:smtp.host', 'nullable', Rule::in(array_keys(MailSenders::SCHEMES))],
            'smtp.username' => ['required_with:smtp.host', 'nullable', 'string', 'max:150'],
            // كلمات المرور لا تُعرض بعد حفظها: الحقل الفارغ يُبقي المحفوظ
            'smtp.password' => [Rule::requiredIf(fn () => $request->filled('smtp.host') && blank($saved['smtp']['password'] ?? null)), 'nullable', 'string', 'max:300'],
        ];
        foreach (array_keys(MailSenders::PURPOSES) as $p) {
            $rules["purposes.$p.local"] = ['required', 'string', 'max:64', 'regex:/^[a-z0-9]([a-z0-9._+-]*[a-z0-9])?$/i'];
            $rules["purposes.$p.name"] = ['nullable', 'string', 'max:100'];
            $rules["purposes.$p.reply_to"] = ['nullable', 'email', 'max:150'];
            $rules["purposes.$p.password"] = ['nullable', 'string', 'max:300'];
            $rules["purposes.$p.forget"] = ['nullable', 'boolean'];
        }
        $data = $request->validate($rules, ['domain.regex' => __('اكتب النطاق وحده، مثل lfeen.com.'), 'purposes.*.local.regex' => __('اكتب الجزء قبل @ بحروف إنجليزية وأرقام، مثل no-reply.')], [
            'domain' => __('نطاق البريد'), 'name' => __('الاسم الظاهر'), 'dkim' => __('محدد DKIM'), 'smtp.host' => __('خادم البريد'), 'smtp.port' => __('المنفذ'), 'smtp.scheme' => __('التشفير'),
            'smtp.username' => __('اسم المستخدم'), 'smtp.password' => __('كلمة المرور'), 'purposes.*.local' => __('العنوان'), 'purposes.*.name' => __('الاسم'), 'purposes.*.reply_to' => __('الرد إلى'), 'purposes.*.password' => __('كلمة مرور العنوان'),
        ]);

        $enc = fn (?string $new, ?string $old) => filled($new) ? Crypt::encryptString($new) : $old;
        $purposes = [];
        foreach (array_keys(MailSenders::PURPOSES) as $p) {
            $v = $data['purposes'][$p];
            $purposes[$p] = ['local' => strtolower(trim($v['local'])), 'name' => filled($v['name'] ?? null) ? trim($v['name']) : null, 'reply_to' => filled($v['reply_to'] ?? null) ? strtolower(trim($v['reply_to'])) : null,
                'password' => ! empty($v['forget']) ? null : $enc($v['password'] ?? null, $saved['purposes'][$p]['password'] ?? null)];
        }
        $smtp = $data['smtp'] ?? [];
        // بلا نطاق تُتجاهل العناوين كلها، فيُؤخذ من بريد حساب الخادم (noreply@lfeen.com ← lfeen.com)
        if (blank($data['domain'] ?? null) && filled($smtp['host'] ?? null) && filter_var($smtp['username'] ?? null, FILTER_VALIDATE_EMAIL)) {
            $data['domain'] = Str::after($smtp['username'], '@');
        }
        PlatformSetting::put('mail', [
            'domain' => filled($data['domain'] ?? null) ? strtolower(trim($data['domain'])) : null,
            'name' => filled($data['name'] ?? null) ? trim($data['name']) : null,
            'dkim' => filled($data['dkim'] ?? null) ? trim($data['dkim']) : 'mail',
            'purposes' => $purposes,
            'smtp' => filled($smtp['host'] ?? null) ? ['host' => strtolower(trim($smtp['host'])), 'port' => (int) $smtp['port'], 'scheme' => $smtp['scheme'], 'username' => trim($smtp['username']),
                'password' => $enc($smtp['password'] ?? null, $saved['smtp']['password'] ?? null)] : null,
        ]);

        return back()->with('status', filled($data['domain'] ?? null) ? __('حُفظت عناوين البريد، وتخرج الرسائل منها الآن.') : __('حُفظت الإعدادات، وتخرج الرسائل من عنوان ملف البيئة حتى يُضبط النطاق.'));
    }

    /** رسالة تجربة من عنوان غرض، بالمسار نفسه الذي تسلكه رسائله (المستمع والناقل) */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['purpose' => ['required', Rule::in(array_keys(MailSenders::PURPOSES))], 'email' => ['required', 'email', 'max:150']], [], ['email' => __('البريد')]);
        $p = $data['purpose'];
        [$address] = MailSenders::sender($p);
        $store = $p === 'orders' ? __('متجر تجريبي') : null;
        $mail = (new AccountNotice(__('رسالة تجربة من :address', ['address' => $address]), auth('platform')->user()->name, [
            __('هذه رسالة تجربة لعنوان «:purpose» من لوحة :app.', ['purpose' => __(MailSenders::PURPOSES[$p][1]), 'app' => Brand::name()]),
            __('وصولها إلى الوارد يعني أن العنوان ودخول خادم البريد يعملان.'),
        ]))->withSymfonyMessage(function ($m) use ($p, $store) {
            MailSenders::tag($m, $p, $store);
            $m->getHeaders()->addTextHeader(MailSenders::STRICT_HEADER, '1');
        });

        try {
            Mail::to($data['email'])->send($mail);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', __('تعذّر الإرسال من :address: :error', ['address' => $address, 'error' => mb_substr($e->getMessage(), 0, 250)]));
        }

        return back()->withInput()->with('status', __('أُرسلت رسالة التجربة من :address إلى :email.', ['address' => $address, 'email' => $data['email']]));
    }
}
