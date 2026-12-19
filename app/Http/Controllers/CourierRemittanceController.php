<?php

namespace App\Http\Controllers;

use App\Courier\Remittances;
use App\Models\CodRemittance;
use App\Models\FinancialAccount;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * تسوية التجار لدى شركة الشحن (TAS-3370، المرحلة 7): ما لم يُسوَّ لكل تاجر، وإنشاء الكشف، وتأكيد دفعه من حساب مالي بقيده،
 * وطباعته للتاجر، وحذف المسودة.
 */
class CourierRemittanceController extends Controller
{
    private function own(Request $request, CodRemittance $remittance): void
    {
        abort_unless($remittance->establishment_id === $request->user()->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('courier.remittances', [
            'pending' => Remittances::pending($est->id), 'cur' => Currency::symbol($est->currency),
            'remittances' => CodRemittance::query()->where('establishment_id', $est->id)->with('party')->orderByDesc('id')->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $party = $request->validate(['party_id' => ['required', 'integer']])['party_id'];
        $r = Remittances::create($request->user()->establishment, (int) $party, $request->user());

        return redirect()->route('courier.remittances.show', $r)->with('status', __('أُنشئ الكشف :number. راجعه ثم أكّد الدفع.', ['number' => $r->number]));
    }

    public function show(Request $request, CodRemittance $remittance): View
    {
        $this->own($request, $remittance);
        $est = $request->user()->establishment;

        return view($request->boolean('print') ? 'courier.remittance-print' : 'courier.remittance', [
            'r' => $remittance->load(['party', 'account', 'establishment']), 'cur' => Currency::symbol($est->currency),
            'shipments' => $remittance->shipments()->orderBy('id')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $est->id)->selectable()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
        ]);
    }

    public function pay(Request $request, CodRemittance $remittance): RedirectResponse
    {
        $this->own($request, $remittance);
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('establishment_id', $remittance->establishment_id)],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);
        Remittances::pay($remittance, FinancialAccount::findOrFail($data['financial_account_id']), $data['reference'] ?? null, $request->user());

        return back()->with('status', __('سُجِّل دفع الكشف :number وقُيِّد في الدفاتر.', ['number' => $remittance->number]));
    }

    public function destroy(Request $request, CodRemittance $remittance): RedirectResponse
    {
        $this->own($request, $remittance);
        Remittances::discard($remittance);

        return redirect()->route('courier.remittances.index')->with('status', __('حُذف الكشف وعادت شحناته إلى «لم يُسوَّ بعد».'));
    }
}
