<?php

namespace App\Http\Controllers;

use App\Jobs\SendMailMessage;
use App\Mailbox\MailService;
use App\Models\Invoice;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Party;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Services\PurchaseOrderService;
use App\Services\QuotationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** صندوق البريد: الوارد والمرسل والسلاسل، والرد، وإعادة المحاولة، وإرسال المستندات بمرفق PDF */
class MailController extends Controller
{
    public const TABS = ['inbox' => 'الوارد', 'sent' => 'المرسل', 'failed' => 'تعذّر إرسالها', 'all' => 'الكل'];

    public function __construct(private readonly MailService $mail) {}

    public function index(Request $request): View
    {
        $this->allowed($request);
        $u = $request->user();
        $tab = isset(self::TABS[$request->query('tab')]) ? $request->query('tab') : ($request->filled('party') ? 'all' : 'inbox');
        $base = MailMessage::where('establishment_id', $u->establishment_id);
        $q = trim((string) $request->query('q'));
        $messages = (clone $base)->with('party:id,public_id,name', 'account:id,from_address')
            ->when($tab === 'inbox', fn ($b) => $b->where('direction', 'in'))
            ->when($tab === 'sent', fn ($b) => $b->where('direction', 'out')->whereIn('status', ['queued', 'sent']))
            ->when($tab === 'failed', fn ($b) => $b->where('direction', 'out')->where('status', 'failed'))
            ->when($request->filled('party'), fn ($b) => $b->whereHas('party', fn ($p) => $p->where('public_id', $request->query('party'))))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('subject', 'like', "%{$q}%")->orWhere('from_address', 'like', "%{$q}%")->orWhere('from_name', 'like', "%{$q}%")->orWhere('recipients', 'like', "%{$q}%")))
            ->latest('id')->paginate(30)->withQueryString();

        return view('mail.index', [
            'messages' => $messages,
            'tab' => $tab,
            'counts' => [
                'inbox' => (clone $base)->where('direction', 'in')->whereNull('read_at')->count(),
                'failed' => (clone $base)->where('direction', 'out')->where('status', 'failed')->count(),
            ],
            'accounts' => MailAccount::where('establishment_id', $u->establishment_id)->get(['id', 'public_id', 'from_address', 'imap_enabled', 'synced_at', 'status', 'last_error']),
        ]);
    }

    public function show(Request $request, MailMessage $message): View
    {
        $this->allowed($request);
        $this->own($request, $message);
        if (! $message->isOut() && ! $message->read_at) {
            $message->forceFill(['read_at' => now()])->save();
        }
        $thread = MailMessage::with('user:id,name')->where('establishment_id', $message->establishment_id)
            ->where('thread_id', $message->thread_id)->orderBy('id')->get();

        return view('mail.show', ['message' => $message->load('party', 'account', 'document'), 'thread' => $thread]);
    }

    public function reply(Request $request, MailMessage $message): RedirectResponse
    {
        $this->allowed($request);
        $this->own($request, $message);
        $data = $request->validate(['body' => ['required', 'string', 'max:20000'], 'cc' => ['nullable', 'string', 'max:1000']], [], ['body' => __('نص الرد')]);
        $account = $message->account ?? MailAccount::for($message->establishment_id);
        if (! $account || ! $account->is_active) {
            throw ValidationException::withMessages(['body' => __('لا يوجد بريد مفعّل للرد منه.')]);
        }
        $to = $message->isOut() ? $message->recipients : [$message->from_address];
        $subject = preg_match('/^\s*(re|رد)\s*:/iu', $message->subject) ? $message->subject : 'Re: '.$message->subject;
        $m = $this->mail->queue($account, [
            'kind' => 'reply', 'to' => $to, 'cc' => $this->emails($data['cc'] ?? '', 'cc'), 'subject' => $subject, 'body' => $data['body'], 'parent' => $message,
        ], $request->user());

        return redirect()->route('mail.show', $message)->with(...$this->outcome($m));
    }

    public function retry(Request $request, MailMessage $message): RedirectResponse
    {
        $this->allowed($request);
        $this->own($request, $message);
        abort_unless($message->isOut() && $message->status === 'failed', 404);
        $message->forceFill(['status' => 'queued', 'error' => null])->save();
        SendMailMessage::dispatch($message->id);

        return back()->with(...$this->outcome($message));
    }

    /** مرفق رسالة واردة (محفوظ على القرص الخاص) */
    public function file(Request $request, MailMessage $message, int $n): StreamedResponse
    {
        $this->allowed($request);
        $this->own($request, $message);
        $file = $message->attachments[$n] ?? null;
        abort_unless($file && isset($file['path']) && Storage::disk('local')->exists($file['path']), 404);

        // الصور وPDF تُعرض في المعاينة داخل الصفحة، والباقي تنزيل
        $inline = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'][strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION))] ?? null;

        return $inline && ! $request->boolean('download')
            ? Storage::disk('local')->response($file['path'], $file['name'], ['Content-Type' => $inline, 'X-Content-Type-Options' => 'nosniff'], 'inline')
            : Storage::disk('local')->download($file['path'], $file['name'], ['Content-Type' => 'application/octet-stream']);
    }

    public function invoice(Request $request, Invoice $invoice): RedirectResponse
    {
        $u = $request->user();
        abort_unless($invoice->establishment_id === $u->establishment_id && $u->canAccessBranch($invoice->branch_id) && $invoice->status === 'issued', 404);

        return $this->sendDocument($request, $invoice);
    }

    public function quotation(Request $request, Quotation $quotation, QuotationService $quotes): RedirectResponse
    {
        $u = $request->user();
        abort_unless($quotation->establishment_id === $u->establishment_id && $u->canAccessBranch($quotation->branch_id), 404);
        if ($quotation->status === 'draft') {
            $quotes->markSent($quotation); // الإرسال يجعله «مرسلًا» ويفتح رابطه العام كزر الإرسال
        }

        return $this->sendDocument($request, $quotation);
    }

    public function purchaseOrder(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $orders): RedirectResponse
    {
        $u = $request->user();
        abort_unless($purchaseOrder->establishment_id === $u->establishment_id && $u->canAccessBranch($purchaseOrder->branch_id) && $purchaseOrder->status !== 'cancelled', 404);
        if ($purchaseOrder->status === 'draft') {
            MailService::$paused = true;
            try {
                $orders->send($purchaseOrder);
            } finally {
                MailService::$paused = false;
            }
        }

        return $this->sendDocument($request, $purchaseOrder);
    }

    /** كشف الحساب للعميل أو المورد */
    public function statement(Request $request, Party $party): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);

        return $this->sendDocument($request, $party);
    }

    private function sendDocument(Request $request, Model $doc): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:1000'],
            'cc' => ['nullable', 'string', 'max:1000'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'attach' => ['nullable', 'boolean'],
        ], [], ['to' => __('إلى'), 'cc' => __('نسخة إلى'), 'subject' => __('العنوان'), 'body' => __('نص الرسالة')]);
        $m = $this->mail->sendDocument($doc, [
            'to' => $this->emails($data['to'], 'to'),
            'cc' => $this->emails($data['cc'] ?? '', 'cc'),
            'subject' => $data['subject'],
            'body' => str_replace("\r\n", "\n", $data['body']),
            'attach' => $request->boolean('attach', true),
        ], $request->user());

        return back()->with(...$this->outcome($m));
    }

    /** عناوين مفصولة بفاصلة أو فاصلة منقوطة أو سطر @return list<string> */
    private function emails(string $value, string $field): array
    {
        $list = array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), preg_split('/[,;،\s]+/u', $value)))));
        foreach ($list as $e) {
            if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([$field => __('العنوان «:email» غير صحيح.', ['email' => $e])]);
            }
        }
        if (count($list) > 10) {
            throw ValidationException::withMessages([$field => __('الحد الأقصى عشرة عناوين.')]);
        }

        return $list;
    }

    /** نتيجة الإرسال كما هي بعد الطابور (فوري مع الطابور المتزامن، وإلا «في الطابور») */
    private function outcome(MailMessage $m): array
    {
        $m->refresh();
        $to = implode('، ', $m->recipients);

        return match ($m->status) {
            'sent' => ['status', __('أُرسلت الرسالة إلى :to.', ['to' => $to])],
            'failed' => ['error', __('تعذّر الإرسال: :error', ['error' => $m->error])],
            default => ['status', __('الرسالة إلى :to في طابور الإرسال، وتظهر حالتها في صندوق البريد.', ['to' => $to])],
        };
    }

    /** صندوق البريد لمن يتعامل مع العملاء أو الموردين أو الإعدادات (والسجل الجديد يضبطه لكل دور) */
    private function allowed(Request $request): void
    {
        $u = $request->user();
        abort_unless(collect(['sell', 'quote', 'purchase', 'settings'])->contains(fn ($p) => $u->hasPermission($p)), 403);
    }

    private function own(Request $request, MailMessage $message): void
    {
        abort_unless($message->establishment_id === $request->user()->establishment_id, 404);
    }
}
