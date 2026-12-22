<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SENJU Omakase')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-surface-alt text-text">
    <main class="min-h-screen flex items-center justify-center p-4">
        @hasSection('konten')
            @yield('konten')
        @else
            {{ $slot ?? '' }}
        @endif
    </main>
    @livewireScripts
</body>
</html>
