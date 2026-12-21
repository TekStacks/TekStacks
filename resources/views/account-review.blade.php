<x-layouts::app title="Under review">
    <x-auth-card title="We're reviewing your sign up" subtitle="This usually takes a few hours. We'll email you as soon as it's done.">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button>Sign out</x-button>
        </form>
    </x-auth-card>
</x-layouts::app>
