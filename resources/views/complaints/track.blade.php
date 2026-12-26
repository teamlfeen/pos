{{-- متابعة شكوى برقمها ووسيلة التواصل التي سُجّلت بها (TAS-3766) --}}
@php use App\Http\Controllers\ComplaintController as CC; @endphp
<x-layouts.help :title="__('متابعة شكوى')" :switch="CC::switchUrl('track')" :search="false" :crumbs="[[__('الشكاوى'), CC::url('create')], [__('متابعة شكوى'), null]]">
    <section class="mx-auto max-w-md px-4 pt-10">
        <div class="rounded-3xl border border-slate-200 p-6 dark:border-slate-800" data-complaint-track>
            <h1 class="text-2xl font-extrabold">{{ __('متابعة شكوى') }}</h1>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ __('اكتب رقم الشكوى كما وصلك، والجوال أو البريد الذي سجّلتها به.') }}</p>
            <form method="POST" action="{{ CC::url('track.find') }}" class="mt-5 space-y-4">
                @csrf
                <div><label class="label" for="t-ref">{{ __('رقم الشكوى') }}</label><input id="t-ref" name="reference" value="{{ old('reference') }}" required maxlength="16" dir="ltr" class="input uppercase" placeholder="C2612XXXX"></div>
                <div><label class="label" for="t-contact">{{ __('الجوال أو البريد الإلكتروني') }}</label><input id="t-contact" name="contact" value="{{ old('contact') }}" required maxlength="150" dir="ltr" class="input"></div>
                @error('reference')<p class="text-sm font-semibold" role="alert">{{ $message }}</p>@enderror
                <button class="btn btn-primary w-full justify-center !rounded-full !py-3">{{ __('عرض الشكوى') }}</button>
            </form>
        </div>
        <p class="mt-4 text-center text-sm"><a href="{{ CC::url('create') }}" class="underline">{{ __('تقديم شكوى جديدة') }}</a></p>
    </section>
</x-layouts.help>
