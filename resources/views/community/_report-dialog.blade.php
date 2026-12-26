{{-- الإبلاغ عن موضوع أو رد (TAS-3768): openForm('dlg-community-report', {topic_id, reply_id}) --}}
@auth
    <x-form-dialog id="dlg-community-report" :label="__('بلاغ')" :title="__('الإبلاغ عن محتوى')" :action="route('community.report')" :submit="__('إرسال البلاغ')" size="max-w-md">
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
        <input type="hidden" name="topic_id" value="">
        <input type="hidden" name="reply_id" value="">
        <div class="sm:col-span-2">
            <span class="label">{{ __('سبب البلاغ') }}</span>
            <div class="grid gap-2">
                @foreach (\App\Models\CommunityReport::REASONS as $k => $label)
                    <label class="fd-check"><input type="radio" name="reason" value="{{ $k }}" required @checked($loop->first)><span>{{ __($label) }}</span></label>
                @endforeach
            </div>
        </div>
        <div class="sm:col-span-2"><label class="label" for="cr-note">{{ __('ملاحظة لفريق المنصة') }}</label><textarea id="cr-note" name="note" rows="2" maxlength="500" class="input"></textarea></div>
    </x-form-dialog>
@endauth
