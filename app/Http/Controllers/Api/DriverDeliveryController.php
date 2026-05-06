<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DriverDeliveryController extends Controller
{
    public function login(Request $request)
    {
        $phone = preg_replace('/\D+/', '', (string)$request->input('phone', ''));
        $password = (string)$request->input('password', '');

        if ($phone === '') {
            return response()->json(['success' => false, 'message' => 'Informe o telefone do entregador.'], 422);
        }

        if ($password === '') {
            return response()->json(['success' => false, 'message' => 'Informe a senha do entregador.'], 422);
        }

        $driver = DB::table('drivers')
            ->where('phone', $phone)
            ->where('active', 1)
            ->first();

        if (!$driver) {
            return response()->json(['success' => false, 'message' => 'Entregador nao encontrado ou inativo.'], 404);
        }

        $passwordHash = (string)($driver->password_hash ?? '');
        if ($passwordHash === '' || !Hash::check($password, $passwordHash)) {
            return response()->json(['success' => false, 'message' => 'Telefone ou senha inválidos.'], 401);
        }

        DB::table('drivers')->where('id', $driver->id)->update([
            'online' => 1,
            'updated_at' => now(),
        ]);

        try {
            if ($request->hasSession()) {
                $request->session()->put('driver_id', (int)$driver->id);
            }
        } catch (\Exception $e) {
            // Ignore session errors during login
        }

        return response()->json([
            'success' => true,
            'driver' => [
                'id' => (int)$driver->id,
                'name' => (string)$driver->name,
                'phone' => (string)$driver->phone,
                'vehicle' => (string)($driver->vehicle ?? ''),
            ],
        ]);
    }

    public function me(Request $request)
    {
        try {
            $driverId = $request->hasSession() ? (int)$request->session()->get('driver_id') : 0;
            if (!$driverId) {
                return response()->json(['success' => false, 'authenticated' => false], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'authenticated' => false], 401);
        }

        $driver = DB::table('drivers')->where('id', $driverId)->first();

        if (!$driver || (int)$driver->active !== 1) {
            try {
                if ($request->hasSession()) {
                    $request->session()->forget('driver_id');
                }
            } catch (\Exception $e) {
                // Ignore session errors
            }
            return response()->json(['success' => false, 'authenticated' => false], 401);
        }

        return response()->json([
            'success' => true,
            'authenticated' => true,
            'driver' => [
                'id' => (int)$driver->id,
                'name' => (string)$driver->name,
                'phone' => (string)$driver->phone,
                'vehicle' => (string)($driver->vehicle ?? ''),
                'online' => (int)$driver->online,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        try {
            $driverId = $request->hasSession() ? (int)$request->session()->get('driver_id') : 0;
            if ($driverId > 0) {
                DB::table('drivers')->where('id', $driverId)->update([
                    'online' => 0,
                    'updated_at' => now(),
                ]);
            }
            if ($request->hasSession()) {
                $request->session()->forget('driver_id');
            }
        } catch (\Exception $e) {
            // Ignore session errors
        }

        return response()->json(['success' => true]);
    }

    public function availableOrders(Request $request)
    {
        try {
            $driverId = $request->hasSession() ? (int)$request->session()->get('driver_id') : 0;
            if (!$driverId) {
                return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
        }

        $driver = DB::table('drivers')->where('id', $driverId)->where('active', 1)->first();
        if (!$driver) {
            return response()->json(['success' => false, 'message' => 'Entregador inválido.'], 401);
        }

        $items = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->select('o.id', 'o.order_code', 'o.address', 'o.total', 'o.delivery_fee', 'o.status', 'o.created_at', 'c.name as customer_name')
            ->whereNull('o.driver_id')
            ->where(function ($q) {
                $q->where('o.delivery_type', 'delivery')
                    ->orWhere('o.shipping_method', 'delivery')
                    ->orWhere('o.shipping_method', 'Entrega')
                    ->orWhere('o.shipping_method', 'Entrega padrão');
            })
            ->whereIn('o.status', ['novo', 'em_preparo'])
            ->orderBy('o.created_at')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function myOrders(Request $request)
    {
        try {
            $driverId = $request->hasSession() ? (int)$request->session()->get('driver_id') : 0;
            if (!$driverId) {
                return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
        }

        $items = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->select('o.id', 'o.order_code', 'o.address', 'o.total', 'o.delivery_fee', 'o.status', 'o.created_at', 'o.delivery_assigned_at', 'o.delivered_at', 'o.eta_minutes', 'c.name as customer_name')
            ->where('o.driver_id', $driverId)
            ->whereIn('o.status', ['saiu_para_entrega', 'entregue', 'finalizado'])
            ->orderByDesc('o.id')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function acceptOrder(Request $request, int $orderId)
    {
        try {
            $driverId = $request->hasSession() ? (int)$request->session()->get('driver_id') : 0;
            if (!$driverId) {
                return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
        }

        $driver = DB::table('drivers')->where('id', $driverId)->where('active', 1)->first();
        if (!$driver) {
            return response()->json(['success' => false, 'message' => 'Entregador inválido.'], 401);
        }

        $openDelivery = DB::table('orders')
            ->where('driver_id', $driverId)
            ->whereIn('status', ['saiu_para_entrega'])
            ->exists();

        if ($openDelivery) {
            return response()->json([
                'success' => false,
                'message' => 'Finalize a entrega atual antes de captar um novo pedido.',
            ], 422);
        }

        $affected = DB::table('orders')
            ->where('id', $orderId)
            ->whereNull('driver_id')
            ->whereIn('status', ['novo', 'em_preparo'])
            ->where(function ($q) {
                $q->where('delivery_type', 'delivery')
                    ->orWhere('shipping_method', 'delivery')
                    ->orWhere('shipping_method', 'Entrega')
                    ->orWhere('shipping_method', 'Entrega padrão');
            })
            ->update([
                'driver_id' => $driverId,
                'driver_name' => (string)$driver->name,
                'delivery_assigned_at' => now(),
                'status' => 'saiu_para_entrega',
            ]);

        if ($affected === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Este pedido já foi captado por outro entregador ou não está disponível.',
            ], 409);
        }

        DB::table('messages')->insert([
            'customer_id' => DB::table('orders')->where('id', $orderId)->value('customer_id'),
            'order_id' => $orderId,
            'sender' => 'system',
            'body' => 'Seu pedido foi captado por um entregador e está a caminho.',
        ]);

        return response()->json(['success' => true]);
    }

    public function updateOrderStatus(Request $request, int $orderId)
    {
        try {
            $driverId = $request->hasSession() ? (int)$request->session()->get('driver_id') : 0;
            if (!$driverId) {
                return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
            }
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Entregador nao autenticado.'], 401);
        }

        $status = (string)$request->input('status', '');

        if (!in_array($status, ['saiu_para_entrega', 'entregue', 'finalizado'], true)) {
            return response()->json(['success' => false, 'message' => 'Status inválido para entregador.'], 422);
        }

        $order = DB::table('orders')->where('id', $orderId)->first();
        if (!$order || (int)($order->driver_id ?? 0) !== $driverId) {
            return response()->json(['success' => false, 'message' => 'Pedido não pertence ao entregador logado.'], 403);
        }

        $updates = [
            'status' => $status,
        ];

        if ($request->has('eta_minutes')) {
            $updates['eta_minutes'] = (int)$request->input('eta_minutes');
            $updates['eta_updated_at'] = now();
        }

        if (in_array($status, ['entregue', 'finalizado'], true)) {
            $updates['delivered_at'] = now();
        }

        DB::table('orders')->where('id', $orderId)->update($updates);
        Cache::increment('admin.orders.cache.version');

        $statusMessage = [
            'saiu_para_entrega' => 'Pedido saiu para entrega.',
            'entregue' => 'Pedido entregue.',
            'finalizado' => 'Entrega finalizada.',
        ][$status] ?? 'Status de entrega atualizado.';

        DB::table('messages')->insert([
            'customer_id' => (int)$order->customer_id,
            'order_id' => $orderId,
            'sender' => 'system',
            'body' => $statusMessage,
        ]);

        return response()->json(['success' => true]);
    }
}
