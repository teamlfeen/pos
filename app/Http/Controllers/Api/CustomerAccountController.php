<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Services\Aging;
use App\Services\CustomerCollection;
use App\Services\PartyStatement;
use App\Services\PartyVoucherService;
use App\Services\PaymentMethods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** حساب العميل في التطبيق (البائع/المحصّل): الرصيد والأعمار والفواتير المفتوحة وآخر الحركات، ومشاركة رابط الكشف والتذكير */
class CustomerAccountController extends Controller
{
    public function show(Request $request, Party $party): JsonResponse
    {
        $this->authorizeParty($request, $party);
        $aging = Aging::forParty($party);
        // الأعمار لأي طرف عليه رصيد: مستحق لنا (عميل) أو علينا (مورد)
        $receivable = $aging && $aging['side'] === 'customers';
        $customer = $party->is_customer && $this->canCustomers($request->user());
        $rows = PartyStatement::rows($party, true);

        return response()->json(['data' => [
            'id' => $party->id, 'key' => $party->public_id, 'code' => $party->code, 'name' => $party->name, 'kind' => $party->kind, 'phone' => $party->phone, 'vat_number' => $party->vat_number,
            'balance' => (float) $party->balance,
            'credit_limit' => (float) $party->credit_limit ?: null,
            'available_credit' => (float) $party->credit_limit > 0 ? round(max(0, (float) $party->credit_limit - (float) $party->balance), 2) : null,
            'payment_terms_days' => $party->payment_terms_days,
            'side' => $aging['side'] ?? null, 'is_customer' => (bool) $party->is_customer, 'is_supplier' => (bool) $party->is_supplier,
            'overdue' => $aging ? $aging['overdue'] : 0,
            'buckets' => collect(Aging::BUCKETS)->map(fn ($label, $k) => ['key' => $k, 'label' => $label, 'amount' => $aging ? $aging['buckets'][$k] : 0])->values(),
            'open_documents' => $aging ? collect($aging['docs'])->map(fn ($d) => collect($d)->only(['id', 'number', 'date', 'due', 'open', 'days']))->values() : [],
            'movements' => $rows->reverse()->take(30)->map(fn ($r) => [
                'date' => $r['date']->toIso8601String(), 'document' => $r['doc'], 'description' => $r['desc'],
                'debit' => $r['debit'], 'credit' => $r['credit'], 'balance' => $r['balance'], 'url' => $r['url'],
            ])->values(),
            'statement_url' => $customer ? $party->statementUrl() : null,
            'reminder_url' => $customer && $receivable ? Aging::reminderUrl($party, $aging, $party->establishment->displayBrand()) : null,
            'collect' => $customer ? $this->collectOptions($request) : null,
        ]]);
    }

