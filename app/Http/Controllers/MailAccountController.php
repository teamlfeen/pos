<?php

namespace App\Http\Controllers;

use App\Mailbox\Documents;
use App\Mailbox\InboxSync;
use App\Mailbox\MailService;
use App\Models\Branch;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** إعدادات البريد: حساب للمنشأة وحساب اختياري لكل فرع، وفحص الاتصال ورسالة التجربة، والقوالب والإرسال التلقائي */
class MailAccountController extends Controller
{
    public const AUTO = [
        'invoice' => 'إرسال الفاتورة تلقائيًا بعد البيع للعميل الذي له بريد',
        'purchase_order' => 'إرسال أمر الشراء تلقائيًا للمورد عند تحويله إلى «مرسل» (ومنه أوامر الطلبيات الذكية)',
    ];

    public function __construct(private readonly MailService $mail) {}

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.mail', [
            'accounts' => MailAccount::with('branch:id,name')->where('establishment_id', $est->id)->orderByRaw('branch_id IS NOT NULL')->orderBy('id')->get(),
            'branches' => Branch::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'templates' => collect(Documents::TEMPLATES)->map(fn ($t, $k) => ['label' => $t['label']] + Documents::template($est, $k)),
            'auto' => $est->settings['mail_auto'] ?? [],
            'stats' => MailMessage::where('establishment_id', $est->id)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment_id;
        $data = $this->validated($request, null);
        $account = MailAccount::create($data + ['establishment_id' => $est]);
        $this->runCheck($account);

