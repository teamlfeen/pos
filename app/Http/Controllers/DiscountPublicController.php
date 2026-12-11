<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DiscountCard;
use App\Models\DiscountCardUse;
use App\Models\DiscountCategory;
use App\Models\DiscountPartner;
use App\Models\DiscountPlan;
use App\Models\Establishment;
use App\Models\WalletPass;
use App\Services\DiscountCards;
use App\Support\Barcode;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * صفحات بطاقات الخصم العامة (TAS-2984): دليل الشبكة (بحث، وفئات، ومدن، وخريطة، والأقرب مني)، وصفحة كل شريك
 * (مزاياه وفروعه على الخريطة والاتجاهات والتواصل)، وصفحة بطاقة العضو برمز QR والمحفظة، وصفحة التحقق السرية للشريك.
 */
class DiscountPublicController extends Controller
{
    public function __construct(private readonly DiscountCards $cards) {}

    private function network(string $id): Establishment
    {
        $est = Establishment::where('public_id', $id)->firstOrFail();
        abort_unless(DiscountCards::publicOn($est), 404);

        return $est;
    }

    public function directory(Request $request, string $establishment): View
    {
        $est = $this->network($establishment);
        $all = $this->cards->listed($est);
        $cat = $request->query('category');
        $city = $request->query('city');
        $q = mb_strtolower(trim((string) $request->query('q')));
        $categories = DiscountCategory::with(['children' => fn ($x) => $x->where('is_active', true)])->where('establishment_id', $est->id)->whereNull('parent_id')->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->filter(fn ($c) => $all->contains(fn ($p) => $p->category && ($p->category->id === $c->id || $p->category->parent_id === $c->id)))->values();
        $cities = $all->flatMap(fn ($p) => $p->branches->pluck('city'))->filter()->unique()->sort()->values();
        $partners = $all
            ->when($cat, fn ($x) => $x->filter(fn ($p) => $p->category && ($p->category->public_id === $cat || $p->category->parent?->public_id === $cat)))
            ->when($city, fn ($x) => $x->filter(fn ($p) => $p->branches->contains('city', $city)))
            ->when($q !== '', fn ($x) => $x->filter(fn ($p) => str_contains(mb_strtolower($p->name.' '.$p->name_en.' '.$p->headline.' '.$p->category?->name.' '.$p->benefits->pluck('title')->implode(' ')), $q)))
            ->values();
        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $near = is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180;
        if ($near) {
            $partners = DiscountCards::nearest($partners, (float) $lat, (float) $lng);
        }
        $points = $partners->flatMap(fn (DiscountPartner $p) => $p->branches->filter->located()->map(fn ($b) => [
            'lat' => $b->lat, 'lng' => $b->lng, 'name' => $p->displayName(), 'branch' => $b->name, 'badge' => $p->headline,
            'url' => route('discount.partner', [$est->public_id, $p->slug]),
        ]))->values();

        return view('discount-public.directory', ['est' => $est, 'settings' => DiscountCards::settings($est), 'partners' => $partners, 'categories' => $categories,
            'cities' => $cities, 'cat' => $cat, 'city' => $city, 'q' => $request->query('q'), 'near' => $near, 'points' => $points, 'total' => $all->count(),
            'plans' => DiscountPlan::where('establishment_id', $est->id)->where('is_active', true)->orderBy('sort')->orderBy('id')->get(),
            'cur' => Currency::symbol($est->currency), 'phone' => Branch::where('establishment_id', $est->id)->where('is_active', true)->whereNotNull('phone')->orderBy('id')->value('phone')]);
    }

    private function partner(Establishment $est, string $slug): DiscountPartner
    {
        $p = DiscountPartner::with(['category.parent', 'branches', 'benefits'])->where('establishment_id', $est->id)->where('slug', $slug)->firstOrFail();
        abort_unless($p->listed(), 404);

        return $p;
    }

    public function partnerPage(string $establishment, string $slug): View
    {
        $est = $this->network($establishment);
        $partner = $this->partner($est, $slug);
        $partner->setRelation('benefits', $partner->benefits->filter(fn ($b) => $b->running())->values());

        return view('discount-public.partner', ['est' => $est, 'partner' => $partner, 'cur' => Currency::symbol($est->currency),
            'plans' => DiscountPlan::where('establishment_id', $est->id)->get()->keyBy('id'),
            'points' => $partner->branches->filter->located()->map(fn ($b) => ['lat' => $b->lat, 'lng' => $b->lng, 'name' => $b->name, 'branch' => $b->address])->values()]);
    }

