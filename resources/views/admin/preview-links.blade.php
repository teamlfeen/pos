<x-layouts.admin title="روابط المعاينة" subtitle="حساب تجريبي جاهز لنشاط تختاره، بأصناف وعملاء ومبيعات، يُدخل إليه برابط مباشر حتى نهاية المدة.">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
        $kinds = \App\Support\ActivityCatalog::kinds();
        $states = ['active' => ['صالح', 'badge-good'], 'expired' => ['منتهٍ', 'badge-bad'], 'disabled' => ['موقوف', 'badge-bad']];
    @endphp
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-preview', {duration: 'week', attachments: ['store']})">{{ __('رابط معاينة جديد') }}</button>
    </x-slot:actions>

    <section class="card overflow-x-auto p-0">
        <table class="table text-sm" data-preview-links>
            <thead><tr><th>#</th><th>{{ __('النشاط') }}</th><th>{{ __('المرفقات') }}</th><th>{{ __('الصلاحية') }}</th><th>{{ __('أنشأه') }}</th><th>{{ __('مرات الدخول') }}</th><th>{{ __('آخر دخول') }}</th><th>{{ __('الرابط') }}</th><th></th></tr></thead>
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
                                @isset($urls['portal'])<a class="badge underline" href="{{ $urls['portal'] }}" target="_blank" rel="noopener">{{ __('بوابة المشتركين') }}</a>@endisset
                            </div>
                        </td>
                        <td class="whitespace-nowrap"><span class="badge {{ $stateClass }}">{{ __($stateLabel) }}</span><div class="mt-1 text-xs text-slate-500">{{ __('حتى') }} <bdi>{{ $fmt($link->expires_at) }}</bdi></div></td>
                        <td class="whitespace-nowrap" data-preview-creator>@if ($link->marketer)<span class="badge">{{ __('مسوّق') }}</span> <a class="hover:underline" href="{{ route('admin.marketers.show', $link->marketer) }}">{{ $link->marketer->name }}</a>@else{{ $link->admin?->name ?? '—' }}@endif</td>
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
                    <tr><td colspan="9" class="py-6 text-center text-slate-500">{{ __('لا توجد روابط معاينة بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-4">{{ $links->links() }}</div>

    <x-form-dialog id="dlg-preview" :label="__('رابط معاينة')" :submit="__('إنشاء الرابط')" :action="route('admin.preview-links.store')">
        @include('partials.preview-kind', ['prefix' => 'pv'])
        @include('admin.partials.preview-duration', ['prefix' => 'pv'])
        <div class="sm:col-span-2"><label class="label" for="pv-note">{{ __('ملاحظة (لمن الرابط)') }}</label><input id="pv-note" name="note" class="input" maxlength="200"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُنشأ الحساب خلال ثوانٍ. أرقام التواصل فيه 0000000000، ولا رقم ضريبي ولا سجل تجاري.') }} {{ __('وهو حساب تجربة: لا تُرسل منه رسائل حقيقية، وكل رمز تحقق فيه 111111، والدفع فيه تجريبي.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-extend" :label="__('مدة الرابط')" :title="__('تمديد الرابط')" :submit="__('حفظ المدة')" :action="route('admin.preview-links.index')">
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('المدة الجاهزة تُضاف إلى نهاية المدة الحالية إن لم تنتهِ، وإلا تبدأ من الآن.') }}</p>
        @include('admin.partials.preview-duration', ['prefix' => 'ex'])
    </x-form-dialog>
</x-layouts.admin>
