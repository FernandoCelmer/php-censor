<?php

declare(strict_types=1);

namespace PHPCensor\Helper;

class Asset
{
    private static ?string $version = null;

    /**
     * @var array<string, string>
     */
    private static array $cache = [];

    public static function url(string $path, ?string $baseUrl = null, ?string $publicDir = null): string
    {
        $path = ltrim($path, '/');

        return ($baseUrl ?? APP_URL) . 'assets/' . $path . '?v=' . self::version($path, $publicDir ?? PUBLIC_DIR);
    }

    public static function version(string $path, string $publicDir): string
    {
        $key = $publicDir . '|' . $path;

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $version = self::releaseVersion();
        $file = $publicDir . 'assets/' . $path;

        if (!str_starts_with($path, 'vendor/') && is_file($file)) {
            $hash = md5_file($file);

            if (false !== $hash) {
                $version .= '-' . substr($hash, 0, 8);
            }
        }

        return self::$cache[$key] = rawurlencode($version);
    }

    public static function reset(): void
    {
        self::$version = null;
        self::$cache = [];
    }

    private static function releaseVersion(): string
    {
        if (null === self::$version) {
            $contents = is_file(ROOT_DIR . 'VERSION.md') ? file_get_contents(ROOT_DIR . 'VERSION.md') : false;

            self::$version = false === $contents || '' === trim($contents) ? '0' : trim($contents);
        }

        return self::$version;
    }
}
