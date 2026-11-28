<?php

namespace App\Http\Controllers;

use App\Models\Party;
use App\Models\PartyPaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** طرق دفع العميل/المورد من صفحة الطرف: أكثر من طريقة، وواحدة افتراضية، والبنك يتطلب الآيبان */
class PartyPaymentMethodController extends Controller
{
    public function store(Request $request, Party $party): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id, 404);
        $m = $this->save($party, $this->validated($request, $party));

        return redirect()->to(route('parties.show', $party).'#tab-payment-methods')
            ->with('status', __('تمت إضافة طريقة الدفع «:type».', ['type' => $m->typeLabel()]));
    }

    public function update(Request $request, Party $party, PartyPaymentMethod $method): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $method->party_id === $party->id, 404);
        $this->save($party, $this->validated($request, $party, $method), $method);

        return redirect()->to(route('parties.show', $party).'#tab-payment-methods')
            ->with('status', __('تم تحديث طريقة الدفع «:type».', ['type' => $method->typeLabel()]));
    }

    public function destroy(Request $request, Party $party, PartyPaymentMethod $method): RedirectResponse
    {
        abort_unless($party->establishment_id === $request->user()->establishment_id && $method->party_id === $party->id, 404);
        DB::transaction(function () use ($party, $method) {
            $method->delete();
            // الافتراضية تنتقل لأقدم طريقة باقية
            if ($method->is_default) {
                $party->paymentMethods()->reorder()->orderBy('id')->first()?->update(['is_default' => true]);
            }
            $this->syncIban($party);
        });

        return redirect()->to(route('parties.show', $party).'#tab-payment-methods')
            ->with('status', __('تم حذف طريقة الدفع «:type».', ['type' => $method->typeLabel()]));
    }

    private function validated(Request $request, Party $party, ?PartyPaymentMethod $method = null): array
    {
        if ($request->input('type') !== 'bank') {
            $request->merge(['iban' => null]);
        } elseif ($request->filled('iban')) {
            $request->merge(['iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')))]);
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(PartyPaymentMethod::TYPES))],
            'provider' => ['nullable', 'string', 'max:100'],
            'account_name' => ['nullable', 'string', 'max:150'],
            'iban' => ['nullable', 'required_if:type,bank', 'regex:/^SA\d{22}$/', Rule::unique('party_payment_methods')->where('party_id', $party->id)->ignore($method?->id)],
            'account_number' => ['nullable', 'required_if:type,wallet', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'iban.required_if' => __('اكتب الآيبان للتحويل البنكي.'),
            'iban.unique' => __('هذا الآيبان مضاف لهذا الطرف من قبل.'),
            'iban.regex' => __('الآيبان السعودي يبدأ بـ SA ويليه 22 رقمًا.'),
            'account_number.required_if' => __('اكتب رقم المحفظة.'),
        ]);
        // ما لا يخص النوع لا يُحفظ (مثل آيبان قديم بعد تغيير النوع إلى نقدًا)
        foreach (['provider', 'account_name', 'iban', 'account_number', 'notes'] as $k) {
            $data[$k] = $k === 'notes' || in_array($k, PartyPaymentMethod::TYPE_FIELDS[$data['type']], true) ? ($data[$k] ?? null) : null;
        }
        if ($data['type'] === 'bank' && blank($data['provider'] ?? null)) {
            $data['provider'] = PartyPaymentMethod::bankFromIban($data['iban']);
        }
        $data['is_default'] = $request->boolean('is_default');

        return $data;
    }

    private function save(Party $party, array $data, ?PartyPaymentMethod $method = null): PartyPaymentMethod
    {
        return DB::transaction(function () use ($party, $data, $method) {
            // أول طريقة تصير الافتراضية، ولا تُلغى الافتراضية الوحيدة بإلغاء التحديد
            $others = $party->paymentMethods()->when($method, fn ($q) => $q->whereKeyNot($method->id));
            if (! $others->clone()->where('is_default', true)->exists()) {
                $data['is_default'] = true;
            }
            if ($data['is_default']) {
                $others->clone()->update(['is_default' => false]);
            }
            $method ? $method->update($data) : $method = $party->paymentMethods()->create($data);
            $this->syncIban($party);

            return $method;
        });
    }

    /** آيبان الطرف (للتصدير والقوائم) = آيبان طريقة البنك الافتراضية، أو أول بنك */
    private function syncIban(Party $party): void
    {
        $iban = $party->paymentMethods()->reorder()->where('type', 'bank')->orderByDesc('is_default')->orderBy('id')->value('iban');
        $party->forceFill(['iban' => $iban])->saveQuietly();
    }
}
