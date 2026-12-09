<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $path = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($path)) {
            return;
        }

        $source = [];
        foreach (json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) as $row) {
            if (empty($row['tanggal']) || empty($row['rombel']) || empty($row['mata_kuliah']) || empty($row['jam_mulai']) || empty($row['jam_selesai'])) {
                continue;
            }
            $week           = Carbon::parse($row['tanggal'])->startOfWeek(Carbon::MONDAY)->toDateString();
            $key            = $week . '|' . $this->normalize((string) $row['rombel']) . '|' . $this->course((string) $row['mata_kuliah']);
            $source[$key][] = [substr($row['jam_mulai'], 0, 5), substr($row['jam_selesai'], 0, 5)];
        }
        foreach ($source as &$rows) {
            usort($rows, fn($left, $right) => $left[0] <=> $right[0]);
        }
        unset($rows);

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->select('jadwal.id_jadwal', 'jadwal.id_ruangan', 'jadwal.id_dosen', 'jadwal.id_rombel', 'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai', 'rombel.nama_kelas', 'mata_kuliah.nama_mk')
            ->orderBy('jadwal.id_jadwal')
            ->get()
            ->groupBy(fn($row) => Carbon::parse($row->tanggal)->startOfWeek(Carbon::MONDAY)->toDateString()
                . '|' . $this->normalize((string) $row->nama_kelas)
                . '|' . $this->course((string) $row->nama_mk));

        $updated = 0;
        $skipped = [];
        foreach ($schedules as $key => $group) {
            foreach ($group->values() as $index => $schedule) {
                if (! isset($source[$key][$index])) {
                    continue;
                }

                [$start, $end] = $source[$key][$index];
                $conflict      = DB::table('jadwal')
                    ->where('id_jadwal', '!=', $schedule->id_jadwal)
                    ->where('tanggal', $schedule->tanggal)
                    ->where('jam_mulai', '<', $end)
                    ->where('jam_selesai', '>', $start)
                    ->where(function ($query) use ($schedule) {
                        $query->where('id_ruangan', $schedule->id_ruangan)
                            ->orWhere('id_dosen', $schedule->id_dosen)
                            ->orWhere('id_rombel', $schedule->id_rombel);
                    })
                    ->exists();
                if ($conflict) {
                    $skipped[] = ['id_jadwal' => (int) $schedule->id_jadwal, 'tanggal' => $schedule->tanggal, 'jam_mulai' => $start, 'jam_selesai' => $end];
                    continue;
                }

                DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                    'jam_mulai'   => $start,
                    'jam_selesai' => $end,
                    'updated_at'  => now(),
                ]);
                $updated++;
            }
        }

        file_put_contents(storage_path('app/finalize-excel-schedule-times-report.json'), json_encode([
            'source' => basename($path), 'jadwal_disamakan' => $updated, 'dilewati_konflik' => $skipped,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function course(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        return $this->normalize(str_replace('*', '', $value));
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public function down(): void
    {
        // Source schedule times are not reverted automatically.
    }
};
