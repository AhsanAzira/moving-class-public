<?php
namespace App\Support;

use Illuminate\Support\Facades\DB;

class ScheduleActivityLogger
{
    public function snapshot(int $scheduleId): ?array
    {
        $schedule = DB::table('jadwal as j')
            ->join('rombel as r', 'j.id_rombel', '=', 'r.id_rombel')
            ->leftJoin('prodi as p', 'r.id_prodi', '=', 'p.id_prodi')
            ->leftJoin('ruangan as room', 'j.id_ruangan', '=', 'room.id_ruangan')
            ->leftJoin('mata_kuliah as mk', 'j.id_mk', '=', 'mk.id_mk')
            ->where('j.id_jadwal', $scheduleId)
            ->first([
                'j.id_jadwal',
                'r.id_prodi as rombel_prodi_id',
                'p.nama_prodi',
                'r.nama_kelas',
                'mk.nama_mk',
                'room.id_ruangan',
                'room.nama_ruangan',
                'j.tanggal',
                'j.hari',
                'j.jam_mulai',
                'j.jam_selesai',
                'j.semester_akademik',
            ]);

        if (! $schedule) {
            return null;
        }

        return [
            'id_jadwal'   => (int) $schedule->id_jadwal,
            'id_prodi'    => $schedule->rombel_prodi_id === null ? null : (int) $schedule->rombel_prodi_id,
            'prodi'       => $schedule->nama_prodi,
            'rombel'      => $schedule->nama_kelas,
            'mata_kuliah' => $schedule->nama_mk,
            'id_ruangan'  => $schedule->id_ruangan === null ? null : (int) $schedule->id_ruangan,
            'ruangan'     => $schedule->nama_ruangan,
            'tanggal'     => (string) $schedule->tanggal,
            'hari'        => $schedule->hari,
            'jam_mulai'   => substr((string) $schedule->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $schedule->jam_selesai, 0, 5),
            'semester'    => $schedule->semester_akademik,
        ];
    }

    public function record(
        string $action,
        ?array $before,
        ?array $after,
        ?int $scheduleId = null,
        ?string $reason = null,
    ): void {
        $snapshot = $after ?? $before ?? [];
        $user     = auth()->user();

        DB::table('schedule_activity_logs')->insert([
            'schedule_id'   => $scheduleId ?? ($snapshot['id_jadwal'] ?? null),
            'id_prodi'      => $snapshot['id_prodi'] ?? null,
            'id_ruangan'    => $snapshot['id_ruangan'] ?? null,
            'semester'      => $snapshot['semester'] ?? null,
            'schedule_date' => $after['tanggal'] ?? null,
            'previous_date' => $before['tanggal'] ?? null,
            'action'        => $action,
            'reason'        => $reason,
            'actor_user_id' => $user?->id,
            'actor_name'    => $user?->name,
            'before_data'   => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_data'    => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'created_at'    => now(),
        ]);
    }
}
