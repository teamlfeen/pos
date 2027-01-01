<x-layouts.admin title="الخدمات" subtitle="خدمات تُشترى مرة مقابل تنفيذ (إعلانات لفين، ترويج المتجر). الطلب يصل هنا بعد دفعه، والرفض يسترد المبلغ كاملًا.">
    @php
        $tz = config('app.display_timezone');
        $fmt = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
        $tabs = ['open' => 'المفتوحة', 'done' => 'منفّذ', 'rejected' => 'مرفوض', 'refund' => 'استرداد يدوي', 'all' => 'الكل'];
        $tabCount = fn ($k) => match ($k) { 'open' => ($counts['new'] ?? 0) + ($counts['in_progress'] ?? 0), 'refund' => $summary['to_refund'], 'all' => null, default => $counts[$k] ?? 0 };
    @endphp

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-summary>
        <x-stat :label="__('طلبات جديدة')" :value="number_format($summary['new'])" :tone="$summary['new'] ? 'warn' : null" />
        <x-stat :label="__('قيد التنفيذ')" :value="number_format($summary['in_progress'])" />
        <x-stat :label="__('إيراد الخدمات')" :value="$summary['revenue']" :money="true" :hint="__('بعد الاسترداد')" />
        <x-stat :label="__('ينتظر استردادًا يدويًا')" :value="number_format($summary['to_refund'])" :tone="$summary['to_refund'] ? 'bad' : null" />
    </div>

    <nav class="mt-5 flex flex-wrap gap-2 text-sm">
        @foreach ($tabs as $k => $l)
            @php $n = $tabCount($k); @endphp
            <a href="{{ route('admin.services.index', ['status' => $k]) }}" @class(['rounded-full px-3 py-1', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $status === $k, 'bg-slate-100 dark:bg-slate-800' => $status !== $k])>{{ __($l) }} @if ($n !== null)<span class="tabular-nums">{{ $n }}</span>@endif</a>
        @endforeach
    </nav>

    <section class="mt-4 space-y-3" data-orders>
        @forelse ($orders as $o)
            @php $canDecide = $o->isOpen() || ($o->status === 'rejected' && $o->refund_status === 'manual'); @endphp
            <article class="card space-y-3" data-order="{{ $o->public_id }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="font-bold">{{ $o->title() }} <span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span>@if ($o->refund_status) <span class="badge">{{ __(\App\Models\ServiceOrder::REFUNDS[$o->refund_status]) }}</span>@endif</div>
                    <div class="text-sm text-slate-500"><bdi dir="ltr">{{ $o->public_id }}</bdi> · {{ __('دُفع') }} <bdi>{{ $fmt($o->paid_at) }}</bdi></div>
                </div>
                <div class="text-sm">
                    <a class="underline" href="{{ route('admin.stores.show', $o->establishment) }}">{{ $o->establishment->name }}</a>
                    · <bdi>{{ number_format((float) $o->price, 2) }}</bdi> <x-sar />
                    · {{ $o->service->quantityLabel($o->quantity) }}
                    @if ($o->payment) · <a class="underline" href="{{ route('admin.payments.invoice', $o->payment) }}" target="_blank" rel="noopener">{{ __('الفاتورة') }}</a>@endif
                    @if ($o->handler) · {{ __('آخر إجراء: :name', ['name' => $o->handler->name]) }}@endif
                </div>
                <dl class="grid gap-2 text-sm sm:grid-cols-2">
                    @foreach (\App\Models\ServiceOrder::BRIEF as $k => [$label])
                        @continue(blank($o->brief[$k] ?? null))
                        <div @class(['sm:col-span-2' => in_array($k, ['offer', 'notes'], true)])><dt class="text-slate-500">{{ __($label) }}</dt><dd class="whitespace-pre-line break-words">@if ($k === 'link')<a class="underline" href="{{ $o->brief[$k] }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $o->brief[$k] }}</a>@else{{ $o->brief[$k] }}@endif</dd></div>
                    @endforeach
                </dl>
                @if ($canDecide)
                    <form data-once method="POST" action="{{ route('admin.services.update', $o) }}" class="grid gap-2 border-t border-slate-200 pt-3 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800">
                        @csrf @method('PUT')
                        <div><label class="label" for="st-{{ $o->id }}">{{ __('الحالة') }}</label>
                            <select id="st-{{ $o->id }}" name="status" class="input">
                                @foreach ($o->status === 'rejected' ? ['rejected'] : ['in_progress', 'done', 'rejected'] as $k)<option value="{{ $k }}" @selected($o->status === $k)>{{ __(\App\Models\ServiceOrder::STATUSES[$k][0]) }}</option>@endforeach
                            </select>
                        </div>
                        <div class="lg:col-span-2"><label class="label" for="rn-{{ $o->id }}">{{ __('الرد على التاجر (رابط الحملة أو سبب الرفض)') }}</label><input id="rn-{{ $o->id }}" name="result_note" class="input" maxlength="1000" value="{{ $o->result_note }}"></div>
                        <div><label class="label" for="rf-{{ $o->id }}">{{ __('مرجع الاسترداد اليدوي') }}</label><input id="rf-{{ $o->id }}" name="refund_reference" class="input" maxlength="100" value="{{ $o->refund_reference }}" dir="ltr"></div>
                        <div class="sm:col-span-2 lg:col-span-3"><label class="label" for="an-{{ $o->id }}">{{ __('ملاحظة داخلية') }}</label><input id="an-{{ $o->id }}" name="admin_note" class="input" maxlength="1000" value="{{ $o->admin_note }}"></div>
                        <div class="flex items-end"><button class="btn btn-primary w-full">{{ __('حفظ') }}</button></div>
                    </form>
                @else
                    @if ($o->result_note)<p class="border-t border-slate-200 pt-2 text-sm dark:border-slate-800">{{ __('الرد:') }} {{ $o->result_note }}</p>@endif
                    @if ($o->admin_note)<p class="text-sm text-slate-500">{{ __('داخلية:') }} {{ $o->admin_note }}</p>@endif
                @endif
            </article>
        @empty
            <p class="card text-center text-sm text-slate-500">{{ __('لا توجد طلبات.') }}</p>
        @endforelse
    </section>
    <div class="mt-4">{{ $orders->links() }}</div>

    <form method="POST" action="{{ route('admin.services.catalog') }}" class="mt-8 space-y-4" data-catalog>
        @csrf @method('PUT')
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold">{{ __('الخدمات وباقاتها') }}</h2>
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </div>
        @foreach ($services as $s)
            <fieldset class="card space-y-4" data-service="{{ $s->key }}">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="label" for="sv-{{ $s->id }}-name">{{ __('الاسم') }}</label><input id="sv-{{ $s->id }}-name" name="services[{{ $s->id }}][name]" class="input" value="{{ old("services.$s->id.name", $s->name) }}" required maxlength="100"></div>
                    <div><label class="label" for="sv-{{ $s->id }}-en">{{ __('الاسم بالإنجليزية') }}</label><input id="sv-{{ $s->id }}-en" name="services[{{ $s->id }}][name_en]" class="input" dir="ltr" value="{{ old("services.$s->id.name_en", $s->name_en) }}" maxlength="100"></div>
                    <div><label class="label" for="sv-{{ $s->id }}-m">{{ __('الباقة تُقاس بـ') }}</label><select id="sv-{{ $s->id }}-m" name="services[{{ $s->id }}][measure]" class="input" required>@foreach (\App\Models\PlatformService::MEASURES as $k => $l)<option value="{{ $k }}" @selected($s->measure === $k)>{{ __($l) }}</option>@endforeach</select></div>
                    <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="services[{{ $s->id }}][is_active]" value="0"><input type="checkbox" name="services[{{ $s->id }}][is_active]" value="1" @checked($s->is_active)> {{ __('متاحة للتجار') }}</label>
                    <div class="sm:col-span-2"><label class="label" for="sv-{{ $s->id }}-d">{{ __('الوصف') }}</label><textarea id="sv-{{ $s->id }}-d" name="services[{{ $s->id }}][description]" class="input" rows="2" maxlength="500">{{ old("services.$s->id.description", $s->description) }}</textarea></div>
                    <div class="sm:col-span-2"><label class="label" for="sv-{{ $s->id }}-de">{{ __('الوصف بالإنجليزية') }}</label><textarea id="sv-{{ $s->id }}-de" name="services[{{ $s->id }}][description_en]" class="input" rows="2" dir="ltr" maxlength="500">{{ old("services.$s->id.description_en", $s->description_en) }}</textarea></div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الباقة') }}</th><th>{{ __('بالإنجليزية') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('السعر شامل الضريبة') }}</th><th>{{ __('متاحة') }}</th></tr></thead>
                        <tbody>
                        @foreach (range(0, 5) as $i)
                            @php $p = $s->packages[$i] ?? null; $base = "services[$s->id][packages][$i]"; @endphp
                            <tr>
                                <td><input type="hidden" name="{{ $base }}[id]" value="{{ $p?->id }}"><input name="{{ $base }}[name]" class="input min-w-32" value="{{ $p?->name }}" maxlength="100" aria-label="{{ __('اسم الباقة') }}"></td>
                                <td><input name="{{ $base }}[name_en]" class="input min-w-32" dir="ltr" value="{{ $p?->name_en }}" maxlength="100" aria-label="{{ __('اسم الباقة بالإنجليزية') }}"></td>
                                <td><input name="{{ $base }}[quantity]" type="number" min="1" class="input w-28" value="{{ $p?->quantity }}" aria-label="{{ __('الكمية') }}"></td>
                                <td><div class="flex items-center gap-2"><input name="{{ $base }}[price]" type="number" step="0.01" min="1" class="input w-28" value="{{ $p ? (float) $p->price : '' }}" aria-label="{{ __('السعر') }}"><x-sar /></div></td>
                                <td><input type="hidden" name="{{ $base }}[is_active]" value="0"><input type="checkbox" name="{{ $base }}[is_active]" value="1" @checked($p ? $p->is_active : true) aria-label="{{ __('متاحة') }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-slate-500">{{ __('الكمية أيام الحملة أو عدد الظهور حسب القياس. امسح السعر لحذف الباقة، وتُوقف بدل الحذف إن سبق طلبها. تغيير السعر لا يمس الطلبات السابقة.') }}</p>
            </fieldset>
        @endforeach
    </form>
</x-layouts.admin>
