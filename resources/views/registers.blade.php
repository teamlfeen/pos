@php
    use App\Payments\Terminals\TerminalManager;
    $printers = ['thermal58' => 'حراري 58mm', 'thermal80' => 'حراري 80mm', 'a4' => 'A4'];
    $cashAccounts = $accounts->where('type', 'cash');
    $canOwner = auth()->user()->isOwner();
    $pmLock = \App\Platform\PosControls::lock(auth()->user()->establishment, 'pos_mode'); // شاشة البيع المثبّتة من المنصة (TAS-3020)
@endphp
<x-layouts.app :title="__('الصناديق وأجهزة الشبكة')">
    @foreach ($branches as $branch)
        <section class="mb-10">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold">{{ $branch->name }}</h2>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-register", {branch_id: {{ $branch->id }}, printer_type: "thermal80", pos_mode: "{{ $pmLock['value'] ?? 'keys' }}", cat_layout: "side", auto_print: 0, default_pay: "cash", is_active: 1})'>{{ __('+ صندوق') }}</button>
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-terminal", {branch_id: {{ $branch->id }}, integration: "manual", receipt_print: "terminal", is_active: 1})'>{{ __('+ جهاز شبكة') }}</button>
                </div>
            </div>

            <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($branch->cashRegisters as $register)
                    <div class="card">
                        <div class="flex items-center justify-between">
                            <div class="font-bold">{{ $register->name }} <span class="text-xs font-normal text-slate-500">{{ $register->code }}</span></div>
                            <div class="flex items-center gap-2">
                                @if ($register->openSession)
                                    <span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('وردية مفتوحة') }}</span>
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('مغلق') }}</span>
                                @endif
                                <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-register", {{ json_encode(['pos_mode' => \App\Platform\PosControls::registerMode($register)] + $register->only(["branch_id", "department_id", "location_id", "cash_account_id", "code", "name", "printer_type", "pos_mode", "cat_layout", "auto_print", "is_active"]) + ["default_pay" => $register->default_pay ?: "cash"]) }}, "{{ route('manage.update', ['register', $register->id]) }}")'>{{ __('تعديل') }}</button>
                            </div>
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-y-1 text-sm">
                            <dt class="text-slate-500">{{ __('يبيع من') }}</dt><dd>{{ $register->location?->name }}</dd>
                            <dt class="text-slate-500">{{ __('حساب النقدية') }}</dt><dd>{{ $register->cashAccount->name }}</dd>
                            <dt class="text-slate-500">{{ __('الطابعة') }}</dt><dd>{{ __($printers[$register->printer_type] ?? $register->printer_type) }}</dd>
                            <dt class="text-slate-500">{{ __('الطباعة') }}</dt><dd>{{ $register->auto_print ? __('فورية بعد الإصدار') : __('معاينة قبل الطباعة') }} · <button type="button" class="text-brand-600 hover:underline" onclick="printFrame('{{ route('registers.test-print', $register) }}')">{{ __('اختبار الطباعة') }}</button> · <a href="{{ route('printers.index') }}#tab-registers" class="text-brand-600 hover:underline">{{ __('إعداد الطباعة') }}</a></dd>
                            <dt class="text-slate-500">{{ __('شاشة البيع') }}</dt><dd>{{ \App\Platform\PosControls::registerMode($register) === 'touch' ? __('شاشة لمس') : __('لوحة مفاتيح وماسح') }}</dd>
                            @if ($register->openSession)
                                <dt class="text-slate-500">{{ __('فتحها') }}</dt><dd>{{ $register->openSession->opener->name }} · {{ $register->openSession->opened_at->format('H:i') }}</dd>
                                <dt class="text-slate-500">{{ __('رصيد الفتح') }}</dt><dd class="tabular-nums">{{ number_format($register->openSession->opening_cash, 2) }}</dd>
                            @endif
                        </dl>
                    </div>
                @endforeach
            </div>

            <div class="card overflow-x-auto">
                <h3 class="mb-3 font-bold">{{ __('أجهزة الشبكة') }}</h3>
                <table class="table">
                    <thead><tr><th>{{ __('الجهاز') }}</th><th>{{ __('رقم الجهاز (TID)') }}</th><th>{{ __('رقم التاجر (MID)') }}</th><th>{{ __('المزود') }}</th><th>{{ __('الصندوق') }}</th><th>{{ __('الحساب التابع له') }}</th><th>{{ __('العمولة') }}</th><th>{{ __('الربط') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($branch->paymentTerminals as $terminal)
                        <tr>
                            <td class="font-medium">{{ $terminal->name }}@unless ($terminal->is_active)<div class="text-xs text-rose-600">{{ __('موقوف') }}</div>@endunless<div class="text-xs text-slate-500" dir="ltr">{{ $terminal->serial_number }}</div></td>
                            <td class="tabular-nums" dir="ltr">{{ $terminal->terminal_id }}</td>
                            <td class="tabular-nums" dir="ltr">{{ $terminal->merchant_id }}</td>
                            <td>{{ $terminal->provider }}</td>
                            <td>{{ $terminal->cashRegister?->name ?? '—' }}</td>
                            <td>{{ $terminal->settlementAccount->name }}<div class="text-xs text-slate-500" dir="ltr">{{ $terminal->settlementAccount->iban }}</div></td>
                            <td class="tabular-nums">{{ (float) $terminal->fee_percent }}%</td>
                            <td class="min-w-56">
                                @if ($terminal->isIntegrated())
                                    <span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('مربوط') }} · {{ __(TerminalManager::DRIVERS[$terminal->driver] ?? $terminal->driver) }}</span>
                                    @php($local = app(TerminalManager::class)->bridged($terminal))
                                    @php($onScreen = app(TerminalManager::class)->runsOnScreen($terminal))
                                    @if (app(TerminalManager::class)->runsOnApp($terminal))
                                        {{-- نير باي (TAS-4030): الدفع من تطبيق الموظف وحده، فلا زر إرسال هنا --}}
                                        <div class="mt-1 text-xs text-slate-500" data-nearpay-status>{{ \App\Payments\Terminals\NearPay::ready($terminal) ? __('يقرّب العميل بطاقته من جوال الموظف في تطبيق «لفين — الموظف» (أندرويد فيه NFC).') : __('أكمل مفتاح التوقيع ومعرّف اللوحة من نير باي، أو اختر دخول الموظف برمز الجوال.') }}
                                            · {{ __(\App\Payments\Terminals\NearPay::ENVIRONMENTS[\App\Payments\Terminals\NearPay::environment($terminal)]) }}</div>
                                    @else
                                    <form method="POST" action="{{ route('terminals.charge', $terminal) }}" class="mt-2 flex gap-1"
                                        @if ($local) data-terminal-bridge="{{ route('terminals.bridge.start', $terminal) }}" data-register="{{ $terminal->cash_register_id ?? $branch->cashRegisters->first()?->id }}" @endif>
                                        @csrf
                                        <input name="amount" type="number" step="0.01" min="0.01" class="input py-1" placeholder="{{ __('المبلغ') }}" required dir="ltr">
                                        <button class="btn btn-primary shrink-0 py-1">{{ __('إرسال للجهاز') }}</button>
                                    </form>
                                    @if ($local)<div class="mt-1 text-xs text-slate-500" data-terminal-status role="status" aria-live="polite">{{ $onScreen ? (TerminalManager::softposReady($terminal->driver) ? __('يدفع العميل بالبطاقة أو الجوال من خلف شاشة العميل المربوطة بالصندوق.') : __('ربط هذا المزوّد لم يُفعَّل بعد على المنصة.')) : __('يتصل المتصفح بالجهاز على شبكة المحل.') }}</div>@endif
                                    @endif
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('يدوي') }}</span>
                                    <div class="mt-1 text-xs text-slate-500">{{ __('يُدخل الكاشير المبلغ في الجهاز ويسجّل رقم الموافقة.') }}</div>
                                @endif
                            </td>
                            <td><button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-terminal", {{ json_encode($terminal->only(["branch_id", "cash_register_id", "settlement_account_id", "name", "terminal_id", "merchant_id", "provider", "serial_number", "fee_percent", "integration", "receipt_print", "driver", "is_active"]) + ["connection[host]" => $terminal->connection["host"] ?? null, "connection[port]" => $terminal->connection["port"] ?? null, "connection[secure]" => (bool) ($terminal->connection["secure"] ?? false), "connection[np_env]" => $terminal->connection["np_env"] ?? config("nearpay.environment"), "connection[np_login]" => $terminal->connection["np_login"] ?? "jwt", "connection[np_owner]" => $terminal->connection["np_owner"] ?? "client", "connection[np_uuid]" => $terminal->connection["np_uuid"] ?? null]) }}, "{{ route('manage.update', ['terminal', $terminal->id]) }}")'><x-icon name="edit" class="size-4" /></button></td>
                        </tr>
                        @if ($terminal->transactions->isNotEmpty())
                            <tr>
                                <td colspan="9" class="bg-slate-50 dark:bg-slate-950/40">
                                    <div class="mb-1 text-xs font-semibold text-slate-500">{{ __('آخر عمليات :name', ['name' => $terminal->name]) }}</div>
                                    <div class="flex flex-wrap gap-2 text-xs">
                                        @foreach ($terminal->transactions as $tx)
                                            <span @class(['badge px-2 py-1', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $tx->status === 'approved', 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' => $tx->status !== 'approved'])>
                                                {{ $tx->created_at->format('H:i') }} · {{ number_format($tx->amount, 2) }} · {{ __(\App\Models\TerminalTransaction::STATUSES[$tx->status]) }}@if ($tx->rrn) · RRN {{ $tx->rrn }}@endif
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <x-empty-row cols="9">{{ __('لا توجد أجهزة.') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    {{-- النوافذ --}}
    <x-form-dialog id="dlg-register" :label="__('صندوق')" :action="route('manage.store', 'register')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        @include('partials.extra-charge-note', ['kind' => 'registers'])
        <div><label class="label">{{ __('الفرع') }}</label><select required name="branch_id" class="input" data-on-open onchange="filterByBranch(this)">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="POS3"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <div><label class="label">{{ __('القسم') }}</label><select name="department_id" class="input"><option value="">—</option>@foreach ($branches as $b)@foreach ($b->departments as $d)<option value="{{ $d->id }}" data-branch="{{ $b->id }}">{{ $d->name }}</option>@endforeach @endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
        <div class="fd-sec">{{ __('البيع والطباعة') }}</div>
        <div><label class="label">{{ __('يبيع من (معرض)') }}</label><select name="location_id" class="input" required>@foreach ($branches as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $l->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">{{ __('حساب النقدية') }}</label><select name="cash_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" data-branch="{{ $a->branch_id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الطابعة') }}</label><select required name="printer_type" class="input">@foreach ($printers as $k => $l)<option value="{{ $k }}">{{ __($l) }}@if (in_array($k, TerminalManager::SCREEN, true)) — {{ TerminalManager::softposReady($k) ? __('من خلف شاشة العميل') : __('من خلف شاشة العميل (لم يُفعَّل بعد)') }}@endif</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('هلا وشور باي: يلمس العميل بطاقته أو جواله خلف شاشة العميل (تطبيق لفين على أندرويد فيه NFC)، فلا يلزم IP ولا منفذ. وإن لم تكن الشاشة متصلة يختار الكاشير طريقة دفع أخرى.') }}</p></div>
        <div><label class="label">{{ __('شاشة البيع') }}</label>            <select required name="pos_mode" class="input" @disabled($pmLock)><option value="keys">{{ __('لوحة مفاتيح وماسح') }}</option><option value="touch">{{ __('شاشة لمس (شبكة أصناف ولوحة أرقام)') }}</option></select>
            @if ($pmLock)<x-platform-lock :lock="$pmLock" control="pos_mode" class="mt-1" /><p class="mt-0.5 text-xs text-slate-500">{{ __('كل الصناديق: :v', ['v' => $pmLock['value'] === 'touch' ? __('شاشة لمس') : __('لوحة مفاتيح وماسح')]) }}</p>@endif</div>
        <div><label class="label">{{ __('تصنيفات المطعم') }}</label><select required name="cat_layout" class="input"><option value="side">{{ __('عمود جانبي') }}</option><option value="top">{{ __('صف أعلى الأصناف') }}</option></select>
            <p class="mt-0.5 text-xs text-slate-500">{{ __('موضع التصنيفات في نقطة بيع المطعم والمقهى.') }}</p></div>
        <div><label class="label" for="reg-pay">{{ __('طريقة الدفع الافتراضية') }}</label><select id="reg-pay" name="default_pay" class="input">@foreach (\App\Models\CashRegister::DEFAULT_PAYS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-0.5 text-xs text-slate-500">{{ __('تبدأ بها نافذة الدفع في كل بيع، مثل «شبكة» لصندوق أغلب دفعه بالبطاقة. وإن لم تكن متاحة في الصندوق تبدأ بالنقد.') }}</p></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="auto_print" value="0"><input type="checkbox" name="auto_print" value="1"> {{ __('طباعة فورية بعد إصدار الفاتورة (بدون معاينة)') }}</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-terminal" :label="__('جهاز شبكة')" :action="route('manage.store', 'terminal')" wide :tabs="true">
        <div class="fd-sec">{{ __('الجهاز') }}</div>
        <div><label class="label">{{ __('الفرع') }}</label><select required name="branch_id" class="input" data-on-open onchange="filterByBranch(this)">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('اسم الجهاز') }}</label><input name="name" class="input" required placeholder="{{ __('جهاز مدى 3') }}"></div>
        <div><label class="label">{{ __('رقم الجهاز TID') }}</label><input name="terminal_id" class="input" required dir="ltr"></div>
        <div><label class="label">{{ __('رقم التاجر MID') }}</label><input name="merchant_id" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('المزود / البنك') }}</label><input name="provider" class="input" placeholder="{{ __('Geidea / NeoLeap / الراجحي') }}"></div>
        <div><label class="label">{{ __('الرقم التسلسلي') }}</label><input name="serial_number" class="input" dir="ltr"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
        <div class="fd-sec">{{ __('التسوية') }}</div>
        <div><label class="label">{{ __('الحساب التابع له (التسوية)') }}</label><select name="settlement_account_id" class="input" required>@foreach ($accounts->where('type', '!=', 'cash') as $a)<option value="{{ $a->id }}" @if ($a->branch_id && ! $a->all_branches) data-branch="{{ $a->branch_id }}" @endif>{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('مربوط بصندوق') }}</label><select name="cash_register_id" class="input"><option value="">—</option>@foreach ($branches as $b)@foreach ($b->cashRegisters as $r)<option value="{{ $r->id }}" data-branch="{{ $b->id }}">{{ $r->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">{{ __('عمولة البنك %') }}</label><input name="fee_percent" type="number" step="0.001" min="0" max="10" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('إيصال الشبكة') }}</label><select required name="receipt_print" class="input"><option value="terminal">{{ __('يطبعه جهاز الشبكة') }}</option><option value="pos">{{ __('من طابعة الفواتير الحرارية بعد الفاتورة') }}</option></select>
            <p class="mt-1 text-xs text-slate-500">{{ __('برقم الموافقة والبطاقة ورقم الجهاز، بنسختين للعميل والتاجر. أوقف طباعة الإيصال في جهاز الشبكة إن اخترت طابعة الفواتير.') }}</p></div>
        <div class="fd-sec">{{ __('الربط') }}</div>
        <div><label class="label">{{ __('طريقة الربط') }}</label><select required name="integration" class="input" data-on-open onchange="this.form.querySelectorAll('[data-integrated]').forEach(e => e.hidden = this.value !== 'integrated'); nearpayFields(this.form.driver)"><option value="manual">{{ __('يدوي (يُدخل الكاشير المبلغ)') }}</option><option value="integrated">{{ __('مربوط بالصندوق (ECR)') }}</option></select></div>
        <div data-integrated><label class="label">{{ __('مزود الربط') }}</label><select name="driver" class="input" data-on-open onchange="nearpayFields(this)"><option value="">—</option>@foreach (TerminalManager::available() as $k => $l)<option value="{{ $k }}">{{ __($l) }}@if (in_array($k, TerminalManager::SCREEN, true)) — {{ TerminalManager::softposReady($k) ? __('من خلف شاشة العميل') : __('من خلف شاشة العميل (لم يُفعَّل بعد)') }}@endif</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500" data-not-app>{{ __('هلا وشور باي: يلمس العميل بطاقته أو جواله خلف شاشة العميل (تطبيق لفين على أندرويد فيه NFC)، فلا يلزم IP ولا منفذ. وإن لم تكن الشاشة متصلة يختار الكاشير طريقة دفع أخرى.') }}</p></div>
        <div data-integrated data-not-app><label class="label">{{ __('IP الجهاز') }}</label><input name="connection[host]" class="input" dir="ltr" placeholder="127.0.0.1"><p class="mt-1 text-xs text-slate-500">{{ __('جيديا: عنوان وكيل WebECR على جهاز الكاشير (127.0.0.1). نيوليب: عنوان الجهاز في شبكة المحل إذا كان يدعم wss، وإلا فعنوان الوكيل المحلي.') }}</p></div>
        <div data-integrated data-not-app><label class="label">{{ __('المنفذ') }}</label><input name="connection[port]" type="number" class="input" dir="ltr" placeholder="6000"></div>
        <div data-integrated data-not-app class="flex items-center gap-2"><input type="hidden" name="connection[secure]" value="0"><input id="connSecure" name="connection[secure]" type="checkbox" value="1" class="size-4"><label for="connSecure" class="text-sm">{{ __('اتصال آمن (wss) — يلزم إذا كان المتصفح يتصل بعنوان غير 127.0.0.1') }}</label></div>
        <div data-integrated data-not-app><label class="label">{{ __('مفتاح API (إن كان سحابيًا)') }}</label><input name="connection[api_key]" type="password" class="input" dir="ltr" autocomplete="off" placeholder="{{ __('يبقى كما هو إذا تركته فارغًا') }}"></div>
        {{-- نير باي (TAS-4030): الدفع بالبطاقة على جوال الموظف عبر Terminal SDK --}}
        <div data-integrated data-app hidden class="sm:col-span-2 rounded-lg border border-slate-200 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ __('يقرّب العميل بطاقته أو جواله من جوال الموظف في تطبيق «لفين — الموظف» على أندرويد فيه NFC. رقم الجهاز TID من صفحة Terminals في لوحة نير باي، والجوال الذي لا يدعم NFC يُظهر للكاشير طرق الدفع الأخرى.') }}</div>
        <div data-integrated data-app hidden><label class="label">{{ __('بيئة حساب نير باي') }}</label><select name="connection[np_env]" class="input">@foreach (\App\Payments\Terminals\NearPay::ENVIRONMENTS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-integrated data-app hidden><label class="label">{{ __('دخول الجهاز') }}</label><select name="connection[np_login]" class="input" onchange="nearpayFields(this.form.driver)">@foreach (\App\Payments\Terminals\NearPay::LOGINS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('التلقائي يوقّع الخادم دخول الجهاز فلا يحتاج الموظف شيئًا. وبرمز الجوال يُدعى الموظف إلى الجهاز من لوحة نير باي أولًا.') }}</p></div>
        <div data-integrated data-app data-jwt hidden><label class="label">{{ __('نوع لوحة نير باي') }}</label><select name="connection[np_owner]" class="input">@foreach (\App\Payments\Terminals\NearPay::OWNERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-integrated data-app data-jwt hidden><label class="label">{{ __('معرّف اللوحة (Client Key أو Merchant UUID)') }}</label><input name="connection[np_uuid]" class="input" dir="ltr" autocomplete="off"></div>
        <div data-integrated data-app data-jwt hidden class="sm:col-span-2"><label class="label">{{ __('مفتاح توقيع JWT (pos_key.pem)') }}</label><textarea name="connection[np_key]" rows="3" class="input font-mono text-xs" dir="ltr" autocomplete="off" spellcheck="false" placeholder="{{ __('يبقى كما هو إذا تركته فارغًا') }}"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('من صفحة Credentials في لوحة نير باي (زر Generate). يُحفظ مشفّرًا ولا يُرسل إلى الجوال.') }}</p></div>
    </x-form-dialog>


    <script>
        // حقول نير باي تظهر له وحده، وعنوان الجهاز ومنفذه لا يلزمانه (TAS-4030)
        function nearpayFields(select) {
            const f = select.form, app = select.value === 'nearpay', integrated = f.integration.value === 'integrated', jwt = f.elements['connection[np_login]'].value === 'jwt';
            f.querySelectorAll('[data-app]').forEach(e => e.hidden = !integrated || !app || (e.hasAttribute('data-jwt') && !jwt));
            f.querySelectorAll('[data-not-app]').forEach(e => e.hidden = !integrated || app);
        }
        // يعرض خيارات الفرع المختار فقط في القوائم التابعة
        function filterByBranch(select) {
            select.form.querySelectorAll('option[data-branch]').forEach(o => o.hidden = o.dataset.branch !== select.value);
            select.form.querySelectorAll('select').forEach(s => { if (s.selectedOptions[0]?.hidden) s.value = [...s.options].find(o => !o.hidden)?.value ?? ''; });
        }
    </script>
</x-layouts.app>
