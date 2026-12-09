<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublicRoomAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->unsignedInteger('kapasitas')->nullable();
            $table->string('jenis');
            $table->string('status');
            $table->text('catatan')->nullable();
        });

        DB::table('ruangan')->insert([
            ['id_ruangan' => 1, 'nama_ruangan' => 'Ruang Kuliah', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
            ['id_ruangan' => 2, 'nama_ruangan' => 'Lab. Diet', 'kapasitas' => 0, 'jenis' => 'Praktik', 'status' => 'Aktif'],
            ['id_ruangan' => 3, 'nama_ruangan' => 'Lab Uji', 'kapasitas' => 20, 'jenis' => 'Praktik', 'status' => 'Aktif'],
            ['id_ruangan' => 4, 'nama_ruangan' => 'Lab Nonaktif', 'kapasitas' => 20, 'jenis' => 'Praktik', 'status' => 'Nonaktif'],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ruangan');
        parent::tearDown();
    }

    public function test_public_beranda_includes_all_active_practical_rooms_for_the_practice_filter(): void
    {
        $response = app(PublicController::class)->beranda(Request::create('/', 'GET'));
        $rooms = $response->getData()['ruangan'];
        $practiceRooms = $rooms->filter(fn(object $room): bool => $room->jenis === 'Praktik');

        self::assertEqualsCanonicalizing(['Lab. Diet', 'Lab Uji'], $practiceRooms->pluck('nama_ruangan')->all());
        self::assertTrue((bool) $practiceRooms->firstWhere('nama_ruangan', 'Lab. Diet')->praktikum_only);
        self::assertFalse((bool) $practiceRooms->firstWhere('nama_ruangan', 'Lab Uji')->praktikum_only);
        self::assertFalse($rooms->contains('nama_ruangan', 'Lab Nonaktif'));
    }
}