    /** تحصيل دفعة من العميل (صلاحية collect): النقد عهدة على المحصّل حتى يسلّمه للصندوق */
    public function collect(Request $request, Party $party, CustomerCollection $collections): JsonResponse
    {
        $this->authorizeParty($request, $party, true);
        abort_unless($request->user()->can('collect'), 403);
        $data = $request->validate([
            'method' => ['required', 'in:cash,card,transfer,cheque'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'register_id' => ['nullable', 'integer'],
            'payment_terminal_id' => ['nullable', 'integer', 'required_if:method,card'],
            'financial_account_id' => ['nullable', 'integer', 'required_if:method,transfer'],
            // المرجع والحقول والمرفقات (أرقام مرفقات مرفوعة من POST payment-attachments) حسب طريقة الدفع
            'reference' => ['nullable', 'string', 'max:100'],
            'details' => ['nullable', 'array:'.implode(',', array_keys(PaymentMethods::FIELDS))],
            'details.*' => ['nullable', 'string', 'max:100'],
            'attachments' => ['nullable', 'array:'.implode(',', array_keys(PaymentMethods::ATTACHMENTS))],
            'attachments.*' => ['nullable', 'string', 'max:24'],
            'cheque_number' => ['nullable', 'string', 'max:40', 'required_if:method,cheque'],
            'cheque_bank' => ['nullable', 'string', 'max:100', 'required_if:method,cheque'],
            'due_date' => ['nullable', 'date', 'after:2000-01-01', 'before:+5 years', 'required_if:method,cheque'],
            'note' => ['nullable', 'string', 'max:200'],
            // فواتير محددة يسددها التحصيل: [id => المبلغ] (الباقي على الأقدم)
            'allocations' => ['nullable', 'array', 'max:200'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ], ['payment_terminal_id.required_if' => __('اختر جهاز الشبكة.'), 'financial_account_id.required_if' => __('اختر الحساب المحوَّل إليه.')]
            + PartyVoucherService::PAYMENT_MESSAGES);
        $movement = $collections->collect($party, $request->user(), $data);

        return response()->json(['data' => [
            'id' => $movement->id, 'amount' => (float) $movement->amount, 'method' => $movement->method, 'method_label' => CashMovement::VOUCHER_METHODS[$movement->method],
            'in_custody' => $movement->register_session_id === null && $movement->method === 'cash',
            'balance' => (float) $party->balance,
            'voucher_number' => $movement->voucher_number,
            'voucher_url' => $movement->voucherPublicUrl(),
            'receipt_whatsapp_url' => CustomerCollection::receiptWhatsapp($party, $movement),
        ]], 201);
    }

    /**
     * «تحصيلاتي» للمحصّل: إجمالي اليوم حسب الطريقة، والنقد اللي لسه في عهدته (ما تسلّم للصندوق)،
     * والقائمة = تحصيلات آخر ?days= يوم (افتراضي اليوم) + أي نقد في العهدة أو ورقة شيك معه مهما كان قديم.
     */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('collect'), 403);
        $tz = config('app.display_timezone');
        $days = max(1, min(31, (int) $request->query('days', 1)));
        $today = now($tz)->startOfDay()->tz(config('app.timezone'));
        $from = now($tz)->startOfDay()->subDays($days - 1)->tz(config('app.timezone'));
        $mine = CashMovement::where('establishment_id', $user->establishment_id)->where('user_id', $user->id)
            ->where('category', 'customer_payment')->active()->where('direction', 'in')->where('channel', 'app');
        $custodyIds = FinancialAccount::where('custodian_id', $user->id)->pluck('id');
        $inCustody = fn ($m) => $m->method === 'cash' && $custodyIds->contains($m->financial_account_id) && ! $m->custody_transfer_id;
        $held = fn ($m) => $m->method === 'cheque' && $m->cheque?->status === 'pending' && $m->cheque->isWithCollector();
        $items = (clone $mine)->with('party:id,public_id,name,phone', 'custodyTransfer:id,public_id,number,transfer_date,status', 'terminal:id,public_id,name', 'financialAccount:id,name', 'cheque')
            ->where(fn ($q) => $q->where('created_at', '>=', $from)->orWhere(fn ($w) => $w->where('method', 'cash')->whereIn('financial_account_id', $custodyIds)->whereNull('custody_transfer_id'))
                ->orWhereHas('cheque', fn ($c) => $c->where('status', 'pending')->withCollector()))
            ->latest()->limit(200)->get();
        $todayRows = $items->filter(fn ($m) => $m->created_at >= $today);
        $custody = $items->filter($inCustody);
        $cheques = $items->filter($held);

        return response()->json(['data' => [
            'today' => ['count' => $todayRows->count(), 'total' => round((float) $todayRows->sum('amount'), 2),
                'by_method' => collect(CashMovement::VOUCHER_METHODS)->map(fn ($label, $k) => ['method' => $k, 'label' => $label, 'amount' => round((float) $todayRows->where('method', $k)->sum('amount'), 2)])->values()],
            'custody' => ['amount' => round((float) $custody->sum('amount'), 2), 'count' => $custody->count(),
                'oldest_at' => $custody->min('created_at')?->toIso8601String(),
                // رصيد حساب العهدة كامل (يشمل نقد طلبات التوصيل) والحد من بيانات المستخدم
                'balance' => $user->custodyBalance(), 'limit' => $user->custody_limit === null ? null : (float) $user->custody_limit],
            // أوراق شيكات معه لسه ما سلّمها للمكتب
            'cheques_held' => ['count' => $cheques->count(), 'amount' => round((float) $cheques->sum('amount'), 2)],
            'days' => $days,
            'items' => $items->map(fn (CashMovement $m) => [
                'id' => $m->id, 'amount' => (float) $m->amount, 'method' => $m->method, 'method_label' => CashMovement::VOUCHER_METHODS[$m->method] ?? $m->method,
                'reference' => $m->reference, 'at' => $m->created_at->toIso8601String(),
                'party' => $m->party ? ['id' => $m->party->id, 'name' => $m->party->name] : null,
                'via' => match ($m->method) {
                    'card' => $m->terminal?->name, 'transfer' => $m->financialAccount?->name, 'cheque' => $m->cheque?->bank_name, default => null
                },
                'status' => $inCustody($m) ? 'custody' : ($held($m) ? 'cheque_held' : match ($m->method) {
                    'cash' => 'settled', 'cheque' => 'cheque_'.$m->cheque?->status, default => 'direct'
                }),
                'status_label' => $inCustody($m) ? __('في عهدتك') : ($held($m) ? __('الشيك معك — سلّمه للمكتب · استحقاق :date', ['date' => $m->cheque->due_date->format('Y-m-d')]) : match ($m->method) {
                    'cash' => __('تسلّم للصندوق'),
                    'cheque' => __($m->cheque?->received_at ? 'شيك :status · في المكتب · استحقاق :date' : 'شيك :status · استحقاق :date', ['status' => $m->cheque?->statusLabel(), 'date' => $m->cheque?->due_date?->format('Y-m-d')]), default => __('على الحساب مباشرة')
                }),
                'settlement' => $m->custodyTransfer ? ['number' => $m->custodyTransfer->number, 'date' => $m->custodyTransfer->transfer_date?->toDateString()] : null,
            ])->values(),
        ]]);
    }

