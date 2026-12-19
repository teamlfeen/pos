{{-- سجل إرسال Webhooks (TAS-3371): كل محاولة بحالتها ورد الخادم المستقبِل، وإعادة الإرسال اليدوية. يُحفظ 30 يومًا --}}
<x-layouts.app :title="__('سجل الإرسال')">
    @include('developers._nav')

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <select name="webhook" class="input !w-auto" onchange="this.form.submit()"><option value="">{{ __('كل نقاط الاستقبال') }}</option>@foreach ($hooks as $h)<option value="{{ $h->public_id }}" @selected(($f['webhook'] ?? '') === $h->public_id)>{{ $h->description ?: $h->url }}</option>@endforeach</select>
        <select name="status" class="input !w-auto" onchange="this.form.submit()"><option value="">{{ __('كل الحالات') }}</option>@foreach (\App\Models\ApiWebhookDelivery::STATUSES as $v => $label)<option value="{{ $v }}" @selected(($f['status'] ?? '') === $v)>{{ __($label) }}</option>@endforeach</select>
        <select name="type" class="input !w-auto" onchange="this.form.submit()"><option value="">{{ __('كل الأحداث') }}</option>@foreach ($events as $e => [$label])<option value="{{ $e }}" @selected(($f['type'] ?? '') === $e)>{{ __($label) }}</option>@endforeach<option value="ping" @selected(($f['type'] ?? '') === 'ping')>{{ __('حدث تجريبي') }}</option></select>
        <input name="q" value="{{ $f['q'] ?? '' }}" class="input !w-auto" dir="ltr" placeholder="{{ __('معرّف الحدث أو الإرسال') }}">
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
    </form>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('الحدث') }}</th><th>{{ __('رابط الاستقبال') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('رد الخادم') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td class="whitespace-nowrap text-sm">{{ $r->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i:s') }}@if ($r->manual)<div><span class="badge">{{ __('يدوي') }}</span></div>@endif</td>
                            <td class="min-w-44 text-sm"><span class="font-semibold" dir="ltr">{{ $r->event?->type }}</span>
                                <div class="text-xs text-slate-500" dir="ltr"><code class="select-all">{{ $r->event?->public_id }}</code></div></td>
                            <td class="min-w-52 max-w-72 break-all text-xs" dir="ltr">{{ $r->webhook?->url }}</td>
                            <td class="whitespace-nowrap text-sm"><span @class(['badge', 'font-bold' => $r->status === 'failed'])>{{ __(\App\Models\ApiWebhookDelivery::STATUSES[$r->status] ?? $r->status) }}</span>
                                <div class="text-xs text-slate-500">{{ __('المحاولات: :n', ['n' => $r->attempts]) }}@if ($r->status === 'pending' && $r->next_attempt_at) · {{ $r->next_attempt_at->isFuture() ? __('التالية :t', ['t' => $r->next_attempt_at->diffForHumans()]) : __('التالية قريبًا') }}@endif</div></td>
                            <td class="min-w-40 text-xs">
                                @if ($r->response_status)<span class="badge" dir="ltr">{{ $r->response_status }}</span>@endif
                                @if ($r->duration_ms !== null) <span class="tabular-nums">{{ __(':n مللي ثانية', ['n' => $r->duration_ms]) }}</span>@endif
                                @if ($r->error)<div class="text-slate-500" dir="ltr">{{ \Illuminate\Support\Str::limit($r->error, 80) }}</div>@endif
                                <details class="mt-1"><summary class="cursor-pointer text-slate-500">{{ __('البدن والرد') }}</summary>
                                    <pre class="mt-1 max-h-64 max-w-md overflow-auto whitespace-pre-wrap break-all rounded border border-slate-200 p-2 dark:border-slate-700" dir="ltr">{{ json_encode($r->event?->payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                    @if ($r->response_body)<pre class="mt-1 max-h-40 max-w-md overflow-auto whitespace-pre-wrap break-all rounded border border-slate-200 p-2 dark:border-slate-700" dir="ltr">{{ $r->response_body }}</pre>@endif
                                </details></td>
                            <td class="whitespace-nowrap text-end">
                                @if ($r->status !== 'pending' && $r->event)
                                    <form method="POST" action="{{ route('developers.deliveries.resend', $r) }}">@csrf<button class="btn btn-ghost !py-1.5">{{ __('إعادة إرسال الحدث') }}</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا إرسالات بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
