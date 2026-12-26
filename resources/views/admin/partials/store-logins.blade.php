{{-- آخر دخول المستخدمين وأجهزة تطبيق الموظف (TAS-3168) --}}
<div class="grid gap-4 lg:grid-cols-2">
    <section class="card overflow-x-auto p-0" id="store-logins" data-record-logins="{{ $record['logins']->count() }}">
        <h2 class="px-5 pt-4 font-bold">{{ __('آخر دخول المستخدمين') }}</h2>
        <table class="table mt-2">
            <thead><tr><th>{{ __('المستخدم') }}</th><th>{{ __('الدور') }}</th><th>{{ __('آخر دخول') }}</th></tr></thead>
            <tbody>
            @forelse ($record['logins'] as $u)
                <tr>
                    <td><span class="block">{{ $u->name }}</span><span class="block text-xs text-slate-500" dir="ltr">{{ $u->email }}</span></td>
                    <td class="whitespace-nowrap">{{ __(\App\Models\User::ROLES[$u->role] ?? \App\Models\User::LEGACY_ROLES[$u->role] ?? $u->role) }}</td>
                    <td class="whitespace-nowrap"><bdi>{{ $u->last_login_at?->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                </tr>
            @empty
                <x-empty-row cols="3">{{ __('لم يدخل أحد بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
    <section class="card overflow-x-auto p-0" id="app-sessions" data-record-sessions="{{ $record['appSessions']->count() }}">
        <h2 class="px-5 pt-4 font-bold">{{ __('أجهزة تطبيق الموظف') }}</h2>
        <table class="table mt-2">
            <thead><tr><th>{{ __('الجهاز') }}</th><th>{{ __('المستخدم') }}</th><th>{{ __('آخر استخدام') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse ($record['appSessions'] as $s)
                @php $live = ! $s->revoked_at && $s->expires_at?->isFuture(); @endphp
                <tr>
                    <td><span class="block">{{ $s->device_name }}</span>@if ($s->platform)<span class="block text-xs text-slate-500" dir="ltr">{{ $s->platform }}</span>@endif @include('partials.app-device')</td>
                    <td>{{ $s->user?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap"><bdi>{{ ($s->last_used_at ?? $s->created_at)?->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                    <td><span @class(['badge', 'badge-good' => $live])>{{ $live ? __('نشط') : ($s->revoked_at ? __('مُلغى') : __('منتهٍ')) }}</span></td>
                </tr>
            @empty
                <x-empty-row cols="4">{{ __('لم يدخل أحد من تطبيق الموظف.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
</div>
