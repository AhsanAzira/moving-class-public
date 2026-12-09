<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ValidateScheduleCapacitySeeder extends Seeder
{
    public function run(): void
    {
        $violations = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->whereColumn('ruangan.kapasitas', '<', 'rombel.jumlah_mahasiswa')
            ->select(
                'jadwal.id_jadwal',
                'jadwal.tanggal',
                'jadwal.jam_mulai',
                'rombel.nama_kelas',
                'rombel.jumlah_mahasiswa',
                'mata_kuliah.nama_mk',
                'ruangan.nama_ruangan',
                'ruangan.kapasitas'
            )
            ->get();

        if ($violations->isEmpty()) {
            return;
        }

        $details = $violations->take(10)->map(fn(object $schedule): string => sprintf(
            '#%d %s %s %s / %s: %s mahasiswa, kapasitas %s (%s)',
            $schedule->id_jadwal,
            $schedule->tanggal,
            substr((string) $schedule->jam_mulai, 0, 5),
            $schedule->nama_kelas,
            $schedule->nama_mk,
            $schedule->jumlah_mahasiswa,
            $schedule->kapasitas,
            $schedule->nama_ruangan
        ))->implode('; ');

        throw new RuntimeException(sprintf(
            'Proses dibatalkan: %d jadwal masih melebihi kapasitas ruangan. %s',
            $violations->count(),
            $details
        ));
    }
}
