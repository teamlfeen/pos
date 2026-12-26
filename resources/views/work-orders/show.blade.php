{{-- أمر شغل: البيانات، وتقرير الفني، والقطع والأجور، والصور، والحالة، وطلب الفاتورة، وإبلاغ العميل --}}
@php
    $st = \App\Models\WorkOrder::STATUSES;
    $steps = \App\Models\WorkOrder::stepsFor($order->kind);
    $cur = array_search($order->status, $steps, true);
    $req = $order->invoiceRequest;
    $invoice = $req?->invoice;
    $locked = $req && in_array($req->status, ['pending', 'accepted'], true);
    $phone = $order->phone();
    $wa = $phone ? '966'.ltrim(preg_replace('/\D/', '', $phone), '0') : null;
    $tz = config('app.display_timezone');
    $btnLabel = ['in_progress' => __('بدء العمل'), 'ready' => __('جاهز للتسليم'), 'delivered' => __('تسليم للعميل'), 'new' => __('إرجاع إلى جديد'), 'cancelled' => __('إلغاء الأمر')]
        + ($order->isHome() ? ['confirmed' => __('تأكيد الموعد'), 'on_way' => __('الفني في الطريق'), 'delivered' => __('إنجاز العمل')] : []);
@endphp
<x-layouts.app :title="__('أمر شغل :number', ['number' => $order->number])">
    <x-slot:actions>
        <a href="{{ route('work-orders.print', $order) }}" target="_blank" class="btn btn-ghost">{{ __('إيصال الاستلام') }}</a>
        @if ($order->isTailoring())<a href="{{ route('work-orders.tailor', $order) }}" target="_blank" class="btn btn-ghost">{{ __('بطاقة الخياط') }}</a>@endif
        <a href="{{ route('work-orders.label', $order) }}" target="_blank" class="btn btn-ghost">{{ __('ملصق باركود') }}</a>
        <a href="{{ route('work-orders.approval', $order) }}" target="_blank" class="btn btn-ghost">{{ __('ورقة الموافقة') }}</a>
        @if (in_array($order->status, ['ready', 'delivered'], true))<a href="{{ route('work-orders.report', $order) }}" target="_blank" class="btn btn-ghost">{{ __('تقرير التسليم') }}</a>@endif
        @if ($wa)
            <a class="btn btn-ghost" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode($order->status === 'ready'
                ? __('السلام عليكم :name، :item جاهز للاستلام من :store (أمر الشغل :number).', ['name' => $order->customerLabel(), 'item' => $order->item, 'store' => auth()->user()->establishment->displayBrand(), 'number' => $order->number])
                : __('السلام عليكم :name، استلمنا :item في :store برقم أمر الشغل :number، وسنبلغك عند الانتهاء.', ['name' => $order->customerLabel(), 'item' => $order->item, 'store' => auth()->user()->establishment->displayBrand(), 'number' => $order->number])) }}">{{ __('واتساب العميل') }}</a>
        @endif
    </x-slot:actions>

    {{-- رأس الأمر: الرقم والحالة، والعميل والمركبة، والفني والموعد، ثم المراحل --}}
    <div class="card mb-4 !p-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span @class(['badge', 'badge-good' => in_array($order->status, ['ready', 'delivered'], true), 'badge-warn' => in_array($order->status, ['in_progress', 'on_way'], true), 'badge-bad' => $order->status === 'cancelled'])>{{ \App\Models\WorkOrder::statusLabel($order->status, $order->kind) }}</span>
                    @if ($order->queue_no)<span class="badge">{{ __('الدور :n', ['n' => $order->queue_no]) }}</span>@endif
                    @if ($order->approved_at)<span class="badge badge-good">✓ {{ __('موافقة العميل') }}</span>@endif</div>
                <div class="mt-1 text-sm text-slate-500">{{ __($order->user ? 'استلمه :user في :date · :branch' : 'طلبه العميل من المتجر في :date · :branch', ['user' => $order->user?->name, 'date' => $order->created_at->timezone($tz)->format('Y-m-d H:i'), 'branch' => $order->branch->name]) }}@if ($order->location) · {{ $order->location->name }}@endif</div>
            </div>
            <div class="text-end">
                <div class="text-xs text-slate-500">{{ __('إجمالي الأمر') }}</div>
                <div class="text-2xl font-bold tabular-nums">{{ number_format($cost['total'], 2) }} <x-sar class="text-[0.6em] opacity-70" /></div>
            </div>
        </div>
        <dl class="grid gap-x-6 gap-y-4 px-5 py-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('العميل') }}</dt><dd class="font-semibold">@if ($order->party)<a class="hover:underline" href="{{ route('parties.show', $order->party) }}">{{ $order->party->name }}</a>@else{{ $order->customerLabel() }}@endif</dd>@if ($phone)<dd class="text-sm text-slate-500" dir="ltr">{{ $phone }}</dd>@endif</div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __(\App\Models\WorkOrder::KINDS[$order->kind] ?? 'عام') }}</dt><dd class="font-semibold">{{ $order->item }}</dd>@if ($order->identifier)<dd class="text-sm text-slate-500" dir="auto">{{ $order->identifierLabel() }}: {{ $order->identifier }}</dd>@endif</div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ $order->isTailoring() ? __('الخياط') : __('الفني') }}</dt><dd class="font-semibold">{{ $order->technician?->name ?? '—' }}</dd></div>
            @if ($order->isHome())
                <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('موعد الزيارة') }}</dt><dd class="font-semibold tabular-nums">{{ $order->scheduled_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</dd></div>
            @else
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('موعد التسليم المتوقع') }}</dt><dd class="font-semibold tabular-nums">{{ $order->promised_on?->format('Y-m-d') ?? '—' }}</dd></div>
            @endif
            {{-- الزيارة المنزلية (TAS-3953): العنوان والموقع والمنطقة، وأمر الضمان المرتبط --}}
            @if ($home = $order->intake['home'] ?? null)
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500">{{ __('عنوان الزيارة') }}@if ($home['zone'] ?? null) · {{ $home['zone'] }}@endif</dt>
                    <dd>{{ collect($home['address'] ?? [])->only(['city', 'district', 'street', 'building'])->filter()->join('، ') ?: '—' }}</dd>
                    @if ($home['address']['notes'] ?? null)<dd class="text-sm text-slate-500">{{ $home['address']['notes'] }}</dd>@endif
                    @if (($home['lat'] ?? null) && ($home['lng'] ?? null))<dd><a class="text-sm underline" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ $home['lat'] }},{{ $home['lng'] }}">{{ __('فتح الموقع في الخريطة') }} ↗</a></dd>@endif
                </div>
            @endif
            @if ($order->warrantyOf)
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500">{{ __('ضمان على') }}</dt><dd><a class="font-semibold underline" href="{{ route('work-orders.show', $order->warrantyOf) }}" dir="ltr">{{ $order->warrantyOf->number }}</a></dd></div>
            @endif
            <div class="sm:col-span-2 lg:col-span-4"><dt class="text-xs text-slate-500">{{ __('طلب العميل كما وصفه') }}</dt><dd class="whitespace-pre-line">{{ $order->problem }}</dd></div>
        </dl>
        <div class="border-t border-slate-200 px-5 py-4 dark:border-slate-800">
        @if ($order->status === 'cancelled')
            <div class="flex items-center gap-2 text-rose-600"><span class="badge badge-bad">{{ __('ملغي') }}</span> {{ __('أُلغي هذا الأمر.') }}</div>
        @else
            <ol @class(['grid gap-2 text-center text-xs sm:text-sm', 'grid-cols-5' => count($steps) === 5, 'grid-cols-4' => count($steps) !== 5])>
                @foreach ($steps as $i => $s)
                    <li class="flex flex-col items-center gap-1.5">
                        <span @class(['grid size-8 place-items-center rounded-full border-2 font-bold tabular-nums', 'border-brand-600 bg-brand-600 text-on-brand' => $i <= $cur, 'border-slate-300 text-slate-400 dark:border-slate-600' => $i > $cur])>{{ $i < $cur ? '✓' : $i + 1 }}</span>
                        <span @class(['font-semibold' => $i === $cur, 'text-slate-500' => $i !== $cur])>{{ \App\Models\WorkOrder::statusLabel($s, $order->kind) }}</span>
                        @if ($s === 'in_progress' && $order->started_at)<span class="text-[11px] text-slate-400">{{ $order->started_at->timezone($tz)->format('m-d H:i') }}</span>@endif
                        @if ($s === 'ready' && $order->ready_at)<span class="text-[11px] text-slate-400">{{ $order->ready_at->timezone($tz)->format('m-d H:i') }}</span>@endif
                        @if ($s === 'delivered' && $order->delivered_at)<span class="text-[11px] text-slate-400">{{ $order->delivered_at->timezone($tz)->format('m-d H:i') }}</span>@endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if (\App\Models\WorkOrder::nextFor($order->kind, $order->status))
            <div class="mt-4 flex flex-wrap justify-center gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @foreach (\App\Models\WorkOrder::nextFor($order->kind, $order->status) as $n)
                    <form method="POST" action="{{ route('work-orders.status', $order) }}" @if ($n === 'cancelled') onsubmit="return confirm('{{ __('إلغاء أمر الشغل؟') }}')" @endif>
                        @csrf <input type="hidden" name="status" value="{{ $n }}">
                        <button @class(['btn', 'btn-primary' => in_array($n, ['in_progress', 'ready', 'delivered', 'confirmed', 'on_way'], true) && ! ($order->isHome() && array_search($n, $steps, true) < $cur), 'btn-ghost' => ! in_array($n, ['in_progress', 'ready', 'delivered', 'confirmed', 'on_way'], true) || ($order->isHome() && array_search($n, $steps, true) < $cur), '!text-rose-600' => $n === 'cancelled'])>{{ $order->status === 'ready' && $n === 'in_progress' ? __('إرجاع إلى قيد العمل') : $btnLabel[$n] }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        @if ($order->isHome() && $order->status === 'delivered' && ($until = $order->warrantyUntil()))
            {{-- طلب ضمان مجاني خلال مدة ضمان الخدمات (TAS-3953) --}}
            <form method="POST" action="{{ route('work-orders.home.warranty', $order) }}" class="mt-4 flex flex-wrap items-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @csrf
                <div class="min-w-0 flex-1"><label class="label" for="wProblem">{{ __('الضمان ساري حتى :date — وصف المشكلة', ['date' => $until]) }}</label><input id="wProblem" name="problem" class="input" required minlength="3" maxlength="2000"></div>
                <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('فتح أمر ضمان') }}</button>
            </form>
            @error('problem')<p class="mt-2 text-center text-sm text-rose-600">{{ $message }}</p>@enderror
        @endif
        @error('status')<p class="mt-2 text-center text-sm text-rose-600">{{ $message }}</p>@enderror
        @error('report')<p class="mt-2 text-center text-sm text-rose-600">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-4">
            @if ($order->isTailoring())
                @include('work-orders._tailor-summary')
            @endif

            {{-- بنود الأمر كما ستصدر في الفاتورة: القطع والأعمال بالكمية والسعر والضريبة --}}
            <div class="card !p-0 overflow-hidden" id="lines">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4">
                    <div><div class="font-bold">{{ __('بنود أمر الشغل') }}</div><div class="text-xs text-slate-500">{{ __('تُرحَّل كلها إلى الفاتورة تحت أمر الشغل سطرًا رئيسيًا بقيمته.') }}</div></div>
                    @unless ($locked)<button type="button" class="btn btn-ghost" onclick="woEdit(true)">{{ $order->items ? __('تعديل البنود') : '+ '.__('قطعة أو خدمة') }}</button>@endunless
                </div>
                @if ($cost['lines'])
                <div class="overflow-x-auto">
                <table class="table" data-cols="off">
                    <thead><tr><th>{{ __('البند') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('السعر') }}</th><th>{{ __('الخصم') }}</th>@if ($cost['vat'] > 0)<th>{{ __('الضريبة') }}</th>@endif<th class="text-end">{{ __('الإجمالي') }}</th></tr></thead>
                    <tbody>
                    @foreach ($cost['lines'] as $l)
                        <tr>
                            <td class="min-w-52"><span @class(['badge !px-1.5 !py-0 text-[11px]', 'badge-warn' => ! $l['part']])>{{ $l['part'] ? __('قطعة') : __('عمل') }}</span> <span class="font-medium">{{ $l['name'] }}</span>
                                @if ($l['added'])<span class="ms-1 text-[11px] text-amber-700 dark:text-amber-400">{{ __('أُضيف أثناء العمل') }}</span>@endif
                                @if ($l['sku'])<div class="text-xs text-slate-500" dir="ltr">{{ $l['sku'] }}</div>@endif</td>
                            <td class="tabular-nums whitespace-nowrap">{{ rtrim(rtrim(number_format($l['quantity'], 3, '.', ''), '0'), '.') }} <span class="text-xs text-slate-500">{{ $l['unit'] }}</span></td>
                            <td class="tabular-nums">{{ number_format($l['price'], 2) }}</td>
                            <td class="tabular-nums">{{ $l['discount'] > 0 ? number_format($l['discount'], 2) : '—' }}</td>
                            @if ($cost['vat'] > 0)<td class="tabular-nums">{{ number_format($l['vat'], 2) }} <span class="text-[11px] text-slate-400">{{ $l['vat_rate'] + 0 }}%</span></td>@endif
                            <td class="text-end font-semibold tabular-nums">{{ number_format($l['total'], 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot class="text-sm">
                        <tr><td colspan="{{ $cost['vat'] > 0 ? 5 : 4 }}" class="text-slate-500">{{ __('الإجمالي قبل الضريبة') }}</td><td class="text-end tabular-nums">{{ number_format($cost['net'], 2) }}</td></tr>
                        @if ($cost['vat'] > 0)<tr><td colspan="5" class="text-slate-500">{{ __('ضريبة القيمة المضافة') }}</td><td class="text-end tabular-nums">{{ number_format($cost['vat'], 2) }}</td></tr>@endif
                        <tr class="font-bold"><td colspan="{{ $cost['vat'] > 0 ? 5 : 4 }}">{{ __('الإجمالي') }}</td><td class="text-end tabular-nums">{{ number_format($cost['total'], 2) }} <x-sar class="text-[0.85em] opacity-70" /></td></tr>
                    </tfoot>
                </table>
                </div>
                @else
                    <p class="px-5 pb-5 text-sm text-slate-500">{{ __('لا بنود بعد. أضف الأعمال (أصناف من نوع «خدمة») وقطع الغيار، وكل ما يُضاف أثناء العمل.') }}</p>
                @endif
                @if ($locked)<p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ __('أُرسل طلب الفاتورة — ألغِه من «طلبات الفواتير» قبل تعديل البنود.') }}</p>@endif
            </div>

            {{-- بيانات الاستلام: حسب النوع، ورسمة المركبة للسيارات --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3" id="intake">
                @csrf @method('PUT') <input type="hidden" name="intake_form" value="1">
                <div class="font-bold">{{ $order->isTailoring() ? __('المقاس والتفصيل') : __('بيانات الاستلام') }}</div>
                <div class="grid gap-3 sm:grid-cols-2" data-intake data-kind="{{ $order->kind }}">
                    @include('work-orders._intake', ['p' => 'in', 'in' => $order->intake ?? [], 'templates' => $templates, 'party' => $order->party])
                </div>
                @if (in_array($order->kind, ['vehicle', 'device'], true))
                    <div><div class="label">{{ $order->kind === 'vehicle' ? __('رسمة المركبة') : __('رسمة الجهاز') }}</div>@include('work-orders._car', ['kind' => $order->kind, 'damage' => $order->intake['damage'] ?? [], 'editable' => $order->isOpen()])</div>
                    @if (! empty($order->intake['checks']))
                        <div><div class="label">{{ __('قائمة الفحص') }}</div>@include('work-orders._checks', ['checks' => $order->intake['checks'], 'kind' => $order->kind])</div>
                    @endif
                @endif
                @if ($order->isOpen())<div class="flex justify-end"><button class="btn btn-primary">{{ $order->isTailoring() ? __('حفظ المقاس والتفصيل') : __('حفظ بيانات الاستلام') }}</button></div>@endif
            </form>

            {{-- بنود العمل: لكل بند نوع وشرح --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3" id="tasks" @if ($order->isTailoring() && ! $order->tasks) hidden @endif>
                @csrf @method('PUT') <input type="hidden" name="task_rows" value="1">
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('بنود العمل') }}</div><span class="text-xs text-slate-500">{{ __('فحص، أو إصلاح، أو تركيب، أو صيانة دورية، ولكل بند شرحه.') }}</span></div>
                @error('tasks')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div id="woTasks" class="space-y-2"></div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn btn-ghost" onclick="woTask()">+ {{ __('بند') }}</button>
                    <button class="btn btn-primary">{{ __('حفظ البنود') }}</button>
                </div>
            </form>

            {{-- تقرير الفني --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3">
                @csrf @method('PUT')
                <div class="font-bold">{{ $order->isTailoring() ? __('الخياط والموعد') : __('تقرير الفني') }}</div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="wo-tech">{{ $order->isTailoring() ? __('الخياط') : __('الفني') }}</label><select id="wo-tech" name="technician_id" class="input"><option value="">—</option>@foreach ($technicians as $t)<option value="{{ $t->id }}" @selected($order->technician_id === $t->id)>{{ $t->name }}</option>@endforeach</select></div>
                    <div><label class="label" for="wo-date">{{ __('موعد التسليم المتوقع') }}</label><input id="wo-date" name="promised_on" type="date" class="input" value="{{ $order->promised_on?->format('Y-m-d') }}"></div>
                    <div><label class="label" for="wo-est">{{ __('قيمة أمر الشغل') }}</label><input id="wo-est" name="estimate" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="{{ $order->estimate }}">
                        <p class="mt-1 text-xs text-slate-500">{{ __('بلا بنود أعمال تُرحَّل إلى الفاتورة «أجرة العمل» والقطع فوقها، ومع بنود الأعمال تبقى تقديرًا للمقارنة.') }}</p></div>
                </div>
                <div><label class="label" for="wo-report">{{ $order->isTailoring() ? __('ما تم (القص، والبروفة، والتعديلات)') : __('الفحص وما تم إصلاحه') }}</label><textarea id="wo-report" name="report" rows="4" class="input" maxlength="5000" placeholder="{{ __('السبب، والقطع المستبدلة، والاختبار بعد الإصلاح…') }}">{{ old('report', $order->report) }}</textarea></div>
                <div><label class="label" for="wo-notes">{{ __('ملاحظات') }}</label><textarea id="wo-notes" name="notes" rows="2" class="input" maxlength="2000">{{ old('notes', $order->notes) }}</textarea></div>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>

            {{-- القطع والأجور --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3" id="woEditForm" @if ($locked || ($order->items && ! $errors->has('items'))) hidden @endif>
                @csrf @method('PUT') <input type="hidden" name="lines" value="1">
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('تعديل البنود') }}</div><span class="text-xs text-slate-500">{{ __('الأجرة صنف من نوع «خدمة»، والسعر الفارغ يعني سعر الصنف.') }}</span></div>
                @error('items')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div class="grid grid-cols-[minmax(0,1fr)_5.5rem_4.5rem_5.5rem_5rem_1.5rem] gap-2 text-xs text-slate-500 max-sm:hidden"><span>{{ __('الصنف أو الخدمة') }}</span><span>{{ __('الوحدة') }}</span><span>{{ __('الكمية') }}</span><span>{{ __('السعر') }}</span><span class="text-end">{{ __('الإجمالي') }}</span><span></span></div>
                <div id="woItems" class="space-y-2"></div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    @unless ($locked)<button type="button" class="btn btn-ghost" onclick="woEditor.add()">+ {{ __('قطعة أو خدمة') }}</button>@endunless
                    <div class="text-sm">{{ __('الإجمالي') }} <span id="woTotal" class="font-bold tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></div>
                </div>
                @unless ($locked)<div class="flex justify-end gap-2">@if ($order->items)<button type="button" class="btn btn-ghost" onclick="woEdit(false)">{{ __('إلغاء') }}</button>@endif<button class="btn btn-primary">{{ __('حفظ البنود') }}</button></div>@endunless
            </form>

            {{-- الصور --}}
            <div class="card space-y-3" id="photos">
                @if ($order->isOpen() && $order->photos->count() < \App\Services\WorkOrderService::MAX_PHOTOS)
                    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        @if ($order->uploadOpen())
                            <img src="{{ \App\Support\Barcode::qrDataUri(\App\Support\StoreDomain::route('work-orders.upload', $order->upload_token), 160) }}" alt="{{ __('رمز رفع الصور') }}" class="size-28 rounded-lg bg-white p-1">
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="font-semibold">{{ __('ارفع من الهاتف') }}</div>
                                <p class="text-slate-500">{{ __('امسح الرمز بكاميرا الهاتف، وصوّر، وارفع. تظهر الصور هنا بعد تحديث الصفحة. الرابط صالح حتى :time.', ['time' => $order->upload_expires_at->timezone($tz)->format('H:i')]) }}</p>
                                <button type="button" class="mt-1 text-xs text-slate-500 underline" onclick="navigator.clipboard?.writeText(@js(\App\Support\StoreDomain::route('work-orders.upload', $order->upload_token))); this.textContent = @js(__('نُسخ الرابط'))">{{ __('نسخ الرابط') }}</button>
                            </div>
                        @else
                            <div class="min-w-0 flex-1 text-sm"><div class="font-semibold">{{ __('ارفع من الهاتف') }}</div><p class="text-slate-500">{{ __('رمز QR يمسحه الهاتف ليرفع الصور مباشرة إلى هذا الأمر بلا دخول (صالح ساعتين).') }}</p></div>
                        @endif
                        <form method="POST" action="{{ route('work-orders.upload-link', $order) }}">@csrf<button class="btn btn-ghost">{{ $order->uploadOpen() ? __('رمز جديد') : __('إظهار الرمز') }}</button></form>
                    </div>
                @endif
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('الصور') }} <span class="text-sm font-normal text-slate-500 tabular-nums">{{ $order->photos->count() }}/{{ \App\Services\WorkOrderService::MAX_PHOTOS }}</span></div></div>
                @if ($order->photos->count() < \App\Services\WorkOrderService::MAX_PHOTOS)
                    <form method="POST" action="{{ route('work-orders.photos.store', $order) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="min-w-0 flex-1 basis-52"><label class="label" for="wo-ph">{{ __('صور قبل أو بعد الإصلاح') }}</label><input id="wo-ph" name="photos[]" type="file" accept="image/*" capture="environment" multiple required class="input !py-1.5 text-sm"></div>
                        <div class="basis-36"><label class="label" for="wo-stage">{{ __('المرحلة') }}</label><select id="wo-stage" name="stage" class="input">@foreach (\App\Models\WorkOrder::PHOTO_STAGES as $k => $l)<option value="{{ $k }}" @selected($k === match ($order->status) { 'new' => 'intake', 'ready' => 'delivery', default => 'work' })>{{ __($l) }}</option>@endforeach</select></div>
                        <div class="min-w-0 flex-1 basis-40"><label class="label" for="wo-cap">{{ __('وصف') }}</label><input id="wo-cap" name="caption" class="input" maxlength="120" placeholder="{{ __('قبل الإصلاح، القطعة التالفة…') }}"></div>
                        <button class="btn btn-primary">{{ __('رفع') }}</button>
                    </form>
                    @error('photos')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror @error('photos.*')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror @error('photo')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                @endif
                @foreach ($order->photos->groupBy('stage')->sortBy(fn ($g, $k) => array_search($k, array_keys(\App\Models\WorkOrder::PHOTO_STAGES))) as $stage => $group)
                    <div class="text-sm font-semibold text-slate-600 dark:text-slate-300">{{ __(\App\Models\WorkOrder::PHOTO_STAGES[$stage] ?? $stage) }} <span class="font-normal text-slate-400 tabular-nums">{{ $group->count() }}</span></div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($group as $ph)
                            <figure class="group relative overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                                <a href="{{ route('work-orders.photos.show', [$order, $ph]) }}" target="_blank" data-preview="image" data-preview-group="wo-photos" data-preview-title="{{ __(\App\Models\WorkOrder::PHOTO_STAGES[$ph->stage] ?? $ph->stage) }}{{ $ph->caption ? ' · '.$ph->caption : '' }}" data-preview-name="{{ $order->number }}-{{ $loop->parent->iteration }}-{{ $loop->iteration }}.webp"><img src="{{ route('work-orders.photos.show', [$order, $ph]) }}" alt="{{ $ph->caption ?? __('صورة') }}" class="aspect-square w-full object-cover" loading="lazy"></a>
                                <figcaption class="px-2 py-1.5 text-xs"><span class="block truncate">{{ $ph->caption ?? '—' }}</span><span class="text-slate-500">{{ $ph->user->name }} · {{ $ph->created_at->timezone($tz)->format('m-d H:i') }}</span></figcaption>
                                <form method="POST" action="{{ route('work-orders.photos.destroy', [$order, $ph]) }}" class="absolute end-1.5 top-1.5" onsubmit="return confirm('{{ __('حذف الصورة؟') }}')">@csrf @method('DELETE')<button class="grid size-7 place-items-center rounded-full bg-black/60 text-xs text-white opacity-80 hover:opacity-100" aria-label="{{ __('حذف الصورة') }}">✕</button></form>
                            </figure>
                        @endforeach
                    </div>
                @endforeach
                @if ($order->photos->isEmpty())
                    <p class="py-4 text-center text-sm text-slate-500">{{ __('لا توجد صور بعد. صوّر عند الاستلام، وأثناء العمل، وقبل التسليم.') }}</p>
                @endif
            </div>
        </div>

        {{-- الفاتورة والموافقة --}}
        <aside class="space-y-4">
            <div class="card space-y-3">
                <div class="font-bold">{{ __('الملخص المالي') }}</div>
                @php
                    $actual = $invoice ? (float) $invoice->total : $cost['total'];
                    $paid = $invoice ? (float) $invoice->paid : 0.0;
                    $fee = collect($cost['lines'])->contains('fee', true);
                    $diff = $order->estimate !== null && ! $fee ? $actual - (float) $order->estimate : null;
                @endphp
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('الأعمال') }}</dt><dd class="tabular-nums">{{ number_format($cost['services'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('قطع الغيار') }}</dt><dd class="tabular-nums">{{ number_format($cost['parts'], 2) }}</dd></div>
                    @if ($cost['vat'] > 0)<div class="flex justify-between"><dt class="text-slate-500">{{ __('منها الضريبة') }}</dt><dd class="tabular-nums">{{ number_format($cost['vat'], 2) }}</dd></div>@endif
                    <div class="flex justify-between border-t border-slate-200 pt-1.5 font-bold dark:border-slate-800"><dt>{{ __('الفعلي') }}</dt><dd class="tabular-nums">{{ number_format($actual, 2) }} <x-sar class="text-[0.85em] opacity-70" /></dd></div>
                    @if ($diff !== null)
                        <div class="flex justify-between"><dt class="text-slate-500">{{ __('التقديري') }}</dt><dd class="tabular-nums">{{ number_format((float) $order->estimate, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">{{ __('الفرق عن التقدير') }}</dt><dd @class(['tabular-nums', 'text-rose-600' => $diff > 0.004, 'text-emerald-600' => $diff < -0.004]) dir="ltr">{{ ($diff > 0.004 ? '+' : '').number_format($diff, 2) }}</dd></div>
                    @endif
                    <div class="flex justify-between border-t border-slate-200 pt-1.5 dark:border-slate-800"><dt class="text-slate-500">{{ __('المدفوع') }}</dt><dd class="tabular-nums">{{ number_format($paid, 2) }}</dd></div>
                    <div class="flex justify-between font-semibold"><dt>{{ __('المتبقي') }}</dt><dd @class(['tabular-nums', 'text-rose-600' => $actual - $paid > 0.004])>{{ number_format(max(0, $actual - $paid), 2) }} <x-sar class="text-[0.85em] opacity-70" /></dd></div>
                </dl>
                <div class="border-t border-slate-200 pt-3 font-bold dark:border-slate-800">{{ __('الفاتورة') }}</div>
                @if ($invoice)
                    <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        {{ __('صدرت الفاتورة') }} <a class="font-bold underline" dir="ltr" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a> · <span class="tabular-nums">{{ number_format((float) $invoice->total, 2) }}</span> <x-sar class="text-[0.85em]" />
                    </div>
                @elseif ($req && $req->status === 'pending')
                    <div class="rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-600">{{ __('طلب الفاتورة :number بانتظار التحصيل في الصندوق.', ['number' => $req->number]) }}</div>
                @else
                    @if ($req)<div class="text-sm text-rose-600">{{ __('طلب الفاتورة السابق :status.', ['status' => __(\App\Models\InvoiceRequest::STATUSES[$req->status] ?? $req->status)]) }}</div>@endif
                    <p class="text-sm text-slate-500">{{ __('بعد إضافة القطع والأجور أرسل طلب الفاتورة إلى الصندوق، ويحصّل الكاشير ويصدر الفاتورة.') }}</p>
                    @if ($order->items && $order->isOpen())
                        <form method="POST" action="{{ route('work-orders.invoice', $order) }}" class="space-y-2">
                            @csrf
                            <select name="cash_register_id" class="input" aria-label="{{ __('الصندوق') }}">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}{{ $r->openSession ? '' : ' ('.__('مغلق').')' }}</option>@endforeach</select>
                            <button class="btn btn-primary w-full">{{ __('إرسال طلب الفاتورة') }}</button>
                        </form>
                    @endif
                @endif
            </div>
            <div class="card space-y-3">
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('موافقة العميل') }}</div><a href="{{ route('work-orders.approval', $order) }}" target="_blank" class="text-sm text-slate-500 hover:underline">{{ __('طباعة الورقة') }}</a></div>
                @if ($order->approved_at)
                    <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        {{ __('وقّع :name في :date', ['name' => $order->approved_name, 'date' => $order->approved_at->timezone($tz)->format('Y-m-d H:i')]) }}
                    </div>
                    @if ($order->reportUrl())<a href="{{ $order->reportUrl() }}" target="_blank" class="text-sm hover:underline">{{ __('تقرير الفحص المرسل للعميل') }}</a>@endif
                    <form method="POST" action="{{ route('work-orders.approve', $order) }}" onsubmit="return confirm('{{ __('إلغاء تسجيل الموافقة؟') }}')">@csrf<input type="hidden" name="undo" value="1"><button class="text-xs text-slate-500 hover:text-rose-600">{{ __('إلغاء التسجيل') }}</button></form>
                @else
                    <p class="text-sm text-slate-500">{{ __('اختياري: اطبع الورقة بالبنود وشروط المركز ليوقّعها العميل، ثم سجّل اسمه هنا.') }}</p>
                    <form method="POST" action="{{ route('work-orders.approve', $order) }}" class="flex gap-2">
                        @csrf
                        <input name="name" class="input min-w-0 flex-1" maxlength="120" value="{{ old('name', $order->customerLabel()) }}" aria-label="{{ __('اسم من وقّع') }}" required>
                        <button class="btn btn-primary shrink-0">{{ __('وقّع') }}</button>
                    </form>
                    @error('name')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                @endif
            </div>
            <div class="card space-y-3">
                <div class="font-bold">{{ __('السجل الزمني') }}</div>
                <ol class="relative space-y-3 border-s border-slate-200 ps-4 dark:border-slate-700">
                    @foreach ($order->timeline() as $ev)
                        <li class="relative"><span class="absolute -start-[1.3rem] top-1.5 size-2.5 rounded-full bg-slate-400 ring-4 ring-white dark:bg-slate-500 dark:ring-slate-900"></span>
                            <div class="text-sm">{{ $ev['text'] }}</div>
                            <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $ev['at']->timezone($tz)->format('Y-m-d H:i') }}</bdi>@if ($ev['by']) · {{ $ev['by'] }}@endif</div></li>
                    @endforeach
                </ol>
            </div>
        </aside>
    </div>

    @if ($depositOn)
        @include('work-orders._deposit')
    @endif
    @include('work-orders._js')
    <script>
        const esc = (t) => String(t ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const woEditor = woLines(document.getElementById('woItems'), @json($order->items ?? []), {products: @json($products), canPrice: @json($canPrice), locked: @json($locked), total: document.getElementById('woTotal')});
        (() => { const f = document.querySelector('[data-intake]'); woKind(f, f.dataset.kind); woCar(document.querySelector('#intake [data-car]')); woTailor(f.querySelector('[data-tailor]'));
            @unless ($order->isOpen()) document.querySelectorAll('#intake input, #intake textarea, #intake select').forEach((el) => (el.disabled = true)); @endunless })();
        const woTypes = @json(collect(\App\Models\WorkOrder::TASK_TYPES)->map(fn ($l) => __($l))), woTaskRows = @json($order->tasks ?? []);
        let woT = 0;
        function woEdit(on) { const f = document.getElementById('woEditForm'); f.hidden = !on; if (on) { if (!document.querySelector('#woItems [data-line]')) woEditor.add(); f.scrollIntoView({behavior: 'smooth', block: 'start'}); } }
        function woTask(t = null) {
            const i = woT++, row = document.createElement('div');
            row.className = 'grid grid-cols-[7rem_minmax(0,1fr)_2rem] items-start gap-2';
            row.innerHTML = `<select name="tasks[${i}][type]" class="input" aria-label="${__('النوع')}">${Object.entries(woTypes).map(([k, l]) => `<option value="${k}" ${t?.type === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <textarea name="tasks[${i}][text]" rows="1" maxlength="500" class="input" placeholder="${__('الشرح')}" aria-label="${__('الشرح')}">${esc(t?.text ?? '')}</textarea>
                <button type="button" class="mt-2 text-slate-400 hover:text-rose-600" aria-label="${__('حذف')}" onclick="this.parentElement.remove()">✕</button>`;
            document.getElementById('woTasks').append(row);
        }
        woTaskRows.forEach((t) => woTask(t));
        if (!woTaskRows.length) woTask();
        if (!@json($order->items ?? []).length && !@json($locked)) woEditor.add();
    </script>
</x-layouts.app>
