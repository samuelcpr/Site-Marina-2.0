<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomersController extends Controller
{
    public function index(Request $request)
    {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 10), 1), 50);
        $search = trim((string)$request->query('search', ''));
        $sortBy = (string)$request->query('sort_by', 'id');
        $sortDir = strtolower((string)$request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'name', 'created_at', 'loyalty_points'];
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'id';
        }

        $query = DB::table('customers as c')
            ->leftJoin('orders as o', 'o.customer_id', '=', 'c.id')
            ->select('c.*')
            ->selectRaw('COUNT(o.id) as orders_count')
            ->selectRaw('COALESCE(SUM(o.total), 0) as total_spent')
            ->groupBy('c.id')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('c.name', 'like', '%' . $search . '%')
                        ->orWhere('c.email', 'like', '%' . $search . '%')
                        ->orWhere('c.phone', 'like', '%' . $search . '%');
                });
            });

        $total = DB::table('customers as c')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('c.name', 'like', '%' . $search . '%')
                        ->orWhere('c.email', 'like', '%' . $search . '%')
                        ->orWhere('c.phone', 'like', '%' . $search . '%');
                });
            })
            ->count();

        $items = $query
            ->orderBy('c.' . $sortBy, $sortDir)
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
            'email' => 'nullable|email|max:150|unique:customers,email',
            'phone' => 'nullable|string|max:40|unique:customers,phone',
            'password' => 'nullable|string|min:4|max:120',
            'consent_lgpd' => 'nullable|boolean',
            'marketing_opt_in' => 'nullable|boolean',
            'chat_archived' => 'nullable|boolean',
            'loyalty_points' => 'nullable|integer|min:0',
        ]);

        $id = DB::table('customers')->insertGetId([
            'name' => trim((string) $validated['name']),
            'email' => $this->normalizeNullableString($validated['email'] ?? null),
            'phone' => $this->normalizeNullableString($validated['phone'] ?? null),
            'password_hash' => $this->buildPasswordHash($validated['password'] ?? null),
            'consent_lgpd' => (bool) ($validated['consent_lgpd'] ?? false),
            'marketing_opt_in' => (bool) ($validated['marketing_opt_in'] ?? false),
            'chat_archived' => (bool) ($validated['chat_archived'] ?? false),
            'loyalty_points' => (int) ($validated['loyalty_points'] ?? 0),
            'created_at' => now(),
        ]);

        $customer = DB::table('customers')->where('id', $id)->first();

        return response()->json([
            'success' => true,
            'data' => $customer,
            'message' => 'Cliente criado com sucesso.',
        ], 201);
    }

    public function update(Request $request, int $id)
    {
        $customer = DB::table('customers')->where('id', $id)->first();

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Cliente não encontrado'], 404);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'nullable|email|max:150|unique:customers,email,' . $id,
            'phone' => 'nullable|string|max:40|unique:customers,phone,' . $id,
            'password' => 'nullable|string|min:4|max:120',
            'consent_lgpd' => 'nullable|boolean',
            'marketing_opt_in' => 'nullable|boolean',
            'chat_archived' => 'nullable|boolean',
            'loyalty_points' => 'nullable|integer|min:0',
        ]);

        $payload = [
            'name' => trim((string) $validated['name']),
            'email' => $this->normalizeNullableString($validated['email'] ?? null),
            'phone' => $this->normalizeNullableString($validated['phone'] ?? null),
            'consent_lgpd' => (bool) ($validated['consent_lgpd'] ?? false),
            'marketing_opt_in' => (bool) ($validated['marketing_opt_in'] ?? false),
            'chat_archived' => (bool) ($validated['chat_archived'] ?? false),
            'loyalty_points' => (int) ($validated['loyalty_points'] ?? 0),
        ];

        $passwordHash = $this->buildPasswordHash($validated['password'] ?? null);
        if ($passwordHash !== null) {
            $payload['password_hash'] = $passwordHash;
        }

        DB::table('customers')->where('id', $id)->update($payload);

        return response()->json([
            'success' => true,
            'data' => DB::table('customers')->where('id', $id)->first(),
            'message' => 'Cliente atualizado com sucesso.',
        ]);
    }

    public function destroy(int $id)
    {
        $customer = DB::table('customers')->where('id', $id)->first();

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Cliente não encontrado'], 404);
        }

        DB::table('orders')->where('customer_id', $id)->update(['customer_id' => null]);
        DB::table('messages')->where('customer_id', $id)->update(['customer_id' => null]);
        DB::table('customers')->where('id', $id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Cliente excluído com sucesso.',
        ]);
    }

    private function normalizeNullableString(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function buildPasswordHash(?string $password): ?string
    {
        $password = trim((string) $password);
        if ($password === '') {
            return null;
        }

        return password_hash($password, PASSWORD_BCRYPT);
    }
}
