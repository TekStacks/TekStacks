<x-layouts::app title="Confirm your new email">
    @if ($email)
        <x-auth-card title="Confirm your new email" subtitle="Make {{ $email }} your email for signing in and for mail from TekStacks.">
            <form method="POST" action="{{ route('email.confirm', $token) }}" class="space-y-4">
                @csrf
                <x-button>Confirm this email</x-button>
            </form>
        </x-auth-card>
    @else
        <x-auth-card title="This link has expired" subtitle="The change it was sent for was canceled, already confirmed, or is more than a few days old. Ask your administrator to send it again." />
    @endif
</x-layouts::app>
