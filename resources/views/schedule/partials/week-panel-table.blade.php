@php
    $week = $activeWeek;
    $hariUrut = ['Senin' => 1, 'Selasa' => 2, 'Rabu' => 3, 'Kamis' => 4, 'Jumat' => 5];
    $excelRows = [];
    foreach ($week['days'] as $day) {
        foreach ($day['events'] as $roomEvents) {
            foreach ($roomEvents as $event) {
                $excelRows[] = [
                    'id_jadwal' => $event->id_jadwal,
                    'tanggal' => $day['date'],
                    'hari' => $day['label'],
                    'jam_mulai' => substr($event->jam_mulai, 0, 5),
                    'jam_selesai' => substr($event->jam_selesai, 0, 5),
                    'jam_selesai' => substr($event->jam_selesai, 0, 5),
                    'nama_mk' => $event->nama_mk,
                    'jumlah_mahasiswa' => (int) $event->jumlah_mahasiswa,
                    'id_dosen_list' => $event->id_dosen_list ?? [],
                    'metode' => $event->metode,
                    'jenis_tempat' => $event->jenis_tempat,
                    'ruangan' => $event->nama_ruangan,
                    'id_ruangan' => $event->id_ruangan,
                    'rombel' => $event->nama_kelas,
                    'dosen' => $event->nama_dosen,
                    'prodi' => $event->nama_prodi,
                    'kapasitas' => $event->jumlah_mahasiswa . '/' . $event->kapasitas,
                    'editable' => true,
                ];
            }
        }
    }
    usort(
        $excelRows,
        fn($a, $b) => [$hariUrut[$a['hari']] ?? 99, $a['jam_mulai']] <=> [$hariUrut[$b['hari']] ?? 99, $b['jam_mulai']],
    );
@endphp

<section class="panel week-panel">
    <div class="panel-head week-head">
        <div><span class="panel-eyebrow">{{ $week['label'] }}</span>{{ $week['rangeLabel'] }}</div>
        <span class="badge-soft"><i class="bi bi-calendar2-week me-1"></i>{{ count($excelRows) }}
            jadwal</span>
    </div>
    <div class="panel-body no-pad">
        <div class="excel-table-wrap">
            <table class="excel-jadwal">
                <thead>
                    <tr>
                        <th scope="col">No</th>
                        <th scope="col">Mata Kuliah</th>
                        <th scope="col">Dosen</th>
                        <th scope="col">Jumlah Mahasiswa</th>
                        <th scope="col">Ruangan</th>
                        <th scope="col">Hari</th>
                        <th scope="col">Rombel</th>
                        <th scope="col">Pukul</th>
                        <th scope="col" class="excel-actions-heading">
                            {{ $isProgramAdmin ? 'Aksi' : 'Edit' }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($excelRows as $index => $row)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td><strong>{{ $row['nama_mk'] }}</strong></td>
                            <td>{{ $row['dosen'] }}</td>
                            <td>{{ $row['jumlah_mahasiswa'] }}</td>
                            <td>{{ $row['ruangan'] }}</td>
                            <td>{{ $row['hari'] }}</td>
                            <td>{{ $row['rombel'] }}</td>
                            <td>
                                <span class="excel-schedule-time" data-schedule-date="{{ $row['tanggal'] }}"
                                    data-schedule-end="{{ $row['jam_selesai'] }}">
                                    {{ $row['jam_mulai'] }} - {{ $row['jam_selesai'] }}
                                </span>
                                <small class="excel-schedule-status" hidden>Kelas sudah selesai</small>
                            </td>
                            <td class="excel-actions">
                                @if ($row['editable'])
                                    <button type="button" class="btn btn-sm btn-outline-secondary excel-edit-schedule"
                                        data-schedule-id="{{ $row['id_jadwal'] }}"
                                        data-schedule-date="{{ $row['tanggal'] }}"
                                        data-schedule-time="{{ $row['jam_mulai'] }}"
                                        data-schedule-end="{{ $row['jam_selesai'] }}"
                                        data-schedule-room="{{ $row['id_ruangan'] }}"
                                        data-schedule-students="{{ $row['jumlah_mahasiswa'] }}"
                                        data-schedule-lecturers="{{ implode(',', $row['id_dosen_list']) }}"
                                        data-schedule-method="{{ $row['metode'] }}"
                                        data-schedule-location="{{ $row['jenis_tempat'] }}"
                                        title="Edit ruangan, hari, dan jam" aria-label="Edit jadwal">
                                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger excel-delete-schedule"
                                        data-bs-toggle="modal" data-bs-target="#eventModal"
                                        data-schedule-id="{{ $row['id_jadwal'] }}"
                                        data-event-id="{{ $row['id_jadwal'] }}" data-title="{{ $row['nama_mk'] }}"
                                        data-rombel="{{ $row['rombel'] }}" data-prodi="{{ $row['prodi'] }}"
                                        data-dosen="{{ $row['dosen'] }}" data-room="{{ $row['ruangan'] }}"
                                        data-capacity="{{ $row['kapasitas'] }}"
                                        data-time="{{ $row['jam_mulai'] }} - {{ $row['jam_selesai'] }}"
                                        title="Hapus jadwal" aria-label="Hapus jadwal">
                                        <i class="bi bi-trash3" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="excel-empty">Tidak terdapat jadwal untuk program studi ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
