{{-- إعداد حجز المواعيد (TAS-2981): الخدمات (المدة والسعر والدفع المسبق)، ومقدموها بتقويم كل منهم وإجازاته، وسياسة الحجز والإلغاء والموعد عن بعد --}}
@php
    $tz = config('app.display_timezone');
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $provValues = fn ($p) => collect(['branch_id' => $p->branch_id, 'name' => $p->name, 'name_en' => $p->name_en, 'title' => $p->title, 'title_en' => $p->title_en, 'phone' => $p->phone,
        'user_id' => $p->user_id, 'gap' => $p->gap, 'capacity' => $p->capacity, 'modes' => $p->modes, 'meeting_link' => $p->meeting_link, 'is_active' => $p->is_active ? 1 : 0,
        'services' => $p->services->pluck('id')])->merge(collect(range(0, 6))->flatMap(fn ($d) => collect([0, 1])->flatMap(fn ($i) => [
            "hours[$d][$i][0]" => $p->periods($d)[$i][0] ?? '', "hours[$d][$i][1]" => $p->periods($d)[$i][1] ?? '']))->all());
    $newProvider = ['gap' => 0, 'capacity' => 1, 'modes' => 'both', 'is_active' => 1, 'branch_id' => $branches->first()?->id]
        + collect([0, 1, 2, 3, 4, 6])->flatMap(fn ($d) => ["hours[$d][0][0]" => '09:00', "hours[$d][0][1]" => '17:00'])->all();
