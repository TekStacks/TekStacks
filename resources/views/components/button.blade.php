<button {{ $attributes->merge(['type' => 'submit', 'class' => 'btn w-full bg-gray-900 text-gray-100 hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-800 dark:hover:bg-white disabled:opacity-60']) }}>
    {{ $slot }}
</button>
