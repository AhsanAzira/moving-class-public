@if (auth()->user()->canManageAccess() || $isProgramAdmin)
    <!-- Modal Tambah &amp; Hapus Jadwal -->
    <div class="modal fade" id="scheduleActionsModal" tabindex="-1" aria-labelledby="scheduleActionsTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered schedule-actions-dialog">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <div>
                        <div class="panel-eyebrow">JADWAL</div>
                        <h5 class="modal-title fw-bold" id="scheduleActionsTitle">
                            {{ $isProgramAdmin ? 'Tambah Jadwal' : 'Tambah dan Hapus Jadwal' }}
                        </h5>
                    </div><button class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="master-mode-bar schedule-mode-bar">
                    <div><span class="master-mode-kicker">AKSI SAAT INI</span><strong id="scheduleModeLabel">Tambah
                            jadwal</strong></div>
                    @if (auth()->user()->canManageAccess())
                        <div class="master-mode-buttons" role="group" aria-label="Mode jadwal">
                            <button type="button" class="master-mode-btn active" data-schedule-mode="add">
                                <i class="bi bi-plus-lg" aria-hidden="true"></i><span>Tambah</span>
                            </button>
                            <button type="button" class="master-mode-btn master-mode-danger"
                                data-schedule-mode="delete">
                                <i class="bi bi-trash3" aria-hidden="true"></i><span>Hapus</span>
                            </button>
                        </div>
                    @endif
                </div>
                <form action="{{ route('schedule.store') }}" method="POST" class="schedule-add-panel">@csrf
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-4"><label class="field-label" for="scheduleProdiButton">PRODI</label>
                                <div class="lecturer-picker schedule-prodi-picker" id="scheduleProdiPicker">
                                    <input type="hidden" id="scheduleProdi"
                                        value="{{ $isProgramAdmin ? $activeProdiId : '' }}">
                                    @if ($isProgramAdmin)
                                        <button type="button" class="form-select" id="scheduleProdiButton" disabled>
                                            <span
                                                id="scheduleProdiLabel">{{ $activeProdi?->nama_prodi ?? 'Program Studi' }}</span>
                                        </button>
                                    @else
                                        <button type="button" class="form-select" id="scheduleProdiButton"
                                            aria-haspopup="listbox" aria-expanded="false"
                                            aria-controls="scheduleProdiOptions">
                                            <span id="scheduleProdiLabel">Pilih Prodi</span>
                                            <i class="bi bi-chevron-down schedule-prodi-chevron" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                    <div class="lecturer-picker-options" id="scheduleProdiOptions" role="listbox"
                                        hidden>
                                        @foreach ($prodi as $p)
                                            <button type="button" class="lecturer-picker-option" role="option"
                                                data-prodi-id="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4"><label class="field-label">ROMBEL</label><select name="id_rombel"
                                    id="scheduleRombel" class="form-select" required disabled>
                                    <option value="">Pilih Prodi dahulu</option>
                                </select></div>
                            <div class="col-md-4"><label class="field-label">MATA KULIAH</label><select name="id_mk"
                                    id="scheduleMk" class="form-select" required disabled>
                                    <option value="">Pilih Rombel dahulu</option>
                                </select></div>
                            <div class="col-md-4"><label class="field-label">TANGGAL</label><input type="date"
                                    name="tanggal" id="scheduleDate" class="form-control" min="{{ $batasTanggalMulai }}"
                                    max="{{ $batasTanggal }}" data-weekday-only required></div>
                            <div class="col-md-4"><label class="field-label">JAM MULAI</label><select name="jam_mulai"
                                    id="scheduleTime" class="form-select" required></select>
                            </div>
                            <div class="col-md-4"><label class="field-label">RUANGAN</label><select name="id_ruangan"
                                    id="scheduleRoom" class="form-select" required disabled>
                                    <option value="">Pilih Ruangan</option>
                                    @foreach ($ruangan as $r)
                                        @if (!in_array((int) $r->id_ruangan, $blockRoomIds, true))
                                            <option value="{{ $r->id_ruangan }}" data-capacity="{{ $r->kapasitas }}"
                                                data-room-type="{{ $r->jenis }}">
                                                {{ $r->nama_ruangan }} - {{ $r->kapasitas }}
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div id="capacityHint" class="capacity-hint mt-3"></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light"
                            data-bs-dismiss="modal">Batal</button><button class="btn btn-teal"><i
                                class="bi bi-save me-1"></i>Simpan Jadwal</button></div>
                </form>
                @if (auth()->user()->canManageAccess() && $semesterTanggalTersedia)
                    <form action="{{ route('schedule.bulk-destroy') }}" method="POST" id="bulkScheduleDeleteForm"
                        class="schedule-delete-panel d-none" novalidate>
                        @csrf
                        <div class="modal-body row g-3">
                            <div class="col-12">
                                <div class="alert alert-warning mb-0">
                                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                                    Jadwal dalam cakupan yang dipilih akan dihapus secara permanen. Pastikan kriteria
                                    penghapusan sudah benar sebelum melanjutkan.
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="field-label" for="bulkScheduleDeleteProdi">PILIH RENTANG PRODI</label>
                                <select class="form-select" name="id_prodi" id="bulkScheduleDeleteProdi" required>
                                    <option value="" selected>Pilih Prodi</option>
                                    <option value="all">Semua Prodi</option>
                                    @foreach ($prodi as $item)
                                        <option value="{{ $item->id_prodi }}">
                                            {{ $item->nama_prodi }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="field-label" for="bulkScheduleDeleteRombel">PILIH ROMBEL</label>
                                <select class="form-select" name="id_rombel" id="bulkScheduleDeleteRombel" required
                                    disabled>
                                    <option value="" selected>Pilih Rombel</option>
                                    <option value="all">Semua Rombel</option>
                                    @foreach ($allRombel as $item)
                                        @if (
                                            ($activeSemester === 'Semester Genap' && (int) $item->semester % 2 === 0) ||
                                                ($activeSemester === 'Semester Ganjil' && (int) $item->semester % 2 === 1))
                                            <option value="{{ $item->id_rombel }}"
                                                data-prodi-id="{{ $item->id_prodi }}">
                                                {{ $item->nama_kelas }}
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="field-label" for="bulkScheduleDeletePeriod">RENTANG</label>
                                <select class="form-select" name="period" id="bulkScheduleDeletePeriod" required
                                    disabled>
                                    <option value="" selected>Pilih Rentang</option>
                                    <option value="day">Per Hari</option>
                                    <option value="week">Per Minggu</option>
                                    <option value="all">Semua Jadwal</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="bulkScheduleDeleteDateField">
                                <label class="field-label" for="bulkScheduleDeleteDate">PILIH TANGGAL</label>
                                <input class="form-control" type="date" name="date"
                                    id="bulkScheduleDeleteDate" value="{{ $activeWeekStart->toDateString() }}"
                                    min="{{ $weeks[0]['startDate'] }}" max="{{ $weeks[15]['endDate'] }}"
                                    data-weekday-only required disabled>
                                <input class="form-control" type="text" id="bulkScheduleDeleteAllDates"
                                    value="16 minggu" aria-label="Seluruh periode 16 minggu" disabled hidden>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-danger">
                                <i class="bi bi-trash3 me-1" aria-hidden="true"></i>Hapus Jadwal
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endif

<div class="modal fade" id="editScheduleModal" tabindex="-1" aria-labelledby="editScheduleTitle"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div>
                    <div class="panel-eyebrow">JADWAL PER PRODI</div>
                    <h5 class="modal-title fw-bold" id="editScheduleTitle">
                        {{ $isProgramAdmin ? 'Edit Jadwal' : 'Pindah Jadwal' }}
                    </h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="editScheduleForm">
                <div class="modal-body">
                    <input type="hidden" id="editScheduleId">
                    <div id="editScheduleRunningNotice" class="alert alert-info d-none" role="status">
                        Jadwal sedang berlangsung. Perubahan waktu hanya dapat diarahkan ke jam yang belum berjalan.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="field-label" for="editScheduleDate">HARI / TANGGAL</label>
                            <input type="date" id="editScheduleDate" class="form-control"
                                min="{{ now()->toDateString() }}" max="{{ $batasTanggal }}" data-weekday-only
                                required>
                        </div>
                        <div class="col-md-6">
                            <label class="field-label" for="editScheduleTime">JAM MULAI</label>
                            <select id="editScheduleTime" class="form-select" required></select>
                        </div>
                        <div class="col-12">
                            <label class="field-label" for="editScheduleRoom">RUANGAN</label>
                            <select id="editScheduleRoom" class="form-select" required>
                                <option value="">Pilih Ruangan</option>
                                @foreach ($ruangan as $r)
                                    <option value="{{ $r->id_ruangan }}" data-capacity="{{ $r->kapasitas }}"
                                        data-room-type="{{ $r->jenis }}">
                                        {{ $r->nama_ruangan }} - {{ $r->kapasitas }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        @unless ($isProgramAdmin)
                            <div class="col-12">
                                <label class="field-label">DOSEN</label>
                                <div class="d-grid gap-2" id="editScheduleDosenList">
                                    <div class="d-flex gap-2" data-edit-schedule-dosen-row>
                                        <div class="lecturer-picker flex-grow-1" data-edit-schedule-dosen-picker>
                                            <input type="search" class="form-control lecturer-picker-input"
                                                aria-label="Cari atau pilih dosen" role="combobox"
                                                aria-autocomplete="list" aria-expanded="false" autocomplete="off">
                                            <input type="hidden" name="id_dosen[]" data-edit-schedule-dosen-id>
                                            <div class="lecturer-picker-options" role="listbox" hidden></div>
                                            <button type="button" class="lecturer-picker-toggle"
                                                data-edit-schedule-dosen-toggle aria-label="Tampilkan daftar dosen"
                                                aria-expanded="false">
                                                <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <button type="button" class="btn btn-light" data-edit-schedule-dosen-add
                                            aria-label="Tambah dosen" title="Tambah dosen">
                                            <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endunless
                    </div>
                    <div id="editScheduleError" class="alert alert-danger mt-3 mb-0 d-none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-teal" id="editScheduleSubmit">
                        <i class="bi bi-arrow-left-right me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@if ($showAllProdi)
    <div class="modal fade" id="roomSearchModal" tabindex="-1" aria-labelledby="roomSearchTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <div>
                        <div class="panel-eyebrow">PENCARIAN</div>
                        <h5 class="modal-title fw-bold" id="roomSearchTitle">Cari Ruangan Kosong</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="room-search room-search-modal d-flex gap-2 flex-wrap" role="search">
                        <input type="date" id="roomSearchDate" class="form-control form-control-sm"
                            value="{{ $roomSearchDate?->toDateString() }}" min="{{ $batasTanggalMulai }}"
                            max="{{ $batasTanggal }}" data-weekday-only aria-label="Tanggal pencarian ruangan"
                            @disabled($roomSearchDate === null)>
                        <select id="roomSearchTime" class="form-select form-select-sm"
                            aria-label="Jam pencarian ruangan"></select>
                        <select id="roomSearchRoom" class="form-select form-control-sm"
                            aria-label="Pilih ruangan kosong">
                            <option value="">Pilih ruangan kosong</option>
                        </select>
                        <div id="roomSearchResults" class="room-search-results" hidden></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif

<div class="modal fade" id="courseSearchModal" tabindex="-1" aria-labelledby="courseSearchTitle"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div>
                    <div class="panel-eyebrow">PENCARIAN</div>
                    <h5 class="modal-title fw-bold" id="courseSearchTitle">Cari Mata Kuliah</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="course-search d-flex align-items-center gap-2" role="search">
                    <i class="bi bi-book-half" aria-hidden="true"></i>
                    <input type="search" id="courseSearchQuery" class="form-control form-control-sm"
                        aria-label="Cari mata kuliah di tabel">
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade {{ $showAllProdi ? 'event-modal-all-prodi' : '' }}" id="eventModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Detail Jadwal</h6><button class="btn-close"
                    data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <h5 id="modalEventTitle" class="fw-bold mb-3"></h5>
                <div class="detail-list">
                    <div><span>Rombel</span><strong id="modalRombel"></strong></div>
                    <div><span>Prodi</span><strong id="modalProdi"></strong></div>
                    <div><span>Dosen</span><strong id="modalDosen"></strong></div>
                    <div><span>Ruangan</span><strong id="modalRoom"></strong></div>
                    <div><span>Kapasitas</span><strong id="modalCapacity"></strong></div>
                    <div><span>Waktu</span><strong id="modalTime"></strong></div>
                </div>
            </div>
            <div class="modal-footer justify-content-stretch gap-2">
                <button type="button" id="btnEditEvent"
                    class="btn btn-outline-secondary excel-edit-schedule flex-fill" title="Edit jadwal"
                    aria-label="Edit jadwal" hidden>
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit Jadwal
                </button>
                <a href="#" id="btnDeleteEvent" class="btn btn-danger flex-fill"><i
                        class="bi bi-trash3 me-1"></i>Hapus Jadwal</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="notificationModal" tabindex="-1" aria-labelledby="notificationTitle"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="notificationTitle">Pemberitahuan</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-info-circle-fill text-warning fs-4"></i>
                    <p class="mb-0" id="notificationMessage"></p>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-teal px-4"
                    data-bs-dismiss="modal">Mengerti</button></div>
        </div>
    </div>
</div>

<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="confirmTitle">Konfirmasi</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                    <p class="mb-0" id="confirmMessage"></p>
                </div>
            </div>
            <div class="modal-footer justify-content-center gap-2">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal"
                    data-confirm-cancel>Batal</button>
                <button type="button" class="btn btn-danger px-4" id="confirmActionButton">Lanjutkan</button>
            </div>
        </div>
    </div>
</div>

@if (auth()->user()->isAdmin())
    <div class="modal fade" id="adminManualModal" tabindex="-1" aria-labelledby="adminManualTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered admin-manual-dialog">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <div>
                        <div class="panel-eyebrow">PANDUAN</div>
                        <h5 class="modal-title fw-bold" id="adminManualTitle">
                            {{ $isProgramAdmin ? 'Panduan Admin Prodi' : 'Panduan Admin Utama (Akun Akademik)' }}
                        </h5>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                            aria-label="Tutup"></button>
                    </div>
                </div>
                <div class="modal-body admin-manual-body">
                    @if ($manualGuideAvailable)
                        <iframe class="admin-manual-preview"
                            src="{{ route($isProgramAdmin ? 'schedule.program-manual.preview' : 'schedule.manual.preview', [
                                'v' => filemtime(
                                    storage_path($isProgramAdmin ? 'app/private/admin-prodi-manual.pdf' : 'app/private/admin-manual.pdf'),
                                ),
                            ]) }}"
                            title="Preview panduan admin dalam PDF"></iframe>
                    @else
                        <div class="admin-manual-missing" role="status">
                            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                            <p>File panduan belum tersedia. Letakkan PDF dengan nama
                                <code>{{ $isProgramAdmin ? 'admin-prodi-manual.pdf' : 'admin-manual.pdf' }}</code> di
                                <code>storage/app/private/</code>, lalu muat ulang halaman admin.
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif

