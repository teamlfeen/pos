<?php

namespace App\Http\Controllers;

use App\Models\Party;
use App\Models\PartyAddress;
use App\Services\PartyAddressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** إدارة عناوين العميل وفروع المورد من صفحة الطرف */
class PartyAddressController extends Controller
{
    public function __construct(private PartyAddressService $service) {}

    public function store(Request $request, Party $party): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(PartyAddress::KINDS))]] + PartyAddressService::rules(), PartyAddressService::MESSAGES, PartyAddressService::attributes());
        $a = $this->service->save($party, $data['kind'], $data);

        return redirect()->to(route('parties.show', $party).'#tab-'.($a->kind === 'branch' ? 'branches' : 'addresses'))
            ->with('status', __($a->kind === 'branch' ? 'تمت إضافة الفرع «:label».' : 'تمت إضافة العنوان «:label».', ['label' => $a->label]));
    }

    public function update(Request $request, Party $party, PartyAddress $address): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $address->party_id === $party->id, 404);
        $data = $request->validate(PartyAddressService::rules(), PartyAddressService::MESSAGES, PartyAddressService::attributes());
        $data['is_default'] = $request->boolean('is_default');
        $this->service->save($party, $address->kind, $data, $address);

        return redirect()->to(route('parties.show', $party).'#tab-'.($address->kind === 'branch' ? 'branches' : 'addresses'))
            ->with('status', __('تم تحديث «:name».', ['name' => $address->label]));
    }

    public function destroy(Request $request, Party $party, PartyAddress $address): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $address->party_id === $party->id, 404);
        $this->service->delete($address);

        return redirect()->to(route('parties.show', $party).'#tab-'.($address->kind === 'branch' ? 'branches' : 'addresses'))
            ->with('status', __('تم حذف «:name».', ['name' => $address->label]));
    }
}
