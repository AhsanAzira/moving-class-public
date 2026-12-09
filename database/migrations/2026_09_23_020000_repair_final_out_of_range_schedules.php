<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $reportPath = storage_path('app/hide-unavailable-rooms-report.json');
        if (! is_file($reportPath)) {
            return;
        }
        $moves = collect(json_decode(file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR)['dipindahkan'] ?? [])->keyBy('id_jadwal');
        $rows  = DB::table('jadwal')->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.tanggal', '>', '2026-11-06')->get([
            'jadwal.id_jadwal', 'jadwal.id_dosen', 'jadwal.id_rombel', 'jadwal.id_ruangan', 'jadwal.tanggal',
            'jadwal.jam_mulai', 'jadwal.jam_selesai', 'rombel.jumlah_mahasiswa',
        ]);
        $rooms = DB::table('ruangan')->where('status', 'Aktif')->whereNotNull('kapasitas')->where('kapasitas', '>', 0)
            ->get(['id_ruangan', 'kapasitas', 'catatan']);
        $occupied = [];
        foreach (DB::table('jadwal')->whereNotIn('id_jadwal', $rows->pluck('id_jadwal')->all())->get(['id_dosen', 'id_rombel', 'id_ruangan', 'tanggal', 'jam_mulai', 'jam_selesai']) as $item) {
            foreach (["room:{$item->id_ruangan}", "dosen:{$item->id_dosen}", "rombel:{$item->id_rombel}"] as $key) {
                $occupied[$item->tanggal][$key][] = [$item->jam_mulai, $item->jam_selesai];
            }
        }
        foreach ($rows as $row) {
            $source    = Carbon::parse($moves[$row->id_jadwal]['from_date'] ?? $row->tanggal);
            $weekStart = $source->copy()->startOfWeek(Carbon::MONDAY);
            $duration  = $this->minutes($row->jam_selesai) - $this->minutes($row->jam_mulai);
            $days      = array_values(array_unique(array_merge([$source->dayOfWeekIso - 1], [0, 1, 2, 3, 4])));
            $starts    = array_values(array_unique(array_merge([$this->minutes($row->jam_mulai)], range(8 * 60, 15 * 60 + 20, 5))));
            $found     = null;
            foreach ($days as $day) {
                foreach ($starts as $start) {
                    $end = $start + $duration;
                    if ($end > 17 * 60 || ($day === 4 && $start < 13 * 60 && $end > 11 * 60 + 35)) {
                        continue;
                    }

                    $date = $weekStart->copy()->addDays($day)->toDateString();
                    foreach ($rooms as $room) {
                        $s = $this->time($start);
                        $e = $this->time($end);
                        if ((int) $room->kapasitas < (int) $row->jumlah_mahasiswa || $this->blocked($room, Carbon::parse($date))
                            || $this->busy($occupied, $date, "room:{$room->id_ruangan}", $s, $e)
                            || $this->busy($occupied, $date, "dosen:{$row->id_dosen}", $s, $e)
                            || $this->busy($occupied, $date, "rombel:{$row->id_rombel}", $s, $e)) {
                            continue;
                        }

                        $found = [$date, $room->id_ruangan, $s, $e];
                        break 3;
                    }
                }
            }
            if (! $found) {
                continue;
            }

            [$date, $roomId, $start, $end] = $found;
            DB::table('jadwal')->where('id_jadwal', $row->id_jadwal)->update([
                'tanggal'   => $date, 'hari'         => Carbon::parse($date)->locale('id')->dayName,
                'jam_mulai' => $start, 'jam_selesai' => $end, 'id_ruangan' => $roomId, 'updated_at' => now(),
            ]);
            foreach (["room:{$roomId}", "dosen:{$row->id_dosen}", "rombel:{$row->id_rombel}"] as $key) {
                $occupied[$date][$key][] = [$start, $end];
            }

        }
    }

    private function minutes(string $time): int
    {[$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));return $h * 60 + $m;}
    private function time(int $minutes): string
    {return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);}
    private function busy(array $map, string $date, string $key, string $start, string $end): bool
    {foreach ($map[$date][$key] ?? [] as [$s, $e]) {
        if ($s < $end && $e > $start) {
            return true;
        }
    }

        return false;}
    private function blocked(object $room, Carbon $date): bool
    {
        $note = mb_strtolower(trim((string) $room->catatan), 'UTF-8');
        preg_match_all('/\d+/', $note, $matches);
        $weeks = array_map('intval', $matches[0] ?? []);
        $week  = 9 + Carbon::parse('2026-09-14')->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY), false);
        return str_contains($note, 'dipakai blok') && $weeks && $week >= min($weeks) && $week <= max($weeks);
    }
    public function down(): void
    {}
};
