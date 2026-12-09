<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Nomor Narahubung Prodi - Moving Class</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/modules/foundation.css') }}?v={{ filemtime(public_path('css/modules/foundation.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/admin-user-management.css') }}?v={{ filemtime(public_path('css/modules/admin-user-management.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/admin-contacts.css') }}?v={{ filemtime(public_path('css/modules/admin-contacts.css')) }}"
        rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
    <link
        href="{{ asset('css/modules/form-validation.css') }}?v={{ filemtime(public_path('css/modules/form-validation.css')) }}"
        rel="stylesheet">
</head>

<body class="user-management-body">
    <main class="user-management-page">
        <header class="user-management-header">
            <a class="user-management-brand" href="{{ route('schedule.index') }}">
                <span class="user-management-brand-icon"><i class="bi bi-calendar2-week" aria-hidden="true"></i></span>
                <span><strong>Moving Class</strong><small>Panel administrator</small></span>
            </a>
            <div class="user-management-header-actions">
                @include('admin.partials.account-identity')
            </div>
        </header>

        <section class="user-management-heading">
            <div>
                <a href="{{ route('schedule.index') }}" class="user-management-back-link">
                    <span>Kembali ke jadwal</span>
                </a>
                <span class="user-management-eyebrow">
                    <i class="bi bi-chat-dots" aria-hidden="true"></i>
                    KONTAK LAYANAN
                </span>
                <h1>Nomor Narahubung Prodi</h1>
                <p>Ubah nomor WhatsApp narahubung untuk {{ $prodi->nama_prodi }}.</p>
            </div>
        </section>

        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="card contact-management-card shadow-sm">
            <div class="card-body p-3 p-md-4">
                <form action="{{ route('admin.contacts.store') }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-6">
                        <label class="form-label" for="program-name">Program studi</label>
                        <input class="form-control" id="program-name" value="{{ $prodi->nama_prodi }}" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="no_hp">Nomor WhatsApp narahubung</label>
                        <input class="form-control" id="no_hp" name="no_hp" type="tel"
                            value="{{ old('no_hp', $contact->no_hp ?? '') }}" maxlength="30" required>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-contact-save" type="submit">
                            <i class="bi bi-save me-1" aria-hidden="true"></i>Simpan nomor
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </main>
    <script
        src="{{ asset('js/modules/form-validation.js') }}?v={{ filemtime(public_path('js/modules/form-validation.js')) }}">
    </script>
</body>

</html>
