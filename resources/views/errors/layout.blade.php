<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#fbf8f2">
    <title>@yield('code') — @yield('title') · Clicked Picked Studios</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/img/clicked-picked-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wdth,wght@12..96,75..100,500..800&family=Figtree:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col ground-main antialiased text-[#2b2723]">
    <header class="border-b border-[var(--line)] bg-[#fbf8f2]">
        <div class="t-wrap flex h-16 items-center justify-between">
            <a href="{{ \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/') }}" class="inline-flex items-center gap-2.5">
                <img src="{{ asset('assets/img/clicked-picked-logo.png') }}" alt="Clicked Picked Studios" class="h-8 w-auto object-contain">
            </a>
            <span class="font-mono text-xs font-semibold uppercase tracking-widest text-[#7b2631]">
                Status · @yield('code')
            </span>
        </div>
    </header>

    <main class="flex flex-1 items-center justify-center px-5 py-16">
        <div class="w-full max-w-lg rounded-3xl border border-[var(--line-strong)] bg-white p-8 text-center shadow-xs sm:p-10">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-[#7b2631]/20 bg-[#f4ede3] text-xl text-[#7b2631]">
                <i class="@yield('icon', 'fa-solid fa-circle-exclamation')" aria-hidden="true"></i>
            </div>

            <p class="mt-5 font-mono text-xs font-bold uppercase tracking-[0.2em] text-[#7b2631]">
                Kode Status @yield('code')
            </p>
            <h1 class="t-h2 mt-2">@yield('heading')</h1>
            <p class="mt-3 text-sm leading-relaxed text-[#6b635b]">
                @yield('message')
            </p>

            <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                @hasSection('actions')
                    @yield('actions')
                @else
                    <a href="{{ \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/') }}"
                        class="t-btn t-btn-primary text-sm min-h-[44px] px-5">
                        <i class="fa-solid fa-house text-xs" aria-hidden="true"></i>
                        <span>Kembali ke Beranda</span>
                    </a>
                    @if (\Illuminate\Support\Facades\Route::has('check-status'))
                        <a href="{{ route('check-status') }}" class="t-btn t-btn-secondary text-sm min-h-[44px] px-5">
                            <span>Cek Kode Booking / Edit</span>
                        </a>
                    @endif
                @endif
            </div>
        </div>
    </main>

    <footer class="border-t border-[var(--line)] py-6 text-center text-xs text-[#6b635b]">
        &copy; {{ date('Y') }} Clicked Picked Studios · Tanjungpinang
    </footer>
</body>
</html>
