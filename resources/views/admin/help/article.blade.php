{{-- إضافة مقالة في مركز المساعدة أو تعديلها (TAS-3748): المحتوى بالعربية والإنجليزية (Markdown)، والأسئلة الشائعة، والإعدادات --}}
@php
    $A = \App\Models\HelpArticle::class;
    $v = fn ($k, $d = null) => old($k, $article->{$k} ?? $d);
    $faqs = old('faqs', $article->faqs ?: []);
    $faqs = $faqs ?: [['q' => '', 'a' => '', 'q_en' => '', 'a_en' => '']];
    $canManage = (bool) auth('platform')->user()?->allows('help_center', 'manage');
    $title = $article->exists ? __('تعديل مقالة') : __('مقالة جديدة');
@endphp
<x-layouts.admin :title="$title" :subtitle="$article->exists ? $article->title : __('تُكتب بـ Markdown: ## عنوان، و1. خطوة، و> **تنويه:** نص، و**غامق**.')">
    <x-slot:actions>
        <a href="{{ route('admin.help.index') }}" class="btn btn-ghost">{{ __('رجوع') }}</a>
        @if ($article->exists && $article->status === $A::PUBLISHED && $article->category)
            <a href="{{ route('help.article', [$article->category->slug, $article->slug]) }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('عرض في المركز') }}</a>
        @endif
    </x-slot:actions>

    <form method="POST" action="{{ $article->exists ? route('admin.help.articles.update', $article->id) : route('admin.help.articles.store') }}" class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]" data-help-article-form>
        @csrf
        @if ($article->exists) @method('PUT') @endif
        <div class="min-w-0 space-y-5">
            <section class="card space-y-4">
                <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="tablist">
                    @foreach (['ar' => __('العربية'), 'en' => __('الإنجليزية'), 'faq' => __('الأسئلة الشائعة')] as $k => $l)
                        <button type="button" role="tab" data-tab="{{ $k }}" @class(['flex-1 rounded-lg px-3 py-1.5 font-semibold', 'bg-white shadow-sm dark:bg-slate-900' => $loop->first])>{{ $l }}</button>
                    @endforeach
                </div>

                <div data-pane="ar" class="space-y-4">
                    <div><label class="label" for="a-title">{{ __('عنوان المقالة') }}</label><input id="a-title" dir="rtl" name="title" value="{{ $v('title', request('title')) }}" class="input text-lg font-bold" required maxlength="200"></div>
                    <div><label class="label" for="a-summary">{{ __('الملخص') }}</label><textarea id="a-summary" dir="rtl" name="summary" rows="2" maxlength="400" class="input">{{ $v('summary') }}</textarea><p class="mt-1 text-xs text-slate-500">{{ __('سطران يظهران تحت العنوان وفي نتائج البحث.') }}</p></div>
                    <div>
                        <div class="flex items-center justify-between gap-2"><label class="label" for="a-body">{{ __('النص') }}</label>@if ($preview)<button type="button" class="text-xs font-semibold underline underline-offset-4" data-preview-toggle>{{ __('معاينة المحفوظ') }}</button>@endif</div>
                        <textarea id="a-body" dir="rtl" name="body" rows="22" class="input text-[15px] leading-8" required>{{ $v('body') }}</textarea>
                        @if ($preview)<div class="help-body mt-3 hidden rounded-2xl border border-slate-200 p-5 dark:border-slate-800" data-preview>{!! $preview !!}</div>@endif
                    </div>
                </div>

                <div data-pane="en" class="hidden space-y-4" dir="ltr">
                    <div><label class="label" for="a-title-en">Title</label><input id="a-title-en" name="title_en" value="{{ $v('title_en') }}" class="input text-lg font-bold" maxlength="200"></div>
                    <div><label class="label" for="a-summary-en">Summary</label><textarea id="a-summary-en" name="summary_en" rows="2" maxlength="400" class="input">{{ $v('summary_en') }}</textarea></div>
                    <div><label class="label" for="a-body-en">Body</label><textarea id="a-body-en" name="body_en" rows="22" class="input text-[15px] leading-8">{{ $v('body_en') }}</textarea></div>
                    <p class="text-xs text-slate-500" dir="auto">{{ __('الحقل الفارغ يعرض النص العربي في الصفحة الإنجليزية.') }}</p>
                </div>

                <div data-pane="faq" class="hidden space-y-3">
                    <div class="space-y-3" data-faq-list>
                        @foreach ($faqs as $i => $f)
                            <fieldset class="grid gap-2 rounded-2xl border border-slate-200 p-4 sm:grid-cols-2 dark:border-slate-800" data-faq>
                                <input dir="rtl" name="faqs[{{ $i }}][q]" value="{{ $f['q'] ?? '' }}" class="input" placeholder="{{ __('السؤال') }}" aria-label="{{ __('السؤال') }}">
                                <input name="faqs[{{ $i }}][q_en]" value="{{ $f['q_en'] ?? '' }}" class="input" placeholder="Question" aria-label="Question" dir="ltr">
                                <textarea dir="rtl" name="faqs[{{ $i }}][a]" rows="3" class="input" placeholder="{{ __('الجواب') }}" aria-label="{{ __('الجواب') }}">{{ $f['a'] ?? '' }}</textarea>
                                <textarea name="faqs[{{ $i }}][a_en]" rows="3" class="input" placeholder="Answer" aria-label="Answer" dir="ltr">{{ $f['a_en'] ?? '' }}</textarea>
                                <button type="button" class="justify-self-start text-xs text-slate-500 underline underline-offset-4 sm:col-span-2" data-faq-remove>{{ __('حذف السؤال') }}</button>
                            </fieldset>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-ghost border border-slate-300 text-sm dark:border-slate-700" data-faq-add>{{ __('+ سؤال') }}</button>
                </div>
            </section>
        </div>

        <aside class="space-y-5 xl:sticky xl:top-20">
            <section class="card space-y-4">
                <div><label class="label" for="a-cat">{{ __('قسم المقالة') }}</label><select id="a-cat" name="help_category_id" class="input" required><option value=""></option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $v('help_category_id') === (string) $c->id)>{{ $c->label() }}</option>@endforeach</select></div>
                <div><label class="label" for="a-status">{{ __('الحالة') }}</label><select id="a-status" name="status" class="input">@foreach ($A::STATUSES as $k => $l)<option value="{{ $k }}" @selected($v('status') === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <label class="fd-check"><input type="checkbox" name="is_featured" value="1" @checked($v('is_featured'))><span>{{ __('مقالة مختارة (تظهر في الصفحة الرئيسية)') }}</span></label>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2"><label class="label" for="a-slug">{{ __('المعرّف في الرابط') }}</label><input id="a-slug" name="slug" value="{{ $v('slug') }}" class="input" maxlength="120" dir="ltr" placeholder="commercial-registration"></div>
                    <div><label class="label" for="a-sort">{{ __('الترتيب') }}</label><input id="a-sort" name="sort" type="number" min="0" max="999" value="{{ $v('sort', 0) }}" class="input" dir="ltr"></div>
                </div>
                <div><label class="label" for="a-video">{{ __('رابط فيديو الشرح') }}</label><input id="a-video" name="video_url" value="{{ $v('video_url') }}" class="input" dir="ltr" placeholder="https://youtu.be/…"><p class="mt-1 text-xs text-slate-500">{{ __('يوتيوب أو فيميو.') }}</p></div>
                <div>
                    <span class="label">{{ __('متاح في') }}</span>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($A::COUNTRIES as $k => $l)
                            <label class="fd-check !p-2"><input type="checkbox" name="countries[]" value="{{ $k }}" @checked(in_array($k, old('countries', $article->countries ?? []), true))><span>{{ __($l) }}</span></label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('بلا تحديد = كل الدول.') }}</p>
                </div>
                <div><label class="label" for="a-screens">{{ __('شاشات النظام المرتبطة') }}</label><input id="a-screens" name="screens" value="{{ old('screens', implode(', ', $article->screens ?? [])) }}" class="input" dir="ltr" placeholder="shipping.index, pos"><p class="mt-1 text-xs text-slate-500">{{ __('أسماء المسارات. تظهر المقالة في «تحتاج مساعدة؟» داخل هذه الشاشات.') }}</p></div>
                @if ($canManage)<button class="btn btn-primary w-full">{{ __('حفظ') }}</button>@endif
            </section>
            @if ($article->exists)
                <section class="card space-y-1 text-sm" data-help-article-stats>
                    <p class="flex justify-between"><span class="text-slate-500">{{ __('المشاهدات') }}</span><span class="tabular-nums">{{ number_format($article->views) }}</span></p>
                    <p class="flex justify-between"><span class="text-slate-500">{{ __('مفيدة') }}</span><span class="tabular-nums">{{ $article->helpful_yes }}</span></p>
                    <p class="flex justify-between"><span class="text-slate-500">{{ __('غير مفيدة') }}</span><span class="tabular-nums">{{ $article->helpful_no }}</span></p>
                </section>
            @endif
        </aside>
    </form>
    @if ($article->exists && $canManage)
        <form method="POST" action="{{ route('admin.help.articles.destroy', $article->id) }}" class="mt-5" onsubmit="return confirm(@js(__('حذف المقالة نهائيًا؟')))">
            @csrf @method('DELETE')
            <button class="text-sm text-slate-500 underline underline-offset-4 hover:text-slate-900 dark:hover:text-white">{{ __('حذف المقالة') }}</button>
        </form>
    @endif
    <script>
        (() => {
            const form = document.querySelector('[data-help-article-form]');
            form.querySelectorAll('[data-tab]').forEach(t => t.addEventListener('click', () => {
                form.querySelectorAll('[data-tab]').forEach(b => ['bg-white', 'shadow-sm', 'dark:bg-slate-900'].forEach(c => b.classList.toggle(c, b === t)));
                form.querySelectorAll('[data-pane]').forEach(p => p.classList.toggle('hidden', p.dataset.pane !== t.dataset.tab));
            }));
            const list = form.querySelector('[data-faq-list]');
            let n = list.children.length;
            form.querySelector('[data-faq-add]').addEventListener('click', () => {
                const row = list.firstElementChild.cloneNode(true);
                row.querySelectorAll('input,textarea').forEach(i => { i.value = ''; i.name = i.name.replace(/faqs\[\d+\]/, 'faqs[' + n + ']'); });
                n++; list.append(row); row.querySelector('input').focus();
            });
            list.addEventListener('click', (e) => {
                if (!e.target.matches('[data-faq-remove]')) return;
                const row = e.target.closest('[data-faq]');
                list.children.length > 1 ? row.remove() : row.querySelectorAll('input,textarea').forEach(i => i.value = '');
            });
            form.querySelector('[data-preview-toggle]')?.addEventListener('click', () => form.querySelector('[data-preview]').classList.toggle('hidden'));
        })();
    </script>
</x-layouts.admin>
