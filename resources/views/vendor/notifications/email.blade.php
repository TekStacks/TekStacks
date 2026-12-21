<x-mail::message :preheader="$preheader ?? null">
{{-- Greeting --}}
@if (! empty($greeting))
# {{ \App\Mail\MailText::plain($greeting) }}
@else
@if ($level === 'error')
# @lang('Whoops!')
@else
# Hi
@endif
@endif

{{-- Lines are text: Markdown in a name must not become a link (App\Mail\MailText). --}}
{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ \App\Mail\MailText::plain($line) }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ \App\Mail\MailText::plain($line) }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ \App\Mail\MailText::plain($salutation) }}
@else
{!! collect(app(\App\Mail\MailFooter::class)->signOff())->map(fn (string $line) => e(\App\Mail\MailText::plain($line)))->implode("<br>\n") !!}
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
Button not working? Paste this link into your browser: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
