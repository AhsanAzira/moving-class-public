<?php
namespace App\Support;

use App\Support\CourseLocationTypes;
use App\Support\CourseTeachingMethods;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

class MasterDataSpreadsheet
{
    private const SHEETS = [
        'Prodi'       => ['nama_prodi', 'jenjang'],
        'Dosen'       => ['nama_dosen'],
        'Ruangan'     => ['nama_ruangan', 'kapasitas', 'jenis', 'catatan'],
        'Rombel'      => ['nama_rombel', 'nama_prodi', 'semester', 'jumlah_mahasiswa'],
        'Mata Kuliah' => ['nama_mk', 'nama_prodi', 'semester', 'sks', 'metode', 'jenis_tempat', 'dosen_1', 'dosen_2', 'dosen_3', 'dosen_4'],
    ];

    private const DISPLAY_HEADERS = [
        'metode'       => 'metode(Praktik atau Teori)',
        'jenis_tempat' => 'jenis_tempat(Kelas, Lab, atau Daring)',
    ];

    public function writeTemplate(string $path): void
    {
        $writer = new Writer();
        $writer->openToFile($path);

        foreach (self::SHEETS as $sheetName => $columns) {
            $sheet = $sheetName === array_key_first(self::SHEETS)
                ? $writer->getCurrentSheet()
                : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($sheetName);
            $headers = $sheetName === 'Mata Kuliah'
                ? array_map(fn(string $column) : string => self::DISPLAY_HEADERS[$column] ?? $column, $columns)
                : $columns;
            $writer->addRow(Row::fromValues($headers));
        }

        $instructions = $writer->addNewSheetAndMakeItCurrent();
        $instructions->setName('Petunjuk');
        $writer->addRow(Row::fromValues(['Petunjuk Pengisian Template Master Data']));
        $writer->addRow(Row::fromValues(['Isi data mulai dari baris kedua dan jangan mengubah nama sheet atau header kolom.']));
        $writer->addRow(Row::fromValues(['nama_prodi pada sheet Rombel dan Mata Kuliah harus cocok dengan sheet Prodi atau data yang sudah ada.']));
        $writer->addRow(Row::fromValues(['jenis pada sheet Ruangan hanya boleh diisi Teori atau Praktik. Status ruangan otomatis diisi Aktif.']));
        $writer->addRow(Row::fromValues(['Nama ruang yang diawali Lab harus bertipe Praktik. Jika kapasitas lab kosong atau null, kapasitas asumsi diambil dari jumlah mahasiswa rombel terbesar (minimal 30).']));
        $writer->addRow(Row::fromValues(['metode pada sheet Mata Kuliah dapat berisi Teori, Praktik, atau Teori/Praktik.']));
        $writer->addRow(Row::fromValues(['jenis_tempat pada sheet Mata Kuliah hanya boleh diisi satu pilihan: Kelas, Lab, atau Daring.']));
        $writer->addRow(Row::fromValues(['Isi dosen Mata Kuliah pada kolom dosen_1 sampai dosen_4. Jika semuanya kosong, dosen akan ditampilkan sebagai Dosen belum ditentukan.']));
        $writer->addRow(Row::fromValues(['Import akan menambah atau memperbarui data yang cocok; data yang tidak ada di file tidak dihapus.']));

        $writer->close();
    }

