@php($docker = \App\Install\DockerStack::running())
<div {{ $attributes->class('space-y-2 text-sm text-gray-600 dark:text-gray-400') }}>
    <p>{{ $slot }}</p>
    <code class="block break-all rounded-lg bg-gray-100 px-3 py-2 font-mono text-gray-800 dark:bg-gray-900 dark:text-gray-100">{{ \App\Console\Commands\ResetUserPasswordCommand::commandLine() }} you@example.com</code>
    @if ($docker)
        <p>Run it from {{ \App\Install\DockerStack::FOLDER }}.</p>
    @endif
    <p>Use the email you sign in with. It asks for the new password and signs you out everywhere else.</p>
</div>
