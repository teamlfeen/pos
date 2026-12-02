@php
    use App\Models\ProductReview;
    use App\Services\ProductReviews;
    $tz = config('app.display_timezone');
    $many = $stores->count() > 1;
    $tabs = App\Http\Controllers\ProductReviewController::TABS;
    $editDays = [0 => __('لا يُعدَّل'), 7 => __(':n أيام', ['n' => 7]), 14 => __(':n يومًا', ['n' => 14]), 30 => __(':n يومًا', ['n' => 30]), 90 => __(':n يومًا', ['n' => 90])];
    $delays = [2 => __('ساعتان'), 24 => __('يوم واحد'), 48 => __('يومان'), 72 => __(':n أيام', ['n' => 3]), 168 => __('أسبوع')];
@endphp
<x-layouts.app :title="__('التقييمات')" :subtitle="__('تقييمات المشترين الموثّقين لمنتجاتك بعد اكتمال طلباتهم. انشرها أو أخفها، ورد عليها لتظهر تحتها في صفحة المنتج.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتجر الإلكتروني') }}</a>
        @foreach ($stores as $s)
            @php $act = route('online-stores.reviews.settings', $s); @endphp
            <button type="button" class="btn btn-ghost" data-review-settings onclick='openForm("dlg-reviews", @json(ProductReviews::settings($s)), @json($act))'>{{ $many ? __('إعدادات :store', ['store' => $s->name]) : __('الإعدادات') }}</button>
        @endforeach
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <x-stat :label="__('متوسط التقييم')" :value="$avg !== null ? number_format($avg, 1).' / 5' : '—'" :hint="__(':n تقييم منشور', ['n' => $published])" />
        <x-stat :label="__('بانتظار المراجعة')" :value="$counts['pending'] ?? 0" />
        <x-stat :label="__('آخر 7 أيام')" :value="$week" :hint="__('تقييمات جديدة')" />
    </div>

    <div class="mb-3 flex flex-wrap gap-2" role="tablist">
        @foreach ($tabs as $k => $label)
            <a href="{{ route('online-stores.reviews', ['tab' => $k] + request()->only('store', 'q', 'stars')) }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k]) data-review-tab="{{ $k }}">{{ __($label) }} <span class="tabular-nums opacity-70">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $q }}" class="input w-full !py-1.5 sm:w-64" placeholder="{{ __('بحث بالمنتج أو العميل أو النص') }}" aria-label="{{ __('بحث') }}">
        <select name="stars" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('النجوم') }}">
            <option value="">{{ __('كل النجوم') }}</option>
            @for ($s = 5; $s >= 1; $s--)<option value="{{ $s }}" @selected($stars === $s)>{{ str_repeat('★', $s) }}</option>@endfor
        </select>
        @if ($many)
            <select name="store" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('المتجر') }}">
                <option value="">{{ __('كل المتاجر') }}</option>
                @foreach ($stores as $s)<option value="{{ $s->id }}" @selected($store?->id === $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        @endif
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
    </form>

    <div class="space-y-3" data-reviews>
        @forelse ($rows as $r)
            <article class="card" data-review-row="{{ $r->public_id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        @php $thumb = $r->product?->thumbUrl(); @endphp
                        <span class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 dark:bg-slate-800">@if ($thumb)<img src="{{ $thumb }}" alt="" class="h-full w-full object-cover" loading="lazy">@else<x-icon name="box" class="size-5 text-slate-400" />@endif</span>
                        <div class="min-w-0">
                            <div class="truncate font-semibold">@if ($r->product)<a href="{{ route('products.show', $r->product) }}" class="hover:underline">{{ $r->product->label() }}</a>@else — @endif
                                @if ($r->variant)<span class="text-sm font-normal text-slate-500">· {{ $r->variant->variantLabel() }}</span>@endif</div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                                <span class="text-sm text-slate-900 dark:text-white" aria-label="{{ __(':n من 5', ['n' => $r->rating]) }}">{{ str_repeat('★', $r->rating) }}<span class="text-slate-300 dark:text-slate-600">{{ str_repeat('★', 5 - $r->rating) }}</span></span>
                                <span>@if ($r->party)<a href="{{ route('parties.show', $r->party) }}" class="hover:underline">{{ $r->author }}</a>@else{{ $r->author }}@endif</span>
                                @if ($r->order)<span>· <a href="{{ route('online-orders.show', $r->order) }}" class="hover:underline" dir="ltr">{{ $r->order->number }}</a></span>@endif
                                <span class="tabular-nums">· {{ $r->created_at->timezone($tz)->format('Y-m-d H:i') }}</span>
                                @if ($r->edited_at)<span>· {{ __('معدَّل') }}</span>@endif
                                @if ($many)<span>· {{ $stores[$r->online_store_id]->name ?? '' }}</span>@endif
                            </div>
                        </div>
                    </div>
                    <span class="{{ ProductReview::TONES[$r->status] }}">{{ __(ProductReview::STATUSES[$r->status]) }}</span>
                </div>
                @if ($r->body)<p dir="auto" class="mt-3 whitespace-pre-line text-sm leading-6">{{ $r->body }}</p>@endif
                @if ($r->photo)<a data-preview href="{{ route('online-stores.reviews.photo', $r) }}" target="_blank" rel="noopener" class="mt-3 inline-block"><img src="{{ route('online-stores.reviews.photo', $r) }}" alt="{{ __('صورة من العميل') }}" class="h-20 w-20 rounded-lg object-cover" loading="lazy"></a>@endif
                @if ($r->reply)
                    <div class="mt-3 rounded-lg border-s-2 border-slate-900 bg-slate-50 p-3 text-sm dark:border-white dark:bg-slate-800/60" data-reply>
                        <div class="mb-1 text-xs text-slate-500">{{ __('ردك') }} · {{ $r->replied_at?->timezone($tz)->format('Y-m-d') }}</div>
                        <p dir="auto" class="whitespace-pre-line">{{ $r->reply }}</p>
                    </div>
                @endif
                <div class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                    @if ($r->status !== 'published')
                        <form method="POST" action="{{ route('online-stores.reviews.status', $r) }}">@csrf<input type="hidden" name="status" value="published"><button class="btn btn-primary !py-1.5 text-sm" data-publish>{{ __('نشر') }}</button></form>
                    @endif
                    @if ($r->status !== 'hidden')
                        <form method="POST" action="{{ route('online-stores.reviews.status', $r) }}">@csrf<input type="hidden" name="status" value="hidden"><button class="btn btn-ghost !py-1.5 text-sm" data-hide>{{ __('إخفاء') }}</button></form>
                    @endif
                    <button type="button" class="btn btn-ghost !py-1.5 text-sm" data-reply-open onclick='openForm("dlg-reply", @json(['reply' => $r->reply ?? '']), @json(route('online-stores.reviews.reply', $r)), "POST")'>{{ $r->reply ? __('تعديل الرد') : __('الرد') }}</button>
                </div>
            </article>
        @empty
            <div class="card"><x-empty>{{ $tab === 'pending' ? __('لا توجد تقييمات بانتظار المراجعة') : __('لا توجد تقييمات بعد') }}</x-empty></div>
        @endforelse
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>

    <x-form-dialog id="dlg-reply" :label="__('الرد على التقييم')" :action="'#'">
        <div class="sm:col-span-2"><label class="label" for="rv-reply">{{ __('ردك') }}</label>
            <textarea id="rv-reply" name="reply" rows="4" maxlength="1000" class="input" placeholder="{{ __('شكرًا لتقييمك…') }}"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('يظهر ردك تحت التقييم في صفحة المنتج باسم المتجر. اتركه فارغًا لحذف الرد.') }}</p></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-reviews" :label="__('إعدادات التقييمات')" :action="'#'">
        <label class="flex items-start gap-3 sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" class="mt-1"><span><span class="font-semibold">{{ __('تقييم المنتجات في المتجر') }}</span><span class="block text-xs text-slate-500">{{ __('قسم التقييمات في صفحة المنتج، ورابط التقييم للعميل بعد اكتمال طلبه.') }}</span></span></label>
        <label class="flex items-start gap-3 sm:col-span-2"><input type="hidden" name="auto" value="0"><input type="checkbox" name="auto" value="1" class="mt-1"><span><span class="font-semibold">{{ __('النشر التلقائي') }}</span><span class="block text-xs text-slate-500">{{ __('يُنشر التقييم فور إرساله، وإلا ينتظر موافقتك هنا.') }}</span></span></label>
        <label class="flex items-start gap-3 sm:col-span-2"><input type="hidden" name="photos" value="0"><input type="checkbox" name="photos" value="1" class="mt-1"><span><span class="font-semibold">{{ __('صورة مع التقييم') }}</span><span class="block text-xs text-slate-500">{{ __('يرفق العميل صورة للمنتج مع تقييمه.') }}</span></span></label>
        <label class="flex items-start gap-3 sm:col-span-2"><input type="hidden" name="request" value="0"><input type="checkbox" name="request" value="1" class="mt-1"><span><span class="font-semibold">{{ __('رسالة طلب التقييم') }}</span><span class="block text-xs text-slate-500">{{ __('رسالة نصية للعميل فيها رابط التقييم، مرة واحدة لكل طلب.') }}</span></span></label>
        <div><label class="label" for="rv-delay">{{ __('تُرسل الرسالة بعد اكتمال الطلب بـ') }}</label>
            <select id="rv-delay" name="delay" class="input" required>@foreach ($delays as $h => $label)<option value="{{ $h }}">{{ $label }}</option>@endforeach</select></div>
        <div><label class="label" for="rv-edit">{{ __('مدة تعديل التقييم') }}</label>
            <select id="rv-edit" name="edit_days" class="input" required>@foreach ($editDays as $d => $label)<option value="{{ $d }}">{{ $label }}</option>@endforeach</select></div>
    </x-form-dialog>
</x-layouts.app>
