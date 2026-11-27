<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Services\Aging;
use App\Services\PartyStatement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** حساب العميل في التطبيق (البائع/المحصّل): الرصيد والأعمار والفواتير المفتوحة وآخر الحركات، ومشاركة رابط الكشف والتذكير */
class CustomerAccountController extends Controller
{
    public function show(Request $request, Party $party): JsonResponse
    {
        $this->authorizeParty($request, $party);
        $aging = Aging::forParty($party);
        $receivable = $aging && $aging['side'] === 'customers';
        $rows = PartyStatement::rows($party, true);

        return response()->json(['data' => [
            'id' => $party->id, 'code' => $party->code, 'name' => $party->name, 'kind' => $party->kind, 'phone' => $party->phone, 'vat_number' => $party->vat_number,
            'balance' => (float) $party->balance,
            'credit_limit' => (float) $party->credit_limit ?: null,
            'available_credit' => (float) $party->credit_limit > 0 ? round(max(0, (float) $party->credit_limit - (float) $party->balance), 2) : null,
            'payment_terms_days' => $party->payment_terms_days,
            'overdue' => $receivable ? $aging['overdue'] : 0,
            'buckets' => collect(Aging::BUCKETS)->map(fn ($label, $k) => ['key' => $k, 'label' => $label, 'amount' => $receivable ? $aging['buckets'][$k] : 0])->values(),
            'open_documents' => $receivable ? collect($aging['docs'])->map(fn ($d) => collect($d)->only(['number', 'date', 'due', 'open', 'days']))->values() : [],
            'movements' => $rows->reverse()->take(30)->map(fn ($r) => [
                'date' => $r['date']->toIso8601String(), 'document' => $r['doc'], 'description' => $r['desc'],
                'debit' => $r['debit'], 'credit' => $r['credit'], 'balance' => $r['balance'], 'url' => $r['url'],
            ])->values(),
            'statement_url' => $party->statementUrl(),
            'reminder_url' => $receivable ? Aging::reminderUrl($party, $aging, $party->establishment->name) : null,
        ]]);
    }

    /** ينشئ رابط الكشف لو ما فيه (renew=1 يبدّله) ويرجّعه مع رسالة واتساب جاهزة */
    public function statementLink(Request $request, Party $party): JsonResponse
    {
        $this->authorizeParty($request, $party);
        $url = $party->statement_token && ! $request->boolean('renew') ? $party->statementUrl() : $party->issueStatementToken();
        $phone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone));
        $text = 'السلام عليكم '.$party->name.'، كشف حسابكم لدى '.$party->establishment->name.' (الرصيد الحالي '.number_format(abs((float) $party->balance), 2).' ر.س): '.$url;

        return response()->json(['data' => ['statement_url' => $url, 'whatsapp_url' => $phone ? 'https://wa.me/'.$phone.'?text='.rawurlencode($text) : null]]);
    }

    private function authorizeParty(Request $request, Party $party): void
    {
        $user = $request->user();
        abort_unless($user->can('sell') || $user->can('quote') || $user->can('manage-cash'), 403);
        abort_unless($party->establishment_id === $user->establishment_id && $party->is_customer, 404);
    }
}
