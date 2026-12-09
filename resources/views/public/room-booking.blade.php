@extends('public.layout')

@section('title', $modePindahRuangan ? 'Form Permintaan Pindah Ruangan' : 'Form Pengajuan Peminjaman Ruangan')

@section('content')
    <section class="panel">
        <div class="panel-head">
            <div>
                <span
                    class="panel-eyebrow">{{ $modePindahRuangan ? 'PERMINTAAN PERPINDAHAN' : 'PENGAJUAN PEMINJAMAN' }}</span>
                {{ $modePindahRuangan ? 'Form Permintaan Pindah Ruangan' : 'Formulir Peminjaman Ruangan' }}
            </div>
        </div>
        <div class="panel-body">
            <div class="alert alert-info" role="note">
                @if ($modePindahRuangan)
                    Lengkapi tanggal, jam, dan ruangan yang diinginkan. Ruangan saat ini juga dapat dipilih jika tersedia
                    pada waktu baru. Rincian jadwal saat ini akan disertakan dalam pesan WhatsApp untuk narahubung akun
                    admin.
                @else
                    Isi formulir berikut. Setelah menekan tombol kirim, WhatsApp akan terbuka dengan pesan pengajuan yang
                    sudah terisi. Tekan tombol <strong>Kirim</strong> di WhatsApp untuk mengirimkannya ke narahubung akun
                    admin.
                    Slot baru dikunci setelah pengajuan dikirim dan menunggu keputusan admin.
                @endif
            </div>
            @if ($errors->has('pengajuan'))
                <div class="alert alert-danger">{{ $errors->first('pengajuan') }}</div>
            @endif
            @if ($errors->has('kontak_tujuan'))
                <div class="alert alert-danger">{{ $errors->first('kontak_tujuan') }}</div>
            @endif

            <form action="{{ route('public.pengajuan.kirim', request()->query()) }}" method="POST"
                class="row g-3 booking-form"
                @if (!$modePindahRuangan) data-room-capacity="{{ (int) $ruangan->kapasitas }}" @endif>
                @csrf
                @if ($bookingLock)
                    <input type="hidden" name="booking_lock_token" value="{{ $bookingLock['token'] }}">
                @elseif ($modePindahRuangan)
                    <input type="hidden" name="booking_lock_token" value="{{ $roomMoveLockToken }}">
                @endif
                @if ($modePindahRuangan)
                    <input type="hidden" name="id_jadwal" value="{{ old('id_jadwal', $jadwalAsal->id_jadwal) }}">
                    <div class="col-12">
                        <div class="alert alert-light border mb-0">
                            <strong>Jadwal saat ini</strong>
                            <div>{{ $jadwalAsal->nama_mk }} · {{ $jadwalAsal->nama_kelas }}</div>
                            <small class="text-muted">
                                {{ $jadwalAsal->nama_ruangan }} ·
                                {{ \Carbon\Carbon::parse($jadwalAsal->tanggal)->translatedFormat('l, d F Y') }} ·
                                {{ substr($jadwalAsal->jam_mulai, 0, 5) }}–{{ substr($jadwalAsal->jam_selesai, 0, 5) }}
                            </small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="nama_pemohon" class="field-label">NAMA PEMOHON</label>
                        <input id="nama_pemohon" name="nama_pemohon" class="form-control" value="{{ old('nama_pemohon') }}"
                            maxlength="150" autocomplete="name" required>
                        @error('nama_pemohon')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="nim_nip" class="field-label">NIM/NIP PEMOHON</label>
                        <input id="nim_nip" name="nim_nip" class="form-control" value="{{ old('nim_nip') }}"
                            maxlength="30" autocomplete="off" required>
                        @error('nim_nip')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="nomor_hp" class="field-label">NOMOR HP/WHATSAPP PEMOHON</label>
                        <input id="nomor_hp" name="nomor_hp" type="tel" class="form-control"
                            value="{{ old('nomor_hp') }}" maxlength="30" autocomplete="tel" required>
                        @error('nomor_hp')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_ruangan" class="field-label">RUANGAN YANG DIMOHONKAN</label>
                        <select id="id_ruangan" name="id_ruangan" class="form-select"
                            data-availability-url="{{ route('public.pengajuan.ruangan-tersedia') }}"
                            data-schedule-id="{{ $jadwalAsal->id_jadwal }}" required disabled>
                            <option value="">Memuat ruangan yang tersedia...</option>
                        </select>
                        <small id="ruangan-tersedia-status" class="visually-hidden" role="status" aria-live="polite">
                        </small>
                        @error('id_ruangan')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="tanggal" class="field-label">TANGGAL YANG DIMOHONKAN</label>
                        <input id="tanggal" name="tanggal" type="date" class="form-control"
                            value="{{ old('tanggal', $tanggal) }}" min="{{ now()->toDateString() }}"
                            max="{{ $batasTanggal }}" data-weekday-only required>
                        @error('tanggal')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="jam_mulai" class="field-label">JAM MULAI YANG DIMOHONKAN</label>
                        <select id="jam_mulai" name="jam_mulai" class="form-select"
                            data-times-url="{{ route('public.pengajuan.ruangan-tersedia') }}"
                            data-schedule-id="{{ $jadwalAsal->id_jadwal }}" required>
                            <option value="">Pilih jam yang tersedia</option>
                            @foreach ($jamMulaiTujuan as $jam)
                                <option value="{{ $jam }}" @selected($jamMulai === $jam)>{{ $jam }}
                                </option>
                            @endforeach
                        </select>
                        @error('jam_mulai')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                @else
                    @if ($idJadwal)
                        <input type="hidden" name="id_jadwal" value="{{ old('id_jadwal', $idJadwal) }}">
                    @endif
                    <input type="hidden" name="id_ruangan" value="{{ $idRuangan }}">
                    <div class="col-md-6">
                        <label for="nama_pemohon" class="field-label">NAMA PERWAKILAN MAHASISWA</label>
                        <input id="nama_pemohon" name="nama_pemohon" class="form-control"
                            value="{{ old('nama_pemohon') }}" maxlength="150" autocomplete="name" required>
                        @error('nama_pemohon')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="nim_nip" class="field-label">NIM/NIP PEMOHON</label>
                        <input id="nim_nip" name="nim_nip" class="form-control" value="{{ old('nim_nip') }}"
                            maxlength="30" autocomplete="off" required>
                        @error('nim_nip')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="nomor_hp" class="field-label">NOMOR HP/WHATSAPP PEMOHON</label>
                        <input id="nomor_hp" name="nomor_hp" type="tel" class="form-control"
                            value="{{ old('nomor_hp') }}" maxlength="30" autocomplete="tel" required>
                        @error('nomor_hp')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_prodi" class="field-label">PROGRAM STUDI</label>
                        <select id="id_prodi" name="id_prodi" class="form-select" required>
                            <option value="">Pilih program studi</option>
                            @foreach ($prodiList as $prodi)
                                <option value="{{ $prodi->id_prodi }}"
                                    data-semesters="{{ implode(',', $prodiSemesterMap[$prodi->id_prodi] ?? []) }}"
                                    @selected((string) old('id_prodi', $idProdi) === (string) $prodi->id_prodi)>
                                    {{ $prodi->nama_prodi }}
                                </option>
                            @endforeach
                        </select>
                        @error('id_prodi')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_rombel" class="field-label">ROMBEL</label>
                        <select id="id_rombel" name="id_rombel" class="form-select" required disabled>
                            <option value="">Pilih program studi terlebih dahulu</option>
                            @foreach ($rombelList as $rombel)
                                <option value="{{ $rombel->id_rombel }}" data-prodi="{{ $rombel->id_prodi }}"
                                    data-semester="{{ (int) $rombel->semester % 2 === 0 ? 'genap' : 'ganjil' }}"
                                    data-students="{{ (int) $rombel->jumlah_mahasiswa }}"
                                    data-courses="{{ json_encode($mataKuliahPerRombel[$rombel->id_rombel] ?? []) }}"
                                    @selected((string) old('id_rombel', $idRombel) === (string) $rombel->id_rombel)>
                                    {{ $rombel->nama_kelas }}
                                </option>
                            @endforeach
                        </select>
                        @error('id_rombel')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_mk" class="field-label">MATA KULIAH</label>
                        <select id="id_mk" name="id_mk" class="form-select" required disabled>
                            <option value="">Pilih rombel terlebih dahulu</option>
                        </select>
                        @error('id_mk')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="jenis_penggunaan" class="field-label">JENIS PENGGUNAAN</label>
                        <select id="jenis_penggunaan" name="jenis_penggunaan" class="form-select" required>
                            <option value="">Pilih jenis penggunaan</option>
                            @foreach (['Kuliah', 'Praktikum', 'Kegiatan lainnya'] as $jenis)
                                <option value="{{ $jenis }}" @selected(old('jenis_penggunaan') === $jenis)>{{ $jenis }}
                                </option>
                            @endforeach
                        </select>
                        @error('jenis_penggunaan')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="id_ruangan" class="field-label">RUANGAN</label>
                        <input id="id_ruangan" class="form-control"
                            value="{{ $ruangan->nama_ruangan }}{{ (int) $ruangan->kapasitas > 0 ? ' - ' . $ruangan->kapasitas . ' orang' : '' }}"
                            readonly aria-readonly="true">
                        @error('id_ruangan')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="{{ $tanggalTerkunci ? 'tanggalTampilan' : 'tanggal' }}" class="field-label">TANGGAL
                            PENGGUNAAN</label>
                        @if ($tanggalTerkunci)
                            <input id="tanggalTampilan" type="text" class="form-control"
                                value="{{ \Carbon\Carbon::parse($tanggal)->translatedFormat('l, d F Y') }}" readonly
                                aria-readonly="true">
                            <input id="tanggal" type="hidden" name="tanggal" value="{{ $tanggal }}">
                        @else
                            <input id="tanggal" name="tanggal" type="date" class="form-control"
                                value="{{ old('tanggal', $tanggal) }}" min="{{ now()->toDateString() }}"
                                max="{{ $batasTanggal }}" data-weekday-only required>
                        @endif
                        @error('tanggal')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="{{ $jamMulaiTerkunci ? 'jamMulaiTampilan' : 'jam_mulai' }}" class="field-label">JAM
                            MULAI</label>
                        @if ($jamMulaiTerkunci)
                            <input id="jamMulaiTampilan" type="text" class="form-control"
                                value="{{ $jamMulai }}" readonly aria-readonly="true">
                            <input id="jam_mulai" name="jam_mulai" type="hidden" value="{{ $jamMulai }}">
                        @else
                            <input id="jam_mulai" name="jam_mulai" type="time" step="300" class="form-control"
                                value="{{ old('jam_mulai', $jamMulai) }}" min="08:00" max="15:20" required>
                        @endif
                        @error('jam_mulai')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-12">
                        <label for="fasilitas" class="field-label">KEBUTUHAN FASILITAS (OPSIONAL)</label>
                        <textarea id="fasilitas" name="fasilitas" class="form-control" rows="3" maxlength="1000">{{ old('fasilitas') }}</textarea>
                        @error('fasilitas')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                @endif
                <div class="col-md-6">
                    <label for="kontak_tujuan" class="field-label">HUBUNGI</label>
                    <select id="kontak_tujuan" name="kontak_tujuan" class="form-select" required>
                        <option value="" @selected(!in_array($defaultContactTarget, ['academic', 'program'], true))>
                            Pilih narahubung admin
                        </option>
                        @if ($akademikNarahubungTersedia)
                            <option value="academic" @selected($defaultContactTarget === 'academic')>
                                Narahubung Akademik
                            </option>
                        @endif
                        @php
                            $programContactAvailable = in_array(
                                (int) $idProdiNarahubung,
                                $prodiNarahubungTersedia,
                                true,
                            );
                        @endphp
                        <option value="program" data-prodi-contact-option {{ $programContactAvailable ? '' : 'hidden' }}
                            @selected($defaultContactTarget === 'program')>
                            Narahubung {{ $programContactAvailable ? $namaProdiNarahubung : 'prodi yang dipilih' }}
                        </option>
                    </select>
                    @unless ($akademikNarahubungTersedia || $programContactAvailable)
                        <small class="text-muted">
                            Belum ada nomor narahubung akun admin yang tersedia. Pengajuan WhatsApp belum dapat dikirim.
                        </small>
                    @endunless
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                    <a href="{{ $backUrl }}" class="btn btn-light">
                        Kembali
                    </a>
                    <button type="submit" class="btn btn-teal">
                        <i class="bi {{ $modePindahRuangan ? 'bi-calendar2-plus' : 'bi-whatsapp' }} me-1"></i>
                        {{ $modePindahRuangan ? 'Kirim permintaan pindah ruangan' : 'Kirim pengajuan' }}
                    </button>
                </div>
            </form>
        </div>
    </section>
    @unless ($modePindahRuangan)
        <div class="modal fade" id="roomCapacityWarningModal" tabindex="-1" aria-labelledby="roomCapacityWarningTitle"
            aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5 fw-bold" id="roomCapacityWarningTitle">
                            <i class="bi bi-exclamation-triangle-fill text-warning me-2" aria-hidden="true"></i>
                            Kapasitas ruangan tidak mencukupi
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body" id="roomCapacityWarningMessage" role="alert"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-teal" data-bs-dismiss="modal">Periksa kembali</button>
                    </div>
                </div>
            </div>
        </div>
    @endunless
