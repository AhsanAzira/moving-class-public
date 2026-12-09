<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Whatsapp;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Halaman publik dan pengajuan peminjaman ruang. */
class PublicController extends ScheduleController
{
    private const PUBLIC_MANUAL_GUIDE_PATH   = 'app/private/public-manual.pdf';
    private const BOOKING_LOCK_LEASE_MINUTES = 10;

    public function previewPublicManual()
    {
        $path = storage_path(self::PUBLIC_MANUAL_GUIDE_PATH);
        abort_unless(is_file($path), 404, 'File panduan publik belum tersedia.');

        $response = response()->file($path, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'inline; filename="public-manual.pdf"',
            'Cache-Control'          => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function downloadPublicManual()
    {
        $path = storage_path(self::PUBLIC_MANUAL_GUIDE_PATH);
        abort_unless(is_file($path), 404, 'File panduan publik belum tersedia.');

        $response = response()->download($path, 'public-manual.pdf', [
            'Content-Type'           => 'application/pdf',
            'Cache-Control'          => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    /** Daftar ruangan aktif untuk halaman publik. */
    protected function ruanganPublik(bool $includeAllPraktik = false)
    {
        $hiddenRoomIds = $this->ruanganTersembunyiIds();
        $rooms         = DB::table('ruangan')
            ->where('status', 'Aktif')
            ->where(function ($query) use ($includeAllPraktik, $hiddenRoomIds) {
                $query->where(function ($publicRooms) use ($hiddenRoomIds) {
                    $publicRooms->whereNotNull('kapasitas')
                        ->where('kapasitas', '>', 0)
                        ->whereNotIn('id_ruangan', $hiddenRoomIds);
                });

                if ($includeAllPraktik) {
                    $query->orWhereRaw('LOWER(TRIM(jenis)) IN (?, ?)', ['praktik', 'praktikum']);
                }
            })
            ->orderBy('nama_ruangan')
            ->get();

        return $rooms->each(function (object $room) use ($hiddenRoomIds): void {
            $room->praktikum_only = $room->kapasitas === null
            || (int) $room->kapasitas <= 0
            || in_array((int) $room->id_ruangan, $hiddenRoomIds, true);
        });
    }

    /** Jenis ruangan untuk filter publik. */
    protected function daftarFungsiRuangan(): array
    {
        return ['Kuliah', 'Praktikum'];
    }

    protected function fungsiRuanganPublik(?string $jenis): ?string
    {
        return match (mb_strtolower(trim((string) $jenis), 'UTF-8')) {
            'teori', 'kuliah'      => 'Kuliah',
            'praktik', 'praktikum' => 'Praktikum',
            default => null,
        };
    }

    /** Query jadwal untuk halaman publik. */
    protected function queryJadwal()
    {
        return DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->leftJoin('dosen', 'jadwal.id_dosen', '=', 'dosen.id_dosen')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->leftJoin('prodi', 'rombel.id_prodi', '=', 'prodi.id_prodi')
            ->whereNotIn('jadwal.id_ruangan', $this->ruanganTersembunyiIds())
            ->where('rombel.aktif', true)
            ->where('ruangan.status', 'Aktif')
            ->whereNotNull('ruangan.kapasitas')
            ->where('ruangan.kapasitas', '>', 0)
            ->select(
                'jadwal.id_jadwal', 'jadwal.id_mk', 'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai',
                'mata_kuliah.nama_mk', 'mata_kuliah.sks',
                DB::raw("COALESCE(dosen.nama_dosen, 'Dosen belum ditentukan') as nama_dosen"),
                'rombel.nama_kelas', 'rombel.jumlah_mahasiswa', 'rombel.id_rombel',
                'ruangan.id_ruangan', 'ruangan.nama_ruangan',
                'ruangan.kapasitas', 'ruangan.jenis', 'prodi.nama_prodi', 'prodi.id_prodi',
                'rombel.semester', 'jadwal.catatan', 'mata_kuliah.metode', 'mata_kuliah.jenis_tempat'
            );
    }

    /** Tampilkan beranda publik. */
    public function beranda(Request $request)
    {
        $tanggal = $this->normalisasiTanggalPublik($request->query('tanggal', Carbon::today()->toDateString()));

        return view('public.home', [
            'daftarFungsi' => $this->daftarFungsiRuangan(),
            'ruangan'      => $this->ruanganPublik(true),
            'tanggal'      => $tanggal->toDateString(),
            'batasTanggal' => $this->batasTanggalPublik(),
        ]);
    }

    /** Tampilkan formulir peminjaman ruangan. */
    public function formPengajuan(Request $request)
    {
        $query = $request->validate([
            'id_ruangan' => 'required|integer',
            'id_prodi'   => 'nullable|integer',
            'id_rombel'  => 'nullable|integer',
            'id_jadwal'  => 'nullable|integer',
            'aksi'       => 'nullable|in:pindah_ruangan',
            'tanggal'    => 'nullable|date',
            'jam_mulai'  => 'nullable|date_format:H:i',
        ]);
        $modePindahRuangan = ($query['aksi'] ?? null) === 'pindah_ruangan';
        $jadwalAsal        = $modePindahRuangan
            ? $this->attachCourseLecturers($this->queryJadwal()
                ->where('jadwal.id_jadwal', $query['id_jadwal'] ?? 0)
                ->get())
            ->first()
            : null;
        if ($modePindahRuangan && ! $jadwalAsal) {
            abort(404);
        }

        $ruanganList = $this->ruanganPublik(true);
        $ruangan     = $modePindahRuangan
            ? $ruanganList->firstWhere('id_ruangan', (int) $jadwalAsal->id_ruangan)
            : (isset($query['id_ruangan'])
                ? $ruanganList->firstWhere('id_ruangan', (int) $query['id_ruangan'])
                : null);

        if (! $ruangan) {
            abort(404);
        }

        $bookingLock = null;
        if (! $modePindahRuangan && isset($query['tanggal'], $query['jam_mulai'])) {
            $bookingLock = $this->bookingLockForForm(
                $request,
                (int) $ruangan->id_ruangan,
                $query['tanggal'],
                $query['jam_mulai']
            );
            if ($bookingLock === null) {
                return response()->view('public.room-busy', [
                    'backUrl' => route('public.ketersediaan', [
                        'id_ruangan' => $ruangan->id_ruangan,
                        'tanggal'    => $query['tanggal'],
                    ]),
                ], 409);
            }
        }

        $tanggal          = $this->normalisasiTanggalPublik(Carbon::today()->toDateString());
        $tanggalTerkunci  = false;
        $jamMulaiTerkunci = false;
        if ($modePindahRuangan) {
            $tanggal = $this->normalisasiTanggalPublik(
                Carbon::parse($jadwalAsal->tanggal)->toDateString()
            );
        } elseif (isset($query['tanggal'])) {
            $tanggalPilihan = Carbon::parse($query['tanggal']);
            if (
                ! $tanggalPilihan->isWeekend()
                && $tanggalPilihan->greaterThanOrEqualTo(Carbon::today())
                && $tanggalPilihan->lessThanOrEqualTo(Carbon::parse($this->batasTanggalPublik()))
            ) {
                $tanggal         = $tanggalPilihan;
                $tanggalTerkunci = true;
            }
        }
        if (
            ! $modePindahRuangan
            && $tanggalTerkunci
            && isset($query['jam_mulai'])
            && in_array($query['jam_mulai'], $this->jamMulaiValid($tanggal->toDateString()), true)
        ) {
            $jamMulaiTerkunci = true;
        }

        $semesterTanggal = $this->semesterBerdasarkanTanggal($tanggal);
        $prodiList       = DB::table('prodi')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('rombel')
                    ->whereColumn('rombel.id_prodi', 'prodi.id_prodi')
                    ->where('rombel.aktif', true);
            })
            ->orderBy('nama_prodi')
            ->get(['id_prodi', 'nama_prodi']);
        $rombelList = DB::table('rombel')
            ->where('aktif', true)
            ->whereNotNull('id_prodi')
            ->orderBy('nama_kelas')
            ->get(['id_rombel', 'id_prodi', 'nama_kelas', 'semester', 'jumlah_mahasiswa']);
        $mataKuliahPerRombel = DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->whereIn('jadwal.id_rombel', $rombelList->pluck('id_rombel'))
            ->orderBy('mata_kuliah.nama_mk')
            ->get([
                'jadwal.id_rombel',
                'jadwal.semester_akademik',
                'mata_kuliah.id_mk',
                'mata_kuliah.nama_mk',
            ])
            ->groupBy('id_rombel')
            ->map(fn($courses) => $courses->unique(
                fn($course) => $course->id_mk . '|' . $course->semester_akademik
            )->map(fn($course) => [
                'id'       => $course->id_mk,
                'name'     => $course->nama_mk,
                'semester' => $course->semester_akademik === self::SEMESTER_GENAP ? 'genap' : 'ganjil',
            ])->values());
        $prodiSemesterMap = $rombelList->groupBy('id_prodi')->map(
            fn($rombels) => $rombels->pluck('semester')
                ->map(fn($semester) => (int) $semester % 2 === 0 ? 'genap' : 'ganjil')
                ->unique()
                ->values()
                ->all()
        );
        $idProdi = isset($query['id_prodi']) && $prodiList->contains('id_prodi', (int) $query['id_prodi'])
            ? (int) $query['id_prodi']
            : '';
        if ($idProdi !== '' && ! in_array(
            $semesterTanggal === self::SEMESTER_GENAP ? 'genap' : 'ganjil',
            $prodiSemesterMap[$idProdi] ?? [],
            true
        )) {
            $idProdi = '';
        }
        $prodiNarahubungTersedia = DB::table('narahubung')
            ->whereNotNull('id_prodi')
            ->pluck('id_prodi')
            ->map(fn($value): int => (int) $value)
            ->all();
        $akademikNarahubungTersedia = DB::table('narahubung')
            ->where('scope_key', 'academic')
            ->exists();
        $idProdiKontakAwal    = $modePindahRuangan ? ($jadwalAsal->id_prodi ?? null) : $idProdi;
        $defaultContactTarget = $idProdiKontakAwal !== null
        && in_array((int) $idProdiKontakAwal, $prodiNarahubungTersedia, true)
            ? 'program'
            : ($akademikNarahubungTersedia ? 'academic' : '');
        $rombel = isset($query['id_rombel'])
            ? $rombelList->firstWhere('id_rombel', (int) $query['id_rombel'])
            : null;
        if (
            $rombel
            && (
                (int) $rombel->id_prodi !== (int) $idProdi
                || (((int) $rombel->semester % 2 === 0) !== ($semesterTanggal === self::SEMESTER_GENAP))
            )
        ) {
            $rombel = null;
        }

        $jamMulai       = $query['jam_mulai'] ?? '';
        $jamMulaiTujuan = [];
        if ($modePindahRuangan) {
            $durasiJadwal = Carbon::parse($jadwalAsal->jam_mulai)
                ->diffInMinutes(Carbon::parse($jadwalAsal->jam_selesai));
            $jamMulaiTujuan = $this->jamMulaiPindahValid($tanggal->toDateString(), $durasiJadwal);
            $jamMulai       = old('jam_mulai');
            if ($jamMulai === null) {
                $jamMulai = substr($jadwalAsal->jam_mulai, 0, 5);
                if ($tanggal->toDateString() === Carbon::parse($jadwalAsal->tanggal)->toDateString()) {
                    $jamBerikutnya = Carbon::parse($jadwalAsal->jam_selesai)->format('H:i');
                    $jamMulai      = collect($jamMulaiTujuan)->first(
                        fn(string $jam) => $jam >= $jamBerikutnya
                    ) ?? $jamMulai;
                }
            }
            if (! in_array($jamMulai, $jamMulaiTujuan, true)) {
                $jamMulai = $jamMulaiTujuan[0] ?? '';
            }
        }

        return view('public.room-booking', [
            'ruanganList'                => $ruanganList,
            'ruangan'                    => $ruangan,
            'idRuangan'                  => $modePindahRuangan ? '' : ($ruangan->id_ruangan ?? ''),
            'prodiList'                  => $prodiList,
            'rombelList'                 => $rombelList,
            'mataKuliahPerRombel'        => $mataKuliahPerRombel,
            'idProdi'                    => $idProdi,
            'idRombel'                   => $rombel->id_rombel ?? '',
            'idJadwal'                   => $query['id_jadwal'] ?? '',
            'bookingLock'                => $bookingLock,
            'backUrl'                    => $modePindahRuangan
                ? url()->previous()
                : (isset($query['tanggal'], $query['jam_mulai'])
                    ? route('public.ketersediaan', [
                    'id_ruangan' => $ruangan->id_ruangan,
                    'tanggal'    => $tanggal->toDateString(),
                ])
                    : route('public.beranda')),
            'modePindahRuangan'          => $modePindahRuangan,
            'jadwalAsal'                 => $jadwalAsal,
            'jamMulaiTujuan'             => $jamMulaiTujuan,
            'tanggal'                    => $tanggal->toDateString(),
            'tanggalTerkunci'            => $tanggalTerkunci,
            'jamMulaiTerkunci'           => $jamMulaiTerkunci,
            'semesterTanggal'            => $semesterTanggal,
            'prodiSemesterMap'           => $prodiSemesterMap,
            'idProdiNarahubung'          => $modePindahRuangan ? ($jadwalAsal->id_prodi ?? '') : $idProdi,
            'namaProdiNarahubung'        => $modePindahRuangan
                ? ($jadwalAsal->nama_prodi ?? 'program studi jadwal')
                : ($prodiList->firstWhere('id_prodi', $idProdi)?->nama_prodi ?? 'program studi yang dipilih'),
            'prodiNarahubungTersedia'    => $prodiNarahubungTersedia,
            'akademikNarahubungTersedia' => $akademikNarahubungTersedia,
            'defaultContactTarget'       => old('kontak_tujuan', $defaultContactTarget),
            'roomMoveLockToken'          => $modePindahRuangan
                ? $this->roomMoveLockToken($request, (int) $jadwalAsal->id_jadwal)
                : null,
            'semesterMulai'              => [
                self::SEMESTER_GANJIL => $this->tanggalMulaiSemester(self::SEMESTER_GANJIL)?->toDateString(),
                self::SEMESTER_GENAP  => $this->tanggalMulaiSemester(self::SEMESTER_GENAP)?->toDateString(),
            ],
            'jamMulai'                   => in_array($jamMulai, $this->jamMulaiValid($tanggal->toDateString()), true)
                ? $jamMulai
                : '',
            'batasTanggal'               => $this->batasTanggalPublik(),
        ]);
    }

    /** Validasi dan kirim pengajuan ke WhatsApp. */
    public function kirimPengajuan(Request $request)
    {
        if ($request->query('aksi') === 'pindah_ruangan') {
            return $this->kirimPermintaanPindahRuangan($request);
        }

        $data = $request->validate([
            'nama_pemohon'     => 'required|string|max:150',
            'nim_nip'          => 'required|string|max:30',
            'nomor_hp'         => ['required', 'string', 'max:30', 'regex:/^[0-9+().\s-]+$/'],
            'id_prodi'         => 'required|integer|exists:prodi,id_prodi',
            'id_rombel'        => 'required|integer|exists:rombel,id_rombel',
            'id_mk'            => 'required|integer|exists:mata_kuliah,id_mk',
            'jenis_penggunaan' => 'required|in:Kuliah,Praktikum,Kegiatan lainnya',
            'id_ruangan'       => 'required|integer|exists:ruangan,id_ruangan',
            'id_jadwal'        => 'nullable|integer|exists:jadwal,id_jadwal',
            'tanggal'          => [
                'required',
                'date',
                'after_or_equal:today',
                'before_or_equal:' . $this->batasTanggalPublik(),
            ],
            'jam_mulai'        => 'required|date_format:H:i',
            'fasilitas'        => 'nullable|string|max:1000',
            'kontak_tujuan'    => 'required|in:academic,program',
        ], [
            'tanggal.after_or_equal'  => 'Tanggal pengajuan tidak boleh sebelum hari ini.',
            'tanggal.before_or_equal' => 'Tanggal pengajuan melewati batas kalender semester.',
            'jenis_penggunaan.in'     => 'Pilih salah satu jenis penggunaan yang tersedia.',
            'id_mk.required'          => 'Pilih mata kuliah sesuai rombel.',
            'id_mk.exists'            => 'Mata kuliah yang dipilih tidak tersedia.',
        ]);

        if (! Whatsapp::normalize($data['nomor_hp'])) {
            return back()->withErrors([
                'nomor_hp' => 'Masukkan nomor HP/WhatsApp yang valid, minimal 10 digit.',
            ])->withInput();
        }

        $tanggalSlot = $request->query('tanggal');
        if (
            is_string($tanggalSlot)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $tanggalSlot) === 1
            && $data['tanggal'] !== $tanggalSlot
        ) {
            return back()->withErrors([
                'tanggal' => 'Tanggal penggunaan mengikuti slot yang dipilih dan tidak dapat diubah.',
            ])->withInput();
        }

        $jamSlot = $request->query('jam_mulai');
        if (
            is_string($jamSlot)
            && preg_match('/^\d{2}:\d{2}$/D', $jamSlot) === 1
            && $data['jam_mulai'] !== $jamSlot
        ) {
            return back()->withErrors([
                'jam_mulai' => 'Jam penggunaan mengikuti slot yang dipilih dan tidak dapat diubah.',
            ])->withInput();
        }

        $tanggal = Carbon::parse($data['tanggal']);
        if ($tanggal->isWeekend()) {
            return back()->withErrors(['tanggal' => 'Tanggal hanya dapat dipilih pada hari Senin sampai Jumat.'])->withInput();
        }

        $ruangan = $this->ruanganPublik(true)->firstWhere('id_ruangan', (int) $data['id_ruangan']);
        if (! $ruangan) {
            return back()->withErrors(['id_ruangan' => 'Ruangan yang dipilih tidak tersedia untuk pengajuan.'])->withInput();
        }
        $rombel = DB::table('rombel')
            ->join('prodi', 'rombel.id_prodi', '=', 'prodi.id_prodi')
            ->where('rombel.id_rombel', $data['id_rombel'])
            ->where('rombel.id_prodi', $data['id_prodi'])
            ->where('rombel.aktif', true)
            ->first(['rombel.nama_kelas', 'rombel.semester', 'prodi.nama_prodi']);
        if (! $rombel) {
            return back()->withErrors(['id_rombel' => 'Rombel tidak sesuai dengan program studi yang dipilih.'])->withInput();
        }
        $semesterTanggal = $this->semesterBerdasarkanTanggal($tanggal);
        $expectedParity  = $semesterTanggal === self::SEMESTER_GENAP ? 0 : 1;
        if ((int) $rombel->semester % 2 !== $expectedParity) {
            return back()->withErrors([
                'id_rombel' => "Rombel yang dipilih tidak sesuai dengan semester pada tanggal pengajuan ({$semesterTanggal}).",
            ])->withInput();
        }
        $mataKuliah = DB::table('jadwal')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->where('jadwal.id_rombel', $data['id_rombel'])
            ->where('jadwal.id_mk', $data['id_mk'])
            ->where('jadwal.semester_akademik', $semesterTanggal)
            ->value('mata_kuliah.nama_mk');
        if (! $mataKuliah) {
            return back()->withErrors([
                'id_mk' => 'Mata kuliah tidak sesuai dengan rombel dan semester yang dipilih.',
            ])->withInput();
        }
        $data['nama_kegiatan'] = $mataKuliah;

        $jamMulai = $data['jam_mulai'];
        if (! in_array($jamMulai, $this->jamMulaiValid($tanggal->toDateString()), true)) {
            return back()->withErrors(['jam_mulai' => 'Waktu mulai tidak sesuai dengan jam operasional ruangan.'])->withInput();
        }
        $jadwalReferensi = ! empty($data['id_jadwal'])
        && DB::table('jadwal')
            ->where('id_jadwal', $data['id_jadwal'])
            ->where('id_ruangan', $ruangan->id_ruangan)
            ->where('tanggal', $tanggal->toDateString())
            ->where('jam_mulai', $jamMulai)
            ->exists();
        if (
            $tanggal->isToday()
            && $jamMulai <= Carbon::now()->format('H:i')
            && ! $jadwalReferensi
        ) {
            return back()->withErrors(['jam_mulai' => 'Waktu mulai sudah terlewati.'])->withInput();
        }

        $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)
            ->addMinutes($this->durasiMenit)
            ->format('H:i');
        if (in_array((int) $ruangan->id_ruangan, $this->blokRoomIds($tanggal->copy()->startOfWeek(Carbon::MONDAY)), true)) {
            return back()->withErrors(['id_ruangan' => 'Ruangan sedang diblok pada minggu yang dipilih.'])->withInput();
        }
        if (DB::table('jadwal')
            ->where('id_ruangan', $ruangan->id_ruangan)
            ->where('tanggal', $tanggal->toDateString())
            ->where('jam_mulai', '<', $jamSelesai)
            ->where('jam_selesai', '>', $jamMulai)
            ->when($jadwalReferensi, fn($query) => $query->where('id_jadwal', '<>', $data['id_jadwal']))
            ->exists()) {
            return back()->withErrors(['jam_mulai' => 'Ruangan sudah memiliki jadwal pada waktu tersebut. Silakan pilih waktu lain.'])->withInput();
        }

        $kontak = $this->resolveNarahubung($data['kontak_tujuan'], (int) $data['id_prodi']);
        if (! $kontak) {
            return back()->withErrors([
                'kontak_tujuan' => 'Narahubung akun yang dipilih belum diatur. Pilih narahubung admin yang tersedia.',
            ])->withInput();
        }
        $pjHp  = Whatsapp::firstValidNumber($kontak->no_hp);
        $pesan = Whatsapp::bookingMessage($kontak->nama, [
             ...$data,
            'prodi'        => $rombel->nama_prodi,
            'rombel'       => $rombel->nama_kelas,
            'nama_ruangan' => $ruangan->nama_ruangan,
            'tanggal'      => $tanggal->translatedFormat('l, d F Y'),
            'jam_selesai'  => $jamSelesai,
        ]);
        $appLink = Whatsapp::appLink($pjHp, $pesan);
        $webLink = Whatsapp::webLink($pjHp, $pesan);

        if (! $appLink || ! $webLink) {
            return back()->withErrors(['pengajuan' => 'Nomor WhatsApp narahubung akun admin belum tersedia atau tidak valid.'])->withInput();
        }

        $recipientId = $this->resolveAdminRecipientId($data['kontak_tujuan'], (int) $data['id_prodi']);
        if ($recipientId === null) {
            return back()->withErrors([
                'kontak_tujuan' => 'Akun admin untuk narahubung yang dipilih belum tersedia. Pengajuan belum dikirim.',
            ])->withInput();
        }

        if ($this->requestHasLockedSlot($request) && ! $this->refreshBookingLock($request, $data)) {
            return response()->view('public.room-busy', [
                'backUrl' => route('public.ketersediaan', [
                    'id_ruangan' => (int) $data['id_ruangan'],
                    'tanggal'    => $data['tanggal'],
                ]),
            ], 409);
        }

        $notificationDetails = [
            'nama_pemohon'     => $data['nama_pemohon'],
            'nim_nip'          => $data['nim_nip'],
            'nomor_hp'         => trim($data['nomor_hp']),
            'prodi'            => $rombel->nama_prodi,
            'rombel'           => $rombel->nama_kelas,
            'mata_kuliah'      => $mataKuliah,
            'nama_ruangan'     => $ruangan->nama_ruangan,
            'jenis_penggunaan' => $data['jenis_penggunaan'],
            'id_prodi'         => (int) $data['id_prodi'],
            'id_rombel'        => (int) $data['id_rombel'],
            'id_mk'            => (int) $data['id_mk'],
            'id_ruangan'       => (int) $data['id_ruangan'],
            'tanggal'          => $tanggal->toDateString(),
            'jam_mulai'        => $jamMulai,
            'jam_selesai'      => $jamSelesai,
            'fasilitas'        => $data['fasilitas'] ?? null,
        ];
        $pendingBooking = [
            'id'       => Str::uuid()->toString(),
            'user_id'  => $recipientId,
            'details'  => $notificationDetails,
            'app_link' => $appLink,
            'web_link' => $webLink,
            'lock'     => $this->requestHasLockedSlot($request) ? [
                'id_ruangan' => (int) $data['id_ruangan'],
                'tanggal'    => $data['tanggal'],
                'jam_mulai'  => $data['jam_mulai'],
                'token'      => (string) $request->input('booking_lock_token'),
            ] : null,
        ];
        $request->session()->put('pending_booking_whatsapp', $pendingBooking);

        return response()->view('public.whatsapp-redirect', [
            'appLink'          => $appLink,
            'webLink'          => $webLink,
            'bookingChoiceUrl' => route('public.pengajuan.whatsapp'),
            'bookingLock'      => $pendingBooking['lock'],
        ]);
    }

    public function bukaWhatsappPengajuan(Request $request)
    {
        $data = $request->validate([
            'destination' => 'required|in:app,web',
        ]);
        $pendingBooking = $request->session()->get('pending_booking_whatsapp');
        abort_unless(is_array($pendingBooking) && isset($pendingBooking['id']), 410, 'Sesi pengajuan WhatsApp sudah berakhir.');

        $processingLock = Cache::lock(
            'booking-whatsapp-choice:' . $pendingBooking['id'],
            10
        );
        abort_unless($processingLock->get(), 409, 'Pilihan WhatsApp sedang diproses. Silakan coba kembali.');

        try {
            $pendingBooking = $request->session()->get('pending_booking_whatsapp');
            abort_unless(is_array($pendingBooking), 410, 'Sesi pengajuan WhatsApp sudah berakhir.');
            $completedKey = 'booking-whatsapp-choice-completed:' . $pendingBooking['id'];
            abort_if(Cache::has($completedKey), 410, 'Pengajuan WhatsApp ini sudah diproses.');
            $link = $pendingBooking[$data['destination'] . '_link'] ?? null;
            abort_unless(is_string($link), 410, 'Tautan WhatsApp tidak tersedia.');

            DB::transaction(function () use ($pendingBooking): void {
                $bookingLock = $pendingBooking['lock'] ?? null;
                if (is_array($bookingLock)) {
                    $claimed = DB::table('room_booking_locks')
                        ->where('id_ruangan', $bookingLock['id_ruangan'])
                        ->where('tanggal', $bookingLock['tanggal'])
                        ->where('jam_mulai', Carbon::createFromFormat('H:i', $bookingLock['jam_mulai'])->format('H:i:s'))
                        ->where('owner_token_hash', hash('sha256', $bookingLock['token']))
                        ->where(function ($query): void {
                            $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                        })
                        ->update([
                            'expires_at' => null,
                            'updated_at' => now(),
                        ]);
                    abort_unless($claimed === 1, 409, 'Slot sudah tidak dapat diajukan. Silakan pilih kembali.');
                }

                $details = $pendingBooking['details'];
                if (is_array($bookingLock)) {
                    $details['booking_lock_token_hash'] = hash('sha256', $bookingLock['token']);
                }
                DB::table('booking_approval_notifications')->insert([
                    'user_id'    => $pendingBooking['user_id'],
                    'details'    => json_encode($details, JSON_THROW_ON_ERROR),
                    'is_read'    => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            Cache::put($completedKey, true, now()->addDay());
            $request->session()->forget('pending_booking_whatsapp');

            return redirect()->away($link);
        } finally {
            $processingLock->release();
        }
    }

    /** Validasi dan kirim permintaan pindah ruang. */
    protected function kirimPermintaanPindahRuangan(Request $request)
    {
        $data = $request->validate([
            'nama_pemohon'       => 'required|string|max:150',
            'nim_nip'            => 'required|string|max:30',
            'nomor_hp'           => ['required', 'string', 'max:30', 'regex:/^[0-9+().\s-]+$/'],
            'id_jadwal'          => 'required|integer|exists:jadwal,id_jadwal',
            'id_ruangan'         => 'required|integer|exists:ruangan,id_ruangan',
            'tanggal'            => [
                'required',
                'date',
                'after_or_equal:today',
                'before_or_equal:' . $this->batasTanggalPublik(),
            ],
            'jam_mulai'          => 'required|date_format:H:i',
            'booking_lock_token' => 'required|string|size:40',
            'kontak_tujuan'      => 'required|in:academic,program',
        ], [
            'tanggal.after_or_equal'  => 'Tanggal perpindahan tidak boleh sebelum hari ini.',
            'tanggal.before_or_equal' => 'Tanggal perpindahan melewati batas kalender semester.',
        ]);

        if (! Whatsapp::normalize($data['nomor_hp'])) {
            return back()->withErrors([
                'nomor_hp' => 'Masukkan nomor HP/WhatsApp yang valid, minimal 10 digit.',
            ])->withInput();
        }

        $jadwalAsal = $this->attachCourseLecturers($this->queryJadwal()
                ->where('jadwal.id_jadwal', $data['id_jadwal'])
                ->get())
            ->first();
        if (! $jadwalAsal) {
            return back()->withErrors(['id_jadwal' => 'Jadwal yang dipilih sudah tidak tersedia.'])->withInput();
        }

        $tanggal = Carbon::parse($data['tanggal']);
        if ($tanggal->isWeekend()) {
            return back()->withErrors(['tanggal' => 'Tanggal perpindahan hanya dapat dipilih pada hari Senin sampai Jumat.'])->withInput();
        }
        $semesterTanggal = $this->semesterBerdasarkanTanggal($tanggal);
        $expectedParity  = $semesterTanggal === self::SEMESTER_GENAP ? 0 : 1;
        if ((int) $jadwalAsal->semester % 2 !== $expectedParity) {
            return back()->withErrors([
                'tanggal' => "Tanggal perpindahan harus berada pada semester rombel jadwal asal ({$jadwalAsal->semester}).",
            ])->withInput();
        }

        $ruanganTujuan = $this->ruanganPublik(true)->firstWhere('id_ruangan', (int) $data['id_ruangan']);
        if (! $ruanganTujuan) {
            return back()->withErrors(['id_ruangan' => 'Ruangan tujuan tidak tersedia untuk permintaan perpindahan.'])->withInput();
        }
        if (
            (int) $ruanganTujuan->kapasitas > 0
            && (int) $ruanganTujuan->kapasitas < (int) $jadwalAsal->jumlah_mahasiswa
        ) {
            return back()->withErrors([
                'id_ruangan' => 'Kapasitas ruangan tujuan tidak mencukupi jumlah mahasiswa pada jadwal.',
            ])->withInput();
        }

        $jamMulai = $data['jam_mulai'] ?? null;
        if (! in_array($jamMulai, $this->jamMulaiValid($tanggal->toDateString()), true)) {
            return back()->withErrors(['jam_mulai' => 'Waktu mulai tidak sesuai dengan jam operasional ruangan.'])->withInput();
        }
        if ($tanggal->isToday() && $jamMulai <= Carbon::now()->format('H:i')) {
            return back()->withErrors(['jam_mulai' => 'Waktu mulai sudah terlewati.'])->withInput();
        }

        $durasi     = Carbon::parse($jadwalAsal->jam_mulai)->diffInMinutes(Carbon::parse($jadwalAsal->jam_selesai));
        $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)
            ->addMinutes($durasi)
            ->format('H:i');
        if (
            $jamSelesai > $this->batasJamSelesai($tanggal->toDateString())
            || $this->melewatiIstirahatJumat($tanggal->toDateString(), $jamMulai, $jamSelesai)
        ) {
            return back()->withErrors([
                'jam_mulai' => 'Durasi jadwal tidak sesuai dengan jam operasional pada waktu yang dipilih.',
            ])->withInput();
        }
        $availableRooms = $this->availableRoomMoveDestinations($jadwalAsal, $tanggal, $jamMulai);
        $ruanganTujuan  = $availableRooms->firstWhere('id_ruangan', (int) $data['id_ruangan']);
        if (! $ruanganTujuan) {
            return back()->withErrors([
                'id_ruangan' => 'Ruangan tujuan tidak tersedia pada tanggal dan jam yang dipilih atau kapasitasnya tidak mencukupi rombel.',
            ])->withInput();
        }

        $kontak = $this->resolveNarahubung($data['kontak_tujuan'], (int) $jadwalAsal->id_prodi);
        if (! $kontak) {
            return back()->withErrors([
                'kontak_tujuan' => 'Narahubung akun yang dipilih belum diatur. Pilih narahubung admin yang tersedia.',
            ])->withInput();
        }
        $pesan = Whatsapp::roomMoveMessage($kontak->nama, [
            'nama_pemohon'        => $data['nama_pemohon'],
            'nim_nip'             => $data['nim_nip'],
            'nomor_hp'            => $data['nomor_hp'],
            'jadwal_asal'         => $jadwalAsal,
            'tanggal_tujuan'      => $tanggal->translatedFormat('l, d F Y'),
            'jam_mulai_tujuan'    => $jamMulai,
            'jam_selesai_tujuan'  => $jamSelesai,
            'nama_ruangan_tujuan' => $ruanganTujuan->nama_ruangan,
        ]);
        $pjHp    = Whatsapp::firstValidNumber($kontak->no_hp);
        $appLink = Whatsapp::appLink($pjHp, $pesan);
        $webLink = Whatsapp::webLink($pjHp, $pesan);

        if (! $appLink || ! $webLink) {
            return back()->withErrors(['pengajuan' => 'Nomor WhatsApp narahubung akun admin belum tersedia atau tidak valid.'])->withInput();
        }

        $recipientId = $this->resolveAdminRecipientId($data['kontak_tujuan'], (int) $jadwalAsal->id_prodi);
        if ($recipientId === null) {
            return back()->withErrors([
                'kontak_tujuan' => 'Akun admin untuk narahubung yang dipilih belum tersedia. Pengajuan belum dikirim.',
            ])->withInput();
        }

        $token       = $data['booking_lock_token'];
        $bookingLock = [
            'id_ruangan' => (int) $ruanganTujuan->id_ruangan,
            'tanggal'    => $tanggal->toDateString(),
            'jam_mulai'  => $jamMulai,
            'token'      => $token,
        ];
        if (! $this->acquireBookingSlot($bookingLock, $token, (int) $jadwalAsal->id_jadwal)) {
            return back()->withErrors([
                'pengajuan' => 'Ruangan atau waktu tujuan baru saja dipilih pengguna lain. Pilih ruangan atau waktu lain.',
            ])->withInput();
        }

        $notificationDetails = [
            'type'                    => 'room_move',
            'nama_pemohon'            => $data['nama_pemohon'],
            'nim_nip'                 => $data['nim_nip'],
            'nomor_hp'                => trim($data['nomor_hp']),
            'id_jadwal'               => (int) $jadwalAsal->id_jadwal,
            'id_prodi'                => (int) $jadwalAsal->id_prodi,
            'id_rombel'               => (int) $jadwalAsal->id_rombel,
            'id_mk'                   => (int) $jadwalAsal->id_mk,
            'id_ruangan'              => (int) $ruanganTujuan->id_ruangan,
            'tanggal'                 => $tanggal->toDateString(),
            'jam_mulai'               => $jamMulai,
            'jam_selesai'             => $jamSelesai,
            'prodi'                   => $jadwalAsal->nama_prodi,
            'rombel'                  => $jadwalAsal->nama_kelas,
            'mata_kuliah'             => $jadwalAsal->nama_mk,
            'nama_ruangan'            => $ruanganTujuan->nama_ruangan,
            'jenis_penggunaan'        => 'Permintaan pindah ruangan',
            'id_ruangan_asal'         => (int) $jadwalAsal->id_ruangan,
            'tanggal_asal'            => Carbon::parse($jadwalAsal->tanggal)->toDateString(),
            'jam_mulai_asal'          => substr((string) $jadwalAsal->jam_mulai, 0, 5),
            'jam_selesai_asal'        => substr((string) $jadwalAsal->jam_selesai, 0, 5),
            'nama_ruangan_asal'       => $jadwalAsal->nama_ruangan,
            'booking_lock_token_hash' => hash('sha256', $token),
        ];
        $request->session()->put('pending_booking_whatsapp', [
            'id'       => Str::uuid()->toString(),
            'user_id'  => $recipientId,
            'details'  => $notificationDetails,
            'app_link' => $appLink,
            'web_link' => $webLink,
            'lock'     => $bookingLock,
        ]);

        return response()->view('public.whatsapp-redirect', [
            'appLink'          => $appLink,
            'webLink'          => $webLink,
            'bookingChoiceUrl' => route('public.pengajuan.whatsapp'),
            'bookingLock'      => $bookingLock,
        ]);
    }

    private function resolveNarahubung(string $target, int $idProdi): ?object
    {
        $scopeKey = $target === 'academic' ? 'academic' : "prodi:{$idProdi}";

        return DB::table('narahubung')->where('scope_key', $scopeKey)->first();
    }

    public function statusKunciPengajuan(Request $request)
    {
        $data = $request->validate([
            'id_ruangan' => 'required|integer|exists:ruangan,id_ruangan',
            'tanggal'    => 'required|date_format:Y-m-d',
        ]);

        $lockedStarts = DB::table('room_booking_locks')
            ->where('id_ruangan', $data['id_ruangan'])
            ->where('tanggal', $data['tanggal'])
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->pluck('jam_mulai')
            ->map(fn($time): string => substr((string) $time, 0, 5))
            ->all();
        $jamTerkunci = collect($this->jamMulaiValid($data['tanggal']))
            ->filter(fn(string $start): bool => $this->bookingSlotIsLocked($start, $lockedStarts))
            ->values();

        return response()->json(['jam_terkunci' => $jamTerkunci]);
    }

    public function perbaruiKunciPengajuan(Request $request)
    {
        $data = $request->validate([
            'id_ruangan' => 'required|integer',
            'tanggal'    => 'required|date_format:Y-m-d',
            'jam_mulai'  => 'required|date_format:H:i',
            'token'      => 'required|string|size:40',
        ]);

        $updated = $this->updateOwnedBookingLock($data, true);

        return response()->json(['locked' => $updated], $updated ? 200 : 409);
    }

    public function lepaskanKunciPengajuan(Request $request)
    {
        $data = $request->validate([
            'id_ruangan' => 'required|integer',
            'tanggal'    => 'required|date_format:Y-m-d',
            'jam_mulai'  => 'required|date_format:H:i',
            'token'      => 'required|string|size:40',
        ]);

        $this->updateOwnedBookingLock($data, false);

        return response()->noContent();
    }

    private function bookingLockForForm(Request $request, int $roomId, string $date, string $start): ?array
    {
        $parsedDate = Carbon::parse($date);
        if (
            $parsedDate->isWeekend()
            || $parsedDate->lt(Carbon::today())
            || $parsedDate->gt(Carbon::parse($this->batasTanggalPublik()))
            || ! in_array($start, $this->jamMulaiValid($parsedDate->toDateString()), true)
            || in_array($roomId, $this->blokRoomIds($parsedDate->copy()->startOfWeek(Carbon::MONDAY)), true)
        ) {
            return null;
        }

        $key = [
            'id_ruangan' => $roomId,
            'tanggal'    => $parsedDate->toDateString(),
            'jam_mulai'  => $start,
        ];
        if ($this->roomHasScheduleConflict($key, null)) {
            return null;
        }

        $sessionKey = $this->bookingLockSessionKey($roomId, $parsedDate->toDateString(), $start);
        $token      = $request->session()->get($sessionKey);
        if (! is_string($token) || strlen($token) !== 40) {
            $token = Str::random(40);
            $request->session()->put($sessionKey, $token);
        }
        $lock = [
            'id_ruangan' => $roomId,
            'tanggal'    => $parsedDate->toDateString(),
            'jam_mulai'  => $start,
        ];

        return [ ...$lock, 'token' => $token];
    }

    private function acquireBookingSlot(array $lock, string $token, ?int $excludeScheduleId = null): bool
    {
        $parsedDate = Carbon::parse($lock['tanggal']);
        $start      = substr((string) $lock['jam_mulai'], 0, 5);
        if (
            $parsedDate->isWeekend()
            || $parsedDate->lt(Carbon::today())
            || $parsedDate->gt(Carbon::parse($this->batasTanggalPublik()))
            || ! in_array($start, $this->jamMulaiValid($parsedDate->toDateString()), true)
            || in_array((int) $lock['id_ruangan'], $this->blokRoomIds($parsedDate->copy()->startOfWeek(Carbon::MONDAY)), true)
        ) {
            return false;
        }

        $lock = [
            'id_ruangan' => (int) $lock['id_ruangan'],
            'tanggal'    => $parsedDate->toDateString(),
            'jam_mulai'  => $start,
        ];
        $tokenHash = hash('sha256', $token);
        $end       = Carbon::createFromFormat('H:i', $start)
            ->addMinutes($this->durasiMenit)
            ->format('H:i');

        try {
            return Cache::lock('room-booking:' . $lock['id_ruangan'] . ':' . $lock['tanggal'], 10)
                ->block(5, fn(): bool => DB::transaction(function () use (
                    $lock,
                    $tokenHash,
                    $end,
                    $excludeScheduleId
                ): bool {
                    if ($this->roomHasScheduleConflict($lock, $excludeScheduleId)) {
                        return false;
                    }

                    $existing = $this->findBookingLock($lock);
                    if ($existing && $existing->expires_at === null) {
                        return false;
                    }
                    if (
                        $existing
                        && $existing->expires_at !== null
                        && Carbon::parse($existing->expires_at)->lessThanOrEqualTo(now())
                    ) {
                        DB::table('room_booking_locks')->where('id', $existing->id)->delete();
                        $existing = null;
                    }

                    $overlappingLocks = DB::table('room_booking_locks')
                        ->where('id_ruangan', $lock['id_ruangan'])
                        ->where('tanggal', $lock['tanggal'])
                        ->where(function ($query): void {
                            $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                        })
                        ->where('jam_mulai', '<', $end)
                        ->get();
                    foreach ($overlappingLocks as $overlappingLock) {
                        $overlappingStart = Carbon::parse($overlappingLock->jam_mulai)->format('H:i');
                        $sameOwnedSlot    = $overlappingStart === $lock['jam_mulai']
                        && hash_equals($overlappingLock->owner_token_hash, $tokenHash);
                        if (! $sameOwnedSlot && $this->bookingSlotIsLocked($lock['jam_mulai'], [$overlappingStart])) {
                            return false;
                        }
                    }

                    if (! $existing) {
                        DB::table('room_booking_locks')->insertOrIgnore([
                             ...$lock,
                            'jam_mulai'        => Carbon::createFromFormat('H:i', $lock['jam_mulai'])->format('H:i:s'),
                            'owner_token_hash' => $tokenHash,
                            'expires_at'       => now()->addMinutes(self::BOOKING_LOCK_LEASE_MINUTES),
                            'created_at'       => now(),
                            'updated_at'       => now(),
                        ]);
                        $existing = $this->findBookingLock($lock);
                    }

                    if (! $existing || ! hash_equals($existing->owner_token_hash, $tokenHash)) {
                        return false;
                    }

                    DB::table('room_booking_locks')->where('id', $existing->id)->update([
                        'expires_at' => now()->addMinutes(self::BOOKING_LOCK_LEASE_MINUTES),
                        'updated_at' => now(),
                    ]);

                    return true;
                }));
        } catch (LockTimeoutException) {
            return false;
        }
    }

    private function roomHasScheduleConflict(array $lock, ?int $excludeScheduleId): bool
    {
        $start = substr((string) $lock['jam_mulai'], 0, 5);
        $end   = Carbon::createFromFormat('H:i', $start)
            ->addMinutes($this->durasiMenit)
            ->format('H:i');

        return DB::table('jadwal')
            ->where('id_ruangan', $lock['id_ruangan'])
            ->where('tanggal', $lock['tanggal'])
            ->where('jam_mulai', '<', $end)
            ->where('jam_selesai', '>', $start)
            ->when($excludeScheduleId !== null, fn($query) => $query->where('id_jadwal', '<>', $excludeScheduleId))
            ->exists();
    }

    private function requestHasLockedSlot(Request $request): bool
    {
        return $request->query->has('tanggal')
        && $request->query->has('jam_mulai')
        && $request->query->has('id_ruangan');
    }

    private function refreshBookingLock(Request $request, array $data): bool
    {
        $query = $request->query();
        $token = $request->input('booking_lock_token');
        if (! is_string($token) || strlen($token) !== 40) {
            return false;
        }

        if (
            (int) $query['id_ruangan'] !== (int) $data['id_ruangan']
            || $query['tanggal'] !== $data['tanggal']
            || $query['jam_mulai'] !== $data['jam_mulai']
        ) {
            return false;
        }

        return $this->acquireBookingSlot([
            'id_ruangan' => $data['id_ruangan'],
            'tanggal'    => $data['tanggal'],
            'jam_mulai'  => $data['jam_mulai'],
        ], $token);
    }

    private function updateOwnedBookingLock(array $data, bool $renew): bool
    {
        $lock = $this->findBookingLock($data);
        if (! $lock || ! hash_equals($lock->owner_token_hash, hash('sha256', $data['token']))) {
            return false;
        }

        if (! $renew) {
            return DB::table('room_booking_locks')
                ->where('id', $lock->id)
                ->whereNotNull('expires_at')
                ->where('expires_at', '>', now())
                ->delete() === 1;
        }

        return DB::table('room_booking_locks')
            ->where('id', $lock->id)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->update([
                'expires_at' => now()->addMinutes(self::BOOKING_LOCK_LEASE_MINUTES),
                'updated_at' => now(),
            ]) === 1;
    }

    private function findBookingLock(array $key): ?object
    {
        return DB::table('room_booking_locks')
            ->where('id_ruangan', $key['id_ruangan'])
            ->where('tanggal', $key['tanggal'])
            ->get()
            ->first(fn(object $lock): bool =>
                Carbon::parse($lock->jam_mulai)->format('H:i') === substr($key['jam_mulai'], 0, 5)
            );
    }

    private function bookingLockSessionKey(int $roomId, string $date, string $start): string
    {
        return "public_booking_lock_{$roomId}_{$date}_{$start}";
    }

    private function roomMoveLockToken(Request $request, int $scheduleId): string
    {
        $sessionKey = "public_room_move_lock_{$scheduleId}";
        $token      = $request->session()->get($sessionKey);
        if (! is_string($token) || strlen($token) !== 40) {
            $token = Str::random(40);
            $request->session()->put($sessionKey, $token);
        }

        return $token;
    }

    private function bookingSlotIsLocked(string $start, array $lockedStarts): bool
    {
        $slotStart = Carbon::createFromFormat('H:i', substr($start, 0, 5));
        $slotEnd   = $slotStart->copy()->addMinutes($this->durasiMenit);

        foreach ($lockedStarts as $lockedStart) {
            $lockStart = Carbon::createFromFormat('H:i', substr((string) $lockedStart, 0, 5));
            $lockEnd   = $lockStart->copy()->addMinutes($this->durasiMenit);
            if ($slotStart->lt($lockEnd) && $slotEnd->gt($lockStart)) {
                return true;
            }
        }

        return false;
    }

    private function resolveAdminRecipientId(string $target, int $idProdi): ?int
    {
        $query = DB::table('users');
        if ($target === 'academic') {
            $query->where('role', 'admin_akademik')
                ->where(function ($query): void {
                    $query->where('is_main_admin', true)
                        ->orWhereRaw('LOWER(email) = ?', [strtolower(User::MAIN_ADMIN_EMAIL)]);
                });
        } else {
            $query->where('role', 'admin_prodi')->where('id_prodi', $idProdi);
        }

        $recipientId = $query->value('id');

        return $recipientId === null ? null : (int) $recipientId;
    }

    /** Daftar ruangan yang tersedia untuk pindah. */
    public function ruanganTersediaUntukPindah(Request $request)
    {
        $data = $request->validate([
            'id_jadwal' => 'required|integer|exists:jadwal,id_jadwal',
            'tanggal'   => [
                'required',
                'date',
                'after_or_equal:today',
                'before_or_equal:' . $this->batasTanggalPublik(),
            ],
            'jam_mulai' => 'nullable|date_format:H:i',
        ]);
        $jadwalAsal = $this->attachCourseLecturers($this->queryJadwal()
                ->where('jadwal.id_jadwal', $data['id_jadwal'])
                ->get())
            ->first();
        if (! $jadwalAsal) {
            return response()->json(['message' => 'Jadwal yang dipilih sudah tidak tersedia.'], 404);
        }

        $tanggal = Carbon::parse($data['tanggal']);
        if ($tanggal->isWeekend()) {
            return response()->json(['message' => 'Tanggal perpindahan hanya dapat dipilih pada hari Senin sampai Jumat.'], 422);
        }
        $semesterTanggal = $this->semesterBerdasarkanTanggal($tanggal);
        $expectedParity  = $semesterTanggal === self::SEMESTER_GENAP ? 0 : 1;
        if ((int) $jadwalAsal->semester % 2 !== $expectedParity) {
            return response()->json([
                'message' => "Tanggal perpindahan harus berada pada {$jadwalAsal->semester}.",
            ], 422);
        }

        $jamMulai = $data['jam_mulai'] ?? null;
        $durasi   = Carbon::parse($jadwalAsal->jam_mulai)
            ->diffInMinutes(Carbon::parse($jadwalAsal->jam_selesai));
        $jamMulaiValid = $this->jamMulaiPindahValid($tanggal->toDateString(), $durasi);
        if ($jamMulai !== null && ! in_array($jamMulai, $jamMulaiValid, true)) {
            return response()->json(['message' => 'Waktu mulai tidak sesuai dengan jam operasional.'], 422);
        }
        if ($jamMulai !== null && $tanggal->isToday() && $jamMulai <= Carbon::now()->format('H:i')) {
            return response()->json(['message' => 'Waktu mulai sudah terlewati.'], 422);
        }

        if ($jamMulai === null) {
            return response()->json(['jam_mulai' => $jamMulaiValid]);
        }

        $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)->addMinutes($durasi)->format('H:i');
        if (
            $jamSelesai > $this->batasJamSelesai($tanggal->toDateString())
            || $this->melewatiIstirahatJumat($tanggal->toDateString(), $jamMulai, $jamSelesai)
        ) {
            return response()->json([
                'message' => 'Durasi jadwal tidak sesuai dengan jam operasional pada waktu yang dipilih.',
            ], 422);
        }

        return response()->json([
            'ruangan' => $this->availableRoomMoveDestinations($jadwalAsal, $tanggal, $jamMulai)
                ->map(fn($room) => [
                    'id_ruangan'   => (int) $room->id_ruangan,
                    'nama_ruangan' => $room->nama_ruangan,
                    'kapasitas'    => (int) $room->kapasitas,
                ])
                ->values(),
        ]);
    }

    protected function availableRoomMoveDestinations(object $jadwalAsal, Carbon $tanggal, string $jamMulai)
    {
        $durasi = Carbon::parse($jadwalAsal->jam_mulai)
            ->diffInMinutes(Carbon::parse($jadwalAsal->jam_selesai));
        $jamSelesai     = Carbon::createFromFormat('H:i', $jamMulai)->addMinutes($durasi)->format('H:i');
        $blockedRoomIds = $this->blokRoomIds($tanggal->copy()->startOfWeek(Carbon::MONDAY));
        $hiddenRoomIds  = $this->ruanganTersembunyiIds();

        return $this->ruanganPublik(true)
            ->filter(function ($room) use (
                $jadwalAsal,
                $tanggal,
                $jamMulai,
                $jamSelesai,
                $blockedRoomIds,
                $hiddenRoomIds
            ) {
                if (
                    (int) $room->kapasitas < (int) $jadwalAsal->jumlah_mahasiswa
                    || in_array((int) $room->id_ruangan, $blockedRoomIds, true)
                    || in_array((int) $room->id_ruangan, $hiddenRoomIds, true)
                    || ! $this->ruanganSesuaiMetodeMataKuliah(
                        $room->jenis,
                        $jadwalAsal->metode,
                        $jadwalAsal->jenis_tempat
                    )
                ) {
                    return false;
                }

                if (
                    (int) $room->id_ruangan === (int) $jadwalAsal->id_ruangan
                    && $tanggal->toDateString() === Carbon::parse($jadwalAsal->tanggal)->toDateString()
                    && $jamMulai === substr($jadwalAsal->jam_mulai, 0, 5)
                ) {
                    return false;
                }

                $lockedStarts = DB::table('room_booking_locks')
                    ->where('id_ruangan', $room->id_ruangan)
                    ->where('tanggal', $tanggal->toDateString())
                    ->where(function ($query): void {
                        $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->pluck('jam_mulai')
                    ->map(fn($time): string => substr((string) $time, 0, 5))
                    ->all();
                if ($this->bookingSlotIsLocked($jamMulai, $lockedStarts)) {
                    return false;
                }

                return ! DB::table('jadwal')
                    ->where('id_ruangan', $room->id_ruangan)
                    ->where('tanggal', $tanggal->toDateString())
                    ->where('jam_mulai', '<', $jamSelesai)
                    ->where('jam_selesai', '>', $jamMulai)
                    ->where('id_jadwal', '!=', $jadwalAsal->id_jadwal)
                    ->exists();
            })
            ->values();
    }

    /** Waktu mulai yang sesuai dengan durasi jadwal. */
    protected function jamMulaiPindahValid(string $tanggal, int $durasi): array
    {
        $now = Carbon::now();

        return array_values(array_filter(
            $this->jamMulaiValid($tanggal),
            function (string $jamMulai) use ($tanggal, $durasi, $now): bool {
                if ($tanggal === $now->toDateString() && $jamMulai <= $now->format('H:i')) {
                    return false;
                }

                $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)
                    ->addMinutes($durasi)
                    ->format('H:i');

                return $jamSelesai <= $this->batasJamSelesai($tanggal)
                && ! $this->melewatiIstirahatJumat($tanggal, $jamMulai, $jamSelesai);
            }
        ));
    }

    /** Tampilkan slot waktu yang tersedia. */
    public function cekKetersediaan(Request $request)
    {
        $data = $request->validate([
            'jenis'      => 'nullable|string|max:50',
            'id_ruangan' => 'required|exists:ruangan,id_ruangan',
            'tanggal'    => 'required|date|after_or_equal:' . Carbon::today()->toDateString(),
        ]);

        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        if (Carbon::parse($tanggal)->isWeekend()) {
            return back()->withErrors(['tanggal' => 'Tanggal hanya dapat dipilih pada hari Senin sampai Jumat.'])->withInput();
        }
        $jenisDipilih      = $data['jenis'] ?? null;
        $includeAllPraktik = in_array($jenisDipilih, ['Praktikum', 'all'], true);
        $ruanganList       = $this->ruanganPublik($includeAllPraktik);
        $ruangan           = $ruanganList->firstWhere('id_ruangan', (int) $data['id_ruangan']);
        if (! $ruangan) {
            return back()->withErrors(['id_ruangan' => 'Ruangan yang dipilih tidak tersedia untuk pencarian.'])->withInput();
        }
        if (! empty($jenisDipilih) && $jenisDipilih !== 'all'
            && $this->fungsiRuanganPublik($ruangan->jenis) !== $jenisDipilih) {
            return back()->withErrors(['jenis' => 'Jenis penggunaan tidak sesuai dengan ruangan yang dipilih.'])->withInput();
        }

        // Jadwal pada ruangan dan tanggal pilihan.
        $terpakai = $this->queryJadwal()
            ->where('jadwal.id_ruangan', $data['id_ruangan'])
            ->where('jadwal.tanggal', $tanggal)
            ->orderBy('jadwal.jam_mulai')
            ->get();

        // Ruangan yang diblok pada minggu tersebut.
        $diblok = in_array(
            (int) $data['id_ruangan'],
            $this->blokRoomIds(Carbon::parse($tanggal)->startOfWeek(Carbon::MONDAY)),
            true
        );

        $now          = Carbon::now();
        $lockedStarts = DB::table('room_booking_locks')
            ->where('id_ruangan', $data['id_ruangan'])
            ->where('tanggal', $tanggal)
            ->where(function ($query) use ($now): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->pluck('jam_mulai')
            ->map(fn($time): string => substr((string) $time, 0, 5))
            ->all();
        $slot = [];
        foreach ($this->jamMulaiValid($tanggal) as $jamMulai) {
            if ($tanggal === $now->toDateString() && $jamMulai <= $now->format('H:i')) {
                continue;
            }

            $jamSelesai = Carbon::createFromFormat('H:i', $jamMulai)
                ->addMinutes($this->durasiMenit)->format('H:i');

            $bentrok = $terpakai->first(function ($row) use ($jamMulai, $jamSelesai) {
                return substr($row->jam_mulai, 0, 5) < $jamSelesai
                && substr($row->jam_selesai, 0, 5) > $jamMulai;
            });

            // Lewati slot yang sudah terpakai.
            if ($diblok || $bentrok) {
                continue;
            }

            $slot[] = [
                'jam_mulai'   => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'is_locked'   => $this->bookingSlotIsLocked($jamMulai, $lockedStarts),
            ];
        }

        return view('public.availability', [
            'daftarFungsi'    => $this->daftarFungsiRuangan(),
            'ruanganList'     => $ruanganList,
            'ruangan'         => $ruangan,
            'tanggal'         => $tanggal,
            'jenis'           => $data['jenis'] ?? null,
            'slot'            => $slot,
            'diblok'          => $diblok,
            'hasAdminContact' => DB::table('narahubung')->exists(),
            'batasTanggal'    => $this->batasTanggalPublik(),
        ]);
    }

    /** Rentang tanggal untuk minggu pilihan. */
    protected function rentangMinggu(Request $request): array
    {
        $minimumDate = $this->normalisasiTanggalPublik(Carbon::today()->toDateString());
        $weekDate    = $request->validate([
            'week' => ['sometimes', 'date_format:Y-m-d'],
        ])['week'] ?? $minimumDate->toDateString();
        $week = Carbon::parse($weekDate);

        $senin = $week
            ->startOfWeek(Carbon::MONDAY);
        $seninMinimum = $minimumDate->copy()->startOfWeek(Carbon::MONDAY);
        if ($senin->lt($seninMinimum)) {
            $senin = $seninMinimum;
        }

        return [$senin, $senin->copy()->addDays(4)];
    }

    protected function batasTanggalPublik(): string
    {
        $tanggalAkhir = null;

        foreach ([self::SEMESTER_GANJIL, self::SEMESTER_GENAP] as $semester) {
            $tanggalMulai = $this->tanggalMulaiSemester($semester);
            if ($tanggalMulai === null) {
                continue;
            }

            $tanggalSemester = $tanggalMulai
                ->addWeeks($this->jumlahMingguDitampilkan - 1)
                ->addDays(4);
            if ($tanggalAkhir === null || $tanggalSemester->greaterThan($tanggalAkhir)) {
                $tanggalAkhir = $tanggalSemester;
            }
        }

        return ($tanggalAkhir ?? $this->awalSemesterJadwal())->toDateString();
    }

    protected function normalisasiTanggalPublik(string $value): Carbon
    {
        $tanggal = Carbon::parse($value);
        if ($tanggal->isBefore(Carbon::today())) {
            $tanggal = Carbon::today();
        }
        if ($tanggal->isWeekend()) {
            $tanggal = $tanggal->next(Carbon::MONDAY);
        }

        return $tanggal;
    }

    /** Tampilkan jadwal semua ruangan. */
    public function jadwalSemuaRuangan(Request $request)
    {
        // Pilih tampilan mingguan atau harian.
        $mode = $request->query('mode') === 'hari' ? 'hari' : 'minggu';

        [$senin, $jumat] = $this->rentangMinggu($request);
        $tanggalMinggu   = $senin->copy();
        $tanggalMinimum  = $this->normalisasiTanggalPublik(Carbon::today()->toDateString());
        if ($tanggalMinggu->lt($tanggalMinimum)) {
            $tanggalMinggu = $tanggalMinimum;
        }

        if ($mode === 'hari') {
            $tanggal = $this->normalisasiTanggalPublik(
                $request->query('tanggal', Carbon::today()->toDateString())
            );
            $dari   = $tanggal->copy();
            $sampai = $tanggal->copy();
            $senin  = $tanggal->copy()->startOfWeek(Carbon::MONDAY);
            $jumat  = $senin->copy()->addDays(4);
        } else {
            $tanggal = $senin->copy();
            $dari    = $senin->copy();
            $sampai  = $jumat->copy();
        }

        $rows = $this->attachCourseLecturers($this->queryJadwal()
                ->whereBetween('jadwal.tanggal', [$dari->toDateString(), $sampai->toDateString()])
                ->orderBy('jadwal.tanggal')->orderBy('jadwal.jam_mulai')->orderBy('ruangan.nama_ruangan')
                ->get());

        return view('public.all-schedules', [
            'rows'               => $rows,
            'hasAcademicContact' => DB::table('narahubung')->where('scope_key', 'academic')->exists(),
            'prodiContactIds'    => DB::table('narahubung')
                ->whereNotNull('id_prodi')
                ->pluck('id_prodi')
                ->map(fn($id): int => (int) $id)
                ->all(),
            'mode'               => $mode,
            'tanggal'            => $tanggal,
            'tanggalMinggu'      => $tanggalMinggu,
            'senin'              => $senin,
            'jumat'              => $jumat,
        ]);
    }

    /** Tampilkan jadwal satu ruangan. */
    public function jadwalPerRuangan(Request $request)
    {
        // Pilih tampilan mingguan atau harian.
        $mode = $request->query('mode') === 'hari' ? 'hari' : 'minggu';

        [$senin, $jumat] = $this->rentangMinggu($request);
        $tanggalMinggu   = $senin->copy();
        $tanggalMinimum  = $this->normalisasiTanggalPublik(Carbon::today()->toDateString());
        if ($tanggalMinggu->lt($tanggalMinimum)) {
            $tanggalMinggu = $tanggalMinimum;
        }

        if ($mode === 'hari') {
            $tanggal = $this->normalisasiTanggalPublik(
                $request->query('tanggal', Carbon::today()->toDateString())
            );
            $dari   = $tanggal->copy();
            $sampai = $tanggal->copy();
            $senin  = $tanggal->copy()->startOfWeek(Carbon::MONDAY);
            $jumat  = $senin->copy()->addDays(4);
        } else {
            $tanggal = $senin->copy();
            $dari    = $senin->copy();
            $sampai  = $jumat->copy();
        }

        $ruanganList = $this->ruanganPublik();

        $idRuangan = $request->query('id_ruangan');
        $idRuangan = $idRuangan !== null && $ruanganList->contains('id_ruangan', (int) $idRuangan)
            ? (int) $idRuangan
            : (int) ($ruanganList->first()->id_ruangan ?? 0);

        $rows = $idRuangan
            ? $this->attachCourseLecturers($this->queryJadwal()
                ->where('jadwal.id_ruangan', $idRuangan)
                ->whereBetween('jadwal.tanggal', [$dari->toDateString(), $sampai->toDateString()])
                ->orderBy('jadwal.tanggal')->orderBy('jadwal.jam_mulai')
                ->get())
            : collect();

        return view('public.schedule-by-room', [
            'ruanganList'        => $ruanganList,
            'idRuangan'          => $idRuangan,
            'ruangan'            => $ruanganList->firstWhere('id_ruangan', $idRuangan),
            'rows'               => $rows,
            'hasAcademicContact' => DB::table('narahubung')->where('scope_key', 'academic')->exists(),
            'prodiContactIds'    => DB::table('narahubung')
                ->whereNotNull('id_prodi')
                ->pluck('id_prodi')
                ->map(fn($id): int => (int) $id)
                ->all(),
            'mode'               => $mode,
            'tanggal'            => $tanggal,
            'tanggalMinggu'      => $tanggalMinggu,
            'senin'              => $senin,
            'jumat'              => $jumat,
        ]);
    }

    /** Tampilkan jadwal berdasarkan program studi. */
    public function jadwalPerProdi(Request $request)
    {
        $semesterStart = $this->awalSemesterJadwal()->startOfWeek(Carbon::MONDAY);
        $weekDate      = $request->validate([
            'week' => ['sometimes', 'date_format:Y-m-d'],
        ])['week'] ?? $this->normalisasiTanggalPublik(Carbon::today()->toDateString())->toDateString();
        $senin = Carbon::parse($weekDate)->startOfWeek(Carbon::MONDAY);
        if ($senin->lt($semesterStart)) {
            $senin = $semesterStart->copy();
        }
        $jumat         = $senin->copy()->addDays(4);
        $tanggalMinggu = $senin->copy();

        $prodiList = DB::table('prodi')->orderBy('nama_prodi')->get();
        $idProdi   = $request->query('id_prodi');
        $idProdi   = $idProdi !== null && $prodiList->contains('id_prodi', (int) $idProdi)
            ? (int) $idProdi
            : (int) ($prodiList->first()->id_prodi ?? 0);

        $rombelList = DB::table('rombel')
            ->where('aktif', true)
            ->where('id_prodi', $idProdi)
            ->orderBy('semester')->orderBy('nama_kelas')
            ->get();
        $semesterTanggal = $this->semesterBerdasarkanTanggal($senin);
        $rombelList      = $this->rombelSemesterAktif($rombelList, $semesterTanggal);

        $idRombelRaw = $request->query('id_rombel');
        $idRombel    = $idRombelRaw !== null && $idRombelRaw !== 'all'
        && $rombelList->contains('id_rombel', (int) $idRombelRaw)
            ? (int) $idRombelRaw
            : null; // null = semua rombel

        $rows = $idProdi
            ? $this->attachCourseLecturers($this->queryJadwal()
                ->where('rombel.id_prodi', $idProdi)
                ->when($idRombel, fn($q) => $q->where('jadwal.id_rombel', $idRombel))
                ->whereBetween('jadwal.tanggal', [$senin->toDateString(), $jumat->toDateString()])
                ->orderBy('jadwal.tanggal')->orderBy('jadwal.jam_mulai')
                ->get())
            : collect();

        return view('public.schedule-by-program', [
            'prodiList'     => $prodiList,
            'rombelList'    => $rombelList,
            'idProdi'       => $idProdi,
            'idRombel'      => $idRombel,
            'prodi'         => $prodiList->firstWhere('id_prodi', $idProdi),
            'rows'          => $rows,
            'tanggalMinggu' => $tanggalMinggu,
            'semesterStart' => $semesterStart->toDateString(),
            'senin'         => $senin,
            'jumat'         => $jumat,
        ]);
    }
}
