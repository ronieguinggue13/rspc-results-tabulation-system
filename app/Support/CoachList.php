<?php

namespace App\Support;

class CoachList
{
    public static function parse(?string $value): array
    {
        $names = preg_split('/\s*;\s*/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $unique = [];

        foreach ($names as $name) {
            $name = trim($name);
            if ($name !== '') {
                $unique[strtolower($name)] ??= $name;
            }
        }

        return array_values($unique);
    }

    public static function format(iterable $names): string
    {
        return implode('; ', self::unique($names));
    }

    public static function rename(string $value, string $oldName, string $newName): string
    {
        $names = [];
        foreach (self::parse($value) as $name) {
            $names[] = strcasecmp($name, $oldName) === 0 ? $newName : $name;
        }

        return self::format($names);
    }

    private static function unique(iterable $names): array
    {
        $unique = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name !== '') {
                $unique[strtolower($name)] ??= $name;
            }
        }

        return array_values($unique);
    }
}
