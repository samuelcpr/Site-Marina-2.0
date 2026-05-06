<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class VariationsController extends Controller
{
    private const DEFAULT_HOME_ADDONS = [
        ['name' => 'Arroz pequeno', 'price_delta' => 13.00],
        ['name' => 'Arroz grande', 'price_delta' => 15.00],
        ['name' => 'Feijão 350g', 'price_delta' => 12.90],
    ];

    public function index(Request $request)
    {
        $this->ensureDefaultHomeAddons();

        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $search = trim((string)$request->query('search', ''));
        $active = $request->query('active', '');
        $type = trim((string)$request->query('type', ''));
        $sortBy = (string)$request->query('sort_by', 'id');
        $sortDir = strtolower((string)$request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'name', 'type', 'price_delta'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'id';
        }

        $query = DB::table('variations');

        if ($search !== '') {
            $query->where('name', 'like', '%' . $search . '%');
        }

        if ($type !== '') {
            $query->whereRaw('LOWER(TRIM(COALESCE(type, ""))) = ?', [mb_strtolower(trim($type), 'UTF-8')]);
        }

        if ($active !== '') {
            $query->where('active', (int)$active);
        }

        $total = (clone $query)->count();
        $items = $query
            ->orderBy($sortBy, $sortDir)
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return response()->json([
            'success' => true,
            'items' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int)ceil($total / max($perPage, 1)),
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'type' => 'nullable|string|max:80',
            'price_delta' => 'nullable|numeric|min:0',
            'active' => 'nullable|boolean',
        ]);

        $id = DB::table('variations')->insertGetId([
            'name' => trim((string)($validated['name'] ?? '')),
            'type' => $this->normalizeVariationType((string)($validated['type'] ?? 'adicional')),
            'price_delta' => (float)($validated['price_delta'] ?? 0),
            'active' => (int)($validated['active'] ?? true),
        ]);

        $this->clearPublicCatalogCache();

        return response()->json(['success' => true, 'id' => (int)$id]);
    }

    public function update(Request $request, int $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'type' => 'nullable|string|max:80',
            'price_delta' => 'nullable|numeric|min:0',
            'active' => 'nullable|boolean',
        ]);

        DB::table('variations')->where('id', $id)->update([
            'name' => trim((string)($validated['name'] ?? '')),
            'type' => $this->normalizeVariationType((string)($validated['type'] ?? 'adicional')),
            'price_delta' => (float)($validated['price_delta'] ?? 0),
            'active' => (int)($validated['active'] ?? true),
        ]);

        $this->clearPublicCatalogCache();

        return response()->json(['success' => true]);
    }

    public function destroy(int $id)
    {
        DB::table('variations')->where('id', $id)->delete();
        DB::table('product_variations')->where('variation_id', $id)->delete();

        $this->clearPublicCatalogCache();

        return response()->json(['success' => true]);
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $existingIds = DB::table('variations')->whereIn('id', $ids)->pluck('id')->map(fn($id) => (int) $id)->all();

        if ($existingIds === []) {
            return response()->json(['success' => false, 'message' => 'Nenhuma variação encontrada para exclusão.'], 404);
        }

        DB::table('variations')->whereIn('id', $existingIds)->delete();
        DB::table('product_variations')->whereIn('variation_id', $existingIds)->delete();

        $this->clearPublicCatalogCache();

        return response()->json([
            'success' => true,
            'deleted_ids' => $existingIds,
            'deleted_count' => count($existingIds),
            'message' => count($existingIds) . ' variação(ões) excluída(s) com sucesso.',
        ]);
    }

    private function clearPublicCatalogCache(): void
    {
        foreach (['public.products', 'public.products.v2', 'public.products.v3'] as $key) {
            Cache::forget($key);
        }
        foreach (['public.bootstrap', 'public.bootstrap.v2', 'public.bootstrap.v3'] as $key) {
            Cache::forget($key);
        }
    }

    private function ensureDefaultHomeAddons(): void
    {
        foreach (self::DEFAULT_HOME_ADDONS as $addon) {
            $name = trim((string) ($addon['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $exists = DB::table('variations')
                ->whereRaw('LOWER(TRIM(COALESCE(type, ""))) = ?', ['adicional'])
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('variations')->insert([
                'name' => $name,
                'type' => 'adicional',
                'price_delta' => (float) ($addon['price_delta'] ?? 0),
                'active' => 1,
            ]);
        }
    }

    private function normalizeVariationType(string $type): string
    {
        $normalized = mb_strtolower(trim($type), 'UTF-8');

        return $normalized !== '' ? $normalized : 'adicional';
    }
}
