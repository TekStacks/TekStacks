@props(['href', 'active' => false])

<a href="{{ $href }}" {{ $attributes->class(['block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700', 'font-medium' => $active]) }}>{{ $slot }}</a>