@endsection

@if ($modePindahRuangan)
    @push('scripts')
        <script>
            (() => {
                const roomSelect = document.getElementById('id_ruangan');
                const dateInput = document.getElementById('tanggal');
                const timeInput = document.getElementById('jam_mulai');
                const status = document.getElementById('ruangan-tersedia-status');
                let initialRoom = @json((string) old('id_ruangan'));
                let activeRequest;

                async function refreshAvailableRooms() {
                    activeRequest?.abort();
                    const date = dateInput.value;
                    const time = timeInput.value;
                    const selectedRoom = roomSelect.value || initialRoom;
                    roomSelect.replaceChildren(new Option('Memuat ruangan yang tersedia...', ''));
                    roomSelect.disabled = true;

                    if (!date) {
                        roomSelect.replaceChildren(new Option('Pilih tanggal terlebih dahulu', ''));
                        status.textContent = '';
                        return;
                    }

                    activeRequest = new AbortController();
                    status.textContent = '';

                    const params = new URLSearchParams({
                        id_jadwal: timeInput.dataset.scheduleId,
                        tanggal: date,
                    });
                    if (time) params.set('jam_mulai', time);

                    try {
                        const response = await fetch(`${roomSelect.dataset.availabilityUrl}?${params}`, {
                            headers: {
                                Accept: 'application/json'
                            },
                            signal: activeRequest.signal,
                        });
                        const result = await response.json();
                        if (!response.ok) {
                            throw new Error(result.message || 'Ketersediaan ruangan tidak dapat diperiksa.');
                        }

                        if (Array.isArray(result.jam_mulai)) {
                            const previousTime = time;
                            timeInput.replaceChildren(new Option('Pilih jam yang tersedia', ''));
                            result.jam_mulai.forEach((start) => {
                                timeInput.add(new Option(start, start));
                            });
                            if (result.jam_mulai.includes(previousTime)) {
                                timeInput.value = previousTime;
                            } else if (result.jam_mulai.length) {
                                timeInput.value = result.jam_mulai[0];
                            }
                            if (!timeInput.value) {
                                roomSelect.replaceChildren(new Option('Tidak ada jam yang tersedia', ''));
                                status.textContent = 'Tidak ada jam yang sesuai dengan durasi jadwal pada tanggal ini.';
                                return;
                            }
                            if (timeInput.value !== previousTime) {
                                await refreshAvailableRooms();
                                return;
                            }
                        }

                        const rooms = result.ruangan || [];
                        roomSelect.replaceChildren(new Option(
                            rooms.length ? 'Pilih ruangan yang tersedia' : 'Tidak ada ruangan yang tersedia',
                            ''
                        ));
                        rooms.forEach((room) => {
                            roomSelect.add(new Option(
                                `${room.nama_ruangan} · ${room.kapasitas} orang`,
                                room.id_ruangan
                            ));
                        });
                        roomSelect.disabled = rooms.length === 0;
                        if (selectedRoom && rooms.some((room) => String(room.id_ruangan) === selectedRoom)) {
                            roomSelect.value = selectedRoom;
                        }
                        initialRoom = '';
                        status.textContent = rooms.length ?
                            `${rooms.length} ruangan tersedia dan berkapasitas cukup untuk rombel.` :
                            'Tidak ada ruangan yang memenuhi kapasitas rombel dan tersedia pada tanggal serta jam ini.';
                    } catch (error) {
                        if (error.name === 'AbortError') return;
                        roomSelect.replaceChildren(new Option('Ketersediaan gagal diperiksa', ''));
                        status.textContent = error.message ||
                            'Ketersediaan ruangan gagal diperiksa. Silakan coba lagi.';
                    }
                }

                dateInput.addEventListener('change', () => {
                    timeInput.replaceChildren(new Option('Memuat pilihan jam...', ''));
                    refreshAvailableRooms();
                });
                timeInput.addEventListener('change', refreshAvailableRooms);
                if (timeInput.value) {
                    refreshAvailableRooms();
                } else {
                    dateInput.dispatchEvent(new Event('change'));
                }
            })();
        </script>
    @endpush
