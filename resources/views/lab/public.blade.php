{{-- نتيجة الفحص للمريض (TAS-2982): يُطلب آخر 4 أرقام من الجوال أولًا، ثم النتائج المعتمدة بالمدى المرجعي وإبراز غير الطبيعي، وتقارير الأشعة وصورها، وتحميل PDF --}}
{{-- صفحة طبية للمريض: بلا شريط «أنشئ متجرك» (BUG-4573) --}}
@extends('booking.layout', ['est' => $order->establishment, 'ribbon' => false, 'title' => __('نتيجة الفحص').' — '.$order->establishment->displayBrand()])
@php $tz = config('app.display_timezone'); @endphp
@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-sm text-slate-500">{{ __('نتيجة الفحص') }} · <span dir="ltr">{{ $order->number }}</span></div>
        <div class="mt-1 text-lg font-bold">{{ $order->patient_name }}</div>
        <div class="text-sm text-slate-500">{{ $order->branch?->name }} · <span dir="ltr">{{ $order->approved_at?->timezone($tz)->format('Y-m-d') }}</span></div>
    </section>

    @if ($locked)
        <form method="POST" action="{{ route('lab-result.unlock', $order->token) }}" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">@csrf
            <label class="label" for="digits">{{ __('للحفاظ على خصوصيتك، أدخل آخر 4 أرقام من رقم جوالك') }}</label>
            <input id="digits" name="digits" class="input text-center text-lg tracking-[.5em]" dir="ltr" inputmode="numeric" autocomplete="off" maxlength="4" required autofocus>
            @error('digits')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <button class="btn btn-primary w-full">{{ __('عرض النتيجة') }}</button>
        </form>
    @else
        <a href="{{ route('lab-result.pdf', $order->token) }}" class="btn btn-primary w-full">{{ __('تحميل التقرير PDF') }}</a>

        @foreach ($order->items->where('status', 'approved') as $item)
            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 font-bold">{{ $item->displayName() }}</h2>
                @if ($item->kind === 'lab')
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($item->results as $r)
                            <div class="flex items-center gap-3 py-2">
                                <div class="min-w-0 flex-1"><div class="text-sm font-medium">{{ $r->name }}</div><div class="text-xs text-slate-500">{{ __('المرجع') }}: <bdi dir="ltr">{{ $r->reference() ?: '—' }} {{ $r->unit }}</bdi></div></div>
                                <div class="text-end"><span @class(['tabular-nums font-bold', 'underline decoration-2' => $r->flag]) dir="ltr">{{ $r->value ?? '—' }}</span>
                                    @if ($r->flag)<div class="text-xs font-semibold">{{ __(\App\Models\LabResult::FLAGS[$r->flag]) }}</div>@endif</div>
                            </div>
                        @endforeach
                    </div>
                    @if ($item->report)<p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $item->report }}</p>@endif
                @else
                    <div class="whitespace-pre-wrap text-sm leading-relaxed">{{ $item->report }}</div>
                    @if ($item->attachments || $item->pacs_url)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($item->attachments ?? [] as $k => $f)
                                <a href="{{ route('lab-result.file', [$order->token, $item->id, $k]) }}" target="_blank" class="btn btn-ghost !py-1.5">{{ __('صورة :n', ['n' => $k + 1]) }}</a>
                            @endforeach
                            @if ($item->pacs_url)<a href="{{ $item->pacs_url }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5">{{ __('عرض الصور') }}</a>@endif
                        </div>
                    @endif
                @endif
            </section>
        @endforeach
        <p class="text-center text-xs text-slate-500">{{ __('تُفسَّر النتائج مع طبيبك المعالج.') }}</p>
    @endif
@endsection
