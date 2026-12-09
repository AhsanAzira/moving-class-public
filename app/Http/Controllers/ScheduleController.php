<?php
namespace App\Http\Controllers;

use App\Support\CourseLecturerDisplay;
use App\Support\CourseLocationTypes;
use App\Support\CourseTeachingMethods;
use App\Support\MasterDataSpreadsheet;
use App\Support\ScheduleActivityLogger;
use App\Support\ScheduleJsonFile;
use App\Support\SemesterCalendarFile;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller
{
    protected const SEMESTER_GANJIL = 'Semester Ganjil';

    protected const SEMESTER_GENAP = 'Semester Genap';

    protected const ADMIN_MANUAL_GUIDE_PATH = 'app/private/admin-manual.pdf';

    protected const PROGRAM_ADMIN_MANUAL_GUIDE_PATH = 'app/private/admin-prodi-manual.pdf';

    protected int $jumlahMingguDitampilkan = 16;

    protected int $nomorMingguAwal = 1;

    protected array $slotTimes = [];

    protected array $namaHariIndonesia = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];

    protected int $durasiMenit = 100;

    protected function semesterAktif(): string
    {
        return (string) (DB::table('app_settings')->where('id_pengaturan', 1)->value('semester_aktif')
                ?: self::SEMESTER_GANJIL);
    }

    protected function ruanganSesuaiMetodeMataKuliah(?string $jenisRuangan, mixed $metode, mixed $jenisTempat = 'Kelas'): bool
    {
        if (CourseLocationTypes::single($jenisTempat) === 'Daring') {
            return false;
        }

        $jenisRuangan = match (mb_strtolower(trim((string) $jenisRuangan))) {
            'teori', 'kuliah'      => 'Teori',
            'praktik', 'praktikum' => 'Praktik',
            default => null,
        };
        if ($jenisRuangan === null) {
            return false;
        }

        if (CourseLocationTypes::single($jenisTempat) === 'Lab') {
            return $jenisRuangan === 'Praktik';
        }

        $metodeMataKuliah = CourseTeachingMethods::normalize($metode);

        return in_array('Praktik', $metodeMataKuliah, true)
        || in_array($jenisRuangan, $metodeMataKuliah, true);
    }

    protected function ruanganAdalahLab(string $namaRuangan): bool
    {
        return preg_match('/^(?:lab|laboratorium)(?:\b|[.\s])/iu', trim($namaRuangan)) === 1;
    }

    protected function syncScheduleJson(): ?string
    {
        try {
            app(ScheduleJsonFile::class)->syncFromDatabase();

            return null;
        } catch (\Throwable $exception) {
            report($exception);

            return 'Jadwal sudah tersimpan di database, tetapi file JSON jadwal gagal diperbarui. Periksa izin tulis folder database/data.';
        }
    }

    protected function rombelSemesterAktif(Collection $rombels, string $semester): Collection
    {
        $parity = $semester === self::SEMESTER_GENAP ? 0 : 1;

        return $rombels
            ->filter(fn($rombel) => (int) $rombel->semester % 2 === $parity)
            ->values();
    }

    protected function semesterBerdasarkanTanggal(Carbon | string $tanggal): string
    {
        $tanggal = Carbon::parse($tanggal)->startOfDay();
        $ganjil  = $this->tanggalMulaiSemester(self::SEMESTER_GANJIL);
        $genap   = $this->tanggalMulaiSemester(self::SEMESTER_GENAP);

        if ($ganjil && $genap) {
            if ($ganjil->lt($genap)) {
                return $tanggal->gte($ganjil) && $tanggal->lt($genap)
                    ? self::SEMESTER_GANJIL
                    : self::SEMESTER_GENAP;
            }

            return $tanggal->gte($genap) && $tanggal->lt($ganjil)
                ? self::SEMESTER_GENAP
                : self::SEMESTER_GANJIL;
        }

        if ($ganjil) {
            return $tanggal->gte($ganjil) ? self::SEMESTER_GANJIL : self::SEMESTER_GENAP;
        }

        if ($genap) {
            return $tanggal->gte($genap) ? self::SEMESTER_GENAP : self::SEMESTER_GANJIL;
        }

        return $this->semesterAktif();
    }

    protected function semesterMemilikiKalender(string $semester): bool
    {
        return $this->tanggalMulaiSemester($semester) !== null;
    }

    protected function tanggalMulaiSemester(?string $semester = null): ?Carbon
    {
        $semester ??= $this->semesterAktif();
        $column = $semester === self::SEMESTER_GANJIL
            ? 'tanggal_mulai_ganjil'
            : 'tanggal_mulai_genap';

        if (Schema::hasTable('app_settings') && Schema::hasColumn('app_settings', $column)) {
            $date = DB::table('app_settings')->where('id_pengaturan', 1)->value($column);

            return $date ? Carbon::parse($date)->startOfWeek(Carbon::MONDAY) : null;
        }

        // Keep the legacy calendar fallback for older databases.
        return $semester === self::SEMESTER_GANJIL
            ? Carbon::parse('2026-07-20')->startOfWeek(Carbon::MONDAY)
            : null;
    }

    public function updateActiveSemester(Request $request)
    {
        $data = $request->validate([
            'semester_aktif' => ['required', Rule::in([self::SEMESTER_GANJIL, self::SEMESTER_GENAP])],
        ]);

        DB::table('app_settings')->updateOrInsert(
            ['id_pengaturan' => 1],
            ['semester_aktif' => $data['semester_aktif'], 'updated_at' => now()]
        );

        return back()->with('success', 'Semester aktif berhasil diubah menjadi ' . $data['semester_aktif'] . '.');
    }

    public function setSemesterCalendarStart(Request $request)
    {
        $semester = $this->semesterAktif();
        $data     = $request->validate([
            'tanggal_mulai' => ['required', 'date', 'date_format:Y-m-d'],
        ]);
        $tanggalMulai = Carbon::parse($data['tanggal_mulai']);
        if (! $tanggalMulai->isMonday()) {
            return back()->withInput()->with('error', 'Tanggal awal Minggu 1 harus jatuh pada hari Senin.');
        }

        $column = $semester === self::SEMESTER_GANJIL
            ? 'tanggal_mulai_ganjil'
            : 'tanggal_mulai_genap';
        if (! Schema::hasColumn('app_settings', $column)) {
            throw new \RuntimeException('Kolom tanggal kalender semester belum tersedia. Jalankan migrasi database terlebih dahulu.');
        }

        $tanggalLama  = $this->tanggalMulaiSemester($semester);
        $kalenderBaru = $tanggalLama === null;
        $selisihHari  = $tanggalLama
            ? (int) $tanggalLama->diffInDays($tanggalMulai, false)
            : 0;

        if ($selisihHari !== 0 && $this->semesterShiftBentrok($semester, $selisihHari)) {
            return back()->withInput()->with(
                'error',
                'Kalender tidak dapat digeser karena perubahan tanggal akan menimbulkan bentrok ruangan atau rombel dengan jadwal semester lain.'
            );
        }

        DB::transaction(function () use ($semester, $column, $tanggalMulai, $selisihHari): void {
            if ($selisihHari !== 0) {
                $schedules = DB::table('jadwal')
                    ->where('semester_akademik', $semester)
                    ->get(['id_jadwal', 'tanggal']);

                foreach ($schedules as $schedule) {
                    $before  = app(ScheduleActivityLogger::class)->snapshot((int) $schedule->id_jadwal);
                    $newDate = Carbon::parse($schedule->tanggal)->addDays($selisihHari);
                    $updates = [
                        'tanggal' => $newDate->toDateString(),
                    ];
                    if (Schema::hasColumn('jadwal', 'hari')) {
                        $updates['hari'] = $this->namaHariIndonesia[$newDate->dayOfWeekIso - 1];
                    }
                    if (Schema::hasColumn('jadwal', 'updated_at')) {
                        $updates['updated_at'] = now();
                    }
                    DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update($updates);
                    app(ScheduleActivityLogger::class)->record(
                        'moved',
                        $before,
                        app(ScheduleActivityLogger::class)->snapshot((int) $schedule->id_jadwal),
                        (int) $schedule->id_jadwal,
                        'Kalender semester digeser'
                    );
                }
            }

            DB::table('app_settings')->where('id_pengaturan', 1)->update([
                $column      => $tanggalMulai->toDateString(),
                'updated_at' => now(),
            ]);
        });

        try {
            $settings = DB::table('app_settings')->where('id_pengaturan', 1)->first();
            app(SemesterCalendarFile::class)->save(
                $settings?->tanggal_mulai_ganjil,
                $settings?->tanggal_mulai_genap
            );
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with(
                'error',
                'Tanggal kalender berhasil disimpan ke basis data, tetapi tidak dapat disalin ke berkas pemulihan. Periksa izin tulis pada folder database/data.'
            );
        }

        if ($jsonError = $this->syncScheduleJson()) {
            return back()->with('error', $jsonError);
        }

        return redirect()->route('schedule.index')->with(
            'success',
            $kalenderBaru
                ? 'Kalender ' . $semester . ' berhasil dibuat. Jadwal yang sudah ada tidak digeser karena tanggal awal sebelumnya belum ditentukan.'
                : ($selisihHari === 0
                    ? 'Tanggal awal kalender ' . $semester . ' tidak mengalami perubahan.'
                    : 'Kalender ' . $semester . ' berhasil diperbarui. Seluruh jadwal telah disesuaikan sebanyak ' . abs($selisihHari) . ' hari.')
        );
    }

    protected function semesterShiftBentrok(string $semester, int $selisihHari): bool
    {
        $schedules = DB::table('jadwal')
            ->where('semester_akademik', $semester)
            ->get([
                'id_jadwal', 'tanggal', 'jam_mulai', 'jam_selesai',
                'id_ruangan', 'id_rombel',
            ]);
        if ($schedules->isEmpty()) {
            return false;
        }

        $targetDates = $schedules
            ->map(fn($schedule) => Carbon::parse($schedule->tanggal)->addDays($selisihHari)->toDateString())
            ->unique()
            ->values();
        $otherSchedules = DB::table('jadwal')
            ->where('semester_akademik', '<>', $semester)
            ->whereIn('tanggal', $targetDates)
            ->get([
                'id_jadwal', 'tanggal', 'jam_mulai', 'jam_selesai',
                'id_ruangan', 'id_rombel',
            ]);
        if ($otherSchedules->isEmpty()) {
            return false;
        }

        foreach ($schedules as $schedule) {
            $targetDate = Carbon::parse($schedule->tanggal)->addDays($selisihHari)->toDateString();

            foreach ($otherSchedules->where('tanggal', $targetDate) as $other) {
                if (
                    $schedule->jam_mulai >= $other->jam_selesai
                    || $schedule->jam_selesai <= $other->jam_mulai
                ) {
                    continue;
                }

                if (
                    (int) $schedule->id_ruangan === (int) $other->id_ruangan
                    || (int) $schedule->id_rombel === (int) $other->id_rombel
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    public function downloadMasterTemplate(MasterDataSpreadsheet $spreadsheet)
    {
        $path = tempnam(sys_get_temp_dir(), 'master-data-');
        abort_unless($path !== false, 500, 'Template Excel tidak dapat dibuat.');

        try {
            $spreadsheet->writeTemplate($path);

            return response()->download($path, 'template-master-data.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }

    public function previewAdminManual()
    {
        $path = storage_path(self::ADMIN_MANUAL_GUIDE_PATH);
        abort_unless(is_file($path), 404, 'File panduan admin belum tersedia.');

        $response = response()->file($path, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'inline; filename="panduan-admin.pdf"',
            'Cache-Control'          => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function previewProgramAdminManual(Request $request)
    {
        abort_unless($request->user()?->isProgramAdmin(), 403);

        $path = storage_path(self::PROGRAM_ADMIN_MANUAL_GUIDE_PATH);
        abort_unless(is_file($path), 404, 'File panduan admin prodi belum tersedia.');

        $response = response()->file($path, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'inline; filename="panduan-admin-prodi.pdf"',
            'Cache-Control'          => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function downloadProgramAdminManual(Request $request)
    {
        abort_unless($request->user()?->isProgramAdmin(), 403);

        $path = storage_path(self::PROGRAM_ADMIN_MANUAL_GUIDE_PATH);
        abort_unless(is_file($path), 404, 'File panduan admin prodi belum tersedia.');

        $response = response()->download($path, 'panduan-admin-prodi.pdf', [
            'Content-Type'           => 'application/pdf',
            'Cache-Control'          => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function downloadAdminManual()
    {
        $path = storage_path(self::ADMIN_MANUAL_GUIDE_PATH);
        abort_unless(is_file($path), 404, 'File panduan admin belum tersedia.');

        $response = response()->download($path, 'panduan-admin.pdf', [
            'Content-Type'           => 'application/pdf',
            'Cache-Control'          => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function importMasterExcel(Request $request, MasterDataSpreadsheet $spreadsheet)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        try {
            $counts = $spreadsheet->import($request->file('file')->getRealPath());
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Impor tidak dapat diproses. Pastikan berkas menggunakan templat Excel Data Master yang tersedia.');
        }

        try {
            $spreadsheet->syncJsonFromDatabase();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Impor berhasil disimpan ke basis data, tetapi berkas JSON Data Master tidak dapat diperbarui. Periksa izin tulis pada folder database/data.');
        }

        $summary = collect($counts)
            ->filter(fn($count) => $count > 0)
            ->map(fn($count, $sheet) => "{$sheet}: {$count}")
            ->implode(', ');

        return back()->with('success', 'Impor Data Master berhasil dan berkas JSON telah diperbarui.' . ($summary ? " {$summary}." : ''));
    }

    protected function ruanganTersembunyi(): array
    {
        return [
            'B4.03', 'B4.05', 'B4.06', 'D1.01', 'B3.04', 'B4.02', 'B4.01', 'F2.01',
        ];
    }

    protected function ruanganTersembunyiIds(): array
    {
        $hidden = collect($this->ruanganTersembunyi())
            ->map(fn($room) => $this->normalisasiNamaJadwal($room))
            ->all();

        return DB::table('ruangan')
            ->get(['id_ruangan', 'nama_ruangan'])
            ->filter(fn($room) => in_array($this->normalisasiNamaJadwal((string) $room->nama_ruangan), $hidden, true))
            ->pluck('id_ruangan')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function dosenKey(string $name): string
    {
        $name = mb_strtolower(trim($name), 'UTF-8');
        $name = preg_replace('/[^\pL\pN]+/u', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return trim($name);
    }

    protected function blokRoomIds(?Carbon $tanggal = null): array
    {
        $minggu = $this->mingguKeUntukTanggal($tanggal ?? $this->awalMinggu());

        return DB::table('ruangan')
            ->whereNotNull('catatan')
            ->where('catatan', '<>', '')
            ->get(['id_ruangan', 'catatan'])
            ->filter(function ($room) use ($minggu) {
                $catatan = mb_strtolower((string) $room->catatan, 'UTF-8');
                if (! str_contains($catatan, 'dipakai blok')) {
                    return false;
                }

                preg_match_all('/\d+/', $catatan, $matches);
                $weeks = array_map('intval', $matches[0] ?? []);
                if (count($weeks) < 2) {
                    return $weeks && in_array($minggu, $weeks, true);
                }

                $start = min($weeks);
                $end   = max($weeks);

                return $minggu >= $start && $minggu <= $end;
            })
            ->pluck('id_ruangan')
            ->map(fn($id) => (int) $id)
            ->all();
    }

    protected function mingguKeUntukTanggal(Carbon $tanggal): int
    {
        $semesterStart = $this->tanggalMulaiSemester();
        if ($semesterStart === null) {
            return 1;
        }

        return $semesterStart->diffInWeeks($tanggal->copy()->startOfWeek(Carbon::MONDAY), false) + 1;
    }

    protected function blokRombelIds(): array
    {
        $blockNotes = DB::table('ruangan')
            ->whereNotNull('catatan')
            ->where('catatan', '<>', '')
            ->pluck('catatan')
            ->map(fn($note) => $this->normalisasiNamaJadwal((string) $note))
            ->filter(fn($note) => $note !== '' && ! str_contains($note, 'dipakai blok'))
            ->all();

        if (! $blockNotes) {
            return [];
        }

        return DB::table('rombel')
            ->get(['id_rombel', 'nama_kelas'])
            ->filter(fn($rombel) => in_array($this->normalisasiNamaJadwal((string) $rombel->nama_kelas), $blockNotes, true))
            ->pluck('id_rombel')
            ->map(fn($id) => (int) $id)
            ->all();
    }

    protected function normalisasiNamaJadwal(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        $value = str_replace('*', '', $value);
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    protected function jadwalAdalahBlok(object $jadwal, ?Carbon $tanggal = null): bool
    {
        return in_array((int) $jadwal->id_ruangan, $this->blokRoomIds($tanggal ?? Carbon::parse($jadwal->tanggal)), true)
        || in_array((int) $jadwal->id_rombel, $this->blokRombelIds(), true);
    }

    protected function batasTanggalMaksimal(): string
    {
        return $this->awalSemesterJadwal()
            ->addWeeks($this->jumlahMingguDitampilkan - 1)
            ->addDays(4)
            ->toDateString();
    }

    protected function awalMinggu(): Carbon
    {
        $semesterStart = $this->awalSemesterJadwal();
        $todayWeek     = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $lastWeek      = $semesterStart->copy()->addWeeks($this->jumlahMingguDitampilkan - 1);

        if ($todayWeek->lt($semesterStart)) {
            return $semesterStart;
        }

        return $todayWeek->gt($lastWeek) ? $lastWeek : $todayWeek;
    }

    protected function awalSemesterJadwal(?string $semester = null): Carbon
    {
        return $this->tanggalMulaiSemester($semester) ?? throw new \RuntimeException('Tanggal awal kalender semester belum ditentukan.');
    }

    protected function normalisasiJam(string $jam): string
    {
        $jam = trim($jam);
        foreach (['H:i', 'H:i:s'] as $format) {
            try {
                return Carbon::createFromFormat($format, $jam)->format('H:i');
            } catch (\Throwable $e) {
                // Coba format waktu berikutnya.
            }
        }

        return Carbon::parse($jam)->format('H:i');
    }

    protected function batasJamSelesai(string $tanggal): string
    {
        return '17:00';
    }

    protected function jamMulaiValid(string $tanggal): array
    {
        $result = [];
        for ($m = 8 * 60; $m <= 15 * 60 + 20; $m += 5) {
            $start      = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $endMinutes = $m + $this->durasiMenit;
            if ($this->isFriday($tanggal) && $m < 13 * 60 && $endMinutes > 11 * 60 + 35) {
                continue;
            }
            $result[] = $start;
        }

        return $result;
    }

    protected function isFriday(string $tanggal): bool
    {
        return date('N', strtotime($tanggal)) === '5';
    }

    protected function tambahMenitJam(string $jam, int $menit): string
    {
        $total = $this->toMinutes($jam) + $menit;

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    protected function melewatiIstirahatJumat(string $tanggal, string $jamMulai, string $jamSelesai): bool
    {
        if (! $this->isFriday($tanggal)) {
            return false;
        }

        return $this->toMinutes($jamMulai) < 13 * 60 && $this->toMinutes($jamSelesai) > 11 * 60 + 35;
    }

    protected function batasJamMulai(string $tanggal): string
    {
        return Carbon::createFromFormat('H:i', $this->batasJamSelesai($tanggal))
            ->subMinutes($this->durasiMenit)->format('H:i');
    }

    protected function slotTimesUntukTanggal(string $tanggal): array
    {
        return $this->jamMulaiValid($tanggal);
    }

    protected function slotMulaiStandar(): array
    {
        return ['08:00', '09:55', '13:00', '14:55'];
    }

    protected function slotBerikutnya(string $slot): string
    {
        $slots = $this->slotMulaiStandar();
        $index = array_search($slot, $slots, true);

        return $index === false ? '' : ($slots[$index + 1] ?? '');
    }

    protected function paketJadwal4SksValid(array $slots): bool
    {
        return $this->paketJadwalValid($slots, 2);
    }

    protected function paketJadwalValid(array $slots, int $jumlahSlot): bool
    {
        $normalized = array_values(array_unique(array_map(
            fn($value) => $this->normalisasiJam((string) $value),
            $slots
        )));
        sort($normalized);

        if (count($normalized) !== $jumlahSlot) {
            return false;
        }

        $starts = $this->slotMulaiStandar();
        for ($index = 0; $index <= count($starts) - $jumlahSlot; $index++) {
            if (array_slice($starts, $index, $jumlahSlot) === $normalized) {
                return true;
            }
        }

        return false;
    }

    protected function paketSlotsUntukMataKuliah(int $sks, string $slot, array $sourceSlots = []): array
    {
        $slot = $this->normalisasiJam($slot);

        $jumlahSlot = match ($sks) {
            3, 4 => 2,
            5, 6, 7, 9 => 3,
            default => 1,
        };

        if ($jumlahSlot === 1) {
            return [$slot];
        }

        $starts = $this->slotMulaiStandar();
        $index  = array_search($slot, $starts, true);
        if ($index !== false) {
            $candidate = array_slice($starts, $index, $jumlahSlot);
            if ($this->paketJadwalValid($candidate, $jumlahSlot)) {
                return $candidate;
            }
        }

        if ($sourceSlots === []) {
            return [];
        }

        $normalizedSourceSlots = array_values(array_unique(array_map(
            fn($value) => $this->normalisasiJam((string) $value),
            $sourceSlots
        )));
        sort($normalizedSourceSlots);

        if (! $this->paketJadwalValid($normalizedSourceSlots, $jumlahSlot)) {
            return [];
        }

        return $normalizedSourceSlots;
    }

    /** Build continuous five-minute rows for the schedule table. */
    protected function barisWaktuTabel(): array
    {
        $result = [];
        for ($m = 8 * 60; $m < 17 * 60; $m += 5) {
            $start    = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $result[] = [
                'start' => $start,
                'end'   => Carbon::createFromFormat('H:i', $start)->addMinutes($this->durasiMenit)->format('H:i'),
            ];
        }

        return $result;
    }

    protected function toMinutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));

        return $h * 60 + $m;
    }

    protected function attachCourseLecturers($scheduleRows)
    {
        return app(CourseLecturerDisplay::class)->attach($scheduleRows);
    }

    protected function buildWeek(
        Carbon $senin,
        Collection $rows,
        int $indeksMinggu = 0,
        bool $includeDays = true
    ): array {
        $jumat = $senin->copy()->addDays(4);

        $nomorMinggu = $this->mingguKeUntukTanggal($senin);
        $label       = 'Minggu ' . $nomorMinggu;
        if ($indeksMinggu === $this->jumlahMingguDitampilkan - 1) {
            $label .= ' (EAS)';
        }

        $week = [
            'key'        => 'week-' . $senin->format('Ymd'),
            'label'      => $label,
            'rangeLabel' => $senin->translatedFormat('d M') . ' - ' . $jumat->translatedFormat('d M Y'),
            'startDate'  => $senin->toDateString(),
            'endDate'    => $jumat->toDateString(),
        ];
        if (! $includeDays) {
            return $week;
        }

        $events = [];
        foreach ($rows as $r) {
            $jamMulai = $this->normalisasiJam((string) $r->jam_mulai);
            if ($jamMulai < '08:00' || $jamMulai > $this->batasJamMulai($r->tanggal)) {
                continue;
            }
            $jamSelesai                                     = $this->normalisasiJam((string) $r->jam_selesai);
            $events[$r->tanggal][$r->id_ruangan][$jamMulai] = $r;
        }

        $days     = [];
        $namaHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
        $slots    = $this->barisWaktuTabel(); // Sama untuk semua hari, sengaja di luar loop.
        for ($d = 0; $d < 5; $d++) {
            $date    = $senin->copy()->addDays($d);
            $dateKey = $date->toDateString();

            $days[] = [
                'label'   => $namaHari[$d],
                'date'    => $date->toDateString(),
                'display' => $date->translatedFormat('d M Y'),
                'slots'   => $slots,
                'events'  => $events[$dateKey] ?? [],
                'blocked' => [],
            ];
        }

        return $week + ['days' => $days];
    }

    public function index(Request $request)
    {
        $viewData   = $this->buildScheduleViewData($request);
        $manualPath = $request->user()->isProgramAdmin()
            ? self::PROGRAM_ADMIN_MANUAL_GUIDE_PATH
            : self::ADMIN_MANUAL_GUIDE_PATH;
        $viewData['manualGuideAvailable'] = is_file(storage_path($manualPath));

        return view('schedule.index', $viewData);
    }

    protected function buildScheduleViewData(Request $request): array
    {
        $isProgramAdmin            = $request->user()?->isProgramAdmin() ?? false;
        $programAdminProdiId       = $isProgramAdmin ? (int) $request->user()->id_prodi : null;
        $activeSemester            = $this->semesterAktif();
        $semesterTanggalTersedia   = $this->semesterMemilikiKalender($activeSemester);
        $tanggalMulaiSemesterAktif = $this->tanggalMulaiSemester($activeSemester)?->toDateString();
        $semesterMulai             = [
            self::SEMESTER_GANJIL => $this->tanggalMulaiSemester(self::SEMESTER_GANJIL)?->toDateString(),
            self::SEMESTER_GENAP  => $this->tanggalMulaiSemester(self::SEMESTER_GENAP)?->toDateString(),
        ];
        $batasTanggalMulai = max(
            Carbon::today()->toDateString(),
            $tanggalMulaiSemesterAktif ?? Carbon::today()->toDateString(),
        );
        $hiddenRoomIds = $this->ruanganTersembunyiIds();
        $prodi         = DB::table('prodi')
            ->when($isProgramAdmin, fn($query) => $query->where('id_prodi', $programAdminProdiId))
            ->orderBy('nama_prodi')
            ->get();
        $allRombel = DB::table('rombel')
            ->when($isProgramAdmin, fn($query) => $query->where('id_prodi', $programAdminProdiId))
            ->orderBy('nama_kelas')
            ->get(['id_rombel', 'id_prodi', 'nama_kelas', 'semester']);
        $mata_kuliah = DB::table('mata_kuliah')
            ->leftJoin('prodi', 'mata_kuliah.id_prodi', '=', 'prodi.id_prodi')
            ->when($isProgramAdmin, fn($query) => $query->where('mata_kuliah.id_prodi', $programAdminProdiId))
            ->select('mata_kuliah.*', 'prodi.nama_prodi')
            ->orderBy('prodi.nama_prodi')->orderBy('semester')->orderBy('nama_mk')->get();
        $mata_kuliah->each(function ($course): void {
            $course->jumlah_sesi = count(
                $this->paketSlotsUntukMataKuliah((int) $course->sks, '08:00')
            );
        });
        $dosen = DB::table('dosen')
            ->when($isProgramAdmin, function ($query) use ($programAdminProdiId): void {
                $query->whereExists(function ($subquery) use ($programAdminProdiId): void {
                    $subquery->selectRaw('1')
                        ->from('jadwal')
                        ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
                        ->where('rombel.id_prodi', $programAdminProdiId)
                        ->where(function ($lecturers): void {
                            $lecturers->whereColumn('jadwal.id_dosen', 'dosen.id_dosen')
                                ->orWhereIn('jadwal.id_jadwal', function ($pivot): void {
                                    $pivot->select('id_jadwal')
                                        ->from('jadwal_dosen')
                                        ->whereColumn('jadwal_dosen.id_dosen', 'dosen.id_dosen');
                                });
                        });
                });
            })
            ->orderBy('nama_dosen')
            ->get();
        $masterDosen = $isProgramAdmin
            ? DB::table('dosen')->orderBy('nama_dosen')->get()
            : $dosen;
        $rombel = DB::table('rombel')
            ->leftJoin('prodi', 'rombel.id_prodi', '=', 'prodi.id_prodi')
            ->select('rombel.*', 'prodi.nama_prodi')->where('aktif', true)
            ->when($isProgramAdmin, fn($query) => $query->where('rombel.id_prodi', $programAdminProdiId))
            ->orderBy('prodi.nama_prodi')->orderBy('semester')->orderBy('nama_kelas')->get();
        $ruangan = DB::table('ruangan')->where('status', 'Aktif')->whereNotNull('kapasitas')->where('kapasitas', '>', 0)
            ->whereNotIn('id_ruangan', $hiddenRoomIds)->orderBy('kapasitas')->orderBy('nama_ruangan')->get();

        $mkDosenMap = [];
        DB::table('mata_kuliah_dosen')
            ->when($isProgramAdmin, fn($query) => $query->whereIn('mata_kuliah_dosen.id_mk', $mata_kuliah->pluck('id_mk')))
            ->join('dosen', 'mata_kuliah_dosen.id_dosen', '=', 'dosen.id_dosen')
            ->select('mata_kuliah_dosen.id_mk', 'dosen.id_dosen', 'dosen.nama_dosen')
            ->orderBy('dosen.nama_dosen')
            ->get()
            ->each(function ($row) use (&$mkDosenMap) {
                $mkDosenMap[$row->id_mk][] = ['id_dosen' => $row->id_dosen, 'nama_dosen' => $row->nama_dosen];
            });
        // Keep the all-program layout separate from the selected-program table.
        $requestedProdiRaw = $isProgramAdmin
            ? (string) $programAdminProdiId
            : $request->query('prodi');
        $showAllProdi   = ! $isProgramAdmin && ($requestedProdiRaw === null || $requestedProdiRaw === 'all');
        $requestedProdi = $showAllProdi ? null : (int) $requestedProdiRaw;
        $activeProdiId  = $showAllProdi
            ? null
            : ($requestedProdi !== null && $prodi->pluck('id_prodi')->map(fn($id) => (int) $id)->contains($requestedProdi)
                ? $requestedProdi
                : (int) ($prodi->first()->id_prodi ?? 0));
        $weekProdiId         = $activeProdiId;
        $activeProdi         = $activeProdiId !== null ? $prodi->firstWhere('id_prodi', $activeProdiId) : null;
        $rombelSemesterAktif = $this->rombelSemesterAktif($rombel, $activeSemester);
        $rombelProdi         = $activeProdiId !== null
            ? $rombelSemesterAktif->filter(fn($row) => (int) $row->id_prodi === $activeProdiId)->values()
            : $rombelSemesterAktif;
        $requestedRombelRaw = $request->query('rombel');
        $requestedRombelId  = $requestedRombelRaw !== null && $requestedRombelRaw !== 'all'
            ? (int) $requestedRombelRaw
            : null;
        $activeRombelId = ! $showAllProdi && $requestedRombelId !== null
        && $rombelProdi->contains(fn($row) => (int) $row->id_rombel === $requestedRombelId)
            ? $requestedRombelId
            : null;

        $mingguSatuSenin = $semesterTanggalTersedia
            ? $this->awalSemesterJadwal($activeSemester)
            : Carbon::now()->startOfWeek(Carbon::MONDAY);
        $seninBerjalan = $semesterTanggalTersedia
            ? $this->awalMinggu()
            : Carbon::now()->startOfWeek(Carbon::MONDAY);
        $timelineStart   = $mingguSatuSenin->copy();
        $weeks           = [];
        $requestedWeek   = $request->query('week', $seninBerjalan->toDateString());
        $activeWeekStart = Carbon::parse($requestedWeek)->startOfWeek(Carbon::MONDAY);
        $weekStarts      = [];
        for ($i = 0; $i < $this->jumlahMingguDitampilkan; $i++) {
            $weekStarts[] = $timelineStart->copy()->addWeeks($i);
        }
        if (! $semesterTanggalTersedia || ! in_array($activeWeekStart->toDateString(), array_map(
            fn(Carbon $weekStart) => $weekStart->toDateString(),
            $weekStarts
        ), true)) {
            $activeWeekStart = $seninBerjalan->copy();
        }
        $activeWeek = null;
        if ($semesterTanggalTersedia) {
            $scheduleRows = DB::table('jadwal')
                ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
                ->leftJoin('dosen', 'jadwal.id_dosen', '=', 'dosen.id_dosen')
                ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
                ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
                ->leftJoin('prodi', 'rombel.id_prodi', '=', 'prodi.id_prodi')
                ->select(
                    'jadwal.*', 'mata_kuliah.nama_mk', 'mata_kuliah.sks', 'mata_kuliah.metode', 'mata_kuliah.jenis_tempat',
                    DB::raw("COALESCE(dosen.nama_dosen, 'Dosen belum ditentukan') as nama_dosen"),
                    'rombel.nama_kelas', 'rombel.jumlah_mahasiswa', 'ruangan.nama_ruangan',
                    'ruangan.kapasitas', 'ruangan.catatan', 'prodi.nama_prodi'
                )
                ->whereBetween('jadwal.tanggal', [
                    $activeWeekStart->toDateString(),
                    $activeWeekStart->copy()->addDays(4)->toDateString(),
                ])
                ->where('jadwal.semester_akademik', $activeSemester)
                ->whereNotIn('jadwal.id_ruangan', $hiddenRoomIds)
                ->where('rombel.aktif', true)
                ->when($weekProdiId, fn($q) => $q->where('rombel.id_prodi', $weekProdiId))
                ->when($activeRombelId, fn($q) => $q->where('jadwal.id_rombel', $activeRombelId))
                ->orderBy('jadwal.tanggal')->orderBy('jadwal.jam_mulai')
                ->get();
            $scheduleRows = $this->attachCourseLecturers($scheduleRows);

            for ($i = 0; $i < $this->jumlahMingguDitampilkan; $i++) {
                $weekStart    = $weekStarts[$i];
                $isActiveWeek = $weekStart->toDateString() === $activeWeekStart->toDateString();
                $weeks[]      = $this->buildWeek(
                    $weekStart,
                    $isActiveWeek ? $scheduleRows : collect(),
                    $i,
                    $isActiveWeek
                );
            }
            $activeWeek = collect($weeks)->first(fn($week) => $week['startDate'] === $activeWeekStart->toDateString());
        }

        $activeWeekDays = $activeWeek['days'] ?? [];
        $requestedDay   = $request->query('day');
        $activeDayDate  = collect($activeWeekDays)->contains(fn($day) => $day['date'] === $requestedDay)
            ? $requestedDay
            : (collect($activeWeekDays)->contains(fn($day) => $day['date'] === Carbon::today()->toDateString())
                ? Carbon::today()->toDateString()
                : ($activeWeekDays[0]['date'] ?? null));
        $activeDayIndex = max(0, array_search($activeDayDate, array_column($activeWeekDays, 'date'), true));
        $displayDays    = $request->query('print') === 'week'
            ? $activeWeekDays
            : array_values(array_filter($activeWeekDays, fn($day) => $day['date'] === $activeDayDate));

        $beban_dosen = DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->join('dosen', 'jadwal.id_dosen', '=', 'dosen.id_dosen')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->select('dosen.nama_dosen', DB::raw('SUM(mata_kuliah.sks) as total_sks'))
            ->where('jadwal.semester_akademik', $activeSemester)
            ->where('rombel.aktif', true)
            ->groupBy('dosen.id_dosen', 'dosen.nama_dosen')->orderByDesc('total_sks')->get();

        $utilitas_ruangan = DB::table('ruangan')
            ->leftJoin('jadwal', function ($join) use ($activeSemester) {
                $join->on('ruangan.id_ruangan', '=', 'jadwal.id_ruangan')
                    ->where('jadwal.semester_akademik', '=', $activeSemester);
            })
            ->leftJoin('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->select('ruangan.nama_ruangan', DB::raw('COUNT(jadwal.id_jadwal) as total_kelas'))
            ->where('ruangan.status', 'Aktif')
            ->whereNotIn('ruangan.id_ruangan', $hiddenRoomIds)
            ->where(function ($query) {
                $query->whereNull('jadwal.id_jadwal')->orWhere('rombel.aktif', true);
            })
            ->groupBy('ruangan.id_ruangan', 'ruangan.nama_ruangan')->get();

        $batasTanggal = $semesterTanggalTersedia
            ? $this->batasTanggalMaksimal()
            : Carbon::now()->addWeeks($this->jumlahMingguDitampilkan)->toDateString();
        $roomSearchDate        = $activeWeekStart->copy();
        $minimumRoomSearchDate = Carbon::parse($batasTanggalMulai);
        $maximumRoomSearchDate = Carbon::parse($batasTanggal);
        if ($roomSearchDate->lt($minimumRoomSearchDate)) {
            $roomSearchDate = $minimumRoomSearchDate;
        }
        if ($roomSearchDate->isWeekend()) {
            $roomSearchDate->nextWeekday();
        }
        if ($roomSearchDate->gt($maximumRoomSearchDate)) {
            $roomSearchDate = null;
        }
        $slotTimes = [];
        for ($m = 8 * 60; $m <= 15 * 60 + 20; $m += 5) {
            $slotTimes[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }

        $totalJadwal = DB::table('jadwal')->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.semester_akademik', $activeSemester)->where('rombel.aktif', true)->count();
        $totalJadwalProdi = $activeProdiId !== null
            ? DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.semester_akademik', $activeSemester)
            ->where('rombel.id_prodi', $activeProdiId)
            ->where('rombel.aktif', true)
            ->when($activeRombelId, fn($query) => $query->where('jadwal.id_rombel', $activeRombelId))
            ->count()
            : DB::table('jadwal')->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.semester_akademik', $activeSemester)->where('rombel.aktif', true)->count();

        $blockRoomIds = $this->blokRoomIds($activeWeekStart);
        $ruanganProdi = $ruangan
            ->reject(fn($room) => in_array((int) $room->id_ruangan, $blockRoomIds, true))
            ->values();

        $summaryCountProdi   = $showAllProdi ? $prodi->count() : ($activeProdiId !== null ? 1 : 0);
        $summaryCountRombel  = $showAllProdi ? $rombelSemesterAktif->count() : $rombelProdi->count();
        $summaryCountRuangan = $showAllProdi ? $ruangan->count() : $ruanganProdi->count();
        $summaryCountJadwal  = $showAllProdi ? $totalJadwal : $totalJadwalProdi;

        $blockRombelIds = $this->blokRombelIds();

        return compact(
            'prodi', 'mata_kuliah', 'dosen', 'rombel', 'ruangan', 'weeks', 'activeWeek', 'activeWeekStart',
            'displayDays', 'activeDayDate', 'activeDayIndex', 'beban_dosen', 'utilitas_ruangan', 'batasTanggal', 'slotTimes', 'totalJadwal', 'mkDosenMap',
            'blockRoomIds', 'blockRombelIds', 'activeProdi', 'activeProdiId', 'activeRombelId', 'ruanganProdi', 'totalJadwalProdi', 'rombelProdi', 'showAllProdi', 'weekProdiId',
            'summaryCountProdi', 'summaryCountRombel', 'summaryCountRuangan', 'summaryCountJadwal', 'masterDosen',
            'activeSemester', 'semesterTanggalTersedia', 'tanggalMulaiSemesterAktif', 'batasTanggalMulai', 'allRombel', 'semesterMulai',
            'roomSearchDate', 'isProgramAdmin'
        );
    }

    public function availability(Request $request)
    {
        $semesterStart = $this->tanggalMulaiSemester($this->semesterAktif());
        if ($semesterStart === null) {
            return response()->json(['message' => 'Kalender semester belum tersedia.'], 422);
        }

        $minimumDate = max(Carbon::today()->toDateString(), $semesterStart->toDateString());
        $maximumDate = $semesterStart
            ->copy()
            ->addWeeks($this->jumlahMingguDitampilkan - 1)
            ->addDays(4)
            ->toDateString();
        $date = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $minimumDate, 'before_or_equal:' . $maximumDate],
        ])['date'];

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.tanggal', $date)
            ->where('jadwal.semester_akademik', $this->semesterAktif())
            ->whereNotIn('jadwal.id_ruangan', $this->ruanganTersembunyiIds())
            ->where('rombel.aktif', true)
            ->get([
                'jadwal.id_jadwal',
                'jadwal.id_ruangan',
                'jadwal.tanggal',
                'jadwal.jam_mulai',
                'jadwal.jam_selesai',
            ]);

        return response()->json(['schedules' => $schedules]);
    }

    public function store(Request $request)
    {
        abort_unless(
            $request->user()->canManageAccess() || $request->user()->isProgramAdmin(),
            403
        );

        if (! $this->semesterMemilikiKalender($this->semesterAktif())) {
            return back()->withInput()->with('error', 'Tanggal awal kalender ' . $this->semesterAktif() . ' belum ditetapkan. Jadwal belum dapat dibuat.');
        }

        $data = $request->validate([
            'id_mk'      => 'required|exists:mata_kuliah,id_mk',
            'id_rombel'  => 'required|exists:rombel,id_rombel',
            'id_ruangan' => 'required|exists:ruangan,id_ruangan',
            'tanggal'    => 'required|date|after_or_equal:' . Carbon::now()->toDateString() . '|before_or_equal:' . $this->batasTanggalMaksimal(),
            'jam_mulai'  => ['required', 'date_format:H:i'],
        ]);

        if (Carbon::parse($data['tanggal'])->isWeekend()) {
            return back()->withInput()->with('error', 'Jadwal hanya dapat dibuat pada hari Senin sampai Jumat.');
        }
        $semesterTanggal = $this->semesterBerdasarkanTanggal($data['tanggal']);

        $jam = Carbon::createFromFormat('H:i', $data['jam_mulai']);
        $mk  = DB::table('mata_kuliah')->where('id_mk', $data['id_mk'])->first();
        if (! $mk) {
            return back()->withInput()->with('error', 'Mata kuliah yang dipilih tidak ditemukan.');
        }
        if ($request->user()->isProgramAdmin()
            && (int) $mk->id_prodi !== (int) $request->user()->id_prodi) {
            abort(403, 'Admin prodi hanya dapat menambahkan jadwal mata kuliah dari program studinya.');
        }
        $paketSlots = $this->paketSlotsUntukMataKuliah((int) $mk->sks, $data['jam_mulai']);
        if ($paketSlots === []) {
            return back()->withInput()->with('error', 'Waktu mulai yang dipilih tidak menyediakan slot yang cukup untuk memenuhi jumlah SKS mata kuliah ini.');
        }
        $batasMulai = $this->batasJamMulai($data['tanggal']);
        if ((int) $jam->format('i') % 5 !== 0) {
            return back()->withInput()->with('error', 'Waktu mulai harus menggunakan interval 5 menit.');
        }
        if (Carbon::parse($data['tanggal'])->dayOfWeekIso > 5) {
            return back()->withInput()->with('error', 'Jadwal hanya bisa dibuat dari Senin sampai Jumat.');
        }
        $waktuMulaiSudahLewat = $data['tanggal'] < now()->toDateString()
            || ($data['tanggal'] === now()->toDateString() && $data['jam_mulai'] <= now()->format('H:i'));
        if ($waktuMulaiSudahLewat) {
            return back()->withInput()->with('error', 'Jadwal tidak dapat dibuat karena waktu yang dipilih telah berlalu.');
        }
        if ($jam->lt(Carbon::createFromFormat('H:i', '08:00')) || $jam->gt(Carbon::createFromFormat('H:i', $batasMulai))) {
            return back()->with('error', "Pilih waktu mulai antara pukul 08.00 dan {$batasMulai}. Perkuliahan harus selesai paling lambat pukul {$this->batasJamSelesai($data['tanggal'])}.");
        }

        $rombel = DB::table('rombel')->where('id_rombel', $data['id_rombel'])->first();
        if (! $rombel || ! $rombel->aktif) {
            return back()->withInput()->with('error', 'Rombel yang dipilih tidak aktif.');
        }
        if ($request->user()->isProgramAdmin()
            && (int) $rombel->id_prodi !== (int) $request->user()->id_prodi) {
            abort(403, 'Admin prodi hanya dapat menambahkan jadwal untuk program studinya.');
        }
        $expectedParity = $semesterTanggal === self::SEMESTER_GENAP ? 0 : 1;
        if ((int) $rombel->semester % 2 !== $expectedParity) {
            return back()->withInput()->with(
                'error',
                "Tanggal yang dipilih termasuk {$semesterTanggal}; silakan pilih rombel semester yang sesuai."
            );
        }
        $room = DB::table('ruangan')->where('id_ruangan', $data['id_ruangan'])->first();
        if (! $room || $room->status !== 'Aktif' || in_array((int) $room->id_ruangan, $this->ruanganTersembunyiIds(), true)) {
            return back()->with('error', 'Ruangan yang dipilih tidak aktif.');
        }
        if (! $this->ruanganSesuaiMetodeMataKuliah($room->jenis, $mk->metode, $mk->jenis_tempat)) {
            return back()->withInput()->with('error', 'Jenis ruangan tidak sesuai dengan metode perkuliahan mata kuliah.');
        }
        if (in_array((int) $room->id_ruangan, $this->blokRoomIds(Carbon::parse($data['tanggal'])), true)) {
            return back()->withInput()->with('error', 'Ruangan ini dikhususkan untuk jadwal blok dan tidak dapat digunakan untuk jadwal reguler.');
        }

        if ((int) $mk->id_prodi !== (int) $rombel->id_prodi) {
            return back()->with('error', 'Program studi mata kuliah harus sama dengan program studi rombel.');
        }
        if ((int) $mk->semester !== (int) $rombel->semester) {
            return back()->with('error', 'Semester mata kuliah harus sama dengan semester rombel.');
        }

        $dosenIds = DB::table('mata_kuliah_dosen')
            ->where('id_mk', $data['id_mk'])
            ->orderBy('id_dosen')
            ->pluck('id_dosen')
            ->map(fn($id) => (int) $id)
            ->all();
        $dosenId = $dosenIds[0] ?? null;

        if ($room->kapasitas < $rombel->jumlah_mahasiswa) {
            return back()->with('error', "Kapasitas {$room->nama_ruangan} tidak mencukupi. Rombel ini memiliki {$rombel->jumlah_mahasiswa} mahasiswa.");
        }

        try {
            if (count($paketSlots) > 1) {
                $this->insertSchedulePackageSafely(
                    (int) $data['id_mk'], $dosenId, (int) $data['id_rombel'], (int) $data['id_ruangan'],
                    $data['tanggal'], $paketSlots, $dosenIds, $semesterTanggal
                );
            } else {
                $this->insertScheduleSafely(
                    $data['id_mk'], $dosenId, $data['id_rombel'], $data['id_ruangan'],
                    $data['tanggal'], $data['jam_mulai'], $dosenIds, $semesterTanggal
                );
            }
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Jadwal belum berhasil disimpan. Periksa kembali data yang dimasukkan, lalu coba kembali.');
        }

        if ($jsonError = $this->syncScheduleJson()) {
            return back()->with('error', $jsonError);
        }

        return back()->with('success', 'Jadwal berhasil ditambahkan.');
    }

    protected function insertScheduleSafely(
        int $mk,
        ?int $dosen,
        int $rombel,
        int $ruangan,
        string $tanggal,
        string $jamMulai,
        array $dosenIds = [],
        ?string $semester = null
    ): void {
        Cache::lock('schedule-date:' . $tanggal, 15)->block(10, function () use ($mk, $dosen, $rombel, $ruangan, $tanggal, $jamMulai, $dosenIds, $semester) {
            DB::transaction(function () use ($mk, $dosen, $rombel, $ruangan, $tanggal, $jamMulai, $dosenIds, $semester) {
                $this->insertSchedule($mk, $dosen, $rombel, $ruangan, $tanggal, $jamMulai, $dosenIds, $semester);
            });
        });
    }

    protected function insertSchedulePackageSafely(
        int $mk,
        ?int $dosen,
        int $rombel,
        int $ruangan,
        string $tanggal,
        array $jamMulaiSlots,
        array $dosenIds = [],
        ?string $semester = null
    ): void {
        Cache::lock('schedule-date:' . $tanggal, 15)->block(10, function () use ($mk, $dosen, $rombel, $ruangan, $tanggal, $jamMulaiSlots, $dosenIds, $semester) {
            DB::transaction(function () use ($mk, $dosen, $rombel, $ruangan, $tanggal, $jamMulaiSlots, $dosenIds, $semester) {
                foreach ($jamMulaiSlots as $jamMulai) {
                    $this->insertSchedule($mk, $dosen, $rombel, $ruangan, $tanggal, $jamMulai, $dosenIds, $semester);
                }
            });
        });
    }

    protected function insertSchedule(
        int $mk,
        ?int $dosen,
        int $rombel,
        int $ruangan,
        string $tanggal,
        string $jamMulai,
        array $dosenIds = [],
        ?string $semester = null
    ): int {
        $hari = $this->namaHariIndonesia[Carbon::parse($tanggal)->dayOfWeekIso - 1];
        if ((int) substr($jamMulai, 3, 2) % 5 !== 0) {
            throw new \RuntimeException('Waktu mulai harus menggunakan interval 5 menit.');
        }
        $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)->addMinutes($this->durasiMenit)->format('H:i');
        if ($jamMulai < '08:00' || $jamMulai > $this->batasJamMulai($tanggal) || $jamSelesai > $this->batasJamSelesai($tanggal) || $this->melewatiIstirahatJumat($tanggal, $jamMulai, $jamSelesai)) {
            throw new \RuntimeException('Jadwal melewati batas waktu perkuliahan atau waktu istirahat pada hari Jumat.');
        }
        $bentrok = DB::table('jadwal')->where('tanggal', $tanggal)
            ->where(function ($q) use ($jamMulai, $jamSelesai) {
                $q->where('jam_mulai', '<', $jamSelesai)->where('jam_selesai', '>', $jamMulai);
            })
            ->where(function ($q) use ($rombel, $ruangan) {
                $q->where('id_rombel', $rombel)->orWhere('id_ruangan', $ruangan);
            })->exists();
        if ($bentrok) {
            throw new \RuntimeException('Jadwal berbenturan dengan ruangan atau rombel pada waktu yang dipilih.');
        }

        $scheduleId = DB::table('jadwal')->insertGetId([
            'id_mk'     => $mk, 'id_dosen'               => $dosen, 'id_kelas'                          => $rombel, 'id_rombel' => $rombel, 'id_ruangan' => $ruangan,
            'tanggal'   => $tanggal, 'semester_akademik' => $semester ?? $this->semesterAktif(), 'hari' => $hari,
            'jam_mulai' => $jamMulai, 'jam_selesai'      => $jamSelesai,
            'status'    => 'Aktif', 'created_at'         => now(), 'updated_at'                         => now(),
        ]);
        $lecturerIds = array_values(array_unique($dosenIds ?: ($dosen !== null ? [$dosen] : [])));
        foreach ($lecturerIds as $dosenId) {
            DB::table('jadwal_dosen')->insertOrIgnore(['id_jadwal' => $scheduleId, 'id_dosen' => $dosenId]);
        }
        $logger = app(ScheduleActivityLogger::class);
        $logger->record('created', null, $logger->snapshot($scheduleId), $scheduleId, 'Jadwal dibuat');

        return $scheduleId;
    }

    public function generateAutoSchedule(Request $request)
    {
        $semester = $this->semesterAktif();
        if (! $this->semesterMemilikiKalender($semester)) {
            return back()->with('error', 'Tanggal awal kalender ' . $semester . ' belum ditetapkan. Penjadwalan otomatis belum dapat dijalankan.');
        }

        $data             = $request->validate(['week_start' => 'required|date']);
        $weekStart        = Carbon::parse($data['week_start'])->startOfWeek(Carbon::MONDAY);
        $batasAkhirMinggu = $this->awalSemesterJadwal()
            ->addWeeks($this->jumlahMingguDitampilkan - 1);
        $mingguHariIni = Carbon::now()->startOfWeek(Carbon::MONDAY);
        if ($mingguHariIni->gt($batasAkhirMinggu)) {
            return back()->with('error', 'Kalender semester ini telah melewati minggu ke-16.');
        }
        $mingguMulai = $this->awalMinggu();
        if ($mingguMulai->lt($mingguHariIni)) {
            $mingguMulai = $mingguHariIni;
        }
        if ($weekStart->lt($mingguMulai) || $weekStart->gt($batasAkhirMinggu)) {
            return back()->with('error', 'Penjadwalan otomatis hanya dapat dijalankan untuk minggu berjalan hingga minggu ke-16.');
        }

        try {
            $response = $this->runAutoSchedule($weekStart, $semester);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Penjadwalan otomatis tidak berhasil dibuat. Silakan coba kembali.');
        }

        if ($jsonError = $this->syncScheduleJson()) {
            return back()->with('error', $jsonError);
        }

        return $response;
    }

    protected function kunciPreferensiSumber(string $rombel, string $course): string
    {
        return $this->normalisasiNamaJadwal($rombel) . '|' . $this->normalisasiNamaJadwal($course);
    }

    protected function preferensiJadwalSumber(Carbon $weekStart): array
    {
        $path = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($path)) {
            return [];
        }

        $rows      = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $weekStart = $weekStart->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd   = $weekStart->copy()->addDays(4);

        $groups = [];
        foreach ($rows as $row) {
            if (empty($row['rombel']) || empty($row['mata_kuliah']) || empty($row['tanggal']) || empty($row['jam_mulai'])) {
                continue;
            }

            $date = Carbon::parse($row['tanggal'])->startOfDay();
            if ($date->lt($weekStart) || $date->gt($weekEnd)) {
                continue;
            }

            $key            = $this->kunciPreferensiSumber((string) $row['rombel'], (string) $row['mata_kuliah']);
            $groups[$key][] = $row;
        }

        $preferences = [];

        foreach ($groups as $key => $sourceRows) {
            usort($sourceRows, function (array $a, array $b): int {
                return [
                    Carbon::parse($a['tanggal'])->toDateString(),
                    $this->toMinutes(substr((string) $a['jam_mulai'], 0, 5)),
                ] <=> [
                    Carbon::parse($b['tanggal'])->toDateString(),
                    $this->toMinutes(substr((string) $b['jam_mulai'], 0, 5)),
                ];
            });

            $dates = array_values(array_unique(array_map(
                fn(array $row) => Carbon::parse($row['tanggal'])->toDateString(),
                $sourceRows
            )));
            $slots = array_values(array_unique(array_map(
                fn(array $row) => substr((string) $row['jam_mulai'], 0, 5),
                $sourceRows
            )));
            sort($slots);

            $sourceRooms = [];
            foreach ($sourceRows as $row) {
                if (! empty($row['ruangan'])) {
                    $sourceRooms[] = $this->normalisasiNamaJadwal((string) $row['ruangan']);
                }
            }

            $sameDate = count($dates) === 1;

            $preferredDate = $sameDate ? $dates[0] : null;
            $preferredDay  = $preferredDate === null
                ? null
                : (int) Carbon::parse($preferredDate)->diffInDays($weekStart);

            $preferences[$key] = [
                'day'          => $preferredDay,
                'date'         => $preferredDate,
                'slots'        => $slots,
                'source_rooms' => array_values(array_unique($sourceRooms)),
            ];
        }

        return $preferences;
    }

    protected function autoPackageCandidates(int $sks, array $preferredSlots = []): array
    {
        $requiredSessions = count($this->paketSlotsUntukMataKuliah($sks, '08:00'));
        if ($requiredSessions <= 1) {
            return [];
        }

        $packages       = [];
        $preferredSlots = array_values(array_unique(array_map(
            fn($slot) => $this->normalisasiJam((string) $slot),
            $preferredSlots
        )));
        sort($preferredSlots);

        if ($preferredSlots) {
            $preferredPackage = $this->paketSlotsUntukMataKuliah(
                $sks,
                $preferredSlots[0],
                $preferredSlots
            );
            if (count($preferredPackage) === $requiredSessions) {
                $packages[implode('|', $preferredPackage)] = $preferredPackage;
            }
        }

        foreach ($this->slotMulaiStandar() as $slot) {
            $package = $this->paketSlotsUntukMataKuliah($sks, $slot);
            if (count($package) === $requiredSessions) {
                $packages[implode('|', $package)] = $package;
            }
        }

        return array_values($packages);
    }

    protected function autoPackageFits(
        string $date,
        array $packageSlots,
        object $rombel,
        object $room,
        array $occupiedByDate
    ): bool {
        foreach ($packageSlots as $start) {
            $start        = $this->normalisasiJam((string) $start);
            $startMinutes = $this->toMinutes($start);
            $endMinutes   = $startMinutes + $this->durasiMenit;
            $end          = $this->tambahMenitJam($start, $this->durasiMenit);

            if ($start < '08:00' || $end > $this->batasJamSelesai($date) || $start > $this->batasJamMulai($date)) {
                return false;
            }

            if ($this->melewatiIstirahatJumat($date, $start, $end)) {
                return false;
            }

            $dayOccupancy = $occupiedByDate[$date] ?? [];
            foreach ([
                $dayOccupancy['room'][(int) $room->id_ruangan] ?? [],
                $dayOccupancy['rombel'][(int) $rombel->id_rombel] ?? [],
            ] as $resourceOccupancy) {
                if ($this->autoResourceOccupied($resourceOccupancy, $startMinutes, $endMinutes)) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function autoResourceOccupied(array $occupancy, int $startMinutes, int $endMinutes): bool
    {
        $firstSlot = intdiv($startMinutes, 5);
        $lastSlot  = intdiv($endMinutes + 4, 5);
        for ($slot = $firstSlot; $slot < $lastSlot; $slot++) {
            if (isset($occupancy[$slot])) {
                return true;
            }
        }

        return false;
    }

    protected function autoSlotBelumLewat(string $date, string $start): bool
    {
        $today = Carbon::now()->toDateString();
        if ($date < $today) {
            return false;
        }
        if ($date > $today) {
            return true;
        }

        return $this->normalisasiJam($start) > Carbon::now()->format('H:i');
    }

    protected function autoTimeBand(string $start): int
    {
        return intdiv(max(0, $this->toMinutes($start) - (8 * 60)), 120);
    }

    protected function autoTimeLoad(array $timeBandLoads, array $starts): int
    {
        $loads = $timeBandLoads;
        $score = 0;
        foreach ($starts as $start) {
            $band          = $this->autoTimeBand((string) $start);
            $score        += 2 * ($loads[$band] ?? 0) + 1;
            $loads[$band]  = ($loads[$band] ?? 0) + 1;
        }

        return $score;
    }

    protected function addAutoScheduleOccupancy(
        array &$occupiedByDate,
        string $date,
        int $roomId,
        int $rombelId,
        string $start,
        string $end
    ): void {
        // Index occupied five-minute buckets for faster candidate checks.
        $firstSlot = intdiv($this->toMinutes($start), 5);
        $lastSlot  = intdiv($this->toMinutes($end) + 4, 5);
        foreach (range($firstSlot, $lastSlot - 1) as $slot) {
            $occupiedByDate[$date]['room'][$roomId][$slot]     = true;
            $occupiedByDate[$date]['rombel'][$rombelId][$slot] = true;
            $occupiedByDate[$date]['load'][$slot]              = ($occupiedByDate[$date]['load'][$slot] ?? 0) + 1;
        }
    }

    protected function kandidatDosenUntukMk(int $mkId, array $lecturersByMk): array
    {
        return array_values(array_unique(array_map('intval', $lecturersByMk[$mkId] ?? [])));
    }

    protected function pilihSlotAlternatif(Carbon $date, ?array $preferredSlots = null): array
    {
        $valid     = $this->slotTimesUntukTanggal($date->toDateString());
        $preferred = [];
        foreach ($preferredSlots ?? [] as $slot) {
            $slot = $this->normalisasiJam((string) $slot);
            if (in_array($slot, $valid, true) && ! in_array($slot, $preferred, true)) {
                $preferred[] = $slot;
            }
        }

        $standard = array_values(array_intersect($this->slotMulaiStandar(), $valid));
        foreach ($standard as $slot) {
            if (! in_array($slot, $preferred, true)) {
                $preferred[] = $slot;
            }
        }

        foreach ($valid as $slot) {
            if (! in_array($slot, $preferred, true)) {
                $preferred[] = $slot;
            }
        }

        return $preferred;
    }

    protected function runAutoSchedule(Carbon $weekStart, string $semester)
    {
        $deadline  = hrtime(true) + 45_000_000_000;
        $weekStart = $weekStart->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd   = $weekStart->copy()->addDays(4);

        $blockedRoomIds = $this->blokRoomIds($weekStart);
        $hiddenRoomIds  = $this->ruanganTersembunyiIds();

        $rooms = DB::table('ruangan')
            ->where('status', 'Aktif')
            ->whereNotNull('kapasitas')
            ->where('kapasitas', '>', 0)
            ->whereNotIn('id_ruangan', array_merge($blockedRoomIds, $hiddenRoomIds))
            ->orderBy('kapasitas')
            ->orderBy('id_ruangan')
            ->get();

        $semesterParity    = $semester === self::SEMESTER_GENAP ? 0 : 1;
        $courseRombelPairs = DB::table('rombel as r')
            ->join('mata_kuliah as mk', function ($join): void {
                $join->on('mk.id_prodi', '=', 'r.id_prodi')
                    ->on('mk.semester', '=', 'r.semester');
            })
            ->where('r.aktif', true)
            ->whereNotNull('r.id_prodi')
            ->whereNotNull('r.semester')
            ->whereNotNull('mk.id_prodi')
            ->whereNotNull('mk.semester')
            ->whereRaw('r.semester % 2 = ?', [$semesterParity])
            ->whereRaw('mk.semester % 2 = ?', [$semesterParity])
            ->orderByDesc('r.jumlah_mahasiswa')
            ->orderBy('r.id_rombel')
            ->orderBy('mk.id_mk')
            ->get([
                'r.id_rombel as rombel_id',
                'r.nama_kelas',
                'r.id_prodi',
                'r.semester',
                'r.jumlah_mahasiswa',
                'mk.id_mk as course_id',
                'mk.nama_mk',
                'mk.sks',
                'mk.metode',
                'mk.jenis_tempat',
            ])
            ->filter(fn($course) => ! in_array(
                CourseLocationTypes::single($course->jenis_tempat),
                ['Lab', 'Daring'],
                true
            ))
            ->values();

        $lecturersByMk = [];
        if ($courseRombelPairs->isNotEmpty()) {
            DB::table('mata_kuliah_dosen')
                ->join('dosen', 'mata_kuliah_dosen.id_dosen', '=', 'dosen.id_dosen')
                ->whereIn('mata_kuliah_dosen.id_mk', $courseRombelPairs->pluck('course_id')->unique())
                ->orderBy('mata_kuliah_dosen.id_mk')
                ->orderBy('mata_kuliah_dosen.id_dosen')
                ->get(['mata_kuliah_dosen.id_mk', 'mata_kuliah_dosen.id_dosen', 'dosen.nama_dosen'])
                ->each(function ($row) use (&$lecturersByMk) {
                    if ($this->dosenKey((string) $row->nama_dosen) === $this->dosenKey('Dosen belum ditentukan')) {
                        return;
                    }
                    $lecturersByMk[(int) $row->id_mk][] = (int) $row->id_dosen;
                });
        }

        $sourcePreferences = $this->preferensiJadwalSumber($weekStart);

        $existing = DB::table('jadwal')
            ->whereBetween('tanggal', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->get();

        $existingByDate = $existing->groupBy('tanggal');
        $occupiedByDate = [];
        $timeBandLoads  = [];
        foreach ($existing as $schedule) {
            if (hrtime(true) >= $deadline) {
                return back()->with(
                    'error',
                    'Auto schedule dihentikan sebelum perubahan karena data jadwal terlalu banyak diproses. Tidak ada jadwal baru yang tersimpan.'
                );
            }

            $start = substr((string) $schedule->jam_mulai, 0, 5);
            $end   = substr((string) $schedule->jam_selesai, 0, 5);
            $date  = (string) $schedule->tanggal;
            $this->addAutoScheduleOccupancy(
                $occupiedByDate,
                $date,
                (int) $schedule->id_ruangan,
                (int) $schedule->id_rombel,
                $start,
                $end
            );
            $band                 = $this->autoTimeBand($start);
            $timeBandLoads[$band] = ($timeBandLoads[$band] ?? 0) + 1;
        }

        $existingCounts = [];
        foreach ($existing->where('semester_akademik', $semester) as $row) {
            $doneKey                  = $row->id_mk . '-' . $row->id_rombel;
            $existingCounts[$doneKey] = ($existingCounts[$doneKey] ?? 0) + 1;
        }

        $tasks              = [];
        $incompletePackages = 0;
        foreach ($courseRombelPairs as $pair) {
            if (hrtime(true) >= $deadline) {
                return back()->with(
                    'error',
                    'Auto schedule dihentikan sebelum perubahan karena data database terlalu banyak diproses. Tidak ada jadwal baru yang tersimpan.'
                );
            }

            $rombel = (object) [
                'id_rombel'        => $pair->rombel_id,
                'nama_kelas'       => $pair->nama_kelas,
                'id_prodi'         => $pair->id_prodi,
                'semester'         => $pair->semester,
                'jumlah_mahasiswa' => $pair->jumlah_mahasiswa,
            ];
            $course = (object) [
                'id_mk'        => $pair->course_id,
                'nama_mk'      => $pair->nama_mk,
                'id_prodi'     => $pair->id_prodi,
                'semester'     => $pair->semester,
                'sks'          => $pair->sks,
                'metode'       => $pair->metode,
                'jenis_tempat' => $pair->jenis_tempat,
            ];

            $preferenceKey = $this->kunciPreferensiSumber(
                (string) $rombel->nama_kelas,
                (string) $course->nama_mk
            );
            $preference = $sourcePreferences[$preferenceKey] ?? null;

            $requiredSessions = count($this->paketSlotsUntukMataKuliah((int) $course->sks, '08:00'));

            $doneKey           = $course->id_mk . '-' . $rombel->id_rombel;
            $scheduledSessions = $existingCounts[$doneKey] ?? 0;
            if ($scheduledSessions >= $requiredSessions) {
                continue;
            }
            if ($scheduledSessions > 0) {
                $incompletePackages++;

                continue;
            }

            $tasks[] = [
                'rombel'     => $rombel,
                'course'     => $course,
                'preference' => $preference,
                'required'   => $requiredSessions,
            ];
        }

        if ($courseRombelPairs->isEmpty()) {
            return back()->with(
                'error',
                'Tidak ada pasangan mata kuliah dan rombel yang cocok untuk ' . $semester . ' di database.'
            );
        }
        if ($tasks === [] && $incompletePackages === 0) {
            return back()->with(
                'success',
                'Semua mata kuliah yang cocok untuk ' . $semester . ' sudah memiliki jadwal pada minggu ini.'
            );
        }

        // Prioritize courses above two credits, then place multi-session courses first.
        usort($tasks, function (array $left, array $right): int {
            $leftCreditPriority  = (int) $left['course']->sks > 2 ? 0 : 1;
            $rightCreditPriority = (int) $right['course']->sks > 2 ? 0 : 1;
            $leftBlock           = $left['required'] > 1 ? 0 : 1;
            $rightBlock          = $right['required'] > 1 ? 0 : 1;

            return [
                $leftCreditPriority,
                $leftBlock,
                $left['preference']['day'] ?? 9,
                (int) $left['rombel']->id_prodi,
                (int) $left['rombel']->semester,
                (int) $left['course']->id_mk,
            ] <=> [
                $rightCreditPriority,
                $rightBlock,
                $right['preference']['day'] ?? 9,
                (int) $right['rombel']->id_prodi,
                (int) $right['rombel']->semester,
                (int) $right['course']->id_mk,
            ];
        });

        $dayLoads = [];
        for ($day = 0; $day < 5; $day++) {
            $date           = $weekStart->copy()->addDays($day)->toDateString();
            $dayLoads[$day] = ($existingByDate->get($date, collect()))->count();
        }

        $assigned = 0;
        $failed   = $incompletePackages;
        $timedOut = false;

        foreach ($tasks as $task) {
            if (hrtime(true) >= $deadline) {
                $timedOut = true;
                break;
            }

            $rombel         = $task['rombel'];
            $course         = $task['course'];
            $preference     = $task['preference'];
            $isBlock        = $task['required'] > 1;
            $roomCandidates = $rooms
                ->filter(fn($room) => (int) $room->kapasitas >= (int) $rombel->jumlah_mahasiswa
                    && ! $this->ruanganAdalahLab((string) $room->nama_ruangan)
                    && $this->ruanganSesuaiMetodeMataKuliah($room->jenis, $course->metode, $course->jenis_tempat))
                ->sortBy(function ($room) use ($preference, $rombel): array {
                    $sourceRoomRank = 1;
                    foreach (($preference['source_rooms'] ?? []) as $sourceRoom) {
                        if ($sourceRoom === $this->normalisasiNamaJadwal((string) $room->nama_ruangan)) {
                            $sourceRoomRank = 0;
                            break;
                        }
                    }

                    return [
                        $sourceRoomRank,
                        max(0, (int) $room->kapasitas - (int) $rombel->jumlah_mahasiswa),
                        (int) $room->kapasitas,
                        (int) $room->id_ruangan,
                    ];
                })
                ->values();

            $dosenIds = $this->kandidatDosenUntukMk((int) $course->id_mk, $lecturersByMk);
            if ($roomCandidates->isEmpty()) {
                $failed++;

                continue;
            }
            $dosenId = $dosenIds[0] ?? null;

            $candidateDays = range(0, 4);
            if ($preference && $preference['day'] !== null) {
                $preferredDay = (int) $preference['day'];

                usort($candidateDays, function (int $left, int $right) use ($preferredDay, $dayLoads): int {
                    return [
                        $left === $preferredDay ? 0 : 1,
                        $dayLoads[$left] ?? PHP_INT_MAX,
                        $left,
                    ] <=> [
                        $right === $preferredDay ? 0 : 1,
                        $dayLoads[$right] ?? PHP_INT_MAX,
                        $right,
                    ];
                });
            } else {
                usort($candidateDays, function (int $left, int $right) use ($dayLoads): int {
                    return [
                        $dayLoads[$left] ?? PHP_INT_MAX,
                        $left,
                    ] <=> [
                        $dayLoads[$right] ?? PHP_INT_MAX,
                        $right,
                    ];
                });
            }

            $packageCandidates = $isBlock
                ? $this->autoPackageCandidates((int) $course->sks, $preference['slots'] ?? [])
                : [];
            $scheduled = false;

            foreach ($candidateDays as $day) {
                if (hrtime(true) >= $deadline) {
                    $timedOut = true;
                    break;
                }

                $date    = $weekStart->copy()->addDays($day);
                $dateKey = $date->toDateString();
                if ($dateKey < Carbon::now()->toDateString()) {
                    continue;
                }

                if ($isBlock) {
                    usort($packageCandidates, function (array $left, array $right) use ($timeBandLoads): int {
                        return $this->autoTimeLoad($timeBandLoads, $left)
                        <=> $this->autoTimeLoad($timeBandLoads, $right);
                    });

                    foreach ($packageCandidates as $packageSlots) {
                        if (hrtime(true) >= $deadline) {
                            $timedOut = true;
                            break;
                        }

                        $packageValid = true;
                        foreach ($packageSlots as $slot) {
                            $end = $this->tambahMenitJam($slot, $this->durasiMenit);

                            if (
                                ! $this->autoSlotBelumLewat($dateKey, $slot)
                                || $slot > $this->batasJamMulai($dateKey)
                                || $end > $this->batasJamSelesai($dateKey)
                                || $this->melewatiIstirahatJumat($dateKey, $slot, $end)
                            ) {
                                $packageValid = false;
                                break;
                            }
                        }

                        if (! $packageValid) {
                            continue;
                        }

                        $room = null;
                        foreach ($roomCandidates as $room) {
                            if (hrtime(true) >= $deadline) {
                                $timedOut = true;
                                break;
                            }
                            if ($this->autoPackageFits(
                                $dateKey,
                                $packageSlots,
                                $rombel,
                                $room,
                                $occupiedByDate
                            )) {
                                break;
                            }
                            $room = null;
                        }

                        if ($timedOut) {
                            break;
                        }
                        if (! $room) {
                            continue;
                        }

                        try {
                            $this->insertSchedulePackageSafely(
                                (int) $course->id_mk,
                                $dosenId,
                                (int) $rombel->id_rombel,
                                (int) $room->id_ruangan,
                                $dateKey,
                                $packageSlots,
                                $dosenIds,
                                $semester
                            );

                            $existingByDate[$dateKey] = $existingByDate->get($dateKey, collect());

                            foreach ($packageSlots as $packageSlot) {
                                $packageEnd = $this->tambahMenitJam($packageSlot, $this->durasiMenit);

                                $existingByDate[$dateKey]->push((object) [
                                    'id_ruangan'  => (int) $room->id_ruangan,
                                    'id_rombel'   => (int) $rombel->id_rombel,
                                    'id_dosen'    => $dosenId,
                                    'jam_mulai'   => $packageSlot,
                                    'jam_selesai' => $packageEnd,
                                ]);
                                $this->addAutoScheduleOccupancy(
                                    $occupiedByDate,
                                    $dateKey,
                                    (int) $room->id_ruangan,
                                    (int) $rombel->id_rombel,
                                    $packageSlot,
                                    $packageEnd
                                );
                                $band                 = $this->autoTimeBand($packageSlot);
                                $timeBandLoads[$band] = ($timeBandLoads[$band] ?? 0) + 1;
                            }

                            $dayLoads[$day] += count($packageSlots);
                            $assigned       += count($packageSlots);
                            $scheduled      = true;
                            break 2;
                        } catch (\Throwable $e) {
                            report($e);
                        }
                        if ($timedOut) {
                            break;
                        }
                    }
                } else {
                    $slotCandidates = $this->pilihSlotAlternatif(
                        $date,
                        $preference['slots'] ?? null
                    );
                    usort($slotCandidates, function (string $left, string $right) use ($timeBandLoads): int {
                        return $this->autoTimeLoad($timeBandLoads, [$left])
                        <=> $this->autoTimeLoad($timeBandLoads, [$right]);
                    });

                    foreach ($slotCandidates as $slot) {
                        if (hrtime(true) >= $deadline) {
                            $timedOut = true;
                            break;
                        }

                        $slot = $this->normalisasiJam((string) $slot);
                        $end  = $this->tambahMenitJam($slot, $this->durasiMenit);

                        if (
                            ! $this->autoSlotBelumLewat($dateKey, $slot)
                            || $slot > $this->batasJamMulai($dateKey)
                            || $end > $this->batasJamSelesai($dateKey)
                            || $this->melewatiIstirahatJumat($dateKey, $slot, $end)
                        ) {
                            continue;
                        }

                        $room = null;
                        foreach ($roomCandidates as $room) {
                            if (hrtime(true) >= $deadline) {
                                $timedOut = true;
                                break;
                            }
                            if ($this->autoPackageFits(
                                $dateKey,
                                [$slot],
                                $rombel,
                                $room,
                                $occupiedByDate
                            )) {
                                break;
                            }
                            $room = null;
                        }

                        if ($timedOut) {
                            break;
                        }
                        if (! $room) {
                            continue;
                        }

                        try {
                            $this->insertSchedulePackageSafely(
                                (int) $course->id_mk,
                                $dosenId,
                                (int) $rombel->id_rombel,
                                (int) $room->id_ruangan,
                                $dateKey,
                                [$slot],
                                $dosenIds,
                                $semester
                            );

                            $existingByDate[$dateKey] = $existingByDate->get($dateKey, collect());
                            $existingByDate[$dateKey]->push((object) [
                                'id_ruangan'  => (int) $room->id_ruangan,
                                'id_rombel'   => (int) $rombel->id_rombel,
                                'id_dosen'    => $dosenId,
                                'jam_mulai'   => $slot,
                                'jam_selesai' => $end,
                            ]);
                            $this->addAutoScheduleOccupancy(
                                $occupiedByDate,
                                $dateKey,
                                (int) $room->id_ruangan,
                                (int) $rombel->id_rombel,
                                $slot,
                                $end
                            );
                            $band                 = $this->autoTimeBand($slot);
                            $timeBandLoads[$band] = ($timeBandLoads[$band] ?? 0) + 1;

                            $dayLoads[$day]++;
                            $assigned++;
                            $scheduled = true;
                            break 2;
                        } catch (\Throwable $e) {
                            report($e);
                        }
                        if ($timedOut) {
                            break;
                        }
                    }
                }
                if ($timedOut) {
                    break;
                }
            }

            if (! $scheduled) {
                $failed++;
            }
            if ($timedOut) {
                break;
            }
        }

        return back()->with(
            'success',
            "Jadwal otomatis {$semester} selesai. {$assigned} sesi berhasil dibuat" .
            ($timedOut
                    ? '. Waktu proses dibatasi; jadwal yang sudah dibuat tersimpan. Jalankan kembali untuk melanjutkan.'
                    : ($failed ? ", tetapi {$failed} mata kuliah belum dapat dijadwalkan atau paketnya belum lengkap." : '.'))
        );
    }

    public function updateDrop(Request $request)
    {
        if ($request->user()) {
            abort_unless(
                $request->user()->canManageAccess() || $request->user()->isProgramAdmin(),
                403
            );
        }

        if (! $this->semesterMemilikiKalender($this->semesterAktif())) {
            return response()->json(['status' => 'error', 'msg' => 'Tanggal awal kalender ' . $this->semesterAktif() . ' belum ditentukan.'], 422);
        }

        $data = $request->validate([
            'id'         => 'required|exists:jadwal,id_jadwal',
            'tanggal'    => 'required|date|after_or_equal:' . Carbon::now()->toDateString() . '|before_or_equal:' . $this->batasTanggalMaksimal(),
            'jam_mulai'  => ['required', 'date_format:H:i'],
            'id_ruangan' => 'required|exists:ruangan,id_ruangan',
            'id_dosen'   => 'nullable|array',
            'id_dosen.*' => 'integer|distinct|exists:dosen,id_dosen',
        ]);
        $dosenIds = array_values(array_unique(array_map('intval', $data['id_dosen'] ?? [])));
        if (Carbon::parse($data['tanggal'])->isWeekend()) {
            return response()->json(['status' => 'error', 'msg' => 'Jadwal hanya dapat dipindahkan ke hari Senin sampai Jumat.'], 422);
        }
        $jadwal = DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->where('jadwal.id_jadwal', $data['id'])
            ->select('jadwal.*', 'mata_kuliah.metode as metode_mk', 'mata_kuliah.jenis_tempat as jenis_tempat_mk')
            ->first();
        if (! $jadwal) {
            return response()->json(['status' => 'error', 'msg' => 'Jadwal yang dimaksud tidak ditemukan.']);
        }
        if ($request->user()?->isProgramAdmin()) {
            $ownsSchedule = DB::table('rombel')
                ->where('id_rombel', $jadwal->id_rombel)
                ->where('id_prodi', $request->user()->id_prodi)
                ->exists();
            if (! $ownsSchedule) {
                return response()->json([
                    'status' => 'error',
                    'msg'    => 'Admin prodi hanya dapat memindahkan jadwal milik program studinya.',
                ], 403);
            }

            $dosenIds = DB::table('jadwal_dosen')
                ->where('id_jadwal', $jadwal->id_jadwal)
                ->orderBy('id_dosen')
                ->pluck('id_dosen')
                ->map(fn($id): int => (int) $id)
                ->all();
            if (! $dosenIds && $jadwal->id_dosen !== null) {
                $dosenIds = [(int) $jadwal->id_dosen];
            }
        }
        if ($jadwal->semester_akademik !== $this->semesterAktif()) {
            return response()->json(['status' => 'error', 'msg' => 'Jadwal bukan bagian dari semester yang sedang aktif.'], 422);
        }
        if ($this->jadwalAdalahBlok($jadwal, Carbon::parse($data['tanggal']))) {
            return response()->json(['status' => 'error', 'msg' => 'Jadwal blok tidak dapat dipindahkan.'], 422);
        }
        if (Carbon::parse($data['tanggal'])->dayOfWeekIso > 5) {
            return response()->json(['status' => 'error', 'msg' => 'Jadwal hanya dapat dipindahkan ke hari Senin sampai Jumat.'], 422);
        }

        $scheduleLock = null;
        try {
            $scheduleLock = Cache::lock('schedule-date:' . $data['tanggal'], 15);
            $scheduleLock->block(10);
            $jamMulai = $this->normalisasiJam((string) $data['jam_mulai']);
            if ((int) substr($jamMulai, 3, 2) % 5 !== 0) {
                return response()->json(['status' => 'error', 'msg' => 'Waktu mulai baru harus menggunakan interval 5 menit.'], 422);
            }
            $batasMulai = $this->batasJamMulai($data['tanggal']);
            if ($jamMulai < '08:00' || $jamMulai > $batasMulai) {
                return response()->json(['status' => 'error', 'msg' => "Untuk tanggal yang dipilih, waktu mulai paling lambat pukul {$batasMulai}."], 422);
            }
            $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)->addMinutes($this->durasiMenit)->format('H:i');
            $idRuangan  = (int) $data['id_ruangan'];

            // Jadwal berjalan boleh diedit, tetapi perubahan waktu hanya boleh menuju slot mendatang.
            $jamMulaiLama            = substr((string) $jadwal->jam_mulai, 0, 5);
            $now                     = now();
            $jadwalMulai             = Carbon::parse($jadwal->tanggal . ' ' . $jamMulaiLama);
            $jadwalSelesai           = Carbon::parse($jadwal->tanggal . ' ' . substr((string) $jadwal->jam_selesai, 0, 5));
            $jadwalSedangBerlangsung = $jadwalMulai->lte($now) && $jadwalSelesai->gt($now);
            if ($jadwalMulai->lte($now) && ! $jadwalSedangBerlangsung) {
                return response()->json(['status' => 'error', 'msg' => 'Perkuliahan telah selesai sehingga jadwal tidak dapat dipindahkan.'], 422);
            }
            $tujuanSudahLewat = $data['tanggal'] < now()->toDateString()
                || ($data['tanggal'] === now()->toDateString() && $jamMulai <= now()->format('H:i'));
            $waktuTidakBerubah = $data['tanggal'] === $jadwal->tanggal && $jamMulai === $jamMulaiLama;
            if ($tujuanSudahLewat && (! $jadwalSedangBerlangsung || ! $waktuTidakBerubah)) {
                return response()->json(['status' => 'error', 'msg' => 'Waktu tujuan telah berlalu. Silakan pilih waktu lain.'], 422);
            }

            if ($this->melewatiIstirahatJumat($data['tanggal'], $jamMulai, $jamSelesai)) {
                return response()->json(['status' => 'error', 'msg' => 'Jadwal pada hari Jumat tidak dapat berlangsung selama waktu istirahat pukul 11.35–13.00.'], 422);
            }

            // Cek bentrok berdasarkan rentang waktu 100 menit.
            $bentrokRuangan = DB::table('jadwal')
                ->where('id_jadwal', '!=', $data['id'])
                ->where('tanggal', $data['tanggal'])
                ->where('jam_mulai', '<', $jamSelesai)
                ->where('jam_selesai', '>', $jamMulai)
                ->where('id_ruangan', $idRuangan)->exists();
            if ($bentrokRuangan) {
                return response()->json(['status' => 'error', 'msg' => 'Ruangan telah digunakan pada waktu tersebut.'], 422);
            }

            $bentrokRombel = DB::table('jadwal')
                ->where('id_jadwal', '!=', $data['id'])
                ->where('tanggal', $data['tanggal'])
                ->where('jam_mulai', '<', $jamSelesai)
                ->where('jam_selesai', '>', $jamMulai)
                ->where('id_rombel', $jadwal->id_rombel)->exists();
            if ($bentrokRombel) {
                return response()->json(['status' => 'error', 'msg' => 'Rombel telah memiliki jadwal lain pada waktu tersebut.'], 422);
            }

            $ruanganTarget = DB::table('ruangan')->where('id_ruangan', $idRuangan)->first();
            $rombelTarget  = DB::table('rombel')->where('id_rombel', $jadwal->id_rombel)->first();
            if (! $ruanganTarget || $ruanganTarget->status !== 'Aktif' || (int) $ruanganTarget->kapasitas <= 0
                || in_array($idRuangan, $this->ruanganTersembunyiIds(), true)) {
                return response()->json(['status' => 'error', 'msg' => 'Ruangan pengganti tidak aktif.'], 422);
            }
            if (! $this->ruanganSesuaiMetodeMataKuliah(
                $ruanganTarget->jenis,
                $jadwal->metode_mk,
                $jadwal->jenis_tempat_mk
            )) {
                return response()->json(['status' => 'error', 'msg' => 'Jenis ruangan tidak sesuai dengan metode perkuliahan mata kuliah.'], 422);
            }
            if (in_array($idRuangan, $this->blokRoomIds(Carbon::parse($data['tanggal'])), true)) {
                return response()->json(['status' => 'error', 'msg' => 'Ruangan blok tidak dapat digunakan untuk jadwal reguler.'], 422);
            }
            if ($ruanganTarget && $rombelTarget && $ruanganTarget->kapasitas < $rombelTarget->jumlah_mahasiswa) {
                return response()->json(['status' => 'error', 'msg' => 'Kapasitas ruangan tidak mencukupi untuk jumlah mahasiswa pada rombel ini.'], 422);
            }

            $activityLogger = app(ScheduleActivityLogger::class);
            $before         = $activityLogger->snapshot((int) $data['id']);
            DB::transaction(function () use ($data, $jamMulai, $jamSelesai, $idRuangan, $dosenIds, $activityLogger, $before) {
                DB::table('jadwal')->where('id_jadwal', $data['id'])->update([
                    'tanggal'     => $data['tanggal'],
                    'hari'        => $this->namaHariIndonesia[Carbon::parse($data['tanggal'])->dayOfWeekIso - 1],
                    'jam_mulai'   => $jamMulai,
                    'jam_selesai' => $jamSelesai,
                    'id_ruangan'  => $idRuangan,
                    'id_dosen'    => $dosenIds[0] ?? null,
                    'updated_at'  => now(),
                ]);

                DB::table('jadwal_dosen')->where('id_jadwal', $data['id'])->delete();
                foreach ($dosenIds as $dosenId) {
                    DB::table('jadwal_dosen')->insertOrIgnore([
                        'id_jadwal' => $data['id'],
                        'id_dosen'  => $dosenId,
                    ]);
                }
                $after = $activityLogger->snapshot((int) $data['id']);
                if ($before !== $after) {
                    $activityLogger->record(
                        'moved',
                        $before,
                        $after,
                        (int) $data['id'],
                        'Jadwal dipindahkan atau diperbarui'
                    );
                }
            });
            if ($jsonError = $this->syncScheduleJson()) {
                return response()->json(['status' => 'error', 'msg' => $jsonError], 500);
            }

            return response()->json(['status' => 'success']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(
                ['status' => 'error', 'msg' => 'Jadwal tidak dapat dipindahkan. Periksa kembali waktu dan ruangan yang dipilih.'],
                500
            );
        } finally {
            $scheduleLock?->release();
        }
    }

    public function destroy(Request $request, $id)
    {
        if ($request->user()) {
            abort_unless(
                $request->user()->canManageAccess() || $request->user()->isProgramAdmin(),
                403
            );
        }

        $jadwal = DB::table('jadwal')->where('id_jadwal', $id)
            ->where('semester_akademik', $this->semesterAktif())->first();
        if (! $jadwal) {
            abort(404, 'Jadwal yang dimaksud tidak ditemukan.');
        }

        if ($request->user()?->isProgramAdmin()) {
            $ownsSchedule = DB::table('rombel')
                ->where('id_rombel', $jadwal->id_rombel)
                ->where('id_prodi', $request->user()->id_prodi)
                ->exists();
            abort_unless($ownsSchedule, 403, 'Admin prodi hanya dapat menghapus jadwal milik program studinya.');
        }

        DB::transaction(function () use ($id): void {
            $logger = app(ScheduleActivityLogger::class);
            $before = $logger->snapshot((int) $id);
            $logger->record('deleted', $before, null, (int) $id, 'Jadwal dihapus');
            DB::table('jadwal')->where('id_jadwal', $id)->delete();
        });

        if ($jsonError = $this->syncScheduleJson()) {
            return back()->with('error', $jsonError);
        }

        return back()->with('success', 'Jadwal berhasil dihapus.');
    }

    public function destroyByPeriod(Request $request)
    {
        $semester = $this->semesterAktif();
        if (! $this->semesterMemilikiKalender($semester)) {
            return back()->with('error', 'Kalender semester aktif belum tersedia.');
        }

        $semesterStart = $this->awalSemesterJadwal();
        $semesterEnd   = $semesterStart->copy()->addWeeks($this->jumlahMingguDitampilkan - 1)->addDays(4);
        $prodiChoices  = array_merge(['all'], DB::table('prodi')->pluck('id_prodi')->map(fn($id) => (string) $id)->all());
        $selectedProdi = (string) $request->input('id_prodi', '');
        $rombelChoices = $selectedProdi === 'all'
            ? array_merge(['all'], DB::table('rombel')->pluck('id_rombel')->map(fn($id) => (string) $id)->all())
            : array_merge(['all'], DB::table('rombel')->where('id_prodi', $selectedProdi)
                ->pluck('id_rombel')->map(fn($id) => (string) $id)->all());
        $data = $request->validate([
            'id_prodi'  => ['required', Rule::in($prodiChoices)],
            'id_rombel' => ['required', Rule::in($rombelChoices)],
            'period'    => ['required', Rule::in(['day', 'week', 'all'])],
            'date'      => [
                'required_if:period,day,week',
                'nullable',
                'date',
                'after_or_equal:' . $semesterStart->toDateString(),
                'before_or_equal:' . $semesterEnd->toDateString(),
            ],
        ]);

        if ($data['period'] === 'all') {
            $startDate   = $semesterStart->toDateString();
            $endDate     = $semesterEnd->toDateString();
            $periodLabel = '16 minggu';
        } elseif ($data['period'] === 'week') {
            $weekStart   = Carbon::parse($data['date'])->startOfWeek(Carbon::MONDAY);
            $startDate   = $weekStart->toDateString();
            $endDate     = $weekStart->copy()->addDays(4)->toDateString();
            $periodLabel = 'minggu ' . $weekStart->translatedFormat('d M Y');
        } else {
            $startDate   = $data['date'];
            $endDate     = $data['date'];
            $periodLabel = Carbon::parse($data['date'])->translatedFormat('d M Y');
        }

        $deleted = DB::transaction(function () use ($data, $semester, $startDate, $endDate): int {
            $query = DB::table('jadwal')
                ->where('semester_akademik', $semester)
                ->whereBetween('tanggal', [$startDate, $endDate]);

            if ($data['id_prodi'] !== 'all' && $data['id_rombel'] === 'all') {
                $query->whereIn('id_rombel', DB::table('rombel')
                        ->select('id_rombel')
                        ->where('id_prodi', $data['id_prodi']));
            } elseif ($data['id_rombel'] !== 'all') {
                $query->where('id_rombel', $data['id_rombel']);
            }
            $scheduleIds = (clone $query)->pluck('id_jadwal')->map(fn($id): int => (int) $id)->all();
            if ($scheduleIds === []) {
                return 0;
            }

            $logger = app(ScheduleActivityLogger::class);
            foreach ($scheduleIds as $scheduleId) {
                $logger->record(
                    'deleted',
                    $logger->snapshot($scheduleId),
                    null,
                    $scheduleId,
                    'Jadwal dihapus massal'
                );
            }

            return DB::table('jadwal')->whereIn('id_jadwal', $scheduleIds)->delete();
        });

        if ($deleted === 0) {
            return back()->with('bulk_delete_error', 'Tidak ada jadwal yang sesuai dengan kriteria penghapusan yang dipilih.');
        }

        if ($jsonError = $this->syncScheduleJson()) {
            return back()->with('error', $jsonError);
        }

        $scopeLabel = $data['id_prodi'] === 'all'
            ? 'semua prodi'
            : (string) DB::table('prodi')->where('id_prodi', $data['id_prodi'])->value('nama_prodi');
        if ($data['id_rombel'] !== 'all') {
            $scopeLabel .= ' / ' . DB::table('rombel')->where('id_rombel', $data['id_rombel'])->value('nama_kelas');
        } elseif ($data['id_prodi'] !== 'all') {
            $scopeLabel .= ' / semua rombel';
        }

        return back()->with('bulk_delete_success', true);
    }

    public function storeProdi(Request $request)
    {
        $data = $request->validate([
            'nama_prodi' => ['required', 'string', 'max:150', Rule::unique('prodi', 'nama_prodi')],
            'jenjang'    => 'required|in:D3,STr',
        ]);
        DB::table('prodi')->insert(array_merge($data, ['created_at' => now(), 'updated_at' => now()]));

        return back()->with('success', 'Program studi berhasil ditambahkan.')
            ->with('master_prodi_added', true);
    }

    public function storeDosen(Request $request)
    {
        $data = $request->validate(['nama_dosen' => 'required|string|max:200']);
        $nama = preg_replace('/\s+/u', ' ', trim($data['nama_dosen']));
        if ($nama === '') {
            return back()->with('error', 'Nama dosen wajib diisi.');
        }

        $namaKey   = $this->dosenKey($nama);
        $duplicate = DB::table('dosen')->get(['id_dosen', 'nama_dosen'])
            ->first(fn($row) => $this->dosenKey((string) $row->nama_dosen) === $namaKey);

        if ($duplicate) {
            return back()->with('error', "Dosen \"{$duplicate->nama_dosen}\" telah terdaftar.");
        }

        DB::table('dosen')->insert([
            'nama_dosen' => $nama, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Dosen berhasil ditambahkan.')
            ->with('master_dosen_added', true);
    }

    public function storeRuangan(Request $request)
    {
        $data = $request->validate([
            'nama_ruangan' => ['required', 'string', 'max:150', Rule::unique('ruangan', 'nama_ruangan')],
            'kapasitas'    => 'required|integer|min:1', 'jenis' => 'required|in:Teori,Praktik', 'catatan' => 'nullable|string|max:500',
        ]);
        if ($this->ruanganAdalahLab($data['nama_ruangan']) && $data['jenis'] !== 'Praktik') {
            return back()->withInput()->with('error', 'Ruangan laboratorium harus menggunakan jenis Praktikum.');
        }

        DB::table('ruangan')->insert(array_merge($data, ['status' => 'Aktif', 'created_at' => now(), 'updated_at' => now()]));

        return back()->with('success', 'Ruangan berhasil ditambahkan.')
            ->with('master_ruangan_added', true);
    }

    public function storeRombel(Request $request)
    {
        abort_unless($request->user()->canManageAccess() || $request->user()->isProgramAdmin(), 403);

        $data = $request->validate([
            'nama_kelas'       => 'required|string|max:100',
            'id_prodi'         => 'required|exists:prodi,id_prodi',
            'semester'         => 'required|integer|min:1|max:14',
            'jumlah_mahasiswa' => 'required|integer|min:1',
        ]);
        if ($request->user()->isProgramAdmin()
            && (int) $data['id_prodi'] !== (int) $request->user()->id_prodi) {
            abort(403, 'Admin prodi hanya dapat menambahkan rombel untuk program studinya.');
        }

        DB::table('rombel')->insert(array_merge($data, ['aktif' => true, 'created_at' => now(), 'updated_at' => now()]));

        return back()->with('success', 'Rombel berhasil ditambahkan.')
            ->with('master_rombel_added', true);
    }

    protected function normalisasiInputMetode(Request $request): void
    {
        $metode = $request->input('metode');
        if (is_array($metode)) {
            return;
        }

        $request->merge([
            'metode' => $metode === 'both'
                ? ['Teori', 'Praktik']
                : array_values(array_filter([$metode], fn($value) => $value !== null && $value !== '')),
        ]);
    }

    public function storeMataKuliah(Request $request)
    {
        abort_unless($request->user()->canManageAccess() || $request->user()->isProgramAdmin(), 403);

        $this->normalisasiInputMetode($request);
        $data = $request->validate([
            'nama_mk' => 'required|string|max:200', 'id_prodi'                                         => 'required|exists:prodi,id_prodi', 'semester' => 'required|integer|min:1|max:14',
            'sks'     => ['required', 'integer', 'min:2', 'max:10', 'in:2,3,4,5,6,7,8,9,10'], 'metode' => 'required|array|min:1', 'metode.*'           => 'required|in:Teori,Praktik', 'jenis_tempat' => 'required|in:Kelas,Lab,Daring', 'id_dosen' => 'nullable|array', 'id_dosen.*' => 'exists:dosen,id_dosen',
        ]);
        if ($request->user()->isProgramAdmin()
            && (int) $data['id_prodi'] !== (int) $request->user()->id_prodi) {
            abort(403, 'Admin prodi hanya dapat menambahkan mata kuliah untuk program studinya.');
        }

        $mkId = DB::table('mata_kuliah')->insertGetId([
            'nama_mk' => $data['nama_mk'], 'id_prodi'                                   => $data['id_prodi'], 'semester'       => $data['semester'], 'sks' => $data['sks'],
            'metode'  => CourseTeachingMethods::encode($data['metode']), 'jenis_tempat' => $data['jenis_tempat'], 'created_at' => now(), 'updated_at'      => now(),
        ], 'id_mk');
        foreach ($data['id_dosen'] ?? [] as $dosenId) {
            DB::table('mata_kuliah_dosen')->insertOrIgnore(['id_mk' => $mkId, 'id_dosen' => $dosenId]);
        }

        return back()->with('success', 'Mata kuliah berhasil ditambahkan.')
            ->with('master_mk_added', true);
    }

    public function updateRombel(Request $request)
    {
        abort_unless($request->user()->canManageAccess() || $request->user()->isProgramAdmin(), 403);

        $data = $request->validate([
            'id_rombel'        => 'required|exists:rombel,id_rombel',
            'nama_kelas'       => 'required|string|max:100',
            'id_prodi'         => 'required|exists:prodi,id_prodi',
            'semester'         => 'required|integer|min:1|max:14',
            'jumlah_mahasiswa' => 'required|integer|min:1',
        ]);
        $rombel = DB::table('rombel')->where('id_rombel', $data['id_rombel'])->first();
        if ($request->user()->isProgramAdmin()
            && ((int) $rombel->id_prodi !== (int) $request->user()->id_prodi
                || (int) $data['id_prodi'] !== (int) $request->user()->id_prodi)) {
            abort(403, 'Admin prodi hanya dapat mengedit rombel milik program studinya.');
        }
        if ($rombel && (int) $rombel->id_prodi !== (int) $data['id_prodi']
            && DB::table('jadwal')->where('id_rombel', $data['id_rombel'])->exists()) {
            return back()->with('error', 'Program studi rombel tidak dapat diubah karena rombel ini telah memiliki jadwal.');
        }
        $capacityConflict = DB::table('jadwal')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->where('jadwal.id_rombel', $data['id_rombel'])
            ->where('ruangan.kapasitas', '<', $data['jumlah_mahasiswa'])
            ->exists();
        if ($capacityConflict) {
            return back()->with('error', 'Jumlah mahasiswa melebihi kapasitas ruangan pada jadwal rombel ini.');
        }
        DB::table('rombel')->where('id_rombel', $data['id_rombel'])->update([
            'nama_kelas'       => $data['nama_kelas'], 'id_prodi' => $data['id_prodi'], 'semester' => $data['semester'],
            'jumlah_mahasiswa' => $data['jumlah_mahasiswa'],
            'updated_at'       => now(),
        ]);

        return back()->with('success', 'Data rombel berhasil diperbarui.')
            ->with('master_rombel_updated', true);
    }

    public function updateRuangan(Request $request)
    {
        $data = $request->validate([
            'id_ruangan'   => 'required|exists:ruangan,id_ruangan',
            'nama_ruangan' => ['required', 'string', 'max:150', Rule::unique('ruangan', 'nama_ruangan')->ignore($request->input('id_ruangan'), 'id_ruangan')],
            'kapasitas'    => 'required|integer|min:1', 'jenis' => 'required|in:Teori,Praktik', 'catatan' => 'nullable|string|max:500',
        ]);
        $existingRoom = DB::table('ruangan')->where('id_ruangan', $data['id_ruangan'])->first();
        if (
            ($this->ruanganAdalahLab($data['nama_ruangan']) || $this->ruanganAdalahLab((string) $existingRoom->nama_ruangan))
            && $data['jenis'] !== 'Praktik'
        ) {
            return back()->withInput()->with('error', 'Ruangan laboratorium harus bertipe Praktik.');
        }

        $incompatibleSchedule = DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->where('jadwal.id_ruangan', $data['id_ruangan'])
            ->get(['mata_kuliah.metode', 'mata_kuliah.jenis_tempat'])
            ->contains(fn($schedule) => ! $this->ruanganSesuaiMetodeMataKuliah(
                $data['jenis'],
                $schedule->metode,
                $schedule->jenis_tempat
            ));
        if ($incompatibleSchedule) {
            return back()->withInput()->with('error', 'Jenis ruangan tidak dapat diubah karena tidak sesuai dengan mata kuliah pada jadwal yang sudah ada.');
        }

        $capacityConflict = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.id_ruangan', $data['id_ruangan'])
            ->where('rombel.jumlah_mahasiswa', '>', $data['kapasitas'])
            ->exists();
        if ($capacityConflict) {
            return back()->with('error', 'Kapasitas baru lebih kecil daripada jumlah mahasiswa pada jadwal ruangan ini.');
        }
        DB::table('ruangan')->where('id_ruangan', $data['id_ruangan'])->update([
            'nama_ruangan' => $data['nama_ruangan'], 'kapasitas' => $data['kapasitas'], 'jenis' => $data['jenis'], 'catatan' => $data['catatan'] ?? null,
            'updated_at'   => now(),
        ]);

        return back()->with('success', 'Data ruangan berhasil diperbarui.')
            ->with('master_ruangan_updated', true);
    }

    public function updateProdi(Request $request)
    {
        $data = $request->validate([
            'id_prodi'   => 'required|exists:prodi,id_prodi',
            'nama_prodi' => ['required', 'string', 'max:150', Rule::unique('prodi', 'nama_prodi')->ignore($request->input('id_prodi'), 'id_prodi')],
            'jenjang'    => 'required|in:D3,STr,Sarjana Terapan',
        ]);
        DB::table('prodi')->where('id_prodi', $data['id_prodi'])->update([
            'nama_prodi' => $data['nama_prodi'], 'jenjang' => $data['jenjang'] ?? null, 'updated_at' => now(),
        ]);

        return back()->with('success', 'Data program studi berhasil diperbarui.')
            ->with('master_prodi_updated', true);
    }

    public function updateDosen(Request $request)
    {
        $data      = $request->validate(['id_dosen' => 'required|exists:dosen,id_dosen', 'nama_dosen' => 'required|string|max:200']);
        $nama      = preg_replace('/\s+/u', ' ', trim($data['nama_dosen']));
        $duplicate = DB::table('dosen')->where('id_dosen', '!=', $data['id_dosen'])->get(['nama_dosen'])
            ->first(fn($row) => $this->dosenKey((string) $row->nama_dosen) === $this->dosenKey($nama));
        if ($duplicate) {
            return back()->with('error', "Dosen \"{$duplicate->nama_dosen}\" telah terdaftar.");
        }

        DB::table('dosen')->where('id_dosen', $data['id_dosen'])->update(['nama_dosen' => $nama, 'updated_at' => now()]);

        return back()->with('success', 'Data dosen berhasil diperbarui.')
            ->with('master_dosen_updated', true);
    }

    public function updateMataKuliah(Request $request)
    {
        $user = $request->user();
        abort_unless($user === null || $user->canManageAccess() || $user->isProgramAdmin(), 403);

        $this->normalisasiInputMetode($request);
        $data = $request->validate([
            'id_mk'        => 'required|exists:mata_kuliah,id_mk', 'nama_mk'                                => 'required|string|max:200',
            'id_prodi'     => 'required|exists:prodi,id_prodi', 'id_rombel'                                 => 'required|exists:rombel,id_rombel',
            'semester'     => 'required|integer|min:1|max:14',
            'sks'          => ['required', 'integer', 'min:2', 'max:10', 'in:2,3,4,5,6,7,8,9,10'], 'metode' => 'required|array|min:1', 'metode.*' => 'required|in:Teori,Praktik',
            'jenis_tempat' => 'required|in:Kelas,Lab,Daring', 'id_dosen'                                    => 'nullable|array', 'id_dosen.*'     => 'exists:dosen,id_dosen|distinct',
        ]);
        $mataKuliah = DB::table('mata_kuliah')->where('id_mk', $data['id_mk'])->first();
        $rombel     = DB::table('rombel')->where('id_rombel', $data['id_rombel'])->first();
        if ($user?->isProgramAdmin()
            && (! $mataKuliah
                || (int) $mataKuliah->id_prodi !== (int) $user->id_prodi
                || (int) $data['id_prodi'] !== (int) $user->id_prodi
                || ! $rombel
                || (int) $rombel->id_prodi !== (int) $user->id_prodi)) {
            abort(403, 'Admin prodi hanya dapat mengedit mata kuliah dan rombel milik program studinya.');
        }
        if (! $rombel || (int) $rombel->id_prodi !== (int) $data['id_prodi']) {
            return back()->withInput()->with('error', 'Rombel tidak sesuai dengan program studi mata kuliah.');
        }
        if ($mataKuliah && (int) $mataKuliah->id_prodi !== (int) $data['id_prodi']
            && DB::table('jadwal')->where('id_mk', $data['id_mk'])->exists()) {
            return back()->with('error', 'Program studi mata kuliah tidak dapat diubah karena mata kuliah ini telah memiliki jadwal.');
        }
        $hasSchedules  = DB::table('jadwal')->where('id_mk', $data['id_mk'])->exists();
        $scheduledRows = $hasSchedules
            ? DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->where('jadwal.id_mk', $data['id_mk'])
            ->get([
                'rombel.semester as rombel_semester',
                'ruangan.jenis as jenis_ruangan',
            ])
            : collect();
        if ($hasSchedules) {
            if ((int) $mataKuliah->semester !== (int) $data['semester']) {
                return back()->withInput()->with('error', 'Semester mata kuliah tidak dapat diubah karena mata kuliah ini telah memiliki jadwal.');
            }
            if ((int) $mataKuliah->sks !== (int) $data['sks']) {
                return back()->withInput()->with('error', 'Jumlah SKS tidak dapat diubah karena mata kuliah ini telah memiliki jadwal. Hapus atau susun ulang jadwal terlebih dahulu.');
            }
            if ($scheduledRows->contains(fn($schedule) => (int) $schedule->rombel_semester !== (int) $data['semester'])) {
                return back()->withInput()->with('error', 'Semester mata kuliah harus sesuai dengan semester rombel pada jadwal yang sudah ada.');
            }
            if ($scheduledRows->contains(fn($schedule) => ! $this->ruanganSesuaiMetodeMataKuliah(
                $schedule->jenis_ruangan,
                $data['metode'],
                $data['jenis_tempat']
            ))) {
                return back()->withInput()->with('error', 'Metode atau jenis tempat tidak dapat diubah karena tidak sesuai dengan ruangan pada jadwal yang sudah ada.');
            }
        }
        $lecturerIds = array_values(array_unique(array_map('intval', $data['id_dosen'] ?? [])));
        DB::transaction(function () use ($data, $lecturerIds) {
            DB::table('mata_kuliah')->where('id_mk', $data['id_mk'])->update([
                'nama_mk' => $data['nama_mk'], 'id_prodi'                                   => $data['id_prodi'], 'semester'       => $data['semester'], 'sks' => $data['sks'],
                'metode'  => CourseTeachingMethods::encode($data['metode']), 'jenis_tempat' => $data['jenis_tempat'], 'updated_at' => now(),
            ]);

            $scheduleIds = DB::table('jadwal')
                ->where('id_mk', $data['id_mk'])
                ->where('id_rombel', $data['id_rombel'])
                ->pluck('id_jadwal')
                ->all();
            $hasOtherRombelSchedules = DB::table('jadwal')
                ->where('id_mk', $data['id_mk'])
                ->where('id_rombel', '<>', $data['id_rombel'])
                ->exists();

            if (! $hasOtherRombelSchedules) {
                DB::table('mata_kuliah_dosen')->where('id_mk', $data['id_mk'])->delete();
                foreach ($lecturerIds as $dosenId) {
                    DB::table('mata_kuliah_dosen')->insertOrIgnore(['id_mk' => $data['id_mk'], 'id_dosen' => $dosenId]);
                }
            }

            if ($scheduleIds) {
                DB::table('jadwal_dosen')->whereIn('id_jadwal', $scheduleIds)->delete();
                foreach ($scheduleIds as $scheduleId) {
                    foreach ($lecturerIds as $dosenId) {
                        DB::table('jadwal_dosen')->insertOrIgnore([
                            'id_jadwal' => $scheduleId,
                            'id_dosen'  => $dosenId,
                        ]);
                    }
                }
                DB::table('jadwal')->whereIn('id_jadwal', $scheduleIds)->update([
                    'id_dosen'   => $lecturerIds[0] ?? null,
                    'updated_at' => now(),
                ]);
            }

        });

        return back()->with('success', 'Data mata kuliah berhasil diperbarui.')
            ->with('master_mk_updated', true);
    }

    public function deleteMaster(Request $request, string $type, int $id)
    {
        $user = $request->user();
        abort_unless(
            $user->canManageAccess() || ($user->isProgramAdmin() && in_array($type, ['rombel', 'mk'], true)),
            403
        );

        $tables = [
            'prodi'   => ['table' => 'prodi', 'column' => 'id_prodi', 'label' => 'Prodi'],
            'rombel'  => ['table' => 'rombel', 'column' => 'id_rombel', 'label' => 'Rombel'],
            'ruangan' => ['table' => 'ruangan', 'column' => 'id_ruangan', 'label' => 'Ruangan'],
            'dosen'   => ['table' => 'dosen', 'column' => 'id_dosen', 'label' => 'Dosen'],
            'mk'      => ['table' => 'mata_kuliah', 'column' => 'id_mk', 'label' => 'Mata kuliah'],
        ];
        abort_unless(isset($tables[$type]), 404);
        $master = $tables[$type];
        $record = DB::table($master['table'])->where($master['column'], $id)->first();
        abort_unless($record, 404);
        if ($user->isProgramAdmin()) {
            abort_unless((int) $record->id_prodi === (int) $user->id_prodi, 403);
        }

        $scheduleColumn = $type === 'mk' ? 'id_mk' : ($type === 'prodi' ? null : 'id_' . $type);
        if ($scheduleColumn && DB::table('jadwal')->where($scheduleColumn, $id)->exists()) {
            return back()->with('error', "{$master['label']} masih digunakan dalam jadwal sehingga tidak dapat dihapus.");
        }
        if ($type === 'prodi' && (DB::table('rombel')->where('id_prodi', $id)->exists() || DB::table('mata_kuliah')->where('id_prodi', $id)->exists())) {
            return back()->with('error', 'Program studi masih digunakan oleh rombel atau mata kuliah sehingga tidak dapat dihapus.');
        }

        if ($type === 'mk') {
            DB::table('mata_kuliah_dosen')->where('id_mk', $id)->delete();
        }
        DB::table($master['table'])->where($master['column'], $id)->delete();

        try {
            app(MasterDataSpreadsheet::class)->syncJsonFromDatabase();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', "{$master['label']} berhasil dihapus dari basis data, tetapi berkas JSON Data Master tidak dapat diperbarui. Periksa izin tulis pada folder database/data.");
        }

        return back()->with('success', "{$master['label']} berhasil dihapus.");
    }

    public function deleteAllMaster(Request $request, string $type)
    {
        $user = $request->user();
        abort_unless(
            $user->canManageAccess() || ($user->isProgramAdmin() && in_array($type, ['rombel', 'mk'], true)),
            403
        );

        $tables = [
            'prodi'   => ['table' => 'prodi', 'column' => 'id_prodi', 'label' => 'Prodi'],
            'rombel'  => ['table' => 'rombel', 'column' => 'id_rombel', 'label' => 'Rombel'],
            'ruangan' => ['table' => 'ruangan', 'column' => 'id_ruangan', 'label' => 'Ruangan'],
            'dosen'   => ['table' => 'dosen', 'column' => 'id_dosen', 'label' => 'Dosen'],
            'mk'      => ['table' => 'mata_kuliah', 'column' => 'id_mk', 'label' => 'Mata kuliah'],
        ];
        abort_unless(isset($tables[$type]), 404);

        $master  = $tables[$type];
        $records = DB::table($master['table']);
        if (in_array($type, ['rombel', 'mk'], true)) {
            if ($user->isProgramAdmin()) {
                $records->where('id_prodi', $user->id_prodi);
            } else {
                $request->validate([
                    'delete_prodi_id' => ['required', 'integer', 'exists:prodi,id_prodi'],
                ]);
                $records->where('id_prodi', $request->integer('delete_prodi_id'));
            }
        }

        $ids = $records->pluck($master['column']);
        if ($ids->isEmpty()) {
            return back()->with('error', "Tidak ada {$master['label']} yang dapat dihapus.");
        }

        $scheduleColumn   = $type === 'mk' ? 'id_mk' : ($type === 'prodi' ? null : 'id_' . $type);
        $isUsedInSchedule = $scheduleColumn
        && DB::table('jadwal')->whereIn($scheduleColumn, $ids)->exists();
        if ($isUsedInSchedule || ($type === 'dosen' && DB::table('jadwal_dosen')->whereIn('id_dosen', $ids)->exists())) {
            return back()->with('error', "Sebagian {$master['label']} masih digunakan dalam jadwal sehingga tidak dapat dihapus.");
        }

        if ($type === 'prodi'
            && (DB::table('rombel')->whereIn('id_prodi', $ids)->exists()
                || DB::table('mata_kuliah')->whereIn('id_prodi', $ids)->exists())) {
            return back()->with('error', 'Sebagian program studi masih digunakan oleh rombel atau mata kuliah sehingga tidak dapat dihapus.');
        }

        DB::transaction(function () use ($type, $master, $ids): void {
            if ($type === 'mk') {
                DB::table('mata_kuliah_dosen')->whereIn('id_mk', $ids)->delete();
            }
            DB::table($master['table'])->whereIn($master['column'], $ids)->delete();
        });

        try {
            app(MasterDataSpreadsheet::class)->syncJsonFromDatabase();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', "{$master['label']} berhasil dihapus dari basis data, tetapi berkas JSON Data Master tidak dapat diperbarui. Periksa izin tulis pada folder database/data.");
        }

        return back()->with('success', "Semua {$master['label']} berhasil dihapus.");
    }
}
