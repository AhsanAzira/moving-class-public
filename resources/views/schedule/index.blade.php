<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    <title>Moving Class Scheduler</title>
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
        href="{{ asset('css/modules/schedule-page-controls.css') }}?v={{ filemtime(public_path('css/modules/schedule-page-controls.css')) }}"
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
    <link
        href="{{ asset('css/modules/schedule-shell.css') }}?v={{ filemtime(public_path('css/modules/schedule-shell.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-controls.css') }}?v={{ filemtime(public_path('css/modules/schedule-controls.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-view.css') }}?v={{ filemtime(public_path('css/modules/schedule-view.css')) }}"
        rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
    <link
        href="{{ asset('css/modules/form-validation.css') }}?v={{ filemtime(public_path('css/modules/form-validation.css')) }}"
        rel="stylesheet">
</head>

<body>
    <div class="app-shell">
        @if ($semesterTanggalTersedia)
            <header class="schedule-print-heading">
                <span>JADWAL MINGGUAN</span>
                <h1>Jadwal Ruangan</h1>
                <p>{{ $activeSemester }} · {{ $activeWeek['rangeLabel'] }}</p>
                <p>Program studi: {{ $showAllProdi ? 'Semua prodi' : $activeProdi?->nama_prodi ?? 'Program studi' }}
                </p>
            </header>
        @endif
        @include('schedule.partials.header')
        @include('schedule.partials.alerts')

        @if ($semesterTanggalTersedia)
            @include('schedule.partials.summary')

            <section class="schedule-print-table" aria-label="Jadwal mingguan">
                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Tanggal</th>
                            <th>Waktu</th>
                            <th>Ruangan</th>
                            <th>Program studi</th>
                            <th>Rombel</th>
                            <th>Mata kuliah</th>
                            <th>Dosen</th>
                            <th>Mahasiswa</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php($printScheduleNumber = 0)
                        @foreach ($activeWeek['days'] as $day)
                            @foreach ($day['events'] as $roomEvents)
                                @foreach ($roomEvents as $event)
                                    <tr>
                                        <td>{{ ++$printScheduleNumber }}</td>
                                        <td>{{ $day['label'] }}, {{ $day['display'] }}</td>
                                        <td>{{ substr((string) $event->jam_mulai, 0, 5) }}–{{ substr((string) $event->jam_selesai, 0, 5) }}
                                        </td>
                                        <td>{{ $event->nama_ruangan }}</td>
                                        <td>{{ $event->nama_prodi }}</td>
                                        <td>{{ $event->nama_kelas }}</td>
                                        <td>{{ $event->nama_mk }}</td>
                                        <td>{{ $event->nama_dosen }}</td>
                                        <td>{{ $event->jumlah_mahasiswa }}/{{ $event->kapasitas }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        @endforeach
                        @if ($printScheduleNumber === 0)
                            <tr>
                                <td colspan="9">Tidak terdapat jadwal untuk minggu ini.</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </section>

            @if (!$showAllProdi)
                @include('schedule.partials.week-panel-table')
            @else
                @include('schedule.partials.week-grid')
            @endif
        @else
            <main class="semester-empty-state">
                <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                <h2>Kalender {{ $activeSemester }} Belum Tersedia</h2>
                @if (auth()->user()->canManageAccess())
                    <p>Tetapkan tanggal hari Senin sebagai awal Minggu 1. Kalender untuk Minggu 1–16 akan disusun
                        berdasarkan tanggal tersebut.</p>
                    <form action="{{ route('schedule.calendar.start') }}" method="POST"
                        class="semester-calendar-form">
                        @csrf
                        <label class="field-label" for="semesterStartDate">TANGGAL AWAL MINGGU 1</label>
                        <input type="date" id="semesterStartDate" name="tanggal_mulai" class="form-control"
                            value="{{ old('tanggal_mulai') }}" required>
                        @error('tanggal_mulai')
                            <small class="text-danger">{{ $message }}</small>
                        @enderror
                        <button type="submit" class="btn btn-teal mt-3">Buat Kalender</button>
                    </form>
                @else
                    <p>Kalender semester belum tersedia. Hubungi admin utama.</p>
                @endif
            </main>
        @endif
    </div>

    @include('schedule.partials.modals')
    @include('schedule.partials.scripts')

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('js/modules/master.js') }}?v={{ filemtime(public_path('js/modules/master.js')) }}"></script>
    <script
        src="{{ asset('js/modules/schedule-search.js') }}?v={{ filemtime(public_path('js/modules/schedule-search.js')) }}">
    </script>
    <script src="{{ asset('js/modules/schedule.js') }}?v={{ filemtime(public_path('js/modules/schedule.js')) }}"></script>
    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}"></script>
    <script src="{{ asset('js/custom-select.js') }}?v={{ filemtime(public_path('js/custom-select.js')) }}"></script>
    <script src="{{ asset('js/date-picker.js') }}?v={{ filemtime(public_path('js/date-picker.js')) }}"></script>
    <script
        src="{{ asset('js/modules/form-validation.js') }}?v={{ filemtime(public_path('js/modules/form-validation.js')) }}">
    </script>
    <script>
        (() => {
            const printButton = document.querySelector('#btnCetakPdf');
            if (!printButton) return;

            printButton.addEventListener('click', async () => {
                const body = document.body;
                body.classList.add('schedule-print-preview');
                if (document.fonts?.ready) await document.fonts.ready;

                window.addEventListener('afterprint', () => {
                    body.classList.remove('schedule-print-preview');
                }, {
                    once: true
                });

                window.print();
            });
        })();
    </script>
</body>

</html>
