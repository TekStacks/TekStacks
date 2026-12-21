<x-layouts::app title="Reset password">
    {{-- With no mail to send a link with, the way back is the server's reset command. --}}
    @if (\App\Mail\MailSwitch::off())
        <x-auth-card title="Reset your password" subtitle="This TekStacks sends no email, so a reset link cannot reach you.">
            @if (app(\App\Auth\ResetCommandHint::class)->shown())
                <x-auth.reset-command>Whoever runs its server sets a new password by running:</x-auth.reset-command>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-400">Ask whoever runs it to set a new password for you.</p>
            @endif
        </x-auth-card>
    @else
        <x-auth-card title="Reset your password" subtitle="We will email you a link to choose a new one.">
            <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
                @csrf
                <x-field label="Email" name="email" type="email" :value="old('email')" autocomplete="username" required autofocus />
                <x-button>Email reset link</x-button>
            </form>
        </x-auth-card>
    @endif
</x-layouts::app>
