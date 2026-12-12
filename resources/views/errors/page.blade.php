@php
    /*
     * Halaman error Pabalu F&B (dipakai semua file di errors/). Mengikuti tema gelap/terang & warna aksen.
     * Pesan abort() kustom (berbahasa Indonesia) hanya ditampilkan untuk 401/403/429; pesan bawaan
     * (Inggris) dan pesan error server tidak pernah ditampilkan.
     */
    $code = isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;

    $pages = [
        401 => ['fa-lock', 'Perlu masuk dulu', 'Silakan masuk dengan Akun Pabalu Anda untuk membuka halaman ini.'],
        402 => ['fa-crown', 'Fitur paket berbayar', 'Fitur ini belum termasuk dalam paket bisnis Anda. Upgrade paket untuk membukanya.'],
        403 => ['fa-shield-halved', 'Akses ditolak', 'Akun Anda tidak memiliki izin untuk membuka halaman ini.'],
        404 => ['fa-compass', 'Halaman tidak ditemukan', 'Alamat yang Anda buka tidak ada atau sudah dipindahkan. Periksa kembali tautannya.'],
        405 => ['fa-ban', 'Permintaan tidak didukung', 'Cara membuka halaman ini tidak didukung. Silakan kembali dan coba lagi.'],
        419 => ['fa-hourglass-end', 'Sesi telah berakhir', 'Halaman ini terlalu lama dibiarkan terbuka. Muat ulang halaman, lalu coba lagi.'],
        429 => ['fa-gauge-high', 'Terlalu banyak percobaan', 'Tunggu sebentar sebelum mencoba lagi.'],
        500 => ['fa-triangle-exclamation', 'Terjadi kesalahan', 'Ada masalah di sisi kami dan sudah dicatat otomatis. Silakan coba lagi beberapa saat lagi.'],
        503 => ['fa-screwdriver-wrench', 'Sedang dalam perawatan', 'Pabalu F&B sedang diperbarui dan akan kembali sebentar lagi.'],
    ];
    [$icon, $heading, $description] = $pages[$code] ?? ($code >= 500 ? $pages[500] : ['fa-circle-exclamation', 'Permintaan tidak dapat diproses', 'Silakan kembali dan coba lagi.']);

    $message = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $english = ['Forbidden', 'Unauthorized', 'This action is unauthorized.', 'Unauthenticated.', 'Too Many Attempts.', 'Not Found', 'Page Expired', 'Service Unavailable', 'Payment Required'];
    $detail = in_array($code, [401, 402, 403, 429], true) && $message !== '' && ! in_array($message, $english, true) ? $message : null;

    $user = auth()->user();
    $home = $user ? ($user->isSuperAdmin() ? route('admin.dashboard') : route('dashboard')) : route('login');
    $homeLabel = $user ? ($user->isSuperAdmin() ? 'Ke Panel Admin' : 'Ke Dashboard') : 'Masuk';
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        @include('layouts.partials.head', ['title' => $code.' · '.$heading])
        <meta name="robots" content="noindex">
    </head>
    <body class="antialiased">
        <div class="flex min-h-screen flex-col">
            <header class="flex items-center justify-between gap-4 px-5 py-5 sm:px-10">
                <a href="{{ $home }}" class="flex items-center gap-2.5">
                    <img src="{{ asset('img/logo-mark.png') }}" alt="" class="h-9 w-9 rounded-xl">
                    <span class="font-display text-lg font-bold" style="color: var(--text)">Pabalu <span class="a-text">F&amp;B</span></span>
                </a>
                @if ($user)
                    <span class="hidden text-sm sm:block" style="color: var(--sub)">{{ $user->name }}</span>
                @endif
            </header>

            <main class="flex flex-1 items-center justify-center px-5 pb-16 sm:px-10">
                <div class="w-full max-w-lg text-center">
                    <div class="relative mx-auto h-24 w-24">
                        <span class="absolute inset-0 rotate-6 rounded-[2rem] a-bg-lt"></span>
                        <span class="relative grid h-24 w-24 place-items-center rounded-[2rem] border text-white shadow-lg a-grad" style="border-color: transparent">
                            <i class="fa-solid {{ $icon }} text-4xl"></i>
                        </span>
                    </div>

                    <p class="mt-8 font-display text-sm font-bold tracking-[0.3em] a-text">ERROR {{ $code }}</p>
                    <h1 class="mt-2 font-display text-3xl font-bold sm:text-4xl" style="color: var(--text)">{{ $heading }}</h1>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed sm:text-base" style="color: var(--sub)">{{ $description }}</p>

                    @if ($detail)
                        <p class="mx-auto mt-5 max-w-md rounded-2xl border px-4 py-3 text-sm font-semibold a-bg-lt a-text" style="border-color: rgba(var(--ac-rgb), .3)" role="alert">
                            <i class="fa-solid fa-circle-info mr-1.5"></i>{{ $detail }}
                        </p>
                    @endif

                    @if ($code === 403 && $user)
                        <div class="card mx-auto mt-5 flex max-w-md items-center gap-3 p-4 text-left">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" style="background: var(--surface2); color: var(--sub)">
                                <i class="fa-solid fa-user"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs" style="color: var(--muted)">Anda masuk sebagai</p>
                                <p class="truncate text-sm font-bold" style="color: var(--text)">{{ $user->name }}</p>
                                <p class="truncate text-xs" style="color: var(--sub)">{{ $user->email }}{{ $user->isSuperAdmin() ? ' · super admin' : '' }}</p>
                            </div>
                        </div>
                    @endif

                    <div class="mt-8 flex flex-col-reverse justify-center gap-3 sm:flex-row">
                        @if (in_array($code, [419, 500, 503], true))
                            <button type="button" onclick="location.reload()" class="btn btn-secondary">
                                <i class="fa-solid fa-rotate-right"></i> Muat ulang
                            </button>
                        @else
                            <button type="button" onclick="history.length > 1 ? history.back() : (location.href = '{{ $home }}')" class="btn btn-secondary">
                                <i class="fa-solid fa-arrow-left"></i> Kembali
                            </button>
                        @endif
                        <a href="{{ $home }}" class="btn btn-primary">
                            {{ $homeLabel }} <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>

                    @if ($code === 403 && $user)
                        <form method="POST" action="{{ route('logout') }}" class="mt-4">
                            @csrf
                            <button type="submit" class="btn-ghost inline-flex items-center gap-1.5 text-sm font-semibold">
                                <i class="fa-solid fa-right-from-bracket"></i> Keluar &amp; masuk dengan akun lain
                            </button>
                        </form>
                    @endif
                </div>
            </main>

            <footer class="px-5 pb-6 text-center text-xs" style="color: var(--muted)">
                &copy; {{ date('Y') }} Pabalu. Butuh bantuan? Hubungi tim Pabalu.
            </footer>
        </div>
    </body>
</html>
