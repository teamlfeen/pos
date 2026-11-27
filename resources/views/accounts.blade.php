@php
    $canOwner = auth()->user()->isOwner();
    $total = fn ($type) => $accounts->where('type', $type)->sum(fn ($a) => (float) $a->balance);
@endphp
<x-layouts.app title="الحسابات المالية">
    <x-slot:actions>@can('manage-cash')<a href="{{ route('account-transfers.index') }}" class="btn btn-ghost">التحويل بين الحسابات</a>@endcan @if ($canOwner)<button type="button" class="btn btn-primary" onclick="openForm('dlg-account')">+ حساب</button>@endif</x-slot:actions>
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat label="إجمالي الأرصدة" :value="$accounts->sum(fn ($a) => (float) $a->balance)" money />
        <x-stat label="النقدية" :value="$total('cash')" money />
        <x-stat label="البنوك" :value="$total('bank')" money />
        <x-stat label="المحافظ" :value="$total('wallet')" money />
    </div>
    {{-- الحسابات المالية: كل حركة داخل/طالع تنزل على حساب --}}
    <section>
        <div class="mb-3 flex items-center justify-between">
            <p class="text-sm text-slate-500">تُسجَّل كل حركة واردة أو صادرة على حساب: النقد على حساب نقدية الصندوق، والشبكة على حساب الجهاز، والتحويل على الحساب المختار.</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($accounts as $a)
                <div class="card">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-bold">{{ $a->name }}</div>
                            <div class="text-xs text-slate-500">{{ \App\Models\FinancialAccount::LABELS[$a->type] }}@if ($a->branch) · {{ $a->branch->name }}@endif @unless ($a->is_active)· موقوف@endunless</div>
                        </div>
                        @if ($a->isCheque())<a href="{{ route('cheques.index', ['dir' => $a->type === 'cheque_in' ? 'in' : 'out']) }}" class="text-sm text-slate-500 hover:underline">الشيكات</a>
                        @elseif ($canOwner)<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-account", {{ json_encode($a->only(["type", "name", "bank_name", "iban", "account_number", "branch_id", "is_active"])) }}, "{{ route('manage.update', ['account', $a->id]) }}")'>تعديل</button>@endif
                    </div>
                    <div class="mt-3 text-2xl font-bold tabular-nums">{{ number_format((float) $a->balance, 2) }}</div>
                    @if ($a->iban)<div class="mt-1 text-xs text-slate-500" dir="ltr">{{ $a->iban }}</div>@endif
                </div>
            @endforeach
        </div>
    </section>


    <x-form-dialog id="dlg-account" label="حساب مالي" :action="route('manage.store', 'account')">
        <div><label class="label">النوع</label><select name="type" class="input">@foreach (\App\Models\FinancialAccount::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">الفرع (اختياري)</label><select name="branch_id" class="input"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required placeholder="بنك الرياض - المبيعات"></div>
        <div><label class="label">البنك</label><input name="bank_name" class="input"></div>
        <div><label class="label">رقم الحساب</label><input name="account_number" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">الآيبان</label><input name="iban" class="input" dir="ltr" placeholder="SA0000000000000000000000"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>
</x-layouts.app>
