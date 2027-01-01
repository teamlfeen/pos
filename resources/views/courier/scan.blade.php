{{-- المسح في المحطات (TAS-3370، المرحلة 3): استلام القطع في مركز الفرز أو الفرع أو النقطة. أول قطعة تنقل حالة الشحنة، وما لم
     يُمسح من قطعها يظهر ناقصًا، وفي وجهة الاستلام تصير الشحنة «جاهزة للاستلام» ويصل المستلمَ رمز التسليم --}}
@php $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('المسح في المحطات')">
    @include('courier._nav')
    @if ($points->isEmpty())
        <div class="card"><x-empty :hint="__('أضف مركز فرز أو فرعًا أو نقطة من «الشبكة والخزائن».')">{{ __('لا محطات فعّالة.') }}</x-empty></div>
    @else
        <div class="space-y-4">
            @include('courier._scanner', ['url' => route('courier.scan.store'), 'points' => $points, 'point' => $point,
                'hint' => __('امسح كل قطعة عند وصولها. في وجهة الاستلام تصير الشحنة جاهزة ويصل المستلمَ رمز التسليم، وفي غيرها تُسجَّل في مركز الفرز.')])
            <div class="card !p-0">
                <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('آخر المسوحات في «:point»', ['point' => $point->displayName()]) }}</div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('القطعة') }}</th><th>{{ __('الشحنة') }}</th><th>{{ __('الحالة الآن') }}</th><th>{{ __('الموظف') }}</th><th>{{ __('الوقت') }}</th></tr></thead>
                        <tbody>
                            @forelse ($recent as $sc)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums"><bdi dir="ltr">{{ $sc->piece?->barcode ?? $sc->shipment->number }}</bdi></td>
                                    <td><a href="{{ route('courier.shipments.show', $sc->shipment) }}" class="font-semibold hover:underline">{{ $sc->shipment->receiver_name }}</a> <span class="text-xs text-slate-500">{{ $sc->shipment->receiver_city }}</span></td>
                                    <td class="whitespace-nowrap"><span class="badge">{{ $sc->shipment->statusLabel() }}</span></td>
                                    <td class="whitespace-nowrap">{{ $sc->user?->name ?? '—' }}</td>
                                    <td class="whitespace-nowrap tabular-nums"><span dir="ltr">{{ $sc->created_at?->timezone($tz)->format('m-d H:i') }}</span></td>
                                </tr>
                            @empty
                                <x-empty-row :cols="5" compact>{{ __('لم تُمسح قطع في هذه المحطة بعد.') }}</x-empty-row>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</x-layouts.app>
