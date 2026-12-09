<?php
namespace Tests\Unit;

use App\Http\Controllers\ScheduleController;
use PHPUnit\Framework\TestCase;

class ScheduleSlotLogicTest extends TestCase
{
    protected function invokeProtectedMethod(ScheduleController $controller, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod(ScheduleController::class, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($controller, $args);
    }

    public function test_slot_sequence_matches_canonical_schedule_pattern(): void
    {
        $controller = new ScheduleController();

        $this->assertSame(['08:00', '09:55', '13:00', '14:55'], $this->invokeProtectedMethod($controller, 'slotMulaiStandar'));
        $this->assertSame('09:55', $this->invokeProtectedMethod($controller, 'slotBerikutnya', ['08:00']));
        $this->assertSame('13:00', $this->invokeProtectedMethod($controller, 'slotBerikutnya', ['09:55']));
        $this->assertSame('14:55', $this->invokeProtectedMethod($controller, 'slotBerikutnya', ['13:00']));
        $this->assertSame('', $this->invokeProtectedMethod($controller, 'slotBerikutnya', ['14:55']));
    }

    public function test_three_and_four_sks_courses_use_two_adjacent_sessions(): void
    {
        $controller = new ScheduleController();

        foreach ([3, 4] as $sks) {
            $this->assertSame(['08:00', '09:55'], $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [$sks, '08:00']));
            $this->assertSame(['09:55', '13:00'], $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [$sks, '09:55']));
            $this->assertSame(['13:00', '14:55'], $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [$sks, '13:00']));
            $this->assertSame([], $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [$sks, '14:55']));
        }
    }

    public function test_five_and_six_sks_courses_use_three_room_sessions(): void
    {
        $controller = new ScheduleController();

        $threeSessions = ['09:55', '13:00', '14:55'];
        foreach ([5, 6, 7, 9] as $sks) {
            $this->assertSame($threeSessions, $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [$sks, '09:55']));
        }
        $this->assertSame(['08:00', '09:55', '13:00'], $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [6, '08:00']));
        $this->assertSame([], $this->invokeProtectedMethod($controller, 'paketSlotsUntukMataKuliah', [5, '13:00']));
    }

    public function test_auto_schedule_prefers_less_loaded_times_across_the_allowed_day(): void
    {
        $controller = new ScheduleController();
        $band = $this->invokeProtectedMethod($controller, 'autoTimeBand', ['08:00']);
        $morningLoad = [$band => 2];

        $this->assertSame(2, $this->invokeProtectedMethod($controller, 'autoTimeBand', ['13:00']));
        $this->assertLessThan(
            $this->invokeProtectedMethod($controller, 'autoTimeLoad', [$morningLoad, ['08:00']]),
            $this->invokeProtectedMethod($controller, 'autoTimeLoad', [$morningLoad, ['13:00']])
        );
        $this->assertLessThan(
            $this->invokeProtectedMethod($controller, 'autoTimeLoad', [[], ['08:00', '09:55']]),
            $this->invokeProtectedMethod($controller, 'autoTimeLoad', [[], ['09:55', '13:00']])
        );
    }

    public function test_rombel_options_follow_the_active_semester_parity(): void
    {
        $controller = new ScheduleController();
        $rombels = collect([
            (object) ['id_rombel' => 1, 'semester' => 1],
            (object) ['id_rombel' => 2, 'semester' => 2],
            (object) ['id_rombel' => 3, 'semester' => 3],
            (object) ['id_rombel' => 4, 'semester' => 4],
        ]);

        $oddRombels = $this->invokeProtectedMethod($controller, 'rombelSemesterAktif', [
            $rombels,
            'Semester Ganjil',
        ]);
        $evenRombels = $this->invokeProtectedMethod($controller, 'rombelSemesterAktif', [
            $rombels,
            'Semester Genap',
        ]);

        $this->assertSame([1, 3], $oddRombels->pluck('id_rombel')->all());
        $this->assertSame([2, 4], $evenRombels->pluck('id_rombel')->all());
    }

    public function test_four_sks_slot_group_must_be_adjacent_and_same_day(): void
    {
        $controller = new ScheduleController();

        $this->assertTrue($this->invokeProtectedMethod($controller, 'paketJadwal4SksValid', [['08:00', '09:55']]));
        $this->assertTrue($this->invokeProtectedMethod($controller, 'paketJadwal4SksValid', [['09:55', '13:00']]));
        $this->assertTrue($this->invokeProtectedMethod($controller, 'paketJadwal4SksValid', [['13:00', '14:55']]));
        $this->assertTrue($this->invokeProtectedMethod($controller, 'paketJadwalValid', [['08:00', '09:55', '13:00'], 3]));
        $this->assertFalse($this->invokeProtectedMethod($controller, 'paketJadwal4SksValid', [['08:00', '13:00']]));
        $this->assertFalse($this->invokeProtectedMethod($controller, 'paketJadwal4SksValid', [['08:00', '09:55', '13:00']]));
    }
}
