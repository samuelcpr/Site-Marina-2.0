<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $search = trim((string)$request->query('search', ''));
        $productId = (int)$request->query('product_id', 0);
        $sortBy = (string)$request->query('sort_by', 'id');
        $sortDir = strtolower((string)$request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'created_at', 'delta'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'id';
        }

        $query = DB::table('stock_movements as s')
            ->leftJoin('products as p', 'p.id', '=', 's.product_id')
            ->select('s.*', 'p.name as product_name')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('p.name', 'like', '%' . $search . '%')
                        ->orWhere('s.reason', 'like', '%' . $search . '%');
                });
            })
            ->when($productId > 0, fn ($q) => $q->where('s.product_id', $productId));

        $total = (clone $query)->count();
        $items = $query
            ->orderBy('s.' . $sortBy, $sortDir)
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
            'product_id' => 'required|integer|exists:products,id',
            'delta' => 'required|integer',
            'reason' => 'nullable|string|max:120',
        ]);

        DB::transaction(function () use ($validated) {
            $productId = (int) $validated['product_id'];
            $delta = (int) $validated['delta'];

            $this->applyStockDelta($productId, $delta);

            DB::table('stock_movements')->insert([
                'product_id' => $productId,
                'delta' => $delta,
                'reason' => trim((string) ($validated['reason'] ?? 'Ajuste')) ?: 'Ajuste',
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Movimentação criada com sucesso.']);
    }

    public function update(Request $request, int $id)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'delta' => 'required|integer',
            'reason' => 'nullable|string|max:120',
        ]);

        $movement = DB::table('stock_movements')->where('id', $id)->first();
        if (!$movement) {
            return response()->json(['success' => false, 'message' => 'Movimentação não encontrada.'], 404);
        }

        DB::transaction(function () use ($movement, $validated, $id) {
            $oldProductId = (int) $movement->product_id;
            $oldDelta = (int) $movement->delta;
            $newProductId = (int) $validated['product_id'];
            $newDelta = (int) $validated['delta'];

            if ($oldProductId === $newProductId) {
                $this->applyStockDelta($newProductId, $newDelta - $oldDelta);
            } else {
                $this->applyStockDelta($oldProductId, -$oldDelta);
                $this->applyStockDelta($newProductId, $newDelta);
            }

            DB::table('stock_movements')->where('id', $id)->update([
                'product_id' => $newProductId,
                'delta' => $newDelta,
                'reason' => trim((string) ($validated['reason'] ?? 'Ajuste')) ?: 'Ajuste',
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Movimentação atualizada com sucesso.']);
    }

    public function destroy(int $id)
    {
        $movement = DB::table('stock_movements')->where('id', $id)->first();
        if (!$movement) {
            return response()->json(['success' => false, 'message' => 'Movimentação não encontrada.'], 404);
        }

        DB::transaction(function () use ($movement, $id) {
            $this->applyStockDelta((int) $movement->product_id, -(int) $movement->delta);
            DB::table('stock_movements')->where('id', $id)->delete();
        });

        return response()->json(['success' => true, 'message' => 'Movimentação excluída com sucesso.']);
    }

    private function applyStockDelta(int $productId, int $delta): void
    {
        DB::table('products')
            ->where('id', $productId)
            ->update(['stock' => DB::raw('stock + ' . $delta)]);
    }
}
