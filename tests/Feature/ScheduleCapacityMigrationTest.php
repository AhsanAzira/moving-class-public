<?php

namespace Tests\Feature;

use Database\Seeders\RepairScheduleCapacitySeeder;
use Database\Seeders\ValidateScheduleCapacitySeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ScheduleCapacityMigrationTest extends TestCase
{
    private string $temporaryStoragePath;
    private string $originalStoragePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStoragePath = app()->storagePath();
        $this->temporaryStoragePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('schedule-capacity-', true);
        mkdir($this->temporaryStoragePath . DIRECTORY_SEPARATOR . 'app', 0777, true);
        app()->useStoragePath($this->temporaryStoragePath);

        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->unsignedInteger('kapasitas');
            $table->string('status');
            $table->text('catatan')->nullable();
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->string('nama_kelas');
            $table->unsignedInteger('jumlah_mahasiswa');
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk');
            $table->unsignedInteger('sks');
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_rombel');
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->unsignedBigInteger('id_ruangan');
            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->string('hari')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('mata_kuliah');
        Schema::dropIfExists('rombel');
        Schema::dropIfExists('ruangan');

        app()->useStoragePath($this->originalStoragePath);
        $report = $this->temporaryStoragePath . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'seed-capacity-repair-report.json';
        if (is_file($report)) {
            unlink($report);
        }
        rmdir($this->temporaryStoragePath . DIRECTORY_SEPARATOR . 'app');
        rmdir($this->temporaryStoragePath);

        parent::tearDown();
    }

    public function test_capacity_migration_moves_oversized_class_to_a_room_that_fits(): void
    {
        $this->insertScheduleFixture(includeSuitableRoom: true);

        $this->runCapacityMigration();

        self::assertSame(2, (int) DB::table('jadwal')->value('id_ruangan'));
        self::assertSame(0, DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->whereColumn('ruangan.kapasitas', '<', 'rombel.jumlah_mahasiswa')
            ->count());
    }

    public function test_capacity_migration_fails_with_details_when_no_room_can_fit(): void
    {
        $this->insertScheduleFixture(includeSuitableRoom: false);

        try {
            $this->runCapacityMigration();
            self::fail('Expected the capacity migration to reject unresolved oversized schedules.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('1 jadwal masih melebihi kapasitas', $exception->getMessage());
            self::assertStringContainsString('STr TLM SEM.1 A', $exception->getMessage());
            self::assertStringContainsString('kapasitas 42', $exception->getMessage());
        }
    }

    public function test_final_seed_validation_repairs_a_schedule_reintroduced_after_migrations(): void
    {
        $this->insertScheduleFixture(includeSuitableRoom: true);
        $this->runCapacityMigration();

        DB::table('jadwal')->update(['id_ruangan' => 1]);

        app(RepairScheduleCapacitySeeder::class)->run();
        app(ValidateScheduleCapacitySeeder::class)->run();

        self::assertSame(2, (int) DB::table('jadwal')->value('id_ruangan'));
    }

    private function insertScheduleFixture(bool $includeSuitableRoom): void
    {
        DB::table('ruangan')->insert([
            ['id_ruangan' => 1, 'nama_ruangan' => 'D1.11', 'kapasitas' => 42, 'status' => 'Aktif'],
        ]);
        if ($includeSuitableRoom) {
            DB::table('ruangan')->insert([
                'id_ruangan' => 2,
                'nama_ruangan' => 'Aula 1',
                'kapasitas' => 100,
                'status' => 'Aktif',
            ]);
        }

        DB::table('rombel')->insert([
            'id_rombel' => 1,
            'nama_kelas' => 'STr TLM SEM.1 A',
            'jumlah_mahasiswa' => 63,
        ]);
        DB::table('mata_kuliah')->insert([
            'id_mk' => 1,
            'nama_mk' => 'K3 dan Patient Safety',
            'sks' => 2,
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'id_dosen' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-09-15',
            'hari' => 'Selasa',
            'jam_mulai' => '14:55',
            'jam_selesai' => '16:35',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function runCapacityMigration(): void
    {
        $migration = require database_path('migrations/2026_10_15_000100_repair_and_validate_schedule_capacity.php');
        $migration->up();
    }
}
