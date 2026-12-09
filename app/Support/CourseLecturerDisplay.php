<?php
namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CourseLecturerDisplay
{
    public function attach(Collection $scheduleRows): Collection
    {
        if ($scheduleRows->isEmpty()) {
            return $scheduleRows;
        }

        $namesBySchedule = DB::table('jadwal_dosen')
            ->join('dosen', 'jadwal_dosen.id_dosen', '=', 'dosen.id_dosen')
            ->whereIn('jadwal_dosen.id_jadwal', $scheduleRows->pluck('id_jadwal')->filter()->unique())
            ->orderBy('dosen.nama_dosen')
            ->get(['jadwal_dosen.id_jadwal', 'jadwal_dosen.id_dosen', 'dosen.nama_dosen'])
            ->groupBy('id_jadwal');

        $legacyLecturerIds = $scheduleRows
            ->filter(fn($row) => $namesBySchedule->get($row->id_jadwal, collect())->isEmpty() && ! empty($row->id_dosen))
            ->pluck('id_dosen')
            ->unique()
            ->values();
        $legacyNames = $legacyLecturerIds->isEmpty()
            ? collect()
            : DB::table('dosen')->whereIn('id_dosen', $legacyLecturerIds)->pluck('nama_dosen', 'id_dosen');

        foreach ($scheduleRows as $scheduleRow) {
            $scheduleLecturers          = $namesBySchedule->get($scheduleRow->id_jadwal, collect());
            $names                      = $scheduleLecturers->pluck('nama_dosen')->all();
            $scheduleRow->id_dosen_list = $scheduleLecturers->pluck('id_dosen')->map(fn($id) => (int) $id)->all();
            if (! $names && ! empty($scheduleRow->id_dosen)) {
                $legacyName                 = $legacyNames->get($scheduleRow->id_dosen);
                $names                      = $legacyName === null ? [] : [$legacyName];
                $scheduleRow->id_dosen_list = [(int) $scheduleRow->id_dosen];
            }
            $scheduleRow->nama_dosen = $names ? implode(' & ', $names) : 'Dosen belum ditentukan';
        }

        return $scheduleRows;
    }
}