        return redirect()->route('mail-accounts.index')->with($account->status === 'ok' ? 'status' : 'error', $account->status === 'ok'
            ? __('رُبط البريد :address ونجح فحص الاتصال.', ['address' => $account->from_address])
            : __('حُفظ البريد :address، لكن فحص الاتصال فشل: :error', ['address' => $account->from_address, 'error' => $account->last_error]));
    }

    public function update(Request $request, MailAccount $account): RedirectResponse
    {
        $this->own($request, $account);
        $data = $this->validated($request, $account);
        if ((string) ($data['imap_host'] ?? '') !== (string) $account->imap_host || $data['username'] !== $account->username) {
            $data += ['imap_uidvalidity' => null, 'imap_last_uid' => 0]; // صندوق آخر: يبدأ الاستقبال من جديد
        }
        $account->update($data);
        if ($account->wasChanged(['smtp_host', 'smtp_port', 'smtp_encryption', 'username', 'secret', 'imap_enabled', 'imap_host', 'imap_port', 'imap_encryption', 'from_address'])) {
            $this->runCheck($account);
        }

        return redirect()->route('mail-accounts.index')->with('status', __('حُفظ البريد :address.', ['address' => $account->from_address]));
    }

    public function destroy(Request $request, MailAccount $account): RedirectResponse
    {
        $this->own($request, $account);
        $account->delete(); // السجل يبقى، والرسائل تفقد ربطها بالحساب فقط

        return redirect()->route('mail-accounts.index')->with('status', __('أُزيل البريد :address. الرسائل السابقة تبقى في السجل.', ['address' => $account->from_address]));
    }

    public function check(Request $request, MailAccount $account): RedirectResponse
    {
        $this->own($request, $account);
        $r = $this->runCheck($account);

        return back()->with($r['smtp'] || $r['imap'] ? 'error' : 'status', $r['smtp'] || $r['imap']
            ? __('فشل فحص الاتصال: :error', ['error' => $account->last_error])
            : ($account->imap_enabled ? __('نجح الاتصال بخادمي الإرسال والاستقبال.') : __('نجح الاتصال بخادم الإرسال.')));
    }

    /** رسالة تجربة إلى بريد المستخدم (أو عنوان يكتبه) عبر الطابور نفسه */
    public function test(Request $request, MailAccount $account): RedirectResponse
    {
        $this->own($request, $account);
        $to = $request->validate(['to' => ['required', 'email:rfc', 'max:190']], [], ['to' => __('أرسل التجربة إلى')])['to'];
        $m = $this->mail->queue($account, [
            'kind' => 'test',
            'to' => [$to],
            'subject' => __('رسالة تجربة من :name', ['name' => $account->from_name]),
            'body' => __("هذه رسالة تجربة من نظام الكاشير للتأكد من ربط البريد :address.\nإذا وصلتك فالإرسال يعمل، ويمكنك الآن إرسال الفواتير وعروض الأسعار وأوامر الشراء وكشوف الحساب منه.", ['address' => $account->from_address]),
        ], $request->user());
        $m->refresh();

        return back()->with($m->status === 'failed' ? 'error' : 'status', match ($m->status) {
            'sent' => __('أُرسلت رسالة التجربة إلى :to.', ['to' => $to]),
            'failed' => __('تعذّر إرسال رسالة التجربة: :error', ['error' => $m->error]),
            default => __('رسالة التجربة في طابور الإرسال إلى :to، وتظهر حالتها في صندوق البريد.', ['to' => $to]),
        });
    }

    public function sync(Request $request, MailAccount $account, InboxSync $inbox): RedirectResponse
    {
        $this->own($request, $account);
        abort_unless($account->imap_enabled, 404);
        try {
            $n = $inbox->sync($account);
        } catch (Throwable $e) {
            $account->forceFill(['status' => 'error', 'last_error' => __('الاستقبال:').' '.MailService::explain($e)])->save();

            return back()->with('error', __('تعذّر جلب الرسائل: :error', ['error' => MailService::explain($e)]));
        }

        return back()->with('status', $n ? __('جُلبت :n رسالة جديدة.', ['n' => $n]) : __('لا توجد رسائل جديدة.'));
    }

    /** قوالب الرسائل لكل مستند، والإرسال التلقائي */
    public function templates(Request $request): RedirectResponse
    {
        $rules = ['auto' => ['nullable', 'array'], 'auto.*' => ['boolean']];
        foreach (array_keys(Documents::TEMPLATES) as $k) {
            $rules["templates.{$k}.subject"] = ['required', 'string', 'max:200'];
            $rules["templates.{$k}.body"] = ['required', 'string', 'max:5000'];
        }
        $data = $request->validate($rules, [], collect(Documents::TEMPLATES)->flatMap(fn ($t, $k) => [
            "templates.{$k}.subject" => __('العنوان').' ('.__($t['label']).')', "templates.{$k}.body" => __('نص الرسالة').' ('.__($t['label']).')',
        ])->all());
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        $settings['mail_templates'] = collect($data['templates'])->map(fn ($t, $k) => [
            // القالب المطابق للافتراضي لا يُحفظ، فيتبع تحديثات النص الافتراضي ولغته
            'subject' => trim($t['subject']) === __(Documents::TEMPLATES[$k]['subject']) ? null : trim($t['subject']),
            'body' => trim(str_replace("\r\n", "\n", $t['body'])) === __(Documents::TEMPLATES[$k]['body']) ? null : trim(str_replace("\r\n", "\n", $t['body'])),
        ])->all();
        $settings['mail_auto'] = collect(self::AUTO)->mapWithKeys(fn ($l, $k) => [$k => (bool) ($data['auto'][$k] ?? false)])->all();
        $est->forceFill(['settings' => $settings])->save();

        return back()->with('status', __('حُفظت قوالب الرسائل وإعدادات الإرسال التلقائي.'));
    }

    /** @return array{smtp: ?string, imap: ?string} */
    private function runCheck(MailAccount $account): array
    {
        return $this->mail->check($account);
    }

    private function validated(Request $request, ?MailAccount $account): array
    {
        $est = $request->user()->establishment_id;
        $imap = $request->boolean('imap_enabled');
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('establishment_id', $est),
                Rule::unique('mail_accounts', 'branch_id')->where('establishment_id', $est)->ignore($account?->id)],
            'provider' => ['required', Rule::in(array_keys(MailAccount::PROVIDERS))],
            'from_name' => ['required', 'string', 'max:120'],
            'from_address' => ['required', 'email:rfc', 'max:190'],
            'reply_to' => ['nullable', 'email:rfc', 'max:190'],
            'smtp_host' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(array_keys(MailAccount::ENCRYPTIONS))],
            'username' => ['required', 'string', 'max:190'],
            'secret' => [$account ? 'nullable' : 'required', 'string', 'max:500'],
            'imap_enabled' => ['nullable', 'boolean'],
            'imap_host' => [$imap ? 'required' : 'nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'imap_port' => [$imap ? 'required' : 'nullable', 'integer', 'between:1,65535'],
            'imap_encryption' => [$imap ? 'required' : 'nullable', Rule::in(['ssl', 'tls'])],
            'imap_scope' => ['nullable', Rule::in(array_keys(MailAccount::SCOPES))],
            'signature' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], ['branch_id.unique' => __('لهذا الفرع بريد مربوط بالفعل. عدّله بدل إضافة بريد آخر.')], [
            'branch_id' => __('الفرع'), 'from_name' => __('اسم المرسل'), 'from_address' => __('عنوان البريد'), 'reply_to' => __('الرد إلى'),
            'smtp_host' => __('خادم الإرسال'), 'smtp_port' => __('منفذ الإرسال'), 'username' => __('اسم المستخدم'), 'secret' => __('كلمة المرور'),
            'imap_host' => __('خادم الاستقبال'), 'imap_port' => __('منفذ الاستقبال'),
        ]);
        foreach (['smtp_host', 'imap_host'] as $h) {
            if (! empty($data[$h]) && ! self::publicHost($data[$h])) {
                throw \Illuminate\Validation\ValidationException::withMessages([$h => __('عنوان الخادم يجب أن يكون خادم بريد على الإنترنت.')]);
            }
        }
        if (empty($data['branch_id']) && MailAccount::where('establishment_id', $est)->whereNull('branch_id')->whereKeyNot($account?->id ?? 0)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['branch_id' => __('للمنشأة بريد افتراضي بالفعل. اختر فرعًا، أو عدّل البريد الافتراضي.')]);
        }
        if (($data['secret'] ?? '') === '') {
            unset($data['secret']); // التعديل بلا كلمة مرور يُبقي المحفوظة
        }
        $data['imap_enabled'] = $imap;
        $data['imap_scope'] ??= 'related';
        $data['imap_port'] ??= 993;
        $data['imap_encryption'] ??= 'ssl';
        $data['is_active'] = $request->boolean('is_active', true);
        $data['from_address'] = mb_strtolower($data['from_address']);

        return $data;
    }

    /** يمنع توجيه الاتصال إلى الشبكة الداخلية للخادم (SSRF): على الإنتاج يجب أن يحل الاسم إلى عناوين عامة فقط */
    private static function publicHost(string $host): bool
    {
        if (! app()->environment('production')) {
            return true;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        return $ips && collect($ips)->every(fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }

    private function own(Request $request, MailAccount $account): void
    {
        abort_unless($account->establishment_id === $request->user()->establishment_id, 404);
    }
}
