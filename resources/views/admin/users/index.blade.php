<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Daftar Akun · Moving Class</title>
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
                <span><strong>Moving Class</strong><small>Daftar akun</small></span>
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
                    <i class="bi bi-person-plus" aria-hidden="true"></i>
                    AKSES AKUN
                </span>
                <h1>Tambah akun</h1>
            </div>
        </section>

        @if (session('success'))
            <div class="alert alert-success" role="status">
                <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>{{ session('success') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <div class="fw-bold mb-1">Data akun belum dapat diproses:</div>
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="user-management-columns">
            <section class="user-management-card create-account-card">
                <div class="user-management-card-heading">
                    <span class="user-management-card-icon"><i class="bi bi-person-add" aria-hidden="true"></i></span>
                    <div>
                        <h2>Tambah akun admin prodi</h2>
                    </div>
                </div>
                <form action="{{ route('admin.users.store') }}" method="POST" class="user-management-form">
                    @csrf
                    <div>
                        <label for="name" class="form-label">Nama</label>
                        <input id="name" name="name" type="text" class="form-control"
                            value="{{ old('name') }}" maxlength="255" autocomplete="name" required>
                    </div>
                    <div>
                        <label for="email" class="form-label">Email</label>
                        <input id="email" name="email" type="email" class="form-control"
                            value="{{ old('email') }}" maxlength="255" autocomplete="email" required>
                    </div>
                    <div>
                        <label for="id_prodi" class="form-label">Admin Program Studi</label>
                        <select id="id_prodi" name="id_prodi" class="form-select" required>
                            <option value="">Pilih program studi</option>
                            @foreach ($prodi as $programStudy)
                                <option value="{{ $programStudy->id_prodi }}" @selected((string) old('id_prodi') === (string) $programStudy->id_prodi)>
                                    {{ $programStudy->nama_prodi }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="no_hp" class="form-label">Nomor narahubung WhatsApp</label>
                        <input id="no_hp" name="no_hp" type="tel" class="form-control"
                            value="{{ old('no_hp') }}" maxlength="30" required>
                    </div>
                    <div>
                        <label for="password" class="form-label">Kata sandi sementara</label>
                        <div class="password-field">
                            <input id="password" name="password" type="password" class="form-control"
                                autocomplete="new-password" minlength="8" required>
                            <button type="button" class="password-toggle" data-password-toggle="password"
                                aria-label="Tampilkan kata sandi" title="Tampilkan kata sandi">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label for="password_confirmation" class="form-label">Konfirmasi kata sandi</label>
                        <div class="password-field">
                            <input id="password_confirmation" name="password_confirmation" type="password"
                                class="form-control" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="password-toggle"
                                data-password-toggle="password_confirmation" aria-label="Tampilkan kata sandi"
                                title="Tampilkan kata sandi">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-teal w-100">
                        <i class="bi bi-person-plus me-1" aria-hidden="true"></i>Tambah akun
                    </button>
                </form>
            </section>

            <section class="user-management-card">
                <div class="user-management-card-heading">
                    <span class="user-management-card-icon"><i class="bi bi-clock-history"
                            aria-hidden="true"></i></span>
                    <div>
                        <h2>Riwayat akun</h2>
                    </div>
                </div>
                <div class="account-requests-list is-scrollable">
                    @forelse ($requests as $accountRequest)
                        @php($deletedAccount = $accountRequest->status === 'deleted')
                        @php($createdAccount = in_array($accountRequest->status, ['created', 'approved'], true))
                        @php($updatedAccount = $accountRequest->status === 'updated')
                        @php($createdByRequester = $accountRequest->status === 'created' || ($accountRequest->requested_by !== null && $accountRequest->reviewed_by !== null && (int) $accountRequest->requested_by === (int) $accountRequest->reviewed_by))
                        @php($eventTime = $accountRequest->status === 'approved' && $accountRequest->reviewed_at ? $accountRequest->reviewed_at : $accountRequest->created_at)
                        <article class="border rounded-3 p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div>
                                    <strong>{{ $accountRequest->name }}</strong>
                                    <div>{{ $accountRequest->email }}</div>
                                    <small class="text-muted">
                                        {{ $accountRequest->role === 'admin_akademik' ? 'Akun Akademik' : 'Admin Prodi · ' . ($accountRequest->nama_prodi ?? 'Prodi tidak tersedia') }}
                                    </small>
                                    <small class="d-block text-muted mt-1">
                                        {{ $deletedAccount ? 'Dihapus' : ($createdAccount ? 'Terbuat' : ($updatedAccount ? 'Diperbarui' : 'Riwayat')) }}
                                        · {{ \Carbon\Carbon::parse($eventTime)->format('d/m/Y H:i') }}
                                    </small>
                                    @if ($deletedAccount && $accountRequest->reviewer_name)
                                        <small class="d-block text-muted mt-1">
                                            Dihapus oleh {{ $accountRequest->reviewer_name }}
                                            @if ($accountRequest->reviewer_email)
                                                ({{ $accountRequest->reviewer_email }})
                                            @endif
                                        </small>
                                    @elseif ($updatedAccount && $accountRequest->requester_name)
                                        <small class="d-block text-muted mt-1">
                                            Diperbarui oleh {{ $accountRequest->requester_name }}
                                            @if ($accountRequest->requester_email)
                                                ({{ $accountRequest->requester_email }})
                                            @endif
                                        </small>
                                    @elseif ($createdAccount && ($createdByRequester ? $accountRequest->requester_name : $accountRequest->reviewer_name))
                                        <small class="d-block text-muted mt-1">
                                            Dibuat oleh
                                            {{ $createdByRequester ? $accountRequest->requester_name : $accountRequest->reviewer_name }}
                                            @if ($createdByRequester ? $accountRequest->requester_email : $accountRequest->reviewer_email)
                                                ({{ $createdByRequester ? $accountRequest->requester_email : $accountRequest->reviewer_email }})
                                            @endif
                                        </small>
                                    @endif
                                </div>
                                <span
                                    class="badge {{ $createdAccount ? 'text-bg-success' : ($deletedAccount ? 'text-bg-danger' : ($updatedAccount ? 'text-bg-primary' : 'text-bg-secondary')) }}">
                                    {{ $deletedAccount ? 'Dihapus' : ($createdAccount ? 'Terbuat' : ($updatedAccount ? 'Diperbarui' : 'Riwayat lama')) }}
                                </span>
                            </div>
                        </article>
                    @empty
                        <p class="text-muted mb-0">
                            Belum ada riwayat akun.
                        </p>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="user-management-card mt-4">
            <div class="user-management-card-heading">
                <span class="user-management-card-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                <div>
                    <h2>Daftar akun aktif</h2>
                </div>
            </div>
            <div class="table-responsive admin-accounts-table-wrap">
                <table class="table align-middle mb-0 admin-accounts-table">
                    <thead>
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Email</th>
                            <th scope="col">Jenis akun</th>
                            <th scope="col">Nomor narahubung</th>
                            <th scope="col" class="account-actions-heading">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr class="account-data-row">
                                <td class="account-name-cell">{{ $account->name }}</td>
                                <td class="account-email-cell">{{ $account->email }}</td>
                                <td>
                                    @if ($account->role === 'admin_akademik')
                                        <span class="account-type-badge account-type-academic">Akun Akademik</span>
                                    @else
                                        <span class="account-type-badge">Admin Prodi</span>
                                        <span
                                            class="account-program-name">{{ $account->nama_prodi ?? 'Prodi tidak tersedia' }}</span>
                                    @endif
                                </td>
                                <td class="account-phone-cell">
                                    @if ($account->no_hp)
                                        <span>{{ $account->no_hp }}</span>
                                    @else
                                        <span class="account-phone-missing">Belum diatur</span>
                                    @endif
                                </td>
                                <td class="account-actions-cell">
                                    <div class="account-actions">
                                        <button type="button" class="btn account-action-edit" data-bs-toggle="modal"
                                            data-bs-target="#editAccount{{ $account->id }}">
                                            <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                            <span>Edit akun</span>
                                        </button>
                                        @if (in_array($account->role, ['admin_akademik', 'admin_prodi'], true) &&
                                                (int) $account->id !== (int) auth()->id() &&
                                                strcasecmp($account->email, \App\Models\User::MAIN_ADMIN_EMAIL) !== 0)
                                            <form class="account-action-form"
                                                action="{{ route('admin.users.destroy', $account->id) }}"
                                                method="POST" data-confirm-card data-confirm-title="Hapus akun?"
                                                data-confirm-message="Akses akun ini akan langsung dicabut dan penghapusan dicatat pada riwayat akun.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn account-action-delete">
                                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                                    <span>Hapus akun</span>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            <tr class="account-modal-row">
                                <td colspan="5" class="p-0 border-0">
                                    <div class="modal fade" id="editAccount{{ $account->id }}" tabindex="-1"
                                        aria-labelledby="editAccountLabel{{ $account->id }}" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <form action="{{ route('admin.users.update', $account->id) }}"
                                                    method="POST">
                                                    @csrf
                                                    @method('PUT')
                                                    <div class="modal-header">
                                                        <h2 class="modal-title fs-5"
                                                            id="editAccountLabel{{ $account->id }}">Edit akun aktif
                                                        </h2>
                                                        <button type="button" class="btn-close"
                                                            data-bs-dismiss="modal" aria-label="Tutup"></button>
                                                    </div>
                                                    <div class="modal-body d-grid gap-3">
                                                        <div>
                                                            <label class="form-label"
                                                                for="edit-name-{{ $account->id }}">Nama akun</label>
                                                            <input class="form-control"
                                                                id="edit-name-{{ $account->id }}" name="name"
                                                                value="{{ $account->name }}" required>
                                                        </div>
                                                        @if ($account->role === 'admin_akademik')
                                                            <div>
                                                                <label class="form-label">Jenis akun</label>
                                                                <input class="form-control" value="Akun Akademik"
                                                                    readonly>
                                                            </div>
                                                            <div>
                                                                <label class="form-label"
                                                                    for="edit-email-{{ $account->id }}">Email</label>
                                                                <input class="form-control"
                                                                    id="edit-email-{{ $account->id }}"
                                                                    type="email" name="email"
                                                                    value="{{ $account->email }}" maxlength="255"
                                                                    autocomplete="email" required>
                                                            </div>
                                                        @else
                                                            <div>
                                                                <label class="form-label"
                                                                    for="edit-email-{{ $account->id }}">Email</label>
                                                                <input class="form-control"
                                                                    id="edit-email-{{ $account->id }}"
                                                                    type="email" name="email"
                                                                    value="{{ $account->email }}" required>
                                                            </div>
                                                            <div>
                                                                <label class="form-label"
                                                                    for="edit-prodi-{{ $account->id }}">Jenis akun /
                                                                    Prodi</label>
                                                                <select class="form-select"
                                                                    id="edit-prodi-{{ $account->id }}"
                                                                    name="id_prodi" required>
                                                                    @foreach ($prodi as $programStudy)
                                                                        <option value="{{ $programStudy->id_prodi }}"
                                                                            @selected((int) $account->id_prodi === (int) $programStudy->id_prodi)>
                                                                            Admin Prodi ·
                                                                            {{ $programStudy->nama_prodi }}
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        @endif
                                                        <div>
                                                            <label class="form-label"
                                                                for="edit-phone-{{ $account->id }}">Nomor
                                                                narahubung</label>
                                                            <input class="form-control"
                                                                id="edit-phone-{{ $account->id }}" name="no_hp"
                                                                type="tel" value="{{ $account->no_hp }}"
                                                                maxlength="30" required>
                                                        </div>
                                                        <div>
                                                            <label class="form-label"
                                                                for="edit-password-{{ $account->id }}">Password baru
                                                                (kosongkan jika tidak diubah)</label>
                                                            <input class="form-control"
                                                                id="edit-password-{{ $account->id }}"
                                                                name="password" type="password" minlength="8"
                                                                autocomplete="new-password">
                                                        </div>
                                                        <div>
                                                            <label class="form-label"
                                                                for="edit-password-confirmation-{{ $account->id }}">Konfirmasi
                                                                password baru</label>
                                                            <input class="form-control"
                                                                id="edit-password-confirmation-{{ $account->id }}"
                                                                name="password_confirmation" type="password"
                                                                minlength="8" autocomplete="new-password">
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-light"
                                                            data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-primary">Simpan
                                                            perubahan</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <div class="modal fade account-confirm-modal" id="accountConfirmModal" tabindex="-1"
        aria-labelledby="accountConfirmTitle" aria-describedby="accountConfirmMessage" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body">
                    <span class="account-confirm-icon" aria-hidden="true">
                        <i class="bi bi-exclamation-triangle"></i>
                    </span>
                    <h2 id="accountConfirmTitle">Konfirmasi tindakan</h2>
                    <p id="accountConfirmMessage">Apakah Anda yakin ingin melanjutkan?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn account-confirm-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn account-confirm-accept" data-confirm-accept>Ya,
                        lanjutkan</button>
                </div>
            </div>
        </div>
    </div>
    <script
        src="{{ asset('js/modules/password-toggle.js') }}?v={{ filemtime(public_path('js/modules/password-toggle.js')) }}">
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script
        src="{{ asset('js/modules/confirm-dialog.js') }}?v={{ filemtime(public_path('js/modules/confirm-dialog.js')) }}">
    </script>
    <script
        src="{{ asset('js/modules/form-validation.js') }}?v={{ filemtime(public_path('js/modules/form-validation.js')) }}">
    </script>
</body>

</html>
