<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use App\Services\PaymentMethods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * «طرق الدفع» بدل «الحسابات المالية» (TAS-2696): النوع ثم طرقه (الحسابات وأجهزة الشبكة نفسها)،
 * ولكل نوع حقول ومرفقات افتراضية، ولكل طريقة إعدادها الخاص أو «حسب النوع».
 */
class PaymentMethodController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('settings'), 403);
        $est = $user->establishment;
        $accounts = FinancialAccount::with('branch', 'custodian:id,name')->where('establishment_id', $est->id)->orderBy('name')->get();
        $terminals = PaymentTerminal::with('branch:id,name,code', 'settlementAccount:id,name')->whereIn('branch_id', Branch::where('establishment_id', $est->id)->pluck('id'))->orderBy('name')->get();

        $groups = collect(PaymentMethods::TYPES)->map(function ($t, $type) use ($accounts, $terminals, $est) {
            $items = match ($type) {
                'card' => $terminals,
                'cheque' => $accounts->filter(fn ($a) => $a->isCheque()),
                default => $accounts->filter(fn ($a) => ! $a->isCheque() && PaymentMethods::typeOfAccount($a) === $type),
            };

            return [
                'type' => $type, 'label' => $t[0], 'hint' => $t[1], 'icon' => $t[2], 'items' => $items->values(),
                // حسابات تسوية الشبكة: تستلم مبالغ الأجهزة حتى تحوّلها الشركة إلى البنك
                'settle' => $type === 'card' ? $accounts->where('type', 'network')->values() : collect(),
                'rules' => PaymentMethods::typeRules($est, $type),
                'balance' => $type === 'card' ? $accounts->where('type', 'network')->sum(fn ($a) => (float) $a->balance) : $items->sum(fn ($a) => (float) $a->balance),
            ];
        });

        return view('payment-methods', [
            'groups' => $groups, 'accounts' => $accounts, 'est' => $est,
            'branches' => Branch::where('establishment_id', $est->id)->get(),
        ]);
    }

    /** الحقول والمرفقات الافتراضية للنوع (تتبعها كل طريقة بلا إعداد خاص) */
    public function saveType(Request $request, string $type): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner() || $user->can('settings'), 403);
        abort_unless(isset(PaymentMethods::TYPES[$type]), 404);
        $request->validate(['req' => ['nullable', 'array'], 'req.fields.*' => ['nullable', Rule::in(PaymentMethods::LEVELS)], 'req.attachments.*' => ['nullable', Rule::in(PaymentMethods::LEVELS)]]);
        $est = $user->establishment;
        $settings = $est->settings ?? [];
        $settings['payment_types'][$type] = PaymentMethods::clean($type, (array) $request->input('req', []));
        $est->forceFill(['settings' => $settings])->save();

        return back()->with('status', __('تم حفظ حقول «:type» ومرفقاته.', ['type' => __(PaymentMethods::TYPES[$type][0])]));
    }

    /** حقول جهاز الشبكة ومرفقاته (بياناته نفسها في «الصناديق وأجهزة الشبكة») */
    public function saveTerminal(Request $request, PaymentTerminal $terminal): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('settings'), 403);
        abort_unless(Branch::whereKey($terminal->branch_id)->where('establishment_id', $user->establishment_id)->exists(), 404);
        $request->validate(['req' => ['nullable', 'array'], 'req.fields.*' => ['nullable', Rule::in(PaymentMethods::LEVELS)], 'req.attachments.*' => ['nullable', Rule::in(PaymentMethods::LEVELS)]]);
        $terminal->forceFill(['requirements' => PaymentMethods::fromRequest('card', $request->input('req', []))])->save();

        return back()->with('status', __('تم حفظ حقول «:name» ومرفقاته.', ['name' => $terminal->name]));
    }
}
