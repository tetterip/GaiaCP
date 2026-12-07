<?php

namespace App\Support;

/**
 * GaiaCP's version: the `VERSION` file at the app root, which a release tag (`v` + the same number) must match.
 * A release zip carries it; a Git checkout shows the version it is working towards.
 */
class Version
{
    /** GaiaCP's home on GitHub, linked from the admin footer's GitHub icon (people star it there, signed in). */
    public const REPOSITORY_URL = 'https://github.com/tetterip/GaiaCP';

    /** GaiaCP's website, linked from the admin footer and About GaiaCP. */
    public const WEBSITE_URL = 'https://gaiacp.digital';

    /** Where admins report a problem or ask a question: the repository's issues. */
    public const ISSUES_URL = self::REPOSITORY_URL.'/issues';

    private static ?string $current = null;

    public static function current(): string
    {
        return self::$current ??= self::read();
    }

    /**
     * How far along this version is: "alpha" or "beta" for a pre-release (`1.1.0-beta.1` in `VERSION`), null for a
     * stable one. GaiaCP is stable since 1.0.0 (every version before it was alpha, then beta from 0.7.0). A stage is
     * shown next to the version in the admin footer, the installer and `php artisan about`.
     */
    public static function stage(): ?string
    {
        return preg_match('/-(alpha|beta)\b/i', self::current(), $match) === 1 ? strtolower($match[1]) : null;
    }

    /** The stage as people read it ("Beta"), or null for a stable version. */
    public static function stageLabel(): ?string
    {
        return match (self::stage()) {
            'alpha' => __('Alpha'),
            'beta' => __('Beta'),
            default => null,
        };
    }

    /** For tests. */
    public static function forget(): void
    {
        self::$current = null;
    }

    private static function read(): string
    {
        $file = base_path('VERSION');
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $version !== '' ? $version : 'unknown';
    }
}
