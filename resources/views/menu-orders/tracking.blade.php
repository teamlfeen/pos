{{-- متابعة الطلبات (TAS-3941): صفحة مستقلة للوحة المراحل الحية (TAS-3935)، منفصلة عن قوائم الطلبات --}}
<x-layouts.app :title="__('متابعة الطلبات')" :subtitle="__('كل طلب حي بمرحلته ومدته فيها: بانتظار القبول، ثم في المطبخ، ثم جاهز، ثم بانتظار التسليم، والمتأخر في عموده. تتحدث وحدها.')">
    <x-slot:actions>
        <a href="{{ route('menu-orders.index') }}" class="btn btn-ghost">{{ __('الطلبات') }}</a>
        @can('kitchen')<a href="{{ route('kitchen.index') }}" class="btn btn-ghost">{{ __('شاشة المطبخ') }}</a>@endcan
    </x-slot:actions>

    @include('menu-orders.board')
    @include('menu-orders.history-dialog')
</x-layouts.app>
