<?php

namespace App\Support\Rbac;

/**
 * The permission slugs defined in config/rbac.php ("group.ability").
 */
final class PermissionCatalog
{
    /** @var array<string, true>|null */
    private static ?array $slugs = null;

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::map());
    }

    public static function has(string $slug): bool
    {
        return isset(self::map()[$slug]);
    }

    /**
     * @return array<string, list<string>> group => [slug, ...] in config order
     */
    public static function grouped(): array
    {
        $grouped = [];
        foreach ((array) config('rbac.permissions') as $group => $abilities) {
            foreach ($abilities as $ability) {
                $grouped[$group][] = "{$group}.{$ability}";
            }
        }

        return $grouped;
    }

    /**
     * Default grants for a role slug, expanded ("*" = every permission).
     *
     * @return list<string>
     */
    public static function defaultGrants(string $roleSlug): array
    {
        $grants = (array) config("rbac.default_grants.{$roleSlug}", []);

        return $grants === ['*'] ? self::all() : array_values(array_filter($grants, self::has(...)));
    }

    public static function flush(): void
    {
        self::$slugs = null;
    }

    /**
     * @return array<string, true>
     */
    private static function map(): array
    {
        if (self::$slugs === null) {
            self::$slugs = [];
            foreach (self::grouped() as $slugs) {
                foreach ($slugs as $slug) {
                    self::$slugs[$slug] = true;
                }
            }
        }

        return self::$slugs;
    }
}
