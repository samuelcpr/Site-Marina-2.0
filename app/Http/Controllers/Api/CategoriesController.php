<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CategoriesController extends Controller
{
    public function index(Request $request)
    {
        $query = Category::query();

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('slug', 'like', '%' . $search . '%');
            });
        }

        if ($request->has('active')) {
            $query->where('active', $request->active);
        }

        $availableColumns = $this->availableCategoryColumns();
        $query->select($availableColumns);

        $sortBy = (string) $request->get('sort_by', 'sort_order');
        $sortDir = strtolower((string) $request->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSortFields = ['sort_order', 'name', 'slug', 'id'];
        if (!in_array($sortBy, $allowedSortFields, true) || !in_array($sortBy, $availableColumns, true)) {
            $sortBy = in_array('sort_order', $availableColumns, true) ? 'sort_order' : 'name';
        }

        $perPage = $request->get('per_page', 10);
        $categories = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return response()->json([
            'success' => true,
            'items' => $categories->items(),
            'meta' => [
                'page' => $categories->currentPage(),
                'per_page' => $categories->perPage(),
                'total' => $categories->total(),
                'last_page' => $categories->lastPage(),
            ],
        ]);
    }

    public function show($id)
    {
        $category = Category::with('products')->find($id);

        if (!$category) {
            return response()->json(['success' => false, 'message' => 'Categoria não encontrada'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $category,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateCategory($request);

        $category = Category::create($data);
        $this->clearPublicCatalogCache();

        return response()->json([
            'success' => true,
            'data' => $category,
            'message' => 'Categoria criada com sucesso.',
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $category = Category::find($id);

        if (!$category) {
            return response()->json(['success' => false, 'message' => 'Categoria não encontrada'], 404);
        }

        $data = $this->validateCategory($request, (int) $id);

        $category->update($data);
        $this->clearPublicCatalogCache();

        return response()->json([
            'success' => true,
            'data' => $category->fresh(),
            'message' => 'Categoria atualizada com sucesso.',
        ]);
    }

    public function destroy($id)
    {
        $category = Category::find($id);

        if (!$category) {
            return response()->json(['success' => false, 'message' => 'Categoria não encontrada'], 404);
        }

        if ($category->children()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Remova ou reatribua as subcategorias antes de excluir esta categoria.',
            ], 422);
        }

        if ($category->products()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Existem produtos vinculados a esta categoria. Reatribua-os antes de excluir.',
            ], 422);
        }

        $category->delete();
        $this->clearPublicCatalogCache();

        return response()->json([
            'success' => true,
            'message' => 'Categoria excluída com sucesso.',
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        /** @var \Illuminate\Database\Eloquent\Collection<int, Category> $categories */
        $categories = Category::query()->findMany($validated['ids']);

        if ($categories->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhuma categoria encontrada para exclusão.',
            ], 404);
        }

        $deletedIds = [];
        $blocked = [];

        foreach ($categories as $category) {
            if ($category->children()->exists()) {
                $blocked[] = [
                    'id' => (int) $category->id,
                    'name' => $category->name,
                    'reason' => 'Possui subcategorias vinculadas.',
                ];
                continue;
            }

            if ($category->products()->exists()) {
                $blocked[] = [
                    'id' => (int) $category->id,
                    'name' => $category->name,
                    'reason' => 'Possui produtos vinculados.',
                ];
                continue;
            }

            $category->delete();
            $deletedIds[] = (int) $category->id;
        }

        if ($deletedIds !== []) {
            $this->clearPublicCatalogCache();
        }

        return response()->json([
            'success' => true,
            'message' => count($deletedIds) . ' categoria(s) excluída(s).',
            'deleted_ids' => $deletedIds,
            'deleted_count' => count($deletedIds),
            'blocked' => $blocked,
            'blocked_count' => count($blocked),
        ]);
    }

    private function clearPublicCatalogCache(): void
    {
        Cache::forget('public.categories');
        foreach (['public.products', 'public.products.v2', 'public.products.v3'] as $key) {
            Cache::forget($key);
        }
        foreach (['public.bootstrap', 'public.bootstrap.v2', 'public.bootstrap.v3'] as $key) {
            Cache::forget($key);
        }
    }

    private function availableCategoryColumns(): array
    {
        $preferredColumns = [
            'id',
            'name',
            'slug',
            'active',
            'sort_order',
            'parent_id',
            'created_at',
            'updated_at',
        ];

        $availableColumns = Schema::getColumnListing((new Category())->getTable());

        return array_values(array_intersect($preferredColumns, $availableColumns));
    }

    private function validateCategory(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'slug' => 'nullable|string|max:150',
            'parent_id' => 'nullable|integer',
            'active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $slug = trim((string) ($validated['slug'] ?? ''));
        if ($slug === '') {
            $slug = Str::slug((string) $validated['name']);
        }

        $slugQuery = Category::query()->where('slug', $slug);
        if ($ignoreId !== null) {
            $slugQuery->where('id', '!=', $ignoreId);
        }
        if ($slugQuery->exists()) {
            abort(response()->json([
                'success' => false,
                'message' => 'Já existe uma categoria com este slug.',
            ], 422));
        }

        $parentId = $validated['parent_id'] ?? null;
        if ($parentId !== null) {
            $parentExists = Category::query()->where('id', $parentId)->exists();
            if (!$parentExists) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Categoria pai inválida.',
                ], 422));
            }
            if ($ignoreId !== null && $parentId === $ignoreId) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Uma categoria não pode ser pai dela mesma.',
                ], 422));
            }
        }

        return [
            'name' => $validated['name'],
            'slug' => $slug,
            'parent_id' => $parentId,
            'active' => (bool) ($validated['active'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }
}
