{{-- سجل الدخول (TAS-3615): محاولات اليوم المختار بالمسموح والمرفوض وسببه، والفرع والموظف والطريقة --}}
@php $tz = config('app.display_timezone'); $methods = ['scan' => 'رمز البوابة', 'number' => 'رقم العضوية', 'manual' => 'يدوي']; @endphp
<x-layouts.app :title="__('سجل دخول النادي')">
    @include('gym._nav')
    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2">
        <input type="date" name="day" value="{{ $day }}" class="input !w-auto" aria-label="{{ __('اليوم') }}" onchange="this.form.submit()">
        <a href="{{ route('gym.checkins', ['day' => $day]) }}" data-ws="same" @class(['chip', 'chip-on' => ! request('denied')])>{{ __('الكل') }}</a>
        <a href="{{ route('gym.checkins', ['day' => $day, 'denied' => 1]) }}" data-ws="same" @class(['chip', 'chip-on' => request('denied')])>{{ __('المرفوض') }}</a>
    </form>
    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table w-full text-sm">
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('المشترك') }}</th><th>{{ __('الباقة') }}</th><th>{{ __('النتيجة') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الموظف') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $c)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $c->created_at->timezone($tz)->format('H:i:s') }}</td>
                            <td>@if ($c->membership)<a href="{{ route('gym.show', $c->membership) }}" class="font-semibold">{{ $c->membership->holderName() }}</a>@else<span class="text-slate-500">{{ __('رمز غير معروف') }}</span>@endif</td>
                            <td>{{ $c->membership?->plan?->displayName() }}</td>
                            <td>@if ($c->allowed)<span class="badge !bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900">{{ $c->counted ? __('دخل النادي') : __('دخول متكرر') }}</span>@else<span class="text-rose-600">{{ __(\App\Models\GymCheckin::REASONS[$c->reason] ?? '') }}</span>@endif</td>
                            <td>{{ __($methods[$c->method] ?? $c->method) }}</td>
                            <td>{{ $c->branch?->name }}</td>
                            <td>{{ $c->user?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا دخول في هذا اليوم.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
