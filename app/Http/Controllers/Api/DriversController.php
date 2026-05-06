<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DriversController extends Controller
{
    public function index(Request $request)
    {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $search = trim((string)$request->query('search', ''));
        $online = $request->query('online', '');
        $active = $request->query('active', '');

        $query = DB::table('drivers as d')
            ->select('d.*')
            ->selectRaw('COUNT(o.id) as deliveries_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN o.status IN (\'finalizado\', \'entregue\') THEN o.total ELSE 0 END), 0) as delivered_revenue')
            ->leftJoin('orders as o', 'o.driver_id', '=', 'd.id')
            ->groupBy('d.id')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('d.name', 'like', '%' . $search . '%')
                        ->orWhere('d.phone', 'like', '%' . $search . '%')
                        ->orWhere('d.vehicle', 'like', '%' . $search . '%');
                });
            })
            ->when($online !== '', fn ($q) => $q->where('d.online', (int)$online))
            ->when($active !== '', fn ($q) => $q->where('d.active', (int)$active));

        $total = DB::table('drivers as d')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('d.name', 'like', '%' . $search . '%')
                        ->orWhere('d.phone', 'like', '%' . $search . '%')
                        ->orWhere('d.vehicle', 'like', '%' . $search . '%');
                });
            })
            ->when($online !== '', fn ($q) => $q->where('d.online', (int)$online))
            ->when($active !== '', fn ($q) => $q->where('d.active', (int)$active))
            ->count();

        $items = $query
            ->orderByDesc('d.id')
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

    public function store(Request $request)
    {
        $name = trim((string)$request->input('name', ''));
        $password = (string)$request->input('password', '');
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Nome é obrigatório.'], 422);
        }
        if ($password === '') {
            return response()->json(['success' => false, 'message' => 'Senha do entregador é obrigatória.'], 422);
        }

        $id = DB::table('drivers')->insertGetId([
            'name' => $name,
            'phone' => trim((string)$request->input('phone', '')),
            'password_hash' => Hash::make($password),
            'vehicle' => trim((string)$request->input('vehicle', '')),
            'commission_rate' => (float)$request->input('commission_rate', 0),
            'online' => (int)$request->input('online', 0),
            'active' => (int)$request->input('active', 1),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'id' => (int)$id]);
    }

    public function update(Request $request, int $id)
    {
        $payload = [
            'name' => trim((string)$request->input('name', '')),
            'phone' => trim((string)$request->input('phone', '')),
            'vehicle' => trim((string)$request->input('vehicle', '')),
            'commission_rate' => (float)$request->input('commission_rate', 0),
            'online' => (int)$request->input('online', 0),
            'active' => (int)$request->input('active', 1),
            'updated_at' => now(),
        ];

        $password = (string)$request->input('password', '');
        if ($password !== '') {
            $payload['password_hash'] = Hash::make($password);
        }

        DB::table('drivers')->where('id', $id)->update($payload);

        return response()->json(['success' => true]);
    }

    public function destroy(int $id)
    {
        DB::table('drivers')->where('id', $id)->delete();

        return response()->json(['success' => true]);
    }
}
