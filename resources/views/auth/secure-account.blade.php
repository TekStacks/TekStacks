<x-layouts::app title="Secure your account">
    <x-auth-card :title="match ($state) {
        'ready' => 'Secure your account',
        'secured' => 'Your account is secured',
        'used' => 'This link was already used',
        'expired' => 'This link has expired',
        default => 'This link is not valid',
    }">
        <div class="mt-4 space-y-3 text-sm text-gray-700 dark:text-gray-300">
            @switch ($state)
                @case ('ready')
                    <p>Your account was signed in to on {{ $alert->signed_in_at->setTimezone($alert->user->tenant->timezone ?: 'UTC')->format('M j, Y g:i a T') }} from {{ $alert->browser ?? 'a browser' }} at {{ $alert->ip ?? 'an unknown address' }}.</p>
                    <p>If that was not you, securing your account will:</p>
                    <ul class="list-disc space-y-1 pl-5">
                        <li>Sign out every session, including yours, and forget every browser.</li>
                        <li>Remove an authenticator app or passkeys added since that sign in.</li>
                        <li>Pause signing in with a password until you reset it. {{ \App\Mail\MailSwitch::on() ? 'We will email you a reset link.' : \App\Notifications\Auth\AccountSecured::resetWithoutMail() }}</li>
                    </ul>
                    <form method="POST" class="pt-2">
                        @csrf
                        <x-button type="submit">Secure my account</x-button>
                    </form>
                    @break
                @case ('secured')
                    @if (\App\Mail\MailSwitch::on())
                        <p>Signing in with a password is paused until you reset it. Check your email for the reset link, or request a new one below.</p>
                        <p><a href="{{ route('password.request') }}" class="font-medium text-blue-600 underline dark:text-blue-400">Reset your password</a></p>
                    @else
                        <p>Signing in with a password is paused until you reset it. {{ \App\Notifications\Auth\AccountSecured::resetWithoutMail() }}</p>
                    @endif
                    @break
                @case ('expired')
                    <p>Links to secure your account work for seven days. If you still think someone else signed in, reset your password.</p>
                    <p><a href="{{ route('password.request') }}" class="font-medium text-blue-600 underline dark:text-blue-400">Reset your password</a></p>
                    @break
                @case ('used')
                    <p>Your account was already secured with this link.</p>
                    @break
                @default
                    <p>Check that you opened the whole link from the email.</p>
            @endswitch
        </div>
    </x-auth-card>
</x-layouts::app>
