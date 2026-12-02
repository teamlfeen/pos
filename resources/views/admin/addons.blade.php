<x-layouts.admin title="أسعار الإضافات" subtitle="صفر = ضمن الاشتراك. السعر الشهري أو السنوي يجعل الإضافة مدفوعة: يشترك فيها المتجر من قسم الإضافات ويدفع إلكترونيًا، وتتجدد من بطاقته المحفوظة.">
    <form method="POST" action="{{ route('admin.addons.update') }}" class="card overflow-x-auto p-0">
        @csrf @method('PUT')
        <table class="table">
            <thead><tr><th>{{ __('الإضافة') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('شهريًا (ريال)') }}</th><th>{{ __('سنويًا (ريال)') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @foreach ($addons as $key => [$name, $desc, $cat])
                @php $p = $prices[$key] ?? null; $paid = $p && ($p->price_monthly > 0 || $p->price_yearly > 0); @endphp
                <tr>
                    <td class="font-bold">{{ __($name) }}</td>
                    <td class="text-slate-500">{{ str_starts_with($key, 'store_') ? __('المتجر الإلكتروني').' — ' : '' }}{{ __($cat) }}</td>
                    <td><input type="number" step="0.01" min="0" name="prices[{{ $key }}][monthly]" value="{{ old("prices.$key.monthly", $p ? (float) $p->price_monthly : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name شهريًا', ['name' => __($name)]) }}"></td>
                    <td><input type="number" step="0.01" min="0" name="prices[{{ $key }}][yearly]" value="{{ old("prices.$key.yearly", $p ? (float) $p->price_yearly : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name سنويًا', ['name' => __($name)]) }}"></td>
                    <td><span class="badge {{ $paid ? 'badge-warn' : '' }}">{{ $paid ? __('مدفوعة') : __('ضمن الاشتراك') }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
            <p class="text-xs text-slate-500">{{ __('تنبيه: جعل إضافة مدفوعة يخفي شاشاتها عن المتاجر غير المشتركة فيها (بياناتها محفوظة).') }}</p>
            <button class="btn btn-primary">{{ __('حفظ الأسعار') }}</button>
        </div>
    </form>
</x-layouts.admin>
