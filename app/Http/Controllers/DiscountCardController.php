<?php

namespace App\Http\Controllers;

use App\Models\DiscountCard;
use App\Models\DiscountCardUse;
use App\Models\DiscountPlan;
use App\Models\Party;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\DiscountCards;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * بطاقات الخصم للموظف (TAS-2984): البطاقات بحالاتها والبحث، والإصدار اليدوي (والبيع من نقطة البيع بصنف الخطة)،
 * وصفحة البطاقة (الاستخدامات، والتجديد، والإلغاء، والإرسال واتساب، والمحفظة)، والتقرير.
 */
class DiscountCardController extends Controller
{
    public function __construct(private readonly DiscountCards $cards) {}

    private function own(User $u, DiscountCard $card): void
    {
        abort_unless($card->establishment_id === $u->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;
        $today = now(config('app.display_timezone'))->toDateString();
        $state = $request->query('state');
        $q = trim((string) $request->query('q'));
        $base = DiscountCard::where('establishment_id', $est->id);
        $cards = (clone $base)->with('plan:id,name,name_en', 'party:id,name,phone')
            ->when($state === 'active', fn ($x) => $x->activeToday())
            ->when($state === 'expired', fn ($x) => $x->where('status', 'active')->where('ends_on', '<', $today))
            ->when($state === 'cancelled', fn ($x) => $x->where('status', 'cancelled'))
            ->when($state === 'expiring', fn ($x) => $x->expiringWithin(30))
            ->when($request->query('plan'), fn ($x, $p) => $x->whereHas('plan', fn ($y) => $y->where('public_id', $p)))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('number', preg_replace('/\D/', '', $q) ?: $q)->orWhere('holder_name', 'like', "%$q%")->orWhere('holder_phone', 'like', "%$q%")
                ->orWhereHas('party', fn ($z) => $z->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%"))))
            ->latest('id')->paginate(30)->withQueryString();

        return view('discount-cards.index', [
            'cards' => $cards, 'state' => $state, 'q' => $q,
            'stats' => [
                'active' => (clone $base)->activeToday()->count(),
                'expiring' => (clone $base)->expiringWithin(30)->count(),
                'uses' => DiscountCardUse::where('establishment_id', $est->id)->whereNull('voided_at')->count(),
                'saved' => (float) DiscountCardUse::where('establishment_id', $est->id)->whereNull('voided_at')->sum('discount_amount'),
            ],
            'plans' => DiscountPlan::where('establishment_id', $est->id)->orderBy('sort')->orderBy('id')->get(),
            'parties' => Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('name')->limit(2000)->get(['id', 'name', 'phone']),
        ]);
    }

    /** إصدار يدوي (هدية، أو عضوية لموظفي شركة، أو تعويض) — البيع المدفوع من نقطة البيع بصنف الخطة */
    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate([
            'plan' => ['required', 'string'],
            'count' => ['required', 'integer', 'min:1', 'max:200'],
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)],
            'holder_name' => ['nullable', 'string', 'max:120'],
            'holder_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'starts_on' => ['nullable', 'date'],
        ]);
        $plan = DiscountPlan::where('establishment_id', $u->establishment_id)->where('public_id', $data['plan'])->firstOrFail();
        $issued = $this->cards->issue($plan, (int) $data['count'], $data + ['source' => 'manual'], $u);

        return $issued->count() === 1
            ? redirect()->route('discount-cards.show', $issued->first())->with('status', __('صدرت البطاقة.'))
            : redirect()->route('discount-cards.index')->with('status', __('صدرت :n بطاقة.', ['n' => $issued->count()]));
    }

    public function show(Request $request, DiscountCard $card): View
    {
        $this->own($request->user(), $card);
        $card->load('plan', 'party', 'invoice:id,public_id,number', 'uses.partner:id,name', 'uses.benefit:id,title', 'uses.branch:id,name');

        return view('discount-cards.show', ['card' => $card, 'pass' => WalletPass::for($card),
            'parties' => Party::where('establishment_id', $card->establishment_id)->where('is_customer', true)->orderBy('name')->limit(2000)->get(['id', 'name', 'phone'])]);
    }

    public function update(Request $request, DiscountCard $card): RedirectResponse
    {
        $u = $request->user();
        $this->own($u, $card);
        $data = $request->validate([
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)],
            'holder_name' => ['nullable', 'string', 'max:120'],
            'holder_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
        ]);
        $card->update($data);
        WalletPass::refreshFor($card);

        return back()->with('status', __('حُفظت بيانات حامل البطاقة.'));
    }

    public function renew(Request $request, DiscountCard $card): RedirectResponse
    {
        $this->own($request->user(), $card);
        $data = $request->validate(['months' => ['nullable', 'integer', 'min:1', 'max:60']]);
        $this->cards->renew($card, $data['months'] ?? null);

        return back()->with('status', __('جُددت البطاقة حتى :d.', ['d' => $card->ends_on->format('Y-m-d')]));
    }

    /** التجديد التلقائي للاشتراك (TAS-3374): تشغيل أو إيقاف، أو طلب التجديد الآن */
    public function autoRenew(Request $request, DiscountCard $card): RedirectResponse
    {
        $this->own($request->user(), $card);
        abort_unless($card->plan?->renewable, 404);
        if ($request->boolean('now')) {
            $order = $this->cards->requestRenewal($card);

            return back()->with('status', $order->renewed_at ? __('تجدد الاشتراك من الرصيد المدفوع مسبقًا (الطلب :n).', ['n' => $order->number]) : __('أُنشئ طلب التجديد :n وأُرسل رابط الدفع للعميل.', ['n' => $order->number]));
        }
        DiscountCard::whereIn('id', DiscountCards::siblings($card)->pluck('id'))->update(['auto_renew' => $request->boolean('on')]);

        return back()->with('status', $request->boolean('on') ? __('شُغّل التجديد التلقائي.') : __('أُوقف التجديد التلقائي.'));
    }

    public function cancel(Request $request, DiscountCard $card): RedirectResponse
    {
        $this->own($request->user(), $card);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        abort_if($card->status === 'cancelled', 422);
        $this->cards->cancel($card, $data['reason']);

        return back()->with('status', __('أُلغيت البطاقة.'));
    }

    public function voidUse(Request $request, DiscountCard $card, DiscountCardUse $use): RedirectResponse
    {
        $this->own($request->user(), $card);
        abort_unless($use->discount_card_id === $card->id, 404);
        $this->cards->void($use);

        return back()->with('status', __('أُلغي الاستخدام.'));
    }

    /** رابط البطاقة للعضو عبر واتساب */
    public function whatsapp(Request $request, DiscountCard $card): RedirectResponse
    {
        $this->own($request->user(), $card);
        $phone = preg_replace('/\D/', '', (string) ($card->holder_phone ?: $card->party?->phone));
        $phone = str_starts_with($phone, '05') ? '966'.substr($phone, 1) : $phone;
        $text = __('مرحبًا :name، هذه بطاقة خصم :network: :url', ['name' => $card->holder(), 'network' => DiscountCards::title($card->establishment), 'url' => $card->publicUrl()]);

        return redirect()->away('https://wa.me/'.$phone.'?text='.rawurlencode($text));
    }

    public function report(Request $request): View
    {
        $est = $request->user()->establishment;
        $range = DateRange::fromRequest($request, 'month');
        [$from, $to] = [$range->from->toDateString(), $range->to->toDateString()];

        return view('discount-cards.report', ['r' => $this->cards->report($est, $from, $to), 'from' => $from, 'to' => $to]);
    }
}
