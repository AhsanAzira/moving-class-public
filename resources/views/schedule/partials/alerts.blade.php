@if (session('success') &&
        !session('master_mk_added') &&
        !session('master_mk_updated') &&
        !session('master_rombel_added') &&
        !session('master_rombel_updated') &&
        !session('master_ruangan_added') &&
        !session('master_ruangan_updated') &&
        !session('master_dosen_added') &&
        !session('master_dosen_updated') &&
        !session('master_prodi_added') &&
        !session('master_prodi_updated'))
    <div class="alert alert-success alert-dismissible fade show"><i
            class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}<button class="btn-close"
            data-bs-dismiss="alert"></button></div>
@endif
@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show"><i
            class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}<button class="btn-close"
            data-bs-dismiss="alert"></button></div>
@endif
