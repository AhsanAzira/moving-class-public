<?php
namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ScheduleJsonFile
{
    public function __construct(private readonly ?string $path = null)
    {
    }

    public function syncFromDatabase(): void
    {
        foreach (['jadwal', 'mata_kuliah', 'rombel', 'ruangan'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Tabel {$table} tidak tersedia untuk membuat JSON jadwal.");
            }
        }

        $weekStarts = [];
        if (Schema::hasTable('app_settings')) {
            $settings = DB::table('app_settings')->where('id_pengaturan', 1)->first();
            if ($settings) {
                foreach ([
                    'Semester Ganjil' => 'tanggal_mulai_ganjil',
                    'Semester Genap'  => 'tanggal_mulai_genap',
                ] as $semester => $column) {
                    if (Schema::hasColumn('app_settings', $column) && ! empty($settings->{$column})) {
                        $weekStarts[$semester] = Carbon::parse($settings->{$column})->startOfWeek(Carbon::MONDAY);
                    }
                }
            }
        }

        $rows = DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->orderBy('jadwal.tanggal')
            ->orderBy('jadwal.jam_mulai')
            ->orderBy('jadwal.id_jadwal')
            ->get([
                'jadwal.id_jadwal',
                'jadwal.id_mk',
                'jadwal.id_rombel',
                'jadwal.id_ruangan',
                'jadwal.id_dosen',
                'jadwal.tanggal',
                'jadwal.hari',
                'jadwal.jam_mulai',
                'jadwal.jam_selesai',
                'jadwal.semester_akademik',
                'jadwal.status',
                'mata_kuliah.nama_mk',
                'mata_kuliah.sks',
                'rombel.nama_kelas',
                'ruangan.nama_ruangan',
            ]);

        $lecturersBySchedule = [];
        if (Schema::hasTable('jadwal_dosen')) {
            $lecturersBySchedule = DB::table('jadwal_dosen')
                ->orderBy('id_dosen')
                ->get(['id_jadwal', 'id_dosen'])
                ->groupBy('id_jadwal')
                ->map(fn($lecturers) => $lecturers->pluck('id_dosen')->map(fn($id) => (int) $id)->all())
                ->all();
        }

        $schedules = $rows->map(function ($row) use ($weekStarts, $lecturersBySchedule): array {
            $courseName = (string) $row->nama_mk;
            if (! preg_match('/\(\s*\d+\s*SKS\s*\)$/iu', $courseName)) {
                $courseName .= ' (' . (int) $row->sks . ' SKS)';
            }

            $date      = Carbon::parse($row->tanggal);
            $weekStart = $weekStarts[$row->semester_akademik] ?? null;
            $week      = $weekStart
                ? $weekStart->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY), false) + 1
                : null;

            return [
                'id_jadwal'         => (int) $row->id_jadwal,
                'id_mk'             => (int) $row->id_mk,
                'id_rombel'         => (int) $row->id_rombel,
                'id_ruangan'        => (int) $row->id_ruangan,
                'id_dosen'          => $row->id_dosen !== null ? (int) $row->id_dosen : null,
                'dosen_ids'         => $lecturersBySchedule[$row->id_jadwal] ?? ($row->id_dosen !== null ? [(int) $row->id_dosen] : []),
                'rombel'            => (string) $row->nama_kelas,
                'mata_kuliah'       => $courseName,
                'sks'               => (int) $row->sks,
                'ruangan'           => (string) $row->nama_ruangan,
                'hari'              => (string) $row->hari,
                'tanggal'           => $date->toDateString(),
                'jam_mulai'         => substr((string) $row->jam_mulai, 0, 5),
                'jam_selesai'       => substr((string) $row->jam_selesai, 0, 5),
                'minggu'            => $week,
                'semester_akademik' => (string) $row->semester_akademik,
                'status'            => (string) $row->status,
            ];
        })->all();

        $path = $this->path ?? database_path('data/schedules.json');
        $json = json_encode(
            $schedules,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . PHP_EOL;
        $temporaryPath = tempnam(dirname($path), '.schedule-data-');
        if ($temporaryPath === false) {
            throw new RuntimeException('File sementara JSON jadwal tidak dapat dibuat.');
        }

        try {
            if (file_put_contents($temporaryPath, $json) !== strlen($json)) {
                throw new RuntimeException('File JSON jadwal tidak dapat ditulis lengkap.');
            }
            if (! rename($temporaryPath, $path)) {
                throw new RuntimeException('File JSON jadwal tidak dapat diperbarui.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }
}
