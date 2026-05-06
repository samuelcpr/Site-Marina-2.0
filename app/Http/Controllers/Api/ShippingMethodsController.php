<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShippingMethodsController extends Controller
{
    public function index(Request $request)
    {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $search = trim((string)$request->query('search', ''));
        $active = $request->query('active', '');
        $sortBy = (string)$request->query('sort_by', 'id');
        $sortDir = strtolower((string)$request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'name', 'price'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'id';
        }

        $query = DB::table('shipping_methods')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%' . $search . '%'))
            ->when($active !== '', fn ($q) => $q->where('active', (int)$active));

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
        $id = DB::table('shipping_methods')->insertGetId([
            'name' => (string)$request->input('name', ''),
            'price' => (float)$request->input('price', 0),
            'active' => (int)$request->input('active', 1),
        ]);

        return response()->json(['success' => true, 'id' => (int)$id]);
    }

    public function update(Request $request, int $id)
    {
        DB::table('shipping_methods')->where('id', $id)->update([
            'name' => (string)$request->input('name', ''),
            'price' => (float)$request->input('price', 0),
            'active' => (int)$request->input('active', 1),
        ]);

        return response()->json(['success' => true]);
    }

    public function destroy(int $id)
    {
        DB::table('shipping_methods')->where('id', $id)->delete();

        return response()->json(['success' => true]);
    }
}
