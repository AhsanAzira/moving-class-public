<?php
namespace App\Http\Controllers;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ScheduleActivityController extends ScheduleController
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        $semester = $this->semesterAktif();
        abort_unless($this->semesterMemilikiKalender($semester), 404, 'Kalender semester aktif belum tersedia.');

        $semesterStart = $this->awalSemesterJadwal()->toDateString();
        $semesterEnd   = $this->awalSemesterJadwal()
            ->addWeeks($this->jumlahMingguDitampilkan - 1)
            ->addDays(4)
            ->toDateString();
        $filters = $request->validate([
            'from'       => ['nullable', 'date_format:Y-m-d', 'after_or_equal:' . $semesterStart, 'before_or_equal:' . $semesterEnd],
            'to'         => ['nullable', 'date_format:Y-m-d', 'after_or_equal:' . $semesterStart, 'before_or_equal:' . $semesterEnd],
            'id_prodi'   => ['nullable', 'integer', 'exists:prodi,id_prodi'],
            'id_ruangan' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
        ]);

        $from = $filters['from'] ?? $semesterStart;
        $to   = $filters['to'] ?? $semesterEnd;
        abort_if($from > $to, 422, 'Tanggal awal tidak boleh setelah tanggal akhir.');

        $user    = $request->user();
        $idProdi = $user->isProgramAdmin()
            ? (int) $user->id_prodi
            : (isset($filters['id_prodi']) ? (int) $filters['id_prodi'] : null);
        $idRuangan = isset($filters['id_ruangan']) ? (int) $filters['id_ruangan'] : null;

        $usageQuery = DB::table('jadwal as j')
            ->join('rombel as r', 'j.id_rombel', '=', 'r.id_rombel')
            ->leftJoin('prodi as p', 'r.id_prodi', '=', 'p.id_prodi')
            ->leftJoin('ruangan as room', 'j.id_ruangan', '=', 'room.id_ruangan')
            ->leftJoin('mata_kuliah as mk', 'j.id_mk', '=', 'mk.id_mk')
            ->where('j.semester_akademik', $semester)
            ->whereBetween('j.tanggal', [$from, $to])
            ->when($idProdi !== null, fn($query) => $query->where('r.id_prodi', $idProdi))
            ->when($idRuangan !== null, fn($query) => $query->where('j.id_ruangan', $idRuangan));

        $usage = (clone $usageQuery)
            ->orderBy('j.tanggal')
            ->orderBy('j.jam_mulai')
            ->get([
                'j.id_jadwal',
                'r.id_prodi',
                'p.nama_prodi',
                'r.nama_kelas',
                'mk.nama_mk',
                'room.nama_ruangan',
                'j.tanggal',
                'j.hari',
                'j.jam_mulai',
                'j.jam_selesai',
            ]);

        $weekdays = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
        $usage->each(function (object $row) use ($weekdays): void {
            $row->hari = $weekdays[Carbon::parse($row->tanggal)->dayOfWeekIso - 1] ?? $row->hari;
        });

        $summary = [
            'classes'  => $usage->count(),
            'minutes'  => $usage->count() * $this->durasiMenit,
            'rooms'    => $usage->pluck('nama_ruangan')->filter()->unique()->count(),
            'programs' => $usage->pluck('nama_prodi')->filter()->unique()->count(),
        ];
        $byProgramRoom = $usage
            ->groupBy(fn($row): string => ($row->nama_prodi ?? 'Prodi tidak diketahui') . '|' . ($row->nama_ruangan ?? 'Ruangan tidak diketahui'))
            ->map(function ($rows): object {
                $first = $rows->first();

                return (object) [
                    'nama_prodi'   => $first->nama_prodi ?? 'Prodi tidak diketahui',
                    'nama_ruangan' => $first->nama_ruangan ?? 'Ruangan tidak diketahui',
                    'jumlah_kelas' => $rows->count(),
                    'total_menit'  => $rows->count() * $this->durasiMenit,
                ];
            })
            ->sortByDesc('jumlah_kelas')
            ->values();
        $byTime = $usage
            ->groupBy(fn($row): string => $row->hari . '|' . substr((string) $row->jam_mulai, 0, 5))
            ->map(function ($rows): object {
                $first = $rows->first();

                return (object) [
                    'hari'         => $first->hari,
                    'jam_mulai'    => substr((string) $first->jam_mulai, 0, 5),
                    'jumlah_kelas' => $rows->count(),
                ];
            })
            ->sortBy('jam_mulai')
            ->values();

        $hourSlots = $usage->pluck('jam_mulai')
            ->map(fn($time): string => substr((string) $time, 0, 5))
            ->unique()
            ->sort()
            ->values();
        $timeHeatmap = collect($weekdays)->map(function (string $day) use ($hourSlots, $usage): object {
            $counts = $hourSlots->mapWithKeys(function (string $hour) use ($day, $usage): array {
                $counts = $usage->filter(
                    fn($row): bool => $row->hari === $day && substr((string) $row->jam_mulai, 0, 5) === $hour
                )->count();

                return [$hour => $counts];
            });

            return (object) ['hari' => $day, 'counts' => $counts];
        });

        $usageByDate = $usage->countBy(fn($row): string => Carbon::parse($row->tanggal)->toDateString());
        $dailyCounts = collect(CarbonPeriod::create($from, $to))
            ->map(fn(Carbon $date): object => (object) [
                'date'  => $date->toDateString(),
                'count' => (int) ($usageByDate[$date->toDateString()] ?? 0),
            ])
            ->values();
        $dailyMax            = max(1, (int) $dailyCounts->max('count'));
        $dailyChartLeft      = 58;
        $dailyChartPlotWidth = max(840, $dailyCounts->count() * 88);
        $dailyChartRight     = $dailyChartLeft + $dailyChartPlotWidth;
        $dailyChartWidth     = $dailyChartRight + 20;
        $dailyChartBaseY     = 230;
        $dailyChartTopY      = 46;
        $dailyChartStep      = $dailyChartPlotWidth / max(1, $dailyCounts->count());
        $dailyChart          = $dailyCounts->map(function (object $point, int $index) use (
            $dailyCounts,
            $dailyMax,
            $dailyChartLeft,
            $dailyChartBaseY,
            $dailyChartTopY,
            $dailyChartStep
        ): object {
            $point->x         = $dailyChartLeft + ($index * $dailyChartStep) + ($dailyChartStep / 2);
            $point->barWidth  = min(36, $dailyChartStep * 0.55);
            $point->barHeight = ($point->count / $dailyMax) * ($dailyChartBaseY - $dailyChartTopY);
            $point->barX      = $point->x - ($point->barWidth / 2);
            $point->barY      = $dailyChartBaseY - $point->barHeight;

            return $point;
        });
        $dailyChartTicks = collect([0, (int) ceil($dailyMax / 2), $dailyMax])
            ->unique()
            ->values()
            ->map(fn(int $value): object => (object) [
                'value' => $value,
                'y'     => $dailyChartBaseY - ($value / $dailyMax) * ($dailyChartBaseY - $dailyChartTopY),
            ]);
        $activeDays             = $dailyCounts->where('count', '>', 0)->count();
        $dailyAverage           = $dailyChart->isEmpty() ? 0 : $summary['classes'] / $dailyChart->count();
        $busiestDay             = $dailyChart->sortByDesc('count')->first();
        $sessionDurationMinutes = $this->durasiMenit;
        $roomChartMax           = max(1, (int) $byProgramRoom->max('jumlah_kelas'));

        $changesQuery = DB::table('schedule_activity_logs')
            ->where('semester', $semester)
            ->where(function ($query) use ($from, $to): void {
                $query->whereBetween('schedule_date', [$from, $to])
                    ->orWhereBetween('previous_date', [$from, $to]);
            })
            ->when($idProdi !== null, fn($query) => $query->where('id_prodi', $idProdi))
            ->when($idRuangan !== null, fn($query) => $query->where('id_ruangan', $idRuangan))
            ->orderByDesc('created_at');
        $changes = $changesQuery->limit(200)->get();
        $changes->each(function (object $change): void {
            $change->before_data = $change->before_data === null
                ? null
                : json_decode($change->before_data, true, 512, JSON_THROW_ON_ERROR);
            $change->after_data = $change->after_data === null
                ? null
                : json_decode($change->after_data, true, 512, JSON_THROW_ON_ERROR);
        });
        $prodi = $user->isProgramAdmin()
            ? collect()
            : DB::table('prodi')->orderBy('nama_prodi')->get(['id_prodi', 'nama_prodi']);
        $rooms            = DB::table('ruangan')->orderBy('nama_ruangan')->get(['id_ruangan', 'nama_ruangan']);
        $prodiFilterLabel = $idProdi === null
            ? 'Semua prodi'
            : (string) DB::table('prodi')->where('id_prodi', $idProdi)->value('nama_prodi');
        $roomFilterLabel = $idRuangan === null
            ? 'Semua ruangan'
            : (string) DB::table('ruangan')->where('id_ruangan', $idRuangan)->value('nama_ruangan');

        return view('admin.schedule-activity.index', compact(
            'semester',
            'semesterStart',
            'semesterEnd',
            'from',
            'to',
            'idProdi',
            'idRuangan',
            'prodiFilterLabel',
            'roomFilterLabel',
            'prodi',
            'rooms',
            'summary',
            'byProgramRoom',
            'byTime',
            'hourSlots',
            'timeHeatmap',
            'dailyChart',
            'dailyChartTicks',
            'dailyChartLeft',
            'dailyChartRight',
            'dailyChartWidth',
            'activeDays',
            'dailyAverage',
            'busiestDay',
            'sessionDurationMinutes',
            'roomChartMax',
            'usage',
            'changes'
        ));
    }
}