    /** خيارات التحصيل لمن عنده collect: أجهزة الشبكة في فروعه والحسابات البنكية للتحويل */
    private function collectOptions(Request $request): ?array
    {
        $user = $request->user();
        if (! $user->can('collect')) {
            return null;
        }

        $limit = $user->custody_limit === null ? null : (float) $user->custody_limit;

        return [
            'custody' => ['balance' => $user->custodyBalance(), 'limit' => $limit, 'available' => $limit === null ? null : round(max(0, $limit - $user->custodyBalance()), 2)],
            'terminals' => PaymentTerminal::whereIn('branch_id', $user->branchIds())->where('is_active', true)->where('integration', '!=', 'integrated')->orderBy('name')
                ->get(['id', 'name', 'terminal_id', 'branch_id', 'requirements'])->map(fn ($t) => $t->only('id', 'name', 'terminal_id', 'branch_id') + PaymentMethods::describe(PaymentMethods::rulesFor($user->establishment, 'card', $t), 'card')),
            'accounts' => FinancialAccount::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereNull('custodian_id')->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')
                ->get(['id', 'name', 'type', 'requirements'])->map(fn ($a) => $a->only('id', 'name', 'type') + PaymentMethods::describe(PaymentMethods::rulesFor($user->establishment, $a->type, $a), $a->type)),
            'cash' => PaymentMethods::describe(PaymentMethods::typeRules($user->establishment, 'cash'), 'cash'),
            'cheque' => PaymentMethods::describe(PaymentMethods::typeRules($user->establishment, 'cheque'), 'cheque'),
        ];
    }

    /** طرق الدفع: النوع ثم طرقه، ولكل طريقة حقولها ومرفقاتها الإجبارية والاختيارية (TAS-2696) */
    public function paymentMethods(Request $request): JsonResponse
    {
        return response()->json(['data' => PaymentMethods::tree($request->user())]);
    }

    /** ينشئ رابط الكشف لو ما فيه (renew=1 يبدّله) ويرجّعه مع رسالة واتساب جاهزة */
    public function statementLink(Request $request, Party $party): JsonResponse
    {
        $this->authorizeParty($request, $party, true);
        $url = $party->statement_token && ! $request->boolean('renew') ? $party->statementUrl() : $party->issueStatementToken();
        $phone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone));
        $text = __('السلام عليكم :name، كشف حسابكم لدى :business (الرصيد الحالي :balance :cur): :url', ['cur' => \App\Support\Currency::text($party->establishment->currency), 'name' => $party->name, 'business' => $party->establishment->displayBrand(), 'balance' => number_format(abs((float) $party->balance), 2), 'url' => $url]);

        return response()->json(['data' => ['statement_url' => $url, 'whatsapp_url' => $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($text) : null]]);
    }

    /** الموردين بأرصدتهم (المشتريات/أمين المستودع): balance سالب = مستحق للمورد */
    public function suppliers(Request $request): JsonResponse
    {
        abort_unless($this->canSuppliers($request->user()), 403);
        $q = trim((string) $request->query('q'));

        return response()->json(['data' => Party::where('establishment_id', $request->user()->establishment_id)->where('is_supplier', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('vat_number', $q)))
            ->orderByRaw('balance = 0')->orderBy('balance')->orderBy('name')->limit(50)->get(['id', 'public_id', 'name', 'kind', 'phone', 'vat_number', 'balance'])
            ->map(fn ($p) => $p->only(['id', 'name', 'kind', 'phone', 'vat_number']) + ['key' => $p->public_id, 'balance' => (float) $p->balance])]);
    }

    /** العميل: البيع/العروض/الصندوق/التحصيل؛ المورد: المشتريات أو طلبات الشراء أو الصندوق. الكشف العام والتحصيل للعملاء فقط */
    private function authorizeParty(Request $request, Party $party, bool $customerOnly = false): void
    {
        $user = $request->user();
        abort_unless($party->establishment_id === $user->establishment_id, 404);
        $asCustomer = $party->is_customer && $this->canCustomers($user);
        $asSupplier = ! $customerOnly && $party->is_supplier && $this->canSuppliers($user);
        abort_unless($asCustomer || $asSupplier, $party->is_customer || $party->is_supplier ? 403 : 404);
    }

    private function canCustomers($user): bool
    {
        return $user->can('sell') || $user->can('quote') || $user->can('manage-cash') || $user->can('collect');
    }

    private function canSuppliers($user): bool
    {
        return $user->can('purchase') || $user->can('request-purchase') || $user->can('manage-cash');
    }
}