@endphp
<x-layouts.app :title="__('إعداد حجز المواعيد')">
    <x-slot:actions>
        <a href="{{ route('appointments.index') }}" class="btn btn-ghost">{{ __('التقويم') }}</a>
        @if ($tab === 'services')<button type="button" class="btn btn-primary" onclick='openForm("dlg-service", {duration: 30, modes: "in_person", prepay: "none", is_active: 1, price: 0})'>+ {{ __('خدمة') }}</button>@endif
        @if ($tab === 'providers')<button type="button" class="btn btn-primary" onclick='openForm("dlg-provider", @json($newProvider))'>+ {{ __('مقدم خدمة') }}</button>@endif
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap gap-1.5" role="tablist">
        @foreach (['services' => __('الخدمات'), 'providers' => __('مقدمو الخدمة'), 'policy' => __('السياسة وصفحة الحجز')] as $k => $l)
            <a href="{{ route('appointments.setup', ['tab' => $k]) }}" data-ws="same" role="tab" @class(['chip', 'chip-on' => $tab === $k]) @if ($tab === $k) aria-selected="true" @endif>{{ $l }}</a>
        @endforeach
    </div>

    @if ($tab === 'services')
        <div class="card !p-0" data-services>
            @forelse ($services as $s)
                <div @class(['flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800', 'opacity-60' => ! $s->is_active])>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $s->name }}@if ($s->name_en) <span class="text-sm font-normal text-slate-500" dir="ltr">· {{ $s->name_en }}</span>@endif @unless ($s->is_active)<span class="badge">{{ __('موقوفة') }}</span>@endunless</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                            <span>{{ __(':n دقيقة', ['n' => $s->duration]) }}</span>
                            <span>{{ __(\App\Models\BookableService::MODES[$s->modes]) }}</span>
                            <span>{{ __(\App\Models\BookableService::PREPAY[$s->prepay]) }}@if ($s->prepay === 'deposit') ({{ $money($s->deposit) }} {{ $cur }})@endif</span>
                            <span>{{ match ($s->providers_count) { 0 => __('بلا مقدم خدمة'), 1 => __('مقدم واحد'), 2 => __('مقدمان'), default => __(':n مقدمين', ['n' => $s->providers_count]) } }}</span>
                            @if ($s->product)<span>{{ __('صنف الفاتورة: :name', ['name' => $s->product->name]) }}</span>@endif
                            @if (($s->gender ?? 'any') !== 'any')<span>{{ $s->gender === 'female' ? __('للنساء') : __('للرجال') }}</span>@endif
                        </div>
                    </div>
                    <div class="font-bold tabular-nums">{{ (float) $s->price > 0 ? $money($s->price).' '.$cur : __('مجانية') }}</div>
                    <div class="flex gap-1.5">
                        <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-service", {{ json_encode($s->only(['name', 'name_en', 'description', 'description_en', 'duration', 'price', 'modes', 'prepay', 'deposit', 'product_id', 'sort', 'gym_cover', 'gender']) + ['is_active' => $s->is_active ? 1 : 0]) }}, {{ json_encode(route('appointments.setup.services.update', $s)) }})'>{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('appointments.setup.services.destroy', $s) }}" onsubmit="return confirm(@js(__('حذف الخدمة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                    </div>
                </div>
            @empty
                <div class="py-12 text-center">
                    <div class="font-bold">{{ __('لا خدمات بعد') }}</div>
                    <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('مثل «كشف عام» أو «استشارة عن بعد» أو «قص شعر»: لكل خدمة مدة وسعر، وتحدد إن كانت تُدفع عند الموعد أو بعربون أو كاملة عند الحجز.') }}</p>
                </div>
            @endforelse
        </div>
    @elseif ($tab === 'providers')
        <div class="grid gap-4 lg:grid-cols-2" data-providers>
            @forelse ($providers as $p)
                <section @class(['card space-y-3', 'opacity-60' => ! $p->is_active]) data-provider="{{ $p->public_id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold">{{ $p->name }}@unless ($p->is_active) <span class="badge">{{ __('موقوف') }}</span>@endunless</div>
                            <div class="text-sm text-slate-500">{{ $p->title ?: '—' }} · {{ $p->branch?->name }} · {{ __(\App\Models\BookableService::MODES[$p->modes]) }}</div>
                        </div>
                        <div class="flex shrink-0 gap-1.5">
                            <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-provider", {{ json_encode($provValues($p)) }}, {{ json_encode(route('appointments.setup.providers.update', $p)) }})'>{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('appointments.setup.providers.destroy', $p) }}" onsubmit="return confirm(@js(__('حذف مقدم الخدمة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1.5">@forelse ($p->services as $s)<span class="badge">{{ $s->name }}</span>@empty<span class="text-sm text-rose-600">{{ __('لم تُربط به خدمة بعد') }}</span>@endforelse</div>
                    <dl class="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
                        @foreach ($dayNames as $d => $n)
                            <dt class="text-slate-500">{{ __($n) }}</dt>
                            <dd class="tabular-nums" dir="ltr">{{ collect($p->periods($d))->map(fn ($x) => $x[0].'–'.$x[1])->join(' · ') ?: '—' }}</dd>
                        @endforeach
                    </dl>
                    <div class="text-xs text-slate-500">{{ __('الفاصل :n دقيقة · السعة :c في الوقت نفسه', ['n' => $p->gap, 'c' => $p->capacity]) }}@if ($p->meeting_link) · {{ __('رابط اجتماع ثابت') }}@endif</div>
                    <div class="space-y-1.5 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <div class="flex items-center justify-between"><span class="text-sm font-semibold">{{ __('إجازات مقدم الخدمة') }}</span><button type="button" class="text-sm font-semibold hover:underline" onclick='openForm("dlg-off", {}, {{ json_encode(route('appointments.setup.time-off.store', $p)) }}, "POST")'>+ {{ __('إضافة إجازة') }}</button></div>
                        @forelse ($p->timeOff->where('ends_at', '>', now())->sortBy('starts_at') as $o)
                            <div class="flex items-center justify-between gap-2 text-sm">
                                <span><span dir="ltr" class="tabular-nums">{{ $o->starts_at->timezone($tz)->format('Y-m-d H:i') }} → {{ $o->ends_at->timezone($tz)->format('Y-m-d H:i') }}</span>@if ($o->note) · {{ $o->note }}@endif</span>
                                <form method="POST" action="{{ route('appointments.setup.time-off.destroy', $o->id) }}">@csrf @method('DELETE')<button class="text-xs text-rose-600 hover:underline">{{ __('حذف') }}</button></form>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500">{{ __('لا إجازات قادمة.') }}</p>
                        @endforelse
                    </div>
                </section>
            @empty
                <div class="card py-12 text-center lg:col-span-2">
                    <div class="font-bold">{{ __('لا مقدمي خدمة بعد') }}</div>
                    <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('أضف كل طبيب أو مصفف أو مستشار بساعات عمله والخدمات التي يقدمها، فيكون له تقويم مستقل.') }}</p>
                </div>
            @endforelse
        </div>
    @else
        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <form method="POST" action="{{ route('appointments.setup.settings') }}" class="card grid gap-4 sm:grid-cols-2" data-policy>
                @csrf @method('PUT')
                <label class="flex items-center gap-2 sm:col-span-2"><input type="hidden" name="public" value="0"><input type="checkbox" name="public" value="1" @checked($settings['public'])> {{ __('صفحة الحجز العامة مفعّلة') }}</label>
                <div><label class="label" for="st-horizon">{{ __('الحجز حتى (أيام قادمة)') }}</label><input id="st-horizon" name="horizon" type="number" min="1" max="180" class="input tabular-nums" value="{{ $settings['horizon'] }}" required></div>
                <div><label class="label" for="st-lead">{{ __('أقل مهلة قبل الموعد (دقائق)') }}</label><input id="st-lead" name="lead" type="number" min="0" max="2880" class="input tabular-nums" value="{{ $settings['lead'] }}" required></div>
                <div><label class="label" for="st-step">{{ __('تبدأ المواعيد كل') }}</label><select id="st-step" name="step" class="input">@foreach (\App\Services\Bookings::STEPS as $m)<option value="{{ $m }}" @selected($settings['step'] === $m)>{{ $m ? __(':n دقيقة', ['n' => $m]) : __('نهاية الجلسة والفاصل بعدها') }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('«نهاية الجلسة والفاصل» يجعل المواعيد متتالية: جلسة 30 دقيقة وفاصل 15 = موعد كل 45 دقيقة. والفاصل من ملف مقدم الخدمة.') }}</p></div>
                <div><label class="label" for="st-pay">{{ __('مهلة دفع العربون') }}</label><select id="st-pay" name="pay_minutes" class="input">@foreach (\App\Services\Bookings::PAY_MINUTES as $m)<option value="{{ $m }}" @selected($settings['pay_minutes'] === $m)>{{ __(':n دقيقة', ['n' => $m]) }}</option>@endforeach</select></div>
                <div><label class="label" for="st-cancel">{{ __('يلغي العميل قبل الموعد بـ (ساعات)') }}</label><input id="st-cancel" name="cancel_hours" type="number" min="0" max="168" class="input tabular-nums" value="{{ $settings['cancel_hours'] }}" required></div>
                <div><label class="label" for="st-res">{{ __('ويغيّر الموعد قبله بـ (ساعات)') }}</label><input id="st-res" name="reschedule_hours" type="number" min="0" max="168" class="input tabular-nums" value="{{ $settings['reschedule_hours'] }}" required></div>
                <div><label class="label" for="st-max">{{ __('أقصى عدد لتغيير الموعد') }}</label><input id="st-max" name="max_reschedules" type="number" min="0" max="5" class="input tabular-nums" value="{{ $settings['max_reschedules'] }}" required></div>
                <div><label class="label" for="st-video">{{ __('الموعد عن بعد') }}</label>
                    <select id="st-video" name="video" class="input">
                        <option value="jitsi" @selected($settings['video'] === 'jitsi')>{{ __('غرفة فيديو تلقائية لكل موعد (Jitsi)') }}</option>
                        <option value="link" @selected($settings['video'] === 'link')>{{ __('رابط مقدم الخدمة فقط (Google Meet أو Zoom)') }}</option>
                    </select></div>
                <label class="flex items-center gap-2 sm:col-span-2"><input type="hidden" name="confirm_sms" value="0"><input type="checkbox" name="confirm_sms" value="1" @checked($settings['confirm_sms'])> {{ __('رسالة نصية للعميل عند الحجز وتغيير الموعد وإلغائه') }}</label>
                <label class="flex items-center gap-2 sm:col-span-2" data-vehicles-toggle><input type="hidden" name="vehicles" value="0"><input type="checkbox" name="vehicles" value="1" @checked($settings['vehicles'])> {{ __('الحجز بالسيارات (للورش ومراكز الصيانة): العميل يحجز لسيارة أو أكثر ويكتب نوع كل سيارة ولوحتها وخدمتها، وتُحسب السعة بعدد السيارات') }}</label>
                <div><label class="label" for="st-cars">{{ __('أكثر عدد سيارات في الحجز الواحد') }}</label><input id="st-cars" name="max_vehicles" type="number" min="1" max="10" class="input tabular-nums" value="{{ $settings['max_vehicles'] }}"></div>
                <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الغرفة التلقائية رابط فريد لكل موعد يفتح في المتصفح بلا حساب ولا تطبيق. ولمقدم الخدمة أن يضع رابطه الثابت (Google Meet أو Zoom) في ملفه فيُستخدم بدلها. والتذكير قبل الموعد من «رصيد الرسائل ← التذكير الآلي».') }}</p>
                <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>
            <aside class="card space-y-3">
                <div class="font-bold">{{ __('رابط الحجز للعملاء') }}</div>
                @if ($publicOn)
                    <img src="{{ \App\Support\Barcode::qrDataUri($publicUrl, 200) }}" alt="{{ __('رمز الحجز') }}" class="mx-auto size-40 rounded-lg bg-white p-1">
                    <div class="flex gap-2"><button type="button" class="btn btn-ghost flex-1" onclick="navigator.clipboard?.writeText(@js($publicUrl)); toast(@js(__('نُسخ الرابط')), 'success')">{{ __('نسخ الرابط') }}</button><a href="{{ $publicUrl }}" target="_blank" rel="noopener" data-newtab class="btn btn-ghost flex-1">{{ __('فتح') }}</a></div>
                @else
                    <p class="text-sm text-slate-500">{{ __('الصفحة موقوفة.') }}</p>
                @endif
                @if (\App\Support\Addons::on(auth()->user()->establishment, 'online_store'))<p class="text-xs text-slate-500">{{ __('يظهر زر «احجز موعدًا» في متجرك الإلكتروني ما دامت الصفحة مفعّلة.') }}</p>@endif
            </aside>
        </div>
    @endif

    <x-form-dialog id="dlg-service" :label="__('خدمة')" :action="route('appointments.setup.services.store')" wide>
        <div><label class="label" for="sv-name">{{ __('اسم الخدمة') }}</label><input id="sv-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="sv-name-en">{{ __('الاسم بالإنجليزية') }}</label><input id="sv-name-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
        <div class="sm:col-span-2"><label class="label" for="sv-desc">{{ __('الوصف') }}</label><input id="sv-desc" name="description" class="input" maxlength="500"></div>
        <div class="sm:col-span-2"><label class="label" for="sv-desc-en">{{ __('وصف الخدمة بالإنجليزية') }}</label><input id="sv-desc-en" name="description_en" class="input" dir="ltr" maxlength="500"></div>
        <div><label class="label" for="sv-dur">{{ __('المدة') }}</label><select id="sv-dur" name="duration" class="input" required>@foreach (\App\Models\BookableService::DURATIONS as $m)<option value="{{ $m }}">{{ __(':n دقيقة', ['n' => $m]) }}</option>@endforeach</select></div>
        <div><label class="label" for="sv-price">{{ __('السعر') }}</label><input id="sv-price" name="price" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
        <div><label class="label" for="sv-modes">{{ __('تُقدَّم') }}</label><select id="sv-modes" name="modes" class="input" required>@foreach (\App\Models\BookableService::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="sv-prepay">{{ __('الدفع') }}</label><select id="sv-prepay" name="prepay" class="input" required data-on-open onchange="document.querySelector('[data-sv-deposit]').hidden = this.value !== 'deposit'">@foreach (\App\Models\BookableService::PREPAY as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-sv-deposit><label class="label" for="sv-dep">{{ __('العربون') }}</label><input id="sv-dep" name="deposit" type="number" step="0.01" min="1" class="input tabular-nums"></div>
        <div><label class="label" for="sv-product">{{ __('صنف الفاتورة') }}</label><select id="sv-product" name="product_id" class="input"><option value="">{{ __('—') }}</option>@foreach ($products as $pr)<option value="{{ $pr->id }}">{{ $pr->name }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('صنف من نوع «خدمة» يُباع في نقطة البيع.') }}</p></div>
        <div><label class="label" for="sv-sort">{{ __('الترتيب') }}</label><input id="sv-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="sv-gender">{{ __('مخصصة لـ') }}</label><select id="sv-gender" name="gender" class="input">@foreach (\App\Models\BookableService::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        @if (\App\Services\GymMemberships::on(auth()->user()->establishment))
            <div><label class="label" for="sv-gym">{{ __('مع عضوية النادي') }}</label><select id="sv-gym" name="gym_cover" class="input"><option value="">{{ __('تُدفع كغيرها') }}</option>@foreach (\App\Models\BookableService::GYM_COVER as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">{{ __('الحصة الجماعية: مقدم خدمة (القاعة أو المدرب) بسعة عدد المقاعد. والتغطية للمشترك الذي يحجز له الموظف أو يدخل البوابة بجواله.') }}</p></div>
        @endif
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('متاحة للحجز') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الدفع المسبق يحتاج دفعًا إلكترونيًا مفعّلًا في متجرك، وإلا يُحجز الموعد ويُدفع عند الحضور.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-provider" :label="__('مقدم خدمة')" :action="route('appointments.setup.providers.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="pv-name">{{ __('الاسم') }}</label><input id="pv-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="pv-name-en">{{ __('الاسم بالإنجليزية') }}</label><input id="pv-name-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
        <div><label class="label" for="pv-title">{{ __('التخصص أو المسمى') }}</label><input id="pv-title" name="title" class="input" maxlength="120" placeholder="{{ __('مثل: استشاري جلدية') }}"></div>
        <div><label class="label" for="pv-title-en">{{ __('التخصص بالإنجليزية') }}</label><input id="pv-title-en" name="title_en" class="input" dir="ltr" maxlength="120"></div>
        <div><label class="label" for="pv-branch">{{ __('الفرع') }}</label><select id="pv-branch" name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label" for="pv-user">{{ __('حساب الدخول') }}</label><select id="pv-user" name="user_id" class="input"><option value="">{{ __('—') }}</option>@foreach ($users as $us)<option value="{{ $us->id }}">{{ $us->name }}</option>@endforeach</select></div>
        <div><label class="label" for="pv-modes">{{ __('يقدّم المواعيد') }}</label><select id="pv-modes" name="modes" class="input" required>@foreach (\App\Models\BookableService::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="pv-phone">{{ __('الجوال') }}</label><input id="pv-phone" name="phone" class="input" dir="ltr" maxlength="20"></div>
        <div><label class="label" for="pv-gap">{{ __('فاصل بعد كل موعد (دقائق)') }}</label><input id="pv-gap" name="gap" type="number" min="0" max="120" class="input tabular-nums" required></div>
        <div><label class="label" for="pv-cap">{{ $settings['vehicles'] ? __('السعة في الوقت نفسه (عدد الرافعات أو الفنيين)') : __('مواعيد في الوقت نفسه') }}</label><input id="pv-cap" name="capacity" type="number" min="1" max="50" class="input tabular-nums" required></div>
        <div class="sm:col-span-2"><label class="label" for="pv-link">{{ __('رابط اجتماع ثابت (اختياري)') }}</label><input id="pv-link" name="meeting_link" type="url" class="input" dir="ltr" maxlength="255" placeholder="https://meet.google.com/…"><p class="mt-1 text-xs text-slate-500">{{ __('يُرسل للعملاء في المواعيد عن بعد بدل الغرفة التلقائية.') }}</p></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('يستقبل مواعيد') }}</label>
        <div class="fd-sec">{{ __('الخدمات') }}</div>
        <div class="grid gap-1.5 sm:col-span-2 sm:grid-cols-2">
            @forelse ($services as $s)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="services[]" value="{{ $s->id }}"> {{ $s->name }}</label>@empty<p class="text-sm text-slate-500">{{ __('أضف الخدمات أولًا من تبويب «الخدمات».') }}</p>@endforelse
        </div>
        <div class="fd-sec">{{ __('ساعات العمل') }}</div>
        <div class="space-y-2 sm:col-span-2">
            <p class="text-xs text-slate-500">{{ __('فترتان في اليوم بحد أقصى (مثل الصباح والمساء). اترك اليوم فارغًا إن كان إجازة.') }}</p>
            @foreach ($dayNames as $d => $n)
                <div class="grid grid-cols-[5rem_1fr_1fr] items-center gap-2 sm:grid-cols-[5rem_1fr_1fr_1fr_1fr]">
                    <span class="text-sm font-semibold">{{ __($n) }}</span>
                    @foreach ([0, 1] as $i)
                        <input type="time" name="hours[{{ $d }}][{{ $i }}][0]" class="input" aria-label="{{ __(':day — الفترة :n من', ['day' => __($n), 'n' => $i + 1]) }}" @if ($i) data-p2 @endif>
                        <input type="time" name="hours[{{ $d }}][{{ $i }}][1]" class="input" aria-label="{{ __(':day — الفترة :n إلى', ['day' => __($n), 'n' => $i + 1]) }}" @if ($i) data-p2 @endif>
                    @endforeach
                </div>
            @endforeach
        </div>
    </x-form-dialog>

    @if ($providers->isNotEmpty())
    <x-form-dialog id="dlg-off" :label="__('إجازة')" :action="route('appointments.setup.time-off.store', $providers->first())" :title="__('إجازة أو غياب')">
        <div><label class="label" for="off-from">{{ __('من') }}</label><input id="off-from" name="from" type="datetime-local" class="input" required></div>
        <div><label class="label" for="off-to">{{ __('إلى') }}</label><input id="off-to" name="to" type="datetime-local" class="input" required></div>
        <div class="sm:col-span-2"><label class="label" for="off-note">{{ __('السبب') }}</label><input id="off-note" name="note" class="input" maxlength="150"></div>
    </x-form-dialog>
    @endif
</x-layouts.app>
