{{-- صفحة متابعة الشكوى (TAS-3766): الحالة ومراحلها، والردود العامة، والرد بمرفق، وتقييم الحل. بلا بيانات شخصية --}}
@php
    use App\Http\Controllers\ComplaintController as CC;
    use App\Models\Complaint;
    $tz = config('app.display_timezone');
    $step = ['new' => 0, 'open' => 1, 'waiting' => 1, 'resolved' => 2, 'closed' => 2][$c->status] ?? 0;
    $show = fn ($name) => route(app()->getLocale() === 'en' ? 'complaints.en.'.$name : 'complaints.'.$name, $c->token);
@endphp
<x-layouts.help :title="__('الشكوى :ref', ['ref' => $c->reference])" :switch="route(app()->getLocale() === 'en' ? 'complaints.show' : 'complaints.en.show', $c->token)" :search="false" :crumbs="[[__('الشكاوى'), CC::url('create')], [$c->reference, null]]">
    <section class="mx-auto max-w-3xl px-4 pt-8" data-complaint="{{ $c->status }}">
        @if (session('complaint_created'))
            <div class="mb-5 rounded-3xl bg-slate-950 p-5 text-white dark:bg-white dark:text-slate-950" data-complaint-created>
                <p class="text-lg font-extrabold">{{ __('سُجّلت شكواك') }}</p>
                <p class="mt-1 text-sm text-white/80 dark:text-slate-600">{{ __('احتفظ برقمها :ref. أرسلنا إليك رابط هذه الصفحة، ونرد خلال :hours ساعة.', ['ref' => $c->reference, 'hours' => \App\Models\Conversation::SLA_HOURS[$c->priority] ?? 24]) }}</p>
            </div>
        @endif
        @if (session('status'))<div class="mb-4 rounded-2xl border border-slate-950 px-4 py-2 text-sm dark:border-white" role="status">{{ session('status') }}</div>@endif

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm text-slate-500"><bdi dir="ltr" class="font-mono font-bold text-slate-950 dark:text-white" data-complaint-ref>{{ $c->reference }}</bdi> · {{ $c->typeName() }}</p>
                <h1 class="mt-1 text-2xl font-extrabold text-slate-950 sm:text-3xl dark:text-white" dir="auto">{{ $c->subject }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('قُدّمت :at', ['at' => $c->verified_at->timezone($tz)->format('Y-m-d H:i')]) }}@if ($c->store) · {{ __('المتجر: :store', ['store' => $c->store->name]) }}@endif</p>
            </div>
            <span @class(['badge shrink-0 !px-3 !py-1 text-sm', 'badge-good' => in_array($c->status, ['resolved', 'closed'], true), 'badge-warn' => $c->status === 'waiting'])>{{ __(Complaint::STATUSES[$c->status][1]) }}</span>
        </div>

        <ol class="mt-6 grid grid-cols-3 gap-2 text-xs sm:text-sm" data-complaint-progress="{{ $step }}">
            @foreach ([__('استُلمت'), __('قيد المعالجة'), __('حُلّت')] as $i => $s)
                <li class="flex flex-col gap-1.5">
                    <span @class(['h-1.5 rounded-full', 'bg-slate-950 dark:bg-white' => $i <= $step, 'bg-slate-200 dark:bg-slate-800' => $i > $step])></span>
                    <span @class(['font-bold' => $i === $step, 'text-slate-500' => $i !== $step])>{{ $s }}</span>
                </li>
            @endforeach
        </ol>
        @if ($c->status === 'waiting')<p class="mt-3 rounded-2xl bg-slate-50 px-4 py-2 text-sm font-semibold dark:bg-slate-900" data-complaint-waiting>{{ __('ينتظر فريق المنصة ردك لإكمال المعالجة.') }}</p>@endif

        <div class="mt-6 space-y-3" data-complaint-thread>
            <article class="rounded-3xl border border-slate-200 p-4 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-500">{{ __('شكواك') }}</p>
                <p class="mt-1 whitespace-pre-line" dir="auto">{{ $c->body }}</p>
            </article>
            @foreach ($c->messages as $m)
                @if ($m->author === 'system')
                    <p class="text-center text-xs text-slate-500" data-complaint-event>{{ __('تغيّرت الحالة إلى «:status»', ['status' => __(Complaint::STATUSES[\Illuminate\Support\Str::after((string) $m->body, 'status:')][1] ?? '')]) }} · {{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</p>
                    @continue
                @endif
                <article @class(['rounded-3xl p-4', 'border border-slate-200 dark:border-slate-800' => $m->author === 'complainant', 'bg-slate-50 dark:bg-slate-900/70' => $m->author === 'platform']) data-complaint-msg="{{ $m->author }}">
                    <p class="text-xs font-semibold text-slate-500">{{ $m->author === 'platform' ? __('فريق :app', ['app' => \App\Support\Brand::name()]) : __('أنت') }} · {{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</p>
                    @if ($m->body)<p class="mt-1 whitespace-pre-line" dir="auto">{{ $m->body }}</p>@endif
                    @if ($m->files)
                        <ul class="mt-2 flex flex-wrap gap-2 text-sm">@foreach ($m->files as $n => $f)<li><a href="{{ route(app()->getLocale() === 'en' ? 'complaints.en.file' : 'complaints.file', [$c->token, $m->id, $n]) }}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 hover:border-slate-950 dark:border-slate-700 dark:hover:border-white"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 7.5l-6.4 6.4a2 2 0 102.8 2.8l6.4-6.4a4 4 0 10-5.7-5.7L5.9 11a6 6 0 108.5 8.5l5.1-5.1"/></svg><bdi class="max-w-[14rem] truncate">{{ $f['name'] }}</bdi></a></li>@endforeach</ul>
                    @endif
                </article>
            @endforeach
        </div>

        @if ($c->status !== 'closed')
            <form method="POST" action="{{ $show('reply') }}" enctype="multipart/form-data" class="mt-6 space-y-3 rounded-3xl border border-slate-200 p-4 dark:border-slate-800" data-complaint-reply>
                @csrf
                <label class="label" for="r-body">{{ $c->status === 'resolved' ? __('لم تُحل المشكلة؟ اكتب لنا') : __('أضف ردًا أو معلومة') }}</label>
                <textarea id="r-body" name="body" rows="3" maxlength="5000" class="input">{{ old('body') }}</textarea>
                @error('body')<p class="text-sm font-semibold" role="alert">{{ $message }}</p>@enderror
                @error('files.*')<p class="text-sm font-semibold" role="alert">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center gap-3">
                    <input name="files[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input !w-auto max-w-full text-sm" aria-label="{{ __('المرفقات') }}">
                    <button class="btn btn-primary ms-auto !rounded-full">{{ __('إرسال') }}</button>
                </div>
            </form>
        @endif

        @if ($c->canRate())
            <form method="POST" action="{{ $show('rate') }}" class="mt-6 rounded-3xl bg-slate-50 p-5 dark:bg-slate-900/60" data-complaint-rate>
                @csrf
                <p class="font-extrabold">{{ __('كيف كانت معالجة شكواك؟') }}</p>
                <div class="mt-3 flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('التقييم') }}">
                    @foreach ([1 => __('سيئة'), 2 => __('ضعيفة'), 3 => __('لا بأس بها'), 4 => __('جيدة'), 5 => __('ممتازة')] as $v => $l)
                        <label class="cursor-pointer rounded-full border border-slate-300 bg-white px-4 py-2 text-sm has-[:checked]:border-slate-950 has-[:checked]:bg-slate-950 has-[:checked]:text-white dark:border-slate-700 dark:bg-slate-950 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-950"><input type="radio" name="rating" value="{{ $v }}" required class="sr-only">{{ $v }} · {{ $l }}</label>
                    @endforeach
                </div>
                <textarea name="note" rows="2" maxlength="500" class="input mt-3" placeholder="{{ __('ملاحظة تساعدنا على التحسين (اختياري)') }}"></textarea>
                <button class="btn btn-primary mt-3 !rounded-full">{{ __('إرسال التقييم') }}</button>
            </form>
        @elseif ($c->rating)
            <p class="mt-6 rounded-3xl bg-slate-50 p-4 text-sm dark:bg-slate-900/60" data-complaint-rated>{{ __('قيّمت المعالجة :n من 5. شكرًا لك.', ['n' => $c->rating]) }}</p>
        @endif
    </section>
</x-layouts.help>
