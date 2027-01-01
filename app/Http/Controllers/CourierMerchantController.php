<?php

namespace App\Http\Controllers;

use App\Courier\Merchants;
use App\Models\CourierMerchantLink;
use App\Models\Party;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * تجار شركة الشحن (TAS-3370، المرحلة 6): ربط التاجر (عميل بعقد أسعاره) بمتجره على لفين بمفتاح، فتصل شحناته مباشرة إلى
 * «الشحنات» بانتظار الاستلام، مع عدّ ما ينتظر الاستلام وما في الطريق والمحصَّل لكل تاجر.
 */
class CourierMerchantController extends Controller
{
    private function own(Request $request, CourierMerchantLink $link): void
    {
        abort_unless($link->establishment_id === $request->user()->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $links = CourierMerchantLink::query()->where('establishment_id', $est->id)->with(['party', 'type', 'merchant'])->orderByDesc('id')->get();
        $stats = Shipment::query()->where('establishment_id', $est->id)->whereIn('party_id', $links->pluck('party_id')->all() ?: [0])
            ->selectRaw("party_id, SUM(CASE WHEN status = 'created' THEN 1 ELSE 0 END) AS waiting, "
                ."SUM(CASE WHEN status NOT IN ('created', 'delivered', 'returned', 'cancelled') THEN 1 ELSE 0 END) AS moving, "
                ."SUM(CASE WHEN status = 'delivered' THEN cod_amount ELSE 0 END) AS collected")
            ->groupBy('party_id')->get()->keyBy('party_id');

        return view('courier.merchants', [
            'links' => $links, 'stats' => $stats, 'cur' => Currency::symbol($est->currency),
            'types' => ShipmentType::query()->where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('sort')->orderBy('id')->get(),
            'parties' => Party::query()->where(['establishment_id' => $est->id, 'is_customer' => true])->whereNotIn('id', $links->pluck('party_id'))
                ->orderBy('name')->limit(1000)->get(['id', 'name', 'phone']),
        ]);
    }

    private function data(Request $request): array
    {
        $estId = $request->user()->establishment_id;

        return $request->validate([
            'shipment_type_id' => ['nullable', 'integer', Rule::exists('shipment_types', 'id')->where('establishment_id', $estId)],
        ]) + ['is_active' => $request->boolean('is_active', true)];
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $party = $request->validate([
            'party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $estId)->where('is_customer', true),
                Rule::unique('courier_merchant_links', 'party_id')->where('establishment_id', $estId)],
        ], ['party_id.unique' => __('لهذا التاجر ربط من قبل. أنشئ له مفتاحًا جديدًا من قائمته.')])['party_id'];
        $link = new CourierMerchantLink($this->data($request) + ['establishment_id' => $estId, 'party_id' => $party]);
        $key = Merchants::issueKey($link);

        return back()->with('status', __('أُضيف التاجر. انسخ مفتاح الربط الآن، فلن يُعرض مرة أخرى.'))->with('merchant_key', $key);
    }

    public function update(Request $request, CourierMerchantLink $link): RedirectResponse
    {
        $this->own($request, $link);
        $link->update($this->data($request));

        return back()->with('status', __('حُفظ التاجر.'));
    }

    /** مفتاح جديد يُبطل القديم، ويفك ارتباطه بمتجر التاجر حتى يضعه من جديد */
    public function key(Request $request, CourierMerchantLink $link): RedirectResponse
    {
        $this->own($request, $link);

        return back()->with('status', __('أُنشئ مفتاح جديد وأُبطل القديم. انسخه الآن، فلن يُعرض مرة أخرى.'))->with('merchant_key', Merchants::issueKey($link));
    }

    public function destroy(Request $request, CourierMerchantLink $link): RedirectResponse
    {
        $this->own($request, $link);
        $link->delete();

        return back()->with('status', __('حُذف ربط التاجر. شحناته السابقة باقية في «الشحنات».'));
    }
}
