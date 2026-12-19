{{-- خدمات المنصة (TAS-3147): تُشترى مرة مقابل تنفيذ يقوم به فريق المنصة، وتختلف عن الإضافات (مزايا في النظام) --}}
<x-layouts.app :title="__('الخدمات')" :subtitle="__('خدمات ينفذها فريق المنصة لمتجرك مقابل دفعة واحدة، مثل الإعلان والترويج. اختر الباقة واملأ الطلب ثم ادفع.')">
    @php $tz = config('app.display_timezone'); @endphp

    <div class="grid gap-4 lg:grid-cols-2" data-services>
        @forelse ($services as $s)
            <section class="card flex flex-col gap-4" data-service="{{ $s->key }}">
                <div>
                    <h2 class="text-lg font-bold">{{ $s->label() }}</h2>
                    @if ($s->about())<p class="mt-1 text-sm text-slate-500">{{ $s->about() }}</p>@endif
                </div>
                <ul class="grid gap-2 sm:grid-cols-3">
                    @foreach ($s->packages as $p)
                        <li class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <p class="font-bold">{{ $p->label() }}</p>
                            @if ($s->quantityLabel($p->quantity) !== $p->label())<p class="mt-1 text-sm text-slate-500">{{ $s->quantityLabel($p->quantity) }}</p>@endif
                            <p class="mt-2 font-bold"><bdi>{{ number_format((float) $p->price, 2) }}</bdi> <x-sar /></p>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <span class="text-xs text-slate-500">{{ __('دفعة واحدة شاملة الضريبة، وتُسترد كاملة إن لم يُقبل الطلب.') }}</span>
                    @if ($isOwner)
                        <button type="button" class="btn btn-primary" onclick="openForm('dlg-service-{{ $s->id }}', {package: '{{ $s->packages->first()->id }}'})" data-order="{{ $s->key }}">{{ __('اطلب الخدمة') }}</button>
                    @else
                        <span class="text-sm text-slate-500">{{ __('يطلبها مالك المنشأة.') }}</span>
                    @endif
                </div>
            </section>
        @empty
            <p class="card text-center text-sm text-slate-500 lg:col-span-2">{{ __('لا توجد خدمات متاحة الآن.') }}</p>
        @endforelse
    </div>

    <h2 class="mb-3 mt-8 text-lg font-bold">{{ __('طلباتي') }}</h2>
    <div class="card overflow-x-auto !p-0" data-orders>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الخدمة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الفاتورة') }}</th></tr></thead>
            <tbody>
            @forelse ($orders as $o)
                <tr class="whitespace-nowrap">
                    <td><bdi>{{ $o->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                    <td><a class="underline" href="{{ route('platform-services.show', $o) }}">{{ $o->title() }}</a></td>
                    <td><bdi>{{ number_format((float) $o->price, 2) }}</bdi> <x-sar /></td>
                    <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span>@if ($o->refund_status) <span class="badge">{{ __(\App\Models\ServiceOrder::REFUNDS[$o->refund_status]) }}</span>@endif</td>
                    <td>@if ($o->payment && $isOwner)<a class="underline" href="{{ route('subscription.invoice', $o->payment) }}" target="_blank" rel="noopener">{{ __('عرض') }}</a>@else — @endif</td>
                </tr>
            @empty
                <x-empty-row :cols="5" :filtered="false">{{ __('لم تطلب خدمة بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $orders->links() }}</div>

    @if ($isOwner)
        @foreach ($services as $s)
            <x-form-dialog id="dlg-service-{{ $s->id }}" :label="$s->label()" :title="__('طلب «:name»', ['name' => $s->label()])" :action="route('platform-services.store', $s)" :submit="__('متابعة إلى الدفع')" wide>
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('الباقة') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach ($s->packages as $p)
                            <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 px-3 py-2.5 has-[:checked]:border-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white">
                                <span class="flex items-center gap-2"><input type="radio" name="package" value="{{ $p->id }}" required> <span class="font-bold">{{ $p->label() }}</span></span>
                                @if ($s->quantityLabel($p->quantity) !== $p->label())<span class="mt-1 text-xs text-slate-500">{{ $s->quantityLabel($p->quantity) }}</span>@endif
                                <span class="mt-1 text-sm font-bold"><bdi>{{ number_format((float) $p->price, 2) }}</bdi> <x-sar /></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                @foreach (\App\Models\ServiceOrder::BRIEF as $k => [$label, $required, $max])
                    <div @class(['sm:col-span-2' => in_array($k, ['offer', 'notes', 'link'], true)])>
                        <label class="label" for="brief-{{ $s->id }}-{{ $k }}">{{ __($label) }}</label>
                        @if (in_array($k, ['offer', 'notes'], true))
                            <textarea id="brief-{{ $s->id }}-{{ $k }}" name="brief[{{ $k }}]" class="input" rows="3" maxlength="{{ $max }}" @required($required)></textarea>
                        @elseif ($k === 'start_on')
                            <input id="brief-{{ $s->id }}-{{ $k }}" name="brief[{{ $k }}]" type="date" class="input" min="{{ now($tz)->toDateString() }}">
                        @else
                            <input id="brief-{{ $s->id }}-{{ $k }}" name="brief[{{ $k }}]" @if ($k === 'link') type="url" dir="ltr" placeholder="https://" @endif class="input" maxlength="{{ $max }}" @required($required)>
                        @endif
                    </div>
                @endforeach
                <p class="text-xs text-slate-500 sm:col-span-2">{{ __('بعد الحفظ تدفع ثمن الباقة، ثم يتواصل معك فريق المنصة إن احتاج تفاصيل، ويصلك إشعار عند بدء التنفيذ وعند انتهائه.') }}</p>
            </x-form-dialog>
        @endforeach
    @endif
</x-layouts.app>
