<?php
namespace App\Support;

use InvalidArgumentException;

class CourseTeachingMethods
{
    public const OPTIONS = ['Teori', 'Praktik'];

    public static function normalize(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value   = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [$value];
        }

        $normalized = [];
        foreach (is_array($value) ? $value : [$value] as $item) {
            $label = mb_strtolower(trim((string) $item), 'UTF-8');
            if (str_contains($label, 'teori') || str_contains($label, 'kuliah')) {
                $normalized[] = 'Teori';
            }
            if (preg_match('/praktik|praktikum|praktek/u', $label)) {
                $normalized[] = 'Praktik';
            }
        }

        $normalized = array_values(array_intersect(self::OPTIONS, array_unique($normalized)));
        return $normalized ?: ['Teori'];
    }

    public static function parseInput(string $value): array
    {
        if (! preg_match('/teori|kuliah|praktik|praktikum|praktek/iu', $value)) {
            throw new InvalidArgumentException('Metode hanya boleh Teori, Praktik, atau keduanya.');
        }

        return self::normalize($value);
    }

    public static function encode(array $values): string
    {
        return json_encode(array_values(array_intersect(self::OPTIONS, array_unique($values))), JSON_THROW_ON_ERROR);
    }
}
