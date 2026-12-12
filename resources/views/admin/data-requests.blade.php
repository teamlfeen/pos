<x-layouts.admin title="طلبات البيانات" subtitle="طلبات الحذف والنسخة والتصحيح من صفحة «طلب حذف البيانات». المهلة النظامية للرد 30 يومًا.">
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'); @endphp
    <nav class="flex flex-wrap gap-2 text-sm">
        @foreach (['new' => 'جديد', 'done' => 'نُفّذ', 'rejected' => 'مرفوض', 'all' => 'الكل'] as $k => $l)
            <a href="{{ route('admin.data-requests.index', ['status' => $k]) }}" @class(['rounded-full px-3 py-1', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $status === $k, 'bg-slate-100 dark:bg-slate-800' => $status !== $k])>{{ __($l) }} @if ($k !== 'all')<span class="tabular-nums">{{ $counts[$k] ?? 0 }}</span>@endif</a>
        @endforeach
    </nav>
    <section class="mt-4 space-y-3">
        @forelse ($requests as $r)
            @php $late = $r->status === 'new' && $r->created_at->lt(now()->subDays(\App\Models\DataRequest::REPLY_DAYS - 5)); @endphp
            <article class="card space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold">#{{ $r->id }} · {{ isset(\App\Models\DataRequest::TYPES[$r->type]) ? __(\App\Models\DataRequest::TYPES[$r->type]) : $r->type }} <span class="badge">{{ __(\App\Models\DataRequest::STATUSES[$r->status]) }}</span>@if ($late) <span class="badge !text-rose-600">{{ __('يقترب موعد الرد') }}</span>@endif</div>
                    <div class="text-sm text-slate-500"><bdi>{{ $fmt($r->created_at) }}</bdi></div>
                </div>
                <div class="text-sm">{{ $r->name }} · <a class="underline" href="mailto:{{ $r->email }}"><bdi dir="ltr">{{ $r->email }}</bdi></a>@if ($r->phone) · <bdi dir="ltr">{{ $r->phone }}</bdi>@endif @if ($r->store_name) · {{ __('المتجر: :name', ['name' => $r->store_name]) }}@endif</div>
                @if ($r->message)<p class="whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $r->message }}</p>@endif
                <form method="POST" action="{{ route('admin.data-requests.update', $r) }}" class="flex flex-wrap items-end gap-2 border-t border-slate-200 pt-2 dark:border-slate-800">
                    @csrf @method('PUT')
                    <div><label class="label" for="st-{{ $r->id }}">{{ __('الحالة') }}</label><select id="st-{{ $r->id }}" name="status" class="input">@foreach (\App\Models\DataRequest::STATUSES as $k => $l)<option value="{{ $k }}" @selected($r->status === $k)>{{ __($l) }}</option>@endforeach</select></div>
                    <div class="min-w-0 flex-1 basis-60"><label class="label" for="nt-{{ $r->id }}">{{ __('ملاحظة المعالجة') }}</label><input id="nt-{{ $r->id }}" name="note" class="input" maxlength="2000" value="{{ $r->note }}"></div>
                    <button class="btn btn-primary">{{ __('حفظ') }}</button>
                </form>
            </article>
        @empty
            <p class="card text-center text-sm text-slate-500">{{ __('لا توجد طلبات.') }}</p>
        @endforelse
    </section>
    <div class="mt-4">{{ $requests->links() }}</div>
</x-layouts.admin>
