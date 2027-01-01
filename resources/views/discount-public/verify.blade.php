{{-- صفحة التحقق للشريك (TAS-2984، رابط سري لكل شريك): إدخال رقم البطاقة أو مسح رمزها، فتظهر حالتها ومزاياها السارية لدى الشريك،
     ثم تسجيل الاستخدام بقيمة الفاتورة والميزة والفرع، وقائمة استخدامات اليوم مع إلغاء ما أُدخل خطأً --}}
@extends('discount-public.layout', ['est' => $est, 'title' => __('التحقق من بطاقة الخصم').' — '.$partner->displayName(), 'noindex' => true])
@php $money = fn ($v) => number_format((float) $v, 2); $tz = config('app.display_timezone'); $state = $card?->state(); @endphp
@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center gap-3">
            @include('discount-public._logo', ['partner' => $partner, 'size' => 'size-12'])
            <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('التحقق من بطاقة الخصم') }}</div><h1 class="truncate font-bold">{{ $partner->displayName() }}</h1></div>
        </div>
        <form method="GET" class="mt-4 flex gap-2">
            <div class="relative min-w-0 flex-1"><input name="card" value="{{ $input }}" class="input w-full text-center tracking-widest tabular-nums" dir="ltr" inputmode="numeric" autocomplete="off" placeholder="0000 0000 0000 0000" aria-label="{{ __('رقم البطاقة') }}" data-cam-scan required autofocus></div>
            <button class="btn btn-primary">{{ __('تحقق') }}</button>
        </form>
    </section>

    @if ($input !== '' && ! $card)
        <p class="rounded-2xl border-2 border-rose-500 bg-white p-5 text-center font-bold text-rose-600 dark:bg-slate-900">{{ __('البطاقة غير موجودة في هذه الشبكة. تأكد من الرقم.') }}</p>
    @elseif ($card)
        <section @class(['rounded-2xl border-2 bg-white p-5 dark:bg-slate-900', 'border-emerald-500' => $state === 'active', 'border-rose-500' => $state !== 'active'])>
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0"><div class="text-lg font-bold">{{ $card->holder() }}</div><div class="text-sm text-slate-500">{{ $card->plan->displayName() }} · <span dir="ltr" class="tabular-nums">{{ $card->displayNumber() }}</span></div></div>
                <span @class(['shrink-0 rounded-full px-3 py-1 text-sm font-bold', 'bg-emerald-600 text-white' => $state === 'active', 'bg-rose-600 text-white' => $state !== 'active'])>{{ __(\App\Models\DiscountCard::STATUSES[$state]) }}</span>
            </div>
            <div class="mt-1 text-sm text-slate-500">{{ __('صالحة حتى') }} <span dir="ltr" class="tabular-nums">{{ $card->ends_on->format('Y-m-d') }}</span></div>
        </section>
        @if ($state === 'active')
            @if ($benefits->isEmpty())
                <p class="rounded-2xl border border-slate-200 bg-white p-5 text-center text-sm dark:border-slate-800 dark:bg-slate-900">{{ __('لا مزايا سارية لهذه البطاقة لديك الآن.') }}</p>
            @else
                <form method="POST" action="{{ route('discount.record', $token) }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">@csrf
                    <input type="hidden" name="card" value="{{ $card->number }}">
                    <fieldset><legend class="label">{{ __('الميزة') }}</legend>
                        <div class="space-y-2">
                            @foreach ($benefits as $i => $row)
                                @php $b = $row['benefit']; $off = $row['remaining'] === 0; @endphp
                                <label @class(['flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white', 'opacity-50' => $off])>
                                    <input type="radio" name="benefit" value="{{ $b->public_id }}" class="mt-1" data-type="{{ $b->type }}" @checked(old('benefit') ? old('benefit') === $b->public_id : ($i === 0 && ! $off)) @disabled($off) required>
                                    <div class="min-w-0 flex-1">@include('discount-public._benefit', ['b' => $b, 'cur' => $cur])
                                        @if ($row['remaining'] !== null)<div class="mt-1 text-xs font-semibold">{{ $off ? __('استُخدمت بالحد المسموح') : __('المتبقي: :n', ['n' => $row['remaining']]) }}</div>@endif</div>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="bill">{{ __('قيمة الفاتورة') }} ({{ $cur }})</label><input id="bill" name="bill" type="number" step="0.01" min="0.01" class="input tabular-nums" value="{{ old('bill') }}" required>@error('bill')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                        <div data-offer-only hidden><label class="label" for="discount">{{ __('قيمة الخصم للعرض') }} ({{ $cur }})</label><input id="discount" name="discount" type="number" step="0.01" min="0" class="input tabular-nums" value="{{ old('discount') }}"></div>
                        <div><label class="label" for="reference">{{ __('رقم فاتورتك') }}</label><input id="reference" name="reference" class="input" dir="ltr" maxlength="60" value="{{ old('reference') }}" @required($settings['require_reference'])>@error('reference')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                        @if ($partner->branches->count() > 1)
                            <div><label class="label" for="branch">{{ __('الفرع') }}</label><select id="branch" name="branch" class="input">@foreach ($partner->branches as $br)<option value="{{ $br->public_id }}">{{ $br->name }}</option>@endforeach</select></div>
                        @elseif ($br = $partner->branches->first())<input type="hidden" name="branch" value="{{ $br->public_id }}">@endif
                    </div>
                    @error('benefit')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    @error('card')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    <button class="btn btn-primary w-full">{{ __('تسجيل الخصم') }}</button>
                </form>
            @endif
        @endif
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-2 font-bold">{{ __('استخدامات اليوم') }}</h2>
        <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
            @forelse ($today as $u)
                <div @class(['flex items-center gap-3 py-2', 'opacity-50 line-through' => $u->voided_at])>
                    <div class="min-w-0 flex-1"><div class="truncate"><span dir="ltr" class="tabular-nums">•••• {{ substr($u->card->number, -4) }}</span> · {{ $u->benefit?->title }}</div>
                        <div class="text-xs text-slate-500"><span dir="ltr">{{ $u->created_at->timezone($tz)->format('H:i') }}</span>@if ($u->reference) · <span dir="ltr">{{ $u->reference }}</span>@endif</div></div>
                    <div class="shrink-0 text-end tabular-nums"><div class="font-semibold">−{{ $money($u->discount_amount) }}</div><div class="text-xs text-slate-500">{{ $money($u->bill_amount) }}</div></div>
                    @unless ($u->voided_at)
                        <form method="POST" action="{{ route('discount.void', [$token, $u->id]) }}" onsubmit="return confirm(@js(__('إلغاء هذا الاستخدام؟')))">@csrf<button class="btn btn-ghost !px-2 !py-1 !text-xs">{{ __('إلغاء') }}</button></form>
                    @endunless
                </div>
            @empty
                <p class="py-2 text-slate-500">{{ __('لا استخدامات اليوم.') }}</p>
            @endforelse
        </div>
    </section>
    <script>
        // العرض الخاص: الشريك يُدخل قيمة الخصم بنفسه
        document.querySelectorAll('input[name=benefit]').forEach((r) => r.addEventListener('change', sync));
        function sync() { const c = document.querySelector('input[name=benefit]:checked'); const box = document.querySelector('[data-offer-only]'); if (box) { box.hidden = c?.dataset.type !== 'offer'; box.querySelector('input').required = !box.hidden; } }
        sync();
    </script>
@endsection
