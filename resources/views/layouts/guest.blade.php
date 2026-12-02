@props([
    'title' => null,
    'maxWidth' => 'md',
])

@php
    $widths = [
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-2xl',
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ? $title.' — ' : '' }}{{ config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700|jetbrains-mono:400,500" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-gradient-to-br from-navy-950 via-navy-900 to-brand-900 text-slate-900 antialiased flex flex-col justify-center py-10 px-4 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full {{ $widths[$maxWidth] ?? $widths['md'] }} text-center">
        <a href="{{ route('home') }}" class="inline-flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-brand-600 text-white flex items-center justify-center shadow-lg shadow-brand-950/50">
                <x-ui.icon name="shield-check" class="w-6 h-6" />
            </div>
            <div class="text-left">
                <span class="block text-lg font-bold text-white tracking-tight">NetWatch Ops</span>
                <span class="block text-xs text-brand-200">CCTV &amp; Network Service Portal</span>
            </div>
        </a>
    </div>

    <x-ui.toaster />

    <div class="mt-7 sm:mx-auto sm:w-full {{ $widths[$maxWidth] ?? $widths['md'] }}">
        <div class="bg-white rounded-2xl shadow-2xl border border-white/10 p-6 sm:p-8 space-y-5">
            {{ $slot ?? '' }}
            @yield('content')
        </div>
    </div>

    @livewireScripts
</body>
</html>
