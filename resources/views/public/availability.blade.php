@extends('public.layout')

@section('title', 'Hasil Ketersediaan')

@section('content')
    <section class="panel">
        <div class="panel-head">
            <div>
                <span class="panel-eyebrow">HASIL KETERSEDIAAN</span>
                {{ $ruangan->nama_ruangan }} &middot;
                {{ \Carbon\Carbon::parse($tanggal)->translatedFormat('l, d M Y') }}
            </div>
            <span class="badge-soft">
                <i class="bi bi-people me-1"></i>{{ $ruangan->kapasitas }} kursi &middot;
                {{ $ruangan->jenis === 'Teori' ? 'Kuliah' : ($ruangan->jenis === 'Praktik' ? 'Praktikum' : $ruangan->jenis) }}
            </span>
        </div>
        <div class="panel-body">
            <a href="{{ route('public.beranda') }}" class="btn btn-light">
                Cari kembali
            </a>
        </div>
        <div class="panel-body no-pad">
            @if ($diblok)
                <div class="alert alert-warning m-3 mb-0">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Ruangan ini tidak dapat digunakan pada
                    minggu yang dipilih.
                </div>
            @endif
            <p class="public-table-scroll-hint">
                <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                Geser tabel ke samping untuk melihat kolom lainnya
            </p>
            <div class="excel-table-wrap">
                <table class="excel-jadwal excel-jadwal-availability">
                    <thead>
                        <tr>
                            <th scope="col">Pukul</th>
                            <th scope="col">Nama Ruangan</th>
                            <th scope="col">Jenis Penggunaan</th>
                            <th scope="col">Kapasitas</th>
                            <th scope="col">Status</th>
                            <th scope="col">Pengajuan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($slot as $s)
                            @php
                                $pjLink =
                                    $hasAdminContact && !$s['is_locked']
                                        ? route('public.pengajuan.form', [
                                            'id_ruangan' => $ruangan->id_ruangan,
                                            'tanggal' => $tanggal,
                                            'jam_mulai' => $s['jam_mulai'],
                                        ])
                                        : null;
                            @endphp
                            <tr>
                                <td><strong>{{ $s['jam_mulai'] }} - {{ $s['jam_selesai'] }}</strong></td>
                                <td>{{ $ruangan->nama_ruangan }}</td>
                                <td>{{ $ruangan->jenis === 'Teori' ? 'Kuliah' : ($ruangan->jenis === 'Praktik' ? 'Praktikum' : $ruangan->jenis) }}
                                </td>
                                <td>{{ $ruangan->kapasitas }}</td>
                                <td>
                                    @if ($s['is_locked'])
                                        <span class="badge bg-warning text-dark">Sedang dipilih</span>
                                    @else
                                        <span class="badge bg-success">Tersedia</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($pjLink && !$s['is_locked'])
                                        <a class="wa-link room-booking-link" href="{{ $pjLink }}"
                                            title="Pilih narahubung akun admin untuk mengajukan peminjaman"
                                            aria-label="Ajukan peminjaman ruangan" data-room-booking-slot
                                            data-start="{{ $s['jam_mulai'] }}">
                                            <i class="bi bi-calendar2-plus" aria-hidden="true"></i>
                                        </a>
                                    @elseif ($hasAdminContact && $s['is_locked'])
                                        <button type="button" class="wa-link wa-link--locked border-0 bg-transparent"
                                            title="Slot sedang dipilih mahasiswa lain"
                                            aria-label="Slot sedang dipilih mahasiswa lain" disabled data-room-booking-slot
                                            data-start="{{ $s['jam_mulai'] }}">
                                            <i class="bi bi-calendar2-lock" aria-hidden="true"></i>
                                        </button>
                                        <small class="text-muted d-block text-center" data-lock-message>Formulir sedang
                                            diisi</small>
                                    @else
                                        <small class="text-muted">Narahubung admin belum tersedia</small>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="excel-empty">Tidak tersedia slot ruangan pada tanggal yang
                                    dipilih.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    @php
        $lockStatusUrl = route('public.pengajuan.lock-status', [
            'id_ruangan' => $ruangan->id_ruangan,
            'tanggal' => $tanggal,
        ]);
        $bookingFormUrlTemplate = route('public.pengajuan.form', [
            'id_ruangan' => $ruangan->id_ruangan,
            'tanggal' => $tanggal,
            'jam_mulai' => '__START__',
        ]);
    @endphp
    <script>
        (() => {
            if (!@json($hasAdminContact)) return;

            const slots = [...document.querySelectorAll('[data-room-booking-slot]')];
            if (!slots.length) return;

            const statusUrl = @json($lockStatusUrl);

            async function refreshLockedSlots() {
                try {
                    const response = await fetch(statusUrl, {
                        cache: 'no-store',
                        headers: {
                            Accept: 'application/json'
                        },
                    });
                    if (!response.ok) throw new Error('Status kunci ruangan gagal diperiksa.');
                    const result = await response.json();
                    const locked = new Set(result.jam_terkunci);

                    slots.forEach((slot) => {
                        const isLocked = locked.has(slot.dataset.start);
                        if (isLocked && slot.tagName === 'A') {
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'wa-link wa-link--locked border-0 bg-transparent';
                            button.title = 'Slot sedang dipilih mahasiswa lain';
                            button.setAttribute('aria-label', 'Slot sedang dipilih mahasiswa lain');
                            button.disabled = true;
                            button.dataset.roomBookingSlot = '';
                            button.dataset.start = slot.dataset.start;
                            button.innerHTML = '<i class="bi bi-calendar2-lock" aria-hidden="true"></i>';
                            slot.replaceWith(button);
                            button.insertAdjacentHTML('afterend',
                                '<small class="text-muted d-block text-center" data-lock-message>Formulir sedang diisi</small>'
                                );
                            slots[slots.indexOf(slot)] = button;
                        } else if (!isLocked && slot.tagName === 'BUTTON' && slot.dataset
                            .roomBookingSlot !== undefined) {
                            const lockMessage = slot.parentElement.querySelector('[data-lock-message]');
                            const link = document.createElement('a');
                            link.className = 'wa-link room-booking-link';
                            link.href = @json($bookingFormUrlTemplate).replace('__START__', slot.dataset
                                .start);
                            link.title = 'Pilih narahubung akun admin untuk mengajukan peminjaman';
                            link.setAttribute('aria-label', 'Ajukan peminjaman ruangan');
                            link.dataset.roomBookingSlot = '';
                            link.dataset.start = slot.dataset.start;
                            link.innerHTML = '<i class="bi bi-calendar2-plus" aria-hidden="true"></i>';
                            slot.replaceWith(link);
                            lockMessage?.remove();
                            slots[slots.indexOf(slot)] = link;
                        }
                    });
                } catch (error) {
                    console.error(error);
                }
            }

            refreshLockedSlots();
            window.setInterval(refreshLockedSlots, 10_000);
        })();
    </script>
@endpush
