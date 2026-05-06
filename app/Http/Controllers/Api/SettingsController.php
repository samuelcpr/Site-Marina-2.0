<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    private const SETTINGS_CACHE_KEY = 'admin.settings';
    private const SETTINGS_CACHE_TTL_SECONDS = 1800;

    public function index()
    {
        $data = Cache::remember(self::SETTINGS_CACHE_KEY, self::SETTINGS_CACHE_TTL_SECONDS, function () {
            $rows = DB::table('settings')->get();
            $data = [];
            foreach ($rows as $row) {
                $data[$row->setting_key] = $row->setting_value;
            }

            return $data;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function update(Request $request)
    {
        $body = $request->all();
        $updatedKeys = [];

        foreach ($body as $key => $value) {
            $normalizedValue = $this->normalizeSettingValue((string) $key, $value);

            DB::table('settings')->updateOrInsert(
                ['setting_key' => (string)$key],
                ['setting_value' => $normalizedValue]
            );

            $updatedKeys[] = (string) $key;
        }

        if (array_key_exists('logo_url', $body) && !array_key_exists('favicon_url', $body)) {
            $logoValue = trim((string) ($body['logo_url'] ?? ''));
            $faviconValue = trim((string) DB::table('settings')->where('setting_key', 'favicon_url')->value('setting_value'));

            if ($logoValue !== '' && $faviconValue === '') {
                DB::table('settings')->updateOrInsert(
                    ['setting_key' => 'favicon_url'],
                    ['setting_value' => $this->normalizeSettingValue('favicon_url', $logoValue)]
                );
                $updatedKeys[] = 'favicon_url';
            }
        }

        if ($updatedKeys !== []) {
            $this->clearPublicConfigCache();
        }

        return response()->json(['success' => true]);
    }

    private function clearPublicConfigCache(): void
    {
        Cache::forget(self::SETTINGS_CACHE_KEY);
        Cache::forget('public.config');
        foreach (['public.bootstrap', 'public.bootstrap.v2', 'public.bootstrap.v3'] as $key) {
            Cache::forget($key);
        }
    }

    private function normalizeSettingValue(string $key, $value): string
    {
        $stringValue = is_scalar($value) || $value === null
            ? trim((string) $value)
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!in_array($key, ['logo_url', 'banner_url', 'favicon_url'], true)) {
            return $stringValue;
        }

        return $this->migrateLegacyUploadPath($stringValue);
    }

    private function migrateLegacyUploadPath(string $value): string
    {
        $path = (string) (parse_url($value, PHP_URL_PATH) ?: $value);
        $path = '/' . ltrim($path, '/');

        if (!str_starts_with($path, '/uploads/')) {
            return $value;
        }

        $sourcePath = public_path(ltrim($path, '/'));
        if (!is_file($sourcePath)) {
            return $value;
        }

        Storage::disk('public')->makeDirectory('uploads/legacy');

        $filename = basename($sourcePath);
        $targetPath = 'uploads/legacy/' . $filename;

        if (!Storage::disk('public')->exists($targetPath)) {
            Storage::disk('public')->put($targetPath, file_get_contents($sourcePath));
        }

        return $this->publicStorageUrl($targetPath);
    }

    private function publicStorageUrl(string $path): string
    {
        return '/storage/' . ltrim($path, '/');
    }
}
