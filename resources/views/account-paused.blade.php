<x-layouts::app title="Company paused">
    @php($notice = app(\App\Accounts\AccountStatus::class)->pausedNotice(app(\App\Tenancy\Tenancy::class)->initialized() ? app(\App\Tenancy\Tenancy::class)->tenant() : null))
    <x-auth-card title="{{ $notice['title'] }}" subtitle="{{ $notice['message'] }}">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button>Sign out</x-button>
        </form>
    </x-auth-card>
</x-layouts::app>
