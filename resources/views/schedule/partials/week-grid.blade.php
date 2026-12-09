<section class="panel week-panel week-grid-panel">
    <div class="panel-head week-head">
        <span class="badge-soft"><i class="bi bi-clock me-1"></i>100 menit / sesi</span>
        <span class="grid-scroll-hint">
            <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
            Geser tabel ke samping untuk melihat ruangan lainnya
        </span>
    </div>
    <nav class="schedule-day-switch" aria-label="Pilih hari jadwal">
        @foreach ($activeWeek['days'] as $day)
            <a href="{{ route('schedule.index', ['week' => $activeWeekStart->toDateString(), 'prodi' => 'all', 'day' => $day['date']]) }}"
                class="schedule-day-link {{ $activeDayDate === $day['date'] ? 'active' : '' }}"
                @if ($activeDayDate === $day['date']) aria-current="date" @endif>
                <span>{{ $day['label'] }}</span>
                <small>{{ \Carbon\Carbon::parse($day['date'])->translatedFormat('d M') }}</small>
            </a>
        @endforeach
    </nav>
    <div class="panel-body no-pad">
        @foreach ($displayDays as $day)
            <div class="day-section" data-day-label="{{ $day['label'] }}" data-day-date="{{ $day['display'] }}">
                <h2 class="visually-hidden">{{ $day['label'] }}, {{ $day['display'] }}</h2>
                <div class="schedule-scroll">
                    <table class="room-grid">
                        <thead>
                            <tr>
                                <th scope="col" class="time-col">Pukul</th>
                                @foreach ($ruanganProdi as $r)
                                    <th scope="col" class="room-col" data-room="{{ $r->id_ruangan }}">
                                        <strong>{{ $r->nama_ruangan }}</strong><span>{{ $r->kapasitas }}
                                            kursi</span>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($day['slots'] as $slot)
                                @php
                                    $isFridayBreak =
                                        $day['label'] === 'Jumat' &&
                                        $slot['start'] >= '11:35' &&
                                        $slot['start'] < '13:00';
                                    $isHourStart = substr($slot['start'], 3, 2) === '00';
                                    $isHalfHour = substr($slot['start'], 3, 2) === '30';
                                @endphp
                                <tr class="hour-row {{ $isFridayBreak ? 'friday-break-row' : '' }} {{ $isHourStart ? 'hour-mark' : '' }} {{ $isHalfHour ? 'half-hour-mark' : '' }}"
                                    data-date="{{ $day['date'] }}" data-start="{{ $slot['start'] }}">
                                    @if ($isHourStart)
                                        <th rowspan="12"
                                            class="time-col time-hour-cell {{ $isFridayBreak ? 'break-time' : '' }}">
                                            <span>{{ $slot['start'] }}</span>
                                        </th>
                                    @endif
                                    @foreach ($ruanganProdi as $r)
                                        @php
                                            $roomEvents = $day['events'][$r->id_ruangan] ?? [];
                                            $e = $roomEvents[$slot['start']] ?? null;
                                            $offsetMinutes = 0;
                                            $durationMinutes = $e
                                                ? \Carbon\Carbon::parse($e->jam_mulai)->diffInMinutes(
                                                    \Carbon\Carbon::parse($e->jam_selesai),
                                                )
                                                : 0;
                                        @endphp
                                        <td class="room-cell {{ $isFridayBreak ? 'cell-break' : '' }}">
                                            @if ($e)
                                                @php $isBlockSchedule = in_array((int) $r->id_ruangan, $blockRoomIds, true) || in_array((int) $e->id_rombel, $blockRombelIds, true); @endphp
                                                <div role="button" tabindex="0"
                                                    class="schedule-card {{ $e->jumlah_mahasiswa > $e->kapasitas ? 'over-capacity' : '' }} {{ $isBlockSchedule ? 'schedule-card-blocked' : '' }}"
                                                    style="--event-offset: {{ $offsetMinutes }}; --event-duration: {{ $durationMinutes }};"
                                                    title="{{ $e->nama_mk }}" data-event-id="{{ $e->id_jadwal }}"
                                                    data-schedule-id="{{ $e->id_jadwal }}"
                                                    data-schedule-date="{{ $day['date'] }}"
                                                    data-schedule-time="{{ substr($e->jam_mulai, 0, 5) }}"
                                                    data-schedule-room="{{ $r->id_ruangan }}"
                                                    data-schedule-students="{{ $e->jumlah_mahasiswa }}"
                                                    data-schedule-lecturers="{{ implode(',', $e->id_dosen_list ?? []) }}"
                                                    data-schedule-method="{{ $e->metode }}"
                                                    data-schedule-location="{{ $e->jenis_tempat }}"
                                                    data-title="{{ $e->nama_mk }}" data-dosen="{{ $e->nama_dosen }}"
                                                    data-rombel="{{ $e->nama_kelas }}"
                                                    data-prodi="{{ $e->nama_prodi }}"
                                                    data-room="{{ $e->nama_ruangan }}"
                                                    data-room-id="{{ $r->id_ruangan }}"
                                                    data-date="{{ $day['date'] }}"
                                                    data-rombel-id="{{ $e->id_rombel }}"
                                                    data-blocked="{{ $isBlockSchedule ? '1' : '0' }}"
                                                    data-start="{{ substr($e->jam_mulai, 0, 5) }}"
                                                    data-end="{{ substr($e->jam_selesai, 0, 5) }}"
                                                    data-capacity="{{ $e->jumlah_mahasiswa }}/{{ $e->kapasitas }}"
                                                    data-time="{{ substr($e->jam_mulai, 0, 5) }} - {{ substr($e->jam_selesai, 0, 5) }}">
                                                    <span class="schedule-course">{{ $e->nama_mk }}</span>
                                                    <small
                                                        class="schedule-prodi">{{ $e->nama_prodi ?: 'Prodi belum diatur' }}</small>
                                                    <small>{{ $e->nama_kelas }} ·
                                                        {{ $e->jumlah_mahasiswa }}
                                                        mhs</small>
                                                    <small>{{ $e->nama_dosen }}</small>
                                                    <small class="schedule-time">{{ substr($e->jam_mulai, 0, 5) }}
                                                        - {{ substr($e->jam_selesai, 0, 5) }}</small>
                                                </div>
                                            @elseif ($isFridayBreak && $slot['start'] === '11:35')
                                                <span
                                                    class="break-slot"><span>Istirahat</span><small>11:35–13:00</small></span>
                                            @elseif ($isFridayBreak)
                                                <span class="break-slot-empty"></span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>
</section>
