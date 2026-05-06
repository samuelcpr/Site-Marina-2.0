<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectImagesController extends Controller
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico', 'svg'];
    private const WEBP_QUALITY = 78;
    private const MAX_WIDTH = 1920;
    private const MAX_HEIGHT = 1920;

    public function index(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        $sourceFilter = trim((string) $request->get('source', ''));
        $page = max(1, (int) $request->get('page', 1));
        $perPage = max(1, min(100, (int) $request->get('per_page', 24)));

        $items = array_merge(
            $this->listStorageUploads(),
            $this->listPublicUploads(),
            $this->listDatabaseImages()
        );

        if ($sourceFilter !== '' && in_array($sourceFilter, ['storage', 'public', 'database'], true)) {
            $items = array_values(array_filter($items, static fn(array $item): bool => $item['source'] === $sourceFilter));
        }

        if ($search !== '') {
            $needle = mb_strtolower($search, 'UTF-8');
            $items = array_values(array_filter($items, static function (array $item) use ($needle): bool {
                $haystack = mb_strtolower(($item['name'] ?? '') . ' ' . ($item['relative_path'] ?? ''), 'UTF-8');
                return str_contains($haystack, $needle);
            }));
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });

        $total = count($items);
        $offset = ($page - 1) * $perPage;
        $paged = array_slice($items, $offset, $perPage);

        return response()->json([
            'success' => true,
            'items' => array_values($paged),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,gif,ico,svg', 'max:10240'],
            'folder' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'in:storage,public'],
        ]);

        $file = $request->file('file');
        $source = (string) $request->input('source', 'storage');
        $folder = $this->sanitizeFolder((string) $request->input('folder', 'misc'));

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin'));
        $convertToWebp = $this->shouldConvertToWebp($ext) && $this->canConvertToWebp();
        $storedExtension = $convertToWebp ? 'webp' : $ext;
        $name = 'img_' . Str::uuid()->toString() . ($storedExtension ? '.' . $storedExtension : '');

        $webpBinary = null;
        if ($convertToWebp) {
            try {
                $webpBinary = $this->convertUploadedImageToWebp($file);
            } catch (\Throwable $exception) {
                report($exception);
                $convertToWebp = false;
                $name = 'img_' . Str::uuid()->toString() . ($ext ? '.' . $ext : '');
            }
        }

        if ($source === 'public') {
            $directory = public_path('uploads/' . $folder);
            try {
                if (!is_dir($directory)) {
                    mkdir($directory, 0775, true);
                }

                $targetPath = $directory . DIRECTORY_SEPARATOR . $name;
                if ($convertToWebp && is_string($webpBinary)) {
                    if (file_put_contents($targetPath, $webpBinary) === false) {
                        throw new \RuntimeException('Falha ao escrever arquivo no diretório public/uploads');
                    }
                } else {
                    $file->move($directory, $name);
                }

                $relativePath = trim($folder . '/' . $name, '/');
                $url = '/uploads/' . $relativePath;

                return response()->json([
                    'success' => true,
                    'data' => $this->buildPublicItem($relativePath, $url),
                    'message' => 'Imagem enviada com sucesso.',
                ], 201);
            } catch (\Throwable $e) {
                // Se por algum motivo o diretório public/uploads não estiver gravável,
                // faz fallback para o disco público (storage) e retorna URL /storage/...
                report($e);

                $storageDirectory = trim('uploads/' . $folder, '/');
                Storage::disk('public')->makeDirectory($storageDirectory);
                if ($convertToWebp && is_string($webpBinary)) {
                    $storedPath = trim($storageDirectory . '/' . $name, '/');
                    Storage::disk('public')->put($storedPath, $webpBinary);
                } else {
                    $storedPath = $file->storeAs($storageDirectory, $name, 'public');
                }
                $url = '/storage/' . ltrim($storedPath, '/');

                return response()->json([
                    'success' => true,
                    'data' => $this->buildStorageItem($storedPath, $url),
                    'message' => 'Imagem enviada com sucesso (armazenada em storage).',
                ], 201);
            }
        }

        $storageDirectory = trim('uploads/' . $folder, '/');
        Storage::disk('public')->makeDirectory($storageDirectory);
        if ($convertToWebp && is_string($webpBinary)) {
            $storedPath = trim($storageDirectory . '/' . $name, '/');
            Storage::disk('public')->put($storedPath, $webpBinary);
        } else {
            $storedPath = $file->storeAs($storageDirectory, $name, 'public');
        }
        $url = '/storage/' . ltrim($storedPath, '/');

        return response()->json([
            'success' => true,
            'data' => $this->buildStorageItem($storedPath, $url),
            'message' => 'Imagem enviada com sucesso.',
        ], 201);
    }

    public function update(Request $request, string $imageId)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'folder' => ['nullable', 'string', 'max:120'],
        ]);

        $decoded = $this->decodeImageId($imageId);
        if ($decoded === null) {
            return response()->json(['success' => false, 'message' => 'Imagem invalida.'], 422);
        }

        $oldPath = $decoded['path'];
        $source = $decoded['source'];
        $oldUrl = $this->buildUrlFor($source, $oldPath);
        $name = $this->sanitizeName((string) $request->input('name'));

        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Nome da imagem invalido.'], 422);
        }

        $folder = $this->sanitizeFolder((string) $request->input('folder', dirname($oldPath) ?: 'misc'));
        if ($source === 'storage' && !str_starts_with($folder, 'uploads/')) {
            $folder = 'uploads/' . ltrim($folder, '/');
        }
        $newPath = trim($folder . '/' . $name, '/');

        if ($source === 'storage') {
            if (!Storage::disk('public')->exists($oldPath)) {
                return response()->json(['success' => false, 'message' => 'Imagem nao encontrada.'], 404);
            }

            Storage::disk('public')->makeDirectory(dirname($newPath));
            Storage::disk('public')->move($oldPath, $newPath);
        } else {
            $oldFullPath = public_path('uploads/' . ltrim($oldPath, '/'));
            if (!is_file($oldFullPath)) {
                return response()->json(['success' => false, 'message' => 'Imagem nao encontrada.'], 404);
            }

            $newFullPath = public_path('uploads/' . ltrim($newPath, '/'));
            $newDirectory = dirname($newFullPath);
            if (!is_dir($newDirectory)) {
                mkdir($newDirectory, 0775, true);
            }

            rename($oldFullPath, $newFullPath);
        }

        $newUrl = $this->buildUrlFor($source, $newPath);
        $this->replaceImageReferences($oldUrl, $newUrl);

        return response()->json([
            'success' => true,
            'data' => $source === 'storage'
                ? $this->buildStorageItem($newPath, $newUrl)
                : $this->buildPublicItem($newPath, $newUrl),
            'message' => 'Imagem atualizada com sucesso.',
        ]);
    }

    public function destroy(string $imageId)
    {
        $decoded = $this->decodeImageId($imageId);
        if ($decoded === null) {
            return response()->json(['success' => false, 'message' => 'Imagem invalida.'], 422);
        }

        if ($decoded['source'] === 'database') {
            $entity = (string) ($decoded['entity'] ?? '');
            $entityId = (string) ($decoded['entity_id'] ?? '');

            if ($entity === 'product') {
                $product = Product::query()->find((int) $entityId);
                if (!$product) {
                    return response()->json(['success' => false, 'message' => 'Referencia do produto nao encontrada.'], 404);
                }

                Product::query()->whereKey($product->id)->update(['image_url' => '']);
                $this->clearImageCaches();

                return response()->json([
                    'success' => true,
                    'message' => 'Referencia de imagem removida do produto.',
                ]);
            }

            if ($entity === 'setting') {
                $setting = Setting::query()->where('setting_key', $entityId)->first();
                if (!$setting) {
                    return response()->json(['success' => false, 'message' => 'Referencia de configuracao nao encontrada.'], 404);
                }

                Setting::query()->where('setting_key', $entityId)->update(['setting_value' => '']);
                $this->clearImageCaches();

                return response()->json([
                    'success' => true,
                    'message' => 'Referencia de imagem removida da configuracao.',
                ]);
            }

            return response()->json(['success' => false, 'message' => 'Tipo de referencia nao suportado.'], 422);
        }

        $path = $decoded['path'];
        $source = $decoded['source'];
        $url = $this->buildUrlFor($source, $path);

        $exists = false;

        if ($source === 'storage') {
            $exists = Storage::disk('public')->exists($path);
            if ($exists) {
                Storage::disk('public')->delete($path);
            }
        } else {
            $fullPath = public_path('uploads/' . ltrim($path, '/'));
            $exists = is_file($fullPath);
            if ($exists) {
                @unlink($fullPath);
            }
        }

        if (!$exists) {
            return response()->json(['success' => false, 'message' => 'Imagem nao encontrada.'], 404);
        }

        $this->replaceImageReferences($url, '');

        return response()->json([
            'success' => true,
            'message' => 'Imagem excluida com sucesso.',
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['string', 'min:8', 'max:255'],
        ]);

        $ids = array_values(array_unique(array_map(static fn($id): string => trim((string) $id), $validated['ids'])));
        $ids = array_values(array_filter($ids, static fn(string $id): bool => $id !== ''));

        if ($ids === []) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhuma imagem válida enviada para exclusão.',
            ], 422);
        }

        $deletedIds = [];
        $failed = [];

        foreach ($ids as $id) {
            $response = $this->destroy($id);
            $payload = $response->getData(true);
            $status = $response->getStatusCode();

            if ($status >= 200 && $status < 300 && !empty($payload['success'])) {
                $deletedIds[] = $id;
                continue;
            }

            $failed[] = [
                'id' => $id,
                'reason' => (string) ($payload['message'] ?? 'Falha ao excluir imagem.'),
            ];
        }

        return response()->json([
            'success' => $deletedIds !== [],
            'message' => count($deletedIds) . ' imagem(ns) excluida(s).',
            'deleted_ids' => $deletedIds,
            'deleted_count' => count($deletedIds),
            'failed' => $failed,
            'failed_count' => count($failed),
        ]);
    }

    private function listStorageUploads(): array
    {
        $files = Storage::disk('public')->allFiles('uploads');
        $items = [];

        foreach ($files as $path) {
            if (!$this->isImagePath($path)) {
                continue;
            }

            $url = '/storage/' . ltrim($path, '/');
            $items[] = $this->buildStorageItem($path, $url);
        }

        return $items;
    }

    private function listPublicUploads(): array
    {
        $base = public_path('uploads');
        if (!is_dir($base)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
        );

        $items = [];

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile()) {
                continue;
            }

            $fullPath = $fileInfo->getPathname();
            $relativePath = str_replace($base . DIRECTORY_SEPARATOR, '', $fullPath);
            $relativePath = str_replace('\\', '/', $relativePath);

            if (!$this->isImagePath($relativePath)) {
                continue;
            }

            $url = '/uploads/' . ltrim($relativePath, '/');
            $items[] = $this->buildPublicItem($relativePath, $url);
        }

        return $items;
    }

    private function buildStorageItem(string $path, string $url): array
    {
        $size = Storage::disk('public')->exists($path) ? (int) Storage::disk('public')->size($path) : 0;
        $updated = Storage::disk('public')->exists($path) ? (int) Storage::disk('public')->lastModified($path) : time();

        return [
            'id' => $this->encodeImageId('storage', $path),
            'name' => basename($path),
            'relative_path' => ltrim($path, '/'),
            'folder' => trim(dirname($path), '.'),
            'source' => 'storage',
            'url' => $url,
            'manageable' => true,
            'size' => $size,
            'updated_at' => date('c', $updated),
        ];
    }

    private function buildPublicItem(string $path, string $url): array
    {
        $fullPath = public_path('uploads/' . ltrim($path, '/'));
        $size = is_file($fullPath) ? (int) filesize($fullPath) : 0;
        $updated = is_file($fullPath) ? (int) filemtime($fullPath) : time();

        return [
            'id' => $this->encodeImageId('public', $path),
            'name' => basename($path),
            'relative_path' => ltrim($path, '/'),
            'folder' => trim(dirname($path), '.'),
            'source' => 'public',
            'url' => $url,
            'manageable' => true,
            'size' => $size,
            'updated_at' => date('c', $updated),
        ];
    }

    private function listDatabaseImages(): array
    {
        $items = [];

        Product::query()
            ->select(['id', 'name', 'image_url', 'updated_at'])
            ->whereNotNull('image_url')
            ->where('image_url', '!=', '')
            ->chunkById(200, function ($products) use (&$items): void {
                foreach ($products as $product) {
                    $url = trim((string) $product->image_url);
                    if (!$this->looksLikeImageUrl($url)) {
                        continue;
                    }

                    $path = $this->pathFromUrl($url);
                    $items[] = [
                        'id' => $this->encodeDatabaseReferenceId('product', (string) $product->id, $path),
                        'name' => basename($path) ?: ('produto-' . (int) $product->id),
                        'relative_path' => ltrim($path, '/'),
                        'folder' => trim(dirname($path), '.'),
                        'source' => 'database',
                        'url' => $url,
                        'manageable' => false,
                        'size' => 0,
                        'updated_at' => $product->updated_at ? $product->updated_at->toIso8601String() : date('c'),
                    ];
                }
            });

        Setting::query()
            ->select(['setting_key', 'setting_value'])
            ->whereNotNull('setting_value')
            ->where('setting_value', '!=', '')
            ->chunk(100, function ($settings) use (&$items): void {
                foreach ($settings as $setting) {
                    $url = trim((string) $setting->setting_value);
                    if (!$this->looksLikeImageUrl($url)) {
                        continue;
                    }

                    $path = $this->pathFromUrl($url);
                    $items[] = [
                        'id' => $this->encodeDatabaseReferenceId('setting', (string) $setting->setting_key, $path),
                        'name' => basename($path) ?: (string) $setting->setting_key,
                        'relative_path' => ltrim($path, '/'),
                        'folder' => trim(dirname($path), '.'),
                        'source' => 'database',
                        'url' => $url,
                        'manageable' => false,
                        'size' => 0,
                        'updated_at' => date('c'),
                    ];
                }
            });

        return $items;
    }

    private function looksLikeImageUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }

        $path = $this->pathFromUrl($url);
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return in_array($extension, self::ALLOWED_EXTENSIONS, true);
    }

    private function pathFromUrl(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: $url);
        return '/' . ltrim($path, '/');
    }

    private function shouldConvertToWebp(string $extension): bool
    {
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

    private function sanitizeFolder(string $folder): string
    {
        $segments = array_filter(explode('/', str_replace('\\', '/', $folder)));
        $segments = array_map(static function (string $segment): string {
            $slug = Str::slug($segment);
            return $slug !== '' ? $slug : 'misc';
        }, $segments);

        return implode('/', array_slice($segments, 0, 5)) ?: 'misc';
    }

    private function sanitizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $base = pathinfo($name, PATHINFO_FILENAME);
        $baseSlug = Str::slug($base);
        if ($baseSlug === '') {
            $baseSlug = 'imagem';
        }

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $extension = 'png';
        }

        return $baseSlug . '.' . $extension;
    }

    private function isImagePath(string $path): bool
    {
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        return in_array($extension, self::ALLOWED_EXTENSIONS, true);
    }

    private function encodeImageId(string $source, string $path): string
    {
        return rtrim(strtr(base64_encode($source . ':' . ltrim($path, '/')), '+/', '-_'), '=');
    }

    private function encodeDatabaseReferenceId(string $entity, string $entityId, string $path): string
    {
        return rtrim(strtr(base64_encode('database:' . $entity . ':' . $entityId . ':' . base64_encode($path)), '+/', '-_'), '=');
    }

    private function decodeImageId(string $encoded): ?array
    {
        $normalized = strtr($encoded, '-_', '+/');
        $padding = strlen($normalized) % 4;
        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($normalized, true);
        if (!is_string($decoded) || !str_contains($decoded, ':')) {
            return null;
        }

        if (str_starts_with($decoded, 'database:')) {
            $parts = explode(':', $decoded, 4);
            if (count($parts) !== 4) {
                return null;
            }

            [, $entity, $entityId, $encodedPath] = $parts;
            $entity = strtolower(trim($entity));
            $entityId = trim($entityId);
            $path = base64_decode($encodedPath, true);

            if (!in_array($entity, ['product', 'setting'], true) || $entityId === '' || !is_string($path)) {
                return null;
            }

            return [
                'source' => 'database',
                'entity' => $entity,
                'entity_id' => $entityId,
                'path' => '/' . ltrim($path, '/'),
            ];
        }

        [$source, $path] = explode(':', $decoded, 2);
        $source = strtolower(trim($source));
        $path = ltrim(str_replace('..', '', trim($path)), '/');

        if (!in_array($source, ['storage', 'public'], true) || $path === '' || !$this->isImagePath($path)) {
            return null;
        }

        if ($source === 'storage' && !str_starts_with($path, 'uploads/')) {
            return null;
        }

        return ['source' => $source, 'path' => $path];
    }

    private function buildUrlFor(string $source, string $path): string
    {
        return $source === 'storage'
            ? '/storage/' . ltrim($path, '/')
            : '/uploads/' . ltrim($path, '/');
    }

    private function replaceImageReferences(string $oldUrl, string $newUrl): void
    {
        $oldPath = (string) (parse_url($oldUrl, PHP_URL_PATH) ?: $oldUrl);
        $oldPath = '/' . ltrim($oldPath, '/');

        Product::query()
            ->select(['id', 'image_url'])
            ->whereNotNull('image_url')
            ->chunkById(200, function ($products) use ($oldPath, $newUrl): void {
                foreach ($products as $product) {
                    $current = trim((string) $product->image_url);
                    if ($current === '') {
                        continue;
                    }

                    $currentPath = (string) (parse_url($current, PHP_URL_PATH) ?: $current);
                    $currentPath = '/' . ltrim($currentPath, '/');

                    if ($currentPath === $oldPath) {
                        Product::query()->whereKey($product->id)->update(['image_url' => $newUrl]);
                    }
                }
            });

        Setting::query()
            ->select(['setting_key', 'setting_value'])
            ->whereNotNull('setting_value')
            ->chunk(100, function ($settings) use ($oldPath, $newUrl): void {
                foreach ($settings as $setting) {
                    $current = trim((string) $setting->setting_value);
                    if ($current === '') {
                        continue;
                    }

                    $currentPath = (string) (parse_url($current, PHP_URL_PATH) ?: $current);
                    $currentPath = '/' . ltrim($currentPath, '/');

                    if ($currentPath === $oldPath) {
                        Setting::query()
                            ->where('setting_key', $setting->setting_key)
                            ->update(['setting_value' => $newUrl]);
                    }
                }
            });

        $this->clearImageCaches();
    }

    private function clearImageCaches(): void
    {
        foreach (['public.products', 'public.products.v2', 'public.products.v3'] as $key) {
            Cache::forget($key);
        }
        foreach (['public.bootstrap', 'public.bootstrap.v2', 'public.bootstrap.v3'] as $key) {
            Cache::forget($key);
        }
        Cache::forget('public.config');
        Cache::forget('admin.settings');
    }
}
