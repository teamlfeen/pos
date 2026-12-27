<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Services\GiftCardService;
use App\Support\Barcode;
use App\Support\GiftCardArt;
use App\Support\InvoicePdf;
use App\Support\InvoiceTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** بطاقات الهدايا والقسائم: البيع والقسائم الترويجية والشحن والإلغاء والطباعة وفحص الرصيد */
class GiftCardController extends Controller
{
    public function __construct(private readonly GiftCardService $service) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('manage-cash'), 403);
        $est = $u->establishment;
        // مسح الباركود في البحث يفتح البطاقة مباشرة
        $exact = GiftCard::where('establishment_id', $est->id)->where('code', GiftCard::normalize($request->query('q')))->first();
        if ($exact) {
            return redirect()->route('gift-cards.show', $exact);
        }
        $base = GiftCard::where('establishment_id', $est->id);
        $status = $request->query('status', 'active');
        $type = $request->query('type');
        $list = (clone $base)->with('party:id,public_id,name', 'branch:id,public_id,code', 'user:id,public_id,name')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('batch'), fn ($q, $v) => $q->where('batch', $v))
            ->when($request->query('q'), function ($q, $v) {
                $code = GiftCard::normalize($v);
                $q->where(fn ($w) => $w->where('recipient_name', 'like', "%{$v}%")->orWhere('recipient_phone', 'like', "%{$v}%")
                    ->when(strlen($code) >= 4, fn ($c) => $c->orWhere('code', 'like', "%{$code}%"))
                    ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$v}%")));
            })
            ->latest('id')->paginate(25)->withQueryString();
        $monthStart = now($this->tz())->startOfMonth()->tz(config('app.timezone'));
        $tx = GiftCardTransaction::where('establishment_id', $est->id);
        $soon = now($this->tz())->addDays(30)->toDateString();

        return view('gift-cards.index', [
            'list' => $list,
            'status' => $status,
            'type' => $type,
            'counts' => (clone $base)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'summary' => [
                'outstanding' => round((float) (clone $base)->where('status', 'active')->sum('balance'), 2),
                'active' => (clone $base)->where('status', 'active')->count(),
                'sold_month' => round((float) (clone $tx)->whereIn('type', ['issue', 'topup'])->whereNotNull('cash_movement_id')->where('created_at', '>=', $monthStart)->sum('amount'), 2),
                'redeemed_month' => round(-(float) (clone $tx)->where('type', 'redeem')->where('created_at', '>=', $monthStart)->sum('amount'), 2),
                'expiring' => (clone $base)->where('status', 'active')->where('balance', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<=', $soon)->count(),
                'breakage_year' => round(-(float) (clone $tx)->where('counter', 'gift_card_breakage')->where('created_at', '>=', now($this->tz())->startOfYear()->tz(config('app.timezone')))->sum('amount'), 2),
            ],
            'settings' => GiftCardService::settings($est),
            'suggested' => GiftCardArt::suggest($est),
            'parties' => Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
            'branches' => $est->branches()->whereIn('id', $u->branchIds())->get(['id', 'code', 'name']),
            ...$this->payOptions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('manage-cash'), 403);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.GiftCardService::MAX_AMOUNT],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
            ...$this->holderRules($u),
            ...$this->payRules($request),
        ], ['reference.required_if' => __('اكتب رقم التحويل.'), 'expires_on.required_if' => __('اختر تاريخ انتهاء الصلاحية.')], ['amount' => __('قيمة البطاقة'), 'expires_on' => __('تاريخ الصلاحية')]);
        $cards = $this->service->sell($this->register($data), $this->service->resolveValidity($data), $u);

        return $this->issued($cards, 'sold');
    }

    public function storePromo(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('price-override'), 403);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:'.GiftCardService::MAX_AMOUNT],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'branch_id' => ['nullable', Rule::in($u->branchIds())],
            'note' => ['required', 'string', 'max:255'],
            ...$this->holderRules($u),
        ], ['expires_on.required_if' => __('اختر تاريخ انتهاء الصلاحية.')], ['amount' => __('قيمة القسيمة'), 'note' => __('سبب الإصدار'), 'expires_on' => __('تاريخ الصلاحية')]);
        $cards = $this->service->issuePromo($u->establishment, $data['branch_id'] ?? null, $this->service->resolveValidity($data), $u);

        return $this->issued($cards, 'issued');
    }

    private function issued($cards, string $action): RedirectResponse
    {
        $first = $cards->first();
        $messages = [
            'sold' => ['promo' => ['تم بيع قسيمة :code بقيمة :amount.', 'تم بيع :count قسائم بقيمة :amount.'], 'card' => ['تم بيع بطاقة :code بقيمة :amount.', 'تم بيع :count بطاقات بقيمة :amount.']],
            'issued' => ['promo' => ['تم إصدار قسيمة :code بقيمة :amount.', 'تم إصدار :count قسائم بقيمة :amount.'], 'card' => ['تم إصدار بطاقة :code بقيمة :amount.', 'تم إصدار :count بطاقات بقيمة :amount.']],
        ];
        $msg = __($messages[$action][$first->type === 'promo' ? 'promo' : 'card'][$cards->count() > 1 ? 1 : 0], [
            'count' => $cards->count(), 'code' => $first->displayCode(), 'amount' => number_format((float) $first->initial_amount, 2),
        ]);

        return $cards->count() > 1
            ? redirect()->route('gift-cards.index', ['batch' => $first->batch, 'status' => 'all'])->with('status', $msg)->with('print_url', route('gift-cards.batch', $first->batch))
            : redirect()->route('gift-cards.show', $first)->with('status', $msg)->with('print_url', route('gift-cards.print', $first));
    }

    public function show(Request $request, GiftCard $giftCard): View
    {
        $this->authorizeCard($request, $giftCard);

        return view('gift-cards.show', [
            'card' => $giftCard->load('party', 'branch', 'user', 'invoice'),
            'transactions' => $giftCard->transactions()->with('invoice:id,public_id,number,kind', 'movement.financialAccount', 'movement.terminal', 'user:id,public_id,name', 'branch:id,public_id,code')->get(),
            'design' => GiftCardArt::of($giftCard, $request->user()->establishment),
            'publicUrl' => \App\Support\StoreDomain::route('gift-cards.public', $giftCard->public_token),
            ...$this->payOptions($request),
        ]);
    }

    public function topUp(Request $request, GiftCard $giftCard): RedirectResponse
    {
        $this->authorizeCard($request, $giftCard);
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], ...$this->payRules($request)], ['reference.required_if' => __('اكتب رقم التحويل.')]);
        $this->service->topUp($giftCard, $this->register($data), $data, $request->user());

        return back()->with('status', __('تم شحن البطاقة بـ :amount.', ['amount' => number_format((float) $data['amount'], 2)]));
    }

    /** تغيير تصميم بطاقة قائمة (قبل طباعتها أو لإعادة طباعتها بشكل آخر) */
    public function design(Request $request, GiftCard $giftCard): RedirectResponse
    {
        $this->authorizeCard($request, $giftCard);
        $data = $request->validate(['design' => ['required', Rule::in(GiftCardArt::keys())]], [], ['design' => __('التصميم')]);
        $giftCard->update(['design' => $data['design']]);

        return back()->with('status', __('تم تغيير تصميم البطاقة إلى «:name».', ['name' => GiftCardArt::options()[$data['design']]]));
    }

    public function extend(Request $request, GiftCard $giftCard): RedirectResponse
    {
        $this->authorizeCard($request, $giftCard);
        abort_unless($request->user()->can('price-override'), 403);
        $data = $request->validate(['expires_on' => ['required', 'date', 'after_or_equal:today']], [], ['expires_on' => __('تاريخ الصلاحية')]);
        $this->service->extend($giftCard, $data['expires_on'], $request->user());

        return back()->with('status', __('أصبحت البطاقة صالحة حتى :date.', ['date' => $data['expires_on']]));
    }

    public function cancel(Request $request, GiftCard $giftCard): RedirectResponse
    {
        $this->authorizeCard($request, $giftCard);
        $u = $request->user();
        abort_unless($u->can('manage-cash') && $u->can('price-override'), 403);
        $refund = $request->input('refund') === 'cash';
        $data = $request->validate([
            'note' => ['required', 'string', 'max:255'],
            ...($refund ? $this->payRules($request) : []),
        ], ['reference.required_if' => __('اكتب رقم التحويل.')], ['note' => __('سبب الإلغاء')]);
        $balance = (float) $giftCard->balance;
        $this->service->cancel($giftCard, $u, $data['note'], $refund ? $this->register($data) : null, $data);

        return back()->with('status', $balance > 0 ? ($refund ? __('أُلغيت البطاقة ورُد رصيدها :amount للعميل.', ['amount' => number_format($balance, 2)]) : ($giftCard->type === 'promo' ? __('أُلغيت البطاقة وتحوّل رصيدها :amount لعكس مصروف القسائم.', ['amount' => number_format($balance, 2)]) : __('أُلغيت البطاقة وتحوّل رصيدها :amount لإيراد أرصدة غير مستخدمة.', ['amount' => number_format($balance, 2)]))) : __('أُلغيت البطاقة.'));
    }

    /** فحص رصيد للصندوق (نقطة البيع) */
    public function lookup(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('manage-cash'), 403);
        $card = $this->service->find($u->establishment_id, $request->query('code'), $request->query('pin'));

        return response()->json(self::payload($card));
    }

    public static function payload(GiftCard $card): array
    {
        return [
            'id' => $card->id, 'key' => $card->public_id, 'code' => $card->code, 'masked' => $card->maskedCode(), 'type' => $card->type, 'type_label' => GiftCard::TYPES[$card->type],
            'balance' => (float) $card->balance, 'status' => $card->status, 'status_label' => GiftCard::STATUSES[$card->status],
            'expires_on' => $card->expires_on?->format('Y-m-d'), 'holder' => $card->recipient_name,
            'problem' => GiftCardService::problem($card), 'needs_pin' => (bool) $card->pin,
        ];
    }

    /** طباعة البطاقة: card = بطاقة بحجم البطاقة البنكية، 80/58 = حراري، pdf = ملف */
    public function print(Request $request, GiftCard $giftCard): Response|View
    {
        $this->authorizeCard($request, $giftCard);

        return $this->render($request, collect([$giftCard]), __('بطاقة هدية :code', ['code' => $giftCard->maskedCode()]));
    }

    public function batch(Request $request, string $batch): Response|View
    {
        $cards = GiftCard::where('establishment_id', $request->user()->establishment_id)->where('batch', $batch)->orderBy('id')->get();
        abort_if($cards->isEmpty(), 404);
        abort_unless($request->user()->can('sell') || $request->user()->can('manage-cash'), 403);

        return $this->render($request, $cards, __('إصدار :batch', ['batch' => $batch]));
    }

    private function render(Request $request, $cards, string $title): Response|View
    {
        $format = in_array($request->query('format'), ['card', '80', '58', 'a4'], true) ? $request->query('format') : 'card';
        $pdf = $request->boolean('pdf');
        $est = $request->user()->establishment;
        $data = [
            'cards' => $cards->map(fn (GiftCard $c) => [
                'card' => $c,
                'design' => GiftCardArt::of($c, $est),
                'barcode' => Barcode::code128DataUri($c->code, 46),
                'qr' => Barcode::qrDataUri(\App\Support\StoreDomain::route('gift-cards.public', $c->public_token), 150),
            ]),
            'est' => $est, 'format' => $format, 'forPdf' => $pdf, 'title' => $title,
            // الشعار وحجمه من إعدادات الفاتورة المطبوعة، فتحمل البطاقة هوية المنشأة نفسها
            'terms' => InvoiceTerms::for($est),
            'autoprint' => $request->boolean('autoprint'),
        ];
        if (! $pdf) {
            return view('gift-cards.print', $data);
        }
        $html = view('gift-cards.print', $data)->render();
        $width = in_array($format, ['80', '58'], true) ? (int) $format : null;

        return response(InvoicePdf::fromHtml($html, $title, $width, $width ? 150 : 297), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="gift-card.pdf"',
        ]);
    }

    /** صفحة عامة لفحص الرصيد من QR البطاقة (بدون الرقم الكامل) */
    public function public(string $token): View
    {
        $card = GiftCard::where('public_token', $token)->firstOrFail();

        $est = Establishment::find($card->establishment_id);

        return view('gift-cards.public', [
            'card' => $card,
            'est' => $est,
            'design' => GiftCardArt::of($card, $est),
            'uses' => $card->transactions()->whereIn('type', ['issue', 'redeem', 'refund', 'topup', 'expire'])->latest('id')->limit(10)->get(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('settings'), 403);
        $data = $request->validate([
            'validity_months' => ['required', 'integer', 'min:0', 'max:120'], 'require_pin' => ['nullable', 'boolean'],
            'design' => ['nullable', Rule::in(['auto', ...GiftCardArt::keys()])],
            // الرصيد المدفوع مسبقًا (TAS-3372)
            'prepaid_on' => ['nullable', 'boolean'],
            'prepaid_min' => ['nullable', 'numeric', 'min:1', 'max:'.GiftCardService::MAX_AMOUNT],
            'prepaid_max' => ['nullable', 'numeric', 'gte:prepaid_min', 'max:'.GiftCardService::MAX_AMOUNT],
        ], [], ['validity_months' => __('مدة الصلاحية'), 'design' => __('التصميم'), 'prepaid_min' => __('أقل مبلغ للشحن'), 'prepaid_max' => __('أعلى مبلغ للشحن')]);
        $est = $u->establishment;
        $old = \App\Wallet\Prepaid::settings($est);
        // auto = حسب النشاط الرئيسي (لا يُحفظ مفتاح، فيتبع تغيّر النشاط)
        $design = ($data['design'] ?? 'auto') === 'auto' ? null : $data['design'];
        $est->update(['settings' => [...($est->settings ?? []), 'gift_cards' => ['validity_months' => (int) $data['validity_months'], 'require_pin' => (bool) ($data['require_pin'] ?? false), 'design' => $design,
            'prepaid' => ['on' => (bool) ($data['prepaid_on'] ?? false), 'min' => round((float) ($data['prepaid_min'] ?? $old['min']), 2), 'max' => round((float) ($data['prepaid_max'] ?? $old['max']), 2)]]]]);

        return back()->with('status', __('تم حفظ إعدادات بطاقات الهدايا.'));
    }

    // ───────────────────────── مشترك ─────────────────────────

    private function authorizeCard(Request $request, GiftCard $card): void
    {
        $u = $request->user();
        abort_unless($card->establishment_id === $u->establishment_id && ($u->can('sell') || $u->can('manage-cash')), 404);
    }

    private function holderRules($u): array
    {
        return [
            'party_id' => ['nullable', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:255'],
            'validity' => ['nullable', Rule::in([...array_map('strval', GiftCardService::VALIDITY_MONTHS), 'none', 'custom'])],
            'expires_on' => ['nullable', 'date', 'after:today', 'required_if:validity,custom'],
            'design' => ['nullable', Rule::in(GiftCardArt::keys())],
        ];
    }

    private function registers(Request $request)
    {
        return CashRegister::with('branch', 'openSession')->forUser($request->user())->where('is_active', true)->get();
    }

    private function payOptions(Request $request): array
    {
        return [
            'registers' => $this->registers($request),
            'terminals' => PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $request->user()->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
        ];
    }

    private function payRules(Request $request): array
    {
        return [
            'cash_register_id' => ['required', Rule::in($this->registers($request)->pluck('id')->all())],
            'method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
        ];
    }

    private function register(array $data): CashRegister
    {
        return CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']);
    }
}
