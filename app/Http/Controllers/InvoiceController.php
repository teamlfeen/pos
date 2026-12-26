<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PayRequest;
use App\Models\ProductRecall;
use App\Models\ProductRecallContact;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use App\Services\FreeItems;
use App\Services\ReleaseSlips;
use App\Services\ReturnService;
use App\Support\Barcode;
use App\Support\InvoicePdf;
use App\Support\InvoiceView;
use App\Support\Spreadsheet;
use App\Support\StoreDomain;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        $filters = $request->only(['q', 'kind', 'channel', 'branch_id', 'payment_status', 'zatca_status', 'receipt', 'from', 'to']);
        // قنوات المنشأة (TAS-3922): عمود «المصدر» وفلتر «القناة» لمن يبيع بأكثر من قناة، والصندوق والكاشير لمن يبيع من نقطة البيع
        $channels = BranchChannels::forEstablishment($user->establishment);
        $pos = PosControls::sellsPos($user->establishment);
        $query = Invoice::with(array_merge(['branch', 'cashRegister', 'user'], count($channels) > 1 ? ['restaurantOrder.menuRequest'] : []))
            ->where('establishment_id', $user->establishment_id)
            ->whereIn('branch_id', $user->branchIds())
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('buyer_name', 'like', "%{$v}%")))
            ->when($filters['kind'] ?? null, fn ($q, $v) => match ($v) {
                'prepayment' => $q->whereIn('kind', Invoice::PREPAYMENT_KINDS), 'offline' => $q->whereNotNull('offline_at'), default => $q->where('kind', $v)
            })
            ->when(isset(Invoice::CHANNELS[$filters['channel'] ?? '']), fn ($q) => $q->channel($filters['channel']))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['payment_status'] ?? null, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($filters['zatca_status'] ?? null, fn ($q, $v) => $q->where('zatca_status', $v))
            // سند استلام العميل (TAS-2757): غير مستلم أو مستلم
            ->when(in_array($filters['receipt'] ?? null, ['pending', 'signed'], true), fn ($q) => $q->whereHas('deliveryReceipt', fn ($r) => $filters['receipt'] === 'pending' ? $r->whereNull('signed_at') : $r->whereNotNull('signed_at')))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('issued_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('issued_at', '<=', $v));

        if ($format = Spreadsheet::format($request->query('export'))) {
            $kinds = ['sale' => __('بيع'), 'credit_note' => __('مرتجع'), 'prepayment' => __('دفعة مقدمة'), 'prepayment_refund' => __('رد دفعة مقدمة')];
            $pay = ['paid' => __('مدفوعة'), 'partial' => __('جزئي'), 'unpaid' => __('آجل')];

            // بلا نقطة بيع: لا عمود للصندوق، و«الكاشير» هو الموظف الذي أصدرها. وعمود «المصدر» لمن يبيع بأكثر من قناة
            $multi = count($channels) > 1;
            $cols = [[__('الرقم'), true], [__('التاريخ'), true], [__('النوع'), true], [__('المصدر'), $multi], [__('العميل'), true], [__('الرقم الضريبي للعميل'), true], [__('الفرع'), true], [__('الصندوق'), $pos], [$pos ? __('الكاشير') : __('الموظف'), true],
                [__('الخصم'), true], [__('قبل الضريبة'), true], [__('الضريبة'), true], [__('الإجمالي'), true], [__('المدفوع'), true], [__('حالة الدفع'), true], [__('الهيئة'), true], [__('ملاحظة'), true]];
            $keep = array_column($cols, 1);

            return Spreadsheet::download('invoices-'.now(config('app.display_timezone'))->format('Y-m-d'),
                array_values(array_column(array_filter($cols, fn ($c) => $c[1]), 0)),
                $query->latest('issued_at')->latest('id')->limit(Spreadsheet::MAX_ROWS * 4)->get()->map(fn ($i) => array_values(array_filter([
                    $i->number, $i->issued_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'), $kinds[$i->kind] ?? $i->kind, $multi ? __(Invoice::CHANNELS[$i->channel()]) : null,
                    $i->buyer_name ?? __('عميل نقدي'), $i->buyer_vat_number, $i->branch->name, $i->cashRegister?->name, $i->user->name,
                    (float) $i->discount, round((float) $i->total - (float) $i->vat, 2), (float) $i->vat, (float) $i->total, (float) $i->paid,
                    $pay[$i->payment_status] ?? $i->payment_status, $i->zatcaBadge()[0], $i->notes,
                ], fn ($v, $k) => $keep[$k], ARRAY_FILTER_USE_BOTH))), $format, __('الفواتير'));
        }

        $totals = (clone $query)->selectRaw('kind, COUNT(*) c, SUM(total) t, SUM(vat) v')->groupBy('kind')->get()->keyBy('kind');

        // طلبات نقطة البيع على رابط دفع لم يُدفع بعد (TAS-3017): لا فاتورة لها حتى يُدفع
        $pendingLinks = PayRequest::with('party:id,name,phone', 'register:id,name,branch_id')->where('establishment_id', $user->establishment_id)
            ->whereNull('invoice_id')->whereNotNull('cash_register_id')->where('status', 'open')->where('expires_at', '>', now())
            ->whereHas('register', fn ($q) => $q->whereIn('branch_id', $user->branchIds()))->latest('id')->limit(20)->get();

        // مسودات «لم يتم الدفع» (TAS-3279): طلبات لم يكتمل دفعها، تُكمل من نقطة البيع أو تُحذف
        $unpaidDrafts = PayRequest::with('party:id,name,phone', 'register:id,name,branch_id')->where('establishment_id', $user->establishment_id)->unpaidDrafts()
            ->whereHas('register', fn ($q) => $q->whereIn('branch_id', $user->branchIds()))->latest('id')->limit(30)->get();

        return view('invoices.index', [
            'pendingLinks' => $pendingLinks,
            'unpaidDrafts' => $unpaidDrafts,
            'invoices' => $query->withSum('creditNotes as returned_total', 'total')->latest('issued_at')->latest('id')->paginate(25)->withQueryString(),
            'totals' => $totals,
            'filters' => $filters,
            'branches' => $user->establishment->branches()->whereIn('id', $user->branchIds())->get(),
            'channels' => $channels,
            'pos' => $pos,
        ]);
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        if ($request->header('X-Peek')) { // نافذة التفاصيل المنبثقة من القائمة
            return view('invoices._peek', ['invoice' => $invoice->load('items', 'payments', 'party', 'branch', 'cashRegister', 'user', 'originalInvoice', 'creditNotes:id,public_id,original_invoice_id,number,issued_at,total'), 'view' => InvoiceView::data($invoice)]);
        }
        $invoice->load('items.location.branch', 'releaseSlips', 'payments.terminal', 'payments.financialAccount', 'payments.movement.attachments', 'party', 'branch', 'cashRegister', 'user', 'originalInvoice', 'quotation:id,public_id,number,order_number');
        $returned = InvoiceItem::whereIn('original_item_id', $invoice->items->pluck('id'))
            ->selectRaw('original_item_id, SUM(quantity) q')->groupBy('original_item_id')->pluck('q', 'original_item_id');

        return view('invoices.show', [
            'invoice' => $invoice,
            'returned' => $returned,
            'creditNotes' => Invoice::where('original_invoice_id', $invoice->id)->get(),
            'releaseGroups' => ReleaseSlips::for($invoice),
            // وصندوق القناة لفرع بلا محل (بلا وردية)، فيُرد مبلغ طلب المنيو أو المتجر هناك (TAS-3929)
            'registers' => CashRegister::with('openSession', 'terminals')->where('branch_id', $invoice->branch_id)->where('is_active', true)->get()
                ->when(CashRegister::forOrders($invoice->branch), fn ($c, $ch) => $c->push($ch->load('openSession', 'terminals'))),
            'accounts' => FinancialAccount::where('establishment_id', $invoice->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->get(),
            // قادم من استدعاء منتج: نافذة المرتجع تُفتح بسطر القطعة وسبب الاستدعاء
            'recallContact' => $request->filled('recall') ? ProductRecallContact::with('recall')->where('invoice_id', $invoice->id)
                ->whereHas('recall', fn ($q) => $q->where('establishment_id', $invoice->establishment_id))->find((int) $request->query('recall')) : null,
        ]);
    }

    public function print(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        $format = $request->query('format', $invoice->cashRegister?->printer_type === 'a4' ? 'a4' : 'thermal');
        // نسخة المحاسبة: الفاتورة نفسها بعلامتها، وفي آخرها أوامر الفسح، وبلا القسائم (رموزها للعميل فقط)
        $accounting = $request->query('copy') === 'accounting' ? [
            'copyLabel' => 'نسخة المحاسبة',
            'releaseGroups' => ReleaseSlips::for($invoice),
            'coupons' => [],
        ] : [];
        // إعادة طباعة من نقطة البيع (TAS-2892): علامة «نسخة» على المطبوع، وتُسجَّل في سجل الفاتورة (من طبع ومتى وبأي مقاس)
        if ($request->query('copy') === 'reprint') {
            $accounting = [];
            // من معاينة نقطة البيع (log=print): لا تُسجَّل بفتح المعاينة ولا بتبديل المقاس، بل حين يضغط «طباعة» في النافذة (TAS-3608)
            if ($request->query('log') === 'print') {
                $accounting['printLogUrl'] = route('invoices.reprinted', [$invoice, 'format' => $request->query('format') === 'a4' ? 'a4' : 'thermal']);
                $n = count($invoice->meta['reprints'] ?? []) + 1;
            } else {
                // autoprint (طباعة آخر فاتورة، والتطبيق) طبعة فعلية بكل فتح، وفتح الصفحة يدويًا يُحدَّث بلا تكرار
                $this->logReprint($request, $invoice, $request->boolean('autoprint') ? 5 : 60);
                $n = max(1, count($invoice->meta['reprints'] ?? []));
            }
            // رقم الإعادة على النسخة (طلب حسن 21/12)، بالعربية كبقية الفاتورة المطبوعة لا بلغة واجهة الكاشير (BUG-3685)
            $accounting['copyLabel'] = 'نسخة — إعادة طباعة رقم '.$n;
        }

        // قالب الطباعة: ?tpl لقالب بعينه، وpreview خيارات غير محفوظة للمعاينة الحية (لصاحب إعدادات الطباعة)
        $tplKey = $request->filled('tpl') ? (string) $request->query('tpl') : null;
        $preview = $request->user()->isOwner() ? (array) $request->query('preview', []) : [];

        if ($format === 'a4') {
            return view('invoices.a4', $accounting + InvoiceView::printable($invoice, 'a4', false, $tplKey, $preview) + [
                'pdfUrl' => route('invoices.pdf', [$invoice, 'download' => 1, 'tpl' => $tplKey]),
                'formats' => $this->printFormats($invoice, 'a4', (string) $request->query('copy'), $request->query('log') === 'print'),
            ]);
        }

        $width = (int) $request->query('width', $invoice->cashRegister?->printer_type === 'thermal58' ? 58 : 80);

        $width = in_array($width, [58, 80], true) ? $width : 80;

        return view('invoices.thermal', $accounting + InvoiceView::printable($invoice, (string) $width, false, $tplKey, $preview) + [
            'width' => $width,
            'pdfUrl' => route('invoices.pdf', [$invoice, 'format' => (string) $width, 'download' => 1, 'tpl' => $tplKey]),
            'backUrl' => route('invoices.show', $invoice),
            'formats' => $this->printFormats($invoice, (string) $width, (string) $request->query('copy'), $request->query('log') === 'print'),
        ]);
    }

    /** «طباعة» في نافذة المعاينة: نسخة واحدة في سجل الطباعة بالمقاس المعروض */
    public function reprinted(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $request->validate(['format' => ['nullable', 'in:a4,thermal']]);
        $this->logReprint($request, $invoice, 5);

        return response()->json(['reprints' => count($invoice->meta['reprints'] ?? [])]);
    }

    /** إضافة مجانية بعد إصدار الفاتورة (TAS-3965): صرف خامة مرتبط بالفاتورة دون تغيير مبلغها */
    public function freeItems(Request $request, Invoice $invoice, FreeItems $free): JsonResponse|RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'free' => ['required', 'array', 'min:1', 'max:20'],
            'free.*.product_id' => ['required', 'integer'],
            'free.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'free.*.invoice_item_id' => ['nullable', 'integer'],
        ]);
        $free->addAfter($invoice, $data['free'], $request->user());
        $message = __('سُجّلت الإضافة المجانية على الفاتورة :number وخُصمت من المخزون.', ['number' => $invoice->number]);

        return $request->expectsJson() ? response()->json(['message' => $message, 'free' => FreeItems::lines($invoice)]) : back()->with('status', $message);
    }

    /** سجل إعادة الطباعة في meta.reprints (آخر 50)؛ تحديث صفحة الطباعة نفسها خلال دقيقة لا يُكرر السطر، و«طباعة» الصريحة تمنع النقرة المزدوجة فقط (5 ثوانٍ)، فكل طبعة بعدها نسخة جديدة برقمها */
    private function logReprint(Request $request, Invoice $invoice, int $window = 60): void
    {
        $meta = $invoice->meta ?? [];
        $log = $meta['reprints'] ?? [];
        $format = $request->query('format') === 'a4' ? 'a4' : 'thermal';
        $prev = end($log) ?: null;
        if ($prev && $prev['user_id'] === $request->user()->id && $prev['format'] === $format && now()->diffInSeconds(Carbon::parse($prev['at'])->addSeconds($window), false) > 0) {
            return;
        }
        $log[] = ['user_id' => $request->user()->id, 'name' => $request->user()->name, 'at' => now()->toIso8601String(), 'format' => $format];
        $invoice->forceFill(['meta' => ['reprints' => array_slice($log, -50)] + $meta])->saveQuietly();
    }

    /** مقاسات الطباعة (A4 والحراري 80 و58): أزرار في شريط الصفحة، وتنقلها نافذة المعاينة إلى رأسها */
    private function printFormats(Invoice $invoice, string $current, string $copyOf, bool $logOnPrint = false): array
    {
        $copy = in_array($copyOf, ['accounting', 'reprint'], true) ? ['copy' => $copyOf] : [];
        $copy += $logOnPrint && $copyOf === 'reprint' ? ['log' => 'print'] : [];

        return collect(['a4' => 'A4', '80' => 'حراري 80 ملم', '58' => 'حراري 58 ملم'])->map(fn ($label, $key) => [
            'label' => __($label),
            'url' => route('invoices.print', [$invoice, 'format' => $key === 'a4' ? 'a4' : 'thermal'] + ($key === 'a4' ? [] : ['width' => (int) $key]) + $copy),
            'active' => (string) $key === $current, // مفتاحا 80 و58 يصيران أرقامًا في المصفوفة
        ])->values()->all();
    }

    /** تسليم أصناف مكان صرف للعميل؛ التراجع عن التسليم لصاحب صلاحية الموافقة */
    public function deliverRelease(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        $data = $request->validate([
            'location' => ['required', 'integer'],
            'delivered' => ['required', 'boolean'],
            'received_by' => ['nullable', 'string', 'max:120'],
        ]);
        $group = ReleaseSlips::for($invoice)->firstWhere('location.id', (int) $data['location']);
        abort_unless($group, 404);
        $delivered = (bool) $data['delivered'];
        abort_if(! $delivered && ! $request->user()->can('approve'), 403);
        ReleaseSlips::deliver($invoice, $group['location'], $request->user(), $delivered, $data['received_by'] ?? null);

        return redirect()->to(route('invoices.show', $invoice).'#tab-items')
            ->with('status', $delivered ? __('سُلّمت أصناف :place.', ['place' => $group['location']->name]) : __('أُلغي تسليم أصناف :place.', ['place' => $group['location']->name]));
    }

    /** ورقة الفسح: ?location= لمكان واحد (بدونه كل الأماكن)، وformat=a4|thermal و width=58|80 */
    public function releaseSlip(Request $request, Invoice $invoice): View
    {
        $this->authorizeInvoice($request, $invoice);
        $groups = ReleaseSlips::for($invoice);
        if ($request->filled('location')) {
            $groups = $groups->where('location.id', $request->integer('location'))->values();
        }
        abort_if($groups->isEmpty(), 404);
        $user = $request->user();
        $slips = $groups->map(function ($g) use ($invoice, $user) {
            $slip = $invoice->releaseSlips()->where('location_id', $g['location']->id)->first();
            // إعادة فتح نفس الصفحة خلال دقيقتين (معاينة ثم طباعة) ما تُحسب نسخة جديدة
            $recent = $slip && $slip->printed_by === $user->id && $slip->last_printed_at?->gt(now()->subMinutes(2));

            return $g + ['slip' => $recent ? $slip : ReleaseSlips::printed($invoice, $g['location'], $user)];
        });
        $format = $request->query('format', $invoice->cashRegister?->printer_type === 'a4' ? 'a4' : 'thermal');
        $width = (int) $request->query('width', $invoice->cashRegister?->printer_type === 'thermal58' ? 58 : 80);
        $invoice->loadMissing('establishment', 'branch', 'party', 'user', 'cashRegister');

        return view('invoices.release-slip', [
            'invoice' => $invoice,
            'est' => $invoice->establishment,
            'slips' => $slips,
            'format' => $format === 'a4' ? 'a4' : 'thermal',
            'width' => in_array($width, [58, 80], true) ? $width : 80,
            'barcode' => Barcode::code128DataUri($invoice->number, 40),
            'backUrl' => route('invoices.show', $invoice),
        ]);
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        $this->authorizeInvoice($request, $invoice);

        return $this->pdfResponse($invoice, (string) $request->query('format', 'a4'), $request->boolean('download'), $request->filled('tpl') ? (string) $request->query('tpl') : null);
    }

    /** رابط عام برمز 40 حرف (للعميل عبر واتساب/SMS) */
    public function publicShow(Request $request, string $token): View
    {
        $invoice = Invoice::where('public_token', $token)->where('status', 'issued')->firstOrFail();

        return view('invoices.a4', InvoiceView::printable($invoice, 'a4') + ['pdfUrl' => StoreDomain::route('invoices.public.pdf', $token), 'public' => true]);
    }

    public function publicPdf(string $token): Response
    {
        $invoice = Invoice::where('public_token', $token)->where('status', 'issued')->firstOrFail();

        return $this->pdfResponse($invoice, 'a4');
    }

    public function storeReturn(Request $request, Invoice $invoice, ReturnService $returns): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);
        abort_unless($request->user()->can('return'), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'items' => ['required', 'array'],
            'items.*.invoice_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'refund.method' => ['required', Rule::in(['cash', 'card', 'transfer', 'credit', 'gift_card', 'bnpl', 'online'])],
            'refund.payment_terminal_id' => ['nullable', 'integer'],
            'refund.financial_account_id' => ['nullable', 'integer'],
            'refund.reference' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:255'],
            'restock_codes' => ['boolean'], // رموز المنتجات الرقمية المرتجعة تعود إلى المخزون (إن لم يُعرض الرمز في صفحة التسليم)
            'items.*.serials' => ['nullable', 'string', 'max:2000'],
            'recall_id' => ['nullable', 'integer'],
        ]);
        $register = CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->where('branch_id', $invoice->branch_id)->findOrFail($data['cash_register_id']);
        $note = $returns->create($invoice, $register, $data, $request->user());
        $recall = ! empty($data['recall_id']) ? ProductRecall::where('establishment_id', $invoice->establishment_id)->find($data['recall_id']) : null;
        if ($recall) {
            return redirect()->route('recalls.show', $recall)->with('status', __('تم إصدار إشعار دائن :number وتحديث حالة العميل إلى «أرجع القطعة».', ['number' => $note->number]));
        }

        $credit = GiftCard::where('invoice_id', $note->id)->first();

        return redirect()->route('invoices.show', $note)->with('status', $credit
            ? __('تم إصدار إشعار دائن :number. رصيد الاسترجاع على القسيمة :code بمبلغ :amount — اطبعها من صفحتها.', ['number' => $note->number, 'code' => $credit->displayCode(), 'amount' => number_format((float) $credit->initial_amount, 2)])
            : __('تم إصدار إشعار دائن :number.', ['number' => $note->number]));
    }

    private function pdfResponse(Invoice $invoice, string $format, bool $download = false, ?string $template = null): Response
    {
        $format = in_array($format, ['a4', '58', '80'], true) ? $format : 'a4';

        return response(InvoicePdf::render($invoice, $format, $template), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$invoice->number.'.pdf"',
        ]);
    }

    private function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        $user = $request->user();
        abort_unless($invoice->establishment_id === $user->establishment_id && $user->canAccessBranch($invoice->branch_id), 404);
    }
}
