@php $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('مشتركو العروض')" :subtitle="__('زوار المتجر الذين اشتركوا برقم جوالهم من نافذة منبثقة ووافقوا على تلقي العروض. كل مشترك محفوظ في العملاء.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتجر الإلكتروني') }}</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn btn-ghost" data-export>{{ __('تصدير CSV') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <x-stat :label="__('مشتركون')" :value="$active" :hint="__('موافقون على تلقي العروض')" />
        <x-stat :label="__('آخر 7 أيام')" :value="$week" :hint="__('اشتراكات جديدة')" />
        <x-stat :label="__('ألغوا الاشتراك')" :value="$off" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $q }}" class="input w-full !py-1.5 sm:w-64" placeholder="{{ __('بحث بالجوال أو الاسم') }}" aria-label="{{ __('بحث') }}">
        <select name="status" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('الحالة') }}">
            <option value="active" @selected($status === 'active')>{{ __('المشتركون') }}</option>
            <option value="off" @selected($status === 'off')>{{ __('ألغوا الاشتراك') }}</option>
        </select>
        @if ($stores->count() > 1)
            <select name="store" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('المتجر') }}">
                <option value="">{{ __('كل المتاجر') }}</option>
                @foreach ($stores as $s)<option value="{{ $s->id }}" @selected($store?->id === $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        @endif
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الجوال') }}</th><th>{{ __('العميل') }}</th><th>{{ __('المصدر') }}</th>@if ($stores->count() > 1)<th>{{ __('المتجر') }}</th>@endif<th>{{ __('تاريخ الاشتراك') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr data-subscriber="{{ $r->id }}">
                    <td class="whitespace-nowrap tabular-nums"><bdi dir="ltr">{{ $r->phone }}</bdi></td>
                    <td>@if ($r->party)<a href="{{ route('parties.show', $r->party) }}" class="font-medium hover:underline">{{ $r->party->name }}</a>@else<span class="text-slate-400">—</span>@endif</td>
                    <td class="text-slate-500">{{ $r->source_title ?: __('نافذة منبثقة') }}</td>
                    @if ($stores->count() > 1)<td class="whitespace-nowrap">{{ $stores[$r->online_store_id]->name ?? '' }}</td>@endif
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ ($r->unsubscribed_at ?? $r->created_at)->timezone($tz)->format('Y-m-d H:i') }}</td>
                    <td class="text-end">
                        @unless ($r->unsubscribed_at)
                            <form method="POST" action="{{ route('online-stores.subscribers.destroy', $r->id) }}" onsubmit="return confirm(@js(__('إلغاء اشتراك هذا الرقم في العروض؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1 text-xs">{{ __('إلغاء الاشتراك') }}</button></form>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لا يوجد مشتركون بعد. أضف نافذة منبثقة بزر «اشتراك» من «تصميم المتجر» ← «النوافذ المنبثقة».') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