    public function logo(string $establishment, string $slug): Response
    {
        $est = Establishment::where('public_id', $establishment)->firstOrFail();
        $p = DiscountPartner::where('establishment_id', $est->id)->where('slug', $slug)->firstOrFail();
        abort_unless($p->logo_path && Storage::disk('local')->exists($p->logo_path), 404);

        return response(Storage::disk('local')->get($p->logo_path), 200, ['Content-Type' => Storage::disk('local')->mimeType($p->logo_path) ?: 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    // ───────────────────────── بطاقة العضو ─────────────────────────

    public function card(string $token): View
    {
        $card = DiscountCard::with('establishment', 'plan', 'party:id,name')->where('token', $token)->firstOrFail();
        $est = $card->establishment;

        return view('discount-public.card', ['card' => $card, 'est' => $est, 'pass' => WalletPass::for($card),
            'qr' => Barcode::qrDataUri($card->number, 240, true), 'directory' => DiscountCards::publicOn($est) ? route('discount.directory', $est->public_id) : null,
            'uses' => $card->uses()->with('partner:id,name,name_en')->whereNull('voided_at')->limit(10)->get(), 'cur' => Currency::symbol($est->currency)]);
    }

    /** العميل يشغّل التجديد التلقائي لاشتراكه أو يوقفه من صفحة بطاقته (TAS-3374) */
    public function autoRenew(Request $request, string $token): RedirectResponse
    {
        $card = DiscountCard::with('plan')->where('token', $token)->firstOrFail();
        abort_unless($card->plan?->renewable && $card->status === 'active', 404);
        $on = $request->boolean('on');
        DiscountCard::whereIn('id', DiscountCards::siblings($card)->pluck('id'))->update(['auto_renew' => $on]);

        return back()->with('status', $on ? __('سيتجدد اشتراكك تلقائيًا قبل انتهائه.') : __('أوقفت التجديد التلقائي، وتبقى البطاقة سارية حتى نهايتها.'));
    }

    // ───────────────────────── التحقق عند الشريك ─────────────────────────

    private function verifier(string $token): DiscountPartner
    {
        $p = DiscountPartner::with('establishment', 'branches', 'benefits')->where('verify_token', $token)->firstOrFail();
        abort_unless(DiscountCards::on($p->establishment), 404);

        return $p;
    }

    public function verify(Request $request, string $token): View
    {
        $partner = $this->verifier($token);
        $input = trim((string) $request->query('card'));
        $card = $input !== '' ? $this->cards->find($partner, $input) : null;
        $tz = config('app.display_timezone');

        return view('discount-public.verify', [
            'partner' => $partner, 'est' => $partner->establishment, 'input' => $input, 'card' => $card, 'token' => $token,
            'benefits' => $card ? $this->cards->benefitsFor($partner, $card) : collect(), 'cur' => Currency::symbol($partner->establishment->currency),
            'settings' => DiscountCards::settings($partner->establishment),
            'today' => DiscountCardUse::with('card:id,number', 'benefit:id,title')->where('discount_partner_id', $partner->id)
                ->where('created_at', '>=', now($tz)->startOfDay()->setTimezone(config('app.timezone')))->latest('id')->get(),
        ]);
    }

    public function record(Request $request, string $token): RedirectResponse
    {
        $partner = $this->verifier($token);
        $data = $request->validate([
            'card' => ['required', 'string', 'max:200'],
            'benefit' => ['required', 'string', 'max:30'],
            'bill' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'branch' => ['nullable', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $card = $this->cards->find($partner, $data['card']);
        abort_unless($card, 404);
        $use = $this->cards->record($partner, $card, $data);
        $cur = Currency::symbol($partner->establishment->currency);

        return redirect()->route('discount.verify', $token)->with('status', __('سُجل الخصم :d :c على فاتورة :b :c.', ['d' => number_format((float) $use->discount_amount, 2), 'b' => number_format((float) $use->bill_amount, 2), 'c' => $cur]));
    }

    /** الشريك يلغي استخدامًا أدخله خطأً في اليوم نفسه */
    public function voidUse(string $token, int $use): RedirectResponse
    {
        $partner = $this->verifier($token);
        $row = DiscountCardUse::where('discount_partner_id', $partner->id)->whereKey($use)->firstOrFail();
        abort_if($row->created_at->lt(now()->subDay()), 403);
        $this->cards->void($row);

        return redirect()->route('discount.verify', $token)->with('status', __('أُلغي الاستخدام.'));
    }
}
