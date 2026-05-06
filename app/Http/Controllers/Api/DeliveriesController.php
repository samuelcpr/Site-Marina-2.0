<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DeliveriesController extends Controller
{
    public function index(Request $request)
    {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $status = trim((string)$request->query('status', ''));
        $driverId = (int)$request->query('driver_id', 0);
        $search = trim((string)$request->query('search', ''));

        $query = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('drivers as d', 'd.id', '=', 'o.driver_id')
            ->select('o.*', 'c.name as customer_name', 'd.name as driver_name_label')
            ->whereIn('o.status', ['saiu_para_entrega'])
            ->when($status !== '', fn ($q) => $q->where('o.status', $status))
            ->when($driverId > 0, fn ($q) => $q->where('o.driver_id', $driverId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('o.order_code', 'like', '%' . $search . '%')
                        ->orWhere('c.name', 'like', '%' . $search . '%')
                        ->orWhere('o.address', 'like', '%' . $search . '%');
                });
            });

        $total = (clone $query)->count();
        $items = $query
            ->orderByDesc('o.id')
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
            ],
        ]);
    }

    public function assignDriver(Request $request, int $orderId)
    {
        $driverId = (int)$request->input('driver_id', 0);

        if ($driverId === 0) {
            // Atribuição automática: driver online com menos pedidos ativos
            $driver = DB::table('drivers as d')
                ->select('d.id', 'd.name', DB::raw('COUNT(o.id) as active_orders'))
                ->leftJoin('orders as o', function ($join) {
                    $join->on('o.driver_id', '=', 'd.id')
                         ->where('o.status', 'saiu_para_entrega');
                })
                ->where('d.online', 1)
                ->where('d.active', 1)
                ->groupBy('d.id', 'd.name')
                ->orderBy('active_orders')
                ->orderBy('d.id')
                ->first();

            if (!$driver) {
                return response()->json(['success' => false, 'message' => 'Nenhum motorista online disponível.'], 404);
            }

            $driverId = $driver->id;
        } else {
            $driver = DB::table('drivers')->where('id', $driverId)->first();
            if (!$driver) {
                return response()->json(['success' => false, 'message' => 'Motorista não encontrado.'], 404);
            }
        }

        $order = DB::table('orders')->where('id', $orderId)->first();
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Pedido não encontrado.'], 404);
        }

        if ($order->status !== 'em_preparo') {
            return response()->json(['success' => false, 'message' => 'Pedido deve estar em preparo para ser atribuído.'], 422);
        }

        DB::table('orders')->where('id', $orderId)->update([
            'driver_id' => $driverId,
            'driver_name' => $driver->name,
            'delivery_assigned_at' => now(),
            'status' => 'saiu_para_entrega',
        ]);

        Cache::increment('admin.orders.cache.version');

        return response()->json(['success' => true]);
    }
}
