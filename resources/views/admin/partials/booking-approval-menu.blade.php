<div class="dropdown-menu booking-approval-menu dropdown-menu-start" data-booking-approval-menu>
    <div class="booking-approval-menu-title">
        <strong>Pengajuan persetujuan</strong>
        <span>{{ $unreadApprovalCount }} belum diputuskan</span>
    </div>
    @forelse ($approvalNotifications as $notification)
        @php($details = json_decode($notification->details, true) ?: [])
        <div class="booking-approval-item {{ $notification->decision_status === 'pending' ? 'is-unread' : '' }}">
            <div class="booking-approval-item-heading">
                <strong>{{ $details['nama_pemohon'] ?? 'Pemohon' }}</strong>
                <small>{{ \Carbon\Carbon::parse($notification->created_at)->diffForHumans() }}</small>
            </div>
            <p>
                @if (($details['type'] ?? null) === 'room_move')
                    {{ $details['nama_ruangan_asal'] ?? 'Ruangan asal' }}
                    {{ $details['tanggal_asal'] ?? '' }}
                    {{ $details['jam_mulai_asal'] ?? '' }}–{{ $details['jam_selesai_asal'] ?? '' }}
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                @endif
                {{ $details['nama_ruangan'] ?? 'Ruangan' }} ·
                {{ $details['tanggal'] ?? '' }} ·
                {{ $details['jam_mulai'] ?? '' }}–{{ $details['jam_selesai'] ?? '' }}
            </p>
            <small>
                {{ $details['prodi'] ?? '' }} · {{ $details['rombel'] ?? '' }} ·
                {{ $details['jenis_penggunaan'] ?? 'Peminjaman ruangan' }}
            </small>
            @if ($notification->decision_status === 'approved')
                <span class="badge bg-success">Diterima</span>
                @if ($notification->id_jadwal)
                    <small>Jadwal #{{ $notification->id_jadwal }} berhasil dibuat.</small>
                @endif
            @elseif ($notification->decision_status === 'rejected')
                <span class="badge bg-danger">Ditolak</span>
            @else
                @php($hasApplicantPhone = is_string($details['nomor_hp'] ?? null) && \App\Support\Whatsapp::normalize($details['nomor_hp']) !== null)
                @php($canApprove = $hasApplicantPhone && isset($details['id_prodi'], $details['id_rombel'], $details['id_mk'], $details['id_ruangan'], $details['tanggal'], $details['jam_mulai']))
                @unless ($hasApplicantPhone)
                    <small class="text-danger d-block mt-1">Nomor WhatsApp pemohon tidak tersedia; keputusan tidak dapat
                        dikirim.</small>
                @endunless
                <div class="d-flex gap-2 mt-2">
                    <form action="{{ route('admin.booking-approvals.approve', $notification->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-success" @disabled(!$canApprove)
                            @if (!$canApprove) title="{{ $hasApplicantPhone ? 'Pengajuan tidak memiliki data jadwal yang diperlukan' : 'Nomor WhatsApp pemohon tidak tersedia' }}" @endif>
                            {{ ($details['type'] ?? null) === 'room_move' ? 'Setujui perpindahan' : 'Setujui' }}
                        </button>
                    </form>
                    <form action="{{ route('admin.booking-approvals.reject', $notification->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger" @disabled(!$hasApplicantPhone)
                            @if (!$hasApplicantPhone) title="Nomor WhatsApp pemohon tidak tersedia" @endif>Tolak</button>
                    </form>
                </div>
            @endif
        </div>
    @empty
        <div class="booking-approval-empty">Belum ada permintaan persetujuan.</div>
    @endforelse
</div>
