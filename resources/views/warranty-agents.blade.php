@php $canEdit = auth()->user()->can('stock'); @endphp
<x-layouts.app :title="__('الوكلاء ومراكز الصيانة')" :subtitle="__('الوكيل المعتمد للعلامة التجارية ومركز صيانته: يرتبط بالأصناف، ويُطبع على فاتورة الصنف الذي ضمانه على الوكيل.')">
    <x-slot:actions>
        <a href="{{ route('warranty.index') }}" class="btn btn-ghost">{{ __('الضمانات') }}</a>
        @if ($canEdit)<button type="button" class="btn btn-primary" onclick='openForm("dlg-agent", {is_active: 1})'>+ {{ __('وكيل') }}</button>@endif
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('وكلاء نشطون')" :value="$counts['active']" :hint="$counts['inactive'] ? __(':n موقوف', ['n' => $counts['inactive']]) : null" />
        <x-stat :label="__('علامات تجارية مغطاة')" :value="$stats['brands']" />
        <x-stat :label="__('أصناف مرتبطة بوكيل')" :value="$stats['products']" />
        <x-stat :label="__('ضمانات سارية على الوكلاء')" :value="$stats['live']" tone="good" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2 !p-3">
        <div class="flex flex-wrap gap-1">
            @foreach (['' => ['الكل', $counts['all']], 'active' => ['نشط', $counts['active']], 'inactive' => ['موقوف', $counts['inactive']]] as $k => [$label, $n])
                <a href="{{ route('warranty.agents', array_filter(['tab' => $k, 'q' => $q])) }}" @class(['btn !py-1.5', 'btn-primary' => (string) $tab === $k, 'btn-ghost' => (string) $tab !== $k])>{{ __($label) }} <span class="text-xs opacity-70 tabular-nums">{{ $n }}</span></a>
            @endforeach
        </div>
        @if ($tab)<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <div class="flex w-full min-w-0 gap-2 sm:w-auto sm:min-w-64 sm:flex-1"><input name="q" value="{{ $q }}" class="input min-w-0 flex-1 !py-1.5" placeholder="{{ __('اسم الوكيل، العلامة، الجوال أو المدينة') }}"><button class="btn btn-ghost !py-1.5">{{ __('بحث') }}</button></div>
    </form>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('الوكيل') }}</th><th>{{ __('التواصل') }}</th><th>{{ __('مركز الصيانة') }}</th><th class="text-center">{{ __('الأصناف') }}</th><th class="text-center">{{ __('ضمانات سارية') }}</th><th class="text-center">{{ __('الحالة') }}</th>@if ($canEdit)<th></th>@endif</tr></thead>
            <tbody>
            @forelse ($agents as $a)
                <tr @class(['opacity-60' => ! $a->is_active])>
                    <td class="min-w-44"><div class="font-semibold">{{ $a->name }}</div>@if ($a->brand)<div class="text-xs text-slate-500">{{ __('وكيل :brand', ['brand' => $a->brand]) }}</div>@endif @if ($a->cr_number)<div class="text-xs text-slate-500">{{ __('س.ت') }} <bdi dir="ltr">{{ $a->cr_number }}</bdi></div>@endif</td>
                    <td class="min-w-40 text-sm">
                        @if ($a->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $a->phone) }}" class="block hover:underline" dir="ltr">{{ $a->phone }}</a>@endif
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-xs">
                            @if ($wa = $a->whatsappUrl())<a href="{{ $wa }}" target="_blank" rel="noopener" class="text-emerald-700 hover:underline dark:text-emerald-400">{{ __('واتساب') }}</a>@endif
                            @if ($a->email)<a href="mailto:{{ $a->email }}" class="text-slate-500 hover:underline">{{ __('البريد') }}</a>@endif
                            @if ($a->website)<a href="{{ $a->website }}" target="_blank" rel="noopener" class="text-slate-500 hover:underline">{{ __('الموقع الإلكتروني') }}</a>@endif
                        </div>
                        @if (! $a->phone && ! $a->whatsapp && ! $a->email)<span class="text-slate-400">—</span>@endif
                    </td>
                    <td class="min-w-48 text-sm">{{ $a->service_center ?: (trim($a->city.' — '.$a->address, ' —') ?: '—') }}@if ($a->service_center && $a->city)<div class="text-xs text-slate-500">{{ $a->city }}</div>@endif</td>
                    <td class="text-center tabular-nums">@if ($a->products_count)<a href="{{ route('products', ['agent' => $a->id]) }}" class="font-medium hover:underline">{{ $a->products_count }}</a>@else<span class="text-slate-400">0</span>@endif</td>
                    <td class="text-center tabular-nums">@if ($a->live_count)<a href="{{ route('warranty.index', ['agent' => $a->id, 'status' => 'active']) }}" class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">{{ $a->live_count }}</a>@else<span class="text-slate-400">0</span>@endif</td>
                    <td class="text-center"><span @class(['badge whitespace-nowrap', 'badge-good' => $a->is_active, 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $a->is_active])>{{ $a->is_active ? __('نشط') : __('موقوف') }}</span></td>
                    @if ($canEdit)<td class="text-end"><button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-agent", {{ json_encode($a->only(["name", "brand", "phone", "whatsapp", "email", "city", "address", "service_center", "website", "cr_number", "notes", "is_active"])) }}, "{{ route('warranty.agents.update', $a) }}")'><x-icon name="edit" class="size-4" /></button></td>@endif
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ $q !== '' || $tab ? __('لا يوجد وكلاء بهذا البحث.') : __('لا يوجد وكلاء بعد. أضف الوكيل ثم اربطه بالأصناف من نافذة الصنف (قسم الضمان).') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($agents->hasPages())<div class="p-4">{{ $agents->links() }}</div>@endif
    </div>

    @if ($canEdit)
        <x-form-dialog id="dlg-agent" :label="__('وكيل')" :action="route('warranty.agents.store')" wide :tabs="true">
            <div class="fd-sec">{{ __('البيانات') }}</div>
            <div><label class="label">{{ __('اسم الوكيل / الشركة') }}</label><input name="name" class="input" required></div>
            <div><label class="label">{{ __('العلامة التجارية') }}</label><input name="brand" class="input" placeholder="{{ __('مثال: سامسونج') }}"></div>
            <div><label class="label">{{ __('السجل التجاري') }}</label><input name="cr_number" class="input" dir="ltr" inputmode="numeric" maxlength="10"></div>
            <div><label class="label">{{ __('الموقع الإلكتروني') }}</label><input name="website" type="url" class="input" dir="ltr" placeholder="https://"></div>
            <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" rows="2" class="input"></textarea></div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('نشط') }}</label>
            <div class="fd-sec">{{ __('التواصل والعنوان') }}</div>
            <div><label class="label">{{ __('الجوال / الهاتف') }}</label><input name="phone" class="input" dir="ltr" inputmode="tel"></div>
            <div><label class="label">{{ __('واتساب') }}</label><input name="whatsapp" class="input" dir="ltr" inputmode="tel" placeholder="{{ __('إن كان مختلفًا عن الجوال') }}"></div>
            <div><label class="label">{{ __('البريد') }}</label><input name="email" type="email" class="input" dir="ltr"></div>
            <div><label class="label">{{ __('المدينة') }}</label><input name="city" class="input"></div>
            <div class="sm:col-span-2"><label class="label">{{ __('العنوان') }}</label><input name="address" class="input"></div>
            <div class="sm:col-span-2"><label class="label">{{ __('مركز الصيانة (يطبع على الفاتورة)') }}</label><input name="service_center" class="input" placeholder="{{ __('مثال: مركز الصيانة — طريق الملك فهد، الرياض') }}"></div>
        </x-form-dialog>
    @endif
</x-layouts.app>
