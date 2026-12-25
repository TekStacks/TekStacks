@php($state = $standing($row))
<x-filament::badge :color="match ($state) { 'ready' => 'success', 'conflicts' => 'warning', 'fixing' => 'danger', default => 'gray' }">
    {{ match ($state) { 'ready' => 'Ready', 'conflicts' => 'Conflict', 'fixing' => 'Needs fixing', default => 'Skipped' } }}
</x-filament::badge>
