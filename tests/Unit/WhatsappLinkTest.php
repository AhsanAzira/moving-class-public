<?php

namespace Tests\Unit;

use App\Support\Whatsapp;
use PHPUnit\Framework\TestCase;

class WhatsappLinkTest extends TestCase
{
    public function test_app_link_uses_whatsapp_protocol_and_preserves_message(): void
    {
        $link = Whatsapp::appLink('0812-3456-7890', "Halo admin\nSaya ingin meminjam ruang.");

        self::assertNotNull($link);
        self::assertSame('whatsapp://send', parse_url($link, PHP_URL_SCHEME).'://'.parse_url($link, PHP_URL_HOST).parse_url($link, PHP_URL_PATH));
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        self::assertSame('6281234567890', $query['phone']);
        self::assertSame("Halo admin\nSaya ingin meminjam ruang.", $query['text']);
    }

    public function test_web_fallback_uses_whatsapp_web_with_the_same_message(): void
    {
        $link = Whatsapp::webLink('6281234567890', 'Pesan pengajuan');

        self::assertNotNull($link);
        self::assertSame('https', parse_url($link, PHP_URL_SCHEME));
        self::assertSame('web.whatsapp.com', parse_url($link, PHP_URL_HOST));
        self::assertSame('/send', parse_url($link, PHP_URL_PATH));
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        self::assertSame('6281234567890', $query['phone']);
        self::assertSame('Pesan pengajuan', $query['text']);
    }

    public function test_app_and_web_links_reject_invalid_phone_numbers(): void
    {
        self::assertNull(Whatsapp::appLink('1234', 'Pesan'));
        self::assertNull(Whatsapp::webLink('1234', 'Pesan'));
    }

    public function test_first_valid_number_skips_an_invalid_number(): void
    {
        self::assertSame(
            '6281234567890',
            Whatsapp::firstValidNumber('invalid-number', '0812-3456-7890')
        );
        self::assertNull(Whatsapp::firstValidNumber('invalid-number', null));
    }

    public function test_booking_message_is_polite_and_includes_all_booking_details(): void
    {
        $message = Whatsapp::bookingMessage('Narahubung Admin', [
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'prodi' => 'D3 Keperawatan',
            'rombel' => 'D3 Wat SEM.1',
            'nama_kegiatan' => 'Kuliah',
            'jenis_penggunaan' => 'Kuliah',
            'nama_ruangan' => 'B3.01',
            'tanggal' => 'Senin, 12 Oktober 2026',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
            'fasilitas' => '',
        ]);

        self::assertStringStartsWith("Yth. Bapak/Ibu Narahubung Admin,\n\nDengan hormat,", $message);
        self::assertStringContainsString('*RINCIAN PENGAJUAN*', $message);
        self::assertStringContainsString('• NIM/NIP pemohon: NIM123456', $message);
        self::assertStringContainsString('• Nomor HP/WhatsApp pemohon: 081234567890', $message);
        self::assertStringContainsString('D3 Keperawatan (D3 Wat SEM.1)', $message);
        self::assertStringContainsString('• Mata kuliah: Kuliah', $message);
        self::assertStringContainsString('• Kebutuhan fasilitas: Tidak ada', $message);
        self::assertStringContainsString('prosedur peminjaman yang perlu kami penuhi', $message);
        self::assertStringEndsWith("Hormat saya,\nAhsan", $message);
    }

    public function test_booking_message_uses_default_recipient_when_name_is_blank(): void
    {
        $message = Whatsapp::bookingMessage('', [
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'prodi' => 'D3 Keperawatan',
            'rombel' => 'D3 Wat SEM.1',
            'nama_kegiatan' => 'Kuliah',
            'jenis_penggunaan' => 'Kuliah',
            'nama_ruangan' => 'B3.01',
            'tanggal' => 'Senin, 12 Oktober 2026',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
        ]);

        self::assertStringStartsWith('Yth. Bapak/Ibu Narahubung Admin,', $message);
    }

    public function test_booking_decision_message_includes_the_decision_and_booking_details(): void
    {
        $message = Whatsapp::bookingDecisionMessage([
            'nama_pemohon' => 'Ahsan',
            'prodi' => 'D3 Keperawatan',
            'rombel' => 'Kelas Ganjil',
            'nama_ruangan' => 'B3.01',
            'tanggal' => 'Senin, 12 Oktober 2026',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
        ], 'approved');

        self::assertStringContainsString('Keputusan pengajuan Anda: *DISETUJUI*.', $message);
        self::assertStringContainsString('D3 Keperawatan / Kelas Ganjil', $message);
        self::assertStringContainsString('B3.01', $message);
        self::assertStringContainsString('08:00–09:40', $message);
    }
}
