@php
    use App\Models\Cheque;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $today = now($tz)->startOfDay();
    $canCash = auth()->user()->can('manage-cash');
    $in = $dir === 'in';
    $labels = $in ? Cheque::STATUSES : Cheque::OUT_STATUSES;
@endphp
<x-layouts.app title="الشيكات" subtitle="الشيكات المستلمة من العملاء والصادرة للموردين: تُسجل بسند قبض/صرف بطريقة «شيك»، تبقى تحت التحصيل حتى تاريخ الاستحقاق، ثم تُحصّل في البنك أو تُسجل مرتدة فيعود المبلغ على الطرف.">
    @if ($canCash)
        <x-slot:actions>
            @can('reports')<a href="{{ route('reports.show', 'cheques-maturity') }}" class="btn btn-ghost">تقرير الاستحقاق</a>@endcan
            <a href="{{ route('vouchers.index', ['type' => 'out']) }}" class="btn btn-ghost">+ شيك صادر لمورد</a>
            <a href="{{ route('vouchers.index', ['type' => 'in']) }}" class="btn btn-primary">+ شيك مستلم من عميل</a>
        </x-slot:actions>
    @endif

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="شيكات مستلمة تحت التحصيل" :value="$summary['in']->sum" money :hint="$summary['in']->count.' شيك'.($summary['held']->count ? ' · '.$summary['held']->count.' مع المحصّلين' : '').($summary['bounced'] ? ' · '.$summary['bounced'].' مرتد هذا الشهر' : '')" />
 <x-stat label="مستلمة تستحق خلال 7 أيام أو فات استحقاقها" :value="$summary['in_due']->sum" money :tone="$summary['in_due']->count ? 'warn' : null" :hint="$summary['in_due']->count.' شيك — جهّزها للإيداع'" />
        <x-stat label="شيكات صادرة لم تُصرف" :value="$summary['out']->sum" money :hint="$summary['out']->count.' شيك'" />
        <x-stat label="صادرة تستحق خلال 7 أيام أو فات استحقاقها" :value="$summary['out_due']->sum" money :tone="$summary['out_due']->count ? 'warn' : null" :hint="$summary['out_due']->count.' شيك — تأكد من رصيد البنك'" />
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (['in' => 'المستلمة من العملاء', 'out' => 'الصادرة للموردين'] as $k => $l)
                <a href="{{ route('cheques.index', ['dir' => $k] + request()->except('dir', 'page')) }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $dir === $k, 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => $dir !== $k])>{{ $l }}</a>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach ($labels + ['all' => 'الكل'] as $k => $l)
                <a href="{{ route('cheques.index', ['status' => $k] + request()->except('status', 'page')) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $status === $k, 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => $status !== $k])>{{ $l }}</a>
            @endforeach
        </div>
    </div>

    @if ($in && $holders->isNotEmpty())
        <div class="card mb-4">
            <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="font-semibold">أوراق شيكات مع المحصّلين</h3>
                <p class="text-xs text-slate-500">استلمها في المكتب قبل الإيداع — لا يُحصَّل الشيك وورقته ما زالت مع المحصّل.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($holders as $h)
                    <div class="flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700">
                        <a href="{{ route('cheques.index', ['dir' => 'in', 'status' => 'pending', 'holder_id' => $h->user?->id]) }}" class="hover:underline">
                            <div class="font-medium">{{ $h->user?->name }}</div>
                            <div class="text-xs text-slate-500">{{ $h->count }} {{ $h->count === 1 ? 'شيك' : 'شيكات' }} · <bdi dir="ltr" class="tabular-nums">{{ $f($h->sum) }}</bdi></div>
                        </a>
                        @if ($canCash)
                            <form method="POST" action="{{ route('cheques.receive') }}" onsubmit="return confirm('استلام {{ $h->count }} ورقة شيك من {{ $h->user?->name }} في المكتب؟')">
                                @csrf <input type="hidden" name="holder_id" value="{{ $h->user?->id }}">
                                <button class="btn btn-primary !px-3 !py-1.5 text-sm">استلام الكل</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if (! $in)
        <div class="card mb-4">
            <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="font-semibold">دفاتر الشيكات</h3>
                @if ($canCash)<button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="openForm('dlg-book')">+ دفتر جديد</button>@endif
            </div>
            @forelse ($books as $b)
                @php $left = $b->remaining(); $used = (int) $b->last_number - (int) $b->first_number + 1 - $left; $size = (int) $b->last_number - (int) $b->first_number + 1; @endphp
                <div @class(['flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 py-2 text-sm first-of-type:border-0 dark:border-slate-800', 'opacity-60' => ! $b->is_active])>
                    <div class="min-w-40 flex-1"><div class="font-medium">{{ $b->account?->name }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $b->format((int) $b->first_number) }} – {{ $b->format((int) $b->last_number) }}</div></div>
                    <div class="w-40"><div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full bg-slate-900 dark:bg-white" style="width: {{ round(100 * $used / max(1, $size)) }}%"></div></div>
                        <div @class(['mt-1 text-xs', 'font-semibold text-amber-600' => $b->is_active && $left <= 5, 'text-slate-500' => ! ($b->is_active && $left <= 5)])>{{ $left ? 'متبقٍ '.$left.' ورقة · التالي '.$b->format((int) $b->next_number) : 'انتهى الدفتر' }}</div></div>
                    <span class="badge">{{ $b->is_active ? 'فعّال' : 'موقوف' }}</span>
                    @if ($canCash && $left)<form method="POST" action="{{ route('cheques.books.toggle', $b) }}">@csrf<button class="text-xs hover:underline">{{ $b->is_active ? 'إيقاف' : 'تفعيل' }}</button></form>@endif
                </div>
            @empty
                <p class="text-sm text-slate-500">سجّل دفتر الشيكات لكل حساب بنكي، وسند الصرف بشيك يأخذ رقم الورقة التالية تلقائيًا.</p>
            @endforelse
        </div>
    @endif

    <x-filter-bar search="رقم الشيك، البنك، الطرف، الجوال" :keep="['dir' => $dir, 'status' => $status]">
        <div><label class="label !text-xs" for="cf-due">الاستحقاق</label><select id="cf-due" name="due" class="input !w-40">
            @foreach (['' => 'كل التواريخ', 'overdue' => 'حلّ تاريخه', 'week' => 'خلال 7 أيام'] as $k => $l)<option value="{{ $k }}" @selected(request('due', '') === $k)>{{ $l }}</option>@endforeach
        </select></div>
        @if ($in)
            <div><label class="label !text-xs" for="cf-holder">الورقة</label><select id="cf-holder" name="holder" class="input !w-40">
                @foreach (['' => 'الكل', 'collector' => 'مع المحصّلين'] as $k => $l)<option value="{{ $k }}" @selected(request('holder', '') === $k)>{{ $l }}</option>@endforeach
            </select></div>
        @endif
    </x-filter-bar>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>الشيك</th><th>الاستحقاق</th><th>{{ $in ? 'العميل' : 'المورد' }}</th><th>السند</th><th>الحالة</th><th class="text-end">المبلغ</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $c)
                @php $days = (int) $today->diffInDays($c->due_date, false); @endphp
                <tr @class(['opacity-60' => $c->status === 'cancelled' || ($c->status === 'bounced' && $c->representation)])>
                    <td class="whitespace-nowrap"><div class="font-medium tabular-nums" dir="ltr">{{ $c->number }}</div><div class="text-xs text-slate-500">{{ $c->bank_name }} · {{ $c->branch?->code }}</div></td>
                    <td class="whitespace-nowrap tabular-nums"><bdi dir="ltr">{{ $c->due_date->format('Y-m-d') }}</bdi>
                        @if ($c->status === 'pending')<div @class(['text-xs', 'font-semibold text-rose-600' => $days < 0, 'font-semibold text-amber-600' => $days >= 0 && $days <= 7, 'text-slate-500' => $days > 7])>{{ $days < 0 ? 'متأخر '.abs($days).' يوم' : ($days === 0 ? 'يستحق اليوم' : 'بعد '.$days.' يوم') }}</div>@endif</td>
                    <td class="min-w-32">@if ($c->party)<a href="{{ route('parties.show', $c->party) }}" class="font-medium hover:underline">{{ $c->party->name }}</a>@if ($c->party->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $c->party->phone }}</div>@endif @endif</td>
                    <td class="whitespace-nowrap text-sm">@if ($c->voucher)<a href="{{ route('vouchers.show', $c->voucher) }}" target="_blank" class="hover:underline" dir="ltr">{{ $c->voucher->voucher_number }}</a><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $c->voucher->created_at->timezone($tz)->format('Y-m-d') }}</bdi></div>@endif</td>
                    <td class="min-w-36 text-sm">
                        <span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $c->status === 'collected'])>{{ $c->statusLabel() }}</span>
                        @if ($c->status === 'collected')<div class="mt-1 text-xs text-slate-500">{{ $c->bankAccount?->name }} · <bdi dir="ltr">{{ $c->settled_on?->format('Y-m-d') }}</bdi>@if ($c->transfer) · <a href="{{ route('account-transfers.voucher', $c->transfer) }}" target="_blank" class="hover:underline" dir="ltr">{{ $c->transfer->number }}</a>@endif</div>@endif
                        @if ($c->status === 'bounced')<div class="mt-1 text-xs text-rose-600">{{ $c->bounce_reason }}</div>@if ($c->representation)<div class="text-xs text-slate-500">أُعيد تقديمه ({{ $c->representation->statusLabel() }})</div>@endif @endif
                        @if ($c->representedFrom)<div class="mt-1 text-xs text-slate-500">إعادة تقديم بعد ارتداد</div>@endif
                        @if ($c->isWithCollector())<div class="mt-1 text-xs font-semibold text-amber-600">الورقة مع المحصّل {{ $c->holder?->name }}</div>
                        @elseif ($c->holder_id)<div class="mt-1 text-xs text-slate-500">من {{ $c->holder?->name }} · استلمها {{ $c->receivedBy?->name }} <bdi dir="ltr">{{ $c->received_at?->timezone($tz)->format('m-d H:i') }}</bdi></div>@endif
                    </td>
                    <td @class(['whitespace-nowrap text-end font-semibold tabular-nums', 'line-through' => in_array($c->status, ['cancelled', 'bounced'], true)]) dir="ltr">{{ $f($c->amount) }}</td>
                    <td class="whitespace-nowrap text-sm">
                        @if ($canCash && ! $in && in_array($c->status, ['pending', 'collected'], true))
                            <a href="{{ route('cheques.print', $c) }}" target="_blank" class="me-2 font-medium hover:underline">طباعة الشيك</a>
                        @endif
                        @if ($canCash && $c->status === 'pending' && $c->isWithCollector())
                            <form method="POST" action="{{ route('cheques.receive') }}" class="me-2 inline">@csrf <input type="hidden" name="ids[]" value="{{ $c->id }}"><button class="font-medium hover:underline">استلام الورقة</button></form>
                        @elseif ($canCash && $c->status === 'pending')
                            <button type="button" class="me-2 font-medium hover:underline" onclick='chqOpen("dlg-collect", {{ json_encode(route('cheques.collect', $c)) }}, {{ json_encode($c->number.' — '.$c->party?->name.' — '.$f($c->amount)) }})'>{{ $in ? 'تحصيل' : 'تم الصرف' }}</button>
                        @endif
                        @if ($canCash && $in && $c->status === 'bounced' && ! $c->representation)
                            <button type="button" class="font-medium hover:underline" onclick='chqOpen("dlg-represent", {{ json_encode(route('cheques.represent', $c)) }}, {{ json_encode($c->number.' — '.$c->party?->name.' — '.$f($c->amount)) }})'>إعادة تقديم</button>
                        @endif
                        @if ($canCash && in_array($c->status, ['pending', 'collected'], true))
                            <button type="button" class="text-rose-600 hover:underline" onclick='chqOpen("dlg-bounce", {{ json_encode(route('cheques.bounce', $c)) }}, {{ json_encode($c->number.' — '.$c->party?->name.' — '.$f($c->amount)) }})'>ارتداد</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-8 text-center text-slate-500">لا توجد شيكات {{ $status === 'all' ? '' : '«'.($labels[$status] ?? '').'»' }}. الشيك يُسجل من سند قبض أو صرف بطريقة «شيك».</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
        <p class="mt-3 text-xs text-slate-500">رصيد حساب «{{ \App\Models\FinancialAccount::CHEQUE_TYPES[$in ? 'cheque_in' : 'cheque_out'] }}»: <bdi dir="ltr" class="tabular-nums">{{ $f(abs((float) $holding[$dir])) }}</bdi> — يطابق مجموع الشيكات {{ $in ? 'تحت التحصيل' : 'غير المصروفة' }}.</p>
    </div>

    @if ($canCash)
        <x-form-dialog id="dlg-collect" :label="$in ? 'تحصيل شيك في البنك' : 'تسجيل صرف شيك من البنك'" :action="'#'">
            <div class="sm:col-span-2 text-sm">الشيك: <b data-chq></b></div>
            <div><label class="label" for="cc-bank">{{ $in ? 'أُودع في حساب' : 'صُرف من حساب' }}</label><select id="cc-bank" name="bank_account_id" class="input" required>
                @foreach ($banks as $b)<option value="{{ $b->id }}">{{ $b->name }} ({{ $f($b->balance) }})</option>@endforeach
            </select></div>
            <div><label class="label" for="cc-date">تاريخ {{ $in ? 'التحصيل' : 'الصرف' }}</label><input id="cc-date" name="settled_on" type="date" class="input" required value="{{ now($tz)->toDateString() }}" max="{{ now($tz)->toDateString() }}" dir="ltr"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ $in ? 'يُسجل تحويل من «شيكات تحت التحصيل» إلى الحساب البنكي.' : 'يُسجل تحويل من الحساب البنكي إلى «شيكات صادرة» فيُقفل الالتزام.' }}</p>
        </x-form-dialog>

        <x-form-dialog id="dlg-book" label="دفتر شيكات جديد" :action="route('cheques.books.store')">
            <div class="sm:col-span-2"><label class="label" for="bk-acc">الحساب البنكي</label><select id="bk-acc" name="financial_account_id" class="input" required>
                @foreach ($banks->where('type', 'bank') as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
            </select></div>
            <div><label class="label" for="bk-first">رقم أول ورقة</label><input id="bk-first" name="first_number" class="input" required inputmode="numeric" pattern="[0-9]+" dir="ltr" value="{{ old('first_number') }}"></div>
            <div><label class="label" for="bk-leaves">عدد الأوراق</label><input id="bk-leaves" name="leaves" type="number" min="1" max="500" class="input" required dir="ltr" value="{{ old('leaves', 25) }}"></div>
            <div class="sm:col-span-2"><label class="label" for="bk-notes">ملاحظات</label><input id="bk-notes" name="notes" class="input" maxlength="255"></div>
        </x-form-dialog>

        <x-form-dialog id="dlg-represent" label="إعادة تقديم شيك مرتد" :action="'#'">
            <div class="sm:col-span-2 text-sm">الشيك: <b data-chq></b></div>
            <div><label class="label" for="cr-due">تاريخ الاستحقاق الجديد</label><input id="cr-due" name="due_date" type="date" class="input" required dir="ltr" value="{{ now($tz)->addDays(3)->toDateString() }}"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">يُسجل سند قبض جديد بالشيك نفسه فينقص رصيد العميل مرة أخرى، ويعود الشيك «تحت التحصيل» حتى يُحصَّل أو يرتد.</p>
        </x-form-dialog>

        <x-form-dialog id="dlg-bounce" label="تسجيل ارتداد شيك" :action="'#'">
            <div class="sm:col-span-2 text-sm">الشيك: <b data-chq></b></div>
            <div class="sm:col-span-2"><label class="label" for="cb-reason">سبب الارتداد</label><input id="cb-reason" name="reason" class="input" required maxlength="200" placeholder="مثال: عدم كفاية الرصيد / توقيع غير مطابق"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">يُلغى السند بحركة عكسية ويعود المبلغ على حساب {{ $in ? 'العميل (مستحق لنا)' : 'المورد (مستحق له)' }}. إذا كان الشيك محصّلًا يُعكس تحويل البنك أولًا.</p>
        </x-form-dialog>
        <script>
            function chqOpen(id, action, label) {
                openForm(id, {}, action, 'POST');
                document.querySelector('#' + id + ' [data-chq]').textContent = label;
                document.querySelector('#' + id + ' [data-title]').textContent = document.getElementById(id).dataset.label;
            }
        </script>
    @endif
</x-layouts.app>
