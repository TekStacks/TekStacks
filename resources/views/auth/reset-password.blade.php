<x-layouts::app title="Choose a new password">
    @if ($user)
        <x-auth-card title="Choose a new password" :subtitle="'For '.$user->email">
            <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" value="{{ $user->email }}" autocomplete="username">
                <x-field label="New password" name="password" type="password" autocomplete="new-password" required autofocus />
                <x-field label="Confirm new password" name="password_confirmation" type="password" autocomplete="new-password" required />
                <x-button>Save password</x-button>
            </form>
        </x-auth-card>
    @else
        <x-auth-card title="This reset link has expired or was already used">
            <div class="mt-4 space-y-3 text-sm text-gray-700 dark:text-gray-300">
                <p>Reset links work once, for {{ \App\Auth\Passwords\ResetLink::minutes() }} minutes, and only the newest one you were sent. Ask for a new one.</p>
                <p><a href="{{ route('password.request') }}" class="font-medium text-blue-600 underline dark:text-blue-400">Reset your password</a></p>
            </div>
        </x-auth-card>
    @endif
</x-layouts::app>
