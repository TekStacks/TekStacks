<x-layouts::app title="Verify your email">
    <x-auth-card title="Verify your email" subtitle="We sent a link to {{ auth()->user()->email }}. TekStacks opens once it is verified.">
        <form method="POST" action="{{ route('verification.send') }}" class="space-y-4">
            @csrf
            <x-button>Send the link again</x-button>
        </form>
    </x-auth-card>
</x-layouts::app>
