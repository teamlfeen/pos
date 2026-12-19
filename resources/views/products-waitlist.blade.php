<x-layouts.app :title="__('بانتظار الإتاحة')">
    <x-slot:actions>
        <a href="{{ route('products') }}" class="btn btn-ghost">{{ __('رجوع للأصناف') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('أصناف غير متاحة حاليًا')" :value="$rows->where('unavailable', true)->count()" />
        <x-stat :label="__('عملاء ينتظرون')" :value="$rows->sum('waiting')" />
        <x-stat :label="__('تنبيهات أُرسلت (30 يومًا)')" :value="$notified" />
    </div>

    <div class="card overflow-x-auto p-0" data-waitlist>
        @if ($rows->isEmpty())
            <p class="p-6 text-center text-sm text-slate-500">{{ __('لا أصناف غير متاحة ولا أحد ينتظر. اجعل الصنف «غير متاح حاليًا» من نافذته (قسم قائمة الطعام)، فيطلب العملاء في المنيو تنبيههم عند إتاحته.') }}</p>
        @else
            <table class="table">
                <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('ينتظرون') }}</th><th>{{ __('آخر طلب تنبيه') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        @php $p = $r['product']; @endphp
                        <tr data-waitlist-row="{{ $p->id }}">
                            <td><b>{{ $p->name }}</b>@if ($r['sizes']->isNotEmpty())<span class="mt-0.5 block text-xs text-slate-500">{{ $r['sizes']->map(fn ($s) => $s['name'].' ('.$s['waiting'].')')->join('، ') }}</span>@endif</td>
                            <td>@if ($r['unavailable'])<span class="badge border-slate-900 dark:border-white">{{ __('غير متاح حاليًا') }}</span>@if ($p->back_at)<span class="mt-0.5 block text-xs text-slate-500">{!! str_replace('XX', '<bdi dir="ltr">'.e($p->back_at->tz(config('app.display_timezone'))->format('Y-m-d H:i')).'</bdi>', e(__('يعود :d', ['d' => 'XX']))) !!}</span>@endif @else<span class="badge">{{ __('متاح') }}</span>@endif</td>
                            <td class="tabular-nums"><b>{{ $r['waiting'] }}</b></td>
                            <td class="whitespace-nowrap text-sm text-slate-500" dir="ltr">{{ $r['last_at'] ? \Illuminate\Support\Carbon::parse($r['last_at'])->tz(config('app.display_timezone'))->format('Y-m-d H:i') : '—' }}</td>
                            <td class="text-end">
                                @can('stock')
                                    @if ($r['unavailable'] || $r['waiting'])
                                        <form method="POST" action="{{ route('products.waitlist.available', $p->id) }}" onsubmit="return confirm(@js($r['waiting'] ? __('إتاحة الصنف وإرسال التنبيه إلى :n عميل؟', ['n' => $r['waiting']]) : __('إتاحة الصنف؟')))">@csrf<button class="btn btn-primary !py-1.5 text-sm">{{ $r['waiting'] ? __('أتحه وأرسل التنبيه') : __('أتحه الآن') }}</button></form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('يصل لكل عميل تنبيه واحد: على بطاقة المحفظة إن أضافها، وإلا برسالة نصية من رصيد الرسائل.') }}</p>
</x-layouts.app>
