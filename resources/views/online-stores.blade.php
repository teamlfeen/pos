@php
    use App\Models\Location;
    use App\Support\Barcode;
    $f = fn ($v) => number_format((float) $v, 2);
@endphp
<x-layouts.app title="المتجر الإلكتروني" subtitle="متجر عام لكل فرع: العميل يطلب من الجوال (استلام أو توصيل، الدفع عند الاستلام)، والطلب يحجز الكمية من الموقع الذي تختاره ويتحول إلى فاتورة عند التسليم.">
    <x-slot:actions>
        <a href="{{ route('online-orders.index') }}" class="btn btn-ghost">الطلبات</a>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-store', {is_active: 1, pickup: 1, prep_minutes: 30})">+ متجر</button>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($stores as $s)
            <div class="card">
                <div class="flex items-start gap-4">
                    <img src="{{ Barcode::qrDataUri($s->url(), 200) }}" alt="QR {{ $s->name }}" class="h-20 w-20 shrink-0 rounded-lg bg-white p-1 sm:h-28 sm:w-28 sm:p-1.5">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1"><h3 class="text-lg font-bold leading-6">{{ $s->name }}</h3><span class="{{ $s->is_active ? 'badge badge-good' : 'badge' }} whitespace-nowrap">{{ $s->is_active ? 'يستقبل طلبات' : 'مغلق' }}</span></div>
                        <div class="text-sm text-slate-500">{{ $s->branch->name }} · التجهيز من {{ $s->location->name }} ({{ Location::TYPES[$s->location->type] ?? $s->location->type }})</div>
                        <a href="{{ $s->url() }}" target="_blank" class="block truncate text-sm underline" dir="ltr" style="text-align:right">{{ $s->url() }}</a>
                        <div class="flex flex-wrap gap-1 pt-1 text-xs">
                            @if ($s->pickup)<span class="badge">استلام</span>@endif
                            @if ($s->delivery && $s->zones->where('is_active', true)->isNotEmpty())<span class="badge">توصيل لـ {{ $s->zones->where('is_active', true)->count() }} مناطق · {{ collect([$s->zones->where('is_active', true)->min('fee'), $s->zones->where('is_active', true)->max('fee')])->map($f)->unique()->join('–') }}</span>
                            @elseif ($s->delivery)<span class="badge">توصيل {{ (float) $s->delivery_fee ? $f($s->delivery_fee) : 'مجاني' }}@if ($s->free_delivery_over !== null) · مجاني فوق {{ $f($s->free_delivery_over) }}@endif</span>@endif
                            @if ((float) $s->min_order)<span class="badge">أقل طلب {{ $f($s->min_order) }}</span>@endif
                            <span class="badge">{{ $s->prep_minutes }} دقيقة تجهيز</span>
                        </div>
                    </div>
                </div>
                @if ($s->delivery)
                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <div class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1"><h4 class="font-semibold">مناطق التوصيل</h4><span class="text-xs text-slate-500">{{ $s->zones->isEmpty() ? 'بدون مناطق: رسوم واحدة لكل العناوين' : 'العميل يختار منطقته، والرسوم حسبها' }}</span><button type="button" class="btn btn-ghost ms-auto !py-1 text-sm" onclick="openForm('dlg-zone', {is_active: 1}, '{{ route('online-stores.zones.store', $s) }}', 'POST')">+ منطقة</button></div>
                        @if ($s->zones->isNotEmpty())
                            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                                @foreach ($s->zones as $z)
                                    @php
                                        $zMin = $z->min_order !== null && (float) $z->min_order > (float) $s->min_order ? $f($z->min_order) : ((float) $s->min_order ? $f($s->min_order) : null);
                                        $zFree = $z->free_over !== null ? $f($z->free_over) : ($s->free_delivery_over !== null ? $f($s->free_delivery_over) : null);
                                    @endphp
                                    <li @class(['flex flex-wrap items-start gap-x-3 gap-y-1 py-2', 'opacity-50' => ! $z->is_active])>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-medium">{{ $z->name }}@unless ($z->is_active) <span class="badge">متوقفة</span>@endunless</div>
                                            @if ($z->areas)<div class="truncate text-xs text-slate-500" title="{{ $z->areas }}">{{ $z->areas }}</div>@endif
                                            <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-slate-500">
                                                <span>الرسوم <b class="tabular-nums text-slate-800 dark:text-slate-100">{{ (float) $z->fee ? $f($z->fee) : 'مجاني' }}</b></span>
                                                @if ($zMin)<span>أقل طلب <span class="tabular-nums">{{ $zMin }}</span></span>@endif
                                                @if ($zFree && (float) $z->fee)<span>مجاني فوق <span class="tabular-nums">{{ $zFree }}</span></span>@endif
                                                @if ($z->eta_minutes)<span>{{ $z->eta_minutes }} دقيقة</span>@endif
                                            </div>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-3 text-xs">
                                            <button type="button" class="underline" onclick="openForm('dlg-zone', {{ json_encode($z->only(['name', 'areas', 'eta_minutes', 'sort']) + ['fee' => (float) $z->fee, 'min_order' => $z->min_order, 'free_over' => $z->free_over, 'is_active' => $z->is_active]) }}, '{{ route('online-stores.zones.update', [$s, $z]) }}')">تعديل</button>
                                            <form method="POST" action="{{ route('online-stores.zones.destroy', [$s, $z]) }}" onsubmit="return confirm('حذف منطقة {{ $z->name }}؟')">@csrf @method('DELETE')<button class="text-rose-600 underline">حذف</button></form>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <span class="text-slate-500">{{ $s->orders_count }} طلب · {{ $s->open_count }} مفتوح</span>
                    <span class="ms-auto"></span>
                    <button type="button" class="btn btn-ghost !py-1" onclick="navigator.clipboard?.writeText('{{ $s->url() }}').then(() => this.textContent = 'تم النسخ ✓')">نسخ الرابط</button>
                    <a href="https://wa.me/?text={{ rawurlencode('اطلب من '.$s->name.' عبر الإنترنت واستلم من الفرع'.($s->delivery ? ' أو بالتوصيل' : '').': '.$s->url()) }}" target="_blank" class="btn btn-ghost !py-1">مشاركة واتساب</a>
                    <a href="{{ Barcode::qrDataUri($s->url(), 600) }}" download="qr-{{ $s->slug }}.svg" class="btn btn-ghost !py-1">تحميل QR</a>
                    <button type="button" class="btn btn-ghost !py-1" onclick="openForm('dlg-store', {{ json_encode($s->only(['name', 'slug', 'branch_id', 'location_id', 'tagline', 'notice', 'phone', 'prep_minutes']) + ['is_active' => $s->is_active, 'pickup' => $s->pickup, 'delivery' => $s->delivery, 'delivery_fee' => (float) $s->delivery_fee, 'free_delivery_over' => $s->free_delivery_over, 'min_order' => (float) $s->min_order]) }}, '{{ route('online-stores.update', $s) }}')">تعديل</button>
                </div>
            </div>
        @empty
            <div class="card text-center text-slate-500 lg:col-span-2">لا يوجد متجر بعد. أنشئ متجرًا لفرع واطبع رمز QR في المحل أو شاركه في واتساب وإنستقرام.</div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-store" label="متجر" :action="route('online-stores.store')" wide>
        <div><label class="label" for="st-name">اسم المتجر</label><input id="st-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="st-slug">الرابط</label><div class="flex items-center gap-1" dir="ltr"><span class="text-xs text-slate-500">{{ url('/s') }}/</span><input id="st-slug" name="slug" class="input" required minlength="3" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="riyadh"></div></div>
        <div><label class="label" for="st-branch">الفرع</label><select id="st-branch" name="branch_id" class="input" required data-on-open onchange="const f = this.form; [...f.location_id.options].forEach(o => o.hidden = o.value && o.dataset.branch !== this.value); if (f.location_id.selectedOptions[0]?.hidden) f.location_id.value = '';"><option value="">اختر</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label" for="st-loc">التجهيز من</label><select id="st-loc" name="location_id" class="input" required><option value="">اختر</option>@foreach ($branches as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $l->name }} ({{ Location::TYPES[$l->type] ?? $l->type }})</option>@endforeach @endforeach</select><div class="mt-1 text-xs text-slate-500">المعرض أو المستودع الذي يُعرض رصيده ويُحجز منه.</div></div>
        <div class="sm:col-span-2"><label class="label" for="st-tag">العبارة الترحيبية</label><input id="st-tag" name="tagline" class="input" maxlength="255" placeholder="مثال: كل احتياجات بيتك — استلم خلال 30 دقيقة"></div>
        <div class="sm:col-span-2"><label class="label" for="st-notice">رسالة أعلى المتجر</label><input id="st-notice" name="notice" class="input" maxlength="500" placeholder="ساعات العمل، مناطق التوصيل…"></div>
        <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> يستقبل طلبات</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="pickup" value="0"><input type="checkbox" name="pickup" value="1" checked> استلام من الفرع</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="delivery" value="0"><input type="checkbox" name="delivery" value="1"> توصيل</label>
        </div>
        <div><label class="label" for="st-fee">رسوم التوصيل</label><input id="st-fee" name="delivery_fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="st-free">توصيل مجاني فوق</label><input id="st-free" name="free_delivery_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="بدون"></div>
        <div><label class="label" for="st-min">أقل قيمة للطلب</label><input id="st-min" name="min_order" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="st-prep">مدة التجهيز (دقيقة)</label><input id="st-prep" name="prep_minutes" type="number" min="0" max="1440" class="input" dir="ltr"></div>
        <div><label class="label" for="st-phone">جوال التواصل</label><input id="st-phone" name="phone" class="input" dir="ltr" maxlength="20" placeholder="05xxxxxxxx"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">الأسعار والعروض الترويجية هي أسعار الفرع نفسها (شاملة الضريبة). رسوم التوصيل تدخل الفاتورة كخدمة «رسوم التوصيل».</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-zone" label="منطقة توصيل" :action="'#'">
        <div class="sm:col-span-2"><label class="label" for="z-name">اسم المنطقة</label><input id="z-name" name="name" class="input" required maxlength="120" placeholder="مثال: شمال الرياض"></div>
        <div class="sm:col-span-2"><label class="label" for="z-areas">الأحياء</label><input id="z-areas" name="areas" class="input" maxlength="500" placeholder="الملقا، الياسمين، النرجس، حطين"><div class="mt-1 text-xs text-slate-500">تظهر للعميل تحت المنطقة ليعرف منطقته.</div></div>
        <div><label class="label" for="z-fee">رسوم التوصيل</label><input id="z-fee" name="fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0 = مجاني"></div>
        <div><label class="label" for="z-eta">مدة التوصيل (دقيقة)</label><input id="z-eta" name="eta_minutes" type="number" min="0" max="1440" class="input" dir="ltr" placeholder="بعد التجهيز"></div>
        <div><label class="label" for="z-min">أقل قيمة للطلب</label><input id="z-min" name="min_order" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="حد المتجر"></div>
        <div><label class="label" for="z-free">توصيل مجاني فوق</label><input id="z-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="حد المتجر"></div>
        <div><label class="label" for="z-sort">الترتيب</label><input id="z-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="تلقائي"></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> التوصيل متاح لها</label>
        <p class="text-xs text-slate-500 sm:col-span-2">الحقل الفارغ يأخذ شرط المتجر العام. لا يقل أقل طلب للمنطقة عن حد المتجر.</p>
    </x-form-dialog>
</x-layouts.app>
