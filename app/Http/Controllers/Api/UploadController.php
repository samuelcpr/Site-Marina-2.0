<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

class UploadController extends Controller
{
    private const WEBP_QUALITY = 78;
    private const MAX_WIDTH = 1920;
    private const MAX_HEIGHT = 1920;

    public function store(Request $request)
    {
        try {
            $request->validate([
                'file' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,gif,ico', 'max:10240'],
                'folder' => ['nullable', 'string', 'max:80'],
                'setting_key' => ['nullable', 'string', 'in:logo_url,banner_url,favicon_url'],
            ], [
                'file.required' => 'Arquivo nao enviado.',
                'file.mimes' => 'Formato nao permitido. Use JPG, PNG, WEBP, GIF ou ICO.',
                'file.max' => 'Imagem muito grande. Limite de 10MB.',
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->validator->errors()->first('file') ?: 'Arquivo invalido.',
            ], 422);
        }

        $file = $request->file('file');
        if (!$file->isValid()) {
            return response()->json(['success' => false, 'message' => 'Falha no upload.'], 400);
        }

        $folder = $this->sanitizeFolder((string) $request->input('folder', 'misc'));
        $settingKey = $request->input('setting_key');
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin'));
        $prefix = $settingKey ? Str::before($settingKey, '_url') : 'img';
        $convertToWebp = $this->shouldConvertToWebp($ext, $settingKey) && $this->canConvertToWebp();
        $storedExtension = $convertToWebp ? 'webp' : $ext;
        $name = $prefix . '_' . Str::uuid()->toString() . ($storedExtension ? '.' . $storedExtension : '');
        $relativeDirectory = trim('uploads/' . $folder, '/');
        // Primeiro tenta salvar no disco público configurado (storage/app/public/...)
        try {
            Storage::disk('public')->makeDirectory($relativeDirectory);

            if ($convertToWebp) {
                try {
                    $binary = $this->convertUploadedImageToWebp($file);
                    $storedPath = trim($relativeDirectory . '/' . $name, '/');
                    Storage::disk('public')->put($storedPath, $binary);
                } catch (Throwable $exception) {
                    report($exception);
                    $convertToWebp = false;
                    $name = $prefix . '_' . Str::uuid()->toString() . ($ext ? '.' . $ext : '');
                    $storedPath = $file->storeAs($relativeDirectory, $name, 'public');
                }
            } else {
                $storedPath = $file->storeAs($relativeDirectory, $name, 'public');
            }

            $url = $this->publicStorageUrl($storedPath);
        } catch (Throwable $e) {
            // Fallback: se o disco public não permitir gravação (permissões/erro),
            // grava diretamente em public/uploads so servidor e retorna /uploads/...
            report($e);

            $directory = public_path('uploads/' . $folder);
            if (!is_dir($directory)) {
                @mkdir($directory, 0775, true);
            }
            $targetPath = $directory . DIRECTORY_SEPARATOR . $name;

            if ($convertToWebp) {
                try {
                    $binary = $this->convertUploadedImageToWebp($file);
                    if (file_put_contents($targetPath, $binary) === false) {
                        throw new \RuntimeException('Falha ao escrever arquivo em public/uploads');
                    }
                } catch (Throwable $ex) {
                    report($ex);
                    // última tentativa: mover arquivo temporário
                    try {
                        $file->move($directory, $name);
                    } catch (Throwable $moveEx) {
                        report($moveEx);
                        return response()->json(['success' => false, 'message' => 'Falha ao salvar o arquivo.'], 500);
                    }
                }
            } else {
                try {
                    $file->move($directory, $name);
                } catch (Throwable $moveEx) {
                    report($moveEx);
                    return response()->json(['success' => false, 'message' => 'Falha ao salvar o arquivo.'], 500);
                }
            }

            $storedPath = trim($relativeDirectory . '/' . $name, '/');
            $url = '/uploads/' . ltrim($storedPath, '/');
        }

        try {
            if ($settingKey) {
                $previousValue = null;

                DB::transaction(function () use ($settingKey, $url, &$previousValue) {
                    $previousValue = DB::table('settings')
                        ->where('setting_key', $settingKey)
                        ->value('setting_value');

                    DB::table('settings')->updateOrInsert(
                        ['setting_key' => $settingKey],
                        ['setting_value' => $url]
                    );

                    if ($settingKey === 'logo_url') {
                        $faviconValue = DB::table('settings')
                            ->where('setting_key', 'favicon_url')
                            ->value('setting_value');

                        if (trim((string) $faviconValue) === '') {
                            DB::table('settings')->updateOrInsert(
                                ['setting_key' => 'favicon_url'],
                                ['setting_value' => $url]
                            );
                        }
                    }
                });

                $this->deleteManagedUpload($previousValue);
                $this->clearPublicCatalogCache();
            }
        } catch (Throwable $exception) {
            if (Storage::disk('public')->exists($storedPath)) {
                Storage::disk('public')->delete($storedPath);
            }

            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Falha ao persistir upload.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'url' => $url,
            'path' => $storedPath,
            'setting_key' => $settingKey,
        ]);
    }

    private function clearPublicCatalogCache(): void
    {
        Cache::forget('admin.settings');
        Cache::forget('public.config');
        foreach (['public.bootstrap', 'public.bootstrap.v2', 'public.bootstrap.v3'] as $key) {
            Cache::forget($key);
        }
    }

    private function sanitizeFolder(string $folder): string
    {
        $segments = array_filter(explode('/', str_replace('\\', '/', $folder)));
        $segments = array_map(static function (string $segment): string {
            $slug = Str::slug($segment);

            return $slug !== '' ? $slug : 'misc';
        }, $segments);

        return implode('/', array_slice($segments, 0, 3)) ?: 'misc';
    }

    private function deleteManagedUpload($value): void
    {
        $relativePath = $this->extractPublicDiskPath((string) $value);
        if (!$relativePath) {
            return;
        }

        if (Storage::disk('public')->exists($relativePath)) {
            Storage::disk('public')->delete($relativePath);
        }
    }

    private function extractPublicDiskPath(string $value): ?string
    {
        $path = (string) (parse_url($value, PHP_URL_PATH) ?: $value);
        $path = '/' . ltrim($path, '/');

        if (!str_starts_with($path, '/storage/uploads/')) {
            return null;
        }

        return ltrim(substr($path, strlen('/storage/')), '/');
    }

    private function publicStorageUrl(string $path): string
    {
        return '/storage/' . ltrim($path, '/');
    }

    private function shouldConvertToWebp(string $extension, ?string $settingKey): bool
    {
        if ($settingKey === 'favicon_url') {
            return false;
        }

        return in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    private function canConvertToWebp(): bool
    {
        return extension_loaded('gd')
            && function_exists('imagecreatefromstring')
            && function_exists('imagewebp');
    }

    private function convertUploadedImageToWebp(UploadedFile $file): string
    {
        $binary = file_get_contents((string) $file->getRealPath());
        if ($binary === false || $binary === '') {
            throw new \RuntimeException('Arquivo inválido para conversão.');
        }

        $source = imagecreatefromstring($binary);
        if ($source === false) {
            throw new \RuntimeException('Formato não suportado para conversão WebP.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $target = $source;

        if ($width > self::MAX_WIDTH || $height > self::MAX_HEIGHT) {
            $ratio = min(self::MAX_WIDTH / $width, self::MAX_HEIGHT / $height);
            $newWidth = max(1, (int) floor($width * $ratio));
            $newHeight = max(1, (int) floor($height * $ratio));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($resized === false) {
                imagedestroy($source);
                throw new \RuntimeException('Falha ao redimensionar imagem.');
            }

            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);

            imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            $target = $resized;
        }

        ob_start();
        $result = imagewebp($target, null, self::WEBP_QUALITY);
        $webpBinary = ob_get_clean();

        if ($target !== $source) {
            imagedestroy($target);
        }
        imagedestroy($source);

        if ($result !== true || !is_string($webpBinary) || $webpBinary === '') {
            throw new \RuntimeException('Falha ao converter imagem para WebP.');
        }

        return $webpBinary;
    }
}
