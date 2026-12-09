<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>@yield('title', 'Jadwal Ruangan') · Moving Class</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/modules/foundation.css') }}?v={{ filemtime(public_path('css/modules/foundation.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/form-controls.css') }}?v={{ filemtime(public_path('css/modules/form-controls.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-controls.css') }}?v={{ filemtime(public_path('css/modules/schedule-controls.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-layout.css') }}?v={{ filemtime(public_path('css/modules/schedule-layout.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/admin-components.css') }}?v={{ filemtime(public_path('css/modules/admin-components.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-grid.css') }}?v={{ filemtime(public_path('css/modules/schedule-grid.css')) }}"
        rel="stylesheet">
    <link href="{{ asset('css/modules/public.css') }}?v={{ filemtime(public_path('css/modules/public.css')) }}"
        rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
    <link
        href="{{ asset('css/modules/form-validation.css') }}?v={{ filemtime(public_path('css/modules/form-validation.css')) }}"
        rel="stylesheet">
</head>

<body class="public-page">
    @php($publicManualAvailable = is_file(storage_path('app/private/public-manual.pdf')))
    <div class="app-shell">
        <div class="app-topbar">
            <div class="app-topbar-row">
                <div class="app-brand">
                    <div class="app-brand-mark"><i class="bi bi-calendar2-week"></i></div>
                    <div class="app-brand-text">
                        <h1>Moving Class <span class="badge-soft">Informasi Publik</span></h1>
                    </div>
                </div>
                <div class="app-topbar-tools public-topbar-tools">
                    <div class="theme-brand-group">
                        <button type="button" class="btn theme-toggle" data-theme-toggle
                            aria-label="Aktifkan mode gelap" aria-pressed="false" title="Aktifkan mode gelap">
                            <span class="theme-toggle-knob" aria-hidden="true">
                                <i class="bi bi-sun theme-toggle-sun"></i>
                                <i class="bi bi-moon theme-toggle-moon"></i>
                            </span>
                        </button>
                        <img class="app-brand-logo" src="{{ asset('images/logo-poltekkes.webp') }}"
                            alt="Logo Poltekkes Kemenkes Banjarmasin">
                    </div>
                </div>
            </div>
            <div class="app-actions">
                <nav class="public-nav" aria-label="Menu jadwal publik">
                    <a href="{{ route('public.beranda') }}"
                        class="public-nav-item {{ request()->routeIs('public.beranda', 'public.ketersediaan') ? 'active' : '' }}">
                        <i class="bi bi-search" aria-hidden="true"></i><span>Ketersediaan</span>
                    </a>
                    <a href="{{ route('public.jadwal.semua') }}"
                        class="public-nav-item {{ request()->routeIs('public.jadwal.semua') ? 'active' : '' }}">
                        <i class="bi bi-grid-3x3" aria-hidden="true"></i><span>Semua Ruangan</span>
                    </a>
                    <a href="{{ route('public.jadwal.ruangan') }}"
                        class="public-nav-item {{ request()->routeIs('public.jadwal.ruangan') ? 'active' : '' }}">
                        <i class="bi bi-door-open" aria-hidden="true"></i><span>Per Ruangan</span>
                    </a>
                    <a href="{{ route('public.jadwal.prodi') }}"
                        class="public-nav-item {{ request()->routeIs('public.jadwal.prodi') ? 'active' : '' }}">
                        <i class="bi bi-mortarboard" aria-hidden="true"></i><span>Prodi</span>
                    </a>
                </nav>
                <button type="button" class="btn manual-guide-button" data-bs-toggle="modal"
                    data-bs-target="#publicManualModal" aria-label="Buka panduan publik" title="Buka panduan publik">
                    <i class="bi bi-book" aria-hidden="true"></i><span>Panduan</span>
                </button>
                <a href="{{ route('login') }}" class="btn btn-light public-login-button">
                    Masuk
                </a>
            </div>
        </div>

        @yield('content')
    </div>

    <div class="modal fade" id="publicManualModal" tabindex="-1" aria-labelledby="publicManualTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="publicManualTitle">Panduan Publik</h2>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                </div>
                <div class="modal-body p-0">
                    @if ($publicManualAvailable)
                        <iframe class="public-manual-preview"
                            src="{{ route('public.manual.preview', ['v' => filemtime(storage_path('app/private/public-manual.pdf'))]) }}"
                            title="Preview panduan publik dalam PDF"></iframe>
                    @else
                        <div class="public-manual-missing" role="status">
                            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                            <p>File panduan belum tersedia. Letakkan PDF dengan nama
                                <code>public-manual.pdf</code> di
                                <code>storage/app/private/</code>, lalu muat ulang halaman.
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="publicScheduleCompleteModal" tabindex="-1"
        aria-labelledby="publicScheduleCompleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 fw-bold" id="publicScheduleCompleteTitle">Jadwal sudah selesai</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    Jadwal ini sudah berlalu, sehingga formulir perpindahan ruangan tidak dapat dibuka.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-teal" data-bs-dismiss="modal">Mengerti</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('js/modules/public.js') }}?v={{ filemtime(public_path('js/modules/public.js')) }}"></script>
    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}"></script>
    <script src="{{ asset('js/custom-select.js') }}?v={{ filemtime(public_path('js/custom-select.js')) }}"></script>
    <script src="{{ asset('js/date-picker.js') }}?v={{ filemtime(public_path('js/date-picker.js')) }}"></script>
    <script
        src="{{ asset('js/modules/form-validation.js') }}?v={{ filemtime(public_path('js/modules/form-validation.js')) }}">
    </script>
    @stack('scripts')
</body>

</html>
