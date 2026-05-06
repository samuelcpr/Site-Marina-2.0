<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CouponsController extends Controller
{
    public function index(Request $request)
    {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $search = trim((string)$request->query('search', ''));
        $active = $request->query('active', '');
        $type = trim((string)$request->query('type', ''));
        $sortBy = (string)$request->query('sort_by', 'id');
        $sortDir = strtolower((string)$request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'code', 'type', 'value', 'starts_at', 'ends_at'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'id';
        }

        $query = DB::table('coupons')
            ->when($search !== '', fn($q) => $q->where('code', 'like', '%' . $search . '%'))
            ->when($type !== '', fn($q) => $q->where('type', $type))
            ->when($active !== '', fn($q) => $q->where('active', (int)$active));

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
        $code = strtoupper(trim((string)$request->input('code', '')));
        $type = (string)$request->input('type', 'percent');
        $value = (float)$request->input('value', 0);

        if ($code === '') {
            return response()->json(['success' => false, 'message' => 'Codigo do cupom é obrigatório.'], 422);
        }

        if ($type === 'percent' && ($value <= 0 || $value > 100)) {
            return response()->json(['success' => false, 'message' => 'Cupom percentual deve estar entre 0 e 100.'], 422);
        }

        if ($type === 'fixed' && $value <= 0) {
            return response()->json(['success' => false, 'message' => 'Cupom de valor fixo deve ser maior que zero.'], 422);
        }

        if (DB::table('coupons')->where('code', $code)->exists()) {
            return response()->json(['success' => false, 'message' => 'Codigo de cupom já existe.'], 422);
        }

        $id = DB::table('coupons')->insertGetId([
            'code' => $code,
            'type' => $type,
            'value' => $value,
            'active' => (int)$request->input('active', 1),
            'starts_at' => $request->input('starts_at') ?: null,
            'ends_at' => $request->input('ends_at') ?: null,
        ]);

        return response()->json(['success' => true, 'id' => (int)$id]);
    }

    public function update(Request $request, int $id)
    {
        $code = strtoupper(trim((string)$request->input('code', '')));
        $type = (string)$request->input('type', 'percent');
        $value = (float)$request->input('value', 0);

        if ($code === '') {
            return response()->json(['success' => false, 'message' => 'Codigo do cupom é obrigatório.'], 422);
        }

        if ($type === 'percent' && ($value <= 0 || $value > 100)) {
            return response()->json(['success' => false, 'message' => 'Cupom percentual deve estar entre 0 e 100.'], 422);
        }

        if ($type === 'fixed' && $value <= 0) {
            return response()->json(['success' => false, 'message' => 'Cupom de valor fixo deve ser maior que zero.'], 422);
        }

        if (DB::table('coupons')->where('code', $code)->where('id', '<>', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Codigo de cupom já existe.'], 422);
        }

        DB::table('coupons')->where('id', $id)->update([
            'code' => $code,
            'type' => $type,
            'value' => $value,
            'active' => (int)$request->input('active', 1),
            'starts_at' => $request->input('starts_at') ?: null,
            'ends_at' => $request->input('ends_at') ?: null,
        ]);

        return response()->json(['success' => true]);
    }

    public function destroy(int $id)
    {
        DB::table('coupons')->where('id', $id)->delete();

        return response()->json(['success' => true]);
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $existingIds = DB::table('coupons')->whereIn('id', $ids)->pluck('id')->map(fn($id) => (int) $id)->all();

        if ($existingIds === []) {
            return response()->json(['success' => false, 'message' => 'Nenhum cupom encontrado para exclusão.'], 404);
        }

        DB::table('coupons')->whereIn('id', $existingIds)->delete();

        return response()->json([
            'success' => true,
            'deleted_ids' => $existingIds,
            'deleted_count' => count($existingIds),
            'message' => count($existingIds) . ' cupom(ns) excluído(s) com sucesso.',
        ]);
    }
}
