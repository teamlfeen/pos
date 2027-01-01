@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $money = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $tabs = ['abandoned' => __('متروكة'), 'recovered' => __('مستعادة'), 'active' => __('نشطة الآن')];
    $delays = [30 => __(':n دقيقة', ['n' => 30]), 60 => __('ساعة واحدة'), 120 => __('ساعتان'), 180 => __(':n ساعات', ['n' => 3]), 360 => __(':n ساعات', ['n' => 6]), 720 => __(':n ساعة', ['n' => 12]), 1440 => __('يوم واحد')];
    $many = $stores->count() > 1;
@endphp
<x-layouts.app :title="__('السلال المتروكة')" :subtitle="__('سلال عملاء المتجر المسجّلين الذين أضافوا أصنافًا ولم يطلبوا. ذكّرهم برسالة نصية أو واتساب فيها رابط يعيد السلة كما تركوها.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتجر الإلكتروني') }}</a>
        @foreach ($stores as $s)
            @php $set = App\Services\StoreCarts::settings($s); $vals = ['delay' => $set['delay'], 'auto' => $set['auto'], 'second' => $set['second'], 'code' => $set['code'] ?? '']; $act = route('online-stores.cart-recovery', $s); @endphp
            <button type="button" class="btn btn-ghost" data-cart-settings
                onclick='openForm("dlg-recovery", @json($vals), @json($act))'>{{ $many ? __('إعدادات :store', ['store' => $s->name]) : __('الإعدادات') }}</button>
        @endforeach
    </x-slot:actions>

    @if ($stores->isEmpty())
        <div class="card py-10 text-center text-slate-500">
            {{ __('فعّل إضافة «السلة المتروكة» من إعدادات المتجر ← الإضافات لتظهر هنا سلال العملاء.') }}
            <div class="mt-3"><a href="{{ route('online-stores.index') }}" class="btn btn-primary">{{ __('المتجر الإلكتروني') }}</a></div>
        </div>
    @else
        <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if ($many)
                <select name="store" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('المتجر') }}">
                    <option value="">{{ __('كل المتاجر') }}</option>
                    @foreach ($stores as $s)<option value="{{ $s->id }}" @selected($store?->id === $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            @endif
            <select name="days" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('الفترة') }}">
                @foreach ([7, 30, 90] as $d)<option value="{{ $d }}" @selected($days === $d)>{{ __($d <= 10 ? 'آخر :n أيام' : 'آخر :n يومًا', ['n' => $d]) }}</option>@endforeach
            </select>
        </form>

        <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-stat :label="__('سلال متروكة')" :value="$stats['abandoned']" :hint="__('في الفترة، ذُكّر منها :n', ['n' => $stats['reminded']])" />
            <x-stat :label="__('قيمة غير مستعادة')" :value="$money($stats['open'])" :hint="__('في السلال المتروكة الآن')" />
            <x-stat :label="__('سلال مستعادة')" :value="$stats['recovered']" :hint="__('نسبة الاستعادة :p٪', ['p' => $stats['rate']])" />
            <x-stat :label="__('قيمة المستعادة')" :value="$money($stats['recovered_total'])" :hint="__('طلبات بعد الترك في الفترة')" />
        </div>

        {{-- رصيد الرسائل ورموز التحقق (TAS-3778): التذكير بالرسالة النصية يُخصم من الرصيد، والرموز مجانية حتى الحد ثم من الرصيد --}}
        <div @class(['card mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm', '!border-amber-500' => $sms['blocked']]) data-sms-balance>
            <div><span class="text-slate-500">{{ __('رصيد الرسائل') }}</span> <b><bdi>{{ $money($sms['balance']) }}</bdi> <x-sar /></b>
                @if ($sms['price'] > 0)<span class="text-slate-500">({{ __('نحو :n رسالة', ['n' => (int) floor($sms['balance'] / $sms['price'])]) }})</span>@endif</div>
            <div><span class="text-slate-500">{{ __('رموز التحقق المجانية اليوم') }}</span> <b><bdi>{{ $sms['today'] }} / {{ $sms['limits']['daily'] }}</bdi></b></div>
            <p class="basis-full text-xs leading-5 text-slate-500">{{ $sms['blocked']
                ? __('رموز التحقق متوقفة الآن: انتهى الحد المجاني والرصيد لا يكفي رسالة. حتى تشحن الرصيد يطلب العميل باسمه وجواله دون رمز، فلا يتوقف البيع.')
                : __('رموز دخول العملاء مجانية حتى الحد اليومي، وبعده تُخصم من الرصيد. وإن نفد الرصيد بعد الحد يطلب العميل باسمه وجواله دون رمز. وتذكير السلة برسالة نصية يُخصم من الرصيد دائمًا، وواتساب مجاني.') }}</p>
            @can('settings')<a href="{{ route('message-credits.show') }}" class="btn btn-ghost ms-auto !py-1.5 text-sm">{{ __('شحن الرصيد') }}</a>@endcan
        </div>

        <div class="mb-3 flex flex-wrap gap-1">
            @foreach ($tabs as $k => $label)
                <a href="{{ route('online-stores.carts', ['tab' => $k] + request()->only('store', 'days')) }}" @class(['btn !py-1.5', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ $label }} <span class="tabular-nums opacity-70">{{ $counts[$k] }}</span></a>
            @endforeach
        </div>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr>
                    <th>{{ __('العميل') }}</th><th>{{ __('الأصناف') }}</th>@if ($many)<th>{{ __('المتجر') }}</th>@endif<th class="text-end">{{ __('القيمة') }}</th>
                    <th>{{ $tab === 'recovered' ? __('الطلب') : __('آخر نشاط') }}</th>@if ($tab !== 'active')<th>{{ __('التذكير') }}</th>@endif
                    @if ($tab === 'abandoned')<th class="text-end">{{ __('تذكير') }}</th>@endif
                </tr></thead>
                <tbody>
                @forelse ($carts as $c)
                    <tr data-cart-row>
                        <td class="whitespace-nowrap"><div class="font-medium">{{ $c->party?->name }}</div><div class="text-xs text-slate-500 tabular-nums" dir="ltr">{{ $c->party?->phone }}</div></td>
                        <td class="min-w-56">
                            @foreach (array_slice($c->lines ?? [], 0, 3) as $l)
                                <div class="text-sm"><span class="tabular-nums text-slate-500">{{ $q($l['qty']) }}×</span> {{ $l['name'] }}@if ($l['variant'])<span class="text-xs text-slate-500"> — {{ $l['variant'] }}</span>@endif</div>
                            @endforeach
                            @if (count($c->lines ?? []) > 3)<div class="text-xs text-slate-500">{{ __('و:n أصناف أخرى', ['n' => count($c->lines) - 3]) }}</div>@endif
                        </td>
                        @if ($many)<td class="whitespace-nowrap">{{ $c->store->name }}</td>@endif
                        <td class="text-end tabular-nums whitespace-nowrap">{{ $money($tab === 'recovered' ? $c->recovered_total : $c->total) }}</td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">
                            @if ($tab === 'recovered')
                                @if ($c->order)<a href="{{ route('online-orders.show', $c->order) }}" class="font-medium text-slate-900 underline dark:text-white">{{ $c->order->number }}</a>@endif
                                <div class="text-xs">{{ $c->recovered_at?->timezone($tz)->format('Y-m-d H:i') }}</div>
                            @else
                                {{ $c->last_activity_at->timezone($tz)->format('Y-m-d H:i') }}
                                <div class="text-xs">{{ $c->last_activity_at->diffForHumans() }}</div>
                            @endif
                        </td>
                        @if ($tab !== 'active')
                            <td class="whitespace-nowrap text-sm">
                                @if ($c->reminders)
                                    <span class="badge">{{ match ($c->reminders) { 1 => __('مرة واحدة'), 2 => __('مرتان'), default => __(':n مرات', ['n' => $c->reminders]) } }}</span>
                                    <div class="text-xs text-slate-500">{{ $c->last_reminder_via === 'whatsapp' ? __('واتساب') : __('رسالة نصية') }} · {{ $c->last_reminded_at?->timezone($tz)->format('m-d H:i') }}</div>
                                @else
                                    <span class="text-slate-400">{{ __('لم يُذكَّر') }}</span>
                                @endif
                                @if ($c->restored_at)<div class="text-xs text-emerald-700 dark:text-emerald-400">{{ __('فتح الرابط') }}</div>@endif
                            </td>
                        @endif
                        @if ($tab === 'abandoned')
                            <td class="text-end whitespace-nowrap">
                                @if ($c->reminders < App\Services\StoreCarts::MAX_REMINDERS)
                                    <form method="POST" action="{{ route('online-stores.carts.remind', $c->id) }}" class="inline-flex gap-1">
                                        @csrf
                                        @if ($smsOn)<button name="via" value="sms" class="btn btn-ghost !py-1" data-remind-sms>{{ __('رسالة') }}</button>@endif
                                        <button name="via" value="whatsapp" class="btn btn-ghost !py-1" formtarget="_blank" data-remind-wa>{{ __('واتساب') }}</button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-400">{{ __('بلغ الحد') }}</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ match ($tab) {
                        'recovered' => __('لا توجد سلال مستعادة بعد. السلة المتروكة التي يطلبها العميل لاحقًا تظهر هنا بقيمة طلبه.'),
                        'active' => __('لا توجد سلال نشطة الآن.'),
                        default => __('لا توجد سلال متروكة. تُعدّ السلة متروكة حين يمر عليها :delay بلا نشاط ولا طلب.', ['delay' => $delays[App\Services\StoreCarts::settings($store ?? $stores->first())['delay']] ?? '']),
                    } }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $carts->links() }}</div>

        <x-form-dialog id="dlg-recovery" :label="__('إعدادات السلة المتروكة')" :action="'#'">
            <div><label class="label" for="cr-delay">{{ __('تُعدّ السلة متروكة بعد') }}</label>
                <select id="cr-delay" name="delay" class="input" required>@foreach ($delays as $m => $label)<option value="{{ $m }}">{{ $label }}</option>@endforeach</select></div>
            <div><label class="label" for="cr-auto">{{ __('التذكير التلقائي') }}</label>
                <select id="cr-auto" name="auto" class="input" required><option value="0">{{ __('بلا تذكير تلقائي') }}</option><option value="1">{{ __('مرة واحدة') }}</option><option value="2">{{ __('مرتان') }}</option></select></div>
            <div><label class="label" for="cr-second">{{ __('بين التذكيرين (ساعات)') }}</label><input id="cr-second" name="second" type="number" min="1" max="168" class="input" required dir="ltr"></div>
            <div><label class="label" for="cr-code">{{ __('كود خصم في التذكير') }}</label>
                <select id="cr-code" name="code" class="input"><option value="">{{ __('بلا كود') }}</option>@foreach ($codes as $p)<option value="{{ $p->code }}">{{ $p->code }} · {{ $p->name }}</option>@endforeach</select></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('التذكير التلقائي رسالة نصية لجوال العميل، والأول يُرسل حين تصير السلة متروكة. والكود من «العروض الترويجية» بكود، ويُطبَّق في السلة حين يفتح العميل الرابط.') }}@unless ($smsOn) {{ __('مزوّد الرسائل غير مضبوط بعد، فالتذكير المتاح الآن واتساب.') }}@endunless</p>
        </x-form-dialog>
    @endif
</x-layouts.app>
