<?php
namespace App\Http\Controllers;

use App\Support\Whatsapp;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BookingApprovalNotificationController extends ScheduleController
{
    public function poll(Request $request): JsonResponse
    {
        $userId        = $request->user()->id;
        $notifications = DB::table('booking_approval_notifications')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->get();
        $pendingCount = DB::table('booking_approval_notifications')
            ->where('user_id', $userId)
            ->where('decision_status', 'pending')
            ->count();
        $menuHtml = view('admin.partials.booking-approval-menu', [
            'approvalNotifications' => $notifications,
            'unreadApprovalCount'   => $pendingCount,
        ])->render();

        return response()->json([
            'unread_count' => $pendingCount,
            'menu_html'    => $menuHtml,
        ]);
    }

    public function approve(Request $request, int $notificationId)
    {
        return $this->prepareDecision($request, $notificationId, 'approved');
    }

    public function reject(Request $request, int $notificationId)
    {
        return $this->prepareDecision($request, $notificationId, 'rejected');
    }

    public function decisionPage(Request $request, int $notificationId)
    {
        $pendingDecision = $request->session()->get('pending_booking_decision');
        if (
            ! is_array($pendingDecision)
            || (int) ($pendingDecision['notification_id'] ?? 0) !== $notificationId
        ) {
            $request->session()->reflash();

            return redirect()->route('schedule.index');
        }

        $notification = $this->ownedNotification($request, $notificationId);
        if ($notification->decision_status !== 'pending') {
            $request->session()->forget('pending_booking_decision');
            $request->session()->reflash();

            return redirect()->route('schedule.index');
        }

        return response()
            ->view('admin.booking-approval-decision', [
                'appActionUrl' => route('admin.booking-approvals.whatsapp', [$notificationId, 'app']),
                'webActionUrl' => route('admin.booking-approvals.whatsapp', [$notificationId, 'web']),
                'appLink'      => $pendingDecision['app_link'],
                'webLink'      => $pendingDecision['web_link'],
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function openDecisionWhatsapp(Request $request, int $notificationId, string $destination): JsonResponse
    {
        abort_unless(in_array($destination, ['app', 'web'], true), 404);

        $notification = $this->ownedNotification($request, $notificationId);
        abort_unless($notification->decision_status === 'pending', 409, 'Pengajuan ini sudah diputuskan.');

        $pendingDecision = $request->session()->get('pending_booking_decision');
        abort_unless(
            is_array($pendingDecision)
            && (int) ($pendingDecision['notification_id'] ?? 0) === $notificationId,
            410,
            'Sesi keputusan WhatsApp sudah berakhir.'
        );
        abort_unless(
            in_array($pendingDecision['decision'] ?? null, ['approved', 'rejected'], true),
            410,
            'Keputusan pengajuan tidak valid.'
        );

        $link = $pendingDecision[$destination . '_link'] ?? null;
        abort_unless(is_string($link), 410, 'Tautan WhatsApp tidak tersedia.');

        $request->session()->forget(['error', 'success']);
        if ($pendingDecision['decision'] === 'approved') {
            $this->finalizeApproval($request, $notificationId);
        } else {
            $this->finalizeRejection($request, $notificationId);
        }

        $updatedNotification = DB::table('booking_approval_notifications')
            ->where('id', $notificationId)
            ->first(['decision_status', 'id_jadwal']);
        abort_if(! $updatedNotification, 404);
        if ($updatedNotification->decision_status !== $pendingDecision['decision']) {
            return response()->json([
                'message' => $request->session()->get('error', 'Keputusan belum dapat disimpan. Periksa kembali pengajuan dan coba lagi.'),
            ], 422);
        }

        $request->session()->forget('pending_booking_decision');

        return response()->json([
            'whatsapp_url'    => $link,
            'decision_status' => $updatedNotification->decision_status,
            'schedule_id'     => $updatedNotification->id_jadwal,
            'message'         => $request->session()->get('success'),
            'warning'         => $request->session()->get('error'),
        ]);
    }

    private function prepareDecision(Request $request, int $notificationId, string $decision)
    {
        $notification = $this->ownedNotification($request, $notificationId);
        if ($notification->decision_status !== 'pending') {
            return redirect()->route('schedule.index')->with('error', 'Pengajuan ini sudah diputuskan sebelumnya.');
        }

        try {
            $details = json_decode($notification->details, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            report($exception);

            return redirect()->route('schedule.index')->with('error', 'Rincian pengajuan tidak dapat dibaca. Keputusan belum disimpan.');
        }

        if (
            ! is_array($details)
            || ! is_string($details['nomor_hp'] ?? null)
            || ! Whatsapp::normalize($details['nomor_hp'])
        ) {
            return redirect()->route('schedule.index')->with('error', 'Nomor WhatsApp pemohon tidak tersedia atau tidak valid. Keputusan belum disimpan.');
        }

        $requiredDetails = ['nama_pemohon', 'prodi', 'rombel', 'nama_ruangan', 'tanggal', 'jam_mulai', 'jam_selesai'];
        foreach ($requiredDetails as $key) {
            if (! isset($details[$key]) || $details[$key] === '') {
                $details[$key] = $key === 'nama_pemohon' ? 'Pemohon' : '-';
            }
        }

        $tanggal      = $details['tanggal'] ?? '';
        $dateParts    = is_string($tanggal) ? explode('-', $tanggal) : [];
        $hasValidDate = count($dateParts) === 3
        && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $tanggal) === 1
        && checkdate((int) $dateParts[1], (int) $dateParts[2], (int) $dateParts[0]);
        $details['tanggal'] = $hasValidDate
            ? Carbon::parse($tanggal)->translatedFormat('l, d F Y')
            : '-';
        $message = Whatsapp::bookingDecisionMessage($details, $decision);
        $appLink = Whatsapp::appLink($details['nomor_hp'], $message);
        $webLink = Whatsapp::webLink($details['nomor_hp'], $message);
        if (! $appLink || ! $webLink) {
            return redirect()->route('schedule.index')->with('error', 'Nomor WhatsApp pemohon tidak valid. Keputusan belum disimpan.');
        }

        $request->session()->put('pending_booking_decision', [
            'notification_id' => $notificationId,
            'decision'        => $decision,
            'app_link'        => $appLink,
            'web_link'        => $webLink,
        ]);

        return redirect()->route('admin.booking-approvals.decision', $notificationId);
    }

    private function finalizeApproval(Request $request, int $notificationId): RedirectResponse
    {
        $notification = $this->ownedNotification($request, $notificationId);
        if ($notification->decision_status !== 'pending') {
            return redirect()->route('schedule.index')->with('error', 'Pengajuan ini sudah diputuskan sebelumnya.');
        }

        try {
            $details = json_decode($notification->details, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            report($exception);

            return redirect()->route('schedule.index')->with('error', 'Rincian pengajuan tidak dapat dibaca. Pengajuan belum disetujui.');
        }

        if (! is_array($details)) {
            return redirect()->route('schedule.index')->with('error', 'Rincian pengajuan tidak dapat dibaca. Pengajuan belum disetujui.');
        }

        if (($details['type'] ?? null) === 'room_move') {
            return $this->approveRoomMove($request, $notificationId, $details);
        }

        if (! $this->hasScheduleDetails($details)) {
            return redirect()->route('schedule.index')->with('error', 'Pengajuan lama ini tidak memiliki data jadwal yang cukup untuk disetujui.');
        }

        try {
            $scheduleId = Cache::lock('schedule-date:' . $details['tanggal'], 15)
                ->block(10, function () use ($request, $notificationId, $details): int {
                    return DB::transaction(function () use ($request, $notificationId, $details): int {
                        $lockedNotification = DB::table('booking_approval_notifications')
                            ->where('id', $notificationId)
                            ->where('user_id', $request->user()->id)
                            ->lockForUpdate()
                            ->first();

                        abort_if(! $lockedNotification, 404);
                        if ($lockedNotification->decision_status !== 'pending') {
                            throw new RuntimeException('Pengajuan ini sudah diputuskan sebelumnya.');
                        }

                        $tanggal  = Carbon::createFromFormat('!Y-m-d', $details['tanggal']);
                        $jamMulai = Carbon::createFromFormat('!H:i', $details['jam_mulai'])->format('H:i');
                        if ($tanggal->toDateString() !== $details['tanggal'] || $tanggal->isWeekend()) {
                            throw new RuntimeException('Tanggal pengajuan tidak lagi valid untuk pembuatan jadwal.');
                        }
                        if (
                            $tanggal->lt(Carbon::today())
                            || ($tanggal->isToday() && $jamMulai <= now()->format('H:i'))
                        ) {
                            throw new RuntimeException('Waktu pengajuan sudah berlalu.');
                        }
                        if (! in_array($jamMulai, $this->jamMulaiValid($tanggal->toDateString()), true)) {
                            throw new RuntimeException('Waktu pengajuan tidak lagi sesuai dengan jam operasional.');
                        }

                        $idRombel      = (int) $details['id_rombel'];
                        $idProdi       = (int) $details['id_prodi'];
                        $idMataKuliah  = (int) $details['id_mk'];
                        $idRuangan     = (int) $details['id_ruangan'];
                        $semester      = $this->semesterBerdasarkanTanggal($tanggal);
                        $semesterStart = $this->tanggalMulaiSemester($semester);
                        if (
                            $semesterStart === null
                            || $tanggal->lt($semesterStart)
                            || $tanggal->gt($semesterStart->copy()->addWeeks($this->jumlahMingguDitampilkan - 1)->addDays(4))
                        ) {
                            throw new RuntimeException('Tanggal pengajuan berada di luar kalender semester.');
                        }

                        $rombel = DB::table('rombel')
                            ->where('id_rombel', $idRombel)
                            ->where('id_prodi', $idProdi)
                            ->where('aktif', true)
                            ->first();
                        $course = DB::table('mata_kuliah')->where('id_mk', $idMataKuliah)->first();
                        $room   = DB::table('ruangan')->where('id_ruangan', $idRuangan)->first();
                        if (! $rombel || ! $course) {
                            throw new RuntimeException('Rombel atau mata kuliah pengajuan sudah tidak tersedia.');
                        }
                        if (
                            (int) $course->id_prodi !== $idProdi
                            || (int) $course->semester !== (int) $rombel->semester
                        ) {
                            throw new RuntimeException('Mata kuliah tidak lagi sesuai dengan prodi atau semester rombel.');
                        }
                        if (
                            ! $room
                            || $room->status !== 'Aktif'
                            || in_array($idRuangan, $this->ruanganTersembunyiIds(), true)
                        ) {
                            throw new RuntimeException('Ruangan pengajuan sudah tidak tersedia.');
                        }
                        if ((int) $room->kapasitas < (int) $rombel->jumlah_mahasiswa) {
                            throw new RuntimeException('Kapasitas ruangan tidak lagi mencukupi untuk rombel pengajuan.');
                        }
                        if (! $this->ruanganSesuaiMetodeMataKuliah($room->jenis, $course->metode, $course->jenis_tempat)) {
                            throw new RuntimeException('Jenis ruangan tidak lagi sesuai dengan mata kuliah.');
                        }
                        $parity = $semester === self::SEMESTER_GENAP ? 0 : 1;
                        if ((int) $rombel->semester % 2 !== $parity) {
                            throw new RuntimeException('Rombel tidak sesuai dengan semester pada tanggal pengajuan.');
                        }
                        if (in_array($idRuangan, $this->blokRoomIds($tanggal), true)) {
                            throw new RuntimeException('Ruangan sedang diblok pada minggu pengajuan.');
                        }

                        $lecturerIds = DB::table('mata_kuliah_dosen')
                            ->where('id_mk', $idMataKuliah)
                            ->orderBy('id_dosen')
                            ->pluck('id_dosen')
                            ->map(fn($id): int => (int) $id)
                            ->all();
                        $scheduleId = $this->insertSchedule(
                            $idMataKuliah,
                            $lecturerIds[0] ?? null,
                            $idRombel,
                            $idRuangan,
                            $tanggal->toDateString(),
                            $jamMulai,
                            $lecturerIds,
                            $semester
                        );
                        DB::table('booking_approval_notifications')
                            ->where('id', $notificationId)
                            ->update([
                                'decision_status' => 'approved',
                                'is_read'         => true,
                                'id_jadwal'       => $scheduleId,
                                'decided_at'      => now(),
                                'updated_at'      => now(),
                            ]);
                        $this->releaseBookingLock($details);

                        return $scheduleId;
                    });
                });
        } catch (RuntimeException $exception) {
            return redirect()->route('schedule.index')->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('schedule.index')->with('error', 'Jadwal belum berhasil dibuat. Pengajuan belum disetujui.');
        }

        if ($jsonError = $this->syncScheduleJson()) {
            return redirect()->route('schedule.index')->with('error', $jsonError);
        }

        return redirect()->route('schedule.index')->with('success', "Pengajuan disetujui dan jadwal #{$scheduleId} berhasil dibuat.");
    }

    private function approveRoomMove(Request $request, int $notificationId, array $details): RedirectResponse
    {
        foreach (['id_jadwal', 'id_ruangan_asal', 'tanggal_asal', 'jam_mulai_asal', 'id_ruangan', 'tanggal', 'jam_mulai'] as $key) {
            if (! isset($details[$key]) || $details[$key] === '') {
                return redirect()->route('schedule.index')->with('error', 'Rincian perpindahan tidak lengkap. Jadwal belum diubah.');
            }
        }

        try {
            $scheduleLock = Cache::lock('schedule-date:' . $details['tanggal'], 15);
            $scheduleId   = $scheduleLock->block(10, function () use ($request, $notificationId, $details): int {
                return DB::transaction(function () use ($request, $notificationId, $details): int {
                    $notification = DB::table('booking_approval_notifications')
                        ->where('id', $notificationId)
                        ->where('user_id', $request->user()->id)
                        ->lockForUpdate()
                        ->first();
                    abort_if(! $notification, 404);
                    if ($notification->decision_status !== 'pending') {
                        throw new RuntimeException('Pengajuan ini sudah diputuskan sebelumnya.');
                    }

                    $schedule = DB::table('jadwal')
                        ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
                        ->where('jadwal.id_jadwal', $details['id_jadwal'])
                        ->select('jadwal.*', 'mata_kuliah.metode', 'mata_kuliah.jenis_tempat')
                        ->lockForUpdate()
                        ->first();
                    if (
                        ! $schedule
                        || (int) $schedule->id_ruangan !== (int) $details['id_ruangan_asal']
                        || $schedule->tanggal !== $details['tanggal_asal']
                        || substr((string) $schedule->jam_mulai, 0, 5) !== $details['jam_mulai_asal']
                    ) {
                        throw new RuntimeException('Jadwal asal telah berubah. Periksa kembali permintaan perpindahan.');
                    }

                    $date  = Carbon::createFromFormat('!Y-m-d', $details['tanggal']);
                    $start = Carbon::createFromFormat('!H:i', $details['jam_mulai'])->format('H:i');
                    if (
                        $date->toDateString() !== $details['tanggal']
                        || $date->isWeekend()
                        || $date->lt(Carbon::today())
                        || ($date->isToday() && $start <= now()->format('H:i'))
                        || ! in_array($start, $this->jamMulaiValid($date->toDateString()), true)
                    ) {
                        throw new RuntimeException('Waktu tujuan perpindahan sudah tidak valid.');
                    }

                    $duration      = Carbon::parse($schedule->jam_mulai)->diffInMinutes(Carbon::parse($schedule->jam_selesai));
                    $end           = Carbon::createFromFormat('H:i', $start)->addMinutes($duration)->format('H:i');
                    $semester      = $this->semesterBerdasarkanTanggal($date);
                    $semesterStart = $this->tanggalMulaiSemester($semester);
                    if (
                        $semesterStart === null
                        || $date->lt($semesterStart)
                        || $date->gt($semesterStart->copy()->addWeeks($this->jumlahMingguDitampilkan - 1)->addDays(4))
                        || $schedule->semester_akademik !== $semester
                        || $end > $this->batasJamSelesai($date->toDateString())
                        || $this->melewatiIstirahatJumat($date->toDateString(), $start, $end)
                    ) {
                        throw new RuntimeException('Tanggal atau jam tujuan tidak lagi sesuai dengan kalender akademik.');
                    }

                    $roomId = (int) $details['id_ruangan'];
                    $room   = DB::table('ruangan')->where('id_ruangan', $roomId)->first();
                    $roster = DB::table('rombel')->where('id_rombel', $schedule->id_rombel)->first();
                    if (
                        ! $room
                        || $room->status !== 'Aktif'
                        || in_array($roomId, $this->ruanganTersembunyiIds(), true)
                    ) {
                        throw new RuntimeException('Ruangan tujuan sudah tidak aktif atau tidak tersedia untuk pengajuan.');
                    }
                    if (! $roster || (int) $room->kapasitas < (int) $roster->jumlah_mahasiswa) {
                        throw new RuntimeException('Kapasitas ruangan tujuan tidak lagi mencukupi jumlah mahasiswa rombel.');
                    }
                    if (in_array($roomId, $this->blokRoomIds($date), true)) {
                        throw new RuntimeException('Ruangan tujuan sedang diblok pada minggu pengajuan.');
                    }
                    if (! $this->ruanganSesuaiMetodeMataKuliah($room->jenis, $schedule->metode, $schedule->jenis_tempat)) {
                        throw new RuntimeException('Jenis ruangan tujuan tidak sesuai dengan metode mata kuliah.');
                    }

                    $conflict = DB::table('jadwal')
                        ->where('id_jadwal', '<>', $schedule->id_jadwal)
                        ->where('tanggal', $date->toDateString())
                        ->where('jam_mulai', '<', $end)
                        ->where('jam_selesai', '>', $start)
                        ->where(function ($query) use ($roomId, $schedule): void {
                            $query->where('id_ruangan', $roomId)
                                ->orWhere('id_rombel', $schedule->id_rombel);
                        })
                        ->exists();
                    if ($conflict) {
                        throw new RuntimeException('Ruangan atau rombel telah memiliki jadwal pada waktu tujuan.');
                    }

                    $logger = app(\App\Support\ScheduleActivityLogger::class);
                    $before = $logger->snapshot((int) $schedule->id_jadwal);
                    DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                        'id_ruangan'  => $roomId,
                        'tanggal'     => $date->toDateString(),
                        'hari'        => $this->namaHariIndonesia[$date->dayOfWeekIso - 1],
                        'jam_mulai'   => $start,
                        'jam_selesai' => $end,
                        'updated_at'  => now(),
                    ]);
                    $logger->record(
                        'moved',
                        $before,
                        $logger->snapshot((int) $schedule->id_jadwal),
                        (int) $schedule->id_jadwal,
                        'Perpindahan ruangan disetujui'
                    );
                    DB::table('booking_approval_notifications')->where('id', $notificationId)->update([
                        'decision_status' => 'approved',
                        'is_read'         => true,
                        'id_jadwal'       => $schedule->id_jadwal,
                        'decided_at'      => now(),
                        'updated_at'      => now(),
                    ]);
                    $this->releaseBookingLock($details);

                    return (int) $schedule->id_jadwal;
                });
            });
        } catch (RuntimeException $exception) {
            return redirect()->route('schedule.index')->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()->route('schedule.index')->with('error', 'Perpindahan ruangan belum berhasil. Jadwal belum diubah.');
        }

        if ($jsonError = $this->syncScheduleJson()) {
            return redirect()->route('schedule.index')->with('error', $jsonError);
        }

        return redirect()->route('schedule.index')->with('success', "Perpindahan jadwal #{$scheduleId} berhasil disetujui.");
    }

    private function finalizeRejection(Request $request, int $notificationId): RedirectResponse
    {
        $rejected = DB::transaction(function () use ($request, $notificationId): bool {
            $notification = DB::table('booking_approval_notifications')
                ->where('id', $notificationId)
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->first();

            abort_if(! $notification, 404);
            if ($notification->decision_status !== 'pending') {
                return false;
            }

            DB::table('booking_approval_notifications')
                ->where('id', $notificationId)
                ->update([
                    'decision_status' => 'rejected',
                    'is_read'         => true,
                    'decided_at'      => now(),
                    'updated_at'      => now(),
                ]);
            $details = json_decode($notification->details, true);
            if (is_array($details)) {
                $this->releaseBookingLock($details);
            }

            return true;
        });
        if (! $rejected) {
            return redirect()->route('schedule.index')->with('error', 'Pengajuan ini sudah diputuskan sebelumnya.');
        }

        return redirect()->route('schedule.index')->with('success', 'Pengajuan berhasil ditolak.');
    }

    private function ownedNotification(Request $request, int $notificationId): object
    {
        $notification = DB::table('booking_approval_notifications')
            ->where('id', $notificationId)
            ->where('user_id', $request->user()->id)
            ->first();

        abort_if(! $notification, 404);

        return $notification;
    }

    private function hasScheduleDetails(array $details): bool
    {
        foreach (['id_prodi', 'id_rombel', 'id_mk', 'id_ruangan', 'tanggal', 'jam_mulai'] as $key) {
            if (! isset($details[$key]) || $details[$key] === '') {
                return false;
            }
        }

        return true;
    }

    private function releaseBookingLock(array $details): void
    {
        foreach (['id_ruangan', 'tanggal', 'jam_mulai', 'booking_lock_token_hash'] as $key) {
            if (! isset($details[$key]) || $details[$key] === '') {
                return;
            }
        }

        DB::table('room_booking_locks')
            ->where('id_ruangan', $details['id_ruangan'])
            ->where('tanggal', $details['tanggal'])
            ->where(
                'jam_mulai',
                Carbon::createFromFormat('!H:i', $details['jam_mulai'])->format('H:i:s')
            )
            ->where('owner_token_hash', $details['booking_lock_token_hash'])
            ->delete();
    }
}
