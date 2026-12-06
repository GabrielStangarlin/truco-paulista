<!DOCTYPE html>
<html lang="pt">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- PWA: instalar no ecrã principal (manifest, cores e ícones). --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#022c22">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Truco">
        <meta name="apple-mobile-web-app-status-bar-style" content="black">
        <link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
        <title inertia>Truco Paulista</title>
        @vite('resources/js/app.js')
        @inertiaHead
    </head>
    <body class="min-h-screen bg-emerald-950 text-emerald-50 antialiased">
        @inertia
    </body>
</html>
