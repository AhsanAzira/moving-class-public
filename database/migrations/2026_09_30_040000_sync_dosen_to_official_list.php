<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private ?array $masterData = null;

    private function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name), 'UTF-8');
        $name = preg_replace('/[^\pL\pN]+/u', ' ', $name) ?? $name;
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    private function masterData(): array
    {
        if ($this->masterData !== null) {
            return $this->masterData;
        }

        $path = database_path('data/moving_class.json');
        if (! is_file($path)) {
            throw new RuntimeException('File data master tidak ditemukan.');
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $lecturers = $data['lecturers'] ?? null;
        if (! is_array($lecturers) || $lecturers === []) {
            throw new RuntimeException('Roster dosen pada data master kosong atau tidak valid.');
        }

        $data['lecturers'] = array_values(array_unique(array_filter(
            $lecturers,
            fn(mixed $name): bool => is_string($name) && trim($name) !== ''
        )));
        if (count($data['lecturers']) !== count($lecturers)) {
            throw new RuntimeException('Roster dosen harus berisi nama unik yang valid.');
        }

        return $this->masterData = $data;
    }

    private function officialNames(): array
    {
        return $this->masterData()['lecturers'];
    }

    private function normalizeCourseName(string $name): string
    {
        $name = preg_replace('/\s*\(\d+\s*SKS\)\s*$/iu', '', $name) ?? $name;
        return $this->normalize(str_replace('*', '', $name));
    }

    private function placeholderCourseNames(int $courseId): array
    {
        $course = DB::table('mata_kuliah as mk')
            ->join('prodi as p', 'p.id_prodi', '=', 'mk.id_prodi')
            ->where('mk.id_mk', $courseId)
            ->first(['mk.nama_mk', 'p.nama_prodi']);
        if (! $course) {
            return [];
        }

        $names = [];
        foreach ($this->masterData()['courses'] ?? [] as $source) {
            if ($this->normalize((string) ($source['prodi'] ?? '')) !== $this->normalize((string) $course->nama_prodi)
                || $this->normalizeCourseName((string) ($source['name'] ?? '')) !== $this->normalizeCourseName((string) $course->nama_mk)) {
                continue;
            }

            foreach ($source['lecturers'] ?? [] as $lecturer) {
                $names = array_merge($names, $this->resolveNames((string) $lecturer));
            }
        }

        return array_values(array_unique($names));
    }

    public function resolveNames(string $source): array
    {
        $normalized = $this->normalize($source);
        if ($normalized === '' || $normalized === $this->normalize('Dosen belum ditentukan')) {
            return [];
        }

        $padded = ' ' . $normalized . ' ';
        $matches = [];
        foreach ($this->officialNames() as $name) {
            $needle = $this->normalize($name);
            $position = strpos($padded, ' ' . $needle . ' ');
            if ($position !== false) {
                $matches[] = ['name' => $name, 'position' => $position, 'length' => strlen($needle)];
            }
        }

        usort($matches, fn(array $left, array $right): int => [$left['position'], -$left['length']] <=> [$right['position'], -$right['length']]);
        return array_values(array_map(fn(array $match): string => $match['name'], $matches));
    }

    public function preview(): array
    {
        $officialNames = $this->officialNames();
        $rows = DB::table('dosen')->orderBy('id_dosen')->get(['id_dosen', 'nama_dosen']);
        $fallbacks = [];
        $splitRows = [];
        $unresolved = [];
        $assigned = [];

        foreach ($rows as $row) {
            $names = $this->resolveNames((string) $row->nama_dosen);
            if (! $names) {
                $courses = DB::table('mata_kuliah_dosen as md')
                    ->join('mata_kuliah as mk', 'mk.id_mk', '=', 'md.id_mk')
                    ->join('prodi as p', 'p.id_prodi', '=', 'mk.id_prodi')
                    ->where('md.id_dosen', $row->id_dosen)
                    ->get(['mk.id_mk', 'mk.nama_mk', 'p.nama_prodi']);
                $unresolved[] = [
                    'id_dosen' => (int) $row->id_dosen,
                    'old_name' => $row->nama_dosen,
                    'courses_without_source_match' => $courses->filter(fn($course) => ! $this->placeholderCourseNames((int) $course->id_mk))
                        ->map(fn($course) => ['id_mk' => (int) $course->id_mk, 'nama_mk' => $course->nama_mk, 'nama_prodi' => $course->nama_prodi])
                        ->values()->all(),
                ];
                continue;
            }
            foreach ($names as $name) {
                $assigned[$name] = true;
            }
            if (count($names) > 1) {
                $splitRows[] = ['id_dosen' => (int) $row->id_dosen, 'old_name' => $row->nama_dosen, 'new_names' => $names];
            } elseif ($this->normalize($row->nama_dosen) !== $this->normalize($names[0])) {
                similar_text($this->normalize($row->nama_dosen), $this->normalize($names[0]), $score);
                $fallbacks[] = ['id_dosen' => (int) $row->id_dosen, 'old_name' => $row->nama_dosen, 'new_name' => $names[0], 'similarity' => round($score, 1)];
            }
        }

        return [
            'current_rows' => $rows->count(),
            'official_rows' => count($officialNames),
            'official_names_not_currently_matched' => array_values(array_diff($officialNames, array_keys($assigned))),
            'split_rows' => $splitRows,
            'fuzzy_fallbacks' => $fallbacks,
            'unresolved' => $unresolved,
            'course_links' => DB::table('mata_kuliah_dosen')->count(),
            'schedule_links' => Schema::hasTable('jadwal_dosen') ? DB::table('jadwal_dosen')->count() : null,
        ];
    }

    public function up(): void
    {
        $officialNames = $this->officialNames();
        $rows = DB::table('dosen')->orderBy('id_dosen')->get(['id_dosen', 'nama_dosen']);
        $mapping = [];
        $rowsById = [];
        $rowsByTarget = array_fill_keys($officialNames, []);

        foreach ($rows as $row) {
            $id = (int) $row->id_dosen;
            $names = $this->resolveNames((string) $row->nama_dosen);
            $mapping[$id] = $names;
            $rowsById[$id] = $row;
            foreach ($names as $name) {
                $rowsByTarget[$name][] = $id;
            }
        }

        Schema::table('jadwal', function (Blueprint $table): void {
            $table->foreignId('id_dosen')->nullable()->change();
        });

        DB::transaction(function () use ($mapping, $rowsById, $rowsByTarget, $officialNames): void {
            $officialIdByName = [];
            $usedIds = [];
            foreach ($officialNames as $name) {
                $candidates = array_values(array_filter(
                    $rowsByTarget[$name],
                    fn(int $candidate): bool => ! in_array($candidate, $usedIds, true)
                ));
                usort($candidates, function (int $left, int $right) use ($rowsById, $name): int {
                    $leftExact = $this->normalize((string) $rowsById[$left]->nama_dosen) === $this->normalize($name) ? 0 : 1;
                    $rightExact = $this->normalize((string) $rowsById[$right]->nama_dosen) === $this->normalize($name) ? 0 : 1;
                    return [$leftExact, $left] <=> [$rightExact, $right];
                });

                $id = $candidates[0] ?? null;
                if ($id === null) {
                    $id = (int) DB::table('dosen')->insertGetId([
                        'nama_dosen' => $name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ], 'id_dosen');
                }
                $usedIds[] = $id;
                $officialIdByName[$name] = $id;
                DB::table('dosen')->where('id_dosen', $id)->update([
                    'nama_dosen' => $name,
                    'updated_at' => now(),
                ]);
            }

            $coursePairs = [];
            foreach (DB::table('mata_kuliah_dosen')->get(['id_mk', 'id_dosen']) as $pair) {
                $names = $mapping[(int) $pair->id_dosen] ?? [];
                if (! $names) {
                    $names = $this->placeholderCourseNames((int) $pair->id_mk);
                }
                foreach ($names as $name) {
                    $id = $officialIdByName[$name];
                    $coursePairs[$pair->id_mk . ':' . $id] = ['id_mk' => $pair->id_mk, 'id_dosen' => $id];
                }
            }
            DB::table('mata_kuliah_dosen')->delete();
            foreach ($coursePairs as $pair) {
                DB::table('mata_kuliah_dosen')->insertOrIgnore($pair);
            }

            if (Schema::hasTable('jadwal_dosen')) {
                $schedulePairs = [];
                foreach (DB::table('jadwal_dosen as jd')->join('jadwal as j', 'j.id_jadwal', '=', 'jd.id_jadwal')
                    ->get(['jd.id_jadwal', 'jd.id_dosen', 'j.id_mk']) as $pair) {
                    $names = $mapping[(int) $pair->id_dosen] ?? [];
                    if (! $names) {
                        $names = $this->placeholderCourseNames((int) $pair->id_mk);
                    }
                    foreach ($names as $name) {
                        $id = $officialIdByName[$name];
                        $schedulePairs[$pair->id_jadwal . ':' . $id] = ['id_jadwal' => $pair->id_jadwal, 'id_dosen' => $id];
                    }
                }
                DB::table('jadwal_dosen')->delete();
                foreach ($schedulePairs as $pair) {
                    DB::table('jadwal_dosen')->insertOrIgnore($pair);
                }
            }

            foreach (DB::table('jadwal')->get(['id_jadwal', 'id_mk', 'id_dosen']) as $schedule) {
                $names = $schedule->id_dosen !== null ? ($mapping[(int) $schedule->id_dosen] ?? []) : [];
                if (! $names && $schedule->id_dosen !== null) {
                    $names = $this->placeholderCourseNames((int) $schedule->id_mk);
                }
                DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                    'id_dosen' => $names ? $officialIdByName[$names[0]] : null,
                    'updated_at' => now(),
                ]);
            }

            DB::table('dosen')->whereNotIn('id_dosen', array_values($officialIdByName))->delete();
        });
    }

    public function down(): void
    {
        // The pre-normalized lecturer names and relations are preserved in the pre-migration backup.
    }
};
