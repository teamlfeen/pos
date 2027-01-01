{{-- موضوع جديد في مجتمع التجار (TAS-3768): القسم والعنوان والنص والوسوم وحتى 4 صور، والاسم الظاهر لمن يكتب أول مرة --}}
@php
    $C = \App\Services\Community::class;
    $banned = $member?->isBanned();
    $selected = old('community_category_id', $categories->firstWhere('slug', $prefill['category'])?->id);
@endphp
<x-layouts.community :title="__('موضوع جديد')" :switch="$C::switchUrl('new', array_filter($prefill))" :noindex="true" :crumbs="[[__('موضوع جديد'), null]]">
    <div class="mx-auto max-w-3xl px-4 pt-6">
        <h1 class="text-2xl font-extrabold text-slate-950 sm:text-3xl dark:text-white">{{ __('اطرح سؤالًا أو شارك فكرة') }}</h1>
        <p class="mt-1 text-slate-600 dark:text-slate-300">{{ __('اكتب عنوانًا واضحًا وتفاصيل كافية، فيجيبك تجار آخرون أو فريق لفين.') }}</p>

        @if ($banned)
            <p class="mt-6 rounded-2xl bg-slate-100 p-4 text-sm text-slate-600 dark:bg-slate-900 dark:text-slate-300" data-community-banned>{{ __('أُوقفت مشاركتك في المجتمع. السبب: :reason', ['reason' => $member->ban_reason ?: '—']) }}</p>
        @else
            <form method="POST" action="{{ route('community.store') }}" enctype="multipart/form-data" class="mt-6 space-y-4" data-community-create>
                @csrf
                <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                @include('community._name-field', ['id' => 'new-name'])
                <div>
                    <label class="label" for="new-cat">{{ __('القسم') }}</label>
                    <select id="new-cat" name="community_category_id" class="input" required>
                        <option value="">{{ __('اختر القسم') }}</option>
                        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $selected === (string) $c->id)>{{ $c->label() }}</option>@endforeach
                    </select>
                    @error('community_category_id')<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="new-title">{{ __('عنوان الموضوع') }}</label>
                    <input id="new-title" name="title" value="{{ old('title', $prefill['title']) }}" class="input" required minlength="8" maxlength="200" placeholder="{{ __('مثلًا: كيف أربط طابعة الإيصالات بنقطة البيع؟') }}">
                    @error('title')<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="new-body">{{ __('التفاصيل') }}</label>
                    <textarea id="new-body" name="body" rows="8" class="input" required minlength="20" maxlength="10000" placeholder="{{ __('اشرح ما تحاول فعله، وما جرّبته، وما ظهر لك.') }}">{{ old('body') }}</textarea>
                    <p class="mt-1 text-xs text-slate-500">{{ __('لا تكتب بيانات شخصية أو أرقام عملائك أو كلمات مرور.') }}</p>
                    @error('body')<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="new-tags">{{ __('الوسوم') }}</label>
                        <input id="new-tags" name="tags" value="{{ old('tags') }}" class="input" maxlength="200" placeholder="{{ __('مثلًا: طابعة، باركود') }}">
                        <p class="mt-1 text-xs text-slate-500">{{ __('حتى 5 وسوم قصيرة، تفصل بينها فاصلة.') }}</p>
                    </div>
                    <div>
                        <label class="label" for="new-images">{{ __('الصور') }}</label>
                        <input id="new-images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="input" data-max-files="4">
                        <p class="mt-1 text-xs text-slate-500">{{ __('حتى 4 صور (JPG أو PNG أو WebP)، وحجم الصورة حتى 4 ميجابايت.') }}</p>
                        @error('images')<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                        @error('images.*')<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 pt-2">
                    <button class="btn btn-primary !rounded-full">{{ __('نشر الموضوع') }}</button>
                    <a href="{{ $C::url('home') }}" class="btn btn-ghost !rounded-full">{{ __('إلغاء') }}</a>
                </div>
            </form>
            <script>
                document.querySelector('[data-max-files]')?.addEventListener('change', e => {
                    if (e.target.files.length > 4) { e.target.value = ''; window.toast?.(@json(__('اختر 4 صور على الأكثر.')), 'warning'); }
                });
            </script>
        @endif
    </div>
</x-layouts.community>
