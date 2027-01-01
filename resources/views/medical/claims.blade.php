{{-- مطالبات التأمين (TAS-2979): حصص الشركات غير المطالب بها (مطالبة جديدة لكل شركة حتى تاريخ)، والمطالبات بحالاتها والمتبقي على كل منها --}}
@php
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $st = \App\Models\InsuranceClaim::STATUSES;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.app :title="__('مطالبات التأمين')">
    <x-slot:actions>
        <a href="{{ route('medical.index') }}" class="btn btn-ghost">{{ __('الاستقبال والزيارات') }}</a>
        @can('settings')<a href="{{ route('medical.setup.index', ['tab' => 'insurance']) }}" class="btn btn-ghost">{{ __('شركات التأمين') }}</a>@endcan
    </x-slot:actions>

    <section class="card mb-4">
        <h2 class="mb-3 font-bold">{{ __('حصص غير مطالب بها') }}</h2>
        @forelse ($pending as $p)
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 py-3 first:pt-0 last:border-0 last:pb-0 dark:border-slate-800">
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $p->company?->displayName() }}</div>
                    <div class="text-sm text-slate-500">{{ __(':n فاتورة', ['n' => $p->n]) }} · {{ __('الأقدم :date', ['date' => \Illuminate\Support\Carbon::parse($p->oldest)->format('Y-m-d')]) }}</div>
                </div>
                <div class="font-bold tabular-nums">{{ $money($p->total) }} {{ $cur }}</div>
                <form method="POST" action="{{ route('medical.claims.store') }}" class="flex flex-wrap items-center gap-2">@csrf
                    <input type="hidden" name="insurance_company_id" value="{{ $p->insurance_company_id }}">
                    <label class="flex items-center gap-1.5 text-sm text-slate-500">{{ __('حتى') }} <input type="date" name="to" class="input !w-auto !py-1.5" max="{{ now($tz)->toDateString() }}" aria-label="{{ __('حتى تاريخ') }}"></label>
                    <button class="btn btn-primary !py-1.5">{{ __('إنشاء مطالبة') }}</button>
                </form>
            </div>
        @empty
            <p class="text-sm text-slate-500">{{ __('كل حصص شركات التأمين ضمن مطالبات.') }}</p>
        @endforelse
    </section>

    <div class="card">
        <div class="mb-3 flex flex-wrap gap-1.5">
            <a href="{{ route('medical.claims.index') }}" data-ws="same" @class(['chip', 'chip-on' => ! $status])>{{ __('الكل') }}</a>
            @foreach ($st as $k => [$l])
                <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => $status === $k])>{{ __($l) }}</a>
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الشركة') }}</th><th>{{ __('الفترة') }}</th><th>{{ __('المطالب به') }}</th><th>{{ __('المرفوض') }}</th><th>{{ __('المدفوع') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($claims as $c)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('medical.claims.show', $c) }}" class="font-semibold hover:underline">{{ $c->number }}</a></td>
                        <td>{{ $c->company?->displayName() }}</td>
                        <td dir="ltr" class="whitespace-nowrap text-start tabular-nums text-sm">{{ $c->period_from?->format('Y-m-d') }} → {{ $c->period_to?->format('Y-m-d') }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $money($c->claimed) }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ (float) $c->rejected ? $money($c->rejected) : '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ (float) $c->paid ? $money($c->paid) : '—' }}</td>
                        <td class="whitespace-nowrap font-semibold tabular-nums">{{ $money($c->due()) }} {{ $cur }}</td>
                        <td><span class="{{ $st[$c->status][1] ?? 'badge' }} whitespace-nowrap">{{ __($st[$c->status][0] ?? $c->status) }}</span></td>
                    </tr>
                @empty
                    <x-empty-row cols="8">{{ __('لا مطالبات.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $claims->links() }}</div>
    </div>
</x-layouts.app>
