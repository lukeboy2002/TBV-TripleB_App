<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-ink">
<head>
    @include('layouts.head')
</head>
<body class="min-h-screen font-sans text-slate-100 antialiased">
    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center bg-ink px-5 py-10">
        {{ $slot }}
    </div>
</body>
</html>
