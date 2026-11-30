<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Go Exploria')</title>
    <meta name="description" content="@yield('description', 'Go Exploria — explorez, partagez et faites-vous découvrir.')">
    @hasSection('robots')<meta name="robots" content="@yield('robots')">@endif
    @hasSection('canonical')<link rel="canonical" href="@yield('canonical')">@endif
    @stack('meta')
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @include('individuals::partials.styles')
    @stack('styles')
</head>
<body class="gx @yield('body_class')">
    @yield('body')
    @stack('scripts')
</body>
</html>
