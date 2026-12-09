<?php

namespace Tests\Unit;

use Database\Seeders\MasterDataSeeder;
use PHPUnit\Framework\TestCase;

class MasterDataSeederTest extends TestCase
{
    public function test_legacy_combined_course_lecturer_is_resolved_to_official_names(): void
    {
        $officialNames = [
            'Dosen Contoh 001',
            'Dosen Contoh 002',
            'Dosen Contoh 003',
        ];

        $resolved = (new MasterDataSeeder())->resolveLecturerNames(
            'Dosen Contoh 001 Dosen Contoh 002 Dosen Contoh 003',
            $officialNames
        );

        self::assertSame($officialNames, $resolved);
    }

    public function test_missing_course_lecturer_is_not_converted_to_a_database_name(): void
    {
        $resolved = (new MasterDataSeeder())->resolveLecturerNames('Dosen belum ditentukan', [
            'Dosen Contoh 001',
        ]);

        self::assertSame([], $resolved);
    }

    public function test_all_course_lecturer_sources_resolve_to_official_names(): void
    {
        $data = json_decode(
            file_get_contents(dirname(__DIR__, 2) . '/database/data/moving_class.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $seeder = new MasterDataSeeder();

        foreach ($data['courses'] as $course) {
            foreach ($course['lecturers'] ?? [] as $sourceName) {
                if (mb_strtolower(trim((string) $sourceName), 'UTF-8') === 'dosen belum ditentukan') {
                    continue;
                }

                $resolved = $seeder->resolveLecturerNames((string) $sourceName, $data['lecturers']);
                self::assertNotEmpty($resolved, "Unresolved lecturer source: {$sourceName}");
                foreach ($resolved as $name) {
                    self::assertContains($name, $data['lecturers']);
                }
            }
        }
    }

    public function test_root_json_contains_unique_official_lecturer_names(): void
    {
        $data = json_decode(
            file_get_contents(dirname(__DIR__, 2) . '/database/data/moving_class.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertNotEmpty($data['lecturers']);
        self::assertCount(\count($data['lecturers']), \array_unique($data['lecturers']));
    }
}
