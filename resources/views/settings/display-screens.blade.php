{{-- شاشات العرض الإعلانية (TAS-3379): شاشات الفروع وحالتها ورابطها العام، والإضافة من نافذة --}}
<x-layouts.app :title="__('شاشات العرض الإعلانية')" :subtitle="__('شاشة داخل المحل أو على الواجهة تفتح برابط واحد بملء الشاشة على أي تلفزيون ذكي أو متصفح: بنرات وعروض وأسعار تتبدّل وحدها وتتحدث خلال دقيقة.')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-ds', {orientation: 'landscape', lang: 'ar', theme: 'dark', mode: 'display', hide_out_of_stock: 1, show_header: 1})" @disabled($branches->isEmpty())>+ {{ __('شاشة') }}</button></x-slot:actions>

    <section class="card overflow-x-auto p-0" data-ds-screens>
        <table class="table">
            <thead><tr><th>{{ __('الشاشة') }}</th><th class="max-sm:hidden">{{ __('الفرع') }}</th><th class="max-md:hidden">{{ __('الشرائح') }}</th><th class="max-sm:hidden">{{ __('الحالة') }}</th><th class="max-md:hidden">{{ __('آخر اتصال') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($screens as $s)
                @php($dsState = ! $s->is_active ? ['badge-warn', __('موقوفة')] : ($s->isOnline() ? ['badge-good', __('متصلة')] : ['', __('غير متصلة')]))
                <tr data-ds-screen="{{ $s->public_id }}">
                    <td class="font-semibold"><a href="{{ route('display-screens.show', $s) }}" class="hover:underline">{{ $s->name }}</a>
                        <div class="text-xs font-normal text-slate-500">{{ $s->mode === 'touch' ? __('لمس') : __('عرض فقط') }} · {{ __(\App\Models\DisplayScreen::ORIENTATIONS[$s->orientation] ?? '') }} · {{ __(\App\Models\DisplayScreen::LANGS[$s->lang] ?? '') }}</div>
                        <div class="text-xs font-normal text-slate-500 sm:hidden">{{ $s->branch?->name }}</div><span class="badge {{ $dsState[0] }} mt-1 sm:hidden">{{ $dsState[1] }}</span></td>
                    <td class="max-sm:hidden">{{ $s->branch?->name }}</td>
                    <td class="tabular-nums max-md:hidden">{{ __(':live من :all', ['live' => $s->live_slides_count, 'all' => $s->slides_count]) }}</td>
                    <td class="max-sm:hidden"><span class="badge {{ $dsState[0] }}">{{ $dsState[1] }}</span></td>
                    <td class="text-sm tabular-nums text-slate-500 max-md:hidden"><bdi dir="ltr">{{ $s->last_seen_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '—' }}</bdi></td>
                    <td class="text-end sm:whitespace-nowrap">
                        <a href="{{ route('display-screens.show', $s) }}" class="block text-sm underline sm:inline">{{ __('المحتوى') }}</a>
                        @if ($s->is_active)<form method="POST" action="{{ route('display-screens.identify', $s) }}" class="mt-1 block sm:ms-3 sm:mt-0 sm:inline">@csrf<button class="text-sm underline" title="{{ __('يظهر اسم الشاشة كبيرًا عليها لثوانٍ') }}">{{ __('تعريف') }}</button></form>@endif
                        <a href="{{ $s->url() }}" target="_blank" rel="noopener" class="mt-1 block text-sm underline sm:ms-3 sm:mt-0 sm:inline">{{ __('فتح الشاشة') }}</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا شاشات بعد. أضف شاشة، ثم افتح رابطها على التلفزيون أو جهاز العرض.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <p class="mt-4 text-xs text-slate-500">{{ __('لإضافة تلفزيون: افتح :url عليه، ثم «+ شاشة» واكتب الرمز الظاهر. و«تعريف» يُظهر اسم الشاشة كبيرًا على الجهاز نفسه لتعرف أيها هو.', ['url' => "\u{2066}".preg_replace('#^https?://#', '', route('display.pair'))."\u{2069}"]) }}</p>
    <p class="mt-1 text-xs text-slate-500">{{ __('الشعار واسم المتجر ولونه من هوية الفرع أو المنشأة. والشاشة تحفظ آخر نسخة من بياناتها وصورها، فتستمر في العرض إن انقطع الإنترنت.') }}</p>

    @include('settings.partials.display-screen-dialog', ['action' => route('display-screens.store')])
</x-layouts.app>