    public function import(string $path): array
    {
        $rowsBySheet = $this->readWorkbook($path);
        if (array_sum(array_map('count', $rowsBySheet)) === 0) {
            throw new InvalidArgumentException('File Excel belum berisi data untuk diimpor.');
        }

        return DB::transaction(function () use ($rowsBySheet): array {
            $now    = now();
            $counts = array_fill_keys(array_keys(self::SHEETS), 0);

            $prodiByName = [];
            foreach (DB::table('prodi')->get(['id_prodi', 'nama_prodi']) as $prodi) {
                $prodiByName[$this->key($prodi->nama_prodi)] = (int) $prodi->id_prodi;
            }
            foreach ($rowsBySheet['Prodi'] as $row) {
                $name = $this->required($row, 'nama_prodi', 'Prodi');
                $key  = $this->key($name);
                $id   = $this->save('prodi', 'id_prodi', $prodiByName[$key] ?? null, [
                    'nama_prodi' => $name,
                    'jenjang'    => $this->nullable($row['jenjang']),
                    'updated_at' => $now,
                ]);
                $prodiByName[$key] = $id;
                $counts['Prodi']++;
            }

            $dosenByName = [];
            foreach (DB::table('dosen')->get(['id_dosen', 'nama_dosen']) as $dosen) {
                $dosenByName[$this->key($dosen->nama_dosen)] = (int) $dosen->id_dosen;
            }
            foreach ($rowsBySheet['Dosen'] as $row) {
                $name = $this->required($row, 'nama_dosen', 'Dosen');
                $key  = $this->key($name);
                $id   = $this->save('dosen', 'id_dosen', $dosenByName[$key] ?? null, [
                    'nama_dosen' => $name,
                    'updated_at' => $now,
                ]);
                $dosenByName[$key] = $id;
                $counts['Dosen']++;
            }

            $roomByName = [];
            foreach (DB::table('ruangan')->get(['id_ruangan', 'nama_ruangan']) as $room) {
                $roomByName[$this->key($room->nama_ruangan)] = (int) $room->id_ruangan;
            }
            $labCapacity = $this->inferredLabCapacity($rowsBySheet['Rombel']);
            foreach ($rowsBySheet['Ruangan'] as $row) {
                $name            = $this->required($row, 'nama_ruangan', 'Ruangan');
                $type            = $this->choice($row, 'jenis', 'Ruangan', ['Teori', 'Praktik']);
                $isLab           = preg_match('/^lab(?:\b|[.\s])/iu', $name) === 1;
                $capacityValue   = trim((string) ($row['kapasitas'] ?? ''));
                $capacityMissing = $capacityValue === '' || mb_strtolower($capacityValue, 'UTF-8') === 'null';

                if ($isLab && $type !== 'Praktik') {
                    throw new InvalidArgumentException($this->rowLabel($row, 'Ruangan') . ": ruang '{$name}' harus bertipe Praktik.");
                }

                if ($capacityMissing && $isLab && $type === 'Praktik') {
                    $capacity = $labCapacity;
                } else {
                    $capacity = $this->integer($row, 'kapasitas', 'Ruangan', 1);
                }

                $key  = $this->key($name);
                $note = $this->nullable($row['catatan']);
                if ($capacityMissing && $isLab && $type === 'Praktik') {
                    $assumptionNote = "Kapasitas asumsi {$capacity} mahasiswa (kapasitas tidak tersedia pada data sumber).";
                    $note           = $note === null ? $assumptionNote : "{$note} | {$assumptionNote}";
                }
                $id = $this->save('ruangan', 'id_ruangan', $roomByName[$key] ?? null, [
                    'nama_ruangan' => $name,
                    'kapasitas'    => $capacity,
                    'jenis'        => $type,
                    'status'       => 'Aktif',
                    'catatan'      => $note,
                    'updated_at'   => $now,
                ]);
                $roomByName[$key] = $id;
                $counts['Ruangan']++;
            }

            $rombelByKey = [];
            foreach (DB::table('rombel')->get(['id_rombel', 'nama_kelas', 'id_prodi']) as $rombel) {
                $rombelByKey[$this->key($rombel->nama_kelas) . '|' . $rombel->id_prodi] = (int) $rombel->id_rombel;
            }
            foreach ($rowsBySheet['Rombel'] as $row) {
                $name     = $this->required($row, 'nama_rombel', 'Rombel');
                $prodiId  = $this->resolveProdi($row, $prodiByName, 'Rombel');
                $semester = $this->integer($row, 'semester', 'Rombel', 1, true, 14);
                $students = $this->integer($row, 'jumlah_mahasiswa', 'Rombel', 1);
                $key      = $this->key($name) . '|' . $prodiId;
                $id       = $this->save('rombel', 'id_rombel', $rombelByKey[$key] ?? null, [
                    'nama_kelas'       => $name,
                    'id_prodi'         => $prodiId,
                    'semester'         => $semester,
                    'jumlah_mahasiswa' => $students,
                    'aktif'            => true,
                    'updated_at'       => $now,
                ]);
                $rombelByKey[$key] = $id;
                $counts['Rombel']++;
            }

            $mkByKey = [];
            foreach (DB::table('mata_kuliah')->get(['id_mk', 'nama_mk', 'id_prodi', 'semester']) as $course) {
                $mkByKey[$this->courseKey($course->nama_mk, $course->id_prodi, $course->semester)] = (int) $course->id_mk;
            }
            foreach ($rowsBySheet['Mata Kuliah'] as $row) {
                $name     = $this->required($row, 'nama_mk', 'Mata Kuliah');
                $prodiId  = $this->resolveProdi($row, $prodiByName, 'Mata Kuliah');
                $semester = $this->integer($row, 'semester', 'Mata Kuliah', 1, true, 14);
                $sks      = $this->integer($row, 'sks', 'Mata Kuliah', 2, true, 10);
                if (! in_array($sks, [2, 3, 4, 5, 6, 7, 8, 9, 10], true)) {
                    throw new InvalidArgumentException($this->rowLabel($row, 'Mata Kuliah') . ': SKS harus 2 sampai 10.');
                }

                $key = $this->courseKey($name, $prodiId, $semester);
                $id  = $this->save('mata_kuliah', 'id_mk', $mkByKey[$key] ?? null, [
                    'nama_mk'      => $name,
                    'id_prodi'     => $prodiId,
                    'semester'     => $semester,
                    'sks'          => $sks,
                    'metode'       => CourseTeachingMethods::encode(CourseTeachingMethods::parseInput(
                        $this->required($row, 'metode', 'Mata Kuliah')
                    )),
                    'jenis_tempat' => CourseLocationTypes::parseSingleInput(
                        $this->required($row, 'jenis_tempat', 'Mata Kuliah')
                    ),
                    'updated_at'   => $now,
                ]);
                $mkByKey[$key] = $id;

                $lecturerNames = array_values(array_filter(array_map(
                    fn(string $column): string => trim((string) ($row[$column] ?? '')),
                    ['dosen_1', 'dosen_2', 'dosen_3', 'dosen_4']
                )));
                $lecturerIds = [];
                foreach ($lecturerNames as $lecturerName) {
                    $lecturerId = $dosenByName[$this->key($lecturerName)] ?? null;
                    if (! $lecturerId) {
                        throw new InvalidArgumentException($this->rowLabel($row, 'Mata Kuliah') . ": dosen '{$lecturerName}' belum ada di sheet Dosen atau database.");
                    }
                    $lecturerIds[] = $lecturerId;
                }
                if (! $lecturerIds) {
                    $fallbackName = 'Dosen belum ditentukan';
                    $fallbackKey  = $this->key($fallbackName);
                    $fallbackId   = $dosenByName[$fallbackKey] ?? null;
                    if (! $fallbackId) {
                        $fallbackId = $this->save('dosen', 'id_dosen', null, [
                            'nama_dosen' => $fallbackName,
                            'updated_at' => $now,
                        ]);
                        $dosenByName[$fallbackKey] = $fallbackId;
                    }
                    $lecturerIds[] = $fallbackId;
                }
                DB::table('mata_kuliah_dosen')->where('id_mk', $id)->delete();
                foreach (array_unique($lecturerIds) as $lecturerId) {
                    DB::table('mata_kuliah_dosen')->insertOrIgnore(['id_mk' => $id, 'id_dosen' => $lecturerId]);
                }
                $counts['Mata Kuliah']++;
            }

            return $counts;
        });
    }

