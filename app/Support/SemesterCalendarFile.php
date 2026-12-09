<?php
namespace App\Support;

use RuntimeException;

class SemesterCalendarFile
{
    public function __construct(private readonly ?string $path = null)
    {
    }

    public function read(): array
    {
        $path = $this->path ?? database_path('data/semester_calendar.json');
        if (! is_file($path)) {
            return ['tanggal_mulai_ganjil' => null, 'tanggal_mulai_genap' => null];
        }

        $data  = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $dates = [];
        foreach (['tanggal_mulai_ganjil', 'tanggal_mulai_genap'] as $column) {
            $date = $data[$column] ?? null;
            if ($date !== null && (! is_string($date) || ! $this->isValidDate($date))) {
                throw new RuntimeException("Tanggal kalender {$column} di file JSON tidak valid.");
            }
            $dates[$column] = $date;
        }

        return $dates;
    }

    public function save(?string $ganjil, ?string $genap): void
    {
        foreach ([$ganjil, $genap] as $date) {
            if ($date !== null && ! $this->isValidDate($date)) {
                throw new RuntimeException('Tanggal kalender semester tidak valid.');
            }
        }

        $path = $this->path ?? database_path('data/semester_calendar.json');
        $json = json_encode([
            'tanggal_mulai_ganjil' => $ganjil,
            'tanggal_mulai_genap'  => $genap,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        $temporaryPath = tempnam(dirname($path), '.semester-calendar-');
        if ($temporaryPath === false) {
            throw new RuntimeException('File sementara kalender semester tidak dapat dibuat.');
        }

        try {
            if (file_put_contents($temporaryPath, $json) !== strlen($json)) {
                throw new RuntimeException('File kalender semester tidak dapat ditulis lengkap.');
            }
            if (! rename($temporaryPath, $path)) {
                throw new RuntimeException('File kalender semester tidak dapat diperbarui.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function isValidDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
