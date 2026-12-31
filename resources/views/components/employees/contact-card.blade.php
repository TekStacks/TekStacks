@props(['label', 'employee' => null])

{{-- Someone in a role: their name, and for those who may see employees, how to reach them and whether they left. --}}
@php($tel = fn (string $phone) => '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', $phone)).'" class="hover:underline">'.e($phone).'</a>')
<section class="min-w-0 rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
    <x-heading :level="2" :title="$label" flush />
    @if ($employee === null)
        <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">None named</p>
    @elsecannot('employees.view')
        <p class="mt-3 text-sm font-medium text-gray-800 dark:text-gray-100">{{ $employee->name }}</p>
    @else
        <p class="mt-3 text-sm">
            <a href="{{ route('employees.show', $employee) }}" class="font-medium text-gray-800 hover:underline dark:text-gray-100">{{ $employee->name }}</a>
            @unless ($employee->account_enabled)<span class="ml-1 rounded bg-gray-200 px-1.5 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-300">Left</span>@endunless
        </p>
        @if ($employee->job_title)<p class="text-sm text-gray-600 dark:text-gray-400">{{ $employee->job_title }}</p>@endif
        <dl class="mt-3 space-y-2 text-sm">
            @if ($employee->phone)<div><dt class="text-xs text-gray-500 dark:text-gray-400">Phone</dt><dd>{!! $tel($employee->phone) !!}@if ($employee->extension) <span class="text-gray-500 dark:text-gray-400">ext. {{ $employee->extension }}</span>@endif</dd></div>@endif
            @if ($employee->mobile)<div><dt class="text-xs text-gray-500 dark:text-gray-400">Mobile</dt><dd>{!! $tel($employee->mobile) !!}</dd></div>@endif
            @if ($employee->email)<div><dt class="text-xs text-gray-500 dark:text-gray-400">Email</dt><dd><a href="mailto:{{ $employee->email }}" class="break-all hover:underline">{{ $employee->email }}</a></dd></div>@endif
        </dl>
    @endif
</section>
