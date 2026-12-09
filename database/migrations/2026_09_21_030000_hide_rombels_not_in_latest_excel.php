<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    public function up(): void
    {
        if (! Schema::hasTable('rombel')) {
            return;
        }

        $path = database_path('data/corrected_moving_class_schedule_2026_2027.json');
        if (! is_file($path)) {
            throw new RuntimeException('File sumber jadwal JSON tidak ditemukan.');
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $sourceRombels = $data['rombel_names'] ?? null;
        if (! is_array($sourceRombels) || $sourceRombels === []) {
            throw new RuntimeException('Daftar rombel pada sumber jadwal JSON tidak valid.');
        }

        $sourceRombelKeys = [];
        foreach ($sourceRombels as $name) {
            if (! is_string($name) || trim($name) === '') {
                throw new RuntimeException('Nama rombel pada sumber jadwal JSON tidak valid.');
            }
            $sourceRombelKeys[$this->normalize($name)] = true;
        }

        $hiddenIds = [];
        foreach (DB::table('rombel')->get(['id_rombel', 'nama_kelas']) as $rombel) {
            if (! isset($sourceRombelKeys[$this->normalize((string) $rombel->nama_kelas)])) {
                $hiddenIds[] = (int) $rombel->id_rombel;
            }
        }

        if ($hiddenIds) {
            DB::table('rombel')->whereIn('id_rombel', $hiddenIds)->update([
                'aktif'      => false,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Visibility is intentionally not restored automatically.
    }
};
