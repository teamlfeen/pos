<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Services\Complaints;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * بوابة الشكاوى العامة (TAS-3766): تقديم الشكوى والتحقق برمز، ثم متابعتها برقمها ووسيلة التواصل أو برابطها.
 * بلا دخول، وبحدود للطلبات، ولا تظهر فيها بيانات مقدّم الشكوى إلا مخفية جزئيًا.
 */
class ComplaintController extends Controller
{
    public function __construct(private Complaints $complaints) {}

    /** لغة الصفحة من رابطها (/en/complaints) كما في مركز المساعدة، لا من جلسة الزائر */
    public function callAction($method, $parameters)
    {
        app()->setLocale(request()->route('locale') === 'en' ? 'en' : 'ar');

        return $this->{$method}(...array_values(array_diff_key($parameters, ['locale' => 1])));
    }

    /** رابط صفحة البوابة بلغة الصفحة الحالية */
    public static function url(string $name, mixed $params = []): string
    {
        return route(app()->getLocale() === 'en' ? 'complaints.en.'.$name : 'complaints.'.$name, $params);
    }

    public static function switchUrl(string $name, mixed $params = []): string
    {
        return route(app()->getLocale() === 'en' ? 'complaints.'.$name : 'complaints.en.'.$name, $params);
    }

    public function create(Request $request): View
    {
        return view('complaints.create', [
            'role' => in_array($request->query('role'), array_keys(Complaint::ROLES), true) ? $request->query('role') : null,
            'store' => mb_substr((string) $request->query('store'), 0, 200),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(Complaint::ROLES))],
            'type' => ['required', Rule::in(array_keys(Complaint::TYPES))],
            'store' => [Rule::requiredIf(fn () => in_array($request->input('type'), ['order', 'product', 'service', 'fraud'], true)), 'nullable', 'string', 'max:200'],
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'body' => ['required', 'string', 'min:20', 'max:5000'],
            'name' => ['required', 'string', 'max:100'],
            'channel' => ['required', Rule::in(['phone', 'email'])],
            'phone' => ['exclude_unless:channel,phone', 'required', 'regex:/^05\d{8}$/'],
            'email' => ['exclude_unless:channel,email', 'required', 'email:rfc', 'max:150'],
            'files' => Complaints::FILE_RULES,
            'files.*' => Complaints::FILE_ITEM,
            'agree' => ['accepted'],
            'website' => ['prohibited'], // حقل مخفي يملؤه الروبوت وحده
        ], [], ['store' => __('المتجر'), 'subject' => __('عنوان الشكوى'), 'body' => __('تفاصيل الشكوى'), 'phone' => __('الجوال'), 'email' => __('البريد الإلكتروني'), 'files' => __('المرفقات')]);
        $data['phone'] = isset($data['phone']) ? $data['phone'] : null;
        $data['contact'] = $data['channel'] === 'phone' ? $data['phone'] : strtolower($data['email']);
        $c = $this->complaints->submit($data, $request->file('files', []), $request->ip());
        $request->session()->put('complaint_pending', $c->id);

        return redirect()->to(self::url('verify'));
    }

    private function pending(Request $request): ?Complaint
    {
        return Complaint::query()->where('status', 'unverified')->find($request->session()->get('complaint_pending'));
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $c = $this->pending($request);

        return $c ? view('complaints.verify', ['c' => $c]) : redirect()->to(self::url('create'));
    }

    public function verify(Request $request): RedirectResponse
    {
        $c = $this->pending($request) ?? abort(404);
        $this->complaints->verify($c, (string) $request->validate(['code' => ['required', 'string', 'max:12']])['code']);
        $request->session()->forget('complaint_pending');

        return redirect()->to(Complaints::trackUrl($c->fresh()))->with('complaint_created', true);
    }

    public function resend(Request $request): RedirectResponse
    {
        $c = $this->pending($request) ?? abort(404);
        $this->complaints->sendCode($c);

        return back()->with('status', __('أرسلنا رمزًا جديدًا.'));
    }

    public function trackForm(): View
    {
        return view('complaints.track');
    }

    public function track(Request $request): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:16'], 'contact' => ['required', 'string', 'max:150']]);
        $c = Complaints::find($data['reference'], $data['contact']);
        if (! $c) {
            return back()->withInput()->withErrors(['reference' => __('لم نجد شكوى بهذا الرقم ووسيلة التواصل. تأكد منهما كما وصلتك في رسالة الاستلام.')]);
        }

        return redirect()->to(route(app()->getLocale() === 'en' ? 'complaints.en.show' : 'complaints.show', $c->token));
    }

    private function byToken(string $token): Complaint
    {
        return Complaint::query()->where('token', $token)->whereNotNull('verified_at')->firstOrFail();
    }

    public function show(string $token): View
    {
        $c = $this->byToken($token);
        $c->load(['messages' => fn ($q) => $q->where('internal', false)]);

        return view('complaints.show', ['c' => $c]);
    }

    public function reply(Request $request, string $token): RedirectResponse
    {
        $c = $this->byToken($token);
        $data = $request->validate(['body' => ['required_without:files', 'nullable', 'string', 'max:5000'], 'files' => Complaints::FILE_RULES, 'files.*' => Complaints::FILE_ITEM]);
        $this->complaints->reply($c, $data['body'] ?? null, $request->file('files', []));

        return back()->with('status', __('أُرسل ردك إلى فريق المنصة.'));
    }

    public function rate(Request $request, string $token): RedirectResponse
    {
        $c = $this->byToken($token);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->complaints->rate($c, (int) $data['rating'], $data['note'] ?? null);

        return back()->with('status', __('شكرًا لتقييمك.'));
    }

    public function file(string $token, int $message, int $n): StreamedResponse
    {
        $c = $this->byToken($token);
        $f = Complaints::file($c, $message, $n, false) ?? abort(404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($f['path'], $f['name']);
    }
}
