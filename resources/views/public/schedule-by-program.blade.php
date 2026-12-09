@extends('public.layout')

@section('title', 'Jadwal Per Prodi')

@section('content')
    <div class="public-schedule-layout public-schedule-layout--full">
        <section class="panel">
            <div class="panel-head">
                <div><span class="panel-eyebrow">JADWAL PER PRODI</span>{{ $senin->translatedFormat('d M') }} -
                    {{ $jumat->translatedFormat('d M Y') }}</div>
                <span class="badge-soft"><i class="bi bi-calendar2-week me-1"></i>{{ $rows->count() }} jadwal</span>
            </div>
            <div class="panel-body">
                <form method="GET" class="row g-3" data-auto-submit>
                    <div class="col-md-4">
                        <label class="field-label" for="scheduleProgramStudy">PRODI</label>
                        <select id="scheduleProgramStudy" name="id_prodi" class="form-select">
                            @foreach ($prodiList as $p)
                                <option value="{{ $p->id_prodi }}" @selected((int) $p->id_prodi === (int) $idProdi)>{{ $p->nama_prodi }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="field-label" for="scheduleClassGroup">ROMBEL</label>
                        <select id="scheduleClassGroup" name="id_rombel" class="form-select">
                            <option value="all" @selected($idRombel === null)>Semua Rombel</option>
                            @foreach ($rombelList as $rb)
                                <option value="{{ $rb->id_rombel }}" @selected((int) $rb->id_rombel === (int) $idRombel)>
                                    {{ $rb->nama_kelas }} (Semester {{ $rb->semester }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="field-label" for="scheduleWeekDate">TANGGAL DALAM MINGGU</label>
                        <input id="scheduleWeekDate" type="date" name="week" class="form-control"
                            value="{{ $tanggalMinggu->toDateString() }}" min="{{ $semesterStart }}"
                            data-today="{{ now()->toDateString() }}" data-weekday-only>
                    </div>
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
                                <th scope="col">Hari</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Pukul</th>
                                <th scope="col">Mata Kuliah</th>
                                <th scope="col">Rombel</th>
                                <th scope="col">Jumlah Mahasiswa</th>
                                <th scope="col">Ruangan</th>
                                <th scope="col">Dosen</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $i => $row)
                                @php
                                    $jadwalSelesai = \Carbon\Carbon::parse(
                                        $row->tanggal . ' ' . $row->jam_selesai,
                                    )->isPast();
                                @endphp
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>{{ \Carbon\Carbon::parse($row->tanggal)->translatedFormat('l') }}</td>
                                    <td>{{ \Carbon\Carbon::parse($row->tanggal)->translatedFormat('d M Y') }}</td>
                                    <td>
                                        <i class="bi bi-clock me-1" aria-hidden="true"></i>
                                        {{ substr($row->jam_mulai, 0, 5) }} - {{ substr($row->jam_selesai, 0, 5) }}
                                        @if ($jadwalSelesai)
                                            <span class="public-schedule-ended public-schedule-ended-below">
                                                <i class="bi bi-check-circle" aria-hidden="true"></i>Sudah selesai
                                            </span>
                                        @endif
                                    </td>
                                    <td><strong>{{ $row->nama_mk }}</strong></td>
                                    <td>{{ $row->nama_kelas }}</td>
                                    <td>{{ $row->jumlah_mahasiswa }}</td>
                                    <td>{{ $row->nama_ruangan }}</td>
                                    <td>{{ $row->nama_dosen }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="excel-empty">Tidak terdapat jadwal untuk kriteria yang
                                        dipilih.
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
