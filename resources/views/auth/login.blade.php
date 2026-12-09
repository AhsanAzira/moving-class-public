<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Masuk · Moving Class</title>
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
    <link href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/modules/auth.css') }}?v={{ filemtime(public_path('css/modules/auth.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/form-validation.css') }}?v={{ filemtime(public_path('css/modules/form-validation.css')) }}"
        rel="stylesheet">
</head>

<body class="login-page auth-page auth-page-login">
    <button type="button" class="btn theme-toggle login-theme-toggle" data-theme-toggle
        aria-label="Aktifkan mode gelap" aria-pressed="false" title="Aktifkan mode gelap">
        <span class="theme-toggle-knob" aria-hidden="true">
            <i class="bi bi-sun theme-toggle-sun"></i>
            <i class="bi bi-moon theme-toggle-moon"></i>
        </span>
    </button>
    <main class="login-card auth-card">
        <div class="login-brand-row">
            <div class="login-logo">
                <img src="{{ asset('images/logo-poltekkes.webp') }}" alt="Logo Poltekkes Kemenkes Banjarmasin">
            </div>
        </div>
        <div class="auth-heading">
            <h1 class="login-title">Masuk</h1>
        </div>

        @auth
            <div class="alert alert-info auth-alert py-2 px-3 small" role="status">
                Anda sedang masuk dengan akun non-admin. Masukkan email dan kata sandi akun admin untuk melanjutkan.
            </div>
        @endauth

        @if (session('status'))
            <div class="alert alert-success auth-alert py-2 px-3 small" role="status">
                <i class="bi bi-check-circle me-2" aria-hidden="true"></i>
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger auth-alert py-2 px-3 small" role="alert">
                <i class="bi bi-exclamation-circle me-2" aria-hidden="true"></i>
                {{ $errors->first() }}
            </div>
        @endif

        <form action="{{ route('login.attempt') }}" method="POST" class="auth-form">
            @csrf
            <div class="auth-field">
                <label class="field-label" for="loginEmail">EMAIL</label>
                <div class="auth-input-wrap">
                    <i class="bi bi-envelope" aria-hidden="true"></i>
                    <input id="loginEmail" type="email" name="email" class="form-control"
                        value="{{ old('email') }}" autocomplete="username" required autofocus>
                </div>
            </div>
            <div class="auth-field">
                <label class="field-label" for="loginPassword">KATA SANDI</label>
                <div class="password-field auth-password-wrap">
                    <i class="bi bi-lock auth-input-icon" aria-hidden="true"></i>
                    <input type="password" name="password" id="loginPassword" class="form-control"
                        autocomplete="current-password" required>
                    <button type="button" class="password-toggle" id="toggleLoginPassword"
                        aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <div class="form-check auth-remember">
                <input type="checkbox" name="remember" id="remember" class="form-check-input">
                <label for="remember" class="form-check-label small">Ingat saya</label>
            </div>
            <button type="submit" class="btn btn-teal w-100 auth-submit">
                <span>Masuk ke akun</span>
            </button>
        </form>
        <a href="{{ route('public.beranda') }}" class="auth-back-link">
            Kembali ke halaman utama
        </a>
    </main>
    <script src="{{ asset('js/modules/auth.js') }}"></script>
    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}"></script>
    <script
        src="{{ asset('js/modules/form-validation.js') }}?v={{ filemtime(public_path('js/modules/form-validation.js')) }}">
    </script>
</body>

</html>
