<x-layouts.admin title="روابط المعاينة" subtitle="حساب تجريبي جاهز لنشاط تختاره، بأصناف وعملاء ومبيعات، يُدخل إليه برابط مباشر حتى نهاية المدة.">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
        $kinds = \App\Support\ActivityCatalog::kinds();
        $profiles = \App\Platform\DemoAccounts::profiles();
        $previews = \App\Platform\PreviewLinks::profiles();
        $states = ['active' => ['صالح', 'badge-good'], 'expired' => ['منتهٍ', 'badge-bad'], 'disabled' => ['موقوف', 'badge-bad']];
    @endphp
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-preview', {duration: 'week', attachments: ['store']})">{{ __('رابط معاينة جديد') }}</button>
    </x-slot:actions>

    <section class="card overflow-x-auto p-0">
        <table class="table text-sm" data-preview-links>
            <thead><tr><th>#</th><th>{{ __('النشاط') }}</th><th>{{ __('المرفقات') }}</th><th>{{ __('الصلاحية') }}</th><th>{{ __('مرات الدخول') }}</th><th>{{ __('آخر دخول') }}</th><th>{{ __('الرابط') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($links as $link)
                    @php [$stateLabel, $stateClass] = $states[$link->state()]; $urls = \App\Platform\PreviewLinks::links($link); @endphp
                    <tr data-preview-link="{{ $link->id }}">
                        <td class="tabular-nums">{{ $link->id }}</td>
                        <td>
                            <div class="font-bold">{{ __($kinds[$link->kind] ?? $link->kind) }}</div>
                            <div class="text-xs text-slate-500">{{ $link->establishment?->name }}@if ($link->note) · {{ $link->note }}@endif</div>
                        </td>
                        <td>
                            <div class="flex flex-wrap gap-1">
                                @foreach ($link->attachments as $a)
                                    @php $url = $urls[$a === 'menu_order' ? 'menu' : $a] ?? null; @endphp
                                    @if ($url)<a class="badge underline" href="{{ $url }}" target="_blank" rel="noopener">{{ __(\App\Models\PreviewLink::ATTACHMENTS[$a]) }}</a>@else<span class="badge">{{ __(\App\Models\PreviewLink::ATTACHMENTS[$a]) }}</span>@endif
                                @endforeach
                            </div>
                        </td>
                        <td class="whitespace-nowrap"><span class="badge {{ $stateClass }}">{{ __($stateLabel) }}</span><div class="mt-1 text-xs text-slate-500">{{ __('حتى') }} <bdi>{{ $fmt($link->expires_at) }}</bdi></div></td>
                        <td class="tabular-nums">{{ $link->visits }}</td>
                        <td class="whitespace-nowrap"><bdi>{{ $fmt($link->last_visit_at) ?? '—' }}</bdi></td>
                        <td><button type="button" class="btn btn-ghost text-xs" data-copy="{{ $link->url() }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(() => window.toast?.(__('نُسخ الرابط.'), 'success'))">{{ __('نسخ الرابط') }}</button></td>
                        <td>
                            <div class="flex flex-wrap justify-end gap-1">
                                <button type="button" class="btn btn-ghost text-xs" onclick="openForm('dlg-extend', {duration: 'week'}, '{{ route('admin.preview-links.update', $link) }}')">{{ __('تمديد') }}</button>
                                <form method="POST" action="{{ route('admin.preview-links.update', $link) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="active" value="{{ $link->disabled_at ? 1 : 0 }}">
                                    <button class="btn btn-ghost text-xs">{{ $link->disabled_at ? __('تشغيل') : __('إيقاف') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-6 text-center text-slate-500">{{ __('لا توجد روابط معاينة بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-4">{{ $links->links() }}</div>

    <x-form-dialog id="dlg-preview" :label="__('رابط معاينة')" :submit="__('إنشاء الرابط')" :action="route('admin.preview-links.store')">
        <div class="sm:col-span-2">
            <label class="label" for="pv-kind">{{ __('النشاط') }}</label>
            <select id="pv-kind" name="kind" class="input" required>
                <option value="">{{ __('اختر النشاط') }}</option>
                @foreach (\App\Support\ActivityCatalog::SECTORS as $sector)
                    @php $own = array_intersect_key($sector['kinds'], $previews); @endphp
                    @if ($own)
                        <optgroup label="{{ __($sector['label']) }}">
                            @foreach ($own as $kind => $def)
                                @php $p = $profiles[$previews[$kind]]; @endphp
                                <option value="{{ $kind }}">{{ __($def[0]) }}@if ($p['kind'] !== $kind) — {{ __('بأصناف :kind', ['kind' => __($kinds[$p['kind']] ?? $p['kind'])]) }}@endif</option>
                            @endforeach
                        </optgroup>
                    @endif
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">{{ __('النشاط الذي ليس له أصناف خاصة يأخذ أصناف نشاط قريب من فئته، كما يظهر بجانبه.') }}</p>
        </div>
        <fieldset class="sm:col-span-2">
            <legend class="label">{{ __('ما يُرفق بالحساب') }}</legend>
            <div class="flex flex-wrap gap-4">
                @foreach (\App\Models\PreviewLink::ATTACHMENTS as $k => $l)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="attachments[]" value="{{ $k }}"> {{ __($l) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('في التجزئة يصل طلب المنيو إلى المتجر الإلكتروني، فيُرفق المتجر معه.') }}</p>
        </fieldset>
        @include('admin.partials.preview-duration', ['prefix' => 'pv'])
        <div class="sm:col-span-2"><label class="label" for="pv-note">{{ __('ملاحظة (لمن الرابط)') }}</label><input id="pv-note" name="note" class="input" maxlength="200"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُنشأ الحساب خلال ثوانٍ. أرقام التواصل فيه 0000000000، ولا رقم ضريبي ولا سجل تجاري.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-extend" :label="__('مدة الرابط')" :title="__('تمديد الرابط')" :submit="__('حفظ المدة')" :action="route('admin.preview-links.index')">
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('المدة الجاهزة تُضاف إلى نهاية المدة الحالية إن لم تنتهِ، وإلا تبدأ من الآن.') }}</p>
        @include('admin.partials.preview-duration', ['prefix' => 'ex'])
    </x-form-dialog>
</x-layouts.admin>