@else
    @push('scripts')
        <script>
            (() => {
                const prodiSelect = document.getElementById('id_prodi');
                const rombelSelect = document.getElementById('id_rombel');
                const courseSelect = document.getElementById('id_mk');
                const bookingForm = document.querySelector('form[data-room-capacity]');
                const capacityModal = document.getElementById('roomCapacityWarningModal');
                const capacityMessage = document.getElementById('roomCapacityWarningMessage');
                const initialRombel = @json((string) old('id_rombel', $idRombel));
                const initialCourse = @json((string) old('id_mk'));
                const semesterStarts = @json($semesterMulai);
                const semesterForDate = (date) => {
                    const ganjil = semesterStarts['Semester Ganjil'];
                    const genap = semesterStarts['Semester Genap'];
                    if (ganjil && genap) {
                        if (ganjil < genap) {
                            return date >= ganjil && date < genap ? 'ganjil' : 'genap';
                        }
                        return date >= genap && date < ganjil ? 'genap' : 'ganjil';
                    }
                    if (ganjil) return date >= ganjil ? 'ganjil' : 'genap';
                    if (genap) return date >= genap ? 'genap' : 'ganjil';
                    return @json($semesterTanggal === 'Semester Genap' ? 'genap' : 'ganjil');
                };

                function filterRombel(resetSelection = false) {
                    const selectedSemester = semesterForDate(document.getElementById('tanggal').value);
                    [...prodiSelect.options].slice(1).forEach((option) => {
                        option.hidden = !option.dataset.semesters?.split(',').includes(selectedSemester);
                    });
                    if (prodiSelect.selectedOptions[0]?.hidden) {
                        prodiSelect.value = '';
                        resetSelection = true;
                    }

                    const selectedProdi = prodiSelect.value;
                    const options = [...rombelSelect.options].slice(1);
                    let hasRombel = false;

                    options.forEach((option) => {
                        const matches = selectedProdi &&
                            option.dataset.prodi === selectedProdi &&
                            option.dataset.semester === selectedSemester;
                        option.hidden = !matches;
                        option.disabled = !matches;
                        hasRombel ||= Boolean(matches);
                    });

                    if (resetSelection || !options.some((option) => option.value === rombelSelect.value &&
                            !option.hidden)) {
                        rombelSelect.value = '';
                    }

                    rombelSelect.disabled = !selectedProdi || !hasRombel;
                    rombelSelect.options[0].textContent = !selectedProdi ?
                        'Pilih program studi terlebih dahulu' :
                        hasRombel ? 'Pilih rombel' : 'Rombel tidak tersedia';
                    updateCourses();
                }

                function updateCourses(selectedCourse = '') {
                    const selectedRombel = rombelSelect.selectedOptions[0];
                    const courses = selectedRombel?.value ?
                        JSON.parse(selectedRombel.dataset.courses || '[]').filter((course) =>
                            course.semester === semesterForDate(document.getElementById('tanggal').value)) : [];
                    courseSelect.replaceChildren(new Option(
                        courses.length ? 'Pilih mata kuliah' : 'Mata kuliah tidak tersedia',
                        ''
                    ));
                    courses.forEach((course) => courseSelect.add(new Option(course.name, String(course.id))));
                    courseSelect.disabled = !selectedRombel?.value || !courses.length;
                    if (courses.some((course) => String(course.id) === selectedCourse)) {
                        courseSelect.value = selectedCourse;
                    }
                }

                prodiSelect.addEventListener('change', () => filterRombel(true));
                rombelSelect.addEventListener('change', () => updateCourses());
                document.getElementById('tanggal').addEventListener('change', () => {
                    prodiSelect.value = '';
                    filterRombel(true);
                });
                filterRombel(false);
                if (initialRombel && [...rombelSelect.options].some((option) => option.value === initialRombel &&
                        !option.hidden)) {
                    rombelSelect.value = initialRombel;
                }
                updateCourses(initialCourse);

                bookingForm?.addEventListener('submit', (event) => {
                    const roomCapacity = Number(bookingForm.dataset.roomCapacity);
                    const studentCount = Number(rombelSelect.selectedOptions[0]?.dataset.students || 0);
                    if (studentCount <= roomCapacity) return;

                    event.preventDefault();
                    capacityMessage.textContent =
                        `Jumlah mahasiswa pada rombel yang dipilih (${studentCount} orang) melebihi kapasitas ruangan (${roomCapacity} kursi).`;
                    bootstrap.Modal.getOrCreateInstance(capacityModal).show();
                });
            })();
        </script>
    @endpush
