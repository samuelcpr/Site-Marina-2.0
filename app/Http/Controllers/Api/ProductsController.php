<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ProductsController extends Controller
{
    private const ADMIN_PRODUCTS_CACHE_TTL_SECONDS = 60;
    private const ADMIN_PRODUCTS_CACHE_VERSION_KEY = 'admin.products.cache.version';

    public function index(Request $request)
    {
        $cacheVersion = (int) Cache::get(self::ADMIN_PRODUCTS_CACHE_VERSION_KEY, 1);
        $cacheKey = 'admin.products.' . $cacheVersion . '.' . md5(json_encode($request->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return Cache::remember($cacheKey, self::ADMIN_PRODUCTS_CACHE_TTL_SECONDS, function () use ($request) {
            $query = Product::with('category');

            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                        ->orWhere('sku', 'like', '%' . $search . '%')
                        ->orWhere('ingredients', 'like', '%' . $search . '%');
                });
            }

            if ($request->has('category_id') && $request->category_id) {
                $query->where('category_id', $request->category_id);
            }

            if ($request->has('active')) {
                $query->where('active', $request->active);
            }

            $sortBy = (string) $request->get('sort_by', 'id');
            $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $allowedSortFields = ['id', 'name', 'price', 'stock', 'created_at'];
            if (!in_array($sortBy, $allowedSortFields, true)) {
                $sortBy = 'id';
            }

            // Otimizar query com select específico
            $availableColumns = $this->availableProductColumns();
            $query->select($availableColumns);

            if (!in_array($sortBy, $availableColumns, true)) {
                $sortBy = in_array('id', $availableColumns, true) ? 'id' : $availableColumns[0];
            }

            $query->orderBy($sortBy, $sortDir);

            $perPage = $request->get('per_page', 10);
            $products = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'items' => $products->items(),
                'meta' => [
                    'page' => $products->currentPage(),
                    'per_page' => $products->perPage(),
                    'total' => $products->total(),
                    'last_page' => $products->lastPage(),
                ],
            ]);
        });
    }

    public function show($id)
    {
        $product = Product::with('category', 'variations')->find($id);

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Produto não encontrado'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    public function store(Request $request)
    {
        $product = Product::create($this->normalizeProductPayload(
            $this->validateProductPayload($request)
        ));

        $this->clearProductCache();

        return response()->json([
            'success' => true,
            'data' => $product->load('category'),
            'message' => 'Produto criado com sucesso.',
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Produto não encontrado'], 404);
        }

        $previousImageUrl = (string) $product->image_url;
        $payload = $this->normalizeProductPayload(
            $this->validateProductPayload($request)
        );

        $product->update($payload);
        $this->deleteManagedProductImageIfReplaced($previousImageUrl, (string) ($payload['image_url'] ?? ''));

        $this->clearProductCache();

        return response()->json([
            'success' => true,
            'data' => $product->load('category'),
            'message' => 'Produto atualizado com sucesso.',
        ]);
    }

    public function destroy($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Produto não encontrado'], 404);
        }

        $this->deleteManagedProductImage((string) $product->image_url);
        $product->delete();
        $this->clearProductCache();

        return response()->json([
            'success' => true,
            'message' => 'Produto excluído com sucesso.',
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $productsToDelete = Product::query()
            ->whereIn('id', $ids)
            ->get(['id', 'image_url']);
        $deletedIds = $productsToDelete->pluck('id')->map(fn($id) => (int) $id)->all();

        if (count($deletedIds) === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhum produto encontrado para exclusão.',
            ], 404);
        }

        $productsToDelete->each(function (Product $product) {
            $this->deleteManagedProductImage((string) $product->image_url);
        });
        Product::query()->whereIn('id', $deletedIds)->delete();
        $this->clearProductCache();

        return response()->json([
            'success' => true,
            'message' => count($deletedIds) . ' produto(s) excluído(s) com sucesso.',
            'deleted_ids' => $deletedIds,
            'deleted_count' => count($deletedIds),
        ]);
    }

    public function duplicate($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Produto não encontrado'], 404);
        }

        $newProduct = $product->replicate();
        $newProduct->name = $product->name . ' (Cópia)';
        $newProduct->save();
        $this->clearProductCache();

        return response()->json([
            'success' => true,
            'data' => $newProduct->load('category'),
            'message' => 'Produto duplicado com sucesso.',
        ]);
    }

    public function priceBulk(Request $request)
    {
        $request->validate([
            'type' => 'required|in:percent,percentage,fixed',
            'value' => 'required|numeric|min:0',
            'category_id' => 'nullable|exists:categories,id',
        ]);

        $query = Product::query();

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        $products = $query->get();

        foreach ($products as $product) {
            $newPrice = in_array($request->type, ['percent', 'percentage'], true)
                ? $product->price * (1 + $request->value / 100)
                : $product->price + $request->value;

            Product::query()->whereKey($product->id)->update([
                'price' => $newPrice,
            ]);
        }

        $this->clearProductCache();

        return response()->json([
            'success' => true,
            'message' => count($products) . ' produtos atualizados com sucesso.',
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:5120', // 5MB max
        ]);

        $file = $request->file('file');
        $extension = $file->getClientOriginalExtension();

        $data = [];
        $errors = [];
        $imported = 0;

        if ($extension === 'csv' || $extension === 'txt') {
            // Process CSV
            $csvData = array_map('str_getcsv', file($file->getRealPath()));
            $headers = array_map('trim', $csvData[0] ?? []);

            // Remove header row
            array_shift($csvData);

            foreach ($csvData as $rowIndex => $row) {
                $rowData = array_combine($headers, $row);
                if ($rowData) {
                    $result = $this->processProductRow($rowData, $rowIndex + 2);
                    if ($result['success']) {
                        $imported++;
                    } else {
                        $errors[] = $result['error'];
                    }
                }
            }
        } elseif (in_array($extension, ['xlsx', 'xls'])) {
            // Process Excel (simplified - would need PhpSpreadsheet package)
            $errors[] = 'Arquivos Excel ainda não suportados. Use CSV por enquanto.';
        }

        if ($imported > 0) {
            $this->clearProductCache();
        }

        return response()->json([
            'success' => count($errors) === 0,
            'imported' => $imported,
            'errors' => $errors,
            'message' => $imported . ' produtos importados com sucesso.' . (count($errors) > 0 ? ' ' . count($errors) . ' erros encontrados.' : ''),
        ]);
    }

    private function processProductRow($row, $rowNumber)
    {
        try {
            // Validate required fields
            if (empty(trim($row['name'] ?? ''))) {
                return ['success' => false, 'error' => "Linha {$rowNumber}: Nome do produto é obrigatório"];
            }

            if (!isset($row['price']) || !is_numeric($row['price'])) {
                return ['success' => false, 'error' => "Linha {$rowNumber}: Preço deve ser um número válido"];
            }

            // Find category by name if provided
            $categoryId = null;
            if (!empty(trim($row['category_name'] ?? ''))) {
                $category = \App\Models\Category::where('name', trim($row['category_name']))->first();
                if ($category) {
                    $categoryId = $category->id;
                }
            }

            // Create product
            Log::info('Criando produto: ' . trim($row['name']));
            $product = Product::create([
                'name' => trim($row['name']),
                'description' => trim($row['description'] ?? ''),
                'ingredients' => trim($row['ingredients'] ?? ''),
                'price' => (float) $row['price'],
                'sku' => trim($row['sku'] ?? ''),
                'image_url' => $this->normalizeImageUrl(trim($row['image_url'] ?? '')),
                'category_id' => $categoryId,
                'stock' => (int) ($row['stock'] ?? 0),
                'active' => isset($row['active']) ? (bool) $row['active'] : true,
            ]);
            Log::info('Produto criado com ID: ' . $product->id);

            return ['success' => true, 'product' => $product];
        } catch (\Exception $e) {
            Log::error("Erro ao importar produto linha {$rowNumber}: " . $e->getMessage());
            return ['success' => false, 'error' => "Linha {$rowNumber}: " . $e->getMessage()];
        }
    }

    public function downloadTemplate()
    {
        $headers = [
            'name' => 'Nome do produto (obrigatório)',
            'description' => 'Descrição',
            'ingredients' => 'Ingredientes',
            'price' => 'Preço (obrigatório, use ponto como decimal)',
            'sku' => 'Código SKU',
            'image_url' => 'URL da imagem',
            'category_name' => 'Nome da categoria',
            'stock' => 'Estoque (padrão: 0)',
            'active' => 'Ativo (1=sim, 0=não, padrão: 1)',
        ];

        $sampleData = [
            ['name' => 'Pizza Margherita', 'description' => 'Pizza clássica com molho de tomate, mussarela e manjericão', 'ingredients' => 'Massa, molho de tomate, mussarela, manjericão', 'price' => '35.90', 'sku' => 'PIZZA-MARG', 'image_url' => 'https://exemplo.com/pizza.jpg', 'category_name' => 'Pizzas', 'stock' => '10', 'active' => '1'],
            ['name' => 'Refrigerante Coca-Cola', 'description' => 'Refrigerante gelado', 'ingredients' => '', 'price' => '5.50', 'sku' => 'REFRIG-COLA', 'image_url' => '', 'category_name' => 'Bebidas', 'stock' => '50', 'active' => '1'],
        ];

        $csvContent = implode(',', array_keys($headers)) . "\n";

        foreach ($sampleData as $row) {
            $csvContent .= implode(',', array_map(function ($value) {
                return '"' . str_replace('"', '""', $value) . '"';
            }, $row)) . "\n";
        }

        return response($csvContent)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="produtos_template.csv"');
    }

    private function availableProductColumns(): array
    {
        $preferredColumns = [
            'id',
            'name',
            'sku',
            'price',
            'stock',
            'image_url',
            'category_id',
            'active',
            'ingredients',
            'description',
            'created_at',
            'updated_at',
        ];

        $availableColumns = Schema::getColumnListing((new Product())->getTable());

        return array_values(array_intersect($preferredColumns, $availableColumns));
    }

    private function validateProductPayload(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'ingredients' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'nullable|integer|min:0',
            'image_url' => 'nullable|string|max:500',
            'category_id' => 'nullable|exists:categories,id',
            'description' => 'nullable|string',
            'sku' => 'nullable|string|max:80',
            'active' => 'nullable|boolean',
        ]);
    }

    private function normalizeProductPayload(array $payload): array
    {
        $payload['image_url'] = $this->normalizeImageUrl((string) ($payload['image_url'] ?? ''));
        $payload['active'] = (bool) ($payload['active'] ?? true);
        $payload['stock'] = (int) ($payload['stock'] ?? 0);

        return $payload;
    }

    private function normalizeImageUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $path = (string) (parse_url($value, PHP_URL_PATH) ?: $value);
        $path = '/' . ltrim($path, '/');

        if (!str_starts_with($path, '/uploads/')) {
            return $value;
        }

        $sourcePath = public_path(ltrim($path, '/'));
        if (!is_file($sourcePath)) {
            return $value;
        }

        Storage::disk('public')->makeDirectory('uploads/legacy-products');

        $filename = basename($sourcePath);
        $targetPath = 'uploads/legacy-products/' . $filename;

        if (!Storage::disk('public')->exists($targetPath)) {
            Storage::disk('public')->put($targetPath, file_get_contents($sourcePath));
        }

        return $this->publicStorageUrl($targetPath);
    }

    private function clearProductCache(): void
    {
        Cache::increment(self::ADMIN_PRODUCTS_CACHE_VERSION_KEY);
        foreach (['public.products', 'public.products.v2', 'public.products.v3'] as $key) {
            Cache::forget($key);
        }
        foreach (['public.bootstrap', 'public.bootstrap.v2', 'public.bootstrap.v3'] as $key) {
            Cache::forget($key);
        }
    }

    private function publicStorageUrl(string $path): string
    {
        return '/storage/' . ltrim($path, '/');
    }

    private function deleteManagedProductImageIfReplaced(string $previousImageUrl, string $newImageUrl): void
    {
        if ($previousImageUrl === '' || $previousImageUrl === $newImageUrl) {
            return;
        }

        $this->deleteManagedProductImage($previousImageUrl);
    }

    private function deleteManagedProductImage(string $imageUrl): void
    {
        $storagePath = $this->storagePathFromPublicUrl($imageUrl);

        if ($storagePath === null || !str_starts_with($storagePath, 'uploads/products/')) {
            return;
        }

        if (Storage::disk('public')->exists($storagePath)) {
            Storage::disk('public')->delete($storagePath);
        }
    }

    private function storagePathFromPublicUrl(string $imageUrl): ?string
    {
        $imageUrl = trim($imageUrl);
        if ($imageUrl === '') {
            return null;
        }

        $path = (string) (parse_url($imageUrl, PHP_URL_PATH) ?: $imageUrl);
        $path = '/' . ltrim($path, '/');

        if (!str_starts_with($path, '/storage/')) {
            return null;
        }

        return ltrim(substr($path, strlen('/storage/')), '/');
    }
}
