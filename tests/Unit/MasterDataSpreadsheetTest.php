<?php

namespace Tests\Unit;

use App\Support\MasterDataSpreadsheet;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\TestCase;

class MasterDataSpreadsheetTest extends TestCase
{
    public function test_template_contains_the_expected_master_sheets_and_headers(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('master-template-', true) . '.xlsx';
        $spreadsheet = new MasterDataSpreadsheet();

        try {
            $spreadsheet->writeTemplate($path);
            $reader = new Reader();
            $reader->open($path);
            $sheets = [];
            $instructions = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getName() === 'Petunjuk') {
                    foreach ($sheet->getRowIterator() as $row) {
                        $instructions[] = $row->toArray()[0];
                    }
                    continue;
                }
                foreach ($sheet->getRowIterator() as $row) {
                    $sheets[$sheet->getName()] = $row->toArray();
                    break;
                }
            }
            $reader->close();
            unset($reader, $sheet, $row);
            gc_collect_cycles();

            self::assertSame([
                'Prodi' => ['nama_prodi', 'jenjang'],
                'Dosen' => ['nama_dosen'],
                'Ruangan' => ['nama_ruangan', 'kapasitas', 'jenis', 'catatan'],
                'Rombel' => ['nama_rombel', 'nama_prodi', 'semester', 'jumlah_mahasiswa'],
                'Mata Kuliah' => ['nama_mk', 'nama_prodi', 'semester', 'sks', 'metode(Praktik atau Teori)', 'jenis_tempat(Kelas, Lab, atau Daring)', 'dosen_1', 'dosen_2', 'dosen_3', 'dosen_4'],
            ], $sheets);
            self::assertContains('jenis pada sheet Ruangan hanya boleh diisi Teori atau Praktik. Status ruangan otomatis diisi Aktif.', $instructions);
            self::assertContains('Nama ruang yang diawali Lab harus bertipe Praktik. Jika kapasitas lab kosong atau null, kapasitas asumsi diambil dari jumlah mahasiswa rombel terbesar (minimal 30).', $instructions);
            self::assertContains('metode pada sheet Mata Kuliah dapat berisi Teori, Praktik, atau Teori/Praktik.', $instructions);
            self::assertContains('jenis_tempat pada sheet Mata Kuliah hanya boleh diisi satu pilihan: Kelas, Lab, atau Daring.', $instructions);
            self::assertContains('Isi dosen Mata Kuliah pada kolom dosen_1 sampai dosen_4. Jika semuanya kosong, dosen akan ditampilkan sebagai Dosen belum ditentukan.', $instructions);
        } finally {
            @unlink($path);
        }
    }

    public function test_empty_template_is_rejected_before_database_import(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('master-template-', true) . '.xlsx';
        $spreadsheet = new MasterDataSpreadsheet();

        try {
            $spreadsheet->writeTemplate($path);
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('belum berisi data');
            $spreadsheet->import($path);
        } finally {
            @unlink($path);
        }
    }
}
