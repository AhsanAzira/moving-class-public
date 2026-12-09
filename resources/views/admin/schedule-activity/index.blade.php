<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.theme-head')
    <title>Log Penggunaan Moving Class</title>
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
        href="{{ asset('css/modules/schedule-layout.css') }}?v={{ filemtime(public_path('css/modules/schedule-layout.css')) }}"
        rel="stylesheet">
    <link
        href="{{ asset('css/modules/schedule-activity.css') }}?v={{ filemtime(public_path('css/modules/schedule-activity.css')) }}-layout-2"
        rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}?v={{ filemtime(public_path('css/theme.css')) }}" rel="stylesheet">
</head>

<body class="schedule-activity-page">
    <main class="app-shell">
        <header class="schedule-activity-header">
            <div>
                <a class="schedule-activity-back-button" href="{{ route('schedule.index') }}">
                    <span>Kembali ke jadwal</span>
                </a>
                <h1><i class="bi bi-clipboard-data me-2" aria-hidden="true"></i>Log Penggunaan Moving Class</h1>
                <p>{{ $semester }} · {{ \Carbon\Carbon::parse($from)->translatedFormat('d M Y') }} –
                    {{ \Carbon\Carbon::parse($to)->translatedFormat('d M Y') }}</p>
                <p class="schedule-activity-print-filters">Program studi: {{ $prodiFilterLabel }} · Ruangan:
                    {{ $roomFilterLabel }}</p>
            </div>
            <div class="schedule-activity-header-actions">
                <button class="btn btn-teal schedule-activity-print-button" type="button" data-print-report>
                    <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Cetak PDF
                </button>
                <div class="theme-brand-group">
                    <button type="button" class="btn theme-toggle" data-theme-toggle aria-label="Aktifkan mode gelap"
                        aria-pressed="false" title="Aktifkan mode gelap">
                        <span class="theme-toggle-knob" aria-hidden="true">
                            <i class="bi bi-sun theme-toggle-sun"></i>
                            <i class="bi bi-moon theme-toggle-moon"></i>
                        </span>
                    </button>
                </div>
            </div>
        </header>

        <section class="panel schedule-activity-filter mb-3">
            <div class="panel-head">
                <div>Filter log</div>
            </div>
            <div class="panel-body">
                <form method="GET" class="schedule-activity-filter-form" data-schedule-activity-filters>
                    <div>
                        <label class="field-label" for="from">DARI TANGGAL</label>
                        <input class="form-control" type="date" id="from" name="from"
                            value="{{ $from }}" min="{{ $semesterStart }}" max="{{ $semesterEnd }}">
                    </div>
                    <div>
                        <label class="field-label" for="to">SAMPAI TANGGAL</label>
                        <input class="form-control" type="date" id="to" name="to"
                            value="{{ $to }}" min="{{ $semesterStart }}" max="{{ $semesterEnd }}">
                    </div>
                    @unless (auth()->user()->isProgramAdmin())
                        <div>
                            <label class="field-label" for="id_prodi">PROGRAM STUDI</label>
                            <select class="form-select" id="id_prodi" name="id_prodi">
                                <option value="">Semua prodi</option>
                                @foreach ($prodi as $item)
                                    <option value="{{ $item->id_prodi }}" @selected((string) $idProdi === (string) $item->id_prodi)>
                                        {{ $item->nama_prodi }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endunless
                    <div>
                        <label class="field-label" for="id_ruangan">RUANGAN</label>
                        <select class="form-select" id="id_ruangan" name="id_ruangan">
                            <option value="">Semua ruangan</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id_ruangan }}" @selected((string) $idRuangan === (string) $room->id_ruangan)>
                                    {{ $room->nama_ruangan }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
        </section>

        <section class="schedule-activity-stats" aria-label="Ringkasan penggunaan">
            <article class="schedule-activity-stat">
                <i class="bi bi-calendar-check" aria-hidden="true"></i>
                <span>Total sesi kelas</span>
                <strong>{{ number_format($summary['classes']) }}</strong>
            </article>
            <article class="schedule-activity-stat">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>Total waktu terjadwal</span>
                <strong>{{ intdiv($summary['minutes'], 60) }} jam {{ $summary['minutes'] % 60 }} menit</strong>
            </article>
            <article class="schedule-activity-stat">
                <i class="bi bi-door-open" aria-hidden="true"></i>
                <span>Ruangan digunakan</span>
                <strong>{{ number_format($summary['rooms']) }}</strong>
            </article>
            <article class="schedule-activity-stat">
                <i class="bi bi-mortarboard" aria-hidden="true"></i>
                <span>Program studi</span>
                <strong>{{ number_format($summary['programs']) }}</strong>
            </article>
        </section>

        <section class="schedule-activity-charts" aria-label="Grafik penggunaan ruang">
            <details class="panel schedule-activity-chart-card schedule-activity-accordion">
                <summary class="panel-head schedule-activity-accordion-heading">
                    <span><i class="bi bi-door-open me-2" aria-hidden="true"></i>Penggunaan ruangan per prodi</span>
                    <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
                </summary>
                <div class="panel-body">
                    @forelse ($byProgramRoom as $row)
                        <div class="room-chart-row"
                            title="{{ $row->nama_prodi }} · {{ $row->nama_ruangan }}: {{ $row->jumlah_kelas }} sesi">
                            <div class="room-chart-label">
                                <span>{{ $row->nama_prodi }}</span>
                                <small>{{ $row->nama_ruangan }}</small>
                            </div>
                            <div class="room-chart-track" aria-hidden="true">
                                <span style="width: {{ max(3, ($row->jumlah_kelas / $roomChartMax) * 100) }}%"></span>
                            </div>
                            <strong>{{ $row->jumlah_kelas }}</strong>
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada penggunaan pada periode ini.</p>
                    @endforelse
                </div>
            </details>

            <details class="panel schedule-activity-chart-card schedule-activity-accordion">
                <summary class="panel-head schedule-activity-accordion-heading">
                    <span><i class="bi bi-calendar-week me-2" aria-hidden="true"></i>Hari dan jam mulai</span>
                    <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
                </summary>
                <div class="panel-body">
                    @if ($hourSlots->isNotEmpty())
                        <div class="time-heatmap-wrap">
                            <div class="time-heatmap" style="--heatmap-columns: {{ $hourSlots->count() }}">
                                <span class="heatmap-corner">HARI</span>
                                @foreach ($hourSlots as $hour)
                                    <span class="heatmap-hour">{{ $hour }}</span>
                                @endforeach
                                @foreach ($timeHeatmap as $day)
                                    <strong class="heatmap-day">{{ $day->hari }}</strong>
                                    @foreach ($hourSlots as $hour)
                                        @php
                                            $sessions = $day->counts[$hour] ?? 0;
                                            $intensity =
                                                $sessions === 0
                                                    ? 0
                                                    : 0.16 + (0.84 * $sessions) / max(1, $byTime->max('jumlah_kelas'));
                                        @endphp
                                        <span class="heatmap-cell {{ $sessions === 0 ? 'is-empty' : '' }}"
                                            style="--heatmap-intensity: {{ min(1, $intensity) }}"
                                            title="{{ $day->hari }} {{ $hour }}: {{ $sessions }} sesi"
                                            aria-label="{{ $day->hari }} jam {{ $hour }}: {{ $sessions }} sesi">{{ $sessions ?: '—' }}</span>
                                    @endforeach
                                @endforeach
                            </div>
                        </div>
                    @else
                        <p class="text-muted mb-0">Belum ada penggunaan pada periode ini.</p>
                    @endif
                </div>
            </details>

            <details
                class="panel schedule-activity-chart-card schedule-activity-date-chart schedule-activity-accordion">
                <summary class="panel-head schedule-activity-accordion-heading">
                    <span><i class="bi bi-bar-chart-fill me-2" aria-hidden="true"></i>Jumlah penggunaan per
                        tanggal</span>
                    <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
                </summary>
                <div class="panel-body">
                    @if ($usage->isNotEmpty())
                        <div class="date-chart-summary" aria-label="Ringkasan penggunaan harian">
                            <div>
                                <span>Total sesi</span>
                                <strong>{{ number_format($summary['classes']) }}</strong>
                            </div>
                            <div>
                                <span>Hari digunakan</span>
                                <strong>{{ number_format($activeDays) }} dari
                                    {{ number_format($dailyChart->count()) }} hari</strong>
                            </div>
                            <div>
                                <span>Rata-rata per hari</span>
                                <strong>{{ number_format($dailyAverage, 1, ',', '.') }} sesi</strong>
                            </div>
                            <div>
                                <span>Tanggal tersibuk</span>
                                <strong>{{ \Carbon\Carbon::parse($busiestDay->date)->translatedFormat('d M Y') }} ·
                                    {{ $busiestDay->count }} sesi</strong>
                            </div>
                        </div>
                        <div class="date-chart-wrap">
                            <svg class="date-chart" width="{{ $dailyChartWidth }}" height="310"
                                viewBox="0 0 {{ $dailyChartWidth }} 310" role="img"
                                aria-labelledby="daily-chart-title daily-chart-description">
                                <title id="daily-chart-title">Jumlah sesi kelas berdasarkan tanggal</title>
                                <desc id="daily-chart-description">Grafik batang mencakup {{ $dailyChart->count() }}
                                    hari pada rentang filter. Setiap batang menunjukkan jumlah sesi kelas pada tanggal
                                    tersebut, dan semua tanggal ditampilkan lengkap pada sumbu X. Arahkan kursor ke
                                    batang untuk melihat jumlah sesi dan durasi terjadwal.</desc>
                                @foreach ($dailyChartTicks as $tick)
                                    <line x1="{{ $dailyChartLeft }}" x2="{{ $dailyChartRight }}"
                                        y1="{{ $tick->y }}" y2="{{ $tick->y }}"
                                        class="date-chart-gridline" />
                                    <text x="{{ $dailyChartLeft - 12 }}" y="{{ $tick->y + 4 }}"
                                        class="date-chart-tick" text-anchor="end">{{ $tick->value }}</text>
                                @endforeach
                                <text x="16" y="138" class="date-chart-axis-title" text-anchor="middle"
                                    transform="rotate(-90 16 138)">Jumlah sesi kelas</text>
                                @foreach ($dailyChart as $point)
                                    <rect x="{{ $point->barX }}" y="{{ $point->barY }}"
                                        width="{{ $point->barWidth }}" height="{{ $point->barHeight }}"
                                        rx="3"
                                        class="date-chart-bar {{ $point->count === 0 ? 'is-empty' : '' }}"
                                        aria-label="{{ \Carbon\Carbon::parse($point->date)->translatedFormat('d M Y') }}: {{ $point->count }} sesi">
                                        <title>{{ \Carbon\Carbon::parse($point->date)->translatedFormat('d M Y') }}:
                                            {{ $point->count }} sesi · {{ $point->count * $sessionDurationMinutes }}
                                            menit terjadwal</title>
                                    </rect>
                                    @if ($point->count > 0)
                                        <text x="{{ $point->x }}" y="{{ max(18, $point->barY - 6) }}"
                                            class="date-chart-value" text-anchor="middle">{{ $point->count }}</text>
                                    @endif
                                    <text x="{{ $point->x }}" y="260" class="date-chart-label"
                                        text-anchor="middle">{{ \Carbon\Carbon::parse($point->date)->format('d/m/Y') }}</text>
                                @endforeach
                                <text x="{{ ($dailyChartLeft + $dailyChartRight) / 2 }}" y="296"
                                    class="date-chart-axis-title" text-anchor="middle">Tanggal</text>
                            </svg>
                        </div>
                    @else
                        <p class="text-muted mb-0">Belum ada penggunaan pada periode ini.</p>
                    @endif
                </div>
            </details>
        </section>

        <section class="panel schedule-activity-print-daily" aria-label="Jumlah penggunaan per tanggal">
            <div class="panel-head">Jumlah penggunaan per tanggal</div>
            <div class="panel-body no-pad">
                <div class="schedule-activity-table-wrap">
                    <table class="table schedule-activity-table mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Hari</th>
                                <th>Jumlah sesi</th>
                                <th>Total waktu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($dailyChart as $point)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($point->date)->translatedFormat('d M Y') }}</td>
                                    <td>{{ ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][\Carbon\Carbon::parse($point->date)->dayOfWeekIso - 1] }}
                                    </td>
                                    <td>{{ $point->count }}</td>
                                    <td>{{ intdiv($point->count * $sessionDurationMinutes, 60) }} jam
                                        {{ ($point->count * $sessionDurationMinutes) % 60 }} menit</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <details class="panel schedule-activity-accordion mb-3">
            <summary class="panel-head schedule-activity-accordion-heading">
                <span>Penggunaan berdasarkan hari dan jam mulai</span>
                <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
            </summary>
            <div class="panel-body no-pad">
                <div class="schedule-activity-table-wrap">
                    <table class="table schedule-activity-table mb-0">
                        <thead>
                            <tr>
                                <th>Hari</th>
                                <th>Jam mulai</th>
                                <th>Jumlah sesi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($byTime as $row)
                                <tr>
                                    <td>{{ $row->hari }}</td>
                                    <td>{{ $row->jam_mulai }}</td>
                                    <td>{{ $row->jumlah_kelas }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">Belum ada penggunaan pada
                                        periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </details>

        <details class="panel schedule-activity-accordion mb-3">
            <summary class="panel-head schedule-activity-accordion-heading">
                <span>Penggunaan ruangan per program studi</span>
                <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
            </summary>
            <div class="panel-body no-pad">
                <div class="schedule-activity-table-wrap">
                    <table class="table schedule-activity-table mb-0">
                        <thead>
                            <tr>
                                <th>Program studi</th>
                                <th>Ruangan</th>
                                <th>Jumlah sesi</th>
                                <th>Total waktu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($byProgramRoom as $row)
                                <tr>
                                    <td>{{ $row->nama_prodi }}</td>
                                    <td>{{ $row->nama_ruangan }}</td>
                                    <td>{{ $row->jumlah_kelas }}</td>
                                    <td>{{ intdiv($row->total_menit, 60) }} jam {{ $row->total_menit % 60 }} menit
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">Belum ada penggunaan pada
                                        periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </details>

        <details class="panel schedule-activity-accordion mb-3">
            <summary class="panel-head schedule-activity-accordion-heading">
                <span>Rincian jadwal dan waktu penggunaan</span>
                <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
            </summary>
            <div class="panel-body no-pad">
                <div class="schedule-activity-table-wrap">
                    <table class="table schedule-activity-table mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal / hari</th>
                                <th>Waktu</th>
                                <th>Ruangan</th>
                                <th>Program / rombel</th>
                                <th>Mata kuliah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($usage as $row)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($row->tanggal)->translatedFormat('d M Y') }}<small>{{ $row->hari }}</small>
                                    </td>
                                    <td>{{ substr($row->jam_mulai, 0, 5) }}–{{ substr($row->jam_selesai, 0, 5) }}</td>
                                    <td>{{ $row->nama_ruangan }}</td>
                                    <td>{{ $row->nama_prodi }}<small>{{ $row->nama_kelas }}</small></td>
                                    <td>{{ $row->nama_mk }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Tidak ada jadwal pada
                                        periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </details>

        <details class="panel schedule-activity-accordion">
            <summary class="panel-head schedule-activity-accordion-heading">
                <span>Riwayat perubahan jadwal</span>
                <i class="bi bi-chevron-down accordion-chevron" aria-hidden="true"></i>
            </summary>
            <div class="panel-body no-pad">
                <div class="schedule-activity-table-wrap">
                    <table class="table schedule-activity-table mb-0">
                        <thead>
                            <tr>
                                <th>Waktu dicatat</th>
                                <th>Aktivitas</th>
                                <th>Kelas / ruang</th>
                                <th>Jadwal</th>
                                <th>Oleh</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($changes as $change)
                                @php
                                    $detail = $change->after_data ?? ($change->before_data ?? []);
                                    $before = $change->before_data ?? [];
                                    $after = $change->after_data ?? [];
                                @endphp
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($change->created_at)->translatedFormat('d M Y, H:i') }}
                                    </td>
                                    <td>
                                        <span
                                            class="badge {{ $change->action === 'deleted' ? 'text-bg-danger' : ($change->action === 'created' ? 'text-bg-success' : 'text-bg-info') }}">
                                            {{ $change->action === 'deleted' ? 'Dihapus' : ($change->action === 'created' ? 'Ditambahkan' : 'Dipindahkan/diubah') }}
                                        </span>
                                        <small>{{ $change->reason }}</small>
                                    </td>
                                    <td>{{ $detail['nama_kelas'] ?? ($detail['rombel'] ?? '—') }} ·
                                        {{ $detail['nama_ruangan'] ?? ($detail['ruangan'] ?? '—') }}<small>{{ $detail['nama_mk'] ?? ($detail['mata_kuliah'] ?? '') }}</small>
                                    </td>
                                    <td>
                                        @if (
                                            $before &&
                                                $after &&
                                                ($before['tanggal'] !== $after['tanggal'] ||
                                                    $before['jam_mulai'] !== $after['jam_mulai'] ||
                                                    $before['ruangan'] !== $after['ruangan']))
                                            {{ $before['tanggal'] }}
                                            {{ $before['jam_mulai'] }}–{{ $before['jam_selesai'] }}
                                            →<small>{{ $after['tanggal'] }}
                                                {{ $after['jam_mulai'] }}–{{ $after['jam_selesai'] }} ·
                                                {{ $after['ruangan'] }}</small>
                                        @else
                                            {{ $detail['tanggal'] ?? '—' }}<small>{{ $detail['hari'] ?? '' }} ·
                                                {{ $detail['jam_mulai'] ?? '' }}–{{ $detail['jam_selesai'] ?? '' }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $change->actor_name ?? 'Sistem' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Belum ada perubahan jadwal.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
    </main>

    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}"></script>
    <script src="{{ asset('js/custom-select.js') }}?v={{ filemtime(public_path('js/custom-select.js')) }}"></script>
    <script src="{{ asset('js/date-picker.js') }}?v={{ filemtime(public_path('js/date-picker.js')) }}"></script>
    <script>
        const activityFilterForm = document.querySelector('[data-schedule-activity-filters]');
        if (activityFilterForm) {
            const fromDate = activityFilterForm.querySelector('[name="from"]');
            const toDate = activityFilterForm.querySelector('[name="to"]');

            const syncDateRange = () => {
                fromDate.max = toDate.value || fromDate.dataset.semesterEnd;
                toDate.min = fromDate.value || toDate.dataset.semesterStart;
            };

            fromDate.dataset.semesterEnd = fromDate.max;
            toDate.dataset.semesterStart = toDate.min;
            syncDateRange();

            activityFilterForm.addEventListener('change', (event) => {
                if (!event.target.matches('select, input[type="date"]')) return;
                if (event.target.matches('input[type="date"]') && !event.target.reportValidity()) return;

                syncDateRange();
                activityFilterForm.requestSubmit();
            });
        }

        document.querySelector('[data-print-report]')?.addEventListener('click', () => {
            const accordions = [...document.querySelectorAll('.schedule-activity-accordion')];
            const previousStates = accordions.map((accordion) => accordion.open);
            accordions.forEach((accordion) => {
                accordion.open = true;
            });

            window.addEventListener('afterprint', () => {
                accordions.forEach((accordion, index) => {
                    accordion.open = previousStates[index];
                });
            }, {
                once: true
            });

            window.print();
        });
    </script>
</body>

</html>
