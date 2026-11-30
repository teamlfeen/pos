<x-layouts.admin title="الخرائط" subtitle="مفتاح خرائط Google لصفحة «مواقع الفروع» في المتاجر الإلكترونية. دون مفتاح، يرى العملاء روابط الاتجاهات فقط.">
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.maps.update') }}" class="card space-y-4 lg:col-span-2">
            @csrf @method('PUT')
            <h2 class="font-bold">مفتاح Google Maps</h2>
            <div>
                <label class="label" for="maps-key">مفتاح Maps JavaScript API</label>
                <input id="maps-key" name="key" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" required placeholder="{{ $hasKey ? '•••••••• محفوظ — اكتب مفتاحًا جديدًا لاستبداله' : 'AIza…' }}">
                @error('key')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <ul class="mt-2 list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>فعّل في Google Cloud واجهتي Maps JavaScript API وGeocoding API.</li>
                    <li>يظهر المفتاح في متصفح العميل لأن الخريطة تُرسم فيه، فقيّده بالنطاقات (HTTP referrers): ‎*.lfeen.com/*‎ ونطاقات المتاجر.</li>
                    <li>يُحفظ المفتاح مشفّرًا ولا يُعرض بعد الحفظ.</li>
                </ul>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @if ($hasKey)<button name="remove" value="1" formnovalidate class="btn btn-ghost text-red-600" onclick="return confirm('إزالة المفتاح؟ ستختفي خريطة الفروع من المتاجر.')">إزالة المفتاح</button>@endif
                <button class="btn btn-primary">حفظ</button>
            </div>
        </form>

        <div class="space-y-5">
            <div class="card">
                <h2 class="font-bold">الحالة</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">خريطة الفروع</dt><dd><span class="badge {{ $hasKey ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'badge-warn' }}">{{ $hasKey ? 'تعمل' : 'موقوفة' }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">فروع لها موقع</dt><dd class="font-bold tabular-nums">{{ $located }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">فروع بلا موقع</dt><dd class="font-bold tabular-nums">{{ $missing }}</dd></div>
                </dl>
            </div>
            <form method="POST" action="{{ route('admin.maps.locate') }}" class="card space-y-3">
                @csrf
                <h2 class="font-bold">تحديد مواقع الفروع</h2>
                <p class="text-sm leading-6 text-slate-500">للفروع التي لها رابط خرائط مختصر أو عنوان وطني دون إحداثيات. يُحدَّد موقع الفرع تلقائيًا أيضًا عند حفظه.</p>
                <button class="btn btn-ghost w-full" @disabled(! $missing)>تحديد المواقع الآن</button>
            </form>
        </div>
    </div>
</x-layouts.admin>
