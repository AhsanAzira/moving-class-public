<?php

use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fix:canonical-4sks {--dry-run : Tampilkan laporan sinkronisasi tanpa mengubah data} {--force : Terapkan sinkronisasi 4 SKS dari source} ', function () {
    if ($this->option('dry-run')) {
        $path = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($path)) {
            $this->error('Source jadwal tidak ditemukan.');
            return 1;
        }

        $source = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $groups = [];
        foreach ($source as $row) {
            if ((int) ($row['sks'] ?? 0) !== 4) {
                continue;
            }
            $week           = Carbon::parse($row['tanggal'])->startOfWeek(Carbon::MONDAY)->toDateString();
            $key            = $week . '|' . mb_strtolower(trim((string) $row['rombel'])) . '|' . mb_strtolower(trim((string) $row['mata_kuliah']));
            $groups[$key][] = $row;
        }

        $this->info('Source berisi ' . count($groups) . ' grup 4 SKS.');
        $this->info('Setiap grup diperlakukan sebagai satu blok per minggu + rombel + mata kuliah; tanggal dan jam mengikuti source.');
        $this->info('Gunakan --force untuk menerapkan perbaikan.');
        return 0;
    }

    if (! $this->option('force')) {
        $this->warn('Tidak ada perubahan. Gunakan --force untuk menerapkan sinkronisasi 4 SKS dari source.');
        return 0;
    }

    app(\Database\Seeders\SourceFourSksBlockSeeder::class)->run();
    $this->info('Sinkronisasi 4 SKS dari source selesai.');
    return 0;
})->purpose('Sinkronisasi blok 4 SKS berdasarkan tanggal dan jam pada source jadwal');
