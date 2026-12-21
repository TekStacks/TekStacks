<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Found equipment: TekStacks</title>
    <link rel="icon" type="image/svg+xml" href="/images/logo.svg">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-analytics-script />
    <script>
        document.documentElement.classList.toggle('dark', window.matchMedia('(prefers-color-scheme: dark)').matches);
    </script>
</head>
<body class="font-inter antialiased bg-gray-100 dark:bg-gray-900 text-gray-600 dark:text-gray-400">
    <main class="mx-auto max-w-lg px-4 py-10">
        <x-qr.scan :owner="$owner" :logo="$logo" :logo-dark="$logoDark" :public="$public" :lost="$lost" :settings="$settings" :shown="$shown" :code="$code" :sent="$sent" :preview="$preview" :noun="$noun" :reward="$reward" :message="$message" />
    </main>
</body>
</html>
