<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadwal') || ! Schema::hasTable('rombel')) {
            return;
        }

        // Match the calendar anchor in ScheduleController::awalMinggu().
        $mingguSatuSenin = Carbon::parse('2026-09-14');
        $minggu9Senin    = $mingguSatuSenin->copy()->addWeeks(8);
        $minggu16Jumat   = $mingguSatuSenin->copy()->addWeeks(15)->addDays(4);

        $rows = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->leftJoin('prodi', 'rombel.id_prodi', '=', 'prodi.id_prodi')
            ->whereBetween('jadwal.tanggal', [$minggu9Senin->toDateString(), $minggu16Jumat->toDateString()])
            ->orderBy('jadwal.id_jadwal')
            ->get([
                'jadwal.id_jadwal', 'jadwal.id_rombel', 'jadwal.id_mk', 'jadwal.tanggal', 'jadwal.jam_mulai',
                'prodi.nama_prodi',
            ]);

        // Duplicates share the same rombel, course, date, and start time.
        $groups = [];
        foreach ($rows as $row) {
            $key            = $row->id_rombel . '|' . $row->id_mk . '|' . $row->tanggal . '|' . substr((string) $row->jam_mulai, 0, 5);
            $groups[$key][] = $row;
        }

        $dihapusIds = [];
        $perProdi   = []; // nama_prodi => ['sebelum'=>n,'duplikat_dihapus'=>n]
        foreach ($groups as $group) {
            $namaProdi                                = $group[0]->nama_prodi ?: '(Tanpa Prodi)';
            $perProdi[$namaProdi]['sebelum']          = ($perProdi[$namaProdi]['sebelum'] ?? 0) + count($group);
            $perProdi[$namaProdi]['duplikat_dihapus'] = ($perProdi[$namaProdi]['duplikat_dihapus'] ?? 0);
            if (count($group) > 1) {
                // Keep the oldest schedule row.
                usort($group, fn($a, $b) => $a->id_jadwal <=> $b->id_jadwal);
                for ($i = 1; $i < count($group); $i++) {
                    $dihapusIds[] = $group[$i]->id_jadwal;
                    $perProdi[$namaProdi]['duplikat_dihapus']++;
                }
            }
        }

        if (! empty($dihapusIds)) {
            DB::table('jadwal')->whereIn('id_jadwal', $dihapusIds)->delete();
        }

        ksort($perProdi);
        foreach ($perProdi as $nama => &$d) {
            $d['sesudah'] = $d['sebelum'] - $d['duplikat_dihapus'];
        }
        unset($d);

        $report = [
            'periode'                => $minggu9Senin->toDateString() . ' s/d ' . $minggu16Jumat->toDateString(),
            'total_baris_dicek'      => $rows->count(),
            'total_duplikat_dihapus' => count($dihapusIds),
            'per_prodi'              => $perProdi,
        ];

        @mkdir(storage_path('app'), 0755, true);
        file_put_contents(
            storage_path('app/dedupe-jadwal-weeks-9-16-report.json'),
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        Log::info('[dedupe-jadwal-9-16] Selesai.', [
            'dihapus' => count($dihapusIds),
            'dicek'   => $rows->count(),
        ]);
    }

    public function down(): void
    {
        // Duplicate deletion cannot be reversed.
    }
};
