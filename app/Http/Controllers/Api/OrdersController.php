<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrdersController extends Controller
{
    private const ADMIN_ORDERS_CACHE_TTL_SECONDS = 30;
    private const ADMIN_ORDERS_CACHE_VERSION_KEY = 'admin.orders.cache.version';

    public function index(Request $request)
    {
        $cacheVersion = (int) Cache::get(self::ADMIN_ORDERS_CACHE_VERSION_KEY, 1);
        $cacheKey = 'admin.orders.' . $cacheVersion . '.' . md5(json_encode($request->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return Cache::remember($cacheKey, self::ADMIN_ORDERS_CACHE_TTL_SECONDS, function () use ($request) {
            $query = Order::with([
                'customer:id,name,email,phone',
                'driver:id,name',
                'items:id,order_id,product_id,name,quantity,price',
            ]);

            // Filtro por status
            if ($request->has('status') && $request->status) {
                $query->where('status', $request->status);
            }

            // Filtro por método de pagamento
            if ($request->has('payment_method') && $request->payment_method) {
                $query->where('payment_method', $request->payment_method);
            }

            // Filtro por data inicial
            if ($request->has('date_from') && $request->date_from) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }

            // Filtro por data final
            if ($request->has('date_to') && $request->date_to) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Busca por código, cliente ou endereço
            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('order_code', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                    });
            }

            // Ordenação
            $sortBy = $request->get('sort_by', 'id');
            $sortDir = $request->get('sort_dir', 'desc');

            // Validar campos de ordenação permitidos
            $allowedSortFields = ['id', 'created_at', 'total', 'status'];
            if (!in_array($sortBy, $allowedSortFields)) {
                $sortBy = 'id';
            }

            // Validar direção
            if (!in_array($sortDir, ['asc', 'desc'])) {
                $sortDir = 'desc';
            }

            $query->orderBy($sortBy, $sortDir);

            $query->select($this->availableOrderColumns());

            $perPage = $request->get('per_page', 10);
            $orders = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'items' => $orders->items(),
                'meta' => [
                    'page' => $orders->currentPage(),
                    'per_page' => $orders->perPage(),
                    'total' => $orders->total(),
                    'last_page' => $orders->lastPage(),
                ],
            ]);
        });
    }

    public function show($id)
    {
        $order = Order::with('customer', 'driver', 'orderItems.product')->find($id);

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Pedido não encontrado'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $order,
        ]);
    }

    public function update(Request $request, $id)
    {
        $order = Order::find($id);

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Pedido não encontrado'], 404);
        }

        $validated = $request->validate([
            'status' => 'nullable|string|max:60',
            'payment_status' => 'nullable|string|max:60',
            'driver_id' => 'nullable|integer',
            'driver_name' => 'nullable|string|max:120',
            'eta_minutes' => 'nullable|integer|min:0',
        ]);

        $availableColumns = $this->availableOrderColumns();
        $payload = [];

        foreach (['status', 'payment_status', 'driver_id', 'driver_name', 'eta_minutes'] as $field) {
            if (array_key_exists($field, $validated) && in_array($field, $availableColumns, true)) {
                $payload[$field] = $validated[$field];
            }
        }

        $status = $validated['status'] ?? null;
        if ($status !== null) {
            if ($status === 'cancelado' && in_array('cancelled_at', $availableColumns, true)) {
                $payload['cancelled_at'] = now();
            }

            if (in_array($status, ['entregue', 'finalizado'], true) && in_array('delivered_at', $availableColumns, true)) {
                $payload['delivered_at'] = now();
            }

            if ($status === 'saiu_para_entrega' && in_array('delivery_assigned_at', $availableColumns, true)) {
                $payload['delivery_assigned_at'] = now();
            }
        }

        if (empty($payload)) {
            return response()->json(['success' => false, 'message' => 'Nenhum campo válido informado para atualização.'], 422);
        }

        $order->update($payload);
        $this->clearOrdersCache();

        return response()->json([
            'success' => true,
            'data' => $order->fresh(['customer:id,name,email,phone', 'driver:id,name', 'items:id,order_id,product_id,name,quantity,price']),
            'message' => 'Pedido atualizado com sucesso.',
        ]);
    }

    public function destroy($id)
    {
        $order = Order::find($id);

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Pedido não encontrado'], 404);
        }

        DB::transaction(function () use ($order) {
            $order->orderItems()->delete();
            $order->delete();
        });
        $this->clearOrdersCache();

        return response()->json([
            'success' => true,
            'message' => 'Pedido excluído com sucesso.',
            'deleted_ids' => [(int) $order->id],
        ]);
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        /** @var \Illuminate\Database\Eloquent\Collection<int, Order> $orders */
        $orders = Order::query()->findMany($validated['ids']);

        if ($orders->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Nenhum pedido encontrado para exclusão.'], 404);
        }

        $deletedIds = [];

        DB::transaction(function () use ($orders, &$deletedIds) {
            foreach ($orders as $order) {
                $order->orderItems()->delete();
                $deletedIds[] = (int) $order->id;
                $order->delete();
            }
        });
        $this->clearOrdersCache();

        return response()->json([
            'success' => true,
            'message' => count($deletedIds) . ' pedido(s) excluído(s) com sucesso.',
            'deleted_ids' => $deletedIds,
            'deleted_count' => count($deletedIds),
        ]);
    }

    private function availableOrderColumns(): array
    {
        $preferredColumns = [
            'id',
            'order_code',
            'customer_id',
            'driver_id',
            'total',
            'status',
            'payment_method',
            'payment_status',
            'address',
            'driver_name',
            'delivery_assigned_at',
            'delivered_at',
            'cancelled_at',
            'eta_minutes',
            'created_at',
            'updated_at',
        ];

        $availableColumns = Schema::getColumnListing((new Order())->getTable());

        return array_values(array_intersect($preferredColumns, $availableColumns));
    }

    private function clearOrdersCache(): void
    {
        Cache::increment(self::ADMIN_ORDERS_CACHE_VERSION_KEY);
    }
}
