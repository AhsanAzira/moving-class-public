<?php
namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SynchronizeScheduleTimesSeeder extends Seeder
{
    public function run(): void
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
            $key            = $week . '|' . $this->rombelKey((string) $row['rombel']) . '|' . $this->course((string) $row['mata_kuliah']);
            $source[$key][] = [substr($row['jam_mulai'], 0, 5), substr($row['jam_selesai'], 0, 5)];
        }
        foreach ($source as &$rows) {
            usort($rows, fn($left, $right) => $left[0] <=> $right[0]);
        }

        unset($rows);

        $groups = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->select('jadwal.id_jadwal', 'jadwal.jam_mulai', 'jadwal.jam_selesai', 'jadwal.tanggal', 'rombel.nama_kelas', 'mata_kuliah.nama_mk')
            ->orderBy('jadwal.id_jadwal')
            ->get()
            ->groupBy(fn($row) => Carbon::parse($row->tanggal)->startOfWeek(Carbon::MONDAY)->toDateString()
                . '|' . $this->rombelKey((string) $row->nama_kelas) . '|' . $this->course((string) $row->nama_mk));

        $updated = 0;
        foreach ($groups as $key => $group) {
            if (! isset($source[$key]) || count($source[$key]) !== $group->count()) {
                continue;
            }

            foreach ($group->values() as $index => $schedule) {
                [$start, $end] = $source[$key][$index];
                if (substr((string) $schedule->jam_mulai, 0, 5) === $start && substr((string) $schedule->jam_selesai, 0, 5) === $end) {
                    continue;
                }

                DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                    'jam_mulai' => $start, 'jam_selesai' => $end, 'updated_at' => now(),
                ]);
                $updated++;
            }
        }

        file_put_contents(storage_path('app/seed-schedule-time-sync-report.json'), json_encode([
            'source' => basename($path), 'diperbarui' => $updated,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function rombelKey(string $value): string
    {
        $key = $this->normalize($value);
        return match ($key) {
            'd3 tlm sem 1 a', 'd3 tlm sem 1 b' => 'd3 tlm sem 1',
            default => $key,
        };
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
}
