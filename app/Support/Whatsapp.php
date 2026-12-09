<?php
namespace App\Support;

/** Build WhatsApp links and messages. */
class Whatsapp
{
    /** Normalize a local number to international format. */
    public static function normalize(?string $nomor): ?string
    {
        $digit = preg_replace('/\D+/', '', (string) $nomor) ?? '';

        if ($digit === '') {
            return null;
        }

        if (str_starts_with($digit, '62')) {
            // Already international.
        } elseif (str_starts_with($digit, '0')) {
            $digit = '62' . substr($digit, 1);
        } elseif (str_starts_with($digit, '8')) {
            $digit = '62' . $digit;
        }

        return strlen($digit) >= 10 ? $digit : null;
    }

    /** Return the first configured number that can be used by WhatsApp. */
    public static function firstValidNumber( ? string ...$numbers): ?string
    {
        foreach ($numbers as $number) {
            $normalized = self::normalize($number);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    /** Build a wa.me link. */
    public static function link(?string $nomor, ?string $pesan = null): ?string
    {
        $normal = self::normalize($nomor);

        if (! $normal) {
            return null;
        }

        $url = 'https://wa.me/' . $normal;

        return $pesan ? $url . '?text=' . rawurlencode($pesan) : $url;
    }

    /** Build an app deep link. */
    public static function appLink(?string $nomor, ?string $pesan = null): ?string
    {
        return self::protocolLink('whatsapp://send', $nomor, $pesan);
    }

    /** Build a WhatsApp Web link. */
    public static function webLink(?string $nomor, ?string $pesan = null): ?string
    {
        return self::protocolLink('https://web.whatsapp.com/send', $nomor, $pesan);
    }

    private static function protocolLink(string $url, ?string $nomor, ?string $pesan): ?string
    {
        $normal = self::normalize($nomor);

        if (! $normal) {
            return null;
        }

        $query = ['phone' => $normal];
        if ($pesan !== null && $pesan !== '') {
            $query['text'] = $pesan;
        }

        return $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** Format a room booking message. */
    public static function bookingMessage(
        string $namaPenanggungJawab,
        array $pengajuan,
    ): string {
        $namaPenanggungJawab = trim($namaPenanggungJawab) ?: 'Narahubung Admin';
        $fasilitas           = trim((string) ($pengajuan['fasilitas'] ?? '')) ?: 'Tidak ada';

        return "Yth. Bapak/Ibu {$namaPenanggungJawab},\n\n"
            . "Dengan hormat,\n"
            . "Perkenalkan, saya {$pengajuan['nama_pemohon']} dari {$pengajuan['prodi']} "
            . "({$pengajuan['rombel']}). Melalui pesan ini, saya bermaksud mengajukan "
            . "peminjaman ruangan untuk kegiatan berikut:\n\n"
            . "*RINCIAN PENGAJUAN*\n"
            . "• NIM/NIP pemohon: {$pengajuan['nim_nip']}\n"
            . "• Nomor HP/WhatsApp pemohon: " . ($pengajuan['nomor_hp'] ?? '-') . "\n"
            . "• Mata kuliah: {$pengajuan['nama_kegiatan']}\n"
            . "• Jenis penggunaan: {$pengajuan['jenis_penggunaan']}\n"
            . "• Ruangan: {$pengajuan['nama_ruangan']}\n"
            . "• Tanggal: {$pengajuan['tanggal']}\n"
            . "• Waktu: {$pengajuan['jam_mulai']}–{$pengajuan['jam_selesai']}\n"
            . "• Kebutuhan fasilitas: {$fasilitas}\n\n"
            . "Kiranya Bapak/Ibu berkenan menginformasikan ketersediaan ruangan serta "
            . "prosedur peminjaman yang perlu kami penuhi. Apabila diperlukan informasi "
            . "atau persyaratan tambahan, saya siap melengkapinya.\n\n"
            . "Atas perhatian dan bantuan Bapak/Ibu, saya ucapkan terima kasih.\n\n"
            . "Hormat saya,\n{$pengajuan['nama_pemohon']}";
    }

    /** Format a room move message. */
    public static function roomMoveMessage(string $namaPenanggungJawab, array $permintaan): string
    {
        $namaPenanggungJawab = trim($namaPenanggungJawab) ?: 'Narahubung Admin';
        $jadwal              = $permintaan['jadwal_asal'];
        $tanggalAsal         = \Carbon\Carbon::parse($jadwal->tanggal)->translatedFormat('l, d F Y');
        $jamMulaiAsal        = substr($jadwal->jam_mulai, 0, 5);
        $jamSelesaiAsal      = substr($jadwal->jam_selesai, 0, 5);

        return "Yth. Bapak/Ibu {$namaPenanggungJawab},\n\n"
            . "Dengan hormat,\n"
            . "Saya {$permintaan['nama_pemohon']} ingin mengajukan permohonan perpindahan ruangan "
            . "untuk jadwal perkuliahan berikut:\n\n"
            . "• NIM/NIP pemohon: {$permintaan['nim_nip']}\n"
            . "• Nomor HP/WhatsApp pemohon: " . ($permintaan['nomor_hp'] ?? '-') . "\n\n"
            . "*JADWAL SAAT INI*\n"
            . "• Mata kuliah: {$jadwal->nama_mk}\n"
            . "• Program studi/rombel: {$jadwal->nama_prodi} / {$jadwal->nama_kelas}\n"
            . "• Ruangan: {$jadwal->nama_ruangan}\n"
            . "• Tanggal: {$tanggalAsal}\n"
            . "• Waktu: {$jamMulaiAsal}–{$jamSelesaiAsal}\n\n"
            . "*RUANGAN DAN WAKTU YANG DIMOHONKAN*\n"
            . "• Ruangan tujuan: {$permintaan['nama_ruangan_tujuan']}\n"
            . "• Tanggal: {$permintaan['tanggal_tujuan']}\n"
            . "• Waktu: {$permintaan['jam_mulai_tujuan']}–{$permintaan['jam_selesai_tujuan']}\n\n"
            . "Mohon konfirmasi apakah perpindahan tersebut dapat diproses. Saya bersedia "
            . "menyesuaikan permohonan apabila ruangan atau waktu yang diajukan tidak tersedia.\n\n"
            . "Atas perhatian dan bantuannya, saya ucapkan terima kasih.\n\n"
            . "Hormat saya,\n{$permintaan['nama_pemohon']}";
    }

    /** Format an administrator's booking decision message to the applicant. */
    public static function bookingDecisionMessage(array $pengajuan, string $decision): string
    {
        $status = $decision === 'approved' ? 'DISETUJUI' : 'DITOLAK';
        $keterangan = $decision === 'approved'
            ? 'Pengajuan peminjaman ruangan Anda telah disetujui.'
            : 'Mohon maaf, pengajuan peminjaman ruangan Anda belum dapat disetujui.';

        if (($pengajuan['type'] ?? null) === 'room_move') {
            $keterangan = $decision === 'approved'
                ? 'Permintaan perpindahan ruangan Anda telah disetujui.'
                : 'Mohon maaf, permintaan perpindahan ruangan Anda belum dapat disetujui.';
        }

        return "Yth. {$pengajuan['nama_pemohon']},\n\n"
            . "Keputusan pengajuan Anda: *{$status}*.\n"
            . "{$keterangan}\n\n"
            . "*RINCIAN*\n"
            . "• Program studi/rombel: {$pengajuan['prodi']} / {$pengajuan['rombel']}\n"
            . "• Ruangan: {$pengajuan['nama_ruangan']}\n"
            . "• Tanggal: {$pengajuan['tanggal']}\n"
            . "• Waktu: {$pengajuan['jam_mulai']}–{$pengajuan['jam_selesai']}\n\n"
            . "Terima kasih.";
    }

    /** Format a phone number for display. */
    public static function display(?string $nomor): ?string
    {
        $normal = self::normalize($nomor);

        if (! $normal) {
            return null;
        }

        $lokal = '0' . substr($normal, 2);

        return trim(chunk_split($lokal, 4, '-'), '-');
    }
}