@endif

@push('scripts')
    <script>
        (() => {
            const prodiSelect = document.getElementById('id_prodi');
            const rombelSelect = document.getElementById('id_rombel');
            const contactSelect = document.getElementById('kontak_tujuan');
            const programContactOption = contactSelect?.querySelector('[data-prodi-contact-option]');
            if (!prodiSelect || !programContactOption) return;

            const availableProgramIds = new Set(@json($prodiNarahubungTersedia).map(String));
            const academicContactAvailable = @json($akademikNarahubungTersedia);
            const updateProgramContact = () => {
                const selectedRombel = rombelSelect?.selectedOptions[0];
                const selectedProgramId = selectedRombel?.value ?
                    selectedRombel.dataset.prodi :
                    prodiSelect.value;
                const selectedProgram = [...prodiSelect.options].find((option) =>
                    option.value === selectedProgramId
                );
                const available = availableProgramIds.has(selectedProgramId);

                if (selectedProgram) {
                    programContactOption.textContent = `Narahubung ${selectedProgram.textContent.trim()}`;
                }
                programContactOption.hidden = !available;
                if (!available && contactSelect.value === 'program') {
                    contactSelect.value = academicContactAvailable ? 'academic' : '';
                } else if (available && !contactSelect.value) {
                    contactSelect.value = 'program';
                }
            };

            prodiSelect.addEventListener('change', updateProgramContact);
            rombelSelect?.addEventListener('change', updateProgramContact);
            updateProgramContact();
        })();
    </script>
@endpush
