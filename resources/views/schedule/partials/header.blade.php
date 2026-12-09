<div class="app-topbar">
    <div class="app-topbar-row">
        <div class="admin-account-actions">
            @include('admin.partials.account-identity')
            @include('admin.partials.booking-approval-notifications')
            <a class="booking-approval-bell" href="{{ route('admin.schedule-activity') }}"
                aria-label="Log penggunaan Moving Class" title="Log penggunaan Moving Class">
                <i class="bi bi-clipboard-data" aria-hidden="true"></i>
            </a>
        </div>
        <div class="theme-brand-group">
            <button type="button" class="btn theme-toggle" data-theme-toggle aria-label="Aktifkan mode gelap"
                aria-pressed="false" title="Aktifkan mode gelap">
                <span class="theme-toggle-knob" aria-hidden="true">
                    <i class="bi bi-sun theme-toggle-sun"></i>
                    <i class="bi bi-moon theme-toggle-moon"></i>
                </span>
            </button>
            <img class="app-brand-logo" src="{{ asset('images/logo-poltekkes.webp') }}"
                alt="Logo Poltekkes Kemenkes Banjarmasin">
        </div>
    </div>
    <div class="app-actions">
        @if ($semesterTanggalTersedia)
            @if ($isProgramAdmin)
                <div class="week-switch">
                    <span class="week-switch-toggle">
                        <span class="week-switch-value"><i class="bi bi-mortarboard"
                                aria-hidden="true"></i>{{ $activeProdi?->nama_prodi ?? 'Program Studi' }}</span>
                    </span>
                </div>
            @else
                <div class="week-switch {{ $showAllProdi ? 'all-prodi-switch' : '' }}" data-week-switch>
                    <button type="button" class="week-switch-toggle" aria-expanded="false" aria-haspopup="listbox">
                        <span class="week-switch-value"><i class="bi bi-mortarboard"
                                aria-hidden="true"></i>{{ $activeProdi?->nama_prodi ?? 'Semua Prodi' }}</span>
                        <i class="bi bi-chevron-down week-switch-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="week-switch-menu" role="listbox" aria-label="Pilih program studi">
                        <a href="{{ route('schedule.index', ['prodi' => 'all', 'week' => $activeWeekStart->toDateString(), 'day' => $activeDayDate]) }}"
                            class="week-switch-btn {{ $activeProdiId === null ? 'active' : '' }}" role="option"
                            aria-selected="{{ $activeProdiId === null ? 'true' : 'false' }}">
                            <span>Semua Prodi</span>
                            @if ($activeProdiId === null)
                                <i class="bi bi-check2" aria-hidden="true"></i>
                            @endif
                        </a>
                        @foreach ($prodi as $p)
                            <a href="{{ route('schedule.index', ['prodi' => $p->id_prodi, 'week' => $activeWeekStart->toDateString(), 'day' => $activeDayDate]) }}"
                                class="week-switch-btn {{ $activeProdiId === (int) $p->id_prodi ? 'active' : '' }}"
                                role="option"
                                aria-selected="{{ $activeProdiId === (int) $p->id_prodi ? 'true' : 'false' }}">
                                <span>{{ $p->nama_prodi }}</span>
                                @if ($activeProdiId === (int) $p->id_prodi)
                                    <i class="bi bi-check2" aria-hidden="true"></i>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
            @if (!$showAllProdi)
                <div class="week-switch prodi-rombel-switch" data-week-switch>
                    <button type="button" class="week-switch-toggle" aria-expanded="false" aria-haspopup="listbox">
                        <span class="week-switch-value"><i class="bi bi-people"
                                aria-hidden="true"></i>{{ $activeRombelId === null ? 'Semua Rombel' : $rombelProdi->firstWhere('id_rombel', $activeRombelId)?->nama_kelas }}</span>
                        <i class="bi bi-chevron-down week-switch-chevron" aria-hidden="true"></i>
                    </button>
                    <div class="week-switch-menu" role="listbox" aria-label="Pilih rombel">
                        <a href="{{ route('schedule.index', ['prodi' => $activeProdiId, 'rombel' => 'all', 'week' => $activeWeekStart->toDateString()]) }}"
                            class="week-switch-btn {{ $activeRombelId === null ? 'active' : '' }}" role="option"
                            aria-selected="{{ $activeRombelId === null ? 'true' : 'false' }}">
                            <span>Semua Rombel</span>
                            @if ($activeRombelId === null)
                                <i class="bi bi-check2" aria-hidden="true"></i>
                            @endif
                        </a>
                        @foreach ($rombelProdi as $r)
                            <a href="{{ route('schedule.index', ['prodi' => $activeProdiId, 'rombel' => $r->id_rombel, 'week' => $activeWeekStart->toDateString()]) }}"
                                class="week-switch-btn {{ $activeRombelId === (int) $r->id_rombel ? 'active' : '' }}"
                                role="option"
                                aria-selected="{{ $activeRombelId === (int) $r->id_rombel ? 'true' : 'false' }}">
                                <span>{{ $r->nama_kelas }}</span>
                                @if ($activeRombelId === (int) $r->id_rombel)
                                    <i class="bi bi-check2" aria-hidden="true"></i>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="week-switch" data-week-switch>
                <button type="button" class="week-switch-toggle" aria-expanded="false" aria-haspopup="listbox">
                    <span class="week-switch-value"><i class="bi bi-calendar3"
                            aria-hidden="true"></i>{{ $activeWeek['label'] }}</span>
                    <i class="bi bi-chevron-down week-switch-chevron" aria-hidden="true"></i>
                </button>
                <div class="week-switch-menu" role="listbox" aria-label="Pilih minggu jadwal">
                    @foreach ($weeks as $w)
                        <a href="{{ route('schedule.index', ['week' => $w['startDate'], 'prodi' => $activeProdiId, 'rombel' => $activeRombelId ?? 'all', 'day' => \Carbon\Carbon::parse($w['startDate'])->addDays($activeDayIndex)->toDateString()]) }}"
                            class="week-switch-btn {{ $activeWeekStart->toDateString() === $w['startDate'] ? 'active' : '' }}"
                            role="option"
                            aria-selected="{{ $activeWeekStart->toDateString() === $w['startDate'] ? 'true' : 'false' }}">
                            <span>{{ $w['label'] }}</span>
                            @if ($activeWeekStart->toDateString() === $w['startDate'])
                                <i class="bi bi-check2" aria-hidden="true"></i>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="dropdown header-options">
            <button type="button" class="week-switch-toggle header-options-toggle" data-bs-toggle="dropdown"
                data-bs-auto-close="outside" aria-expanded="false">
                <span class="week-switch-value">Fitur Jadwal</span>
                <i class="bi bi-chevron-down week-switch-chevron" aria-hidden="true"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end header-options-menu">
                <div class="header-options-title">Fitur jadwal</div>
                @if (auth()->user()->canManageAccess())
                    <a class="dropdown-item header-user-management-link header-user-management-account-link"
                        href="{{ route('admin.users') }}">
                        <span class="header-user-management-icon" aria-hidden="true">
                            <i class="bi bi-people"></i>
                        </span>
                        <span class="header-user-management-copy">
                            <strong>Kelola Akun</strong>
                        </span>
                    </a>
                @endif
                @if ($isProgramAdmin)
                    <a class="dropdown-item header-user-management-link" href="{{ route('admin.contacts') }}">
                        <span class="header-user-management-icon" aria-hidden="true">
                            <i class="bi bi-chat-dots"></i>
                        </span>
                        <span class="header-user-management-copy">
                            <strong>Nomor Narahubung Prodi</strong>
                        </span>
                        <i class="bi bi-arrow-up-right header-user-management-arrow" aria-hidden="true"></i>
                    </a>
                @endif
                @if ($semesterTanggalTersedia)
                    @if (auth()->user()->canManageAccess() || $isProgramAdmin)
                        <div class="header-options-actions">
                            @if (auth()->user()->canManageAccess() && $showAllProdi)
                                <button type="button" class="btn btn-search room-search-trigger"
                                    data-bs-toggle="modal" data-bs-target="#roomSearchModal">
                                    <i class="bi bi-door-open" aria-hidden="true"></i>
                                    <span>Cari Ruangan Kosong</span>
                                </button>
                            @endif
                            @if (auth()->user()->canManageAccess())
                                <button type="button" class="btn btn-light header-search-button"
                                    data-bs-toggle="modal" data-bs-target="#courseSearchModal">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <span>Cari Mata Kuliah</span>
                                </button>
                            @endif
                            <button type="button" class="btn btn-teal" data-bs-toggle="modal"
                                data-bs-target="#scheduleActionsModal">
                                <i class="bi bi-calendar-plus" aria-hidden="true"></i>
                                <span>{{ $isProgramAdmin ? 'Tambah Jadwal' : 'Tambah dan Hapus Jadwal' }}</span>
                            </button>
                            <button type="button" class="btn btn-teal" data-bs-toggle="modal"
                                data-bs-target="#masterModal">
                                <i class="bi bi-people" aria-hidden="true"></i>
                                <span>{{ $isProgramAdmin ? 'Kelola Data Prodi' : 'Master Data' }}</span>
                            </button>
                            @if (auth()->user()->canManageAccess())
                                <form action="{{ route('schedule.auto') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="week_start"
                                        value="{{ $activeWeekStart->toDateString() }}">
                                    <button class="btn btn-auto">
                                        <i class="bi bi-magic" aria-hidden="true"></i>
                                        <span>Jadwal Otomatis</span>
                                    </button>
                                </form>
                            @endif
                            <button type="button" id="btnCetakPdf" class="btn btn-print"
                                title="Cetak jadwal {{ $activeWeek['label'] }} sebagai PDF">
                                <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                                <span>Cetak PDF</span>
                            </button>
                        </div>
                    @endif
                    @if (auth()->user()->canManageAccess())
                        <form action="{{ route('schedule.calendar.start') }}" method="POST"
                            class="semester-calendar-form header-calendar-form">
                            @csrf
                            <label class="field-label" for="semesterStartDateHeader">Tanggal awal Minggu 1</label>
                            <input type="date" id="semesterStartDateHeader" name="tanggal_mulai"
                                class="form-control" value="{{ $tanggalMulaiSemesterAktif }}" required>
                            @error('tanggal_mulai')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                            <small class="text-muted">Semua jadwal {{ $activeSemester }} ikut bergeser.</small>
                            <button type="submit" class="btn btn-light">
                                <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                                <span>Ubah tanggal mulai</span>
                            </button>
                        </form>
                    @endif
                @else
                    <p class="semester-calendar-notice">Tanggal awal {{ $activeSemester }} belum ditentukan.</p>
                @endif
            </div>
        </div>
        @if (auth()->user()->canManageAccess() || $isProgramAdmin)
            <div class="dropdown semester-switch">
                <button type="button" id="activeSemester" class="semester-switch-toggle" data-bs-toggle="dropdown"
                    aria-expanded="false" aria-label="Pilih semester. Semester aktif: {{ $activeSemester }}">
                    <i class="bi bi-calendar3 semester-switch-icon" aria-hidden="true"></i>
                    <span class="semester-switch-label">
                        <small>SEMESTER AKTIF</small>
                        <strong>{{ $activeSemester }}</strong>
                    </span>
                    <i class="bi bi-chevron-down semester-switch-chevron" aria-hidden="true"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end semester-switch-menu" aria-labelledby="activeSemester">
                    <div class="semester-switch-menu-title">Pilih semester</div>
                    @foreach (['Semester Ganjil', 'Semester Genap'] as $semesterOption)
                        <form action="{{ route('schedule.semester') }}" method="POST">
                            @csrf
                            <input type="hidden" name="semester_aktif" value="{{ $semesterOption }}">
                            <button type="submit"
                                class="semester-switch-option {{ $activeSemester === $semesterOption ? 'active' : '' }}"
                                @if ($activeSemester === $semesterOption) aria-current="true" @endif>
                                <span class="semester-switch-option-icon">
                                    <i class="bi bi-calendar-week" aria-hidden="true"></i>
                                </span>
                                <span>{{ $semesterOption }}</span>
                                @if ($activeSemester === $semesterOption)
                                    <i class="bi bi-check2 semester-switch-option-check" aria-hidden="true"></i>
                                @endif
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        @else
            <div class="week-switch">
                <span class="week-switch-toggle">
                    <span class="week-switch-value"><i class="bi bi-calendar3"
                            aria-hidden="true"></i>{{ $activeSemester }}</span>
                </span>
            </div>
        @endif
        @if (auth()->user()->isAdmin())
            <button type="button" class="btn manual-guide-button" data-bs-toggle="modal"
                data-bs-target="#adminManualModal" aria-label="Buka panduan admin" title="Buka panduan admin">
                <i class="bi bi-book" aria-hidden="true"></i>
                <span>Panduan</span>
            </button>
        @endif
        <div class="topbar-fixed-actions" aria-label="Aksi utama">
            <form id="logoutForm" action="{{ route('logout') }}" method="POST" class="d-inline">
                @csrf
                <button type="button" class="btn btn-logout" data-bs-toggle="modal" data-bs-target="#logoutModal"
                    title="Keluar dari akun" aria-label="Keluar dari akun">
                    <span>Keluar</span>
                </button>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="logoutModal" tabindex="-1" aria-labelledby="logoutTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="logoutTitle">Konfirmasi Keluar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center">
                <p class="mb-0">Apakah Anda yakin ingin keluar dari akun?</p>
            </div>
            <div class="modal-footer justify-content-center gap-2">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Tidak</button>
                <button type="submit" form="logoutForm" class="btn btn-danger px-4">Ya</button>
            </div>
        </div>
    </div>
</div>
