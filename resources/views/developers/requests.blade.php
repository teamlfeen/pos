{{-- سجل طلبات الواجهة البرمجية العامة (TAS-3371): يُحفظ 90 يومًا --}}
<x-layouts.app :title="__('سجل الطلبات')">
    @include('developers._nav')

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('طلبات آخر 24 ساعة')" :value="number_format($day['total'])" />
        <x-stat :label="__('أخطاء آخر 24 ساعة')" :value="number_format($day['failed'])" />
        <x-stat :label="__('متوسط زمن الاستجابة')" :value="__(':n مللي ثانية', ['n' => $day['avg']])" />
    </div>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <select name="key" class="input !w-auto" onchange="this.form.submit()"><option value="">{{ __('كل المفاتيح') }}</option>@foreach ($keys as $k)<option value="{{ $k->public_id }}" @selected(($f['key'] ?? '') === $k->public_id)>{{ $k->name }}</option>@endforeach</select>
        <select name="status" class="input !w-auto" onchange="this.form.submit()">
            <option value="">{{ __('كل الحالات') }}</option>
            @foreach (['ok' => 'ناجح', 'client' => 'خطأ في الطلب (4xx)', 'server' => 'خطأ في الخادم (5xx)'] as $v => $label)<option value="{{ $v }}" @selected(($f['status'] ?? '') === $v)>{{ __($label) }}</option>@endforeach
        </select>
        <input name="q" value="{{ $f['q'] ?? '' }}" class="input !w-auto" dir="ltr" placeholder="{{ __('معرّف الطلب أو المسار') }}">
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
    </form>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('الطريقة والمسار') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('زمن الاستجابة') }}</th><th>{{ __('المفتاح') }}</th><th>{{ __('معرّف الطلب') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td class="whitespace-nowrap text-sm">{{ $r->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i:s') }}</td>
                            <td class="min-w-56 text-sm" dir="ltr"><span class="font-semibold">{{ $r->method }}</span> {{ $r->path }}@if ($r->replayed) <span class="badge">{{ __('رد معاد') }}</span>@endif</td>
                            <td class="whitespace-nowrap"><span @class(['badge', 'font-bold' => $r->status >= 400])>{{ $r->status }}</span>@if ($r->error_code) <span class="text-xs text-slate-500" dir="ltr">{{ $r->error_code }}</span>@endif</td>
                            <td class="whitespace-nowrap tabular-nums text-sm">{{ __(':n مللي ثانية', ['n' => $r->duration_ms]) }}</td>
                            <td class="text-sm">{{ $r->key?->name ?? '—' }}<div class="text-xs text-slate-500" dir="ltr">{{ $r->ip }}</div></td>
                            <td class="text-xs" dir="ltr"><code class="select-all">{{ $r->request_id }}</code></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا طلبات بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