<div class="modal fade" id="masterModal" tabindex="-1" aria-labelledby="masterModalTitle" aria-hidden="true"
    data-master-mk-success="{{ session('master_mk_updated') ? 'updated' : (session('master_mk_added') ? 'added' : '') }}"
    data-master-rombel-success="{{ session('master_rombel_updated') ? 'updated' : (session('master_rombel_added') ? 'added' : '') }}"
    data-master-ruangan-success="{{ session('master_ruangan_updated') ? 'updated' : (session('master_ruangan_added') ? 'added' : '') }}"
    data-master-dosen-success="{{ session('master_dosen_updated') ? 'updated' : (session('master_dosen_added') ? 'added' : '') }}"
    data-master-prodi-success="{{ session('master_prodi_updated') ? 'updated' : (session('master_prodi_added') ? 'added' : '') }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable master-modal-dialog">
        <div class="modal-content master-modal">
            <div class="modal-header master-modal-header">
                <div>
                    <div class="panel-eyebrow">{{ $isProgramAdmin ? 'DATA AKADEMIK PRODI' : 'MASTER DATA' }}</div>
                    <h5 class="modal-title fw-bold" id="masterModalTitle">
                        {{ $isProgramAdmin ? 'Kelola Data Prodi' : 'Kelola data akademik' }}
                    </h5>
                    @if ($isProgramAdmin)
                        <p class="master-modal-subtitle">
                            Kelola mata kuliah dan rombel untuk
                            {{ $activeProdi?->nama_prodi ?? 'program studi Anda' }}.
                        </p>
                    @endif
                </div>
                <button class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body master-modal-body">
                @unless ($isProgramAdmin)
                    <div class="master-import-toolbar">
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                            data-bs-target="#masterImportPanel" aria-expanded="false" aria-controls="masterImportPanel">
                            <i class="bi bi-file-earmark-spreadsheet me-1"></i>Impor Excel
                        </button>
                    </div>
                    <div class="collapse master-import-panel" id="masterImportPanel">
                        <div class="master-import-panel-content">
                            <a class="btn btn-light btn-sm" href="{{ route('master.template') }}">
                                <i class="bi bi-download me-1"></i>Unduh Template
                            </a>
                            <form action="{{ route('master.import') }}" method="POST" enctype="multipart/form-data"
                                class="master-import-form">
                                @csrf
                                <input class="form-control form-control-sm" type="file" name="file" accept=".xlsx"
                                    aria-label="Pilih berkas Excel" required>
                                <button class="btn btn-teal btn-sm" type="submit">
                                    <i class="bi bi-upload me-1"></i>Impor Berkas Excel
                                </button>
                            </form>
                        </div>
                    </div>
                @endunless
                <div class="master-mode-bar">
                    <div><span class="master-mode-kicker">AKSI SAAT INI</span><strong id="masterModeLabel">Tambah
                            data baru</strong></div>
                    <div class="master-mode-buttons" role="group" aria-label="Mode master data">
                        <button type="button" class="master-mode-btn active" data-master-mode="add"><i
                                class="bi bi-plus-lg"></i><span>Tambah</span></button>
                        <button type="button" class="master-mode-btn" data-master-mode="edit"><i
                                class="bi bi-pencil-square"></i><span>Edit</span></button>
                        <button type="button" class="master-mode-btn master-mode-danger"
                            data-master-mode="delete"><i class="bi bi-trash3"></i><span>Hapus</span></button>
                    </div>
                </div>
                <ul class="nav nav-pills master-tabs" role="tablist">
                    <li class="nav-item"><button class="nav-link {{ $isProgramAdmin ? '' : 'active' }}"
                            @unless ($isProgramAdmin) data-default-master-tab="mk" @endunless
                            data-bs-toggle="pill" data-bs-target="#tabMk" type="button">Mata Kuliah</button></li>
                    <li class="nav-item"><button class="nav-link {{ $isProgramAdmin ? 'active' : '' }}"
                            @if ($isProgramAdmin) data-default-master-tab="rombel" @endif
                            data-bs-toggle="pill" data-bs-target="#tabRombel" type="button">Rombel</button></li>
                    @unless ($isProgramAdmin)
                        <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabRoom"
                                type="button">Ruangan</button></li>
                        <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabDosen"
                                type="button">Dosen</button></li>
                        <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabProdi"
                                type="button">Prodi</button></li>
                    @endunless
                </ul>
                <div class="tab-content master-tab-content">
                    <div class="tab-pane fade {{ $isProgramAdmin ? '' : 'show active' }}" id="tabMk">
                        <div class="master-section-heading">
                            <div><span class="panel-eyebrow">MATA KULIAH</span>
                                <h6>Data mata kuliah</h6>
                            </div>
                        </div>
                        <form class="master-form master-add-panel" action="{{ route('master.mk.store') }}"
                            method="POST" data-mk-add-form data-active-semester="{{ $activeSemester }}" novalidate>
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-5"><label class="field-label">NAMA MATA KULIAH</label><input
                                        name="nama_mk" class="form-control" required>
                                </div>
                                <div class="col-md-3"><label class="field-label">PRODI</label>
                                    @if ($isProgramAdmin)
                                        <input type="hidden" name="id_prodi" value="{{ $activeProdiId }}">
                                        <input class="form-control" value="{{ $activeProdi?->nama_prodi }}" readonly>
                                    @else
                                        <select name="id_prodi" class="form-select" required>
                                            <option value="">Pilih prodi</option>
                                            @foreach ($prodi as $p)
                                                <option value="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                                <div class="col-md-2"><label class="field-label">SEMESTER</label><select
                                        name="semester" class="form-select" data-mk-add-semester required>
                                        <option value="">Pilih semester</option>
                                        @foreach ($activeSemester === 'Semester Genap' ? [2, 4, 6] : [1, 3, 5, 7] as $semester)
                                            <option value="{{ $semester }}">{{ $semester }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="col-md-2"><label class="field-label">SKS</label><select name="sks"
                                        class="form-select" required>
                                        <option value="">Pilih SKS</option>
                                        @foreach ([2, 3, 4, 5, 6, 7, 8, 9, 10] as $sks)
                                            <option value="{{ $sks }}">{{ $sks }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="col-md-4"><label class="field-label">METODE</label><select name="metode"
                                        class="form-select" required>
                                        <option value="">Pilih Metode</option>
                                        <option value="Teori">Teori</option>
                                        <option value="Praktik">Praktik</option>
                                        <option value="both">Teori &amp; Praktik</option>
                                    </select></div>
                                <div class="col-md-4"><label class="field-label" for="mkAddLocationType">JENIS
                                        TEMPAT</label>
                                    <select class="form-select" id="mkAddLocationType" name="jenis_tempat" required>
                                        <option value="">Pilih jenis tempat</option>
                                        <option value="Kelas">Kelas</option>
                                        <option value="Lab">Lab</option>
                                        <option value="Daring">Daring</option>
                                    </select>
                                </div>
                                <div class="col-md-4"><label class="field-label">DOSEN PENGAMPU</label>
                                    <div class="master-dosen-list" data-master-dosen-list>
                                        <div class="master-dosen-row d-flex gap-2">
                                            <select class="form-select" data-master-dosen-select data-searchable>
                                                <option value="">Pilih dosen</option>
                                                @foreach ($masterDosen as $d)
                                                    <option value="{{ $d->id_dosen }}">{{ $d->nama_dosen }}</option>
                                                @endforeach
                                            </select>
                                            <input type="hidden" name="id_dosen[]" data-master-dosen-value disabled>
                                            <button type="button" class="btn btn-light" data-master-dosen-add
                                                aria-label="Tambah dosen" title="Tambah dosen">
                                                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12"><button class="btn btn-teal master-submit"><i
                                            class="bi bi-plus-lg me-1"></i>Tambah mata kuliah</button></div>
                            </div>
                        </form>
                        <form class="master-form master-edit-panel d-none" action="{{ route('master.mk.update') }}"
                            method="POST" data-mk-edit-form data-active-semester="{{ $activeSemester }}" novalidate>
                            @csrf @method('PUT')
                            <input type="hidden" name="nama_mk" data-mk-dependent disabled>
                            <div class="row g-3 mb-3">
                                <div class="col-md-3"><label class="field-label">PILIH PRODI</label>
                                    @if ($isProgramAdmin)
                                        <input type="hidden" name="id_prodi" value="{{ $activeProdiId }}">
                                        <select class="form-select" data-mk-prodi-select
                                            data-fixed-prodi="{{ $activeProdiId }}" disabled required>
                                            <option value="{{ $activeProdiId }}" selected>
                                                {{ $activeProdi?->nama_prodi }}</option>
                                        </select>
                                    @else
                                        <select name="id_prodi" class="form-select" data-mk-prodi-select required>
                                            <option value="">Pilih prodi</option>
                                            @foreach ($prodi as $p)
                                                <option value="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                                <div class="col-md-3"><label class="field-label">PILIH ROMBEL</label><select
                                        name="id_rombel" class="form-select" data-mk-rombel-select required disabled>
                                        <option value="">Pilih prodi dahulu</option>
                                    </select>
                                </div>
                                <div class="col-md-3"><label class="field-label">PILIH MATA KULIAH</label><select
                                        name="id_mk" class="form-select master-record-select" data-record-type="mk"
                                        data-mk-select required disabled>
                                        <option value="">Pilih rombel dahulu</option>
                                        @foreach ($mata_kuliah as $mk)
                                            <option value="{{ $mk->id_mk }}" data-master-course-option
                                                data-prodi-id="{{ $mk->id_prodi }}"
                                                data-semester="{{ $mk->semester }}" hidden>
                                                {{ $mk->nama_mk }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3"><label class="field-label">PILIH SEMESTER</label><select
                                        name="semester" class="form-select" data-mk-semester-select data-mk-dependent
                                        required disabled>
                                        <option value="">Pilih mata kuliah dahulu</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-md-4"><label class="field-label">PILIH SKS</label><select
                                        name="sks" class="form-select" data-mk-dependent required disabled>
                                        <option value="">Pilih SKS</option>
                                        @foreach ([2, 3, 4, 5, 6, 7, 8, 9, 10] as $sks)
                                            <option value="{{ $sks }}">{{ $sks }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4"><label class="field-label">PILIH METODE</label><select
                                        name="metode" class="form-select" data-mk-dependent required disabled>
                                        <option value="">Pilih metode</option>
                                        <option value="Teori">Teori</option>
                                        <option value="Praktik">Praktik</option>
                                        <option value="both">Teori &amp; Praktik</option>
                                    </select></div>
                                <div class="col-md-4"><label class="field-label" for="mkEditLocationType">PILIH JENIS
                                        TEMPAT</label>
                                    <select class="form-select" id="mkEditLocationType" name="jenis_tempat"
                                        data-mk-dependent required disabled>
                                        <option value="" disabled selected>Pilih jenis tempat</option>
                                        <option value="Kelas">Kelas</option>
                                        <option value="Lab">Lab</option>
                                        <option value="Daring">Daring</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-8"><label class="field-label">PILIH DOSEN PENGAMPU</label>
                                    <div class="master-dosen-list" data-master-dosen-list>
                                        <div class="master-dosen-row d-flex gap-2">
                                            <select class="form-select" data-master-dosen-select data-searchable
                                                disabled>
                                                <option value="">Pilih dosen</option>
                                                @foreach ($masterDosen as $d)
                                                    <option value="{{ $d->id_dosen }}">{{ $d->nama_dosen }}</option>
                                                @endforeach
                                            </select>
                                            <input type="hidden" name="id_dosen[]" data-master-dosen-value disabled>
                                            <button type="button" class="btn btn-light" data-master-dosen-add
                                                aria-label="Tambah dosen" title="Tambah dosen" disabled>
                                                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4"><button class="btn btn-teal master-submit w-100"><i
                                            class="bi bi-check2 me-1"></i>Simpan mata kuliah</button></div>
                            </div>
                        </form>
                        <form class="master-delete-panel d-none" data-delete-form data-delete-type="mk"
                            data-delete-base="{{ url('/master/hapus') }}" data-mk-delete-form method="POST"
                            novalidate>@csrf @method('DELETE')
                            <div class="master-danger-box"><i class="bi bi-shield-exclamation"></i>
                                <div><strong>Hapus mata kuliah</strong>
                                    <p>Mata kuliah tidak dapat dihapus selama masih tercantum pada jadwal.</p>
                                </div>
                            </div>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-4"><label class="field-label">PILIH PRODI</label><select
                                        name="delete_prodi_id" class="form-select" data-mk-delete-prodi
                                        @if ($isProgramAdmin) data-fixed-prodi="{{ $activeProdiId }}" disabled @endif
                                        required>
                                        <option value="">Pilih prodi</option>
                                        @foreach ($prodi as $p)
                                            <option value="{{ $p->id_prodi }}" @selected($isProgramAdmin && (int) $p->id_prodi === (int) $activeProdiId)>
                                                {{ $p->nama_prodi }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="col-md-4"><label class="field-label">PILIH MATA KULIAH</label><select
                                        name="delete_id" class="form-select" data-mk-delete-course required disabled>
                                        <option value="">Pilih prodi dahulu</option>
                                    </select></div>
                                <div class="col-md-4"><button class="btn btn-danger master-submit w-100"><i
                                            class="bi bi-trash3 me-1"></i>Hapus mata kuliah</button></div>
                            </div>
                        </form>
                    </div>
                    <div class="tab-pane fade {{ $isProgramAdmin ? 'show active' : '' }}" id="tabRombel">
                        <div class="master-section-heading">
                            <div><span class="panel-eyebrow">ROMBEL</span>
                                <h6>Rombongan belajar</h6>
                            </div>
                        </div>
                        <form class="master-form master-add-panel" action="{{ route('master.rombel.store') }}"
                            method="POST" data-rombel-add-form novalidate>@csrf<div class="row g-3">
                                <div class="col-md-4"><label class="field-label">PRODI</label>
                                    @if ($isProgramAdmin)
                                        <input type="hidden" name="id_prodi" value="{{ $activeProdiId }}">
                                        <input class="form-control" value="{{ $activeProdi?->nama_prodi }}" readonly>
                                    @else
                                        <select name="id_prodi" class="form-select" required>
                                            <option value="">Pilih prodi</option>
                                            @foreach ($prodi as $p)
                                                <option value="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                                <div class="col-md-4"><label class="field-label">NAMA ROMBEL</label><input
                                        name="nama_kelas" class="form-control" required>
                                </div>
                                <div class="col-md-2"><label class="field-label">SEMESTER</label><select
                                        name="semester" class="form-select" required>
                                        <option value="">Pilih semester</option>
                                        @foreach ($activeSemester === 'Semester Genap' ? [2, 4, 6] : [1, 3, 5, 7] as $semester)
                                            <option value="{{ $semester }}">{{ $semester }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="col-md-2"><label class="field-label">MAHASISWA</label><input
                                        name="jumlah_mahasiswa" type="number" class="form-control" min="1"
                                        required></div>
                                <div class="col-12"><button class="btn btn-teal master-submit"><i
                                            class="bi bi-plus-lg me-1"></i>Tambah rombel</button></div>
                            </div>
                        </form>
                        <form class="master-form master-edit-panel d-none"
                            action="{{ route('master.rombel.update') }}" method="POST" data-rombel-edit-form
                            data-active-semester="{{ $activeSemester }}" novalidate>@csrf @method('PUT')
                            <div class="row g-3">
                                <div class="col-md-6"><label class="field-label">PRODI</label>
                                    @if ($isProgramAdmin)
                                        <input type="hidden" name="id_prodi" value="{{ $activeProdiId }}">
                                        <select class="form-select" data-rombel-prodi-select
                                            data-fixed-prodi="{{ $activeProdiId }}" disabled required>
                                            <option value="{{ $activeProdiId }}" selected>
                                                {{ $activeProdi?->nama_prodi }}</option>
                                        </select>
                                    @else
                                        <select name="id_prodi" class="form-select" data-rombel-prodi-select required>
                                            <option value="">Pilih prodi</option>
                                            @foreach ($prodi as $p)
                                                <option value="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                                <div class="col-md-6"><label class="field-label">PILIH ROMBEL</label><select
                                        name="id_rombel" class="form-select master-record-select" data-rombel-select
                                        required disabled>
                                        <option value="">Pilih prodi dahulu</option>
                                    </select>
                                </div>
                                <div class="col-md-6"><label class="field-label">NAMA ROMBEL</label><input
                                        name="nama_kelas" class="form-control" required disabled></div>
                                <div class="col-md-3"><label class="field-label">SEMESTER</label><select
                                        name="semester" class="form-select" data-rombel-semester-select required
                                        disabled>
                                        <option value="">Pilih rombel dahulu</option>
                                    </select></div>
                                <div class="col-md-3"><label class="field-label">MAHASISWA</label><input
                                        name="jumlah_mahasiswa" type="number" class="form-control" min="1"
                                        required disabled></div>
                                <div class="col-12"><button class="btn btn-teal master-submit"><i
                                            class="bi bi-check2 me-1"></i>Simpan rombel</button></div>
                            </div>
                        </form>
                        <form class="master-delete-panel d-none" data-delete-form data-delete-type="rombel"
                            data-delete-base="{{ url('/master/hapus') }}" data-rombel-delete-form method="POST"
                            novalidate>@csrf @method('DELETE')
                            <div class="master-danger-box"><i class="bi bi-shield-exclamation"></i>
                                <div><strong>Hapus rombel</strong>
                                    <p>Rombel yang masih digunakan dalam jadwal tidak dapat dihapus.</p>
                                </div>
                            </div>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-4"><label class="field-label">PILIH PRODI</label><select
                                        name="delete_prodi_id" class="form-select" data-rombel-delete-prodi
                                        @if ($isProgramAdmin) data-fixed-prodi="{{ $activeProdiId }}" disabled @endif
                                        required>
                                        <option value="">Pilih prodi</option>
                                        @foreach ($prodi as $p)
                                            <option value="{{ $p->id_prodi }}" @selected($isProgramAdmin && (int) $p->id_prodi === (int) $activeProdiId)>
                                                {{ $p->nama_prodi }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="col-md-4"><label class="field-label">PILIH ROMBEL</label><select
                                        name="delete_id" class="form-select" data-rombel-delete-select required
                                        disabled>
                                        <option value="">Pilih prodi dahulu</option>
                                    </select></div>
                                <div class="col-md-4"><button class="btn btn-danger master-submit w-100"><i
                                            class="bi bi-trash3 me-1"></i>Hapus Rombel</button></div>
                            </div>
                        </form>
                    </div>
                    @unless ($isProgramAdmin)
                        <div class="tab-pane fade" id="tabRoom">
                            <div class="master-section-heading">
                                <div><span class="panel-eyebrow">RUANGAN</span>
                                    <h6>Ruang dan kapasitas</h6>
                                </div>
                            </div>
                            <form class="master-form master-add-panel" action="{{ route('master.ruangan.store') }}"
                                method="POST" data-ruangan-add-form novalidate>@csrf<div class="row g-3">
                                    <div class="col-md-4"><label class="field-label">NAMA RUANGAN</label><input
                                            name="nama_ruangan" class="form-control" required>
                                    </div>
                                    <div class="col-md-4"><label class="field-label">KAPASITAS</label><input
                                            name="kapasitas" type="number" class="form-control" min="1"
                                            required></div>
                                    <div class="col-md-4"><label class="field-label">JENIS</label><select name="jenis"
                                            class="form-select" required>
                                            <option value="">Pilih jenis</option>
                                            <option value="Teori">Teori</option>
                                            <option value="Praktik">Praktik</option>
                                        </select></div>
                                    <div class="col-md-4"><label class="field-label">KETERANGAN</label><input
                                            name="catatan" class="form-control"></div>
                                    <div class="col-12"><button class="btn btn-teal master-submit"><i
                                                class="bi bi-plus-lg me-1"></i>Tambah ruangan</button></div>
                                </div>
                            </form>
                            <form class="master-form master-edit-panel d-none"
                                action="{{ route('master.ruangan.update') }}" method="POST" data-ruangan-edit-form
                                novalidate>@csrf @method('PUT')
                                <div class="row g-3">
                                    <div class="col-md-3"><label class="field-label">PILIH RUANGAN</label><select
                                            name="id_ruangan" class="form-select master-record-select" required>
                                            <option value="">Pilih ruangan</option>
                                            @foreach ($ruangan as $r)
                                                <option value="{{ $r->id_ruangan }}">
                                                    {{ $r->nama_ruangan }} - {{ $r->kapasitas }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3"><label class="field-label">NAMA RUANGAN</label><input
                                            name="nama_ruangan" class="form-control" data-room-dependent required
                                            disabled></div>
                                    <div class="col-md-3"><label class="field-label">KAPASITAS</label><input
                                            name="kapasitas" type="number" class="form-control" min="1"
                                            data-room-dependent required disabled></div>
                                    <div class="col-md-3"><label class="field-label">JENIS</label><select name="jenis"
                                            class="form-select" data-room-dependent required disabled>
                                            <option value="">Pilih Jenis</option>
                                            <option value="Teori">Teori</option>
                                            <option value="Praktik">Praktik</option>
                                        </select></div>
                                    <div class="col-md-4"><label class="field-label">KETERANGAN</label><input
                                            name="catatan" class="form-control" data-room-dependent disabled>
                                    </div>
                                    <div class="col-12"><button class="btn btn-teal master-submit"><i
                                                class="bi bi-check2 me-1"></i>Simpan ruangan</button></div>
                                </div>
                            </form>
                            <form class="master-delete-panel d-none" data-delete-form data-delete-type="ruangan"
                                data-delete-base="{{ url('/master/hapus') }}" method="POST">@csrf @method('DELETE')
                                <div class="master-danger-box"><i class="bi bi-shield-exclamation"></i>
                                    <div><strong>Hapus ruangan</strong>
                                        <p>Ruangan tidak dapat dihapus selama masih digunakan pada jadwal.</p>
                                    </div>
                                </div><label class="field-label">PILIH RUANGAN</label><select name="delete_id"
                                    class="form-select" required>
                                    <option value="">Pilih ruangan</option>
                                    <option value="all">Hapus Semua Ruangan</option>
                                    @foreach ($ruangan as $r)
                                        <option value="{{ $r->id_ruangan }}">
                                            {{ $r->nama_ruangan }} - {{ $r->kapasitas }}
                                        </option>
                                    @endforeach
                                </select>
                                <button class="btn btn-danger master-submit mt-3"><i class="bi bi-trash3 me-1"></i>Hapus
                                    ruangan</button>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="tabDosen">
                            <div class="master-section-heading">
                                <div><span class="panel-eyebrow">DOSEN</span>
                                    <h6>Dosen pengampu</h6>
                                </div>
                            </div>
                            <form class="master-form master-add-panel" action="{{ route('master.dosen.store') }}"
                                method="POST" data-dosen-add-form novalidate>@csrf<div class="row g-3 align-items-end">
                                    <div class="col-md-9"><label class="field-label">NAMA DOSEN</label><input
                                            name="nama_dosen" class="form-control" required></div>
                                    <div class="col-md-3"><button class="btn btn-teal master-submit w-100"><i
                                                class="bi bi-plus-lg me-1"></i>Tambah dosen</button></div>
                                </div>
                            </form>
                            <form class="master-form master-edit-panel d-none"
                                action="{{ route('master.dosen.update') }}" method="POST" data-dosen-edit-form
                                novalidate>@csrf @method('PUT')
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-5"><label class="field-label">PILIH DOSEN</label><select
                                            name="id_dosen" class="form-select master-record-select" required>
                                            <option value="">Pilih dosen</option>
                                            @foreach ($dosen as $d)
                                                <option value="{{ $d->id_dosen }}">{{ $d->nama_dosen }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-5"><label class="field-label">NAMA DOSEN</label><input
                                            name="nama_dosen" class="form-control" required disabled></div>
                                    <div class="col-md-2"><button class="btn btn-teal master-submit w-100"><i
                                                class="bi bi-check2 me-1"></i>Simpan</button></div>
                                </div>
                            </form>
                            <form class="master-delete-panel d-none" data-delete-form data-delete-type="dosen"
                                data-delete-base="{{ url('/master/hapus') }}" method="POST">@csrf @method('DELETE')
                                <div class="master-danger-box"><i class="bi bi-shield-exclamation"></i>
                                    <div><strong>Hapus dosen</strong>
                                        <p>Dosen tidak dapat dihapus selama masih tercantum pada jadwal.</p>
                                    </div>
                                </div><label class="field-label">PILIH DOSEN</label><select name="delete_id"
                                    class="form-select" required>
                                    <option value="">Pilih dosen</option>
                                    <option value="all">Hapus Semua Dosen</option>
                                    @foreach ($dosen as $d)
                                        <option value="{{ $d->id_dosen }}">{{ $d->nama_dosen }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-danger master-submit mt-3"><i class="bi bi-trash3 me-1"></i>Hapus
                                    dosen</button>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="tabProdi">
                            <div class="master-section-heading">
                                <div><span class="panel-eyebrow">PRODI</span>
                                    <h6>Program studi</h6>
                                </div>
                            </div>
                            <form class="master-form master-add-panel" action="{{ route('master.prodi.store') }}"
                                method="POST" data-prodi-add-form novalidate>@csrf<div class="row g-3 align-items-end">
                                    <div class="col-md-6"><label class="field-label">NAMA PRODI</label><input
                                            name="nama_prodi" class="form-control" data-prodi-name required>
                                    </div>
                                    <div class="col-md-3"><label class="field-label">JENJANG</label><select
                                            name="jenjang" class="form-select" data-prodi-level required disabled>
                                            <option value="">Pilih jenjang</option>
                                            <option value="D3">D3</option>
                                            <option value="STr">STr</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3"><button class="btn btn-teal master-submit w-100"><i
                                                class="bi bi-plus-lg me-1"></i>Tambah Prodi</button></div>
                                </div>
                            </form>
                            <form class="master-form master-edit-panel d-none"
                                action="{{ route('master.prodi.update') }}" method="POST" data-prodi-edit-form
                                novalidate>@csrf @method('PUT')
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-3"><label class="field-label">PILIH PRODI</label><select
                                            name="id_prodi" class="form-select master-record-select" required>
                                            <option value="">Pilih prodi</option>
                                            @foreach ($prodi as $p)
                                                <option value="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4"><label class="field-label">NAMA PRODI</label><input
                                            name="nama_prodi" class="form-control" data-prodi-dependent required disabled>
                                    </div>
                                    <div class="col-md-2"><label class="field-label">JENJANG</label><select
                                            name="jenjang" class="form-select" data-prodi-dependent required disabled>
                                            <option value="">Pilih jenjang</option>
                                            <option value="D3">D3</option>
                                            <option value="STr">STr</option>
                                        </select></div>
                                    <div class="col-md-3"><button class="btn btn-teal master-submit w-100"><i
                                                class="bi bi-check2 me-1"></i>Simpan prodi</button></div>
                                </div>
                            </form>
                            <form class="master-delete-panel d-none" data-delete-form data-delete-type="prodi"
                                data-delete-base="{{ url('/master/hapus') }}" method="POST">@csrf
                                @method('DELETE')<div class="master-danger-box"><i class="bi bi-shield-exclamation"></i>
                                    <div><strong>Hapus prodi</strong>
                                        <p>Program studi tidak dapat dihapus selama masih memiliki rombel atau mata kuliah.
                                        </p>
                                    </div>
                                </div><label class="field-label">PILIH PRODI</label><select name="delete_id"
                                    class="form-select" required>
                                    <option value="">Pilih prodi</option>
                                    <option value="all">Hapus Semua Prodi</option>
                                    @foreach ($prodi as $p)
                                        <option value="{{ $p->id_prodi }}">{{ $p->nama_prodi }}</option>
                                    @endforeach
                                </select><button class="btn btn-danger master-submit mt-3"><i
                                        class="bi bi-trash3 me-1"></i>Hapus prodi</button></form>
                        </div>
                    @endunless
                </div>
            </div>
        </div>
    </div>
</div>