    public function syncJsonFromDatabase(?string $path = null): void
    {
        $path ??= database_path('data/moving_class.json');
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('File JSON master data tidak ditemukan atau tidak dapat dibaca.');
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (
            ! is_array($data)
            || ! is_array($data['rooms'] ?? null)
            || ! is_array($data['rombels'] ?? null)
            || ! is_array($data['courses'] ?? null)
        ) {
            throw new RuntimeException('Format file JSON master data tidak valid.');
        }

        $existingRooms = [];
        foreach ($data['rooms'] as $room) {
            $name = (string) ($room['code'] ?? $room['name'] ?? '');
            if ($name !== '') {
                $existingRooms[$this->key($name)] = $room;
            }
        }

        $roomColumns   = ['nama_ruangan', 'kapasitas', 'jenis', 'status', 'catatan'];
        $data['rooms'] = DB::table('ruangan')
            ->orderBy('nama_ruangan')
            ->get($roomColumns)
            ->map(function ($room) use ($existingRooms): array {
                $name     = (string) $room->nama_ruangan;
                $previous = $existingRooms[$this->key($name)] ?? [];

                return [
                    'code'     => $name,
                    'location' => $previous['location'] ?? null,
                    'floor'    => $previous['floor'] ?? null,
                    'capacity' => (int) $room->kapasitas,
                    'type'     => (string) $room->jenis,
                    'status'   => (string) $room->status,
                    'note'     => $room->catatan,
                ];
            })
            ->all();

        $programs = DB::table('prodi')
            ->orderBy('nama_prodi')
            ->get(['id_prodi', 'nama_prodi', 'jenjang']);
        $data['prodi_names']   = $programs->pluck('nama_prodi')->all();
        $data['prodi_jenjang'] = $programs->pluck('jenjang', 'nama_prodi')->all();
        $prodiNames            = $programs->pluck('nama_prodi', 'id_prodi')->all();
        $data['lecturers']     = DB::table('dosen')
            ->orderBy('nama_dosen')
            ->pluck('nama_dosen')
            ->all();

        $data['rombels'] = DB::table('rombel')
            ->leftJoin('prodi', 'rombel.id_prodi', '=', 'prodi.id_prodi')
            ->orderBy('prodi.nama_prodi')
            ->orderBy('rombel.semester')
            ->orderBy('rombel.nama_kelas')
            ->get(['rombel.nama_kelas', 'rombel.id_prodi', 'rombel.semester', 'rombel.jumlah_mahasiswa', 'rombel.aktif'])
            ->map(fn($rombel): array=> [
                'name'     => (string) $rombel->nama_kelas,
                'prodi'    => $rombel->id_prodi !== null ? ($prodiNames[$rombel->id_prodi] ?? null) : null,
                'semester' => $rombel->semester !== null ? (int) $rombel->semester : null,
                'students' => (int) $rombel->jumlah_mahasiswa,
                'active'   => (bool) $rombel->aktif,
            ])
            ->all();

        $lecturersByCourse = [];
        foreach (DB::table('mata_kuliah_dosen')
            ->join('dosen', 'mata_kuliah_dosen.id_dosen', '=', 'dosen.id_dosen')
            ->orderBy('mata_kuliah_dosen.id_mk')
            ->orderBy('dosen.nama_dosen')
            ->get(['mata_kuliah_dosen.id_mk', 'dosen.nama_dosen']) as $lecturer) {
            $lecturersByCourse[$lecturer->id_mk][] = $lecturer->nama_dosen;
        }

        $data['courses'] = DB::table('mata_kuliah')
            ->leftJoin('prodi', 'mata_kuliah.id_prodi', '=', 'prodi.id_prodi')
            ->orderBy('prodi.nama_prodi')
            ->orderBy('mata_kuliah.semester')
            ->orderBy('mata_kuliah.nama_mk')
            ->get([
                'mata_kuliah.id_mk',
                'mata_kuliah.id_prodi',
                'mata_kuliah.semester',
                'mata_kuliah.nama_mk',
                'mata_kuliah.sks',
                'mata_kuliah.metode',
                'mata_kuliah.jenis_tempat',
            ])
            ->map(fn($course): array=> [
                'prodi'         => $course->id_prodi !== null ? ($prodiNames[$course->id_prodi] ?? null) : null,
                'semester'      => $course->semester !== null ? (int) $course->semester : null,
                'name'          => (string) $course->nama_mk,
                'sks'           => (int) $course->sks,
                'method'        => implode('/', CourseTeachingMethods::normalize($course->metode)),
                'location_type' => CourseLocationTypes::single($course->jenis_tempat),
                'lecturers'     => $lecturersByCourse[$course->id_mk] ?? [],
            ])
            ->all();

        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . PHP_EOL;
        $temporaryPath = tempnam(dirname($path), '.master-data-');
        if ($temporaryPath === false) {
            throw new RuntimeException('File sementara JSON master data tidak dapat dibuat.');
        }

        try {
            if (file_put_contents($temporaryPath, $json) !== strlen($json)) {
                throw new RuntimeException('File JSON master data tidak dapat ditulis lengkap.');
            }
            if (! rename($temporaryPath, $path)) {
                throw new RuntimeException('File JSON master data tidak dapat diperbarui.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function readWorkbook(string $path): array
    {
        $reader = new Reader();
        $reader->open($path);
        $rowsBySheet = array_fill_keys(array_keys(self::SHEETS), []);
        $seenSheets  = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $sheetName = $sheet->getName();
                if (! array_key_exists($sheetName, self::SHEETS)) {
                    continue;
                }
                $seenSheets[$sheetName] = true;

                $header    = null;
                $rowNumber = 0;
                foreach ($sheet->getRowIterator() as $excelRow) {
                    $rowNumber++;
                    $values = array_map(fn($value) => $this->cellString($value), $excelRow->toArray());
                    if ($header === null) {
                        $header = array_map(fn($value) => mb_strtolower(trim($value), 'UTF-8'), $values);
                        if ($sheetName === 'Mata Kuliah') {
                            $header = array_map(static fn(string $column): string => match ($column) {
                                'metode(praktik atau teori)'            => 'metode',
                                'jenis_tempat(kelas, lab, atau daring)' => 'jenis_tempat',
                                default                                 => $column,
                            }, $header);
                        }
                        if ($sheetName === 'Rombel' && in_array('nama_kelas', $header, true) && ! in_array('nama_rombel', $header, true)) {
                            $header[array_search('nama_kelas', $header, true)] = 'nama_rombel';
                        }
                        if (count($header) !== count(array_unique($header))) {
                            throw new InvalidArgumentException("Sheet {$sheetName}: nama kolom tidak boleh duplikat.");
                        }
                        $missing = array_diff(self::SHEETS[$sheetName], $header);
                        if ($missing) {
                            throw new InvalidArgumentException("Sheet {$sheetName}: kolom wajib tidak ditemukan: " . implode(', ', $missing) . '.');
                        }
                        continue;
                    }

                    $values = array_pad($values, count($header), '');
                    $mapped = [];
                    foreach (self::SHEETS[$sheetName] as $column) {
                        $position        = array_search($column, $header, true);
                        $mapped[$column] = $values[$position] ?? '';
                    }
                    if (count(array_filter($mapped, fn($value) => trim($value) !== '')) > 0) {
                        $mapped['_row']            = $rowNumber;
                        $rowsBySheet[$sheetName][] = $mapped;
                    }
                }

                if ($header === null) {
                    throw new InvalidArgumentException("Sheet {$sheetName} tidak memiliki baris header.");
                }
            }
        } finally {
            $reader->close();
        }

        $missingSheets = array_diff(array_keys(self::SHEETS), array_keys($seenSheets));
        if ($missingSheets) {
            throw new InvalidArgumentException('Sheet template tidak lengkap: ' . implode(', ', $missingSheets) . '.');
        }

        return $rowsBySheet;
    }

    private function resolveProdi(array $row, array $prodiByName, string $sheet): int
    {
        $name = $this->required($row, 'nama_prodi', $sheet);
        $id   = $prodiByName[$this->key($name)] ?? null;
        if (! $id) {
            throw new InvalidArgumentException($this->rowLabel($row, $sheet) . ": prodi '{$name}' belum ada di sheet Prodi atau database.");
        }

        return $id;
    }

    private function save(string $table, string $idColumn, ?int $id, array $values): int
    {
        if ($id !== null) {
            DB::table($table)->where($idColumn, $id)->update($values);
            return $id;
        }

        $values['created_at'] = now();
        return (int) DB::table($table)->insertGetId($values, $idColumn);
    }

    private function required(array $row, string $column, string $sheet): string
    {
        $value = trim((string) ($row[$column] ?? ''));
        if ($value === '') {
            throw new InvalidArgumentException($this->rowLabel($row, $sheet) . ": kolom {$column} wajib diisi.");
        }

        return $value;
    }

    private function choice(array $row, string $column, string $sheet, array $choices): string
    {
        $value = $this->required($row, $column, $sheet);
        foreach ($choices as $choice) {
            if (strcasecmp($value, $choice) === 0) {
                return $choice;
            }
        }

        throw new InvalidArgumentException($this->rowLabel($row, $sheet) . ': kolom ' . $column . ' hanya boleh diisi ' . implode(' atau ', $choices) . '.');
    }

    private function integer(array $row, string $column, string $sheet, int $minimum, bool $required = true, ?int $maximum = null): ?int
    {
        $value = trim((string) ($row[$column] ?? ''));
        if ($value === '' && ! $required) {
            return null;
        }
        if ($value === '' || filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException($this->rowLabel($row, $sheet) . ": kolom {$column} harus berupa angka bulat.");
        }

        $number = (int) $value;
        if ($number < $minimum || ($maximum !== null && $number > $maximum)) {
            throw new InvalidArgumentException($this->rowLabel($row, $sheet) . ": nilai {$column} di luar batas yang diizinkan.");
        }

        return $number;
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    private function key(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value), 'UTF-8');
        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    private function courseKey(string $name, ?int $prodiId, ?int $semester): string
    {
        return $this->key($name) . '|' . $prodiId . '|' . $semester;
    }

    private function inferredLabCapacity(array $rombelRows): int
    {
        $largestEnrollment = (int) DB::table('rombel')
            ->where('aktif', true)
            ->max('jumlah_mahasiswa');

        foreach ($rombelRows as $row) {
            $largestEnrollment = max(
                $largestEnrollment,
                (int) $this->integer($row, 'jumlah_mahasiswa', 'Rombel', 1)
            );
        }

        return max(30, $largestEnrollment);
    }

    private function rowLabel(array $row, string $sheet): string
    {
        return "Sheet {$sheet}, baris " . ($row['_row'] ?? '?');
    }
}
