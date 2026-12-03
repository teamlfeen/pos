<x-layouts.admin title="أسعار الإضافات" subtitle="صفر = ضمن الاشتراك. السعر الشهري أو السنوي يجعل الإضافة مدفوعة: يشترك فيها المتجر من قسم الإضافات ويدفع إلكترونيًا، وتتجدد من بطاقته المحفوظة.">
    <form method="POST" action="{{ route('admin.addons.update') }}" class="card overflow-x-auto p-0">
        @csrf @method('PUT')
        <table class="table">
            <thead><tr><th>{{ __('الإضافة') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('شهريًا (ريال)') }}</th><th>{{ __('سنويًا (ريال)') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الأنشطة المناسبة') }}</th></tr></thead>
            <tbody>
            @foreach ($addons as $key => [$name, $desc, $cat])
                @php $p = $prices[$key] ?? null; $paid = $p && ($p->price_monthly > 0 || $p->price_yearly > 0); @endphp
                <tr>
                    <td class="font-bold">{{ __($name) }}</td>
                    <td class="text-slate-500">{{ str_starts_with($key, 'store_') ? __('المتجر الإلكتروني').' — ' : '' }}{{ __($cat) }}</td>
                    <td><input type="number" step="0.01" min="0" name="prices[{{ $key }}][monthly]" value="{{ old("prices.$key.monthly", $p ? (float) $p->price_monthly : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name شهريًا', ['name' => __($name)]) }}"></td>
                    <td><input type="number" step="0.01" min="0" name="prices[{{ $key }}][yearly]" value="{{ old("prices.$key.yearly", $p ? (float) $p->price_yearly : 0) }}" class="input w-28 tabular-nums" dir="ltr" aria-label="{{ __(':name سنويًا', ['name' => __($name)]) }}"></td>
                    <td><span class="badge {{ $paid ? 'badge-warn' : '' }}">{{ $paid ? __('مدفوعة') : __('ضمن الاشتراك') }}</span></td>
                    {{-- ربط الإضافة بالنشاط (TAS-2951): تظهر أولًا للمنشآت التي يناسبها نشاطها --}}
                    <td class="min-w-56 max-w-sm text-xs" data-fit="{{ $key }}">
                        @if (isset(\App\Support\Addons::ALL[$key]))
                            @php $fr = \App\Support\AddonFit::rule($key); @endphp
                            <span class="line-clamp-2 text-slate-600 dark:text-slate-300">{{ \App\Support\AddonFit::describe($key) }}</span>
                            <button type="button" class="mt-1 underline" onclick='openFit({{ json_encode(["key" => $key, "name" => __($name), "all" => $fr["all"], "sectors" => $fr["sectors"], "kinds" => $fr["kinds"]], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }})'>{{ __('تعديل') }}</button>
                        @else
                            <span class="text-slate-400">{{ __('إضافة متجر: تظهر مع المتجر الإلكتروني') }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
            <p class="text-xs text-slate-500">{{ __('تنبيه: جعل إضافة مدفوعة يخفي شاشاتها عن المتاجر غير المشتركة فيها (بياناتها محفوظة).') }}</p>
            <button class="btn btn-primary">{{ __('حفظ الأسعار') }}</button>
        </div>
    </form>

    {{-- محرر الأنشطة المناسبة لإضافة (TAS-2951) --}}
    <dialog id="dlg-fit" class="m-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="fit-title">
        <form method="POST" class="flex max-h-[85vh] flex-col" data-fit-form>
            @csrf @method('PUT')
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 id="fit-title" class="text-lg font-bold">{{ __('الأنشطة المناسبة') }} — <span data-fit-name></span></h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر الإضافة أولًا للمنشآت التي يناسبها نشاطها، والباقي يراها تحت «إضافات أخرى». القطاع يشمل كل أنشطته.') }}</p>
            </div>
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
                <label class="fd-check"><input type="hidden" name="all" value="0"><input type="checkbox" name="all" value="1" data-fit-all><span class="font-medium">{{ __('تناسب كل الأنشطة') }}</span></label>
                <div class="space-y-3" data-fit-list>
                    @foreach (\App\Support\ActivityCatalog::SECTORS as $sk => $sector)
                        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <legend class="px-1"><label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="sectors[]" value="{{ $sk }}"> {{ __($sector['label']) }} <span class="text-xs font-normal text-slate-500">({{ __('القطاع كله') }})</span></label></legend>
                            <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                                @foreach ($sector['kinds'] as $kk => $def)
                                    <label class="flex items-center gap-1.5"><input type="checkbox" name="kinds[]" value="{{ $kk }}"> {{ __($def[0]) }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <label class="flex items-center gap-1.5 text-xs text-slate-500"><input type="checkbox" name="restore" value="1"> {{ __('العودة إلى الافتراضي') }}</label>
                <button type="button" class="btn btn-ghost ms-auto" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>
    </dialog>
    <script>
        function openFit(f) {
            const dlg = document.getElementById('dlg-fit'), form = dlg.querySelector('form');
            form.reset();
            form.action = @json(route('admin.addons.fit', '__K__')).replace('__K__', f.key);
            dlg.querySelector('[data-fit-name]').textContent = f.name;
            form.querySelector('[data-fit-all]').checked = f.all;
            form.querySelectorAll('input[name="sectors[]"]').forEach((c) => c.checked = f.sectors.includes(c.value));
            form.querySelectorAll('input[name="kinds[]"]').forEach((c) => c.checked = f.kinds.includes(c.value));
            sync();
            dlg.showModal();
        }
        const sync = () => { const f = document.querySelector('[data-fit-form]'); f.querySelector('[data-fit-list]').classList.toggle('opacity-40', f.querySelector('[data-fit-all]').checked); };
        document.querySelector('[data-fit-all]').addEventListener('change', sync);
    </script>
</x-layouts.admin>
