<?php

namespace App\Notifications\Concerns;

use Illuminate\Support\Str;

trait Greets
{
    protected function greet(object $notifiable): string
    {
        $first = Str::before(trim((string) ($notifiable->name ?? '')), ' ');

        return $first === '' ? 'Hi' : "Hi {$first}";
    }
}
