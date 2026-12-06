{{-- أجهزة تطبيق سطح المكتب (TAS-3110) للتاجر والمنصة: $devices، و$revokeUrl(fn الجهاز → رابط الإبطال) --}}
@php($tz = config('app.display_timezone'))
<table class="table" data-desktop-devices>
    <thead><tr><th>{{ __('الجهاز المرتبط') }}</th><th class="max-sm:hidden">{{ __('النظام والإصدار') }}</th><th class="max-md:hidden">{{ __('ربطه') }}</th><th>{{ __('الحالة') }}</th><th class="max-md:hidden">{{ __('آخر تحقق') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($devices as $d)
        @php($dState = $d->isRevoked() ? ['badge-bad', __('مُبطَل')] : ($d->isOnline() ? ['badge-good', __('متصل')] : ['', __('غير متصل')]))
        <tr data-desktop-device="{{ $d->public_id }}" @class(['opacity-60' => $d->isRevoked()])>
            <td class="font-semibold">{{ $d->name }}
                <div class="text-xs font-normal text-slate-500 sm:hidden">{{ $d->platformLabel() }} · <bdi dir="ltr">{{ $d->app_version ?? '—' }}</bdi></div>
                @if ($d->isRevoked())<div class="text-xs font-normal text-slate-500">{{ $d->reasonLabel() }}@if ($d->revoked_by) · {{ $d->revoked_by }}@endif · <bdi dir="ltr">{{ $d->revoked_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></div>@endif
            </td>
            <td class="max-sm:hidden">{{ $d->platformLabel() }} · <bdi dir="ltr" class="tabular-nums">{{ $d->app_version ?? '—' }}</bdi></td>
            <td class="max-md:hidden">{{ $d->user?->name ?? '—' }}</td>
            <td><span class="badge {{ $dState[0] }}">{{ $dState[1] }}</span></td>
            <td class="text-sm tabular-nums text-slate-500 max-md:hidden"><bdi dir="ltr">{{ $d->last_seen_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</bdi>@if ($d->last_ip)<div class="text-xs" dir="ltr">{{ $d->last_ip }}</div>@endif</td>
            <td class="text-end">
                @unless ($d->isRevoked())
                    <form method="POST" action="{{ $revokeUrl($d) }}" onsubmit="return confirm(@js(__('إبطال ترخيص «:name»؟ تتوقف النسخة عند فحصها التالي وتُمسح بياناتها من الجهاز.', ['name' => $d->name])))">@csrf @method('DELETE')<button class="whitespace-nowrap text-sm text-rose-600 underline">{{ __('إبطال') }}</button></form>
                @endunless
            </td>
        </tr>
    @empty
        <x-empty-row :cols="6">{{ __('لا أجهزة مرتبطة بعد. ثبّت التطبيق وادخل بحساب المتجر ليُربط الجهاز.') }}</x-empty-row>
    @endforelse
    </tbody>
</table>
