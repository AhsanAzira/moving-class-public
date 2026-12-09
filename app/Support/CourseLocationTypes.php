<?php
namespace App\Support;

use InvalidArgumentException;

class CourseLocationTypes
{
    public const OPTIONS = ['Kelas', 'Lab', 'Daring'];

    public static function normalize(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = [$value];
            }
        }

        if (! is_array($value)) {
            $value = [$value];
        }

        $normalized = [];
        foreach ($value as $item) {
            $label        = mb_strtolower(trim((string) $item), 'UTF-8');
            $normalized[] = match ($label) {
                'kelas'  => 'Kelas',
                'daring' => 'Daring',
                'lab'    => 'Lab',
                default  => 'Lab',
            };
        }

        return array_values(array_intersect(self::OPTIONS, array_unique($normalized ?: ['Lab'])));
    }

    public static function single(mixed $value): string
    {
        return self::normalize($value)[0];
    }

    public static function parseSingleInput(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        foreach (self::OPTIONS as $option) {
            if (mb_strtolower($option, 'UTF-8') === $value) {
                return $option;
            }
        }

        throw new InvalidArgumentException('Jenis tempat hanya boleh Kelas, Lab, atau Daring.');
    }

    public static function parseInput(string $value): array
    {
        $values = array_values(array_unique(array_map('trim', explode(',', $value))));
        if (! $values || array_diff($values, self::OPTIONS)) {
            throw new InvalidArgumentException('Jenis tempat hanya boleh Kelas, Lab, atau Daring.');
        }

        return array_values(array_intersect(self::OPTIONS, $values));
    }

    public static function encode(array $values): string
    {
        return json_encode(array_values(array_intersect(self::OPTIONS, array_unique($values))), JSON_THROW_ON_ERROR);
    }
}
