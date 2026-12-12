<?php

namespace App\Support;

class RoleTaskList
{
    public static function parse(?string $value): array
    {
        $roles = preg_split('/\s*,\s*/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return self::unique($roles);
    }

    public static function format(iterable $roles): string
    {
        return implode(', ', self::unique($roles));
    }

    public static function contains(?string $value, string $role): bool
    {
        foreach (self::parse($value) as $candidate) {
            if (strcasecmp($candidate, $role) === 0) {
                return true;
            }
        }

        return false;
    }

    public static function matchesAny(?string $value, array $terms): bool
    {
        foreach (self::parse($value) as $role) {
            $normalizedRole = self::normalize($role);
            foreach ($terms as $term) {
                $normalizedTerm = self::normalize($term);
                if ($normalizedTerm !== '' && str_contains($normalizedRole, $normalizedTerm)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function rename(string $value, string $oldRole, string $newRole): string
    {
        $roles = [];
        foreach (self::parse($value) as $role) {
            $roles[] = strcasecmp($role, $oldRole) === 0 ? $newRole : $role;
        }

        return self::format($roles);
    }

    private static function normalize(string $value): string
    {
        $normalized = preg_replace('/[^a-z0-9]+/i', ' ', strtolower($value));

        return trim($normalized ?? '');
    }

    private static function unique(iterable $roles): array
    {
        $unique = [];
        foreach ($roles as $role) {
            $role = trim((string) $role);
            if ($role !== '') {
                $unique[strtolower($role)] ??= $role;
            }
        }

        return array_values($unique);
    }
}
