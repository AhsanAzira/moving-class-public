@extends('public.layout')

@section('title', 'Jadwal Per Ruangan')

@section('content')
    <div class="public-schedule-layout public-schedule-layout--full">
        <section class="panel">
            <div class="panel-head">
                <div>
                    <span class="panel-eyebrow">JADWAL PER RUANGAN</span>
                    @if ($mode === 'hari')
                        {{ $tanggal->translatedFormat('l, d F Y') }}
                    @else
                        {{ $senin->translatedFormat('d M') }} - {{ $jumat->translatedFormat('d M Y') }}
                    @endif
                </div>
                <span class="badge-soft"><i class="bi bi-calendar2-week me-1"></i>{{ $rows->count() }} jadwal</span>
            </div>

            <div class="panel-body">
                <form method="GET" class="row g-3 align-items-end" data-auto-submit>
                    <div class="col-md-4">
                        <label class="field-label" for="scheduleRoom">RUANGAN</label>
                        <select id="scheduleRoom" name="id_ruangan" class="form-select">
                            @foreach ($ruanganList as $r)
                                <option value="{{ $r->id_ruangan }}" @selected((int) $r->id_ruangan === (int) $idRuangan)>
                                    {{ $r->nama_ruangan }} - {{ $r->kapasitas }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="field-label" for="scheduleDisplayMode">TAMPILKAN</label>
                        <select id="scheduleDisplayMode" name="mode" class="form-select">
                            <option value="minggu" @selected($mode === 'minggu')>Per Minggu</option>
                            <option value="hari" @selected($mode === 'hari')>Per Hari</option>
                        </select>
                    </div>

                    @if ($mode === 'hari')
                        <div class="col-md-3">
                            <label class="field-label" for="scheduleDisplayDate">TANGGAL</label>
                            <input id="scheduleDisplayDate" type="date" name="tanggal" class="form-control"
                                value="{{ $tanggal->toDateString() }}" min="{{ now()->toDateString() }}"
                                data-today="{{ now()->toDateString() }}" data-weekday-only>
                        </div>
                    @else
                        <div class="col-md-3">
                            <label class="field-label" for="scheduleDisplayDate">TANGGAL DALAM MINGGU</label>
                            <input id="scheduleDisplayDate" type="date" name="week" class="form-control"
                                value="{{ $tanggalMinggu->toDateString() }}" min="{{ now()->toDateString() }}"
                                data-today="{{ now()->toDateString() }}" data-weekday-only>
                        </div>
                    @endif
                </form>
            </div>

            <div class="panel-body no-pad">
                <p class="public-table-scroll-hint">
                    <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                    Geser tabel ke samping untuk melihat kolom lainnya
                </p>
                <div class="excel-table-wrap">
                    <table class="excel-jadwal excel-jadwal-numbered">
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Prodi</th>
                                <th scope="col">Ruangan</th>
                                @if ($mode === 'minggu')
                                    <th scope="col">Hari</th>
                                @endif
                                <th scope="col">Pukul</th>
                                <th scope="col">Mata Kuliah</th>
                                <th scope="col">Pengajuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $i => $row)
                                @php
                                    $hasRoomContact =
                                        $hasAcademicContact || in_array((int) $row->id_prodi, $prodiContactIds, true);
                                    $pjLink = $hasRoomContact
                                        ? route('public.pengajuan.form', [
                                            'id_ruangan' => $row->id_ruangan,
                                            'id_jadwal' => $row->id_jadwal,
                                            'aksi' => 'pindah_ruangan',
                                        ])
                                        : null;
                                    $jadwalSelesai = \Carbon\Carbon::parse(
                                        $row->tanggal . ' ' . $row->jam_selesai,
                                    )->isPast();
                                @endphp
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>{{ $row->nama_prodi ?: '-' }}</td>
                                    <td>
                                        <strong>{{ $row->nama_ruangan }}</strong>
                                        <small
                                            class="d-block text-muted">{{ $row->jenis === 'Teori' ? 'Kuliah' : ($row->jenis === 'Praktik' ? 'Praktikum' : $row->jenis) }}
                                            · {{ $row->kapasitas }} kursi</small>
                                    </td>
                                    @if ($mode === 'minggu')
                                        <td>
                                            {{ \Carbon\Carbon::parse($row->tanggal)->translatedFormat('l') }}
                                            <small
                                                class="d-block text-muted">{{ \Carbon\Carbon::parse($row->tanggal)->translatedFormat('d M Y') }}</small>
                                        </td>
                                    @endif
                                    <td>
                                        <i class="bi bi-clock me-1"
                                            aria-hidden="true"></i>{{ substr($row->jam_mulai, 0, 5) }} -
                                        {{ substr($row->jam_selesai, 0, 5) }}
                                        @if ($jadwalSelesai)
                                            <span class="public-schedule-ended public-schedule-ended-below">
                                                <i class="bi bi-check-circle" aria-hidden="true"></i>Sudah selesai
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <strong>{{ $row->nama_mk }}</strong>
                                        <small class="d-block text-muted">{{ $row->nama_kelas }} ·
                                            {{ $row->nama_dosen }}</small>
                                    </td>
                                    <td>
                                        @if ($jadwalSelesai)
                                            <button type="button" class="wa-link room-booking-link border-0 bg-transparent"
                                                data-public-schedule-complete aria-label="Jadwal sudah selesai">
                                                <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                                            </button>
                                        @elseif ($pjLink)
                                            <a class="wa-link room-booking-link" href="{{ $pjLink }}"
                                                title="Pilih narahubung akun admin untuk mengajukan perpindahan"
                                                aria-label="Ajukan perpindahan ruangan">
                                                <i class="bi bi-calendar2-plus" aria-hidden="true"></i>
                                            </a>
                                        @else
                                            <small class="text-muted">Narahubung admin belum tersedia</small>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $mode === 'minggu' ? 7 : 6 }}" class="excel-empty">
                                        Tidak terdapat jadwal untuk ruangan ini pada
                                        {{ $mode === 'hari' ? 'tanggal' : 'minggu' }}
                                        yang dipilih.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection
