<?php

namespace App\Support;

class VersionedAsset
{
    public static function url(string $path): string
    {
        $normalizedPath = ltrim($path, '/');
        $publicAssetPath = public_path($normalizedPath);

        if (is_file($publicAssetPath)) {
            return asset($normalizedPath) . '?v=' . filemtime($publicAssetPath);
        }

        return asset($normalizedPath) . '?v=' . self::fallbackVersion();
    }

    private static function fallbackVersion(): string
    {
        $versionFile = base_path('version.json');

        if (is_file($versionFile)) {
            $contents = file_get_contents($versionFile);

            if ($contents !== false) {
                $decoded = json_decode($contents, true);

                if (is_array($decoded) && !empty($decoded['version'])) {
                    return (string) $decoded['version'];
                }
            }

            return (string) filemtime($versionFile);
        }

        return '1';
    }
}