{{-- أخبار المنصة (TAS-3767): ما يكتبه فريق المنصة للتجار، ويظهر في تبويب «الأخبار» بصندوق الدعم مع نقطة «جديد» حتى يقرأه كل مستخدم --}}
@php
    $N = \App\Models\PlatformNews::class;
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $canManage = (bool) auth('platform')->user()?->allows('help_center', 'manage');
@endphp
<x-layouts.admin title="أخبار المنصة" subtitle="المزايا الجديدة والتحديثات والعروض التي تصل التجار في صندوق الدعم داخل لوحتهم، مع عدد من قرأ كل خبر.">
    <x-slot:actions>
        <a href="{{ route('admin.help.index') }}" class="btn btn-ghost">{{ __('مركز المساعدة') }}</a>
        @if ($canManage)<button type="button" class="btn btn-primary" onclick='openForm("dlg-news", {tag: "feature", is_published: true})'>{{ __('+ خبر') }}</button>@endif
    </x-slot:actions>

    <section class="card overflow-x-auto p-0" data-news-list>
        <table class="table">
            <thead><tr><th>{{ __('الخبر') }}</th><th>{{ __('الوسم') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('قرأه') }}</th><th>{{ __('وقت النشر') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($news as $n)
                <tr>
                    <td class="min-w-72">
                        <div class="flex items-center gap-3">
                            @if ($n->image_path)<img src="{{ route('admin.help.news.image', $n->id) }}" alt="" class="size-12 shrink-0 rounded-lg object-cover">@else<span class="grid size-12 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-400 dark:bg-slate-800">—</span>@endif
                            <div class="min-w-0">
                                <p class="truncate font-semibold">{{ $n->title }}</p>
                                <p class="truncate text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($n->body, 90) }}</p>
                                @if ($n->title_en)<p class="truncate text-xs text-slate-400" dir="ltr">{{ $n->title_en }}</p>@endif
                            </div>
                        </div>
                    </td>
                    <td><span class="badge">{{ $n->tagLabel() }}</span></td>
                    <td>
                        @if (! $n->is_published)<span class="badge">{{ __('مسودة') }}</span>
                        @elseif ($n->published_at?->isFuture())<span class="badge">{{ __('مجدول') }}</span>
                        @else<span class="badge border-slate-900 dark:border-white">{{ __('منشور') }}</span>@endif
                    </td>
                    <td class="text-end tabular-nums">{{ number_format($n->reads_count) }}</td>
                    <td class="whitespace-nowrap text-sm text-slate-500" dir="ltr">{{ $n->published_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($canManage)
                            @php $d = $n->only(['title', 'title_en', 'body', 'body_en', 'tag', 'link_url', 'is_published']) + ['published_at' => $n->published_at?->timezone($tz)->format('Y-m-d\TH:i')]; @endphp
                            <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" onclick='openForm("dlg-news", @json($d), @json(route('admin.help.news.update', $n->id)))'>{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('admin.help.news.destroy', $n->id) }}" class="inline" onsubmit="return confirm(@js(__('حذف هذا الخبر؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('حذف') }}</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-6 py-14 text-center">
                    <p class="font-semibold">{{ __('لا أخبار بعد') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('اكتب أول خبر عن ميزة جديدة، وسيظهر للتجار في صندوق الدعم مع نقطة «جديد».') }}</p>
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-3">{{ $news->links() }}</div>

    @if ($canManage)
        <x-form-dialog id="dlg-news" :label="__('خبر')" :action="route('admin.help.news.store')" multipart wide :tabs="true">
            <div class="fd-sec">{{ __('المحتوى') }}</div>
            <div class="sm:col-span-2"><label class="label" for="nw-title">{{ __('العنوان') }}</label><input id="nw-title" name="title" class="input" required maxlength="160"></div>
            <div class="sm:col-span-2"><label class="label" for="nw-body">{{ __('النص') }}</label><textarea id="nw-body" name="body" class="input min-h-28" required maxlength="3000"></textarea></div>
            <div><label class="label" for="nw-tag">{{ __('الوسم') }}</label><select id="nw-tag" name="tag" class="input" required>@foreach ($N::TAGS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="nw-link">{{ __('رابط «اعرف أكثر» (اختياري)') }}</label><input id="nw-link" name="link_url" type="url" class="input" maxlength="500" dir="ltr" placeholder="https://"></div>
            <div class="sm:col-span-2"><label class="label" for="nw-image">{{ __('الصورة (اختياري)') }}</label><input id="nw-image" name="image" type="file" accept=".jpg,.jpeg,.png,.webp" class="input">
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر بنسبة 2:1 أعلى الخبر، وتُضغط إلى 1200 بكسل. عند التعديل تبقى الصورة الحالية ما لم تختر غيرها.') }}</p></div>
            <label class="fd-check sm:col-span-2"><input type="checkbox" name="remove_image" value="1"><span>{{ __('إزالة الصورة الحالية') }}</span></label>
            <div class="fd-sec">{{ __('الإنجليزية') }}</div>
            <div class="sm:col-span-2"><label class="label" for="nw-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="nw-title-en" name="title_en" class="input" maxlength="160" dir="ltr"></div>
            <div class="sm:col-span-2"><label class="label" for="nw-body-en">{{ __('النص بالإنجليزية') }}</label><textarea id="nw-body-en" name="body_en" class="input min-h-28" maxlength="3000" dir="ltr"></textarea></div>
            <div class="fd-sec">{{ __('النشر') }}</div>
            <label class="fd-check sm:col-span-2"><input type="checkbox" name="is_published" value="1"><span>{{ __('منشور للتجار') }}</span></label>
            <div class="sm:col-span-2"><label class="label" for="nw-at">{{ __('وقت النشر (اختياري)') }}</label><input id="nw-at" name="published_at" type="datetime-local" class="input" dir="ltr">
                <p class="mt-1 text-xs text-slate-500">{{ __('بتوقيت الرياض. اتركه فارغًا لينشر الآن، أو اختر وقتًا لاحقًا لجدولته.') }}</p></div>
        </x-form-dialog>
    @endif
</x-layouts.admin>
