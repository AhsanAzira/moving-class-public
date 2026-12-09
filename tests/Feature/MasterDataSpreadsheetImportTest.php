<?php

namespace Tests\Feature;

use App\Support\MasterDataSpreadsheet;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class MasterDataSpreadsheetImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createTables();
        $migration = require database_path('migrations/2026_09_30_000000_remove_redundant_master_data_columns.php');
        $migration->up();
    }

    protected function tearDown(): void
    {
        foreach (['mata_kuliah_dosen', 'mata_kuliah', 'rombel', 'ruangan', 'dosen', 'prodi'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_import_upserts_each_master_sheet_and_links_lecturers(): void
    {
        $path = $this->workbook();

        try {
            $spreadsheet = new MasterDataSpreadsheet();
            $counts = $spreadsheet->import($path);
            $spreadsheet->import($path);

            self::assertSame([
                'Prodi' => 1,
                'Dosen' => 1,
                'Ruangan' => 1,
                'Rombel' => 1,
                'Mata Kuliah' => 1,
            ], $counts);
            self::assertSame(1, DB::table('prodi')->count());
            self::assertSame(1, DB::table('dosen')->count());
            self::assertSame(1, DB::table('ruangan')->count());
            self::assertSame(1, DB::table('rombel')->count());
            self::assertSame(1, DB::table('mata_kuliah')->count());
            self::assertSame(1, DB::table('mata_kuliah_dosen')->count());
            self::assertSame('Aktif', DB::table('ruangan')->value('status'));
            self::assertSame(['Teori', 'Praktik'], json_decode(DB::table('mata_kuliah')->value('metode'), true));
            self::assertSame('Kelas', DB::table('mata_kuliah')->value('jenis_tempat'));
        } finally {
            @unlink($path);
        }
    }

    public function test_json_export_contains_imported_database_master_data_and_preserves_room_metadata(): void
    {
        $workbookPath = $this->workbook();
        $jsonPath = tempnam(sys_get_temp_dir(), 'master-json-');
        file_put_contents($jsonPath, json_encode([
            'rooms' => [[
                'code' => 'Ruang Uji',
                'location' => 'GEDUNG UJI',
                'floor' => 3,
            ]],
            'rombels' => [],
            'prodi_names' => [],
            'lecturers' => [],
            'courses' => [],
            'extra_metadata' => 'preserved',
        ], JSON_THROW_ON_ERROR));

        try {
            $spreadsheet = new MasterDataSpreadsheet();
            $spreadsheet->import($workbookPath);
            $spreadsheet->syncJsonFromDatabase($jsonPath);
            $data = json_decode(file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);

            self::assertSame(['Prodi Uji'], $data['prodi_names']);
            self::assertSame(['Prodi Uji' => 'D3'], $data['prodi_jenjang']);
            self::assertSame(['Dosen Uji'], $data['lecturers']);
            self::assertSame([
                'name' => 'Kelas Uji',
                'prodi' => 'Prodi Uji',
                'semester' => 1,
                'students' => 20,
                'active' => true,
            ], $data['rombels'][0]);
            self::assertSame('Mata Kuliah Uji', $data['courses'][0]['name']);
            self::assertSame(['Dosen Uji'], $data['courses'][0]['lecturers']);
            self::assertSame('GEDUNG UJI', $data['rooms'][0]['location']);
            self::assertSame(3, $data['rooms'][0]['floor']);
            self::assertSame('preserved', $data['extra_metadata']);

            DB::table('mata_kuliah_dosen')->delete();
            foreach (['mata_kuliah', 'rombel', 'ruangan', 'dosen', 'prodi'] as $table) {
                DB::table($table)->delete();
            }
            $spreadsheet->syncJsonFromDatabase($jsonPath);
            $data = json_decode(file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);

            self::assertSame([], $data['prodi_names']);
            self::assertSame([], $data['lecturers']);
            self::assertSame([], $data['rooms']);
            self::assertSame([], $data['rombels']);
            self::assertSame([], $data['courses']);
        } finally {
            @unlink($workbookPath);
            @unlink($jsonPath);
        }
    }

    public function test_import_accepts_odd_sks_courses(): void
    {
        foreach ([3, 5, 7, 9] as $sks) {
            $path = $this->workbook('Prodi Uji', ['Dosen Uji', '', '', ''], $sks);

            try {
                (new MasterDataSpreadsheet())->import($path);
                self::assertSame($sks, (int) DB::table('mata_kuliah')->value('sks'));
            } finally {
                @unlink($path);
            }
        }
    }

    public function test_practice_lab_without_capacity_uses_largest_imported_cohort_size(): void
    {
        $path = $this->workbook(
            'Prodi Uji',
            ['Dosen Uji', '', '', ''],
            2,
            'Lab. Uji',
            'null',
            'Praktik',
            55,
            'Gedung C - Lantai 1'
        );

        try {
            (new MasterDataSpreadsheet())->import($path);

            $room = DB::table('ruangan')->where('nama_ruangan', 'Lab. Uji')->first();
            self::assertSame(55, (int) $room->kapasitas);
            self::assertSame('Praktik', $room->jenis);
            self::assertStringContainsString('kapasitas asumsi 55 mahasiswa', mb_strtolower($room->catatan));
        } finally {
            @unlink($path);
        }
    }

    public function test_lab_cannot_be_imported_as_theory_room(): void
    {
        $path = $this->workbook('Prodi Uji', ['Dosen Uji', '', '', ''], 2, 'Lab. Uji', 'null', 'Teori');

        try {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('harus bertipe Praktik');
            (new MasterDataSpreadsheet())->import($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_template_uses_updated_master_data_headers(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'master-template-');

        try {
            (new MasterDataSpreadsheet())->writeTemplate($path);
            $reader = new Reader();
            $reader->open($path);
            $headers = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $headers[$sheet->getName()] = $row->toArray();
                    break;
                }
            }

            $reader->close();

            self::assertSame(['nama_prodi', 'jenjang'], $headers['Prodi']);
            self::assertSame(['nama_ruangan', 'kapasitas', 'jenis', 'catatan'], $headers['Ruangan']);
            self::assertSame(['nama_rombel', 'nama_prodi', 'semester', 'jumlah_mahasiswa'], $headers['Rombel']);
            self::assertSame(['nama_mk', 'nama_prodi', 'semester', 'sks', 'metode(Praktik atau Teori)', 'jenis_tempat(Kelas, Lab, atau Daring)', 'dosen_1', 'dosen_2', 'dosen_3', 'dosen_4'], $headers['Mata Kuliah']);
        } finally {
            @unlink($path);
        }
    }

    public function test_invalid_reference_rolls_back_all_imported_rows(): void
    {
        $path = $this->workbook('Prodi Tidak Ada');

        try {
            $this->expectException(InvalidArgumentException::class);
            (new MasterDataSpreadsheet())->import($path);
        } finally {
            @unlink($path);
        }

        self::assertSame(0, DB::table('prodi')->count());
        self::assertSame(0, DB::table('dosen')->count());
    }

    public function test_empty_course_lecturer_columns_link_fallback_lecturer(): void
    {
        $path = $this->workbook('Prodi Uji', ['', '', '', '']);

        try {
            (new MasterDataSpreadsheet())->import($path);
        } finally {
            @unlink($path);
        }

        self::assertSame('Dosen belum ditentukan', DB::table('mata_kuliah_dosen')
            ->join('dosen', 'mata_kuliah_dosen.id_dosen', '=', 'dosen.id_dosen')
            ->value('dosen.nama_dosen'));
    }

    public function test_removed_columns_and_unique_room_name_constraint_are_applied(): void
    {
        foreach (['kode_prodi'] as $column) {
            self::assertFalse(Schema::hasColumn('prodi', $column));
        }
        foreach (['kode_ruangan', 'lokasi', 'lantai'] as $column) {
            self::assertFalse(Schema::hasColumn('ruangan', $column));
        }

        DB::table('ruangan')->insert([
            'nama_ruangan' => 'Ruang Unik',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);

        $this->expectException(QueryException::class);
        DB::table('ruangan')->insert([
            'nama_ruangan' => 'Ruang Unik',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);
    }

    private function createTables(): void
    {
        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('kode_prodi')->nullable()->unique();
            $table->string('nama_prodi')->unique();
            $table->string('jenjang')->nullable();
            $table->timestamps();
        });
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
            $table->timestamps();
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('kode_ruangan')->nullable();
            $table->string('nama_ruangan');
            $table->string('lokasi')->nullable();
            $table->unsignedSmallInteger('lantai')->nullable();
            $table->unsignedInteger('kapasitas');
            $table->string('jenis');
            $table->string('status');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->string('nama_kelas');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedSmallInteger('semester')->nullable();
            $table->unsignedInteger('jumlah_mahasiswa');
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedSmallInteger('semester')->nullable();
            $table->unsignedInteger('sks');
            $table->string('metode');
            $table->string('jenis_tempat');
            $table->timestamps();
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_mk', 'id_dosen']);
        });
    }

    private function workbook(
        string $rombelProdi = 'Prodi Uji',
        array $lecturers = ['Dosen Uji', '', '', ''],
        int $sks = 2,
        string $roomName = 'Ruang Uji',
        string $roomCapacity = '30',
        string $roomType = 'Teori',
        int $students = 20,
        string $roomNote = ''
    ): string
    {
        $path = tempnam(sys_get_temp_dir(), 'master-import-');
        $sheets = [
            'Prodi' => [
                ['nama_prodi', 'jenjang'],
                ['Prodi Uji', 'D3'],
            ],
            'Dosen' => [
                ['nama_dosen'],
                ['Dosen Uji'],
            ],
            'Ruangan' => [
                ['nama_ruangan', 'kapasitas', 'jenis', 'catatan'],
                [$roomName, $roomCapacity, $roomType, $roomNote],
            ],
            'Rombel' => [
                ['nama_rombel', 'nama_prodi', 'semester', 'jumlah_mahasiswa'],
                ['Kelas Uji', $rombelProdi, '1', (string) $students],
            ],
            'Mata Kuliah' => [
                ['nama_mk', 'nama_prodi', 'semester', 'sks', 'metode(Praktik atau Teori)', 'jenis_tempat(Kelas, Lab, atau Daring)', 'dosen_1', 'dosen_2', 'dosen_3', 'dosen_4'],
                ['Mata Kuliah Uji', 'Prodi Uji', '1', (string) $sks, 'Teori/Praktik', 'Kelas', ...$lecturers],
            ],
        ];

        $writer = new Writer();
        $writer->openToFile($path);
        foreach ($sheets as $name => $rows) {
            $sheet = $name === 'Prodi' ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($name);
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();

        return $path;
    }
}
